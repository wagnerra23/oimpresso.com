<?php

declare(strict_types=1);

namespace Modules\Jana\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Jana\Services\CharterHealthChecker;
use Modules\Jana\Services\Mcp\Ct100CircuitBreaker;
use Modules\Jana\Services\TaskRegistry\HitlEscalationService;

/**
 * Sentinela operacional da Jana + Constituição v2.
 *
 * A cadência NÃO se declara aqui — ela apodrece. O oráculo é `php artisan schedule:list`
 * (§5 2026-07-17); medido em prod 2026-09-03, são DUAS entradas: `0 6 * * *` e
 * `7 * * * *`. A contagem de checks tampouco: quem se auto-reporta é a `$description`.
 * (A redação anterior dizia "5 checks SQL rodam 1×/dia" — errada nos dois eixos.)
 * Output: tabela no stdout + log estruturado.
 * Exit code: 0 se tudo OK, 1 se qualquer check falhou (cron alerta por email).
 *
 * Checks:
 *   1. Multi-tenant Tier 0 (ADR 0093) — orfãos business_id IS NULL
 *   1b. Sells value sanity (incidente "Guilherme" 2026-06-05) — venda com
 *       final_total > total_before_tax+tax+shipping = valor corrompido (num_uf).
 *       Detecção-only; correção human-gated via sells:final-total-audit.
 *   2. Brief uptime (S1) — ≥1 brief gerado nas últimas 24h
 *   3. Custo Brain B 24h — alvo ≤ R$ [redacted Tier 0]/dia
 *   4. PII leak detection (COPI-43) — mensagens user com regex CPF/email
 *   5. ProfileDistiller drift (COPI-26) — profiles >7d sem regenerar
 *   6. Procedure drift (US-COPI-092) — hash deployed vs migration canônica
 *   7. Spec ID drift (ADR 0134) — colisão DB↔SPEC.md (mesmo ID, title diferente)
 *   8. Whatsapp media pending 1h (Guardião 6 Camada 6) — mídia órfã > 1h
 *   8b. Whatsapp inbound flow (sentinela de fluxo real · incidente 2026-06-16
 *       #2726) — canal ativo, com histórico E que se diz SAUDÁVEL, cujo último
 *       inbound passou de Nh em horário comercial = ALERTA. A classe que ele
 *       cobre sozinho é a do #2726: `channel_health` dizendo 'healthy' enquanto
 *       o recebimento está morto. Canal já CAÍDO fica de fora desde 2026-09-08
 *       — esse fato tem dono (whatsapp:channel-health-snapshot, ADR 0288, que
 *       alerta 1×/streak e chega no humano), e re-alarmá-lo aqui saturava o exit
 *       code deste comando (2 canais biz=1 caídos desde julho mantinham exit 1
 *       em toda execução em horário comercial).
 *   8c. Whatsapp inbound canary (auto-teste do alarme · Fase 1 perda-zero) — lê
 *       o último tick do cron `whatsapp:webhook-canary`; stale/falha em horário
 *       comercial = ALERTA. Prova que a VIA responde 200 E que o monitor não
 *       apodreceu mentindo verde (raiz do #2726).
 *   9. MCP webhook 5xx 2h (US-FIN-043 incident 2026-05-21) — webhook GitHub
 *      retornando 5xx nas últimas 2h indica drift no DB sync (tasks/memory)
 *  10. Memoria recall backend (resiliência Meilisearch) — MCP/Meilisearch
 *      reachable; alerta ANTES da degradação silenciosa (chat responde sem
 *      recall, NÃO estoura 500). McpMemoriaDriver já degrada gracioso.
 *  10e. Langfuse trace uptime 24h (US-COPI-138) — chegou trace no Langfuse nas
 *      últimas 24h? Espelha brief_uptime_24h (2). Onde o observability_pipeline
 *      do jana:system-audit mede a VIA (servidor responde /health 200?), este
 *      mede o FLUXO — Langfuse de pé recebendo ZERO trace devolve 200 e pinta
 *      verde. Mesmo par de 8c (canário=VIA) vs 8b (inbound_flow=RESULTADO).
 *  10d. MCP index sync gap (handoff 2026-07-05 next_step #3) — doc canônico
 *      no git AUSENTE de mcp_memory_documents OU vivo sem heartbeat de sync
 *      (indexed_at >7d). Classe do incidente BRIEFINGs: -11pp recall@5
 *      invisível por semanas (#3815). Fonte única: slugsEsperados() do sync.
 *  10g. LLM provider quota (incidente 2026-08-31→09-02) — a conta do provedor está
 *      sem crédito? Sonda o oráculo e lê o enum `error.type`/`error.code`. Fecha o
 *      buraco em que `brief_uptime_24h` dizia STALE e `custo_brain_b_24h` pintava
 *      VERDE com R$ 0,00 (custo zero por provedor morto passa no teto "custo <= X"),
 *      sem nenhum check NOMEAR a causa. `sem-credito` vira task HITL pro [W].
 *  10f. MCP token sem gate (incidente 2026-07-28) — user com token MCP ativo
 *      (não revogado/expirado) que NÃO tem a permission `jana.mcp.use` que o
 *      McpAuthMiddleware exige. Toda chamada dele vira 403. A classe ficou
 *      INVISÍVEL por ~6h porque o cache do Spatie segurava o estado antigo.
 *  10g. ct100_reachability (incidente 2026-09-02) — mcp, langfuse e meilisearch
 *      moram na MESMA máquina: 2+ fora ao mesmo tempo é UM fato ("CT 100 fora
 *      desde X"), não N investigações. Não sonda nada — correlaciona o que os
 *      donos de cada sinal mediram neste run e rebaixa a advisory os sintomas
 *      que a causa raiz explica.
 *  10h. schedule_comando_fantasma (2026-09-09) — comando AGENDADO que não existe no
 *      `Artisan::all()`, e agendamento DUPLICADO (mesmo comando+args+cron 2×). Vive
 *      aqui, e não no CI, porque vários providers agendam sob `if ($env === 'live')`:
 *      um teste com app.env=testing enumeraria meio schedule e nasceria MUDO. Achou 2
 *      defeitos vivos no dia em que nasceu — um cron morto há meses (410 exceptions,
 *      alerta de assinatura nunca enviado) e 8 pares duplicados.
 *  11. Lesson ledger graduation (ADVISORY · Reflexion runtime) — toda lição de
 *      operação em LICOES-OPERACAO.md nasceu graduada (MEC→check / JULG→regra);
 *      acende amarelo se há entrada malformada ou `status:pendente`.
 *  11b. governanca_graduation_ratio (ADVISORY) — espelha (11) pros 2 ledgers.
 *  11c. protocol_freshness (ADVISORY · espelha review-freshness #2078) — UC das
 *      telas canon (uc-registry.json) amarrado a GUARD Pest `uc-<id>`; acende UC
 *      sem cobertura / GUARD sumido / charter ausente / UC morto. Ratchet baseline.
 *  12-17. Charter/loop health (ADVISORY · CharterHealthChecker, PROTOCOL §6) —
 *      charter_missing, charter_stale (>90d), charter_refs_broken,
 *      charter_method_missing, readme_handoff_block_missing (L-18),
 *      design_return_skipped (retorno §10.2 atrás do SYNC_LOG · G4).
 *      Reportam mas NÃO falham o exit code nem o ALERT de cron (viram
 *      ratchet depois que o baseline de charters existir).
 *
 * Uso:
 *   php artisan jana:health-check
 *   php artisan jana:health-check --json (output machine-readable)
 *   php artisan jana:health-check --notify (escreve em log alert)
 */
class HealthCheckCommand extends Command
{
    protected $signature = 'jana:health-check
                            {--json : Output JSON em vez de tabela}
                            {--notify : Loga ALERT em jana-health channel se algo falhou}';

    protected $description = 'Health check diário Jana + Constituição v2 (12 checks DUROS + distiller_freshness advisory + ledger de lições + charter/loop advisory)';

    /**
     * Margem de segurança da invariante de valor (check 1b). Desconto só REDUZ;
     * acima de (total_before_tax + tax + shipping) × margem = valor corrompido.
     * 1.5 evita falso-positivo por arredondamento/edge. Const compartilhada entre
     * o SQL (whereRaw) e o predicado puro `valueExceedsCeiling` — não divergem.
     */
    public const VALUE_SANITY_MARGIN = 1.5;

    /**
     * Estados de `channels.channel_health` que significam "o canal está FORA".
     *
     * Espelha `ChannelHealthSnapshotCommand::DOWN_HEALTHS` (ADR 0288), que é o DONO
     * desse fato — ele alerta 1×/streak por 3 sinks. O check 8b usa esta lista pra NÃO
     * re-alarmar o que aquele já cobre (ver evaluateInboundFlow). Conferido idêntico
     * em 2026-09-08; a cópia existe porque `evaluateInboundFlow` é estática PURA e não
     * pode depender de o módulo Whatsapp estar carregado.
     *
     * Duas listas em módulos diferentes é drift em potencial. Se divergirem, o sintoma
     * é barulhento, não silencioso: 8b volta a duplicar o alarme do 0288.
     */
    public const SAUDE_CANAL_CAIDA = ['disconnected', 'banned', 'degraded'];

    /**
     * Predicado puro da invariante de valor do check 1b (incidente "Guilherme").
     * Fonte da verdade do contrato — o SQL do check espelha esta regra via a mesma
     * const. Testável sem DB (contrato, não tautologia da implementação).
     */
    public static function valueExceedsCeiling(
        float $finalTotal,
        float $totalBeforeTax,
        float $tax = 0.0,
        float $shipping = 0.0,
    ): bool {
        if ($totalBeforeTax <= 0 || $finalTotal <= 0) {
            return false;
        }
        $ceiling = ($totalBeforeTax + $tax + $shipping) * self::VALUE_SANITY_MARGIN;

        return $finalTotal > $ceiling;
    }

