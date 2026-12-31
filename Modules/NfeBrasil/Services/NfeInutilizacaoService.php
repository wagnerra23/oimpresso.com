<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services;

use App\Domain\Fsm\Exceptions\UnauthorizedActionException;
use App\Util\OtelHelper;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Models\NfeInutilizacao;
use Modules\NfeBrasil\Models\NfeLocalEmissor;
use Modules\NfeBrasil\Services\Concerns\ResolveUfEmitente;
use Modules\NfeBrasil\Support\AmbienteDoEmitente;
use Modules\NfeBrasil\Support\CnpjDoEmitente;
use Modules\NfeBrasil\Support\NotaDeTeste;
use NFePHP\Common\Certificate;
use NFePHP\NFe\Tools;
use RuntimeException;

/**
 * US-SELL-030 — Service de inutilização SEFAZ de faixa de números NFe.
 *
 * Quando emissão rejeitada/denegada/erro_envio gera "buraco" no sequencial
 * fiscal (número foi pego no banco mas não autorizado pela SEFAZ), o caminho
 * fiscal correto é INUTILIZAR a faixa via processo SEFAZ próprio (cstat=102).
 *
 * Sem isso, fechamento anual fiscal acusa gaps e gera multa.
 *
 * Regras SEFAZ:
 *   - Justificativa: 15-255 caracteres obrigatórios
 *   - Faixa: numero_de ≤ numero_ate, mesmo ano/série/modelo
 *   - Cross-tenant guard: businessId do parâmetro DEVE bater com
 *     session('user.business_id') (proteção contra spoofing por API)
 *
 * Side-effects:
 *   - Persiste em nfe_inutilizacoes (status=autorizado se cstat=102)
 *   - Atualiza para status='inutilizada' só as emissões da faixa sem uso na SEFAZ
 *     (rejeitada/erro_envio), preservando o registro. Faixa com nota válida é recusada.
 *
 * Refs:
 *   - CASOS-USO-PIPELINE-VENDAS.md §CU-01 G2
 *   - SPEC.md US-SELL-030
 *   - CONFAZ Ajuste SINIEF 07/2005 Art. 14
 */
class NfeInutilizacaoService
{
    use ResolveUfEmitente;

    /** Número que a SEFAZ não usou: só estes viram `inutilizada`. */
    private const STATUS_SEM_USO_NA_SEFAZ = ['rejeitada', 'erro_envio'];

    public function __construct(
        private readonly CertificadoService $certificadoService,
        /**
         * @var Closure|null Override pra testes — fn(array $configJson, array $certData): Tools
         */
        private readonly ?Closure $toolsFactory = null,
    ) {}

    public function inutilizar(
        int $businessId,
        string $modelo,
        string $serie,
        int $numeroDe,
        int $numeroAte,
        string $justificativa,
    ): NfeInutilizacao {
        // D9.a OTel — wrap chamada SEFAZ sefazInutiliza (CONFAZ SINIEF 07/2005 Art. 14).
        // Faixa: numero_de..numero_ate como atributos do span.
        return OtelHelper::spanBiz('nfe.inutilizar', function () use ($businessId, $modelo, $serie, $numeroDe, $numeroAte, $justificativa): NfeInutilizacao {
            return $this->inutilizarInterno($businessId, $modelo, $serie, $numeroDe, $numeroAte, $justificativa);
        }, [
            'module'     => 'NfeBrasil',
            'modelo'     => $modelo,
            'serie'      => $serie,
            'numero_de'  => $numeroDe,
            'numero_ate' => $numeroAte,
        ]);
    }

