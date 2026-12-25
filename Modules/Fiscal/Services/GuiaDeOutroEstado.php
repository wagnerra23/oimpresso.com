<?php

declare(strict_types=1);

namespace Modules\Fiscal\Services;

use Carbon\CarbonImmutable;
use DOMDocument;
use DOMElement;
use Illuminate\Support\Facades\DB;
use Modules\Fiscal\Services\Sped\NotaNoSped;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Support\ArquivoFiscal;
use RuntimeException;

/**
 * A guia do ICMS devido a outro estado (GNRE), lida da nota autorizada: o DIFAL da venda a quem não é contribuinte
 * (receita 100102) e a ST da venda interestadual (100099), com o fundo de pobreza. O valor é o que a nota destacou, não
 * uma conta nova. Sai o arquivo no padrão da GNRE 2.00, para enviar no portal; daqui nada é pago nem transmitido.
 */
class GuiaDeOutroEstado
{
    private const RECEITAS = ['100102' => 'DIFAL', '100129' => 'Fundo de pobreza', '100099' => 'ICMS ST', '100131' => 'Fundo de pobreza da ST'];

    /** @return list<array{uf:string,receita:string,nome:string,centavos:int,fundo:int,vencimento:string,no_portal:bool}> */
    public function daNota(NfeEmissao $emissao): array
    {
        $nota = $this->ler($emissao);
        if ($nota === null || $nota->entrada || $nota->ufDestino === 'EX' || $this->uf($nota) === $nota->ufDestino) {
            return [];
        }
        $t = $nota->total;
        $separado = in_array($nota->ufDestino, (array) config('nfebrasil.gnre.fundo_em_guia_separada', []), true);
        $guias = [];
        foreach ([['100102', $t['vICMSUFDest'], $t['vFCPUFDest'], '100129'], ['100099', $t['vST'], $t['vFCPST'], '100131']] as [$receita, $icms, $fundo, $doFundo]) {
            if ($icms > 0) {
                $guias[] = [$receita, $icms, $separado ? 0 : $fundo];
            }
            if ($fundo > 0 && ($separado || $icms <= 0)) {
                $guias[] = [$doFundo, $fundo, 0];
            }
        }

        return array_map(fn (array $g): array => ['uf' => $nota->ufDestino, 'receita' => $g[0], 'nome' => self::RECEITAS[$g[0]], 'centavos' => $g[1], 'fundo' => $g[2],
            // Sem inscrição no estado de destino, o imposto vence na saída da mercadoria (Convênio ICMS 236/2021).
            'vencimento' => $nota->data, 'no_portal' => ! in_array($nota->ufDestino, (array) config('nfebrasil.gnre.fora_do_portal', []), true)], $guias);
    }

