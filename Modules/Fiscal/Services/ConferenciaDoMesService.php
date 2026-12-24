<?php

declare(strict_types=1);

namespace Modules\Fiscal\Services;

use Carbon\CarbonImmutable;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Models\NfeInutilizacao;
use Modules\NfeBrasil\Support\ArquivoFiscal;

/**
 * Conferência das notas do mês antes de mandar ao contador: número que pulou e relatório
 * com o imposto de cada nota. Só lê; os valores vêm do XML autorizado.
 */
class ConferenciaDoMesService
{
    /** Colunas do relatório: rótulo => campo do ICMSTot (ou IBSCBSTot) somado do XML. */
    private const VALORES = ['Valor' => 'vNF', 'Base ICMS' => 'vBC', 'ICMS' => 'vICMS', 'ICMS ST' => 'vST', 'IPI' => 'vIPI', 'PIS' => 'vPIS', 'COFINS' => 'vCOFINS',
        'IBS' => 'vIBS', 'CBS' => 'vCBS'];

    /**
     * Números sem nota e sem inutilização, por modelo e série, até o maior número do mês.
     *
     * @return list<array{modelo:string,serie:string,de:int,ate:int}>
     */
    public function numerosPulados(int $businessId, string $competencia): array
    {
        [$ini, $fim] = $this->janela($competencia);
        $series = NfeEmissao::withTrashed()->where('business_id', $businessId)->whereBetween('created_at', [$ini, $fim])
            ->groupBy('modelo', 'serie')->selectRaw('modelo, serie, MIN(numero) as menor, MAX(numero) as maior')->toBase()->get();

        $pulados = [];
        foreach ($series as $s) {
            $daSerie = fn () => NfeEmissao::withTrashed()->where('business_id', $businessId)->where('modelo', $s->modelo)->where('serie', $s->serie);
            // Começa logo depois da última nota anterior ao mês; sem nenhuma, na primeira do mês.
            $antes = $daSerie()->where('numero', '<', $s->menor)->max('numero');
            $usados = $daSerie()->whereBetween('numero', [(int) $s->menor, (int) $s->maior])->orderBy('numero')->pluck('numero')->map(fn ($n) => (int) $n)->unique()->all();
            $anterior = $antes === null ? (int) $s->menor - 1 : (int) $antes;
            $inutilizados = NfeInutilizacao::where('business_id', $businessId)->where('modelo', $s->modelo)->where('serie', $s->serie)->where('status', 'autorizado')
                ->orderBy('numero_de')->get(['numero_de', 'numero_ate']);
            foreach ($usados as $n) {
                if ($n > $anterior + 1) {
                    foreach ($this->semInutilizados($anterior + 1, $n - 1, $inutilizados->all()) as [$de, $ate]) {
                        $pulados[] = ['modelo' => (string) $s->modelo, 'serie' => (string) $s->serie, 'de' => $de, 'ate' => $ate];
                    }
                }
                $anterior = $n;
            }
        }

        return $pulados;
    }

    /**
     * @param  array<int,NfeInutilizacao> $faixas em ordem
     * @return list<array{0:int,1:int}>
     */
    private function semInutilizados(int $de, int $ate, array $faixas): array
    {
        $sobra = [];
        foreach ($faixas as $f) {
            if ($f->numero_ate < $de || $f->numero_de > $ate) {
                continue;
            }
            if ($f->numero_de > $de) {
                $sobra[] = [$de, (int) $f->numero_de - 1];
            }
            $de = (int) $f->numero_ate + 1;
        }

        return $de <= $ate ? [...$sobra, [$de, $ate]] : $sobra;
    }

