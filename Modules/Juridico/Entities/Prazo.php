<?php

namespace Modules\Juridico\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use LogicException;

/**
 * Prazo processual ou administrativo do caso (jr_prazos · US-JURIDICO-005). O vencimento é calculado no
 * servidor ({@see \Modules\Juridico\Services\CalculadoraDePrazo}). Depois de criado só muda o cumprimento;
 * prazo não se apaga.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $caso_id
 * @property string                          $tipo
 * @property string                          $descricao
 * @property \Illuminate\Support\Carbon      $inicio
 * @property int                             $dias
 * @property string                          $contagem
 * @property \Illuminate\Support\Carbon      $vence_em
 * @property string|null                     $aviso_associado    perícia|recurso|audiência: vira aviso ao associado (US-JURIDICO-007)
 * @property string|null                     $levar              o que levar; é o único texto do advogado que vai na mensagem
 * @property \Illuminate\Support\Carbon|null $cumprido_em
 * @property int|null                        $cumprido_por
 * @property int                             $created_by
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class Prazo extends Model
{
    use HasBusinessScope;

    private const CUMPRIMENTO = ['cumprido_em', 'cumprido_por', 'updated_at'];

    protected $table = 'jr_prazos';

    protected $fillable = ['business_id', 'caso_id', 'tipo', 'descricao', 'inicio', 'dias', 'contagem', 'vence_em', 'aviso_associado', 'levar', 'cumprido_em', 'cumprido_por', 'created_by'];

    protected $casts = [
        'caso_id' => 'integer',
        'inicio' => 'date',
        'dias' => 'integer',
        'vence_em' => 'date',
        'cumprido_em' => 'datetime',
        'cumprido_por' => 'integer',
        'created_by' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(static function (self $p) {
            if (! array_key_exists($p->tipo, (array) config('juridico.tipos_prazo'))) {
                throw new InvalidArgumentException("Tipo de prazo desconhecido: {$p->tipo}.");
            }
            if (! array_key_exists($p->contagem, (array) config('juridico.contagens'))) {
                throw new InvalidArgumentException("Contagem desconhecida: {$p->contagem}.");
            }
            if ($p->aviso_associado !== null && ! array_key_exists($p->aviso_associado, (array) config('juridico.avisos_associado'))) {
                throw new InvalidArgumentException("Aviso ao associado desconhecido: {$p->aviso_associado}.");
            }
            if ($p->aviso_associado === null && $p->getAttribute('levar') !== null) {
                $p->levar = null;
            }
        });
        static::updating(static function (self $p) {
            if (array_diff(array_keys($p->getDirty()), self::CUMPRIMENTO) !== []) {
                throw new LogicException('O prazo só muda para ser marcado como cumprido.');
            }
        });
        static::deleting(static fn () => throw new LogicException('Prazo não se apaga.'));
    }
}
