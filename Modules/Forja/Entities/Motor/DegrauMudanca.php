<?php

declare(strict_types=1);

namespace Modules\Forja\Entities\Motor;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Registro de cada mudança de degrau de confiança (onda B): de qual para qual, quem mudou e de onde
 * (`tela`, `conversa` ou `migracao` da regra de envio da fase 4). Só inserção.
 *
 * Tier 0 (ADR 0093): HasBusinessScope; em CLI quem lê passa `business_id` explícito.
 *
 * @property int $id
 * @property int $business_id
 * @property string $acao
 * @property string $de
 * @property string $para
 * @property string $origem
 * @property int|null $user_id
 * @property \Illuminate\Support\Carbon|null $created_at
 */
class DegrauMudanca extends Model
{
    use HasBusinessScope;

    protected $table = 'forja_motor_degraus_mudancas';

    protected $fillable = ['business_id', 'acao', 'de', 'para', 'origem', 'user_id'];

    protected $casts = ['user_id' => 'integer'];

    public const TELA = 'tela';
    public const CONVERSA = 'conversa';
    public const MIGRACAO = 'migracao';

    public const ORIGENS = [self::TELA, self::CONVERSA];
}
