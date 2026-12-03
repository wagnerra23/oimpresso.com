<?php

namespace Modules\TerapiaOcupacional\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;
use LogicException;

/**
 * Aceite ou revogação do termo de telessaúde pelo paciente ou representante, no app (to_termo_eventos ·
 * US-TO-005). Assinatura eletrônica simples: quem, em que papel, de onde (IP e navegador), quando e o hash
 * do texto aceito. Só inclusão.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $termo_id
 * @property string                          $tipo
 * @property string                          $nome
 * @property string                          $papel
 * @property string|null                     $ip
 * @property string|null                     $user_agent
 * @property string                          $hash
 * @property \Illuminate\Support\Carbon      $created_at
 * @property-read Termo|null                 $termo
 */
class TermoEvento extends Model
{
    use HasBusinessScope;

    public const UPDATED_AT = null;

    public const TIPOS = ['aceite', 'revogacao'];

    public const PAPEIS = ['paciente', 'representante'];

    protected $table = 'to_termo_eventos';

    protected $fillable = ['business_id', 'termo_id', 'tipo', 'nome', 'papel', 'ip', 'user_agent', 'hash'];

    protected $casts = ['termo_id' => 'integer'];

    /** @return BelongsTo<Termo, $this> */
    public function termo(): BelongsTo
    {
        return $this->belongsTo(Termo::class, 'termo_id');
    }

    protected static function booted(): void
    {
        static::creating(static function (self $e) {
            if (! in_array($e->tipo, self::TIPOS, true) || ! in_array($e->papel, self::PAPEIS, true)) {
                throw new InvalidArgumentException('Evento de termo inválido.');
            }
        });
        static::updating(static fn () => throw new LogicException('Aceite não se altera.'));
        static::deleting(static fn () => throw new LogicException('Aceite não se apaga.'));
    }
}