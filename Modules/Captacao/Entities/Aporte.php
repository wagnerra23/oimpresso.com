<?php

namespace Modules\Captacao\Entities;

use App\Concerns\HasBusinessScope;
use App\Contact;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * Recurso que entrou num projeto (captacao_aportes): dinheiro, bens, serviços ou horas de
 * voluntário (ADR 0452 D4/D8). Não se apaga: sai da lista com `removido_em` + motivo.
 *
 * @property int $id
 * @property int $business_id
 * @property int $projeto_id
 * @property int|null $fonte_id
 * @property string $natureza
 * @property int|null $contact_id
 * @property string|null $descricao
 * @property string $valor
 * @property string|null $horas
 * @property \Illuminate\Support\Carbon $recebido_em
 * @property \Illuminate\Support\Carbon|null $removido_em
 * @property string|null $removido_motivo
 * @property int|null $removido_por
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read Projeto $projeto
 * @property-read Fonte|null $fonte
 * @property-read \App\Contact|null $doador
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Comprovante> $comprovantes
 */
class Aporte extends Model
{
    use HasBusinessScope;

    public const NATUREZAS = ['financeiro', 'bens', 'servicos', 'horas_voluntarias'];

    protected $table = 'captacao_aportes';

    protected $fillable = [
        'business_id', 'projeto_id', 'fonte_id', 'natureza', 'contact_id', 'descricao', 'valor', 'horas',
        'recebido_em', 'removido_em', 'removido_motivo', 'removido_por',
    ];

    protected $casts = [
        'valor' => 'decimal:4',
        'horas' => 'decimal:2',
        'recebido_em' => 'date',
        'removido_em' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::deleting(static fn () => throw new LogicException('Aporte não se apaga: preencha removido_em e removido_motivo.'));
    }

    public function projeto(): BelongsTo
    {
        return $this->belongsTo(Projeto::class, 'projeto_id');
    }

    public function fonte(): BelongsTo
    {
        return $this->belongsTo(Fonte::class, 'fonte_id');
    }

    /** Doador, quando houver: contato do núcleo da mesma empresa (D8). */
    public function doador(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    /** Despesas pagas com este recurso (US-CAPT-004). */
    public function comprovantes(): HasMany
    {
        return $this->hasMany(Comprovante::class, 'aporte_id');
    }
}
