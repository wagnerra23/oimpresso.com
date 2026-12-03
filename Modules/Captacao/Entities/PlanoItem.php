<?php

namespace Modules\Captacao\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * Item do plano de trabalho de um projeto (captacao_plano_itens · US-CAPT-004). É a meta que a
 * despesa executa (MROSC: despesa com nota, comprovante e item do plano) e onde fica o resultado
 * alcançado para o relatório de execução do objeto. Não se apaga: sai da lista com motivo.
 *
 * @property int $id
 * @property int $business_id
 * @property int $projeto_id
 * @property int $numero
 * @property string $descricao
 * @property string|null $meta
 * @property string $valor_previsto
 * @property string|null $origem         `rubrica_tecnologia` só pela RubricaDeTecnologia (E1-08)
 * @property string|null $rubrica_plano
 * @property int|null $rubrica_meses
 * @property string|null $resultado
 * @property \Illuminate\Support\Carbon|null $resultado_em
 * @property \Illuminate\Support\Carbon|null $removido_em
 * @property string|null $removido_motivo
 * @property int|null $removido_por
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read Projeto $projeto
 */
class PlanoItem extends Model
{
    use HasBusinessScope;

    protected $table = 'captacao_plano_itens';

    protected $fillable = [
        'business_id', 'projeto_id', 'numero', 'descricao', 'meta', 'valor_previsto', 'origem', 'rubrica_plano', 'rubrica_meses', 'resultado', 'resultado_em',
        'removido_em', 'removido_motivo', 'removido_por',
    ];

    protected $casts = [
        'numero' => 'integer',
        'rubrica_meses' => 'integer',
        'valor_previsto' => 'decimal:4',
        'resultado_em' => 'date',
        'removido_em' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::deleting(static fn () => throw new LogicException('Item do plano de trabalho não se apaga: preencha removido_em e removido_motivo.'));
    }

    public function projeto(): BelongsTo
    {
        return $this->belongsTo(Projeto::class, 'projeto_id');
    }

    public function despesas(): HasMany
    {
        return $this->hasMany(Comprovante::class, 'plano_item_id');
    }
}