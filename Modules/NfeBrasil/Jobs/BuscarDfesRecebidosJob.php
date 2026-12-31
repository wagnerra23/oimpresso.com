<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;
use App\Scopes\ScopeByBusiness;
use Modules\NfeBrasil\Models\NfeCertificadoDaLoja;
use Modules\NfeBrasil\Services\Manifestacao\DistribuicaoDfeService;
use Modules\NfeBrasil\Services\Transporte\CteDoFrete;

/**
 * US-NFE-051 · Job que dispara DistribuicaoDfeService::puxarLote por business.
 *
 * Multi-tenant: $businessId no constructor — `session()` não funciona em fila
 * (skill multi-tenant-patterns).
 *
 * Retry exponencial: 3 tentativas com backoff 30s, 60s, 120s.
 */
class BuscarDfesRecebidosJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;
    public array $backoff = [30, 60, 120];

    /** Loja emissora com certificado próprio (R-NFE-053); null = a empresa. Tem valor padrão para o job que já estava na fila. */
    public ?int $loja = null;

    public function __construct(
        public readonly int $businessId,
        ?int $loja = null,
    ) {
        $this->loja = $loja;
    }

    /** Uma busca para a empresa e uma para cada loja emissora com certificado próprio (R-NFE-053): a falha de um CNPJ não para o outro. */
    public static function despacharTodos(int $businessId, bool $empresa = true): void
    {
        if ($empresa) {
            self::dispatch($businessId);
        }
        foreach (self::lojas($businessId) as $loja) {
            self::dispatch($businessId, $loja);
        }
    }

    /** @return list<int> */
    public static function lojas(int $businessId): array
    {
        return NfeCertificadoDaLoja::withoutGlobalScope(ScopeByBusiness::class) // SUPERADMIN: comando sem sessão; empresa explícita
            ->where('business_id', $businessId)->where('ativo', true)->distinct()->pluck('location_id')->map(fn ($l) => (int) $l)->values()->all();
    }

    public function handle(DistribuicaoDfeService $service): void
    {
        $resultado = $this->loja === null ? $service->puxarLote($this->businessId) : $service->puxarLote($this->businessId, loja: $this->loja);

        Log::info('BuscarDfesRecebidosJob: completou', [
            'business_id' => $this->businessId,
            'resultado'   => $resultado,
        ] + ($this->loja === null ? [] : ['loja' => $this->loja]));

        if ($this->loja === null) {
            $this->buscarFretes();
        }
    }

    /** CT-e do frete, só na empresa que ligou. A falha dele não repete a busca das notas, que já terminou. */
    private function buscarFretes(): void
    {
        if (! FuncoesDoFiscal::ligada($this->businessId, 'cte_do_frete')) {
            return;
        }
        try {
            app(CteDoFrete::class)->buscar($this->businessId);
        } catch (\RuntimeException $e) {
            Log::warning('BuscarDfesRecebidosJob: CT-e do frete não veio', ['business_id' => $this->businessId, 'erro' => $e->getMessage()]);
        }
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('BuscarDfesRecebidosJob: falhou definitivamente', [
            'business_id' => $this->businessId,
            'erro'        => $exception->getMessage(),
        ]);

        // R-NFE-042: a falha vira alerta da empresa (mcp_alertas_eventos), um por dia, que o
        // cockpit Fiscal mostra em vermelho. Antes só o log e o failed_jobs sabiam — 69 falhas
        // seguidas sem ninguém ver (#9833). Falha ao gravar o alerta não derruba o failed().
        try {
            $agora = now();
            $chave = sprintf('%s:%d:%s', self::TIPO_ALERTA, $this->businessId, $agora->format('Y-m-d')) . ($this->loja === null ? '' : ":loja{$this->loja}");
            $dados = [
                'severidade' => 'high',
                'titulo'     => 'A busca das notas recebidas na SEFAZ falhou',
                'descricao'  => mb_substr(self::mensagemParaTela($exception->getMessage()), 0, 1000),
                'metadata'   => json_encode(['origem' => self::class, 'tentativas' => $this->tries], JSON_UNESCAPED_UNICODE),
                'updated_at' => $agora,
            ];
            $existe = DB::table('mcp_alertas_eventos')->where('chave_idempotencia', $chave)->exists();
            $existe
                ? DB::table('mcp_alertas_eventos')->where('chave_idempotencia', $chave)->update($dados)
                : DB::table('mcp_alertas_eventos')->insert($dados + [
                    'business_id' => $this->businessId, 'tipo' => self::TIPO_ALERTA,
                    'chave_idempotencia' => $chave, 'status' => 'aberto',
                    'criado_em' => $agora, 'created_at' => $agora,
                ]);
        } catch (\Throwable $t) {
            Log::error('BuscarDfesRecebidosJob: alerta não gravado', ['business_id' => $this->businessId, 'erro' => $t->getMessage()]);
        }
    }

    /**
     * O erro como a tela pode mostrar: sem o caminho do servidor. O TypeError do PHP traz
     * "called in /home/<conta>/domains/... on line N", e o cockpit exibia isso a quem abrisse
     * a tela (UC-FCKP-25). O log continua com a mensagem inteira.
     */
    public static function mensagemParaTela(string $mensagem): string
    {
        $limpa = preg_replace('/,?\s*called in \S+ on line \d+/', '', $mensagem) ?? $mensagem;
        $limpa = preg_replace('#(?:[A-Za-z]:)?[\\\\/](?:[\w.\-]+[\\\\/])+[\w.\-]+\.php(?::\d+)?#', '[arquivo]', $limpa) ?? $limpa;

        return trim($limpa);
    }

    /** Tipo do alerta da falha da busca de DF-e (lido pelo cockpit Fiscal). */
    public const TIPO_ALERTA = 'dfe_busca_falhou';

    public function tags(): array
    {
        return ['nfebrasil', 'dist-dfe', "biz:{$this->businessId}"];
    }
}
