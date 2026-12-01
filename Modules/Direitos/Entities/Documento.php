<?php

namespace Modules\Direitos\Entities;

use App\Concerns\HasBusinessScope;
use App\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Documento gerado pelo gerador (dr_documentos · US-DIREITOS-004): os campos preenchidos e o texto final,
 * que termina sempre com o aviso educativo. Só inclusão: corrigir é gerar de novo.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $plano_id
 * @property int                             $paciente_id
 * @property int|null                        $pedido_id
 * @property string                          $modelo
 * @property string                          $versao_modelo
 * @property array<string, string>           $campos
 * @property string                          $texto
 * @property int                             $autor_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property-read User|null                  $autor
 */
class Documento extends Model
{
    use HasBusinessScope;

    public const UPDATED_AT = null;

    protected $table = 'dr_documentos';

    protected $fillable = ['business_id', 'plano_id', 'paciente_id', 'pedido_id', 'modelo', 'versao_modelo', 'campos', 'texto', 'autor_id'];

    protected $casts = [
        'plano_id' => 'integer',
        'paciente_id' => 'integer',
        'pedido_id' => 'integer',
        'campos' => 'array',
    ];

    protected static function booted(): void
    {
        static::updating(static fn () => throw new LogicException('Documento gerado não se altera: gere de novo.'));
        static::deleting(static fn () => throw new LogicException('Documento gerado não se apaga.'));
    }

    /** @return BelongsTo<User, $this> */
    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'autor_id');
    }
}
