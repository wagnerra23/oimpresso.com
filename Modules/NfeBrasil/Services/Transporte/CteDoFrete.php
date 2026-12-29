<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services\Transporte;

use Closure;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\NfeBrasil\Models\NfeCteRecebido;
use Modules\NfeBrasil\Services\CertificadoService;
use Modules\NfeBrasil\Services\Concerns\ResolveUfEmitente;
use Modules\NfeBrasil\Support\AmbienteDoEmitente;
use Modules\NfeBrasil\Support\ArquivoFiscal;
use Modules\NfeBrasil\Support\CnpjDoEmitente;
use NFePHP\Common\Certificate;
use NFePHP\CTe\Tools;
use RuntimeException;

/**
 * Busca na SEFAZ os CT-e em que a empresa aparece: o frete que ela contratou e o das notas que recebeu (US-FISCAL-029).
 * Só consulta (CTeDistribuicaoDFe); não manifesta nem lança nada no financeiro.
 *
 * O cursor (NSU) só avança depois de o lote estar gravado: documento perdido no meio não volta sozinho.
 */
class CteDoFrete
{
    use ResolveUfEmitente;

    private const LOTES_POR_VEZ = 10;

    /** @param Closure|null $toolsFactory fn (string $configJson, array $certificado): Tools, para teste */
    public function __construct(private readonly CertificadoService $certificados, private readonly ?Closure $toolsFactory = null) {}

