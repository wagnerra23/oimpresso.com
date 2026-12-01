<?php

namespace Modules\Direitos\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;
use LogicException;

/**
 * Pedido de direito acompanhado no dossiê (dr_pedidos · US-DIREITOS-006). A situação só anda pelo
 * {@see \Modules\Direitos\Services\AcompanhamentoDePedido}, que grava o evento e manda o aviso.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $plano_id
 * @property int                             $paciente_id
 * @property string                          $tipo
 * @property string|null                     $orgao
 * @property string                          $situacao
 * @property string|null                     $resultado
 * @property string|null                     $protocolo
 * @property \Illuminate\Support\Carbon|null $protocolado_em
 * @property \Illuminate\Support\Carbon|null $pericia_em
 * @property string|null                     $pericia_local
 * @property \Illuminate\Support\Carbon|null $decidido_em
 * @property \Illuminate\Support\Carbon|null $prazo_recurso_ate
 * @property bool                            $avisar_whatsapp
 * @property string|null                     $observacao
 * @property int                             $created_by
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Evento> $eventos
 */
class Pedido extends Model
{
    use HasBusinessScope;

    public const RESULTADOS = ['deferido', 'indeferido'];

    protected $table = 'dr_pedidos';

    protected $fillable = [
        'business_id', 'plano_id', 'paciente_id', 'tipo', 'orgao', 'situacao', 'resultado', 'protocolo', 'protocolado_em',
        'pericia_em', 'pericia_local', 'decidido_em', 'prazo_recurso_ate', 'avisar_whatsapp', 'observacao', 'created_by',
    ];

    protected $casts = [
        'plano_id' => 'integer',
        'paciente_id' => 'integer',
        'protocolado_em' => 'date',
        'pericia_em' => 'datetime',
        'decidido_em' => 'date',
        'prazo_recurso_ate' => 'date',
        'avisar_whatsapp' => 'boolean',
    ];

    /** @return list<string> */
    public static function tipos(): array
    {
        return array_keys((array) config('direitos.tipos_pedido', []));
    }

    /** @return list<string> */
    public static function situacoes(): array
    {
        return array_keys((array) config('direitos.situacoes', []));
    }

    public static function rotuloDoTipo(string $tipo): string
    {
        return (string) config("direitos.tipos_pedido.{$tipo}.rotulo", $tipo);
    }

    public static function rotuloDaSituacao(string $situacao): string
    {
        return (string) config("direitos.situacoes.{$situacao}.rotulo", $situacao);
    }

    protected static function booted(): void
    {
        static::saving(static function (self $p) {
            if (! in_array($p->tipo, self::tipos(), true)) {
                throw new InvalidArgumentException("Tipo de pedido desconhecido: {$p->tipo}.");
            }
            if (! in_array($p->situacao ?? 'preparando', self::situacoes(), true)) {
                throw new InvalidArgumentException("Situação desconhecida: {$p->situacao}.");
            }
            if ($p->resultado !== null && ! in_array($p->resultado, self::RESULTADOS, true)) {
                throw new InvalidArgumentException("Resultado desconhecido: {$p->resultado}.");
            }
        });
        static::deleting(static fn () => throw new LogicException('Pedido não se apaga: o histórico é do dossiê do paciente.'));
    }

    /** @return HasMany<Evento, $this> */
    public function eventos(): HasMany
    {
        return $this->hasMany(Evento::class, 'pedido_id');
    }
}
