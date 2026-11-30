<?php

namespace App\Services;

use Growthbook\Growthbook;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Feature flag service — wrapper sobre GrowthBook OSS self-hosted (CT 100).
 *
 * Implementa US-INFRA-001 (memory/requisitos/Infra/SPEC.md) — substitui flags
 * ad-hoc em pos_settings JSON por sistema dedicado com percentage rollout +
 * segmentação por business/user + audit trail.
 *
 * Loop fechado: ADS recomenda "ativa pra 10% dos sells em biz=4" → toggle no
 * GrowthBook UI → este service consome via cache 60s + fallback offline-safe.
 *
 * Refs: ADR 0104 (MWART canônico), ADR 0105 (cliente como sinal),
 *       ADR 0106 (recalibração 10x).
 */
class FeatureFlagService
{
    private const CACHE_KEY = 'growthbook.features';

    private const CACHE_TTL_SECONDS = 60;

    private const FETCH_TIMEOUT_SECONDS = 5;

    /**
     * Defaults seguros — se GrowthBook estiver inacessível, estes valores
     * são retornados em vez de quebrar a aplicação.
     *
     * Wagner 2026-05-27: useV2SellsCreate → true após cadeia de hotfixes
     * resolverem todos bugs do rollback original (2026-05-13):
     *   PRs #1716 boot · #1719 route:cache · #1721 SQL · #1726 script PHP
     *   #1729 CustomerSearch · #1732 Status · #1733 AlertDialog · #1746 i18n
     *   #1752 remover hardcode V2-off · #1753 saldo devedor · #1754 price_group
     *   #1755 agrupar variações · #1758 barcode/lot · #1756 quick-add Sheet
     * Wagner: "ative para todos pronto" → flip fallback default p/ TRUE.
     */
    private array $fallbackDefaults = [
        'useV2SellsCreate' => true,
        // [F] 2026-11-27 ("Sim, pode ligar" + "Tem que ligar a tela nova em react"): Marketplace B2B do CRM
        // em React para todas as empresas (RUNBOOK-marketplace). Rollback = remover a linha; `?classico=1`
        // abre a Blade.
        'useV2CrmMarketplace' => true,
        // [F] 2026-11-27 ("Tem que ligar a tela nova em react"): listas dos módulos (Fontes, Estágios,
        // Categorias de acompanhamento, Departamentos, Cargos) em React para todas as empresas
        // (RUNBOOK-taxonomias). Rollback = remover a linha; `?classico=1` abre a Blade.
        'useV2Taxonomias' => true,
        // useV2ConfiguracoesLocais/Impressoras/CodigoBarras saíram em 2026-10-27: cutover das três
        // telas (D-CFG-LIGAR, [W] 2026-10-07), sem flag nem Blade.
        // Ligada por [W] em 2026-10-13 após #9115 (seleção) e #9159 (editor): Modelos de
        // notificação em React para todas as empresas; editor clássico segue em ?legacy=1.
        // Rollback = flag OFF no GrowthBook (vence este default) ou remover esta linha.
        'useV2NotificationTemplates' => true,
        // [F] 2026-11-27 ("Tem que ligar a tela nova em react"): Modelo de proposta do CRM em React
        // para todas as empresas (RUNBOOK-modelo-proposta). Rollback = remover a linha ou criar a flag
        // OFF no GrowthBook; `?classico=1` abre a Blade.
        'useV2CrmModeloProposta' => true,
        // useV2OfficeimpressoLicencas saiu em 2026-10-06: cutover da lista de Licencas, sem flag
        // nem Blade (RUNBOOK-licencas §F5). useV2OfficeimpressoEmpresas saiu em 2026-10-27, idem
        // (RUNBOOK-empresas §F5).
        // D-CUTOVER-1310 ([W] 2026-10-13, "pode ligar tudo"): telas React prontas atrás de flag
        // passam a valer para todas as empresas. Mesma regra do D-CFG-LIGAR: flag conhecida OFF
        // no GrowthBook continua vencendo. useV2NotificationTemplates, da mesma decisão, é ligada
        // pelo #9175 (com charter, RUNBOOK e teste de rollback), não por este bloco.
        'useV2OfficeimpressoEmpresa' => true,
        'useV2ConfiguracoesContas' => true,
        'useV2SistemaFuncoes' => true,
        'useV2SpreadsheetIndex' => true,
        // D-LOGS ([W] 2026-10-14, playbook Officeimpresso A3/07): Logs/Index e Logs/Timeline
        // em React para todas as empresas. A tela segue listando máquinas. Rollback = flag OFF
        // no GrowthBook (UC-LOGS-16), o Blade segue no repo.
        'useV2OfficeimpressoLogs' => true,
        // [W] 2026-10-27 ("Pode iniciar todas as ondas e coloque em produção"): Configuração da
        // empresa (/business/settings) em React para todas as empresas, com as 18 abas da Blade.
        // Rollback = remover esta linha (ou flag OFF no GrowthBook); `?classico=1` abre a Blade.
        'useV2ConfiguracoesEmpresa' => true,
        // [F] 2026-11-27 ("Sim, pode ligar", triagem do Grupo 2): telas React do CRM que estavam
        // prontas atrás de flag desde os recibos 12, 13, 15 e 17 do playbook crm. Nenhuma das quatro
        // existe no GrowthBook, então este default vale para todas as empresas. Rollback = remover a
        // linha (ou criar a flag OFF no GrowthBook); `?classico=1` abre a Blade em Pedido de ordem.
        // O Portal do contato (useV2CrmPortal*) fica de fora: decisão D3 ainda em aberto.
        'useV2CrmChamadas' => true,
        'useV2CrmPedidos' => true,
        'useV2CrmConfiguracoes' => true,
        'useV2CrmRelatorios' => true,
    ];

