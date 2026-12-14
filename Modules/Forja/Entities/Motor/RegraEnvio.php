<?php

declare(strict_types=1);

namespace Modules\Forja\Entities\Motor;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Regra de envio do dono (ADR 0498): deixa o motor mandar a mensagem de uma ação sem pedir
 * aprovação a cada uma, só dentro dos limites que o dono pôs. Vale como a aprovação dele: o
 * recibo grava `aprovador = regra:<id>` e o hash do texto exato.
 *
 * Limites, todos ao mesmo tempo: ação na lista de envio, valor de cada título até
 * `limite_valor`, cliente com pelo menos `min_titulos_pagos` títulos pagos (nunca menos de 3),
 * horário comercial, 48 h, opt-out e "não cobrar" respeitados, grupo de controle mantido e a
 * chave de envio da empresa ligada. Desligada por padrão (`ativo` = false).
 *
 * HISTÓRICO desde a onda B: as regras foram migradas para o degrau "faz e me avisa" do tipo
 * (`forja_motor_degraus`, {@see Degrau}, com `regra_envio_id` apontando para cá). Quem lê e muda
 * é o degrau; esta tabela não é mais escrita. Um recibo antigo `regra:<id>` ainda é aceito pelo
 * executor enquanto o degrau migrado dele continuar em "faz e me avisa".
 *
 * Tier 0 (ADR 0093): HasBusinessScope; em CLI quem lê passa `business_id` explícito.
 *
 * @property int $id
 * @property int $business_id
 * @property string $acao
 * @property float $limite_valor
 * @property int $min_titulos_pagos
 * @property bool $ativo
 * @property int $criado_por
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class RegraEnvio extends Model
{
    use HasBusinessScope;

    protected $table = 'forja_motor_regras_envio';

    protected $fillable = ['business_id', 'acao', 'limite_valor', 'min_titulos_pagos', 'ativo', 'criado_por'];

    protected $casts = ['limite_valor' => 'float', 'min_titulos_pagos' => 'integer', 'ativo' => 'boolean', 'criado_por' => 'integer'];
}
