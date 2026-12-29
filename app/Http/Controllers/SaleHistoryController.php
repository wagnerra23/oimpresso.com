<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Fsm\Models\SaleStageHistory;
use App\Services\Sells\FormaDePagamento;
use App\Services\Sells\PagamentoDaVendaPeloFinanceiro;
use App\Transaction;
use App\TransactionPayment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\HttpFoundation\Response;

/**
 * US-SELL-035 — Timeline FSM de uma transaction.
 *
 * GET /api/sells/{id}/history → retorna histórico de transições da venda
 *   pra rendering em <SaleTimeline /> (Wave 3 frontend) ou consumo CLI.
 *
 * GET /api/sells/{id}/timeline-unified → agrega FSM + payments + activities
 *   (+ comments/audit_log se tabelas existirem) num único stream cronológico
 *   reverso pra Sells/Show + drawer. Gap #11 do parking lot pós-PR #1663.
 *
 * Multi-tenant Tier 0 (ADR 0093): HasBusinessScope em SaleStageHistory já
 * escopa por business_id da sessão. Cross-tenant attempt retorna 404.
 *
 * Permissão: `sale.history.view` (default ON pra roles vendas.*,
 * financeiro.*, gerencial). User sem permission → 403.
 */
class SaleHistoryController extends Controller
{
    /** Registros iguais até esta distância são a mesma gravação. */
    private const SEGUNDOS_DO_MESMO_ATO = 5;

    /**
     * A hora como a empresa a gravou, sem o fuso: é o que o resto da tela da venda mostra. Com o fuso, um computador em outro
     * fuso via o histórico em outra hora; e, em dois formatos, o pagamento caía antes do que aconteceu mais cedo no mesmo dia.
     */
    public static function hora(mixed $quando): ?string
    {
        return $quando ? \Illuminate\Support\Carbon::parse($quando)->format('Y-m-d\TH:i:s') : null;
    }

    public function index(Request $request, int $id): JsonResponse
    {
        if (! auth()->check()) {
            abort(Response::HTTP_UNAUTHORIZED);
        }

        if (! auth()->user()->can('sale.history.view')) {
            abort(Response::HTTP_FORBIDDEN, 'Sem permissão pra ver histórico de vendas.');
        }

        $businessId = (int) $request->session()->get('user.business_id');

        $items = SaleStageHistory::query()
            ->where('business_id', $businessId)
            ->where('transaction_id', $id)
            ->daVenda()
            // UC-SIDX-13: venda que a lista não mostra responde vazio, igual à de outra empresa.
            ->when(Transaction::soVeAsPropriasVendas($request->user()), fn ($q) => $q->whereIn(
                'transaction_id',
                Transaction::query()->where('business_id', $businessId)->where('id', $id)
                    ->queAListaMostraPara($request->user())->select('id'),
            ))
            ->with([
                'action:id,key,label,target_stage_id,side_effect_class,event_class',
                'fromStage:id,key,name,color',
                'toStage:id,key,name,color',
            ])
            ->orderByDesc('executed_at')
            ->limit(200)
            ->get();

        // user_id → name resolve manual (sem relationship em SaleStageHistory pra
        // evitar dependência circular com User; query 1+1 controlada)
        $userIds = $items->pluck('user_id')->filter()->unique()->values();
        $userNames = \DB::table('users')
            ->whereIn('id', $userIds)
            ->pluck('username', 'id')
            ->toArray();

        $payload = $items->map(function (SaleStageHistory $h) use ($userNames): array {
            return [
                'id' => $h->id,
                'executed_at' => self::hora($h->executed_at),
                'user' => [
                    'id' => $h->user_id,
                    'name' => $h->user_id ? ($userNames[$h->user_id] ?? null) : null,
                ],
                'action' => $h->action ? [
                    'key' => $h->action->key,
                    'label' => $h->action->label,
                    'has_side_effect' => ! empty($h->action->side_effect_class),
                    'has_event' => ! empty($h->action->event_class),
                ] : null,
                'from_stage' => $h->fromStage ? [
                    'key' => $h->fromStage->key,
                    'name' => $h->fromStage->name,
                    'color' => $h->fromStage->color,
                ] : null,
                'to_stage' => $h->toStage ? [
                    'key' => $h->toStage->key,
                    'name' => $h->toStage->name,
                    'color' => $h->toStage->color,
                ] : null,
                'payload' => $h->payload_snapshot,
            ];
        });

        return response()->json([
            'transaction_id' => $id,
            'count' => $items->count(),
            'items' => $payload,
        ]);
    }

