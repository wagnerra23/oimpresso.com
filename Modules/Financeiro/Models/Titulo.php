<?php

namespace Modules\Financeiro\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Financeiro\Models\Concerns\BusinessScope;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Título financeiro (a receber ou a pagar).
 * Idempotência via UNIQUE (business_id, origem, origem_id, parcela_numero).
 *
 * Status lifecycle:
 *   aberto (valor_aberto = valor_total)
 *     → parcial (0 < valor_aberto < valor_total)
 *     → quitado (valor_aberto = 0)
 *     → cancelado (em qualquer momento via ContractCanceled / TransactionCancelled)
 *
 * @property \Illuminate\Support\Carbon|null $emissao
 * @property string|null $competencia_mes
 * @property string|null $origem_chave tipo:id[:pN] do módulo de origem (US-FIN-085)
 */
class Titulo extends Model
{
    use HasFactory, SoftDeletes, BusinessScope, LogsActivity;

    /**
     * Formas de pagamento canônicas — espelha o enum de
     * fin_titulo_baixas.meio_pagamento. Reutilizado nas Requests (validação)
     * e na migration que cria a coluna forma_pagamento. Fonte única da verdade.
     */
    public const FORMAS_PAGAMENTO = [
        'dinheiro',
        'pix',
        'boleto',
        'cartao_credito',
        'cartao_debito',
        'transferencia',
        'cheque',
        'compensacao',
        'outro',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['status', 'valor_total', 'valor_aberto', 'vencimento', 'cliente_id'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('financeiro.titulo');
    }

    protected $table = 'fin_titulos';

    /**
     * ADR 0482 D4 — nenhum título nasce sem plano de contas. Quem cria sem plano (Observer da
     * venda/compra/despesa, título manual, outros módulos) ganha a conta "a classificar" do tipo,
     * que aparece na DRE. Quem grava por DB::table() não passa aqui: o backfill semanal cobre.
     */
    protected static function booted(): void
    {
        static::creating(function (self $titulo): void {
            if (! empty($titulo->plano_conta_id) || empty($titulo->business_id)) {
                return;
            }

            $titulo->plano_conta_id = \Modules\Financeiro\Services\ContaAClassificar::idParaTitulo(
                (int) $titulo->business_id,
                (string) $titulo->tipo,
            );
        });

        // US-RB-066 — avisa quem tem documento ligado pela origem quando o título entra ou sai de
        // quitado (baixa à mão, estorno). Cancelar não é "deixar de ser quitado".
        static::updated(function (self $titulo): void {
            if (! $titulo->wasChanged('status') || $titulo->status === 'cancelado') {
                return;
            }
            $antes = (string) $titulo->getOriginal('status');
            $quitado = $titulo->status === 'quitado';
            if ($quitado === ($antes === 'quitado')) {
                return;
            }

            \Modules\Financeiro\Events\TituloQuitacaoMudou::dispatch(
                (int) $titulo->business_id,
                (int) $titulo->getKey(),
                (string) $titulo->origem,
                $titulo->origem_id !== null ? (int) $titulo->origem_id : null,
                $titulo->origem_chave !== null ? (string) $titulo->origem_chave : null,
                $quitado,
            );
        });
    }

    protected $fillable = [
        'business_id', 'numero', 'tipo', 'status',
        'cliente_id', 'cliente_descricao',
        'valor_total', 'valor_aberto', 'moeda',
        'emissao', 'vencimento', 'competencia_mes',
        'origem', 'origem_id', 'origem_chave', 'parcela_numero', 'parcela_total', 'titulo_pai_id',
        'plano_conta_id', 'categoria_id',
        'forma_pagamento', 'conta_bancaria_id',
        'observacoes', 'metadata',
        'created_by', 'updated_by',
        'conferido_by', 'conferido_at',
    ];

    protected $casts = [
        'valor_total' => 'decimal:4',
        'valor_aberto' => 'decimal:4',
        'emissao' => 'date',
        'vencimento' => 'date',
        'metadata' => 'array',
        'conferido_at' => 'datetime',
    ];

    /**
     * Motivo de não aceitar baixa em PARTE, ou null. O título com `origem_chave` (mensalidade, agrupamento, devolução)
     * é seguido por quem o criou só por ele mesmo: desfazer o agrupamento, refazer a devolução e marcar a fatura como
     * paga não olham o pedaço que a baixa parcial separa, e o mesmo dinheiro seria cobrado ou lançado de novo.
     */
    public function bloqueioDeBaixaParcial(): ?string
    {
        // `origem_chave` nasceu em 2026-12-01: a mensalidade lançada antes é reconhecida pela origem.
        return $this->getAttribute('origem_chave') === null && $this->getAttribute('origem') !== 'recurring' ? null
            : 'Este lançamento veio de outro cadastro (mensalidade, agrupamento ou devolução, por exemplo) e só aceita o valor inteiro.';
    }

    /**
     * Por que este título não pode ser pago agora, ou null. Só título a pagar: rejeitado e
     * pendente esperam o sim (UC-FUNI-22); sem aprovação pedida (null) paga direto.
     */
    public function bloqueioDePagamento(): ?string
    {
        if ($this->tipo !== 'pagar') {
            return null;
        }

        return match ($this->getAttribute('aprovacao_status')) {
            'pendente' => 'Este pagamento ainda espera aprovação.',
            'rejeitado' => 'Este pagamento foi rejeitado. Peça a aprovação de novo antes de pagar.',
            default => null,
        };
    }

    /**
     * O valor do título mudou: a aprovação dada para o valor antigo cai e volta a pendente
     * (UC-FUNI-26). Não grava — quem muda o valor salva junto. A baixa parcial não passa aqui:
     * ela só separa o que já foi pago.
     */
    public function derrubarAprovacao(): void
    {
        if ($this->getAttribute('aprovacao_status') !== 'aprovado') {
            return;
        }
        $this->pedirAprovacao(auth()->id() === null ? null : (int) auth()->id());
    }

    /** Volta a esperar aprovação e guarda quem pediu: com a alçada ligada, essa pessoa não aprova. Não grava. */
    public function pedirAprovacao(?int $userId): self
    {
        // forceFill: as colunas de aprovação ficam fora do $fillable de propósito.
        return $this->forceFill([
            'aprovacao_status' => 'pendente',
            'aprovado_by' => null,
            'aprovado_at' => null,
            'aprovacao_motivo' => null,
            'metadata' => array_filter(['aprovacao_pedida_por' => $userId]) + (array) ($this->metadata ?? []),
        ]);
    }

    public function conferidoPor(): BelongsTo
    {
        return $this->belongsTo(\App\User::class, 'conferido_by');
    }

    public function planoConta(): BelongsTo
    {
        return $this->belongsTo(PlanoConta::class, 'plano_conta_id');
    }

    public function contaBancaria(): BelongsTo
    {
        return $this->belongsTo(ContaBancaria::class, 'conta_bancaria_id');
    }

    public function categoria(): BelongsTo
    {
        return $this->belongsTo(Categoria::class, 'categoria_id');
    }

    public function tituloPai(): BelongsTo
    {
        return $this->belongsTo(Titulo::class, 'titulo_pai_id');
    }

    public function parcelas(): HasMany
    {
        return $this->hasMany(Titulo::class, 'titulo_pai_id');
    }

    public function baixas(): HasMany
    {
        return $this->hasMany(TituloBaixa::class, 'titulo_id');
    }

    /** Rateio por centro de custo (US-FIN-075). Vazio = título sem rateio, que segue válido. */
    public function rateios(): HasMany
    {
        return $this->hasMany(TituloRateio::class, 'titulo_id');
    }

    /**
     * Os tipos de título que a pessoa pode ver: regra única da Visão Unificada e da ficha ao lado da
     * conversa da Jana. Quem tem o painel sem nenhuma das duas permissões vê os dois tipos.
     *
     * @return list<'receber'|'pagar'>
     */
    public static function tiposVisiveisPara(?\Illuminate\Contracts\Auth\Access\Authorizable $u): array
    {
        $tipos = [];
        if ($u?->can('financeiro.contas_receber.view')) {
            $tipos[] = 'receber';
        }
        if ($u?->can('financeiro.contas_pagar.view')) {
            $tipos[] = 'pagar';
        }
        if ($tipos === [] && $u?->can('financeiro.dashboard.view')) {
            $tipos = ['receber', 'pagar'];
        }

        return $tipos;
    }

    /** Mensagem única de "não cancela com pagamento" (decisão [W] 2026-12-10). */
    public const MSG_CANCELAR_COM_BAIXA = 'Este título tem pagamento registrado. Estorne o pagamento antes de cancelar.';

    /**
     * Ids, dentre os pedidos, que têm baixa ATIVA — a mesma noção do resto do módulo
     * (`DevolucaoVendaTituloService::baixasAtivas`, `TituloAutoService::baixaAtivaPorTp`,
     * `FinanceiroLancamentoAcoesController::baixasAtivas`): baixa que não é estorno
     * (`estorno_de_id` nulo) e que nenhum estorno aponta.
     *
     * Decisão [W] 2026-12-10: título com baixa ativa não se cancela; estorna primeiro.
     * Sem isso o dinheiro que entrou fica num título cancelado e os totais de recebido/pago
     * divergem entre telas (a Visão Unificada tira as baixas de cancelado do KPI).
     *
     * Tier 0: sempre filtrado pelo business_id recebido.
     *
     * @param  list<int>  $ids
     * @return list<int>
     */
    public static function idsComBaixaAtiva(int $businessId, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return \Illuminate\Support\Facades\DB::table('fin_titulo_baixas as b')
            ->where('b.business_id', $businessId)
            ->whereIn('b.titulo_id', $ids)
            ->whereNull('b.estorno_de_id')
            ->whereNotExists(fn ($e) => $e->from('fin_titulo_baixas as e')
                ->where('e.business_id', $businessId)
                ->whereColumn('e.estorno_de_id', 'b.id'))
            ->distinct()
            ->pluck('b.titulo_id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    /**
     * NÃO permite hard delete; status='cancelado' é a forma correta.
     */
    public function delete()
    {
        throw new \DomainException(
            'fin_titulos não permite delete. Use cancelar() ou status=cancelado.'
        );
    }

    public function isVencido(): bool
    {
        return $this->status !== 'quitado'
            && $this->status !== 'cancelado'
            && $this->vencimento->lt(today()); // vence no fim do dia: a de hoje ainda está no prazo
    }

    public function agingBucket(): string
    {
        if (! $this->isVencido()) {
            return 'em_dia';
        }

        // Carbon 3: diffInDays() é signed por padrão — o flag `true` força absoluto.
        // vencimento está no passado aqui (isVencido); sem o flag o diff vem negativo
        // e o match(true) colapsaria TODO título vencido em '<30'.
        $dias = (int) now()->diffInDays($this->vencimento, true);

        return match (true) {
            $dias < 30 => '<30',
            $dias < 60 => '30-60',
            $dias < 90 => '60-90',
            $dias < 180 => '90-180',
            default => '>180',
        };
    }
}
