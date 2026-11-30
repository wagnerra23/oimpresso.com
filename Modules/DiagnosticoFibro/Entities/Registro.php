<?php

namespace Modules\DiagnosticoFibro\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Uso do núcleo × decisão do médico (dfib_registros, ADR 0458 D8). Só inclusão, um por avaliação.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $avaliacao_id
 * @property int                             $user_id
 * @property string                          $modo
 * @property string                          $versao_nucleo
 * @property string|null                     $commit_sha
 * @property string                          $entrada_hash
 * @property array<int, array<string, mixed>> $itens
 * @property array<string, mixed>            $saida_nucleo
 * @property array<string, mixed>            $diferenciais
 * @property string                          $decisao
 * @property string|null                     $motivo
 * @property \Illuminate\Support\Carbon|null $created_at
 */
class Registro extends Model
{
    use HasBusinessScope, SoInclusao;

    public const UPDATED_AT = null;

    protected $table = 'dfib_registros';

    protected $fillable = [
        'business_id', 'avaliacao_id', 'user_id', 'modo', 'versao_nucleo', 'commit_sha', 'entrada_hash',
        'itens', 'saida_nucleo', 'diferenciais', 'decisao', 'motivo',
    ];

    protected $casts = ['itens' => 'array', 'saida_nucleo' => 'array', 'diferenciais' => 'array'];
}