    /**
     * GET /api/sells/{id}/timeline-unified
     *
     * Agrega 5 sources num único stream cronológico reverso:
     *   1. fsm_transition (sale_stage_history)
     *   2. payment (transaction_payments e o que entrou só pelo Financeiro)
     *   3. activity (activity_log via Spatie/Activitylog)
     *   4. comment (sale_item_comments — se tabela existir)
     *   5. audit (audit_log — se tabela existir)
     *
     * Multi-tenant Tier 0: business_id em TODA query (defense-in-depth).
     */
    public function timelineUnified(Request $request, int $id): JsonResponse
    {
        if (! auth()->check()) {
            abort(Response::HTTP_UNAUTHORIZED);
        }

        if (! auth()->user()->can('sale.history.view')) {
            abort(Response::HTTP_FORBIDDEN, 'Sem permissão pra ver histórico de vendas.');
        }

        $businessId = (int) $request->session()->get('user.business_id');

        // Multi-tenant guard antes de qualquer agregação — Transaction must exist + same biz + type=sell.
        $venda = Transaction::query()
            ->where('business_id', $businessId)
            ->where('id', $id)
            ->where('type', 'sell')
            ->queAListaMostraPara($request->user()) // UC-SIDX-13
            ->first();

        if (! $venda) {
            return response()->json([
                'message' => 'Venda não encontrada',
                'transaction_id' => $id,
                'count' => 0,
                'events' => [],
            ], 404);
        }

        $events = collect();

        // ── 1. FSM transitions ─────────────────────────────────────────
        $fsm = SaleStageHistory::query()
            ->where('business_id', $businessId)
            ->where('transaction_id', $id)
            ->daVenda()
            ->with([
                'action:id,key,label,target_stage_id',
                'fromStage:id,key,name,color',
                'toStage:id,key,name,color',
            ])
            ->orderByDesc('executed_at')
            ->limit(100)
            ->get();

        foreach ($fsm as $h) {
            $from = $h->fromStage?->name;
            $to = $h->toStage?->name ?? '—';
            $title = $from
                ? "{$from} → {$to}"
                : ($h->action?->label ?? 'Pipeline iniciado');

            $events->push([
                'type' => 'fsm_transition',
                'occurred_at' => self::hora($h->executed_at),
                'user_id' => $h->user_id,
                'icon' => 'ArrowRight',
                'tone' => $this->mapStageToTone($h->toStage?->color),
                'title' => $title,
                'description' => $h->action?->label ?? null,
                'payload' => [
                    'history_id' => $h->id,
                    'from_stage' => $from,
                    'to_stage' => $to,
                    'action_key' => $h->action?->key,
                    'motivo' => is_array($h->payload_snapshot)
                        ? ($h->payload_snapshot['motivo'] ?? null)
                        : null,
                ],
            ]);
        }

        // ── 2. Payments ────────────────────────────────────────────────
        $payments = TransactionPayment::query()
            ->where('business_id', $businessId)
            ->where('transaction_id', $id)
            ->orderByDesc('paid_on')
            ->limit(100)
            ->get();

        // As sete vagas livres de forma de pagamento têm o nome que a empresa deu (ex.: custom_pay_1 = Pix).
        $nomesDasFormas = json_decode((string) \App\Business::whereKey($businessId)->value('custom_labels'), true)['payments'] ?? [];

        foreach ($payments as $p) {
            $events->push([
                'type' => 'payment',
                'occurred_at' => self::hora($p->paid_on ?: $p->created_at),
                'user_id' => $p->created_by ?? null,
                'icon' => 'CreditCard',
                'tone' => 'green',
                'title' => sprintf('Pagamento R$ %s', number_format((float) $p->amount, 2, ',', '.')),
                'description' => $this->humanizePaymentMethod((string) ($p->method ?? ''), $nomesDasFormas),
                'payload' => [
                    'payment_id' => $p->id,
                    'amount' => (float) $p->amount,
                    'method' => $p->method,
                    'is_return' => (bool) ($p->is_return ?? false),
                ],
            ]);
        }

        // O "Receber" da gaveta e a tela do Financeiro não gravam pagamento na venda. O que está nos dois lados já veio acima.
        foreach (app(PagamentoDaVendaPeloFinanceiro::class)->historicoForaDaVenda($businessId, $id) as $baixa) {
            $events->push($this->eventoDoFinanceiro($baixa));
        }

        // ── 3. Activity log (Spatie/Activitylog) ───────────────────────
        try {
            $activities = Activity::query()
                ->where('subject_type', \App\Transaction::class)
                ->where('subject_id', $id)
                ->where(function ($q) use ($businessId) {
                    // business_id pode estar nullable em logs antigos — defense-in-depth:
                    // aceita activity sem business_id (legacy) OU exatamente nosso biz.
                    $q->where('business_id', $businessId)
                        ->orWhereNull('business_id');
                })
                ->orderByDesc('created_at')
                ->limit(100)
                ->get();

            foreach ($activities as $act) {
                $events->push([
                    'type' => 'activity',
                    'occurred_at' => self::hora($act->created_at),
                    'user_id' => $act->causer_id,
                    'icon' => 'FileText',
                    'tone' => 'neutral',
                    'title' => $this->humanizeActivityDescription((string) $act->description),
                    'description' => null, // o nome interno do registro (sales.transaction) segue só no payload
                    'payload' => [
                        'activity_id' => $act->id,
                        'log_name' => $act->log_name,
                        'event' => $act->event ?? null,
                    ],
                ]);
            }
        } catch (\Throwable $e) {
            // Skip silenciosamente se schema activity_log diferir do esperado.
        }

        // ── 4. Comments (sale_item_comments — se tabela existir) ───────
        if (\Schema::hasTable('sale_item_comments')) {
            try {
                $comments = \DB::table('sale_item_comments')
                    ->where('business_id', $businessId)
                    ->where('transaction_id', $id)
                    ->orderByDesc('created_at')
                    ->limit(100)
                    ->get();

                foreach ($comments as $c) {
                    $events->push([
                        'type' => 'comment',
                        'occurred_at' => self::hora($c->created_at ?? null),
                        'user_id' => $c->user_id ?? null,
                        'icon' => 'MessageSquare',
                        'tone' => 'amber',
                        'title' => 'Comentário',
                        'description' => isset($c->body) ? mb_substr((string) $c->body, 0, 140) : null,
                        'payload' => [
                            'comment_id' => $c->id ?? null,
                        ],
                    ]);
                }
            } catch (\Throwable $e) {
                // Skip silenciosamente.
            }
        }

        // ── 5. Audit log (audit_log — se tabela existir) ───────────────
        if (\Schema::hasTable('audit_log')) {
            try {
                $audits = \DB::table('audit_log')
                    ->where('business_id', $businessId)
                    ->where('entity_id', $id)
                    ->orderByDesc('created_at')
                    ->limit(100)
                    ->get();

                foreach ($audits as $a) {
                    $events->push([
                        'type' => 'audit',
                        'occurred_at' => self::hora($a->created_at ?? null),
                        'user_id' => $a->user_id ?? null,
                        'icon' => 'ShieldCheck',
                        'tone' => 'red',
                        'title' => isset($a->action) ? (string) $a->action : 'Auditoria',
                        'description' => isset($a->description) ? (string) $a->description : null,
                        'payload' => [
                            'audit_id' => $a->id ?? null,
                        ],
                    ]);
                }
            } catch (\Throwable $e) {
                // Skip silenciosamente.
            }
        }

        // Ordenar cronológico REVERSO + limit 100.
        $sorted = $this->juntarRepetidos($events
            ->sortByDesc(fn ($e) => $e['occurred_at'] ?? '')
            ->values())
            ->take(100)
            ->values();

        // Resolver users em batch (1 query).
        $userIds = $sorted->pluck('user_id')->filter()->unique()->values();
        $userNames = \DB::table('users')
            ->whereIn('id', $userIds)
            ->select(['id', 'username', 'first_name', 'last_name'])
            ->get()
            ->keyBy('id');

        $finalEvents = $sorted->map(function (array $e) use ($userNames): array {
            $uid = $e['user_id'] ?? null;
            $u = $uid ? ($userNames[$uid] ?? null) : null;
            $name = $u
                ? trim(((string) ($u->first_name ?? '')).' '.((string) ($u->last_name ?? ''))) ?: (string) ($u->username ?? '')
                : null;
            $abbr = $name ? $this->makeAbbr((string) $name) : null;

            return [
                'type' => $e['type'],
                'occurred_at' => $e['occurred_at'],
                'user' => $uid ? [
                    'id' => (int) $uid,
                    'name' => $name,
                    'abbr' => $abbr,
                ] : null,
                'icon' => $e['icon'],
                'tone' => $e['tone'],
                'title' => $e['title'],
                'description' => $e['description'],
                'payload' => $e['payload'],
            ];
        });

        return response()->json([
            'transaction_id' => $id,
            'count' => $finalEvents->count(),
            'events' => $finalEvents->values(),
            // UC-VSHOW-38: o "há 2h" conta a partir daqui, não do relógio do computador.
            'agora' => now()->format('Y-m-d\TH:i:s'),
        ]);
    }

