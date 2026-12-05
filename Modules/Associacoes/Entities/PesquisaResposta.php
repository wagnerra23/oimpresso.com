<?php

declare(strict_types=1);

namespace Modules\Associacoes\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Resposta de um associado a uma pesquisa (US-ASSOC-045). Só o próprio associado a vê e a retira; a associação nunca lê linha a linha.
 * Escopo por empresa (ADR 0093).
 */
class PesquisaResposta extends Model
{
    use HasBusinessScope;

    protected $table = 'assoc_pesquisa_respostas';

    protected $fillable = ['business_id', 'pesquisa_id', 'associada_id', 'opcao'];

    protected $casts = ['opcao' => 'integer'];
}