    /** O lote com as guias da nota. */
    public function arquivo(NfeEmissao $emissao): string
    {
        $guias = $this->daNota($emissao);
        $nota = $this->ler($emissao);
        if ($guias === [] || $nota === null) {
            throw new RuntimeException('Esta nota não tem imposto a recolher para outro estado.');
        }
        if (! $guias[0]['no_portal']) {
            throw new RuntimeException("A guia de {$nota->ufDestino} é feita no portal do próprio estado, não pela GNRE.");
        }
        $x = simplexml_load_string((string) preg_replace('/ xmlns="[^"]*"/', '', (string) ArquivoFiscal::ler((string) $emissao->xml_path)));
        $emit = $x->xpath('//infNFe/emit')[0];
        $fone = substr((string) preg_replace('/\D/', '', (string) DB::table('business_locations')->where('business_id', $emissao->business_id)->orderBy('id')->value('mobile')), 0, 11);

        $dom = new DOMDocument('1.0', 'UTF-8');
        $lote = $dom->createElementNS('http://www.gnre.pe.gov.br', 'TLote_GNRE');
        $lote->setAttribute('versao', '2.00');
        $dom->appendChild($lote);
        $lista = $this->no($lote, 'guias');
        foreach ($guias as $g) {
            $d = $this->no($lista, 'TDadosGNRE', atributos: ['versao' => '2.00']);
            $this->no($d, 'ufFavorecida', $g['uf']);
            $this->no($d, 'tipoGnre', '0');
            $quem = $this->no($d, 'contribuinteEmitente');
            $this->no($this->no($quem, 'identificacao'), 'CNPJ', (string) $emit->CNPJ);
            $this->no($quem, 'razaoSocial', mb_substr((string) $emit->xNome, 0, 60));
            $this->no($quem, 'endereco', mb_substr(trim("{$emit->enderEmit->xLgr}, {$emit->enderEmit->nro}"), 0, 60));
            $this->no($quem, 'municipio', substr((string) $emit->enderEmit->cMun, 2));
            $this->no($quem, 'uf', (string) $emit->enderEmit->UF);
            $this->no($quem, 'cep', (string) $emit->enderEmit->CEP);
            if ($fone !== '') {
                $this->no($quem, 'telefone', $fone);
            }
            $item = $this->no($this->no($d, 'itensGNRE'), 'item');
            $this->no($item, 'receita', $g['receita']);
            $this->no($item, 'documentoOrigem', $nota->chave, ['tipo' => '22']); // chave da NF-e
            $dia = CarbonImmutable::parse($nota->data);
            $ref = $this->no($item, 'referencia');
            $this->no($ref, 'periodo', '0');
            $this->no($ref, 'mes', $dia->format('m'));
            $this->no($ref, 'ano', $dia->format('Y'));
            $this->no($item, 'dataVencimento', $g['vencimento']);
            $this->no($item, 'valor', self::reais($g['centavos']), ['tipo' => '11']);
            if ($g['fundo'] > 0) {
                $this->no($item, 'valor', self::reais($g['fundo']), ['tipo' => '12']);
            }
            $dest = $this->no($item, 'contribuinteDestinatario');
            $doc = $this->no($dest, 'identificacao');
            $this->no($doc, $nota->participante['cnpj'] !== '' ? 'CNPJ' : 'CPF', $nota->participante['cnpj'] ?: $nota->participante['cpf']);
            $this->no($dest, 'razaoSocial', mb_substr($nota->participante['nome'], 0, 60));
            $this->no($dest, 'municipio', substr($nota->participante['cod_mun'], 2));
            $this->no($d, 'valorGNRE', self::reais($g['centavos'] + $g['fundo']));
            $this->no($d, 'dataPagamento', CarbonImmutable::now()->max($dia)->format('Y-m-d'));
        }

        return (string) $dom->saveXML();
    }

    private function ler(NfeEmissao $emissao): ?NotaNoSped
    {
        return $emissao->status === 'autorizada' && (string) $emissao->modelo === '55' ? NotaNoSped::ler(ArquivoFiscal::ler((string) $emissao->xml_path)) : null;
    }

    private function uf(NotaNoSped $nota): string
    {
        return ['11' => 'RO', '12' => 'AC', '13' => 'AM', '14' => 'RR', '15' => 'PA', '16' => 'AP', '17' => 'TO', '21' => 'MA', '22' => 'PI', '23' => 'CE', '24' => 'RN', '25' => 'PB', '26' => 'PE', '27' => 'AL',
            '28' => 'SE', '29' => 'BA', '31' => 'MG', '32' => 'ES', '33' => 'RJ', '35' => 'SP', '41' => 'PR', '42' => 'SC', '43' => 'RS', '50' => 'MS', '51' => 'MT', '52' => 'GO', '53' => 'DF'][substr($nota->codMunEmitente, 0, 2)] ?? '';
    }

    /** @param array<string,string> $atributos */
    private function no(DOMElement $pai, string $nome, ?string $valor = null, array $atributos = []): DOMElement
    {
        $no = $pai->ownerDocument->createElementNS('http://www.gnre.pe.gov.br', $nome);
        if ($valor !== null) {
            $no->appendChild($pai->ownerDocument->createTextNode($valor));
        }
        foreach ($atributos as $k => $v) {
            $no->setAttribute($k, $v);
        }
        $pai->appendChild($no);

        return $no;
    }

    private static function reais(int $centavos): string
    {
        return number_format($centavos / 100, 2, '.', '');
    }
}
