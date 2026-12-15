<?php

namespace Modules\Ponto\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Valor de parâmetro do Ponto que a empresa mudou (o resto vem de config/pontowr2.php).
 * Tier 0 (ADR 0093): HasBusinessScope. Quem lê e grava: Services/ParametrosDaEmpresa.
 *
 * @property int $id
 * @property int $business_id
 * @property string $chave
 * @property string $valor
 * @property int|null $atualizado_por
 */
class Configuracao extends Model
{
    use HasBusinessScope;

    protected $table = 'ponto_configuracoes';

    protected $fillable = ['business_id', 'chave', 'valor', 'atualizado_por'];
}
