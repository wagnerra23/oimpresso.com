<?php

namespace Modules\Associacoes\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * O que o associado enviou para a conta de "Minha aposentadoria" (assoc_aposentadoria · US-ASSOC-038 ·
 * ADR 0486 D3): sexo, nascimento, desde quando tem a deficiência e os vínculos lidos do extrato do CNIS.
 * Só o próprio associado vê, pela área com link + PIN. Escopo por empresa (ADR 0093).
 *
 * @property int $id
 * @property int $business_id
 * @property int $associada_id
 * @property string|null $sexo
 * @property \Illuminate\Support\Carbon|null $nascimento
 * @property \Illuminate\Support\Carbon|null $deficiencia_desde
 * @property list<array<string, mixed>>|null $vinculos
 * @property array<string, mixed>|null $resumo
 * @property \Illuminate\Support\Carbon|null $extrato_lido_em
 */
class Aposentadoria extends Model
{
    use HasBusinessScope;

    protected $table = 'assoc_aposentadoria';

    protected $fillable = ['business_id', 'associada_id', 'sexo', 'nascimento', 'deficiencia_desde', 'vinculos', 'resumo', 'extrato_lido_em'];

    protected $casts = [
        'business_id' => 'integer',
        'associada_id' => 'integer',
        'nascimento' => 'date',
        'deficiencia_desde' => 'date',
        'vinculos' => 'array',
        'resumo' => 'array',
        'extrato_lido_em' => 'datetime',
    ];
}