    /**
     * Um recebimento feito no Financeiro, ou o desfazer dele. O valor é o que abateu da venda, igual ao da aba Pagamento;
     * multa, juros e desconto vão na linha de baixo, e o dia também, quando não é o do registro.
     *
     * @param  array{id: int, desfeito: bool, quando: string, data: string, meio: string, valor: float, acrescimo: float, desconto: float, quem: int}  $baixa
     * @return array<string, mixed>
     */
    private function eventoDoFinanceiro(array $baixa): array
    {
        $reais = fn (float $v): string => 'R$ '.number_format($v, 2, ',', '.');
        $forma = FormaDePagamento::formaDoFinanceiro($baixa['meio']); // nulo: desconto e imposto retido, que não são dinheiro recebido
        $dia = implode('/', array_reverse(explode('-', $baixa['data'])));

        return [
            'type' => 'payment',
            'occurred_at' => $baixa['quando'],
            'user_id' => $baixa['quem'],
            'icon' => 'CreditCard',
            'tone' => $baixa['desfeito'] ? 'red' : 'green',
            'title' => ($forma === null ? FormaDePagamento::nomeDoMeio($baixa['meio']) : 'Recebimento')
                .($baixa['desfeito'] ? ' desfeito ' : ' ').$reais($baixa['valor']),
            'description' => implode(' · ', array_filter([
                $forma,
                'Pelo Financeiro',
                $baixa['acrescimo'] > 0 ? 'mais '.$reais($baixa['acrescimo']).' de multa e juros' : null,
                $baixa['desconto'] > 0 ? 'menos '.$reais($baixa['desconto']).' de desconto' : null,
                ! $baixa['desfeito'] && $baixa['data'] !== substr($baixa['quando'], 0, 10) ? "recebido em {$dia}" : null,
            ])),
            'payload' => [
                'baixa_id' => $baixa['id'],
                'amount' => $baixa['desfeito'] ? -$baixa['valor'] : $baixa['valor'],
                'method' => $baixa['meio'],
                'desfeito' => $baixa['desfeito'],
            ],
        ];
    }

