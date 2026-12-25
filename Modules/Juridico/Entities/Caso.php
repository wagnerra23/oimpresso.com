<?php

namespace Modules\Juridico\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;

/**
 * Caso do advogado (jr_casos · US-JURIDICO-001). Nasce com a autorização do associado e só abre para o
 * advogado escolhido enquanto ela estiver ativa.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $autorizacao_id
 * @property int                             $advogado_id
 * @property int                             $plano_id
 * @property int                             $paciente_id
 * @property string                          $origem
 * @property int|null                        $contact_id
 * @property string|null                     $beneficio_alvo
 * @property string                          $tipo
 * @property string                          $situacao
 * @property string|null                     $resultado          deferido|negado|outro, só no encerrado (US-JURIDICO-008)
 * @property string|null                     $titulo
 * @property string|null                     $area
 * @property string|null                     $etapa
 * @property string|null                     $etapa_em
 * @property string|null                     $valor_causa
 * @property string|null                     $risco              provavel|possivel|remoto
 * @property string|null                     $valor_risco
 * @property int|null                        $unidade_id
 * @property int                             $sigiloso
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read Autorizacao                $autorizacao
 * @property-read Advogado                   $advogado
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Prazo>     $prazos
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Cnis>      $leiturasCnis
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Documento> $documentos
 */
class Caso extends Model
{
    use HasBusinessScope;

    protected $table = 'jr_casos';

    public const ORIGEM_ASSOCIACAO = 'associacao';

    /** Caso aberto pelo escritório para o próprio cliente (modo AdvPerícia, US-JURIDICO-013 · ADR 0468 D1). */
    public const ORIGEM_ESCRITORIO = 'escritorio';

    protected $fillable = ['business_id', 'origem', 'autorizacao_id', 'advogado_id', 'plano_id', 'paciente_id', 'contact_id', 'tipo', 'beneficio_alvo', 'situacao', 'resultado'];

    protected $attributes = ['origem' => self::ORIGEM_ASSOCIACAO];

    protected $casts = [
        'autorizacao_id' => 'integer',
        'advogado_id' => 'integer',
        'plano_id' => 'integer',
        'paciente_id' => 'integer',
        'contact_id' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saving(static function (self $c) {
            if (! array_key_exists($c->tipo, (array) config('juridico.tipos_caso'))) {
                throw new InvalidArgumentException("Tipo de caso desconhecido: {$c->tipo}.");
            }
            if (! array_key_exists($c->situacao, (array) config('juridico.situacoes_caso'))) {
                throw new InvalidArgumentException("Situação de caso desconhecida: {$c->situacao}.");
            }
            if (! in_array($c->origem, [self::ORIGEM_ASSOCIACAO, self::ORIGEM_ESCRITORIO], true)) {
                throw new InvalidArgumentException("Origem de caso desconhecida: {$c->origem}.");
            }
            // Associação: nasce da autorização do associado. Escritório: do cliente do escritório. Nunca misturar.
            if ($c->origem === self::ORIGEM_ASSOCIACAO && (empty($c->getAttribute('autorizacao_id')) || empty($c->getAttribute('plano_id')) || empty($c->getAttribute('paciente_id')))) {
                throw new InvalidArgumentException('Caso da associação precisa da autorização, do plano e do paciente.');
            }
            if ($c->origem === self::ORIGEM_ESCRITORIO && (empty($c->getAttribute('contact_id')) || ! empty($c->getAttribute('autorizacao_id')))) {
                throw new InvalidArgumentException('Caso do escritório precisa do cliente e não usa autorização da associação.');
            }
            // Resultado só existe no caso encerrado; reabrir limpa (US-JURIDICO-008).
            if ($c->situacao !== 'encerrado') {
                if ($c->getAttribute('resultado') !== null) {
                    $c->resultado = null;
                }
            } elseif ($c->resultado !== null && ! array_key_exists($c->resultado, (array) config('juridico.resultados_caso'))) {
                throw new InvalidArgumentException("Resultado de caso desconhecido: {$c->resultado}.");
            }
            if ($c->beneficio_alvo !== null && ! array_key_exists($c->beneficio_alvo, (array) config('juridico.beneficios_alvo'))) {
                throw new InvalidArgumentException("Benefício pretendido desconhecido: {$c->beneficio_alvo}.");
            }
        });
    }

    /** @return BelongsTo<Autorizacao, $this> */
    public function autorizacao(): BelongsTo
    {
        return $this->belongsTo(Autorizacao::class, 'autorizacao_id');
    }

    /** @return BelongsTo<Advogado, $this> */
    public function advogado(): BelongsTo
    {
        return $this->belongsTo(Advogado::class, 'advogado_id');
    }

    /** @return HasMany<Prazo, $this> */
    public function prazos(): HasMany
    {
        return $this->hasMany(Prazo::class, 'caso_id');
    }

    /** @return HasMany<Cnis, $this> */
    public function leiturasCnis(): HasMany
    {
        return $this->hasMany(Cnis::class, 'caso_id');
    }

    /** @return HasMany<Prova, $this> */
    public function provas(): HasMany
    {
        return $this->hasMany(Prova::class, 'caso_id');
    }

    /** @return HasMany<EventoFuncional, $this> */
    public function eventos(): HasMany
    {
        return $this->hasMany(EventoFuncional::class, 'caso_id');
    }

    /** @return HasMany<Dossie, $this> */
    public function dossies(): HasMany
    {
        return $this->hasMany(Dossie::class, 'caso_id');
    }

    /** @return HasMany<PedidoAviso, $this> */
    public function pedidosAviso(): HasMany
    {
        return $this->hasMany(PedidoAviso::class, 'caso_id');
    }

    /** @return HasMany<Documento, $this> */
    public function documentos(): HasMany
    {
        return $this->hasMany(Documento::class, 'caso_id');
    }
}
