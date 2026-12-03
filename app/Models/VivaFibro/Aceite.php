<?php

declare(strict_types=1);

namespace App\Models\VivaFibro;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Aceite de um documento da adesão VivaFibro (C1-08). Append-only.
 *
 * @property int $id
 * @property int $business_id
 * @property int $user_id
 * @property string $documento
 * @property string $versao
 * @property string $sha256
 * @property \Illuminate\Support\Carbon $aceito_em
 */
class Aceite extends Model
{
    use HasBusinessScope;

    public $timestamps = false;

    protected $table = 'vivafibro_aceites';

    protected $fillable = ['business_id', 'user_id', 'documento', 'versao', 'sha256', 'ip', 'user_agent', 'aceito_em'];

    protected $casts = ['business_id' => 'integer', 'user_id' => 'integer', 'aceito_em' => 'datetime'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Aceite não se altera: versão nova é aceite novo.'));
        static::deleting(fn () => throw new LogicException('Aceite não se apaga.'));
    }
}