    /** @return array{novos:int,espera:bool} espera = a SEFAZ pede uma hora entre as consultas */
    public function buscar(int $businessId): array
    {
        DB::table('nfe_cte_nsu_state')->insertOrIgnore(['business_id' => $businessId, 'last_nsu' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $estado = DB::table('nfe_cte_nsu_state')->where('business_id', $businessId)->first();
        if ($estado?->proxima_consulta_em !== null && Carbon::parse($estado->proxima_consulta_em)->isFuture()) {
            return ['novos' => 0, 'espera' => true];
        }

        $cnpj = CnpjDoEmitente::obrigatorio($businessId);
        $tools = $this->tools($businessId, $cnpj);
        $nsu = (int) ($estado->last_nsu ?? 0);
        $novos = 0;
        $proxima = now()->addMinutes(5);
        for ($i = 0; $i < self::LOTES_POR_VEZ; $i++) {
            try {
                $lote = $this->lerLote($tools->sefazDistDFe($nsu));
            } catch (\Throwable $e) {
                Log::warning('cte_do_frete.sem_resposta', ['business_id' => $businessId, 'erro' => $e->getMessage()]);
                $this->guardar($businessId, $nsu, $proxima);
                throw new RuntimeException('A SEFAZ não respondeu à busca de CT-e. Tente de novo em alguns minutos.', 0, $e);
            }
            if (! in_array($lote['cstat'], ['137', '138'], true)) {
                $this->guardar($businessId, $nsu, now()->addHour());
                throw new RuntimeException("A SEFAZ recusou a busca de CT-e: {$lote['motivo']} ({$lote['cstat']})");
            }
            DB::transaction(function () use ($lote, $businessId, $cnpj, &$novos) {
                foreach ($lote['docs'] as $d) {
                    $novos += $this->registrar($businessId, $cnpj, $d['nsu'], $d['xml']) ? 1 : 0;
                }
            });
            $nsu = max($nsu, $lote['ultimo']);
            if ($lote['cstat'] === '137' || $nsu >= $lote['maximo']) {
                $proxima = now()->addHour(); // a SEFAZ bloqueia quem pergunta antes disso sem ter o que receber
                break;
            }
        }
        $this->guardar($businessId, $nsu, $proxima);

        return ['novos' => $novos, 'espera' => false];
    }

    private function guardar(int $businessId, int $nsu, Carbon $proxima): void
    {
        DB::table('nfe_cte_nsu_state')->where('business_id', $businessId)->update(['last_nsu' => $nsu, 'proxima_consulta_em' => $proxima, 'updated_at' => now()]);
    }

    /** @return array{cstat:string,motivo:string,ultimo:int,maximo:int,docs:list<array{nsu:int,xml:string}>} */
    private function lerLote(string $resposta): array
    {
        $dom = new DOMDocument();
        if ($resposta === '' || ! @$dom->loadXML($resposta, LIBXML_NONET)) {
            throw new RuntimeException('resposta ilegível');
        }
        $v = fn (string $tag): string => trim((string) $dom->getElementsByTagName($tag)->item(0)?->textContent);
        $docs = [];
        foreach ($dom->getElementsByTagName('docZip') as $zip) {
            /** @var DOMElement $zip */
            $xml = @gzdecode((string) base64_decode($zip->textContent, true));
            if ($xml === false || $xml === '') {
                throw new RuntimeException('documento ' . $zip->getAttribute('NSU') . ' veio corrompido');
            }
            $docs[] = ['nsu' => (int) $zip->getAttribute('NSU'), 'xml' => $xml];
        }

        return ['cstat' => $v('cStat'), 'motivo' => $v('xMotivo'), 'ultimo' => (int) $v('ultNSU'), 'maximo' => (int) $v('maxNSU'), 'docs' => $docs];
    }

    /** Grava um CT-e, uma vez só, ou marca o cancelamento do que já chegou. Devolve true quando é CT-e novo. */
    private function registrar(int $businessId, string $cnpj, int $nsu, string $xml): bool
    {
        $dom = new DOMDocument();
        if (! @$dom->loadXML($xml, LIBXML_NONET)) {
            Log::error('cte_do_frete.xml_ilegivel', ['business_id' => $businessId, 'nsu' => $nsu]);

            return false;
        }
        $x = new DOMXPath($dom);
        $x->registerNamespace('c', 'http://www.portalfiscal.inf.br/cte');
        $v = fn (string $q): string => trim((string) $x->evaluate("string({$q})"));

        if ($v('//c:infEvento/c:tpEvento') !== '') {
            if ($v('//c:infEvento/c:tpEvento') === '110111') {
                NfeCteRecebido::query()->where('business_id', $businessId)->where('chave_44', $v('//c:infEvento/c:chCTe'))->whereNull('cancelado_em')
                    ->update(['cancelado_em' => Carbon::parse($v('//c:infEvento/c:dhEvento'))->setTimezone(config('app.timezone'))]);
            }

            return false;
        }
        if (preg_match('/^CTe(\d{44})$/', $v('//c:infCte/@Id'), $m) !== 1
            || NfeCteRecebido::query()->where('business_id', $businessId)->where('chave_44', $m[1])->exists()) {
            return false;
        }

        $papel = ['0' => 'rem', '1' => 'exped', '2' => 'receb', '3' => 'dest'][$v('//c:toma3/c:toma')] ?? null;
        $tomador = $papel !== null ? $v("//c:{$papel}/c:CNPJ") : ($v('//c:toma4/c:CNPJ') ?: $v('//c:infCte/c:toma/c:CNPJ'));
        $chaves = [];
        foreach ($x->query('//c:infNFe/c:chave|//c:infNFe/c:chNFe') ?: [] as $no) {
            $chaves[] = trim($no->textContent);
        }
        $caminho = "nfe-brasil/{$businessId}/ctes-recebidos/{$m[1]}.xml";
        ArquivoFiscal::gravar($caminho, $xml);
        $icms = $v('//c:imp/c:ICMS/*/c:vICMS') ?: $v('//c:imp/c:ICMS/*/c:vICMSOutraUF');
        NfeCteRecebido::create([
            'business_id' => $businessId, 'chave_44' => $m[1], 'nsu' => $nsu, 'cnpj_emitente' => $v('//c:emit/c:CNPJ'), 'nome_emitente' => $v('//c:emit/c:xNome'),
            'numero' => (int) $v('//c:ide/c:nCT'), 'cfop' => $v('//c:ide/c:CFOP') ?: null, 'pago_por_nos' => $tomador !== '' && substr($tomador, 0, 8) === substr($cnpj, 0, 8),
            'valor_prestacao' => $v('//c:vTPrest') ?: '0', 'valor_icms' => $icms ?: '0',
            'percurso' => trim($v('//c:ide/c:xMunIni') . '/' . $v('//c:ide/c:UFIni') . ' → ' . $v('//c:ide/c:xMunFim') . '/' . $v('//c:ide/c:UFFim'), '/ →') ?: null,
            'chaves_nfe' => $chaves, 'emitido_em' => Carbon::parse($v('//c:ide/c:dhEmi'))->setTimezone(config('app.timezone')), 'xml_path' => $caminho,
        ]);

        return true;
    }

    private function tools(int $businessId, string $cnpj): Tools
    {
        $config = (string) json_encode(['atualizacao' => now()->format('Y-m-d H:i:s'), 'tpAmb' => AmbienteDoEmitente::resolver($businessId),
            'razaosocial' => (string) DB::table('business')->where('id', $businessId)->value('name'), 'cnpj' => $cnpj, 'siglaUF' => $this->resolverUfEmitente($businessId),
            'schemes' => 'PL_CTe_400_RTC', 'versao' => '4.00'], JSON_UNESCAPED_UNICODE);
        $cert = $this->certificados->carregarParaSefaz($businessId);
        if ($this->toolsFactory !== null) {
            return ($this->toolsFactory)($config, $cert);
        }
        $t = new Tools($config, Certificate::readPfx($cert['pfx_binary'], $cert['senha']));
        $t->model(57);

        return $t;
    }
}
