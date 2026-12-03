<?php

namespace Modules\TerapiaOcupacional\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Pico de atividade seguido de queda (to_pacing_alertas · US-TO-004): um por plano e dia da queda, com
 * os números que o dispararam e o destino do aviso pelo WhatsApp. Sinal para a TO conversar com o
 * paciente; não é diagnóstico. Só inclusão.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $plano_id
 * @property int                             $paciente_id
 * @property \Illuminate\Support\Carbon      $dia_pico
 * @property \Illuminate\Support\Carbon      $dia_queda
 * @property int                             $blocos_pico
 * @property int                             $cota
 * @property string                          $energia_pico
 * @property string                          $energia_queda
 * @property string                          $dor_pico
 * @property string                          $dor_queda
 * @property string                          $whatsapp
 * @property \Illuminate\Support\Carbon      $created_at
 */
class PacingAlerta extends Model
{
    use HasBusinessScope;

    public const UPDATED_AT = null;

    protected $table = 'to_pacing_alertas';

    protected $fillable = [
        'business_id', 'plano_id', 'paciente_id', 'dia_pico', 'dia_queda', 'blocos_pico', 'cota',
        'energia_pico', 'energia_queda', 'dor_pico', 'dor_queda', 'whatsapp',
    ];

    protected $casts = [
        'plano_id' => 'integer',
        'paciente_id' => 'integer',
        'dia_pico' => 'date',
        'dia_queda' => 'date',
        'blocos_pico' => 'integer',
        'cota' => 'integer',
        'energia_pico' => 'decimal:1',
        'energia_queda' => 'decimal:1',
        'dor_pico' => 'decimal:1',
        'dor_queda' => 'decimal:1',
    ];

    protected static function booted(): void
    {
        static::updating(static fn () => throw new LogicException('Alerta não se altera.'));
        static::deleting(static fn () => throw new LogicException('Alerta não se apaga.'));
    }
}