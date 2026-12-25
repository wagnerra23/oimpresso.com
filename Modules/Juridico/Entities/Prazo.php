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
 * @property int|null                        $responsavel_id
 * @property int|null                        $conferido_por
 * @property \Illuminate\Support\Carbon|null $conferido_em
 * @property string|null                     $comprovante        arquivo guardado no disco privado
 * @property string|null                     $protocolo
 * @property \Illuminate\Support\Carbon|null $cancelado_em
 * @property int|null                        $cancelado_por
 * @property string|null                     $motivo_cancelamento
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class Prazo extends Model
{
    use HasBusinessScope;

    /** O que pode mudar depois de lançado: cumprimento, conferência, responsável e cancelamento. Data e conta, nunca. */
    private const CUMPRIMENTO = ['cumprido_em', 'cumprido_por', 'updated_at', 'responsavel_id', 'conferido_por', 'conferido_em', 'comprovante', 'protocolo', 'cancelado_em', 'cancelado_por', 'motivo_cancelamento'];

    /** Escopo que esconde o prazo cancelado de toda lista, painel e aviso. Para ver, `withoutGlobalScope(Prazo::VIGENTES)`. */
    public const VIGENTES = 'vigentes';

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
        'responsavel_id' => 'integer',
        'conferido_por' => 'integer',
        'conferido_em' => 'datetime',
        'cancelado_em' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(self::VIGENTES, static fn ($q) => $q->whereNull($q->qualifyColumn('cancelado_em')));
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
                throw new LogicException('A data e a conta do prazo não mudam depois de lançadas: cancele e lance outro.');
            }
        });
        static::deleting(static fn () => throw new LogicException('Prazo não se apaga.'));
    }
}
