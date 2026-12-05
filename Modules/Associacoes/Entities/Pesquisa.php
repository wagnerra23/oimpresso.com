<?php

declare(strict_types=1);

namespace Modules\Associacoes\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Pesquisa da associação (US-ASSOC-045): uma pergunta, de 2 a 6 respostas. A associação lê só totais, e só com 5 ou mais respostas ({@see \Modules\Associacoes\Services\PesquisasDaAssociacao}).
 * Escopo por empresa (ADR 0093).
 *
 * @property int $id
 * @property int $business_id
 * @property int $associacao_id
 * @property string $pergunta
 * @property array<int, string> $opcoes
 * @property \Illuminate\Support\Carbon|null $aberta_ate
 * @property \Illuminate\Support\Carbon|null $encerrada_em
 * @property int|null $created_by
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class Pesquisa extends Model
{
    use HasBusinessScope;

    protected $table = 'assoc_pesquisas';

    protected $fillable = ['business_id', 'associacao_id', 'pergunta', 'opcoes', 'aberta_ate', 'encerrada_em', 'created_by'];

    protected $casts = ['opcoes' => 'array', 'aberta_ate' => 'date', 'encerrada_em' => 'datetime'];
}