    /**
     * @internal Corpo real de inutilizar() — separado para wrap OTel.
     */
    private function inutilizarInterno(
        int $businessId,
        string $modelo,
        string $serie,
        int $numeroDe,
        int $numeroAte,
        string $justificativa,
    ): NfeInutilizacao {
        // ── Validações ──────────────────────────────────────────────────────
        $this->validarEntrada($businessId, $modelo, $serie, $numeroDe, $numeroAte, $justificativa);
        $this->recusarFaixaComNotaValida($businessId, $modelo, $serie, $numeroDe, $numeroAte);

        // ── SEFAZ inutilização ──────────────────────────────────────────────
        $cstat = null;
        $xMotivo = null;
        $xmlRet = null;

        try {
            $certData = $this->certificadoService->carregarParaSefaz($businessId, $this->emitenteDaSerie($businessId, $modelo, $serie)['loja']);
            $tools = $this->buildTools($businessId, $certData, $modelo, $serie);

            // Tools::sefazInutiliza(nSerie, nIni, nFin, xJust, tpAmb=null, modelo)
            // NFePHP\NFe\Tools::model exige ?int — cast obrigatório (modelo vem
            // string da fachada pra preservar zero-padding "55"/"65")
            $tools->model((int) $modelo);
            $xmlRet = $tools->sefazInutiliza(
                (int) $serie,
                $numeroDe,
                $numeroAte,
                $justificativa,
            );

            // Parse simples — cstat e xMotivo do retorno SEFAZ
            if ($xmlRet && preg_match('/<cStat>(\d+)<\/cStat>/', $xmlRet, $m)) {
                $cstat = $m[1];
            }
            if ($xmlRet && preg_match('/<xMotivo>([^<]+)<\/xMotivo>/', $xmlRet, $m)) {
                $xMotivo = $m[1];
            }
        } catch (\Throwable $e) {
            Log::error('NfeInutilizacaoService: falha SEFAZ', [
                'business_id' => $businessId,
                'modelo' => $modelo,
                'serie' => $serie,
                'numero_de' => $numeroDe,
                'numero_ate' => $numeroAte,
                'error' => $e->getMessage(),
            ]);
            // Persiste tentativa com status=rejeitado e re-lança
            $this->persistir($businessId, $modelo, $serie, $numeroDe, $numeroAte, $justificativa, 'rejeitado', null, ['erro' => $e->getMessage()]);
            throw new RuntimeException(
                "Falha SEFAZ ao inutilizar faixa [{$numeroDe}..{$numeroAte}]: {$e->getMessage()}",
                previous: $e,
            );
        }

        // ── Persistência ────────────────────────────────────────────────────
        $status = $cstat === '102' ? 'autorizado' : 'rejeitado';
        $inut = $this->persistir(
            $businessId, $modelo, $serie, $numeroDe, $numeroAte, $justificativa,
            $status, $cstat, ['xml_ret' => $xmlRet, 'x_motivo' => $xMotivo],
        );

        // ── Marca emissões da faixa como inutilizada ────────────────────────
        if ($status === 'autorizado') {
            NfeEmissao::query()
                ->where('business_id', $businessId)
                ->where('modelo', $modelo)
                ->where('serie', $serie)
                ->whereBetween('numero', [$numeroDe, $numeroAte])
                ->whereIn('status', self::STATUS_SEM_USO_NA_SEFAZ)
                ->update(['status' => 'inutilizada']);

            Log::info('NfeInutilizacaoService: faixa autorizada', [
                'business_id' => $businessId,
                'faixa' => "[{$numeroDe}..{$numeroAte}]",
                'inutilizacao_id' => $inut->id,
            ]);
        }

        return $inut;
    }

    private function validarEntrada(
        int $businessId,
        string $modelo,
        string $serie,
        int $numeroDe,
        int $numeroAte,
        string $justificativa,
    ): void {
        if (! in_array($modelo, ['55', '65'], true)) {
            throw new InvalidArgumentException("Modelo inválido: {$modelo}. Aceito: 55 ou 65.");
        }

        if ($numeroDe < 1 || $numeroAte < $numeroDe) {
            throw new InvalidArgumentException(
                "Faixa inválida: numero_de={$numeroDe}, numero_ate={$numeroAte}. " .
                'numero_de deve ser ≥ 1 e numero_ate ≥ numero_de.'
            );
        }

        $len = mb_strlen($justificativa);
        if ($len < 15 || $len > 255) {
            throw new InvalidArgumentException(
                "Justificativa deve ter 15-255 caracteres (regra SEFAZ). " .
                "Recebido: {$len} chars."
            );
        }

        // Cross-tenant guard — só permite inutilizar do próprio business
        $sessionBiz = session('user.business_id');
        if ($sessionBiz !== null && (int) $sessionBiz !== $businessId) {
            throw new UnauthorizedActionException(
                "Cross-tenant attempt: session biz={$sessionBiz} tentou inutilizar biz={$businessId}"
            );
        }
    }

    /**
     * Nota autorizada, cancelada, denegada ou em andamento ocupa o número de verdade: a faixa
     * inteira é recusada antes de ir à SEFAZ. Conta também as apagadas, porque apagar a linha
     * daqui não desfaz o que a SEFAZ registrou.
     */
    private function recusarFaixaComNotaValida(
        int $businessId,
        string $modelo,
        string $serie,
        int $numeroDe,
        int $numeroAte,
    ): void {
        $ocupada = NfeEmissao::withTrashed()->withoutGlobalScope('sem_teste')
            ->where('business_id', $businessId)
            ->where('modelo', $modelo)
            ->where('serie', $serie)
            ->whereBetween('numero', [$numeroDe, $numeroAte])
            ->whereNotIn('status', [...self::STATUS_SEM_USO_NA_SEFAZ, 'inutilizada'])
            ->orderBy('numero')
            ->first();

        if ($ocupada !== null) {
            throw new InvalidArgumentException(
                "A faixa [{$numeroDe}..{$numeroAte}] contém a nota {$ocupada->numero}, com status "
                . "{$ocupada->status}. Esse número não pode ser inutilizado."
            );
        }
    }

