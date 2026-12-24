<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Entities;

use Illuminate\Database\Eloquent\Model;
use Modules\ComunicacaoVisual\Entities\Concerns\EscopoPorNegocioDaSessao;
use Modules\ComunicacaoVisual\Entities\Concerns\PreencheNegocio;

/**
 * Loja ou prédio do cliente: endereço, região e planta (US-COMVIS-073 e 075).
 *
 * Multi-tenant Tier 0 (ADR 0093): trait do módulo; os serviços também filtram o business_id explicitamente.
 *
 * @property int $id
 * @property int $business_id
 * @property int $contato_id
 * @property string|null $codigo
 * @property string $nome
 * @property string|null $endereco
 * @property string|null $cidade
 * @property string|null $uf
 * @property string|null $regiao
 * @property string|null $modelo
 * @property string|null $responsavel
 * @property string|null $telefone
 * @property int|null $user_id
 * @property \Illuminate\Support\Carbon|null $created_at
 */
class LocalDoCliente extends Model
{
    use EscopoPorNegocioDaSessao; // ADR 0093 — escopo automático por business (Tier 0)
    use PreencheNegocio;

    protected $table = 'comvis_locais';

    protected $fillable = ['business_id', 'contato_id', 'codigo', 'nome', 'endereco', 'cidade', 'uf', 'regiao', 'modelo', 'responsavel', 'telefone', 'user_id'];

    protected $casts = ['business_id' => 'integer', 'contato_id' => 'integer', 'user_id' => 'integer'];
}
