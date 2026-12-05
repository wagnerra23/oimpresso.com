<?php

namespace Modules\Associacoes\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Atividade realizada pela associação (assoc_atividades · US-ASSOC-035): oficina, encontro,
 * palestra, feira ou ação de rua, com presentes e o projeto ligado. A lista de presença assinada é
 * um documento da associação (tipo `lista_presenca`), apontado em `lista_documento_id`. Assembleia
 * não é atividade: fica em Assembleias. Escopo por empresa (ADR 0093).
 *
 * @property int $id
 * @property int $business_id
 * @property int $associacao_id
 * @property \Illuminate\Support\Carbon $data
 * @property string $titulo
 * @property string $tipo
 * @property string|null $local
 * @property int|null $duracao_min
 * @property string|null $responsavel
 * @property int $presentes
 * @property int|null $associadas_presentes
 * @property int|null $captacao_projeto_id
 * @property int|null $plano_item item do plano de trabalho (meta) no projeto ligado
 * @property int|null $lista_documento_id
 * @property string|null $observacao
 * @property int|null $created_by
 * @property-read Associacao $associacao
 */
class Atividade extends Model
{
    use HasBusinessScope;

    /** Tipos do canvas AssocAtividades. */
    public const TIPOS = ['oficina', 'encontro', 'palestra', 'feira', 'rua', 'outro'];

    public const ROTULOS = [
        'oficina' => 'Oficina', 'encontro' => 'Encontro', 'palestra' => 'Palestra',
        'feira' => 'Feira', 'rua' => 'Ação na rua', 'outro' => 'Outro',
    ];

    protected $table = 'assoc_atividades';

    protected $fillable = [
        'business_id', 'associacao_id', 'data', 'titulo', 'tipo', 'local', 'duracao_min', 'responsavel',
        'presentes', 'associadas_presentes', 'captacao_projeto_id', 'plano_item', 'lista_documento_id', 'observacao', 'created_by',
    ];

    protected $casts = [
        'data' => 'date',
        'duracao_min' => 'integer',
        'presentes' => 'integer',
        'associadas_presentes' => 'integer',
        'plano_item' => 'integer',
    ];

    public function associacao(): BelongsTo
    {
        return $this->belongsTo(Associacao::class, 'associacao_id');
    }

    public function lista(): BelongsTo
    {
        return $this->belongsTo(DocumentoAssociacao::class, 'lista_documento_id');
    }
}