    /**
     * Uma gravação só da venda às vezes deixa dois ou três registros iguais no mesmo instante ("Venda alterada" repetida).
     * Na leitura, os iguais (mesmo título, mesma pessoa, até 5 segundos um do outro) viram uma linha; nenhum registro é
     * apagado e o `payload` diz quantos eram. Só vale para o registro de atividade: dois pagamentos iguais são dois
     * pagamentos, e dois comentários, dois comentários.
     *
     * @param  Collection<int, array<string, mixed>>  $eventos  do mais novo ao mais antigo
     * @return Collection<int, array<string, mixed>>
     */
    private function juntarRepetidos(Collection $eventos): Collection
    {
        $saida = [];
        $ultimo = []; // título e pessoa => posição na saída e a hora do último registro igual
        foreach ($eventos as $e) {
            if ($e['type'] !== 'activity' || ($hora = strtotime((string) $e['occurred_at'])) === false) {
                $saida[] = $e;

                continue;
            }
            $chave = $e['title'].'|'.$e['user_id'];
            if (isset($ultimo[$chave]) && $ultimo[$chave]['hora'] - $hora <= self::SEGUNDOS_DO_MESMO_ATO) {
                $posicao = $ultimo[$chave]['posicao'];
                $saida[$posicao]['payload']['registros'] = ($saida[$posicao]['payload']['registros'] ?? 1) + 1;
                $ultimo[$chave]['hora'] = $hora;

                continue;
            }
            $saida[] = $e;
            $ultimo[$chave] = ['posicao' => count($saida) - 1, 'hora' => $hora];
        }

        return collect($saida);
    }