    public function handle(): int
    {
        $checks = [
            $this->checkMultiTenant(),
            $this->checkSellsValueSanity(),
            $this->checkBriefUptime(),
            $this->checkCustoBrainB(),
            $this->checkPiiLeak(),
            $this->checkProfileDrift(),
            $this->checkDistillerFreshness(),
            $this->checkProcedureDrift(),
            $this->checkSpecIdDrift(),
            $this->checkWhatsappMediaPending1h(),
            $this->checkWhatsappInboundFlow(),
            $this->checkWhatsappInboundCanary(),
            $this->checkMcpWebhookHealth2h(),
            $this->checkMemoriaRecallBackend(),
            $this->checkLangfuseTraceUptime24h(),
            $this->checkOnlineEvalScoreUptime7d(),
            $this->checkLlmProviderQuota(),
            $this->checkIaFora(),
            $this->checkDbWriteCanary(),
            $this->checkDbStorageQuota(),
            $this->checkMcpIndexSyncGap(),
            $this->checkMcpTokenSemPermission(),
            $this->checkScheduleFantasma(),
            $this->checkLessonLedgerGraduation(),
            $this->checkGovernancaGraduationRatio(),
            $this->checkProtocolFreshness(),
            // Charter health (advisory — não falha exit/cron). PROTOCOL §6.
            ...CharterHealthChecker::fromApp()->checks(),
        ];

        // Consolida as pernas CT 100 num veredito só. NÃO sonda nada de novo:
        // lê o que os donos de cada sinal já mediram neste mesmo run.
        $checks = self::consolidateCt100($checks, Ct100CircuitBreaker::healthLeg());

        // Advisory checks (charter) reportam mas não derrubam o exit code:
        // contam como "ok" pro gate enquanto não viram ratchet.
        $allOk = self::allChecksOk($checks);

        if ($this->option('json')) {
            $this->line(json_encode([
                'ok' => $allOk,
                'checked_at' => now()->toIso8601String(),
                'checks' => $checks,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        } else {
            $this->renderTable($checks, $allOk);
        }

        // Log estruturado pra Kibana/Datadog/grep posterior
        Log::channel('single')->info('jana:health-check', [
            'ok' => $allOk,
            'checks' => collect($checks)->mapWithKeys(fn ($c) => [
                $c['name'] => [
                    'ok' => $c['ok'],
                    'value' => $c['value'],
                    'threshold' => $c['threshold'] ?? null,
                ],
            ])->toArray(),
        ]);

        if ($this->option('notify') && ! $allOk) {
            // Só falha DURA (não-advisory) dispara o ALERT de cron.
            $failed = collect($checks)
                ->filter(fn ($c) => ! $c['ok'] && ! ($c['advisory'] ?? false))
                ->pluck('name')->implode(', ');
            Log::channel('single')->error("jana:health-check ALERT — falhou: {$failed}");
        }

        return $allOk ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Veredito do gate: OK a menos que algum check NÃO-advisory tenha ok=false.
     * Extraído pra ser testável SEM DB (bite-test SentinelBiteTest) — prova que o
     * exit code RESPONDE ao estado dos checks, não é constante (auditoria de
     * sentinelas 2026-06-20). A regra advisory é a parte sutil: advisory false NÃO
     * derruba o gate; check duro false derruba.
     */
    public static function allChecksOk(array $checks): bool
    {
        return collect($checks)->every(fn ($c) => ($c['ok'] ?? false) || ($c['advisory'] ?? false));
    }

    /**
     * Check 10g — `ct100_reachability`: UM veredito no lugar de N sintomas.
     *
     * PROBLEMA (medido 2026-09-02): o CT 100 caiu ~27-28/08 e a tabela do
     * health-check passou a mostrar sintomas soltos — `memoria_recall_backend`
     * down, `langfuse_trace_uptime_24h` inacessível — cada um pedindo
     * investigação própria, nenhum dizendo a única coisa que importa: *a máquina
     * caiu*. Um operador lendo três linhas vermelhas de três serviços persegue
     * três causas.
     *
     * POR QUE ISTO NÃO É UM 4º PROBE (a régua já tem dono — §5 2026-07-09):
     * este método não fala com a rede. Ele CORRELACIONA o que os donos de cada
     * sinal já mediram no mesmo run — `memoria_recall_backend` é o dono do MCP,
     * o probe do Langfuse é o dono do Langfuse — mais a perna meilisearch/sync,
     * que vem do `Ct100CircuitBreaker` porque quem de fato atravessa aquele
     * caminho é o cron de 5min (288x/dia), não um health-check diário.
     *
     * REGRA DO VEREDITO — 2 de N: um serviço fora é problema DELE (o dono
     * continua duro e reporta sozinho). Dois ou mais fora ao mesmo tempo é o
     * host, não os serviços. Só nesse caso a consolidação acontece: nasce
     * `ct100_reachability` DURO (pagina) e os sintomas que ele explica viram
     * advisory — deixam de pedir investigação separada sem sumir da tabela.
     *
     * O QUE FICA DE FORA, e é decisão, não esquecimento: `mcp_webhook_5xx_2h`
     * NÃO é perna. Ele pergunta ao GitHub quais entregas voltaram 5xx — mede a
     * leitura que o GitHub tem do webhook, não se o CT 100 atende. Entrega que
     * nem conectou não é 5xx, então ele pode ficar verde com o CT 100 no chão.
     * ⚠️ Isso é leitura da semântica da API, ainda NÃO medido contra as
     * entregas reais; se alguém medir e mostrar 5xx durante esta queda, ele vira
     * perna com uma linha.
     *
     * @param  array<int, array<string, mixed>>  $checks
     * @param  array{service: string, reachable: ?bool, since: ?string}  $syncLeg
     * @return array<int, array<string, mixed>>
     */
    public static function consolidateCt100(array $checks, array $syncLeg): array
    {
        $name = 'ct100_reachability';
        $threshold = '< 2 serviços fora';

        // Pernas medidas: `reachable === null` = não medido (dev/CI, skip) e é
        // ignorado — ausência de medição nunca vira estado do objeto medido.
        $pernas = [];
        foreach ($checks as $idx => $c) {
            $leg = $c['ct100'] ?? null;
            if (is_array($leg) && isset($leg['service']) && ($leg['reachable'] ?? null) !== null) {
                $pernas[] = ['idx' => $idx, 'service' => (string) $leg['service'], 'up' => (bool) $leg['reachable']];
            }
        }
        if (($syncLeg['reachable'] ?? null) !== null) {
            $pernas[] = ['idx' => null, 'service' => (string) $syncLeg['service'], 'up' => (bool) $syncLeg['reachable']];
        }

        $fora = array_values(array_filter($pernas, fn ($p) => ! $p['up']));
        $nomes = implode(', ', array_map(fn ($p) => $p['service'], $fora));

        if ($pernas === []) {
            $checks[] = [
                'name' => $name, 'ok' => true, 'value' => 'n/a', 'threshold' => $threshold,
                'message' => 'Skipped (nenhuma perna CT 100 medida neste runtime — dev/CI)',
            ];

            return $checks;
        }

        if (count($fora) < 2) {
            $checks[] = [
                'name' => $name,
                'ok' => true,
                'value' => count($fora) === 0 ? 'up' : 'parcial',
                'threshold' => $threshold,
                'message' => count($fora) === 0
                    ? sprintf('CT 100 alcançável nas %d perna(s) medida(s)', count($pernas))
                    : "Só {$nomes} fora — problema do serviço, não do host (o check dono dele reporta)",
            ];

            return $checks;
        }

        // Início da série: quem tem resolução é o cron de 5min. Sem registro dele
        // NÃO se inventa "desde agora" — diz-se que não foi registrado.
        $desde = is_string($syncLeg['since'] ?? null) && $syncLeg['since'] !== ''
            ? $syncLeg['since']
            : null;

        foreach ($fora as $p) {
            if ($p['idx'] !== null) {
                $checks[$p['idx']]['advisory'] = true;
                $checks[$p['idx']]['message'] = (string) ($checks[$p['idx']]['message'] ?? '')
                    . ' [causa raiz em ct100_reachability — não investigar isolado]';
            }
        }

        $checks[] = [
            'name' => $name,
            'ok' => false,
            'value' => 'down',
            'threshold' => $threshold,
            'message' => sprintf(
                'ALERTA: CT 100 fora %s — %d de %d serviços inacessíveis (%s). '
                . 'Sync de memória e recall param até voltar. 1a hipótese é o CABO DE REDE '
                . '(hardware conhecido): memory/requisitos/Infra/RUNBOOK-acesso-ct100.md',
                $desde !== null ? "desde {$desde}" : '(início não registrado pelo cron do sync)',
                count($fora),
                count($pernas),
                $nomes,
            ),
        ];

        return $checks;
    }

    /**
     * Check 1 — Multi-tenant Tier 0 (ADR 0093 IRREVOGÁVEL).
     * Vazar business_id é o pior bug possível. Tolerância: 0.
     */
    protected function checkMultiTenant(): array
    {
        $tabelas = ['jana_memoria_facts', 'jana_business_profile', 'jana_mensagens'];
        $orfaos = 0;
        $detalhes = [];

        foreach ($tabelas as $tabela) {
            try {
                $count = DB::table($tabela)->whereNull('business_id')->count();
                if ($count > 0) {
                    $detalhes[] = "{$tabela}: {$count} órfãos";
                }
                $orfaos += $count;
            } catch (\Throwable $e) {
                $detalhes[] = "{$tabela}: ERRO ({$e->getMessage()})";
            }
        }

        return [
            'name' => 'multi_tenant_isolation',
            'ok' => $orfaos === 0,
            'value' => $orfaos,
            'threshold' => 0,
            'message' => $orfaos === 0
                ? 'Zero órfãos business_id IS NULL'
                : 'ALERTA Tier 0: ' . implode(' · ', $detalhes),
        ];
    }

    /**
     * Check 1b — Sanidade de VALOR em vendas (sensor do incidente "Guilherme" 2026-06-05).
     *
     * Invariante dura: `final_total` NUNCA pode exceder
     * `total_before_tax + tax_amount + shipping_charges` — desconto só REDUZ o total,
     * jamais aumenta. Qualquer venda que viole isso tem valor corrompido (caso canônico:
     * `Util::num_uf` strippando o ponto decimal de total fracionado → final_total inflado
     * ~×100.000). Fator 1.5 de margem evita falso-positivo por arredondamento/edge.
     *
     * Por que existe: no incidente 2026-06-05 o erro só foi descoberto 8 dias depois,
     * quando o cliente (Guilherme/Larissa) reportou no WhatsApp — apesar de a lógica de
     * detecção JÁ existir no `App\Console\Commands\SellsFinalTotalAuditCommand` (Heurística A),
     * que ninguém roda diariamente. Este check pluga essa detecção no sentinela 06:00 BRT:
     * o valor corrompido se auto-identifica em ≤24h, ANTES do cliente perceber.
     *
     * DETECÇÃO-ONLY (read-only). A CORREÇÃO permanece human-gated per Regra Mestre Tier 0
     * (`memory/proibicoes.md` §"CÁLCULO DE VALOR ou ESTOQUE") — via `sells:final-total-audit`
     * com dupla confirmação + antes→depois + aprovação humana.
     *
     * @see app/Console/Commands/SellsFinalTotalAuditCommand.php (correção per-row)
     * @see memory/sessions/2026-06-05-veiculo-na-venda-e-incidente-numuf-valor-inflado.md
     */
    protected function checkSellsValueSanity(): array
    {
        try {
            $schema = \Illuminate\Support\Facades\Schema::class;
            if (! $schema::hasTable('transactions') || ! $schema::hasColumn('transactions', 'final_total')) {
                return [
                    'name' => 'sells_value_sanity',
                    'ok' => true,
                    'value' => 'n/a',
                    'threshold' => 0,
                    'message' => 'Tabela transactions ausente — UltimatePOS core não instalado',
                ];
            }

            // Janela 48h pra cobrir vendas da véspera (cron 06:00). Invariante:
            // final_total ≤ (total_before_tax + tax + shipping). Violação = corrupção.
            $base = DB::table('transactions')
                ->where('type', 'sell')
                ->where('created_at', '>=', now()->subHours(48))
                ->where('total_before_tax', '>', 0)
                ->where('final_total', '>', 0)
                ->whereRaw(
                    'final_total > (total_before_tax + COALESCE(tax_amount, 0) + COALESCE(shipping_charges, 0)) * ?',
                    [self::VALUE_SANITY_MARGIN],
                );

            $count = (int) (clone $base)->count();

            if ($count === 0) {
                return [
                    'name' => 'sells_value_sanity',
                    'ok' => true,
                    'value' => 0,
                    'threshold' => 0,
                    'message' => 'Zero vendas com final_total acima do teto (invariante de desconto OK)',
                ];
            }

            // Enriquecimento do alerta: quais businesses + pior exemplo (sem expor PII/valor literal).
            $bizAfetados = (clone $base)
                ->select('business_id', DB::raw('COUNT(*) as qtd'))
                ->groupBy('business_id')
                ->orderByDesc('qtd')
                ->get()
                ->map(fn ($r) => "biz={$r->business_id}({$r->qtd})")
                ->implode(', ');

            return [
                'name' => 'sells_value_sanity',
                'ok' => false,
                'value' => $count,
                'threshold' => 0,
                'message' => "ALERTA Tier 0 VALOR: {$count} venda(s) 48h com final_total > teto — {$bizAfetados}. "
                    . 'Rode `sells:final-total-audit --business=<id>` (DRY-RUN) p/ diagnóstico. Correção é human-gated (Regra Mestre).',
            ];
        } catch (\Throwable $e) {
            return [
                'name' => 'sells_value_sanity',
                'ok' => false,
                'value' => null,
                'threshold' => 0,
                'message' => 'ERRO: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Check 2 — Brief uptime (Sprint 1 L7).
     * Esperado: ≥1 brief gerado nas últimas 24h (cron 6×/dia ideal).
     */
    protected function checkBriefUptime(): array
    {
        try {
            $count = DB::table('mcp_briefs')->where('generated_at', '>', now()->subHours(24))->count();
            $ultimo = DB::table('mcp_briefs')->max('generated_at');
            $threshold = 1; // mínimo 1 nas últimas 24h

            return [
                'name' => 'brief_uptime_24h',
                'ok' => $count >= $threshold,
                'value' => $count,
                'threshold' => ">= {$threshold}",
                'message' => $count >= $threshold
                    ? "{$count} briefs gerados em 24h (último: {$ultimo})"
                    : "STALE: último brief em {$ultimo}",
            ];
        } catch (\Throwable $e) {
            return [
                'name' => 'brief_uptime_24h',
                'ok' => false,
                'value' => null,
                'threshold' => '>= 1',
                'message' => 'ERRO: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Check 3 — Custo Brain B nas últimas 24h.
     * Alvo: ≤ R$ [redacted Tier 0]/dia em produção atual.
     * Pricing gpt-4o-mini: $0.15/1M input + $0.60/1M output → R$ ~5 = 1M tokens/dia.
     */
    protected function checkCustoBrainB(): array
    {
        try {
            // Cotação USD→BRL aproximada (atualizar se mudar muito)
            $usdBrl = 5.0;
            $tokensIn = (int) DB::table('jana_mensagens')
                ->where('created_at', '>', now()->subHours(24))
                ->sum('tokens_in');
            $tokensOut = (int) DB::table('jana_mensagens')
                ->where('created_at', '>', now()->subHours(24))
                ->sum('tokens_out');

            $custoUsd = ($tokensIn * 0.15 / 1_000_000) + ($tokensOut * 0.60 / 1_000_000);
            $custoBrl = $custoUsd * $usdBrl;
            $threshold = 5.0; // R$/dia

            return [
                'name' => 'custo_brain_b_24h',
                'ok' => $custoBrl <= $threshold,
                'value' => round($custoBrl, 2),
                'threshold' => "<= R\$ {$threshold}",
                'message' => sprintf(
                    'R$ %.2f (in=%s out=%s tokens)',
                    $custoBrl, number_format($tokensIn), number_format($tokensOut)
                ),
            ];
        } catch (\Throwable $e) {
            return [
                'name' => 'custo_brain_b_24h',
                'ok' => false,
                'value' => null,
                'threshold' => '<= R$ [redacted Tier 0]',
                'message' => 'ERRO: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Check 4 — PII leak detection nas mensagens persistidas.
     * Detecta CPF formatado, email, telefone BR em mensagens user role.
     * Espera-se ZERO PII em respostas assistant (PII redactor PR #126+#127).
     * Tolerância em mensagens user: dados reais OK (LGPD permite armazenar
     * com consentimento do tenant), só alerta se >100/dia (sinal de uso anormal).
     */
    protected function checkPiiLeak(): array
    {
        try {
            // Conta mensagens assistant com PII (deveria ser zero)
            $piiInAssistant = DB::table('jana_mensagens')
                ->where('role', 'assistant')
                ->where('created_at', '>', now()->subHours(24))
                ->where(function ($q) {
                    $q->where('content', 'REGEXP', '[0-9]{3}\\.[0-9]{3}\\.[0-9]{3}-[0-9]{2}')
                      ->orWhere('content', 'REGEXP', '[0-9]{2}\\.[0-9]{3}\\.[0-9]{3}/[0-9]{4}-[0-9]{2}');
                })
                ->count();

            return [
                'name' => 'pii_leak_in_assistant_responses',
                'ok' => $piiInAssistant === 0,
                'value' => $piiInAssistant,
                'threshold' => 0,
                'message' => $piiInAssistant === 0
                    ? 'Zero CPF/CNPJ ecoado pelo LLM em 24h'
                    : "ALERTA LGPD: {$piiInAssistant} respostas assistant com CPF/CNPJ exposto",
            ];
        } catch (\Throwable $e) {
            return [
                'name' => 'pii_leak_in_assistant_responses',
                'ok' => false,
                'value' => null,
                'threshold' => 0,
                'message' => 'ERRO: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Check 5 — ProfileDistiller drift.
     * Profiles devem ser regenerados pelo job diário (max 7d sem regen).
     */
    protected function checkProfileDrift(): array
    {
        try {
            $stale = DB::table('jana_business_profile')
                ->where('gerado_em', '<', now()->subDays(7))
                ->count();

            return [
                'name' => 'profile_distiller_drift',
                'ok' => $stale === 0,
                'value' => $stale,
                'threshold' => 0,
                'message' => $stale === 0
                    ? 'Todos profiles regenerados nos últimos 7d'
                    : "STALE: {$stale} profiles >7d sem regenerar",
            ];
        } catch (\Throwable $e) {
            return [
                'name' => 'profile_distiller_drift',
                'ok' => false,
                'value' => null,
                'threshold' => 0,
                'message' => 'ERRO: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Check 5b — Distiller freshness (ADR 0291 D-D · peça 3 do keystone SDD×memória).
     *
     * Gêmeo de RUNTIME da métrica `distiller_freshness` do sdd-scorecard. Lá (commitado,
     * determinístico) a staleness é medida contra a data-git do doc mais novo do
     * módulo; AQUI (runtime, não-commitado) o alarme usa "hoje" — espelha
     * checkProfileDrift (`gerado_em` < now()->subDays(7)). Conta portas
     * memory/requisitos/<Mod>/BRIEFING.md cujo `distilled_at` ficou > 7d vs agora.
     *
     * Anti-stale: SKIP (ok) enquanto NENHUMA porta tiver `distilled_at` — o distiller
     * (PR-C) só roda em prod sob gate Wagner/CT100; não acende vermelho antes do 1º
     * carimbo. ADVISORY desde 2026-08-26 ([ADR 0380], errata da 0292): reporta na
     * tabela e no --json, mas NÃO derruba o exit/cron. Motivo medido: o remédio que a
     * mensagem nomeava não é executável em prod — o write é file_put_contents na árvore
     * deployada, sem git, e o deploy seguinte reseta (cron re-comentado em #3545 após
     * ~500 reescritas perdidas). E o vermelho perpétuo afogava a sentinela HORÁRIA de
     * inbound WhatsApp (#2726), que loga o ALERT no mesmo formato.
     *
     * @see Modules/Jana/Services/Memoria/DistillerModuloVerdade.php (PR-C — escreve o carimbo)
     */
    protected function checkDistillerFreshness(): array
    {
        $name = 'distiller_freshness';
        $reqDir = base_path('memory/requisitos');
        if (! is_dir($reqDir)) {
            return [
                'name' => $name, 'ok' => true, 'value' => 'n/a', 'threshold' => '<= 7d', 'advisory' => true,
                'message' => 'Skipped (memory/requisitos/ ausente)',
            ];
        }

        $contents = array_map(
            static fn ($f) => (string) @file_get_contents($f),
            glob($reqDir . '/*/BRIEFING.md') ?: [],
        );
        $r = self::distillerFreshnessStats($contents, now()->toDateString());

        if ($r['stamped'] === 0) {
            return [
                'name' => $name, 'ok' => true, 'value' => 'n/a', 'threshold' => '<= 7d', 'advisory' => true,
                'message' => 'Skipped (nenhuma porta com distilled_at — distiller não rodou; gate Wagner/CT100 · ADR 0291 D-D)',
            ];
        }

        return [
            'name' => $name,
            'advisory' => true,
            'ok' => $r['stale'] === 0,
            'value' => $r['stale'],
            'threshold' => 0,
            'message' => $r['stale'] === 0
                ? "Todas as {$r['stamped']} portas destiladas frescas (<= 7d)"
                : "STALE: {$r['stale']}/{$r['stamped']} portas com distilled_at > 7d (mais velha: {$r['stalest_days']}d) — destilação real é gateada (venue git-backed + skim, #3545); NÃO rodar --all",
        ];
    }

    /**
     * Estatística pura de frescor das portas (testável sem filesystem — espelha
     * parseLessonLedger). Parseia `distilled_at:` do frontmatter de cada conteúdo
     * de BRIEFING e conta carimbadas + as que ficaram > $staleDays vs $now.
     *
     * @param  array<int, string>  $briefingContents  conteúdo de cada BRIEFING.md
     * @return array{total:int, stamped:int, stale:int, stalest_days:int}
     */
    public static function distillerFreshnessStats(array $briefingContents, string $now, int $staleDays = 7): array
    {
        $reference = \Carbon\Carbon::parse($now);
        $cutoff = $reference->copy()->subDays($staleDays);
        $stamped = 0;
        $stale = 0;
        $stalestDays = 0;

        foreach ($briefingContents as $content) {
            if (! preg_match('/^distilled_at:\s*["\']?(\d{4}-\d{2}-\d{2})/m', (string) $content, $m)) {
                continue;
            }
            $stamped++;
            $date = \Carbon\Carbon::parse($m[1]);
            if ($date->lt($cutoff)) {
                $stale++;
                $stalestDays = max($stalestDays, (int) $date->diffInDays($reference));
            }
        }

        return ['total' => count($briefingContents), 'stamped' => $stamped, 'stale' => $stale, 'stalest_days' => $stalestDays];
    }

    /**
     * Check 6 — Procedure drift (US-COPI-092).
     * Compara hash do procedure deployed vs migration canônica.
     * Falha se alguém rodou DDL direto em prod sem migration (ADR 0094 §5 SoC brutal).
     * Skipped em drivers não-MySQL (SQLite CI).
     */
    protected function checkProcedureDrift(): array
    {
        if (DB::getDriverName() !== 'mysql') {
            return [
                'name' => 'procedure_drift',
                'ok' => true,
                'value' => 'n/a',
                'threshold' => 'mysql only',
                'message' => 'Skipped (driver não-MySQL)',
            ];
        }

        try {
            $migrationFile = base_path(
                'database/migrations/2026_05_07_120000_fix_brief_aggregator_in_flight_adrs_activity.php'
            );

            $content = file_get_contents($migrationFile);
            preg_match("/<<<'SQL'\n(.+?)SQL\)/s", $content, $m);
            $canonicalSql = $m[1] ?? '';

            $rows = DB::select('SHOW CREATE PROCEDURE refresh_brief_inputs_cache');
            $deployedSql = $rows[0]->{'Create Procedure'} ?? '';

            // MySQL's SHOW CREATE PROCEDURE backtick-quotes the routine name +
            // identifiers (`CREATE ... PROCEDURE `refresh_brief_inputs_cache`()`),
            // while the migration source declares them bare (`CREATE PROCEDURE
            // refresh_brief_inputs_cache()`). Backtick quoting is never semantic, so
            // strip DEFINER first (its regex anchors on backticks) THEN drop the
            // remaining backticks on both sides — otherwise identical DDL reads as
            // drift forever (false positive US-COPI-092, caught in prod 2026-06-20).
            $normalize = static fn (string $sql): string => preg_replace(
                '/\s+/',
                ' ',
                strtolower(str_replace(
                    '`',
                    '',
                    preg_replace('/DEFINER\s*=\s*`[^`]*`@`[^`]*`\s*/i', '', trim($sql))
                ))
            );

            $drifted = md5($normalize($canonicalSql)) !== md5($normalize($deployedSql));

            return [
                'name' => 'procedure_drift',
                'ok' => ! $drifted,
                'value' => $drifted ? 'DRIFT' : 'OK',
                'threshold' => 'match',
                'message' => $drifted
                    ? 'ALERTA: refresh_brief_inputs_cache divergiu da migration — crie migration pra sincronizar'
                    : 'refresh_brief_inputs_cache bate com migration canônica',
            ];
        } catch (\Throwable $e) {
            return [
                'name' => 'procedure_drift',
                'ok' => false,
                'value' => null,
                'threshold' => 'match',
                'message' => 'ERRO: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Check 7 — Spec ID drift (ADR 0134).
     * Detecta colisões duras entre DB MCP e SPEC.md (mesmo ID, title diferente).
     *
     * Caso recorrente: alguém detalha placeholder bullet "- US-XX-NNN — X" no SPEC,
     * mas `tasks-create` já criou US-XX-NNN no DB com title diferente em outra sessão.
     * Próximo git push do SPEC → conflito UNIQUE no webhook sync.
     *
     * Prevenção: TaskCrudService::gerarProximoIdCanonical agora lê headers E bullets
     * (2026-05-11). Este check é defesa em profundidade: pega drift que escapou.
     */
    protected function checkSpecIdDrift(): array
    {
        try {
            $reqDir = base_path('memory/requisitos');
            if (! is_dir($reqDir)) {
                return [
                    'name' => 'spec_id_drift',
                    'ok' => true,
                    'value' => 'n/a',
                    'threshold' => 0,
                    'message' => 'memory/requisitos/ ausente — sem SPECs pra checar',
                ];
            }

            $hardDrifts = [];
            foreach (glob($reqDir . '/*/SPEC.md') as $specPath) {
                $content = (string) @file_get_contents($specPath);

                // Pega só section headers (têm title comparável após `·`).
                // Bullets não têm title estruturado pra comparar com DB.
                if (! preg_match_all(
                    '/^###\s+(?:\S+\s+)?US-([A-Z]+)-(\d+)\s*·\s*(.+?)$/m',
                    $content,
                    $matches,
                    PREG_SET_ORDER,
                )) {
                    continue;
                }

                foreach ($matches as $m) {
                    $prefix = $m[1];
                    $n = (int) $m[2];
                    $specTitle = trim($m[3]);
                    $taskId = "US-{$prefix}-" . str_pad((string) $n, 3, '0', STR_PAD_LEFT);

                    $dbRow = DB::table('mcp_tasks')->where('task_id', $taskId)->first();
                    if ($dbRow && self::titleDriftKey((string) $dbRow->title) !== self::titleDriftKey($specTitle)) {
                        $hardDrifts[] = "{$taskId}";
                    }
                }
            }

            $count = count($hardDrifts);
            return [
                'name' => 'spec_id_drift',
                'ok' => $count === 0,
                'value' => $count,
                'threshold' => 0,
                'message' => $count === 0
                    ? 'Zero colisões duras DB↔SPEC'
                    : 'ALERTA drift duro: ' . implode(' · ', array_slice($hardDrifts, 0, 5))
                        . ($count > 5 ? " (+" . ($count - 5) . " mais)" : ''),
            ];
        } catch (\Throwable $e) {
            return [
                'name' => 'spec_id_drift',
                'ok' => false,
                'value' => null,
                'threshold' => 0,
                'message' => 'ERRO: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Chave de comparação de title pro spec_id_drift.
     *
     * Tira o prefixo de não-letra/não-dígito (emoji de status, mid-dot `·`,
     * pontuação) antes de comparar DB↔SPEC. Sem isso, 631/646 colisões eram
     * falso-positivo: o título no `mcp_tasks` carrega um emoji de status no
     * começo que o MySQL truncou pra `?` (coluna utf8mb3 × emoji 4-byte), e o
     * parser do SPEC já come o emoji antes do `US-` — então `? Listar Budget`
     * (DB) vs `Listar Budget` (SPEC) é a MESMA story, diferença só cosmética
     * (incidente health-check 2026-06-20, prod = 646 alvo 0).
     *
     * Aplicado simetricamente nos dois lados: drift REAL difere no conteúdo
     * alfanumérico (não só no enfeite inicial), então segue sendo pego — as 15
     * colisões duras genuínas (RecurringBilling-001 ×9, TR-301..303, SELL-010,
     * WA-002/010/045) continuam reportadas.
     */
    public static function titleDriftKey(string $title): string
    {
        return trim((string) preg_replace('/^[^\p{L}\p{N}]+/u', '', trim($title)));
    }

    /**
     * Check 8 — Whatsapp media pending 1h (Guardião 6 Camada 6).
     *
     * Detecta mídia órfã > 1h (pending|downloading + media_url=null + não failed_permanent).
     * Tolerância: 0 — qualquer mídia pending > 1h significa que Observer (Camada 1)
     * + Retry hourly (Camada 4) não fecharam o caso → daemon offline, MIME novo
     * bloqueado, ou bug introduzido.
     *
     * Skip silencioso quando tabela `messages` não existe (ambientes sem módulo
     * Whatsapp instalado).
     *
     * @see Modules/Whatsapp/Jobs/DownloadMediaJob.php (Camada 3)
     * @see Modules/Whatsapp/Console/Commands/ScanMediaDriftCommand.php (Camada 5)
     */
    protected function checkWhatsappMediaPending1h(): array
    {
        try {
            // Skip se tabela não existe (módulo Whatsapp ausente).
            if (! \Illuminate\Support\Facades\Schema::hasTable('messages')) {
                return [
                    'name' => 'whatsapp_media_pending_1h',
                    'ok' => true,
                    'value' => 'n/a',
                    'threshold' => 0,
                    'message' => 'Tabela messages ausente — módulo Whatsapp não instalado',
                ];
            }

            // Skip se coluna media_download_status não existe (migration pendente).
            if (! \Illuminate\Support\Facades\Schema::hasColumn('messages', 'media_download_status')) {
                return [
                    'name' => 'whatsapp_media_pending_1h',
                    'ok' => true,
                    'value' => 'n/a',
                    'threshold' => 0,
                    'message' => 'Coluna media_download_status ausente — guardião 6 não migrado',
                ];
            }

            $count = (int) DB::table('messages')
                ->whereNotNull('media_mime')
                ->whereNull('media_url')
                ->where('media_download_status', '!=', 'failed_permanent')
                ->where('created_at', '<', now()->subHour())
                ->count();

            return [
                'name' => 'whatsapp_media_pending_1h',
                'ok' => $count === 0,
                'value' => $count,
                'threshold' => 0,
                'message' => $count === 0
                    ? 'Zero mídia órfã > 1h'
                    : "ALERTA: {$count} mídia(s) pending > 1h — checar daemon CT 100 + RetryFailedMediaDownloadsJob",
            ];
        } catch (\Throwable $e) {
            return [
                'name' => 'whatsapp_media_pending_1h',
                'ok' => false,
                'value' => null,
                'threshold' => 0,
                'message' => 'ERRO: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Check 8b — Whatsapp INBOUND FLOW (sentinela de fluxo real · incidente 2026-06-16 #2726).
     *
     * O #2726 (hardening de auth do webhook) deixou o recebimento de WhatsApp MORTO
     * por 3 dias SEM ninguém ver: todo monitor media degradação DENTRO de um fluxo
     * vivo (mídia órfã, SLA, custo), nunca a AUSÊNCIA do fluxo. Com 401 antes do
     * dispatch, zero rows nasciam → zero órfãs → tudo "verde"; channel_health dizia
     * "paired" (proxy de conexão, não de recebimento).
     *
     * Este check mede o que importa e é DRIVER-AGNÓSTICO: por canal ATIVO com
     * histórico de inbound, a última mensagem recebida não pode ser mais velha que
     * o threshold em horário comercial. Pega QUALQUER causa de silêncio
     * (auth/rota/worker/firewall/daemon/UUID), sem depender de saber a causa. Hard
     * check — derruba o exit code + dispara o ALERT do cron.
     *
     * Baseline por canal: só vigia quem JÁ recebeu inbound algum dia (evita
     * falso-positivo em linha quieta/recém-criada). Fora do horário comercial BRT
     * não acende (canal quieto à noite/domingo é normal).
     */
    protected function checkWhatsappInboundFlow(): array
    {
        $name = 'whatsapp_inbound_flow';
        $thresholdHours = (int) config('whatsapp.inbound_silence_alert_hours', 6);

        try {
            if (! \Illuminate\Support\Facades\Schema::hasTable('channels')
                || ! \Illuminate\Support\Facades\Schema::hasTable('conversations')
                || ! \Illuminate\Support\Facades\Schema::hasTable('messages')) {
                return [
                    'name' => $name,
                    'ok' => true,
                    'value' => 'n/a',
                    'threshold' => "<= {$thresholdHours}h",
                    'message' => 'Tabelas de canal ausentes — módulo Whatsapp não instalado',
                ];
            }

            $temColunaSaude = \Illuminate\Support\Facades\Schema::hasColumn('channels', 'channel_health');

            $channels = DB::table('channels')
                ->where('status', 'active')
                ->get($temColunaSaude ? ['id', 'label', 'business_id', 'channel_health'] : ['id', 'label', 'business_id'])
                ->map(fn ($ch) => [
                    'label' => $ch->label ?? "canal {$ch->id}",
                    'business_id' => (int) $ch->business_id,
                    // Sem a coluna → null → evaluateInboundFlow trata como saudável e
                    // vigia. O default nunca deixa de vigiar (dado faltando ≠ silêncio).
                    'channel_health' => $temColunaSaude ? ($ch->channel_health ?? null) : null,
                    'last_inbound' => DB::table('messages')
                        ->join('conversations', 'conversations.id', '=', 'messages.conversation_id')
                        ->where('conversations.channel_id', $ch->id)
                        ->where('messages.direction', 'inbound')
                        ->max('messages.created_at'),
                ])
                ->all();

            $r = self::evaluateInboundFlow($channels, now()->setTimezone('America/Sao_Paulo'), $thresholdHours);

            if ($r['fora_horario']) {
                return [
                    'name' => $name,
                    'ok' => true,
                    'value' => 'fora-horário',
                    'threshold' => "<= {$thresholdHours}h",
                    'message' => 'Fora do horário comercial BRT — silêncio de inbound não alarma agora',
                ];
            }

            $count = count($r['mudos']);
            $caidos = (int) ($r['ja_caidos'] ?? 0);

            // Nomeia quem ficou FORA da vigilância. Sem isso, um verde aqui é
            // indistinguível de "não havia o que medir" — que é o modo de falha do
            // instrumento que afirma sobre o que não percorreu.
            $notaCaidos = $caidos > 0
                ? " · {$caidos} canal(is) fora desta vigilância por já estarem CAÍDOS"
                    . ' (queda de canal é alarme do whatsapp:channel-health-snapshot, ADR 0288)'
                : '';

            if ($count > 0) {
                return [
                    'name' => $name,
                    'ok' => false,
                    'value' => $count,
                    'threshold' => "<= {$thresholdHours}h",
                    'message' => 'ALERTA recebimento parado: ' . implode(' · ', $r['mudos'])
                        . ' — checar webhook/daemon/auth (classe do incidente #2726)' . $notaCaidos,
                ];
            }

            if ($r['vigiados'] === 0) {
                return [
                    'name' => $name,
                    'ok' => true,
                    'value' => '0 canais vigiáveis',
                    'threshold' => "<= {$thresholdHours}h",
                    'message' => 'Nenhum canal saudável com histórico pra vigiar — este check'
                        . ' não está afirmando que o recebimento está bom, só que não há o que'
                        . ' medir aqui agora' . $notaCaidos,
                ];
            }

            return [
                'name' => $name,
                'ok' => true,
                'value' => "{$r['vigiados']} canal(is) com fluxo",
                'threshold' => "<= {$thresholdHours}h",
                'message' => "Todos os {$r['vigiados']} canais saudáveis receberam inbound nas últimas {$thresholdHours}h" . $notaCaidos,
            ];
        } catch (\Throwable $e) {
            return [
                'name' => $name,
                'ok' => false,
                'value' => null,
                'threshold' => "<= {$thresholdHours}h",
                'message' => 'ERRO: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Lógica pura da sentinela de inbound — pública e estática pra ser testável sem
     * tocar DB nem o relógio real (mesmo padrão de parseLessonLedger).
     *
     * @param  array<int, array{label: string, business_id: int, last_inbound: ?string}>  $channels
     * @return array{ok: bool, vigiados: int, mudos: list<string>, fora_horario: bool}
     */
    /**
     * Comando agendado que NÃO EXISTE, e agendamento DUPLICADO.
     *
     * Por que aqui e não no CI: o schedule só existe inteiro em produção. Vários
     * providers registram dentro de `if ($env === 'live')`, então um teste Pest com
     * `app.env=testing` enumeraria um schedule pela metade e nasceria MUDO — pior que
     * ausente. Aqui o oráculo é o runtime real dos dois lados: o que o scheduler
     * agenda × o que o `Artisan::all()` conhece.
     *
     * Origem (2026-09-09): dois defeitos vivos e silenciosos, achados só porque alguém
     * foi medir. `pos:sendSubscriptionExpiryAlert` estava agendado e não existia — 410
     * CommandNotFoundException no log, alerta de expiração de assinatura nunca enviado;
     * e 8 pares (comando, cron) duplicados, entre eles os syncs do WooCommerce rodando
     * 4×/dia em vez de 2. Nenhuma máquina viu: schedule que falha só escreve `Schedule
     * ... FALHOU` num log de 1 GB.
     *
     * FP MEDIDO ANTES de armar (regra "LIGUE A MÁQUINA" #4), em prod SHA a0db7b0177:
     * fantasmas 1/80; duplicados 8/89 chaves. ⚠️ A chave PRECISA incluir os argumentos —
     * com só o nome do comando, as 5 filas de `queue:work` colidiam e viravam
     * falso-positivo por construção. Com a chave certa, zero FP.
     */
    protected function checkScheduleFantasma(): array
    {
        $name = 'schedule_comando_fantasma';
        $threshold = '0 fantasma · 0 duplicado';

        try {
            $registrados = array_keys(\Illuminate\Support\Facades\Artisan::all());
            $agendamentos = array_map(
                fn ($e) => ['command' => (string) ($e->command ?? ''), 'expression' => (string) $e->expression],
                app(\Illuminate\Console\Scheduling\Schedule::class)->events()
            );

            $r = self::evaluateSchedule($agendamentos, $registrados);

            $fantasmas = $r['fantasmas'];
            $duplicados = $r['duplicados'];
            $naoParseados = $r['nao_parseados'];
            $medidos = $r['medidos'];
            $nFantasmas = count($fantasmas);
            $nDuplicados = count($duplicados);

            $sufixo = $naoParseados > 0
                ? " · {$naoParseados} evento(s) não-artisan não medido(s) (Job/closure)"
                : '';

            if ($nFantasmas === 0 && $nDuplicados === 0) {
                return [
                    'name' => $name,
                    'ok' => true,
                    'value' => "{$medidos} agendamento(s) medido(s)",
                    'threshold' => $threshold,
                    'message' => "Todos os {$medidos} comandos agendados existem no Artisan e nenhum está duplicado{$sufixo}",
                ];
            }

            $partes = [];
            if ($nFantasmas > 0) {
                $partes[] = "AGENDADO MAS NÃO EXISTE ({$nFantasmas}): " . implode(', ', $fantasmas)
                    . ' — o cron dele morre em CommandNotFoundException sem falhar nada visível;'
                    . ' registre a classe no commands([...]) do provider';
            }
            if ($nDuplicados > 0) {
                $partes[] = "AGENDADO EM DUPLICIDADE ({$nDuplicados}): " . implode(' · ', $duplicados)
                    . ' — provider chamando o registrador 2× (ou boot() duplo do nWidart sem guarda estática)';
            }

            return [
                'name' => $name,
                'ok' => false,
                'value' => "{$nFantasmas} fantasma(s) · {$nDuplicados} duplicado(s)",
                'threshold' => $threshold,
                'message' => implode(' | ', $partes) . $sufixo,
            ];
        } catch (\Throwable $e) {
            // NÃO consegui medir ≠ está tudo bem. Advisory + estado nomeado, nunca um
            // verde que finge ter percorrido o schedule (§5 2026-07-29).
            return [
                'name' => $name,
                'ok' => false,
                'advisory' => true,
                'value' => 'não-medido',
                'threshold' => $threshold,
                'message' => 'Não consegui enumerar o schedule — ' . $e->getMessage()
                    . ' (isto NÃO afirma que o schedule está são)',
            ];
        }
    }

    /**
     * Decisão PURA do check acima (mesmo pattern de `evaluateInboundFlow`): sem app,
     * sem Schedule, sem DB — testável com dado sintético.
     *
     * @param  array<int, array{command: string, expression: string}>  $agendamentos
     * @param  array<int, string>  $registrados  nomes vindos de `Artisan::all()`
     * @return array{fantasmas: array<int, string>, duplicados: array<int, string>, nao_parseados: int, medidos: int}
     */
    public static function evaluateSchedule(array $agendamentos, array $registrados): array
    {
        $fantasmas = [];
        $chaves = [];
        $naoParseados = 0;

        foreach ($agendamentos as $a) {
            $raw = (string) ($a['command'] ?? '');

            // Só sabemos julgar evento que invoca artisan. Job/closure agendado é
            // legítimo e NÃO é medido — conta separado, nunca entra como "ok".
            if ($raw === '' || ! preg_match('/artisan[\'"]?\s+(.+)$/', $raw, $m)) {
                $naoParseados++;

                continue;
            }

            $completo = trim($m[1]);
            $nomeComando = trim(explode(' ', $completo)[0], "'\"");

            if (! in_array($nomeComando, $registrados, true)) {
                $fantasmas[$nomeComando] = true;
            }

            // Chave COM argumentos: `queue:work --queue=a` e `--queue=b` são entradas
            // distintas e legítimas. Sem os args isto dá falso-positivo (medido).
            $chave = $completo . ' @ ' . ($a['expression'] ?? '');
            $chaves[$chave] = ($chaves[$chave] ?? 0) + 1;
        }

        return [
            'fantasmas' => array_keys($fantasmas),
            'duplicados' => array_keys(array_filter($chaves, fn ($n) => $n > 1)),
            'nao_parseados' => $naoParseados,
            'medidos' => count($agendamentos) - $naoParseados,
        ];
    }

    public static function evaluateInboundFlow(array $channels, \Illuminate\Support\Carbon $nowBrt, int $thresholdHours): array
    {
        // Janela comercial BRT (08–20, seg–sáb). Fora dela, silêncio é normal.
        $horaComercial = $nowBrt->hour >= 8 && $nowBrt->hour < 20 && $nowBrt->dayOfWeek !== \Carbon\Carbon::SUNDAY;
        if (! $horaComercial) {
            return ['ok' => true, 'vigiados' => 0, 'mudos' => [], 'fora_horario' => true];
        }

        $mudos = [];
        $vigiados = 0;
        $jaCaidos = 0;
        foreach ($channels as $ch) {
            // Canal JÁ CAÍDO não entra aqui — o fato "canal ativo está fora" já tem
            // dono: `whatsapp:channel-health-snapshot` (ADR 0288), que alerta 1× por
            // STREAK e entrega por 3 sinks (log, Centrifugo→Caixa, mcp_alertas_eventos
            // → chega no humano). Re-alarmar aqui não acrescenta informação e custa
            // caro: como este é um check DURO horário sem dedup, uma queda conhecida
            // satura o exit code do jana:health-check e ele deixa de conseguir
            // sinalizar qualquer coisa NOVA (medido em prod 2026-09-08 — 2 canais
            // biz=1 em provision_pending desde julho mantinham o exit 1 em toda
            // execução em horário comercial, 14-23 por dia).
            //
            // O que ESTE check cobre, e mais nenhum: canal que se diz SAUDÁVEL e
            // parou de receber — a classe do incidente #2726, onde `channel_health`
            // ficava 'healthy' mentindo enquanto o recebimento estava morto. Essa
            // continua alarmando, que é o ponto.
            //
            // Ausência de `channel_health` = trata como saudável (vigia): o default
            // nunca pode ser "deixa de vigiar", senão dado faltando vira silêncio.
            if (in_array(strtolower(trim((string) ($ch['channel_health'] ?? ''))), self::SAUDE_CANAL_CAIDA, true)) {
                $jaCaidos++;
                continue;
            }

            $last = $ch['last_inbound'] ?? null;
            if ($last === null || $last === '') {
                continue; // sem histórico → sem baseline, não vigia
            }
            $vigiados++;
            $lastBrt = \Illuminate\Support\Carbon::parse((string) $last, 'America/Sao_Paulo');
            if ($lastBrt->greaterThanOrEqualTo($nowBrt)) {
                continue; // timestamp futuro (clock skew) → trata como fresco
            }
            $idade = (int) $lastBrt->diffInHours($nowBrt);
            if ($idade > $thresholdHours) {
                $mudos[] = "{$ch['label']} (biz {$ch['business_id']}): {$idade}h sem inbound";
            }
        }

        return [
            'ok' => $mudos === [],
            'vigiados' => $vigiados,
            'mudos' => $mudos,
            'ja_caidos' => $jaCaidos,
            'fora_horario' => false,
        ];
    }

    /**
     * Check 8c — Whatsapp INBOUND CANARY (auto-teste do alarme · camada 5 da
     * proposta perda-zero · Fase 1).
     *
     * Onde o inbound_flow (8b) mede o RESULTADO (chegou mensagem?), este mede a
     * VIA (o webhook responde 200?) — e, principalmente, prova que o próprio
     * canário (`whatsapp:webhook-canary`, cron 5min) está VIVO. Sem isso o monitor
     * pode apodrecer mentindo "verde" (a raiz do #2726: tudo verde com o
     * recebimento morto). Lê o último tick do canário em cache:
     *   - fresco + ok      → verde (caminho provado <maxAge)
     *   - fresco + não-200 → ALERTA (webhook quebrado AGORA)
     *   - velho (stale)    → ALERTA (cron do canário morreu = perdeu o sinal)
     *   - cold (nunca rodou) → verde com grace (pós-deploy; o tick popula em ≤5min)
     *
     * Hard check em horário comercial BRT (mesma janela do canário); fora dela e
     * em ambiente sem segredo (dev/CI) não acende.
     */
    protected function checkWhatsappInboundCanary(): array
    {
        $name = 'whatsapp_inbound_canary';
        $maxAge = (int) config('whatsapp.canary.freshness_max_age_minutes', 15);
        $configured = (bool) config('whatsapp.canary.enabled', true)
            && (string) config('whatsapp.whatsmeow.webhook_url_secret', '') !== '';

        try {
            $last = \Illuminate\Support\Facades\Cache::get('whatsapp:webhook-canary:last');
            $r = self::evaluateCanaryFreshness(
                $configured,
                is_array($last) ? $last : null,
                now()->setTimezone('America/Sao_Paulo'),
                $maxAge,
            );

            $messages = [
                'nao-configurado' => 'Skipped (canário do webhook não configurado — dev/CI)',
                'fora-horario' => 'Fora do horário comercial BRT — canário em pausa, não alarma agora',
                'cold' => 'Canário ainda não reportou (cold-start pós-deploy — popula em ≤5min)',
                'fresco' => "Webhook provado há {$r['age_min']}min (≤ {$maxAge}min) — caminho de recebimento vivo",
                'stale' => "ALERTA: canário sem reportar há {$r['age_min']}min (> {$maxAge}min) — cron whatsapp:webhook-canary pode estar morto (sinal perdido, classe #2726)",
                'falha' => 'ALERTA: último canário do webhook FALHOU — recebimento WhatsApp pode estar parado (classe #2726)',
            ];

            return [
                'name' => $name,
                'ok' => $r['ok'],
                'value' => $r['age_min'] !== null ? "{$r['age_min']}min" : $r['state'],
                'threshold' => "<= {$maxAge}min",
                'message' => $messages[$r['state']] ?? $r['state'],
            ];
        } catch (\Throwable $e) {
            return [
                'name' => $name,
                'ok' => false,
                'value' => null,
                'threshold' => "<= {$maxAge}min",
                'message' => 'ERRO: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Lógica pura do frescor do canário — pública e estática pra ser testável sem
     * cache nem relógio real (mesmo padrão de evaluateInboundFlow).
     *
     * @param  array{ok?: bool, status?: ?int, reason?: string, at?: string}|null  $last
     * @return array{ok: bool, state: string, age_min: ?int}
     */
    public static function evaluateCanaryFreshness(bool $configured, ?array $last, \Illuminate\Support\Carbon $nowBrt, int $maxAgeMinutes): array
    {
        if (! $configured) {
            return ['ok' => true, 'state' => 'nao-configurado', 'age_min' => null];
        }

        // Mesma janela do cron do canário (08–20, seg–sáb). Fora dela ele não roda.
        $horaComercial = $nowBrt->hour >= 8 && $nowBrt->hour < 20 && $nowBrt->dayOfWeek !== \Carbon\Carbon::SUNDAY;
        if (! $horaComercial) {
            return ['ok' => true, 'state' => 'fora-horario', 'age_min' => null];
        }

        // Cold-start: chave ausente = canário nunca reportou (pós-deploy). Grace
        // pra não falso-alarmar antes do primeiro tick (≤5min). O cenário de
        // apodrecimento (cron morre DEPOIS de rodar) cai em 'stale', não aqui.
        if ($last === null || empty($last['at'])) {
            return ['ok' => true, 'state' => 'cold', 'age_min' => null];
        }

        $at = \Illuminate\Support\Carbon::parse((string) $last['at']);
        $ageMin = (int) abs($at->diffInMinutes($nowBrt));
        if ($ageMin > $maxAgeMinutes) {
            return ['ok' => false, 'state' => 'stale', 'age_min' => $ageMin];
        }
        if (($last['ok'] ?? false) !== true) {
            return ['ok' => false, 'state' => 'falha', 'age_min' => $ageMin];
        }

        return ['ok' => true, 'state' => 'fresco', 'age_min' => $ageMin];
    }

    /**
     * Check 9 — MCP webhook health nas últimas 2h (US-FIN-043 incident 2026-05-21).
     *
     * Detecta entregas do webhook GitHub → /api/mcp/sync-memory retornando 5xx.
     * Causa raiz do incident: config cache stale + `'mcp' => [...]` duplicado no
     * Modules/Jana/Config/config.php fez `config('copiloto.mcp.sync_webhook_token')`
     * retornar NULL → controller responde {"error":"Misconfigured"} 500.
     *
     * Como funciona: lê últimas 50 entregas via GitHub API (gh CLI tem token salvo
     * em $env:GH_TOKEN ou via gh auth status), conta 5xx nas últimas 2h.
     *
     * Tolerância: 0. Qualquer 5xx significa que SPEC.md/memory pushados
     * NÃO chegaram no DB MCP — Maiara/Felipe/Eliana ficam sem ver tasks atribuídas.
     *
     * Skip silencioso se `GH_TOKEN` ausente OU `COPILOTO_MCP_WEBHOOK_ID` não setado
     * (dev/CI/test environments — só faz sentido em prod live).
     */
    /**
     * Check 10f — MCP token ativo SEM o gate `jana.mcp.use` (incidente 2026-07-28).
     *
     * Detecta a classe: o user tem token MCP válido mas perdeu a permission que o
     * McpAuthMiddleware exige, então TODA chamada dele volta 403
     * "User não tem permission `jana.mcp.use`".
     *
     * Por que existe: em 2026-07-28 um save da role `Operacional#1` deixou 4 users
     * (biz=1) sem o gate. O efeito ficou invisível por ~6h porque o cache de
     * permissions do Spatie servia o estado antigo — só apareceu quando o container
     * reiniciou e limpou o cache. Não havia sinal nenhum pra essa condição.
     *
     * A atribuição role→permission é operação de UI (`/roles/{id}/edit`, Camada 3 —
     * multi-tenant: cada business tem seus próprios roles). O git NÃO é a fonte
     * desse dado, então este check apenas DETECTA a divergência e nomeia quem caiu;
     * o conserto segue sendo humano na UI.
     *
     * Bite-test medido em prod ANTES de instalar (2026-07-28):
     *   - árvore limpa (pós-fix) ....................... 0 users → zero falso-positivo
     *   - contrafactual (role sem a permission) ........ 4 users → morde o incidente
     */
    protected function checkMcpTokenSemPermission(): array
    {
        $gate = 'jana.mcp.use';

        try {
            $userClass = config('auth.providers.users.model', \App\User::class);
            $morph = (new $userClass)->getMorphClass();

            $rows = DB::select(
                'SELECT DISTINCT t.user_id
                   FROM mcp_tokens t
                  WHERE t.revoked_at IS NULL
                    AND t.deleted_at IS NULL
                    AND (t.expires_at IS NULL OR t.expires_at > NOW())
                    AND NOT EXISTS (
                        SELECT 1 FROM model_has_permissions mhp
                          JOIN permissions p ON p.id = mhp.permission_id
                         WHERE mhp.model_id = t.user_id
                           AND mhp.model_type = ?
                           AND p.name = ?
                    )
                    AND NOT EXISTS (
                        SELECT 1 FROM model_has_roles mhr
                          JOIN role_has_permissions rhp ON rhp.role_id = mhr.role_id
                          JOIN permissions p2 ON p2.id = rhp.permission_id
                         WHERE mhr.model_id = t.user_id
                           AND mhr.model_type = ?
                           AND p2.name = ?
                    )
                  ORDER BY t.user_id',
                [$morph, $gate, $morph, $gate]
            );

            $ids = array_map(static fn ($r) => (int) $r->user_id, $rows);
            $count = count($ids);

            return [
                'name' => 'mcp_token_sem_permission',
                'ok' => $count === 0,
                'value' => $count,
                'threshold' => '== 0',
                'message' => $count === 0
                    ? "Todos os tokens MCP ativos têm `{$gate}`"
                    : "BLOQUEADOS: {$count} user(s) com token ativo sem `{$gate}` "
                        . '(ids: ' . implode(', ', array_slice($ids, 0, 10)) . ') — '
                        . 'atribua na role do business via /roles/{id}/edit',
            ];
        } catch (\Throwable $e) {
            return [
                'name' => 'mcp_token_sem_permission',
                'ok' => false,
                'value' => null,
                'threshold' => '== 0',
                'message' => 'ERRO: ' . $e->getMessage(),
            ];
        }
    }

    protected function checkMcpWebhookHealth2h(): array
    {
        $webhookId = env('COPILOTO_MCP_WEBHOOK_ID');
        $ghToken = env('GH_TOKEN') ?: env('GITHUB_TOKEN');
        $repo = env('COPILOTO_GITHUB_REPO', 'wagnerra23/oimpresso.com');

        if (! $webhookId || ! $ghToken) {
            return [
                'name' => 'mcp_webhook_5xx_2h',
                'ok' => true,
                'value' => 'n/a',
                'threshold' => 0,
                'message' => 'Skipped (COPILOTO_MCP_WEBHOOK_ID ou GH_TOKEN ausente — dev/CI)',
            ];
        }

        try {
            $url = "https://api.github.com/repos/{$repo}/hooks/{$webhookId}/deliveries?per_page=50";
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => [
                    "Authorization: Bearer {$ghToken}",
                    'Accept: application/vnd.github+json',
                    'User-Agent: jana-health-check',
                ],
                CURLOPT_TIMEOUT => 10,
            ]);
            $body = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($httpCode !== 200) {
                return [
                    'name' => 'mcp_webhook_5xx_2h',
                    'ok' => false,
                    'value' => null,
                    'threshold' => 0,
                    'message' => "GitHub API retornou {$httpCode} — checar GH_TOKEN scopes (precisa admin:repo_hook)",
                ];
            }

            $deliveries = json_decode((string) $body, true) ?: [];
            $cutoff = now()->subHours(2);
            $count5xx = 0;
            $sample = null;

            foreach ($deliveries as $d) {
                $deliveredAt = isset($d['delivered_at']) ? \Carbon\Carbon::parse($d['delivered_at']) : null;
                if (! $deliveredAt || $deliveredAt->lt($cutoff)) {
                    continue;
                }
                $code = (int) ($d['status_code'] ?? 0);
                if ($code >= 500 && $code < 600) {
                    $count5xx++;
                    $sample ??= "id={$d['id']} {$code} @ {$d['delivered_at']}";
                }
            }

            return [
                'name' => 'mcp_webhook_5xx_2h',
                'ok' => $count5xx === 0,
                'value' => $count5xx,
                'threshold' => 0,
                'message' => $count5xx === 0
                    ? 'Webhook GitHub MCP saudável nas últimas 2h'
                    : "ALERTA: {$count5xx} entrega(s) 5xx em 2h — SPEC.md push pode não estar virando task no DB (ex: {$sample})",
            ];
        } catch (\Throwable $e) {
            return [
                'name' => 'mcp_webhook_5xx_2h',
                'ok' => false,
                'value' => null,
                'threshold' => 0,
                'message' => 'ERRO: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Check 10 — Memoria recall backend (resiliência Meilisearch, ponto único de falha).
     *
     * O recall (tool `memoria-search`) é servido pelo MCP server CT 100 que consulta
     * Meilisearch. Se Meilisearch/MCP cai, o McpMemoriaDriver degrada SILENCIOSAMENTE
     * (retorna [] → chat responde sem memória, NÃO estoura 500). Bom pro usuário,
     * cego pro ops. Este check é o alarme: prova reachability 1×/dia e alerta ANTES
     * de alguém perceber "a Jana esqueceu tudo". Check DURO (não-advisory): recall
     * down derruba o exit code e dispara o ALERT de cron.
     *
     * Skip silencioso em dev/CI (sem COPILOTO_MCP_SYSTEM_TOKEN → fallback local,
     * não há backend remoto pra checar).
     *
     * @see Modules/Jana/Services/Memoria/McpMemoriaDriver.php (degradação graciosa)
     */
    protected function checkMemoriaRecallBackend(): array
    {
        $name = 'memoria_recall_backend';
        $url = (string) config('copiloto.mcp.url', 'https://mcp.oimpresso.com/api/mcp');
        $token = (string) config('copiloto.mcp.system_token', env('COPILOTO_MCP_SYSTEM_TOKEN', ''));

        // Sem token = ambiente sem recall remoto (dev/CI). Não é falha — pula.
        if ($url === '' || $token === '') {
            return [
                'name' => $name,
                'ok' => true,
                'value' => 'n/a',
                'threshold' => 'reachable',
                // null = não medido; o consolidador CT 100 ignora pernas assim.
                'ct100' => ['service' => 'mcp', 'reachable' => null],
                'message' => 'Skipped (recall MCP não configurado — dev/CI usa fallback local)',
            ];
        }

        try {
            $response = \Illuminate\Support\Facades\Http::withToken($token, 'Bearer')
                ->withHeaders(['Content-Type' => 'application/json', 'Accept' => 'application/json'])
                ->timeout((int) config('copiloto.mcp.timeout_seconds', 5))
                ->post($url, [
                    'jsonrpc' => '2.0',
                    'id' => 1,
                    'method' => 'tools/call',
                    'params' => [
                        'name' => 'memoria-search',
                        'arguments' => ['query' => 'health', 'business_id' => 1, 'limit' => 1],
                    ],
                ]);

            $ok = $response->ok();

            return [
                'name' => $name,
                'ok' => $ok,
                'value' => $ok ? 'up' : (string) $response->status(),
                'threshold' => 'reachable',
                // RESPONDEU (mesmo 5xx) = alcançável. Só silêncio de rede conta
                // como "CT 100 fora" — mesma regra do Ct100CircuitBreaker::probe().
                'ct100' => ['service' => 'mcp', 'reachable' => true],
                'message' => $ok
                    ? 'Recall backend (MCP/Meilisearch) respondendo — memória ativa'
                    : "ALERTA: recall backend não-OK ({$response->status()}) — chat degrada SEM memória (não estoura 500). Checar MCP server + Meilisearch CT 100.",
            ];
        } catch (\Throwable $e) {
            return [
                'name' => $name,
                'ok' => false,
                'value' => 'down',
                'threshold' => 'reachable',
                'ct100' => ['service' => 'mcp', 'reachable' => false],
                'message' => 'ALERTA: recall backend inacessível (' . mb_substr($e->getMessage(), 0, 80)
                    . ') — chat degrada SEM memória. Checar Meilisearch/MCP CT 100.',
            ];
        }
    }

    /**
     * Check 10e — Langfuse TRACE UPTIME 24h (US-COPI-138 · dead man's switch da telemetria LLM).
     *
     * O Langfuse está LIVE desde 2026-07-02 e NÃO tinha heartbeat: se parasse de receber
     * trace, ninguém descobria. Foi assim que um buraco de 7 semanas passou (grade de
     * réguas 2026-07-17, dimensão observabilidade-agente).
     *
     * Por que o monitor que já existia não pegou: o `observability_pipeline` do
     * `jana:system-audit` (ADR 0133 check 1) mede a VIA — `GET /api/public/health` == 200.
     * Um Langfuse de pé recebendo ZERO trace responde 200 e pinta verde. Este check mede o
     * FLUXO (chegou trace?), fechando o mesmo par que o módulo Whatsapp já tem entre 8c
     * (canário = a via responde) e 8b (inbound_flow = a mensagem chegou). A lição do #2726
     * vale idêntica aqui: todo monitor media degradação DENTRO de um fluxo vivo, nunca a
     * AUSÊNCIA do fluxo.
     *
     * FONTE REAL, nunca flag/artefato: pergunta pra API pública do PRÓPRIO Langfuse quantos
     * traces ele recebeu (`GET /api/public/traces?fromTimestamp=...`). Quem responde é o
     * DESTINO. Heartbeat que lê a nossa flag (`langfuse.enabled`) ou o nosso log de emissão
     * mede a si mesmo — o emissor jurando que emitiu não prova que o destino recebeu.
     *
     * Espelha `brief_uptime_24h` (check 2): ≥1 nas últimas 24h. DURO (não-advisory) —
     * telemetria muda derruba o exit code e dispara o ALERT do cron 06:00.
     *
     * Skip gracioso sem host/keys (dev/CI não têm credencial — mesmo padrão de
     * `memoria_recall_backend` e `mcp_webhook_5xx_2h`).
     *
     * Desligado EM PRODUÇÃO (`LANGFUSE_ENABLED=false` ou config pela metade quando o env é
     * live) não pula silencioso: vira ADVISORY `desligado-prod` — visível na tabela do
     * health-check, mas NÃO pagina (não derruba o exit/cron). Um deploy que reseta o `.env`
     * derruba a flag sem ninguém ver — a mesma classe dos incidentes ext-sodium/classmap
     * stale. Advisory (não-duro) porque o desligamento PODE ser intencional (custo/
     * manutenção): a decisão de religar é humana. Trade-off honesto: se o Langfuse ficar
     * intencionalmente desligado em prod por um período, esta linha fica amarela até religar.
     * Em dev/CI (env não-prod) segue pulando silencioso — sem ruído local.
     *
     * @see Modules/Jana/Services/Telemetry/LangfuseClient.php (lado da emissão)
     * @see memory/sessions/2026-07-17-reguas-grade-truncagem-silenciosa.md
     */
    protected function checkLangfuseTraceUptime24h(): array
    {
        $name = 'langfuse_trace_uptime_24h';
        $threshold = 1; // mínimo 1 trace nas últimas 24h (espelha brief_uptime_24h)

        $probe = $this->probeLangfuseCount('/api/public/traces', [
            'fromTimestamp' => now()->subHours(24)->toIso8601ZuluString(),
            'limit' => 1,
        ]);
        $configured = $probe['configured'];
        // Alinhado com o schedule (`->environments(['live'])`): em prod, telemetria
        // desligada merece olho; em dev/CI é normal. app()->environment cobre os dois
        // rótulos de prod que o projeto usa (Hostinger = 'live'; fallback 'production').
        $isProd = app()->environment(['production', 'live']);

        $r = self::evaluateTraceUptime(
            $configured,
            $probe['reachable'],
            $probe['count'],
            $threshold,
            $isProd,
        );

        $messages = [
            'nao-configurado' => 'Skipped (Langfuse não configurado — dev/CI sem host/keys)',
            'desligado-prod' => 'ATENÇÃO (advisory): Langfuse DESLIGADO em produção (LANGFUSE_ENABLED=false ou host/keys ausentes) — telemetria LLM não emite. Se não foi intencional, um deploy pode ter resetado o .env; religue no .env de prod. Não pagina (pode ser desligamento deliberado).',
            'inacessivel' => "ALERTA: API do Langfuse inacessível ({$probe['detail']}) — não dá pra provar que trace está chegando. Checar CT 100: tailscale ssh root@ct100-mcp 'cd /opt/langfuse/code/docker/langfuse && docker compose ps'",
            'ilegivel' => 'ALERTA: Langfuse respondeu mas sem meta.totalItems — contrato da API mudou, o heartbeat parou de medir (conserte o check, não ignore)',
            'mudo' => 'ALERTA: ZERO traces no Langfuse em 24h — telemetria LLM parou de chegar (checar LANGFUSE_ENABLED, keys, fila LangfuseTraceJob e workers). Servidor pode estar 200 e mesmo assim mudo.',
            'vivo' => "{$r['count']} trace(s) recebidos pelo Langfuse em 24h",
        ];

        return [
            'name' => $name,
            'ok' => $r['ok'],
            // Advisory só no caso desligado-prod: aparece na tabela, não derruba o exit/cron.
            'advisory' => $r['advisory'] ?? false,
            'value' => $r['count'] ?? $r['state'],
            'threshold' => ">= {$threshold}",
            // Perna Langfuse do consolidador CT 100. Só 'inacessivel' é queda de
            // transporte: 'mudo' (0 traces) é servidor VIVO e calado — sintoma
            // diferente, dono diferente. Não configurado = não medido (null).
            'ct100' => [
                'service' => 'langfuse',
                'reachable' => $configured ? ($r['state'] !== 'inacessivel') : null,
            ],
            'message' => $messages[$r['state']] ?? $r['state'],
        ];
    }

    /**
     * Online-eval é advisory: mede se a fila CT 100 + Ollama + Langfuse fecharam
     * o circuito, sem bloquear chat/deploy por volume baixo ou juiz divergente.
     */
    protected function checkOnlineEvalScoreUptime7d(): array
    {
        $probe = $this->probeLangfuseCount('/api/public/scores', [
            'name' => 'ragas_faithfulness_online',
            'fromTimestamp' => now()->subDays(7)->toIso8601ZuluString(),
            'limit' => 1,
        ]);

        $r = self::evaluateOnlineEvalUptime(
            (bool) config('copiloto.online_eval.enabled', false),
            $probe['configured'],
            $probe['reachable'],
            $probe['count'],
        );

        $messages = [
            'desligado' => 'Online eval desligado no config canônico',
            'nao-configurado' => 'Online eval ligado, mas Langfuse sem host/keys neste runtime',
            'inacessivel' => "API de scores Langfuse inacessível ({$probe['detail']})",
            'ilegivel' => 'API de scores respondeu sem meta.totalItems — contrato ilegível',
            'sem-score' => 'Nenhum ragas_faithfulness_online em 7d — conferir fila jana-online-eval, worker CT 100 e Ollama',
            'vivo' => "{$r['count']} score(s) online recebidos pelo Langfuse em 7d",
        ];

        return [
            'name' => 'online_eval_score_uptime_7d',
            'ok' => $r['ok'],
            'advisory' => true,
            'value' => $r['count'] ?? $r['state'],
            'threshold' => '>= 1 (advisory)',
            'message' => $messages[$r['state']] ?? $r['state'],
        ];
    }

    /**
     * @param  array<string, scalar>  $query
     * @return array{configured: bool, reachable: bool, count: ?int, detail: string}
     */
    protected function probeLangfuseCount(string $path, array $query): array
    {
        $host = rtrim((string) config('langfuse.host', ''), '/');
        $publicKey = (string) config('langfuse.public_key', '');
        $secretKey = (string) config('langfuse.secret_key', '');
        $configured = (bool) config('langfuse.enabled', false)
            && $host !== '' && $publicKey !== '' && $secretKey !== '';

        if (! $configured) {
            return ['configured' => false, 'reachable' => false, 'count' => null, 'detail' => 'não configurado'];
        }

        try {
            $response = \Illuminate\Support\Facades\Http::withBasicAuth($publicKey, $secretKey)
                ->acceptJson()
                ->timeout((int) config('langfuse.timeout', 5))
                ->get($host.$path, $query);

            if (! $response->successful()) {
                return ['configured' => true, 'reachable' => false, 'count' => null, 'detail' => "HTTP {$response->status()}"];
            }

            $count = $response->json('meta.totalItems');

            return [
                'configured' => true,
                'reachable' => true,
                'count' => is_numeric($count) ? (int) $count : null,
                'detail' => '',
            ];
        } catch (\Throwable $e) {
            return [
                'configured' => true,
                'reachable' => false,
                'count' => null,
                'detail' => mb_substr($e->getMessage(), 0, 80),
            ];
        }
    }

    /**
     * @return array{ok: bool, state: string, count: ?int, advisory: true}
     */
    public static function evaluateOnlineEvalUptime(
        bool $enabled,
        bool $configured,
        bool $reachable,
        ?int $scoreCount,
    ): array {
        if (! $enabled) {
            return ['ok' => false, 'state' => 'desligado', 'count' => null, 'advisory' => true];
        }
        if (! $configured) {
            return ['ok' => false, 'state' => 'nao-configurado', 'count' => null, 'advisory' => true];
        }
        if (! $reachable) {
            return ['ok' => false, 'state' => 'inacessivel', 'count' => null, 'advisory' => true];
        }
        if ($scoreCount === null) {
            return ['ok' => false, 'state' => 'ilegivel', 'count' => null, 'advisory' => true];
        }
        if ($scoreCount < 1) {
            return ['ok' => false, 'state' => 'sem-score', 'count' => $scoreCount, 'advisory' => true];
        }

        return ['ok' => true, 'state' => 'vivo', 'count' => $scoreCount, 'advisory' => true];
    }

    /**
     * Lógica pura do heartbeat de traces — pública e estática pra ser testável sem HTTP
     * nem relógio real (mesmo padrão de evaluateCanaryFreshness / evaluateInboundFlow).
     *
     * Contrato (US-COPI-138), NÃO derivado da implementação:
     *   - sem credencial + dev/CI   → pula (dev/CI não medem)
     *   - sem credencial + prod      → ADVISORY "desligado-prod" (visível, NÃO pagina)
     *   - API não respondeu         → ALERTA (sem resposta não há prova de fluxo)
     *   - respondeu sem contagem    → ALERTA "ilegível" (o monitor apodreceu; não é 0)
     *   - contagem < threshold      → ALERTA (fluxo morto = o buraco de 7 semanas)
     *   - contagem >= threshold     → verde
     *
     * @return array{ok: bool, state: string, count: ?int, advisory?: bool}
     */
    public static function evaluateTraceUptime(
        bool $configured,
        bool $reachable,
        ?int $traceCount,
        int $threshold = 1,
        bool $isProd = false,
    ): array {
        if (! $configured) {
            // Em prod, telemetria desligada não some silenciosa: advisory (visível, não
            // pagina — pode ser desligamento intencional). Em dev/CI, pula limpo.
            return $isProd
                ? ['ok' => false, 'state' => 'desligado-prod', 'count' => null, 'advisory' => true]
                : ['ok' => true, 'state' => 'nao-configurado', 'count' => null];
        }

        if (! $reachable) {
            return ['ok' => false, 'state' => 'inacessivel', 'count' => null];
        }

        if ($traceCount === null) {
            return ['ok' => false, 'state' => 'ilegivel', 'count' => null];
        }

        $count = max(0, $traceCount);

        return $count >= $threshold
            ? ['ok' => true, 'state' => 'vivo', 'count' => $count]
            : ['ok' => false, 'state' => 'mudo', 'count' => $count];
    }

    /**
     * Códigos que o provedor devolve quando a CONTA está sem crédito. São enums do
     * contrato HTTP (`error.type` / `error.code`) — nunca a `error.message`, que é
     * prosa, muda sem aviso e não é contrato.
     */
    public const QUOTA_CODIGOS_SEM_CREDITO = ['insufficient_quota', 'credit_balance_exhausted'];

    /** Chave de cache com o instante ISO da última sonda `ok` (separa episódios de falta de crédito). */
    public const QUOTA_ULTIMO_OK_CACHE = 'jana:health:llm_quota:ultimo_ok';

    /**
     * Modelo da sonda: o mais barato do catálogo. A quota é da CONTA/projeto, não do
     * modelo — sondar com o mais barato responde a MESMA pergunta pagando o mínimo
     * (~10 tokens de input por chamada). Sem crédito, é recusada antes de faturar.
     *
     * FREQUÊNCIA — medida no oráculo, não deduzida (§5 2026-07-17). A 1ª redação deste
     * bloco dizia "1×/dia" por eu ter suposto a cadência a partir do docblock do topo do
     * arquivo, em vez de perguntar ao runtime. `php artisan schedule:list` em prod mostra
     * DUAS entradas de `jana:health-check --notify`:
     *   0 6 * * *   → diária 06:00
     *   7 * * * *   → DE HORA EM HORA, minuto 7
     * Logo ~25 sondas/dia (~250 tokens de input/dia ≈ US$ 0,01/ano no gpt-4o-mini — segue
     * desprezível, mas o número anterior estava errado). Confirmado pelo rastro real: a
     * task HITL-LLM-QUOTA acumulou 9 eventos `re-escalado` entre 02/09 20:30 e 03/09
     * 06:54, um por execução — e continuou sendo UMA task, que é a idempotência do
     * `HitlEscalationService` provada em produção.
     */
    public const QUOTA_PROBE_MODEL = 'gpt-6-luna';

    /**
     * Check 10g — Provedor LLM sem crédito (incidente 2026-08-31 20:02 → 2026-09-02).
     *
     * O BURACO (história completa na L-OP-005): sem crédito a Jana emudeceu e os checks
     * só viam SINTOMA — um pintou VERDE, porque `custo_brain_b_24h` mede `custo <= teto`
     * e custo zero por provedor morto passa no teto (§5 2026-07-29).
     *
     * POR QUE SONDA, E NÃO LOG (medido em prod 2026-09-02, não suposto) — a fonte
     * preferida seria o log estruturado do provider, e ela NÃO tem o dado:
     *
     *   # canal `copiloto-ai`, 14 arquivos diários → ZERO ocorrências:
     *   grep -c "429" storage/logs/copiloto-ai-2026-*.log       # 0 em 14 de 14
     *   # `laravel.log` (1,0 GB) TEM o dado, mas nenhuma ocorrência é DATÁVEL:
     *   grep -E "insufficient_quota|credit_balance_exhausted" storage/logs/laravel.log \
     *     | grep -cE "^\[20[0-9]{2}-"                           # 0 de 40
     *
     * O par (timestamp, motivo) nunca coexiste na mesma linha — o motivo cai no corpo
     * JSON da exceção e o cabeçalho datado carrega outra mensagem, então um check "nas
     * últimas 24h" teria que remontar blocos multi-linha: o parse frágil que a regra
     * proíbe. Perguntamos ao ORÁCULO em vez de deduzir do rastro (§5 2026-07-17).
     *
     * FP MEDIDO ANTES DE LIGAR (proibicoes §"LIGUE A MÁQUINA" #4) — corpus de 30d de log
     * de prod, via `grep -oE ... | wc -l`: insufficient_quota=30 ·
     * credit_balance_exhausted=30 · rate_limit_exceeded=0 · tokens/requests_exceeded=0.
     * **FP = 0 de 30.** O predicado por enum separa os dois erros que chegam com o MESMO
     * 429 e pedem ações OPOSTAS — recarregar crédito ([W]) vs backoff (nosso) —
     * distinção que o `RagasJudgeService` já aprendera a logar (PR #6540).
     *
     * ESCALAÇÃO: `sem-credito` é falha DURA e vira UMA task HITL `blocked`/`wagner`
     * (`HITL-LLM-QUOTA`), canal que o `brief-fetch` imprime. `[C]` não manuseia chave nem
     * billing (US-COPI-145). Idempotente: re-escalar atualiza a MESMA task.
     *
     * Reproduzir a sonda à mão (a chave nunca é ecoada):
     *   K=$(grep -m1 '^OPENAI_API_KEY=' .env | cut -d= -f2-)
     *   curl -s -w '\nHTTP=%{http_code}\n' -H "Authorization: Bearer $K" \
     *     -H 'Content-Type: application/json' \
     *     -d '{"model":"gpt-6-luna","max_completion_tokens":16,"messages":[{"role":"user","content":"ping"}]}' \
     *     https://api.openai.com/v1/chat/completions
     *
     * @see Modules\Jana\Services\TaskRegistry\HitlEscalationService
     * @see memory/requisitos/Jana/LICOES-OPERACAO.md  L-OP-005
     */
    protected function checkLlmProviderQuota(): array
    {
        // A sonda faz UMA chamada externa à conta paga: só em produção. Em dev/CI não
        // mediria nada útil e ainda sairia pela rede a cada run da suíte. Mesmo gate do
        // checkLangfuseTraceUptime24h, alinhado ao schedule `->environments(['live'])`.
        $probe = app()->environment(['production', 'live'])
            ? $this->probeLlmProviderQuota()
            : ['configured' => false, 'reachable' => false, 'status' => null,
                'error_code' => null, 'detail' => 'fora de produção'];

        $r = self::evaluateLlmProviderQuota(
            $probe['configured'], $probe['reachable'], $probe['status'], $probe['error_code'],
        );

        // Última vez que a conta respondeu com crédito. Separa um episódio novo de falta de
        // crédito do anterior: a task HITL fechada antes disso reabre (incidente 10–14/12/2026,
        // em que a task de setembro, cancelada, engoliu ~60 avisos em 4 dias).
        if ($r['state'] === 'ok') {
            \Illuminate\Support\Facades\Cache::forever(self::QUOTA_ULTIMO_OK_CACHE, now()->toIso8601String());
        }

        if ($r['state'] === 'sem-credito') {
            $this->escalarQuotaParaHitl($probe['error_code']);
        }

        $codigo = $probe['error_code'] ?? 'sem código';

        $messages = [
            'nao-configurado' => "Skipped ({$probe['detail']} — a sonda só roda em produção e com chave)",
            'nao-medido' => "SEM MEDIÇÃO: provedor inacessível ({$probe['detail']}) — não afirma "
                . 'crédito nem falta dele. Advisory: erro de instrumento não vira veredito.',
            'sem-credito' => "PROVEDOR SEM CRÉDITO (HTTP {$probe['status']} · {$codigo}) — chat, metas, "
                . 'PR UI Judge e Daily Brief param juntos. Escalado como HITL-LLM-QUOTA '
                . '(blocked/wagner) no canal do brief-fetch; recarregar ou trocar de provedor é [W].',
            'credencial-recusada' => "ALERTA: credencial recusada (HTTP {$probe['status']} · "
                . "{$codigo}) — chave inválida, revogada ou sem acesso ao projeto.",
            'rate-limit' => "Advisory: 429 de CONCORRÊNCIA ({$codigo}), não de crédito — transitório, "
                . 'resolve com backoff.',
            'erro-provedor' => "Advisory: provedor respondeu HTTP {$probe['status']} ({$codigo}) — "
                . 'falha do lado deles, geralmente transitória.',
            'ok' => 'Provedor aceitou a chamada — conta com crédito',
        ];

        return [
            'name' => 'llm_provider_quota',
            'ok' => $r['ok'],
            'advisory' => $r['advisory'] ?? false,
            'value' => $r['state'],
            'threshold' => 'provedor aceita chamada',
            'message' => $messages[$r['state']] ?? $r['state'],
        ];
    }

    /**
     * Sonda o provedor com a chamada mais barata possível. Não julga — quem julga é o
     * `evaluateLlmProviderQuota`.
     *
     * @return array{configured: bool, reachable: bool, status: ?int, error_code: ?string, detail: string}
     */
    protected function probeLlmProviderQuota(): array
    {
        // config() e não env(): sob `config:cache` o env() fora de config/ devolve null
        // e o check ficaria eternamente "nao-configurado" em prod (config/services.php:54).
        $apiKey = (string) config('services.openai.api_key', '');

        if ($apiKey === '') {
            return [
                'configured' => false, 'reachable' => false,
                'status' => null, 'error_code' => null, 'detail' => 'sem chave',
            ];
        }

        try {
            $response = \Illuminate\Support\Facades\Http::withToken($apiKey)
                ->acceptJson()
                ->timeout(20)
                ->post('https://api.openai.com/v1/chat/completions', [
                    'model' => self::QUOTA_PROBE_MODEL,
                    // gpt-6-luna recusa `max_tokens` (400 unsupported_parameter) e, com
                    // `max_completion_tokens: 1`, devolve 400 por não caber o raciocínio.
                    // Com 16 responde 200 (medido em prod 2026-12-15). Com `max_tokens` a
                    // sonda virou "erro-provedor" desde 14/12 e ficou cega para falta de crédito.
                    'max_completion_tokens' => 16,
                    'messages' => [['role' => 'user', 'content' => 'ping']],
                ]);

            // `error.code` é o específico (credit_balance_exhausted), `error.type` o
            // guarda-chuva (insufficient_quota). Enums; a `message` é prosa e NÃO entra.
            $codigo = $response->json('error.code') ?? $response->json('error.type');

            return [
                'configured' => true, 'reachable' => true, 'status' => $response->status(),
                'error_code' => is_string($codigo) && $codigo !== '' ? $codigo : null,
                'detail' => '',
            ];
        } catch (\Throwable $e) {
            return [
                'configured' => true, 'reachable' => false, 'status' => null,
                'error_code' => null, 'detail' => mb_substr($e->getMessage(), 0, 80),
            ];
        }
    }

    /**
     * Veredito puro — estático pra ser testável sem HTTP nem DB (padrão do
     * `evaluateTraceUptime`). Contrato, NÃO derivado da implementação:
     *   sem chave → pula · inacessível → "nao-medido" ADVISORY ("não consegui medir"
     *   não é estado do objeto medido, §5 2026-07-29) · 200 → verde · enum de quota →
     *   DURO "sem-credito" (escala HITL) · 401/403 → DURO "credencial-recusada" ·
     *   429 com outro enum → ADVISORY "rate-limit" · resto → ADVISORY "erro-provedor".
     *
     * A ordem importa: o enum de quota vem ANTES do 429 genérico, senão o caso que
     * exige [W] (recarregar) é engolido pelo que se resolve sozinho (backoff).
     *
     * @return array{ok: bool, state: string, advisory?: bool}
     */
    public static function evaluateLlmProviderQuota(
        bool $configured,
        bool $reachable,
        ?int $status,
        ?string $errorCode,
    ): array {
        if (! $configured) {
            return ['ok' => true, 'state' => 'nao-configurado'];
        }

        if (! $reachable) {
            return ['ok' => false, 'state' => 'nao-medido', 'advisory' => true];
        }

        if ($status === 200) {
            return ['ok' => true, 'state' => 'ok'];
        }

        if (in_array((string) $errorCode, self::QUOTA_CODIGOS_SEM_CREDITO, true)) {
            return ['ok' => false, 'state' => 'sem-credito'];
        }

        if ($status === 401 || $status === 403) {
            return ['ok' => false, 'state' => 'credencial-recusada'];
        }

        if ($status === 429) {
            return ['ok' => false, 'state' => 'rate-limit', 'advisory' => true];
        }

        return ['ok' => false, 'state' => 'erro-provedor', 'advisory' => true];
    }

    /**
     * Materializa a pendência no canal HITL que o `brief-fetch` imprime. Fail-open:
     * o transporte nunca derruba o sentinela — o check já reportou `sem-credito` e o
     * exit code cai de qualquer jeito.
     */
    private function escalarQuotaParaHitl(?string $codigo): void
    {
        try {
            $ultimoOk = \Illuminate\Support\Facades\Cache::get(self::QUOTA_ULTIMO_OK_CACHE);
            $ultimoOk = is_string($ultimoOk) ? \Illuminate\Support\Carbon::parse($ultimoOk) : null;
            app(HitlEscalationService::class)->escalar(
                chave: 'LLM-QUOTA',
                titulo: 'Provedor LLM sem crédito — Jana, brief e PR UI Judge mudos',
                descricao: 'A sonda diária do `jana:health-check` recebeu do provedor o código `'
                    . ($codigo ?? 'insufficient_quota') . "`.\n\nImpacto: chat da Jana, sugestão "
                    . 'de metas, PR UI Judge e Daily Brief param juntos — o brief é o sintoma mais '
                    . "visível (`brief_uptime_24h` fica STALE).\n\nSaídas (decisão [W] — `[C]` não "
                    . 'manuseia chave nem billing, US-COPI-145): recarregar crédito na conta do '
                    . 'provedor, OU pôr `ANTHROPIC_API_KEY` no .env de prod e apontar a Jana pro '
                    . "provedor secundário (US-COPI-135).\n\nFechar esta task (done/cancelled) "
                    . 'silencia o escalonamento — o sentinela não reabre.',
                modulo: 'Jana',
                prioridade: 'p0',
                origem: 'jana:health-check',
                reabrirSeFechadaAntesDe: $ultimoOk,
            );
        } catch (\Throwable $e) {
            Log::channel('single')->warning('llm_provider_quota: escalação HITL falhou', [
                'erro' => mb_substr($e->getMessage(), 0, 120),
            ]);
        }
    }

    /**
     * Check `ia_fora` — a IA está em queda agora, pelo MonitorDaIa (falhas reais das chamadas,
     * não sonda). Advisory: a queda já é avisada ao dono pelo próprio monitor (WhatsApp + e-mail,
     * L-OP-006); aqui ela só fica visível na tabela, sem dobrar o exit code do `llm_provider_quota`.
     */
    protected function checkIaFora(): array
    {
        $estado = app(\Modules\Jana\Services\IaFora\MonitorDaIa::class)->estado();

        return [
            'name' => 'ia_fora',
            'ok' => $estado === null,
            'advisory' => true,
            'value' => $estado === null ? 'respondendo' : $estado['motivo'],
            'threshold' => 'IA respondendo',
            'message' => $estado === null
                ? 'A IA está respondendo'
                : "IA FORA desde {$estado['desde']} ({$estado['motivo']}, {$estado['falhas']} falhas) — "
                    . ($estado['avisado'] ? 'dono avisado' : 'aviso espera o horário comercial'),
        ];
    }

    /** Tabela-alvo do write-canary (check 10b). @see migration create_jana_health_write_canary_table. */
    public const WRITE_CANARY_TABLE = 'jana_health_write_canary';

    /** Mensagem-sentinela que força o rollback da transação de prova (não é erro real). */
    private const WRITE_CANARY_ROLLBACK = '__jana_write_canary_rollback__';

    /**
     * Check 10b — DB write canary (incidente 2026-06-21 · GRANT INSERT revogado).
     *
     * Prova que o usuário de DB consegue ESCREVER. Nenhum outro check faz isso — são
     * SELECTs (multi-tenant, PII, drift) ou degradam gracioso. Quando o usuário de prod
     * `u906587222_oimpresso` perdeu INSERT/UPDATE no Hostinger (20/jun ~22:50), os 17
     * checks seguiram VERDES enquanto TODA gravação do app falhava com MySQL 1142
     * (~8.9k erros em 2h) — o anti-padrão "a suíte mente" que a auditoria de sentinelas
     * (2026-06-20) caça. Este check fecha esse buraco.
     *
     * Mecânica: INSERT de prova numa tabela-alvo dedicada DENTRO de uma transação
     * SEMPRE revertida — prova o privilégio sem persistir linha, sem tocar tabela de
     * negócio nem disparar Observer. Check DURO: escrita morta derruba o exit code e
     * dispara o ALERT do cron 06:00 — exatamente o que faltou no incidente.
     *
     * Driver-agnóstico (MySQL prod + SQLite CI). Skip gracioso se a tabela ainda não
     * existe (pré-migração/instalação nova — ela própria precisa de CREATE, que o
     * mesmo GRANT revoga; por isso o fix do grant vem ANTES do deploy deste guard).
     */
    protected function checkDbWriteCanary(): array
    {
        $name = 'db_write_canary';

        try {
            if (! \Illuminate\Support\Facades\Schema::hasTable(self::WRITE_CANARY_TABLE)) {
                return [
                    'name' => $name,
                    'ok' => true,
                    'value' => 'n/a',
                    'threshold' => 'writable',
                    'message' => 'Skipped (tabela canário ausente — pré-migração/instalação nova)',
                ];
            }

            try {
                DB::transaction(function (): void {
                    DB::table(self::WRITE_CANARY_TABLE)->insert([
                        'probe' => self::WRITE_CANARY_ROLLBACK,
                        'pinged_at' => now(),
                    ]);

                    // Rollback intencional: a prova é o INSERT ter sido ACEITO; a linha
                    // nunca persiste. Sentinela revertida pelo próprio DB::transaction.
                    throw new \RuntimeException(self::WRITE_CANARY_ROLLBACK);
                });
            } catch (\Throwable $e) {
                if ($e->getMessage() !== self::WRITE_CANARY_ROLLBACK) {
                    throw $e; // falha REAL de escrita — trata no catch externo
                }
                // INSERT aceito e revertido → escrita OK.
            }

            return [
                'name' => $name,
                'ok' => true,
                'value' => 'writable',
                'threshold' => 'writable',
                'message' => 'INSERT de prova aceito (revertido) — usuário de DB pode escrever',
            ];
        } catch (\Throwable $e) {
            $denied = self::isWriteDenied($e->getMessage());

            return [
                'name' => $name,
                'ok' => false,
                'value' => $denied ? 'denied' : 'error',
                'threshold' => 'writable',
                'message' => $denied
                    ? 'ALERTA Tier 0 ESCRITA: INSERT negado (' . mb_substr($e->getMessage(), 0, 90)
                        . ') — usuário de DB sem privilégio de escrita; toda gravação do app falha. Restaurar GRANT INSERT/UPDATE no hPanel Hostinger.'
                    : 'ERRO no canário de escrita: ' . mb_substr($e->getMessage(), 0, 90),
            ];
        }
    }

    /**
     * Predicado puro: a mensagem de erro indica negação de privilégio de escrita?
     * MySQL reporta GRANT faltando como `SQLSTATE[42000] ... 1142 ... command denied`
     * (mascarado como "Syntax error or access violation"). Público + estático pra ser
     * testável sem DB (mesmo padrão de allChecksOk / evaluateInboundFlow).
     */
    public static function isWriteDenied(string $message): bool
    {
        return str_contains($message, '1142')
            || stripos($message, 'command denied') !== false;
    }

    /**
     * Cota de armazenamento do DB no plano Hostinger (MB).
     *
     * Era 6144 (cota do plano em 2026-06). Em 2026-12-22 o banco bateu o limite
     * de 2 GB do plano atual e o Hostinger cortou a escrita às 05:30 — com este
     * check VERDE, porque media 2766 MB contra 6144 (45%). A chave
     * `jana.db_quota_mb` nunca foi declarada em nenhum config, então o default
     * aqui é o valor que vale em produção: troque-o quando o plano mudar.
     */
    public const DB_QUOTA_MB_DEFAULT = 2048;

    /** 85% de 2048 MB = ~1741 MB: o alerta acende uns 300 MB antes do corte. */
    public const DB_QUOTA_WARN_PCT_DEFAULT = 85;

    /**
     * Check 10c — DB storage quota (a CAUSA do incidente 2026-06-21).
     *
     * O db_write_canary pega o SINTOMA (escrita morta); este pega a CAUSA antes dela
     * acontecer. Ao bater a cota de disco do plano, o Hostinger AUTO-REVOGA
     * INSERT/UPDATE/CREATE — toda escrita do ERP morre. Em 2026-06-21 a tabela
     * mcp_memory_documents_history inflada (5 GB) levou o DB a 6180/6144 MB → escrita
     * revogada por horas, com os 17 checks verdes. Este check acende ANTES (>= warnPct
     * da cota), dando tempo de liberar espaço antes do provedor cortar.
     *
     * Mede só o DB da app — information_schema enxerga apenas as tabelas com
     * privilégio; as bases legadas da conta (~300 MB estáticos) não entram, mas a app
     * é a parte dominante e a que cresce. Cota/limiar via config (jana.db_quota_mb /
     * jana.db_quota_warn_pct). Skip em não-MySQL (SQLite CI).
     */
    protected function checkDbStorageQuota(): array
    {
        $name = 'db_storage_quota';

        if (DB::getDriverName() !== 'mysql') {
            return [
                'name' => $name, 'ok' => true, 'value' => 'n/a',
                'threshold' => 'mysql only', 'message' => 'Skipped (driver não-MySQL)',
            ];
        }

        try {
            $quotaMb = (int) config('jana.db_quota_mb', self::DB_QUOTA_MB_DEFAULT);
            $warnPct = (int) config('jana.db_quota_warn_pct', self::DB_QUOTA_WARN_PCT_DEFAULT);
            $usedMb = (float) (DB::selectOne(
                'SELECT ROUND(SUM(data_length + index_length) / 1024 / 1024, 1) mb
                   FROM information_schema.tables WHERE table_schema = DATABASE()'
            )->mb ?? 0);
            $pct = $quotaMb > 0 ? (int) round($usedMb / $quotaMb * 100) : 0;
            $exceeded = self::dbQuotaExceeded($usedMb, $quotaMb, $warnPct);

            return [
                'name' => $name,
                'ok' => ! $exceeded,
                'value' => "{$usedMb}MB ({$pct}%)",
                'threshold' => "< {$warnPct}% de {$quotaMb}MB",
                'message' => $exceeded
                    ? "ALERTA cota: DB em {$usedMb}MB ({$pct}% de {$quotaMb}MB) — ao bater 100% o Hostinger REVOGA INSERT/UPDATE e a escrita morre (incidentes 2026-06-21 e 2026-12-22). Liberar espaço / mover histórico pro CT 100; a maior tabela costuma ser mcp_cc_messages (ver team-mcp:retention-prune)."
                    : "DB em {$usedMb}MB ({$pct}% da cota {$quotaMb}MB)",
            ];
        } catch (\Throwable $e) {
            return [
                'name' => $name, 'ok' => false, 'value' => null,
                'threshold' => 'measurable', 'message' => 'ERRO: ' . mb_substr($e->getMessage(), 0, 80),
            ];
        }
    }

    /**
     * Predicado puro: o uso de disco do DB cruzou o limiar de alerta da cota?
     * Testável sem DB (mesmo padrão de isWriteDenied / allChecksOk).
     */
    public static function dbQuotaExceeded(float $usedMb, int $quotaMb, int $warnPct = 90): bool
    {
        if ($quotaMb <= 0) {
            return false;
        }

        return ($usedMb / $quotaMb * 100) >= $warnPct;
    }

    /**
     * Check 10d — MCP index sync gap (sentinela anti-apodrecimento · handoff
     * 2026-07-05 next_step #3 · a máquina que substitui o conserto na mão).
     *
     * O sync gap dos BRIEFINGs (docs canônicos existindo no git mas AUSENTES
     * do índice mcp_memory_documents) ficou invisível por semanas e custou
     * -11pp de recall@5 — todo monitor media qualidade DENTRO do índice, nunca
     * a AUSÊNCIA de um doc esperado. Este check compara os slugs que o próprio
     * sync coletaria AGORA (IndexarMemoryGitParaDb::slugsEsperados() — MESMA
     * coleta, fonte única, sem lista paralela pra driftar) contra os slugs
     * vivos na tabela. Doc esperado fora do índice = gap.
     *
     * DURO (não-advisory): gap de indexação = decisions-search/kb-answer
     * mentindo por omissão pro time inteiro — derruba exit + ALERT do cron.
     * O cron mcp:sync-memory roda a cada 5min, então qualquer gap presente às
     * 06:00 é real (o sync teve centenas de chances), não corrida de janela.
     *
     * Além da AUSÊNCIA, acusa STALE (indexed_at velho): todo run de sync toca
     * indexed_at de todo doc coletado MESMO SEM mudança de conteúdo (heartbeat
     * — ver IndexarMemoryGitParaDb::indexarArquivo, branch "sem mudança").
     * Doc vivo sem heartbeat >7d = sync não completa há dias (a classe do
     * residual "sync completo falha com deadlock/OOM" do handoff 2026-07-05).
     *
     * Skip gracioso: memory/ ausente (ambiente sem repo canon) ou tabela
     * ausente (pré-migração).
     *
     * @see Modules/Jana/Services/Mcp/IndexarMemoryGitParaDb.php (slugsEsperados)
     */
    protected function checkMcpIndexSyncGap(): array
    {
        $name = 'mcp_index_sync_gap';

        try {
            if (! is_dir(base_path('memory'))
                || ! \Illuminate\Support\Facades\Schema::hasTable('mcp_memory_documents')) {
                return [
                    'name' => $name, 'ok' => true, 'value' => 'n/a', 'threshold' => 0,
                    'message' => 'Skipped (memory/ ou tabela mcp_memory_documents ausente — dev/CI)',
                ];
            }

            $esperados = (new \Modules\Jana\Services\Mcp\IndexarMemoryGitParaDb(base_path(), 'health-check'))
                ->slugsEsperados();

            // Só docs VIVOS contam — soft-deletado com arquivo presente no git
            // é gap igual (o usuário não acha via search do mesmo jeito).
            // Pluck slug→indexed_at pro heartbeat de stale.
            $vivos = DB::table('mcp_memory_documents')
                ->whereIn('slug', $esperados)
                ->whereNull('deleted_at')
                ->pluck('indexed_at', 'slug')
                ->all();

            $r = self::indexSyncGapStats(
                $esperados,
                array_keys($vivos),
                $vivos,
                now()->subDays(self::MCP_INDEX_STALE_DIAS),
            );

            $nAusentes = count($r['ausentes']);
            $nStale = count($r['stale']);

            return [
                'name' => $name,
                'ok' => $nAusentes === 0 && $nStale === 0,
                'value' => $nAusentes + $nStale,
                'threshold' => 0,
                'message' => $nAusentes === 0 && $nStale === 0
                    ? "Todos os {$r['esperados']} docs canônicos do git estão no índice com heartbeat ≤" . self::MCP_INDEX_STALE_DIAS . 'd'
                    : "ALERTA sync gap: {$nAusentes} doc(s) canônico(s) fora do índice + {$nStale} stale (indexed_at >"
                        . self::MCP_INDEX_STALE_DIAS . "d sem heartbeat de sync) de {$r['esperados']} esperados — ex: "
                        . implode(' · ', array_slice(array_merge($r['ausentes'], $r['stale']), 0, 5))
                        . '. Rodar mcp:sync-memory e investigar deadlock/OOM (classe do gap dos BRIEFINGs 2026-07-04).',
            ];
        } catch (\Throwable $e) {
            return [
                'name' => $name, 'ok' => false, 'value' => null, 'threshold' => 0,
                'message' => 'ERRO: ' . mb_substr($e->getMessage(), 0, 80),
            ];
        }
    }

    /**
     * Janela de heartbeat do check 10d: doc vivo com indexed_at mais velho que
     * N dias = sync não completa há dias (deadlock/OOM), mesmo sem ausência.
     */
    public const MCP_INDEX_STALE_DIAS = 7;

    /**
     * Estatística pura do sync gap — testável sem DB nem filesystem (mesmo
     * padrão de evaluateInboundFlow / distillerFreshnessStats).
     *
     * AUSENTE = esperado pelo git, fora do índice vivo. STALE = vivo no índice
     * mas sem heartbeat de sync desde $limiteStale (indexed_at NULL conta como
     * stale: linha nunca tocada por sync moderno). Os 2 params extras são
     * opcionais — sem eles o contrato original (ausência-only) permanece.
     *
     * @param  list<string>  $esperados  slugs que a coleta do sync derivou do git
     * @param  list<string>  $vivos      slugs presentes (não soft-deletados) na tabela
     * @param  array<string, mixed>  $heartbeats  slug => indexed_at (string|DateTime|null) dos vivos
     * @return array{esperados:int, ausentes:list<string>, stale:list<string>}
     */
    public static function indexSyncGapStats(
        array $esperados,
        array $vivos,
        array $heartbeats = [],
        ?\DateTimeInterface $limiteStale = null,
    ): array {
        $vivosSet = array_flip($vivos);
        $ausentes = array_values(array_filter(
            $esperados,
            static fn (string $slug) => ! isset($vivosSet[$slug]),
        ));

        $stale = [];
        if ($limiteStale !== null) {
            foreach ($esperados as $slug) {
                if (! isset($vivosSet[$slug])) {
                    continue; // ausente já reportado — não conta duas vezes
                }

                $heartbeat = $heartbeats[$slug] ?? null;
                if ($heartbeat !== null && ! $heartbeat instanceof \DateTimeInterface) {
                    $heartbeat = new \DateTimeImmutable((string) $heartbeat);
                }

                if ($heartbeat === null || $heartbeat < $limiteStale) {
                    $stale[] = $slug;
                }
            }
        }

        return ['esperados' => count($esperados), 'ausentes' => $ausentes, 'stale' => $stale];
    }

    /**
     * Check 11 — Ledger de lições de operação (Reflexion runtime · advisory).
     *
     * Lê memory/requisitos/Jana/LICOES-OPERACAO.md e valida o LOOP DE GRADUAÇÃO: toda lição
     * de operação registrada precisa nascer graduada (MEC → vira check · JULG → vira
     * regra sempre-lida). Acende amarelo (advisory, não derruba cron) se alguma entrada
     * está malformada ou ainda `status:pendente` — fechando o loop por métrica
     * (Constituição v2 §4) sem construir mecanismo novo: é só mais um check.
     *
     * Advisory de propósito: drift de processo de governança não deve paginar à noite
     * nem falhar o exit/cron; reporta e fica visível no scorecard.
     *
     * Skip silencioso se o ledger ainda não existe (ambiente sem o doc / pré-merge).
     *
     * @see memory/requisitos/Jana/LICOES-OPERACAO.md
     * @see memory/decisions/proposals/jana-ledger-licoes-operacao-reflexion.md
     */
    protected function checkLessonLedgerGraduation(): array
    {
        $name = 'jana_lesson_ledger_graduation';
        $path = base_path('memory/requisitos/Jana/LICOES-OPERACAO.md');

        if (! is_file($path)) {
            return [
                'name' => $name,
                'ok' => true,
                'advisory' => true,
                'value' => 'n/a',
                'threshold' => 0,
                'message' => 'Skipped (ledger LICOES-OPERACAO.md ausente — pré-merge/dev)',
            ];
        }

        $r = self::parseLessonLedger((string) file_get_contents($path));
        $problemas = array_merge(
            array_map(fn ($id) => "{$id} (malformada)", $r['malformed']),
            array_map(fn ($id) => "{$id} (pendente)", $r['overdue']),
        );
        $count = count($problemas);

        return [
            'name' => $name,
            'ok' => $count === 0,
            'advisory' => true,
            'value' => $count,
            'threshold' => 0,
            'message' => $count === 0
                ? "{$r['total']} lição(ões) de operação — todas graduadas (MEC→check / JULG→regra)"
                : 'Loop de graduação aberto: ' . implode(' · ', array_slice($problemas, 0, 6))
                    . ($count > 6 ? ' (+' . ($count - 6) . ' mais)' : ''),
        ];
    }

    /**
     * Os DOIS ledgers de lições que a governança mecaniza (camada [CC]×Jana).
     * `path` relativo ao base_path; `header` = regex de header (grupo 1 = ID).
     *
     * @var array<string, array{path:string, header:string}>
     */
    public const GOVERNANCA_LEDGERS = [
        'operacao' => ['path' => 'memory/requisitos/Jana/LICOES-OPERACAO.md', 'header' => '/^###\s+(L-OP-\d+)\b/m'],
        'cc'       => ['path' => 'memory/LICOES_CC.md',             'header' => '/^##\s+(L-\d+)\b/m'],
    ];

    /**
     * Estatística de graduação de UM ledger (reusa parseLessonLedger).
     *
     * `graduadas` = lições com Graduação válida + status:done · `pendentes` = resto
     * (status:pendente, malformada OU sem linha de Graduação). `graduation_ratio` =
     * graduadas / total (ledger vazio = 1.0, vacuosamente "fechado").
     *
     * @return array{total:int, graduadas:int, pendentes:int, pendentes_ids:list<string>, graduation_ratio:float}|null  null se o arquivo não existe
     */
    public static function ledgerGraduationStats(string $absPath, string $headerPattern): ?array
    {
        if (! is_file($absPath)) {
            return null;
        }

        $r = self::parseLessonLedger((string) file_get_contents($absPath), $headerPattern);
        $pendentesIds = array_values(array_unique(array_merge($r['overdue'], $r['malformed'])));
        $graduadas = max(0, $r['total'] - count($pendentesIds));
        $ratio = $r['total'] > 0 ? round($graduadas / $r['total'], 4) : 1.0;

        return [
            'total'            => $r['total'],
            'graduadas'        => $graduadas,
            'pendentes'        => count($pendentesIds),
            'pendentes_ids'    => $pendentesIds,
            'graduation_ratio' => $ratio,
        ];
    }

    /**
     * Check governanca_graduation_ratio (ADVISORY · camada 3 do placar [CC]×Jana).
     *
     * Espelha `jana_lesson_ledger_graduation` mas pros DOIS ledgers (operação + [CC]).
     * Acende amarelo se algum ledger tem `graduation_ratio < 1.0` ou lição pendente —
     * é a métrica contável da meta 9.7 (placar que regenera sozinho, não prosa digitada).
     * Advisory de propósito: drift de governança não derruba cron nem exit code.
     *
     * @see governanca:scorecard (Modules/Governance — agrega isto num JSON pro report [CC])
     */
    protected function checkGovernancaGraduationRatio(): array
    {
        $name = 'governanca_graduation_ratio';

        $partes = [];
        $algumProblema = false;
        $algumPresente = false;

        foreach (self::GOVERNANCA_LEDGERS as $key => $cfg) {
            $stats = self::ledgerGraduationStats(base_path($cfg['path']), $cfg['header']);
            if ($stats === null) {
                continue;
            }
            $algumPresente = true;
            $partes[] = sprintf(
                '%s %d/%d (%d%%)',
                $key,
                $stats['graduadas'],
                $stats['total'],
                (int) round($stats['graduation_ratio'] * 100)
            );
            if ($stats['graduation_ratio'] < 1.0 || $stats['pendentes'] > 0) {
                $algumProblema = true;
            }
        }

        if (! $algumPresente) {
            return [
                'name' => $name,
                'ok' => true,
                'advisory' => true,
                'value' => 'n/a',
                'threshold' => '100%',
                'message' => 'Skipped (nenhum ledger de lições presente — pré-merge/dev)',
            ];
        }

        return [
            'name' => $name,
            'ok' => ! $algumProblema,
            'advisory' => true,
            'value' => implode(' · ', $partes),
            'threshold' => '100%',
            'message' => $algumProblema
                ? 'Graduação incompleta (meta 9.7 = ambos 100%): ' . implode(' · ', $partes)
                : 'Ambos ledgers 100% graduados — ' . implode(' · ', $partes),
        ];
    }

    /**
     * Check protocol_freshness (ADVISORY · frescor do protocolo UC→charter→GUARD).
     *
     * Espelha em PHP o `scripts/design/audit/protocol-freshness.mjs` (que espelha o
     * molde `review-freshness.mjs` #2078). Acende amarelo quando:
     *   (a) UC com `guard:true` no registro sem GUARD linkado nos testes (regressão);
     *   (b) tela canon sem charter;
     *   (c) charter cita UC que não existe mais no registro (UC morto);
     *   + lista (advisory, ratchet via baseline) os UCs sem cobertura (gaps).
     *
     * A LEI (PROTOCOL/charter) continua de [W]; o check só ACENDE e o [CL] propõe
     * a reconciliação (§10.4). Emite storage/reports/protocol-freshness.json pro
     * ciclo diário (governanca:ciclo-diario) ler. Advisory: não derruba cron.
     *
     * @see scripts/design/audit/uc-registry.json  (fonte única UC→tela→GUARD)
     */
    protected function checkProtocolFreshness(): array
    {
        $name = 'protocol_freshness';
        $registryPath = base_path('scripts/design/audit/uc-registry.json');

        if (! is_file($registryPath)) {
            return [
                'name' => $name, 'ok' => true, 'advisory' => true, 'value' => 'n/a',
                'threshold' => '0 regressão', 'message' => 'Skipped (uc-registry.json ausente — ponte UC-guards não landada)',
            ];
        }

        $registry = json_decode((string) file_get_contents($registryPath), true);
        $baseline = is_file($b = base_path('scripts/design/audit/protocol-freshness-baseline.json'))
            ? (json_decode((string) file_get_contents($b), true)['sem_cobertura'] ?? [])
            : [];
        $baseSem = array_flip(is_array($baseline) ? $baseline : []);

        $testsText = $this->concatTestsText();
        $geradorWired = str_contains($testsText, 'uc-registry.json');

        $cobertos = $semCobertura = $guardQuebrado = $charterAusente = $ucMorto = [];
        $idsRegistro = [];
        foreach (($registry['screens'] ?? []) as $s) {
            foreach (($s['ucs'] ?? []) as $uc) {
                $idsRegistro[$uc['uc']] = true;
            }
        }

        foreach (($registry['screens'] ?? []) as $s) {
            $charterAbs = base_path($s['charter']);
            if (! is_file($charterAbs)) {
                $charterAusente[] = "{$s['id']}:{$s['charter']}";
            } else {
                // Formato do UC-id = fonte única scripts/lib/uc-regex.mjs (UC_CORE · ADR 0264).
                // Duplicação CONSCIENTE: PHP não roda Node. Espelha scripts/design/audit/
                // protocol-freshness.mjs::ucsCitadosNoCharter — mude os DOIS juntos.
                // Era '/UC-[A-Z0-9]+/', que truncava no hífen (UC-VSHOW-01 -> UC-VSHOW) e
                // reportava UC morto com id inexistente. Ver 2026-07-27.
                preg_match_all('/UC-(?:[A-Z][A-Z0-9]{0,5})?-?\d{1,3}[a-zA-Z]?/', (string) file_get_contents($charterAbs), $m);
                foreach (array_unique($m[0] ?? []) as $cit) {
                    if (! isset($idsRegistro[$cit])) {
                        $ucMorto[] = "{$s['id']}:{$cit}";
                    }
                }
            }
            foreach (($s['ucs'] ?? []) as $uc) {
                $tag = 'uc-' . strtolower((string) preg_replace('/^UC-/', '', $uc['uc']));
                if ($uc['guard'] ?? false) {
                    if ($geradorWired || str_contains($testsText, "'{$tag}'") || str_contains($testsText, "\"{$tag}\"")) {
                        $cobertos[] = "{$s['id']}:{$uc['uc']}";
                    } else {
                        $guardQuebrado[] = "{$s['id']}:{$uc['uc']}";
                    }
                } else {
                    $semCobertura[] = "{$s['id']}:{$uc['uc']}";
                }
            }
        }

        $novoSem = array_values(array_filter($semCobertura, fn ($x) => ! isset($baseSem[$x])));
        $acende = array_merge(
            array_map(fn ($x) => ['tipo' => 'sem_cobertura', 'ref' => $x], $semCobertura),
            array_map(fn ($x) => ['tipo' => 'guard_quebrado', 'ref' => $x], $guardQuebrado),
            array_map(fn ($x) => ['tipo' => 'charter_ausente', 'ref' => $x], $charterAusente),
            array_map(fn ($x) => ['tipo' => 'uc_morto', 'ref' => $x], $ucMorto),
        );
        $regressao = array_merge($guardQuebrado, $charterAusente, $ucMorto, $novoSem);

        $this->emitProtocolReport([
            'generated_against_sha' => null,
            'cobertos' => $cobertos,
            'acende' => $acende,
            'regressao_count' => count($regressao),
            'baseline_sem_cobertura' => array_keys($baseSem),
        ]);

        $value = sprintf('%d cobertos · %d gaps · %d regressão', count($cobertos), count($semCobertura), count($regressao));

        return [
            'name' => $name,
            'ok' => $regressao === [],
            'advisory' => true,
            'value' => $value,
            'threshold' => '0 regressão (gaps ⊆ baseline)',
            'message' => $regressao === []
                ? "Protocolo fresco — {$value} (gaps conhecidos no baseline)"
                : 'Regressão de protocolo (GUARD/charter/UC): ' . implode(' · ', array_slice($regressao, 0, 6)),
        ];
    }

    /** Concatena o texto dos testes Pest (procura wiring do gerador + tags uc-<id>). */
    private function concatTestsText(): string
    {
        $dir = base_path('tests');
        if (! is_dir($dir)) {
            return '';
        }
        $buf = '';
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if ($f->isFile() && $f->getExtension() === 'php') {
                $buf .= (string) file_get_contents($f->getPathname()) . "\n";
            }
        }

        return $buf;
    }

    /** @param array<string, mixed> $payload */
    private function emitProtocolReport(array $payload): void
    {
        try {
            $dir = storage_path('reports');
            if (! is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
            file_put_contents(
                $dir . '/protocol-freshness.json',
                json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n"
            );
        } catch (\Throwable) {
            // advisory — falha ao escrever o report não derruba o check.
        }
    }

    /**
     * Parser determinístico do ledger de lições de operação.
     *
     * Contrato (ver memory/requisitos/Jana/LICOES-OPERACAO.md → "Formato canônico"):
     *   - cada lição = bloco iniciado por `### L-OP-NNN`
     *   - linha `- **Graduação:** <MEC|JULG> · <check:`x`|regra:`y`> · status:<done|pendente>`
     *
     * Regras de validação:
     *   - sem linha Graduação OU tipo ∉ {MEC,JULG} → malformed
     *   - MEC com status done sem `check:` → malformed
     *   - JULG com status done sem `regra:` → malformed
     *   - status pendente (qualquer tipo) → overdue (loop ainda aberto)
     *
     * Público + estático pra ser testável sem tocar o filesystem real.
     *
     * Generalizado (W28 governanca:scorecard) pra rodar nos DOIS ledgers via
     * `$headerPattern`: default = ledger de operação (`### L-OP-NNN`). O ledger [CC]
     * (`memory/LICOES_CC.md`) usa `## L-NN` — passa o pattern correspondente. O grupo
     * de captura 1 do regex tem que ser o ID da lição.
     *
     * @return array{total:int, overdue:list<string>, malformed:list<string>}
     */
    public static function parseLessonLedger(string $content, string $headerPattern = '/^###\s+(L-OP-\d+)\b/m'): array
    {
        $overdue = [];
        $malformed = [];

        // Quebra em blocos por header de lição (### L-OP-NNN | ## L-NN ...).
        $blocos = preg_split($headerPattern, $content, -1, PREG_SPLIT_DELIM_CAPTURE);
        // $blocos = [prefixo, id1, corpo1, id2, corpo2, ...]
        $total = 0;
        for ($i = 1; $i < count($blocos); $i += 2) {
            $id = $blocos[$i];
            $corpo = $blocos[$i + 1] ?? '';
            $total++;

            if (! preg_match('/\*\*Gradua[çc][ãa]o:\*\*\s*(MEC|JULG)\b(.*)$/mu', $corpo, $m)) {
                $malformed[] = $id;
                continue;
            }
            $tipo = $m[1];
            $resto = $m[2];

            $pendente = (bool) preg_match('/status:\s*pendente/iu', $resto);
            if ($pendente) {
                $overdue[] = $id;
                continue;
            }

            // status:done (default) — exige o binding do tipo.
            if ($tipo === 'MEC' && ! preg_match('/check:\s*`?[\w-]+`?/u', $resto)) {
                $malformed[] = $id;
            } elseif ($tipo === 'JULG' && ! preg_match('/regra:\s*`?[^`·\s][^`·]*`?/u', $resto)) {
                $malformed[] = $id;
            }
        }

        return ['total' => $total, 'overdue' => $overdue, 'malformed' => $malformed];
    }

    protected function renderTable(array $checks, bool $allOk): void
    {
        $this->newLine();
        $this->line('┌─────────────────────────────────────────────────────────────────────────┐');
        $this->line('│  JANA HEALTH CHECK — ' . str_pad(now()->toDateTimeString(), 51) . '│');
        $this->line('└─────────────────────────────────────────────────────────────────────────┘');
        $this->newLine();

        $rows = collect($checks)->map(fn ($c) => [
            $c['ok'] ? '✓' : (($c['advisory'] ?? false) ? '⚠' : '✗'),
            $c['name'],
            $c['value'] !== null ? (string) $c['value'] : '—',
            (string) ($c['threshold'] ?? '—'),
            substr($c['message'], 0, 60),
        ])->toArray();

        $this->table(['', 'Check', 'Valor', 'Alvo', 'Status'], $rows);

        $this->newLine();
        $advisoryWarn = collect($checks)->filter(fn ($c) => ! $c['ok'] && ($c['advisory'] ?? false))->count();
        if ($allOk) {
            $total = count($checks);
            $msg = "✓ {$total} checks sem falha dura. Sistema saudável.";
            if ($advisoryWarn > 0) {
                // Sem o rótulo "(charter)": desde o ct100_reachability, advisory
                // também vem de sintoma rebaixado por causa raiz.
                $msg .= " ⚠ {$advisoryWarn} advisory pra revisar.";
            }
            $this->info($msg);
        } else {
            $failed = collect($checks)->filter(fn ($c) => ! $c['ok'] && ! ($c['advisory'] ?? false))->count();
            $this->error("✗ {$failed} check(s) falharam — investigar acima."
                . ($advisoryWarn > 0 ? " (+{$advisoryWarn} advisory ⚠)" : ''));
        }
        $this->newLine();
    }
}
