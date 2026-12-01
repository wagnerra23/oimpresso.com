<?php

namespace Modules\Nutricao\Entities;

use App\Concerns\HasBusinessScope;
use App\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Medida antropométrica (nut_antropometrias · US-NUT-002). Peso, altura e cintura por data; o IMC
 * é calculado, nunca digitado. Só inclusão: medida errada se corrige com uma medida nova.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $plano_id
 * @property int                             $paciente_id
 * @property \Illuminate\Support\Carbon      $medido_em
 * @property string                          $peso_kg
 * @property string                          $altura_cm
 * @property string|null                     $cintura_cm
 * @property string|null                     $observacao
 * @property int                             $autor_id
 * @property \Illuminate\Support\Carbon      $created_at
 * @property-read User|null                  $autor
 */
class Antropometria extends Model
{
    use HasBusinessScope;

    public const UPDATED_AT = null;

    protected $table = 'nut_antropometrias';

    protected $fillable = ['business_id', 'plano_id', 'paciente_id', 'medido_em', 'peso_kg', 'altura_cm', 'cintura_cm', 'observacao', 'autor_id'];

    protected $casts = [
        'plano_id' => 'integer',
        'paciente_id' => 'integer',
        'autor_id' => 'integer',
        'medido_em' => 'date',
        'peso_kg' => 'decimal:2',
        'altura_cm' => 'decimal:1',
        'cintura_cm' => 'decimal:1',
    ];

    /** @return BelongsTo<User, $this> */
    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'autor_id');
    }

    /** IMC = peso (kg) / altura (m)², com 1 casa. */
    public function imc(): float
    {
        return self::calcularImc((float) $this->peso_kg, (float) $this->altura_cm);
    }

    public static function calcularImc(float $pesoKg, float $alturaCm): float
    {
        $m = $alturaCm / 100;

        return $m > 0 ? round($pesoKg / ($m * $m), 1) : 0.0;
    }

    /** Faixa do IMC de adulto (OMS). Apoio à leitura; o diagnóstico nutricional é do nutricionista. */
    public static function faixaImc(float $imc): string
    {
        return match (true) {
            $imc < 18.5 => 'baixo_peso',
            $imc < 25 => 'eutrofia',
            $imc < 30 => 'sobrepeso',
            default => 'obesidade',
        };
    }

    protected static function booted(): void
    {
        static::updating(static fn () => throw new LogicException('Medida não se altera: registre uma medida nova.'));
        static::deleting(static fn () => throw new LogicException('Medida não se apaga.'));
    }
}