    public function isOn(string $flag, array $attrs = []): bool
    {
        // Override de ambiente (harness de teste / CI) — consultado ANTES do
        // GrowthBook DE PROPOSITO: o harness precisa ser deterministico mesmo
        // quando o SDK esta acessivel e responde outra coisa.
        //
        // Inerte em producao (guarda dentro de forcedOn) e inerte sem a env.
        // Ver config/feature-flags.php pro porque.
        if ($this->forcedOn($flag)) {
            return true;
        }

        try {
            $features = $this->getFeatures();

            // Fallback offline-safe: usar o default seguro quando o GrowthBook
            // está inacessível (null) OU quando ele NÃO conhece esta flag
            // (features vazio / flag ausente). Sem o `array_key_exists`, quando
            // o GrowthBook do CT 100 cai / responde non-2xx / não tem a flag
            // definida, getFeatures() devolve [] (não null) e $gb->isOn()
            // retorna false silenciosamente — derrubando v2 (tela React de
            // venda) pro Blade legado pra TODOS os business, ignorando o
            // fallbackDefaults=true. Catalogado 2026-06-04 (tela /sells/create
            // do Martinho reverteu pro layout antigo).
            if ($features === null || ! array_key_exists($flag, $features)) {
                return $this->fallback($flag);
            }

            $gb = Growthbook::create()
                ->withFeatures($features)
                ->withAttributes($attrs);

            return $gb->isOn($flag);
        } catch (Throwable $e) {
            Log::warning('FeatureFlagService: erro ao avaliar flag, usando fallback', [
                'flag' => $flag,
                'error' => $e->getMessage(),
            ]);
            return $this->fallback($flag);
        }
    }

    /**
     * Limpa cache local — útil pra forçar refresh imediato após toggle no UI
     * GrowthBook (TTL padrão 60s pode ser longo demais em emergência).
     */
    public function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    private function getFeatures(): ?array
    {
        // env() primeiro (testes usam putenv); config() quando o config está
        // cacheado em produção e env() vem vazio — ver config/feature-flags.php.
        $sdkKey = (string) (env('GROWTHBOOK_SDK_KEY') ?: config('feature-flags.growthbook.sdk_key', ''));
        $apiHost = (string) (env('GROWTHBOOK_API_HOST') ?: config('feature-flags.growthbook.api_host', ''));

        if ($sdkKey === '' || $apiHost === '') {
            return null;
        }

        return Cache::remember(self::CACHE_KEY, self::CACHE_TTL_SECONDS, function () use ($sdkKey, $apiHost) {
            $url = rtrim($apiHost, '/') . '/api/features/' . $sdkKey;

            $response = Http::timeout(self::FETCH_TIMEOUT_SECONDS)->get($url);
            if (! $response->successful()) {
                Log::warning('FeatureFlagService: GrowthBook respondeu não-2xx', [
                    'status' => $response->status(),
                ]);
                return [];
            }

            return (array) $response->json('features', []);
        });
    }

    /**
     * Override por ambiente — permite que uma tela atras de flag ENTRE num
     * gate automatizado (visual-regression, e2e) sem depender do GrowthBook,
     * que nao existe no runner.
     *
     * FAIL-CLOSED EM PRODUCAO: mesmo com a env preenchida, retorna false la.
     * Mesma guarda dupla do VISREG_FREEZE_CLOCK (AppServiceProvider:66 +
     * layouts/inertia.blade.php:34 + VisregStateMiddleware:69) — "nunca em
     * producao E so com a env, que so existe no .env do job".
     *
     * NAO substitui $fallbackDefaults: aquele array liga a flag pra TODOS os
     * business em producao (decisao de cutover do [W]); este caminho e inerte
     * la. Sao alavancas diferentes de proposito.
     */
    private function forcedOn(string $flag): bool
    {
        if (app()->isProduction()) {
            return false;
        }

        $raw = config('feature-flags.forced_on', '');

        if (! is_string($raw) || trim($raw) === '') {
            return false;
        }

        foreach (explode(',', $raw) as $forced) {
            if (trim($forced) === $flag) {
                return true;
            }
        }

        return false;
    }

    private function fallback(string $flag): bool
    {
        return $this->fallbackDefaults[$flag] ?? false;
    }
}