    /**
     * As notas do mês com os totais do XML.
     *
     * @return list<array<string,string|float>>
     */
    public function notas(int $businessId, string $competencia): array
    {
        [$ini, $fim] = $this->janela($competencia);
        $linhas = [];
        foreach (NfeEmissao::where('business_id', $businessId)->whereIn('status', ['autorizada', 'cancelada'])->whereBetween('emitido_em', [$ini, $fim])
            ->orderBy('modelo')->orderBy('serie')->orderBy('numero')->cursor() as $n) {
            $doXml = $this->doXml($n);
            if ($doXml === null) {
                continue; // nota de teste (homologação) não tem valor fiscal
            }
            $linhas[] = [
                'Modelo' => (string) $n->modelo === '65' ? 'NFC-e' : 'NF-e', 'Série' => (string) $n->serie, 'Número' => (string) $n->numero,
                'Data' => (string) $n->emitido_em?->format('d/m/Y'), 'Situação' => $n->status === 'cancelada' ? 'Cancelada' : 'Autorizada',
            ] + $doXml + ['Chave' => (string) $n->chave_44];
        }

        return $linhas;
    }

    /** O relatório em CSV (ponto e vírgula e vírgula decimal, como o Excel daqui abre), com a linha de total das autorizadas. */
    public function csv(int $businessId, string $competencia): string
    {
        $notas = $this->notas($businessId, $competencia);
        $colunas = ['Modelo', 'Série', 'Número', 'Data', 'Situação', 'Cliente', 'CFOP', ...array_keys(self::VALORES), 'Chave'];
        $total = array_fill_keys($colunas, '');
        $total['Situação'] = 'Total autorizadas';
        foreach (array_keys(self::VALORES) as $c) {
            $total[$c] = round(array_sum(array_map(fn ($n) => $n['Situação'] === 'Autorizada' ? (float) $n[$c] : 0.0, $notas)), 2);
        }
        $linha = fn (array $n): string => implode(';', array_map(function (string $c) use ($n): string {
            $v = $n[$c] ?? '';
            if (is_float($v)) {
                return number_format($v, 2, ',', '');
            }
            // Texto que começa com sinal de fórmula não pode virar fórmula na planilha.
            $v = preg_match('/^[=+\-@\t\r]/', (string) $v) === 1 ? "'" . $v : (string) $v;

            return '"' . str_replace('"', '""', $c === 'Chave' && $v !== '' ? "'" . $v : $v) . '"';
        }, $colunas));

        return "\xEF\xBB\xBF" . implode("\r\n", [implode(';', $colunas), ...array_map($linha, $notas), $linha($total)]) . "\r\n";
    }

    /** @return array<string,string|float>|null nulo quando a nota é de teste */
    private function doXml(NfeEmissao $n): ?array
    {
        $r = ['Cliente' => '', 'CFOP' => ''] + array_fill_keys(array_keys(self::VALORES), 0.0);
        $r['Valor'] = (float) $n->valor_total;
        $xml = ArquivoFiscal::ler((string) $n->xml_path);
        $dom = new DOMDocument();
        if (! $xml || ! @$dom->loadXML($xml, LIBXML_NONET)) {
            return $r;
        }
        $x = new DOMXPath($dom);
        if ($x->evaluate('string(//*[local-name()="ide"]/*[local-name()="tpAmb"])') === '2') {
            return null;
        }
        $r['Cliente'] = (string) $x->evaluate('string(//*[local-name()="dest"]/*[local-name()="xNome"])');
        $cfops = [];
        foreach ($x->query('//*[local-name()="CFOP"]') ?: [] as $c) {
            $cfops[$c->textContent] = true;
        }
        $r['CFOP'] = implode(' ', array_keys($cfops));
        foreach (self::VALORES as $rotulo => $tag) {
            $grupo = in_array($tag, ['vIBS', 'vCBS'], true) ? 'IBSCBSTot' : 'ICMSTot';
            $no = $x->query("//*[local-name()='total']//*[local-name()='{$grupo}']//*[local-name()='{$tag}']")?->item(0);
            if ($no instanceof DOMElement) {
                $r[$rotulo] = (float) $no->textContent;
            }
        }

        return $r;
    }

    /** @return array{0:CarbonImmutable,1:CarbonImmutable} */
    private function janela(string $competencia): array
    {
        $ini = CarbonImmutable::createFromFormat('Y-m-d H:i:s', $competencia . '-01 00:00:00');

        return [$ini, $ini->endOfMonth()];
    }
}
