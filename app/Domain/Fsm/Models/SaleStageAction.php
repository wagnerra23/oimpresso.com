<?php

declare(strict_types=1);

namespace App\Domain\Fsm\Models;

use App\Domain\Fsm\SideEffects\CancelarVendaCascade;
use App\Transaction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Transição disponível em uma SaleProcessStage (ADR 0129 §Schema).
 *
 * `target_stage_id` null = ação que NÃO transita (ex: re-emitir 2ª via DANFE).
 * `event_class` = FQCN do Event Laravel disparado pós-execução.
 * `side_effect_class` = FQCN de App\Domain\Fsm\Contracts\SideEffectInterface.
 * `roles` vazio = action PÚBLICA (sem RBAC).
 *
 * Tenancy: herda via stage → process → business_id. Service valida.
 */
class SaleStageAction extends Model
{
    protected $table = 'sale_stage_actions';

    protected $guarded = ['id'];

    protected $casts = [
        'requires_confirmation' => 'bool',
        'is_critical' => 'bool',
        'exige_motivo' => 'bool',
        'side_effect_payload' => 'array',
    ];

    /** @return BelongsTo<SaleProcessStage, $this> */
    public function stage(): BelongsTo
    {
        return $this->belongsTo(SaleProcessStage::class, 'stage_id');
    }

    /** @return BelongsTo<SaleProcessStage, $this> */
    public function targetStage(): BelongsTo
    {
        return $this->belongsTo(SaleProcessStage::class, 'target_stage_id');
    }

    public function roles(): HasMany
    {
        return $this->hasMany(SaleStageActionRole::class, 'action_id');
    }

    /**
     * O efeito que a ação roda nesta venda. "Cancelar" do fluxo pronto (AplicarModelo) nasceu sem classe e só trocava a
     * etapa: a venda seguia final, com o estoque baixado e a conta a receber aberta. Resolvido aqui, vale também para os
     * processos que as empresas já têm, sem mudar registro (UC-VCAN-20).
     */
    public function efeito(Model $documento): ?string
    {
        if (! empty($this->side_effect_class)) {
            return (string) $this->side_effect_class;
        }

        return $this->cancelaSemClasse($documento) ? CancelarVendaCascade::class : null;
    }

    /** Só venda: a OS também passa pelo motor, e o número dela não é o de uma venda. */
    public function cancelaSemClasse(Model $documento): bool
    {
        return $documento instanceof Transaction && empty($this->side_effect_class) && $this->key === 'cancelar'
            && $this->encerraVenda();
    }

    /** "Perdido" é de orçamento. Em venda fechada só trocaria a etapa, e o vendedor não tem a permissão de cancelar (UC-VCAN-21). */
    public function perdeVendaFechada(Model $documento): bool
    {
        return $documento instanceof Transaction && empty($this->side_effect_class) && $this->key === 'marcar_perdido'
            && $documento->getRawOriginal('status') === 'final' && $this->encerraVenda();
    }

    private function encerraVenda(): bool
    {
        return (bool) $this->targetStage?->is_cancelled && $this->stage?->process?->dominio === 'venda';
    }

    public function isPublic(): bool
    {
        return $this->roles()->count() === 0;
    }
}
