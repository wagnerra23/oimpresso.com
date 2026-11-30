<?php

namespace Modules\NucleoPaciente\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * O pacote que chegou ao destino (np_recebimentos, ADR 0459 D2/D3). Nasce `pendente`; o conteúdo
 * não muda e só a decisão é gravada, uma vez (US-NP-008/009). O banco também recusa (trigger).
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property string                          $envio_uuid
 * @property int                             $business_origem_id
 * @property int                             $convite_id
 * @property string                          $pacote
 * @property string                          $sha256
 * @property list<string>                    $tipos
 * @property string                          $situacao
 * @property int|null                        $paciente_id
 * @property int|null                        $decidido_por
 * @property \Illuminate\Support\Carbon|null $decidido_em
 * @property \Illuminate\Support\Carbon      $created_at
 */
class Recebimento extends Model
{
    use HasBusinessScope;

    public const UPDATED_AT = null;

    public const DECISOES = ['aceito', 'recusado', 'cancelado'];

    /** Únicas colunas que mudam depois de criado, e só enquanto pendente. */
    private const MUTAVEIS = ['situacao', 'paciente_id', 'decidido_por', 'decidido_em'];

    protected $table = 'np_recebimentos';

    protected $fillable = ['business_id', 'envio_uuid', 'business_origem_id', 'convite_id', 'pacote', 'sha256', 'tipos'];

    protected $casts = ['tipos' => 'array', 'decidido_em' => 'datetime'];

    protected $hidden = ['pacote'];

    protected static function booted(): void
    {
        static::updating(static function (self $r) {
            $fora = array_diff(array_keys($r->getDirty()), self::MUTAVEIS);
            if ($fora !== [] || $r->getOriginal('situacao') !== 'pendente' || ! in_array($r->situacao, self::DECISOES, true)) {
                throw new LogicException('Recebimento só registra a decisão, uma vez; o conteúdo não muda.');
            }
        });
        static::deleting(static fn () => throw new LogicException('Recebimento não se apaga.'));
    }
}
