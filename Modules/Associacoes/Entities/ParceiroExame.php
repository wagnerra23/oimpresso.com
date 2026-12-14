<?php

declare(strict_types=1);

namespace Modules\Associacoes\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Exame com desconto de um parceiro da associação (US-ASSOC-044). Não é plano de saúde: o associado paga o parceiro direto, com desconto.
 * Escopo por empresa (ADR 0093).
 *
 * @property int $id
 * @property int $business_id
 * @property int $associacao_id
 * @property string $parceiro
 * @property string $tipo exame | consulta
 * @property string $exame
 * @property string|null $preco_particular
 * @property string|null $preco_desconto
 * @property bool $exige_aprovacao a associação aprova cada voucher antes (US-ASSOC-048)
 * @property string|null $como_usar
 * @property bool $sus_cobre
 * @property string|null $caminho_sus
 * @property \Illuminate\Support\Carbon|null $coleta_em
 * @property string|null $coleta_local
 * @property bool $ativo
 * @property int|null $created_by
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class ParceiroExame extends Model
{
    use HasBusinessScope;

    protected $table = 'assoc_parceiros_exame';

    protected $fillable = ['business_id', 'associacao_id', 'parceiro', 'tipo', 'exame', 'preco_particular', 'preco_desconto', 'exige_aprovacao', 'como_usar', 'sus_cobre', 'caminho_sus', 'coleta_em', 'coleta_local', 'ativo', 'created_by'];

    protected $casts = ['sus_cobre' => 'boolean', 'ativo' => 'boolean', 'exige_aprovacao' => 'boolean', 'coleta_em' => 'datetime', 'preco_desconto' => 'decimal:2', 'preco_particular' => 'decimal:2'];
}
