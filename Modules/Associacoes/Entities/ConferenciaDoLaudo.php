<?php

namespace Modules\Associacoes\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Conferência dos 7 itens do laudo (assoc_laudo_conferencias · US-ASSOC-013). Guarda só se cada
 * critério do Manual nº 1 foi cumprido — o laudo mora no núcleo do paciente. Cada conferência é uma
 * linha nova (a mais recente vale).
 *
 * @property int $id
 * @property int $business_id
 * @property int $associada_id
 * @property array<string, bool> $itens
 * @property int $conferidos
 * @property string|null $motivo
 * @property \Illuminate\Support\Carbon $conferido_em
 */
class ConferenciaDoLaudo extends Model
{
    use HasBusinessScope;

    public $timestamps = false;

    protected $table = 'assoc_laudo_conferencias';

    protected $fillable = ['business_id', 'associada_id', 'itens', 'conferidos', 'motivo', 'user_id', 'conferido_em'];

    protected $casts = ['itens' => 'array', 'conferido_em' => 'datetime'];
}