    /**
     * Map stage color (sale_process_stages.color) → tone do unified timeline.
     */
    private function mapStageToTone(?string $color): string
    {
        return match ($color) {
            'green', 'emerald' => 'green',
            'red' => 'red',
            'amber', 'orange' => 'amber',
            'blue', 'cyan', 'indigo', 'violet' => 'blue',
            default => 'neutral',
        };
    }

    /**
     * Humaniza method do TransactionPayment (cash → "Dinheiro" etc).
     */
    private function humanizePaymentMethod(string $method, array $nomesDaEmpresa = []): ?string
    {
        if (str_starts_with($method, 'custom_pay_')) {
            return trim((string) ($nomesDaEmpresa[$method] ?? '')) ?: ($method === 'custom_pay_1' ? 'Pix' : 'Outra forma');
        }
        $map = [
            'cash' => 'Dinheiro',
            'card' => 'Cartão',
            'cheque' => 'Cheque',
            'bank_transfer' => 'Transferência',
            'pix' => 'PIX',
            'boleto' => 'Boleto',
            'credit_card' => 'Cartão de Crédito',
            'debit_card' => 'Cartão de Débito',
        ];

        return $map[$method] ?? ($method ?: null);
    }

    /**
     * Humaniza activity_log.description (snake_case → "Snake Case").
     */
    private function humanizeActivityDescription(string $desc): string
    {
        if ($desc === '') {
            return 'Atividade';
        }

        $emPortugues = [
            'created' => 'Venda criada', 'added' => 'Venda criada', 'updated' => 'Venda alterada', 'edited' => 'Venda alterada',
            'deleted' => 'Venda excluída', 'payment_edited' => 'Pagamento alterado', 'shipping_edited' => 'Entrega alterada',
        ];

        return $emPortugues[$desc] ?? ucfirst(str_replace('_', ' ', $desc));
    }

    /**
     * Abbreviação 2 letras (Wagner Rosa → WR).
     */
    private function makeAbbr(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        if (count($parts) === 0) {
            return '?';
        }
        if (count($parts) === 1) {
            return mb_strtoupper(mb_substr($parts[0], 0, 2));
        }

        return mb_strtoupper(mb_substr($parts[0], 0, 1).mb_substr($parts[count($parts) - 1], 0, 1));
    }
}
