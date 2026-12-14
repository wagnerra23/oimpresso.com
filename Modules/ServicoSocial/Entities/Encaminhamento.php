<?php

namespace Modules\ServicoSocial\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use LogicException;

/**
 * Encaminhamento à rede (ss_encaminhamentos · US-SS-004). A situação só anda pelo
 * {@see \Modules\ServicoSocial\Services\Encaminhamentos}; o retorno é cifrado. Não se apaga.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $plano_id
 * @property int                             $paciente_id
 * @property string                          $direito
 * @property string                          $regra_versao
 * @property array<string, bool>             $respostas
 * @property string                          $destino
 * @property string                          $situacao
 * @property string|null                     $retorno
 * @property \Illuminate\Support\Carbon|null $retorno_em
 * @property int                             $created_by
 * @property int|null                        $atualizado_por
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class Encaminhamento extends Model
{
    use HasBusinessScope;

    /** situação => situações seguintes. Atendido e não atendido encerram. */
    public const SITUACOES = [
        'enviado' => ['em_andamento', 'atendido', 'nao_atendido'],
        'em_andamento' => ['atendido', 'nao_atendido'],
        'atendido' => [],
        'nao_atendido' => [],
    ];

    public const ROTULOS = [
        'enviado' => 'Enviado',
        'em_andamento' => 'Em andamento',
        'atendido' => 'Atendido',
        'nao_atendido' => 'Não atendido',
    ];

    protected $table = 'ss_encaminhamentos';

    protected $fillable = [
        'business_id', 'plano_id', 'paciente_id', 'direito', 'regra_versao', 'respostas', 'destino', 'situacao',
        'retorno', 'retorno_em', 'created_by', 'atualizado_por',
    ];

    protected $casts = [
        'plano_id' => 'integer',
        'paciente_id' => 'integer',
        'respostas' => 'array',
        'retorno' => 'encrypted',
        'retorno_em' => 'date',
    ];

    protected static function booted(): void
    {
        static::saving(static function (self $e) {
            if (! array_key_exists($e->situacao ?? 'enviado', self::SITUACOES)) {
                throw new InvalidArgumentException("Situação de encaminhamento desconhecida: {$e->situacao}.");
            }
        });
        static::deleting(static fn () => throw new LogicException('Encaminhamento não se apaga: encerre como não atendido.'));
    }
}