    private function persistir(
        int $businessId,
        string $modelo,
        string $serie,
        int $numeroDe,
        int $numeroAte,
        string $justificativa,
        string $status,
        ?string $cstat,
        array $payload,
    ): NfeInutilizacao {
        return NfeInutilizacao::create([
            'business_id' => $businessId,
            'modelo' => $modelo,
            'serie' => $serie,
            'numero_de' => $numeroDe,
            'numero_ate' => $numeroAte,
            'justificativa' => $justificativa,
            'status' => $status,
            'cstat' => $cstat,
            'autorizada_em' => $status === 'autorizado' ? now() : null,
            'payload_json' => $payload + (NotaDeTeste::serie($businessId, $modelo, $serie) ? ['teste' => true] : []),
        ]);
    }

    private function buildTools(int $businessId, array $certData, string $modelo, string $serie): Tools
    {
        if ($this->toolsFactory !== null) {
            return ($this->toolsFactory)($this->buildConfig($businessId, $modelo, $serie), $certData);
        }

        $cert = Certificate::readPfx($certData['pfx_binary'], $certData['senha']);
        return new Tools($this->buildConfig($businessId, $modelo, $serie), $cert);
    }

    /**
     * Quem inutiliza é quem numera: a série de um local emissor próprio sai com o CNPJ e a UF dele,
     * as demais com os da empresa. `business` não tem `state` nem `tax_number`.
     *
     * @return array{cnpj:string, uf:string, loja:?int, ambiente:?int}
     */
    private function emitenteDaSerie(int $businessId, string $modelo, string $serie): array
    {
        $local = null;
        if (Schema::hasTable('nfe_locais_emissores')) {
            // SUPERADMIN: pode rodar em fila; empresa explícita no where.
            $local = NfeLocalEmissor::withoutGlobalScopes()->where('business_id', $businessId)->get()
                ->first(fn (NfeLocalEmissor $l) => $l->seriePara($modelo) === $serie);
        }
        if ($local === null) {
            // `business.cnpj` é o que a emissão põe na nota; o do certificado pode ser o da matriz.
            $daNota = (string) preg_replace('/\D/', '', (string) DB::table('business')->where('id', $businessId)->value('cnpj'));

            return [
                'cnpj' => strlen($daNota) === 14 && trim($daNota, '0') !== '' ? $daNota : CnpjDoEmitente::obrigatorio($businessId),
                'uf' => $this->resolverUfEmitente($businessId), 'loja' => null, 'ambiente' => null,
            ];
        }

        $loc = DB::table('business_locations')->where('business_id', $businessId)->where('id', $local->location_id)->first(['cnpj', 'state']);
        $cnpj = (string) preg_replace('/\D/', '', (string) ($loc->cnpj ?? ''));
        $uf = strtoupper(trim((string) ($loc->state ?? '')));
        if (strlen($cnpj) !== 14 || preg_match('/^[A-Z]{2}$/', $uf) !== 1) {
            throw new RuntimeException("O local que emite na série {$serie} está sem CNPJ ou UF no cadastro.");
        }

        return ['cnpj' => $cnpj, 'uf' => $uf, 'loja' => (int) $local->location_id, 'ambiente' => $local->ambiente];
    }

    private function buildConfig(int $businessId, string $modelo, string $serie): string
    {
        $business = DB::table('business')->where('id', $businessId)->first();
        if (! $business) {
            throw new RuntimeException("Business {$businessId} não encontrado.");
        }

        $emitente = $this->emitenteDaSerie($businessId, $modelo, $serie);

        return (string) json_encode([
            'atualizacao' => date('Y-m-d H:i:s'),
            // business.ambiente, igual à emissão; a série só de teste vai sempre para a homologação
            'tpAmb' => NotaDeTeste::serie($businessId, $modelo, $serie) ? NotaDeTeste::HOMOLOGACAO : ($emitente['ambiente'] ?? AmbienteDoEmitente::resolver($businessId)),
            'razaosocial' => $business->name ?? '',
            'siglaUF' => $emitente['uf'],
            'cnpj' => $emitente['cnpj'],
            'schemes' => 'PL_009_V4',
            'versao' => '4.00',
            'tokenIBPT' => '',
            'CSC' => '',
            'CSCid' => '',
        ]);
    }
}
