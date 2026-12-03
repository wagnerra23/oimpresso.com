<?php

namespace Modules\Juridico\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;

/**
 * Prova do caso do escritório (jr_provas · US-JURIDICO-013/016). O texto lido do documento é dado de saúde e fica
 * cifrado. A leitura automática é rascunho até o advogado conferir (ADR 0468 D5).
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $caso_id
 * @property string                          $tipo
 * @property string                          $titulo
 * @property string                          $origem
 * @property \Illuminate\Support\Carbon|null $data_documento
 * @property string|null                     $arquivo
 * @property string|null                     $sha256
 * @property string|null                     $texto_lido
 * @property string                          $leitura
 * @property int|null                        $conferida_por
 * @property \Illuminate\Support\Carbon|null $conferida_em
 */
class Prova extends Model
{
    use HasBusinessScope;

    public const LEITURAS = ['pendente', 'lida', 'conferida', 'falhou'];

    public const ORIGENS = ['pacote', 'escritorio'];

    protected $table = 'jr_provas';

    protected $attributes = ['leitura' => 'pendente', 'origem' => 'escritorio'];

    protected $fillable = ['business_id', 'caso_id', 'tipo', 'titulo', 'origem', 'data_documento', 'arquivo', 'sha256', 'texto_lido', 'leitura', 'conferida_por', 'conferida_em'];

    protected $casts = [
        'caso_id' => 'integer',
        'data_documento' => 'date',
        'texto_lido' => 'encrypted',
        'sugestao' => 'encrypted:array',
        'lida_em' => 'datetime',
        'conferida_por' => 'integer',
        'conferida_em' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(static function (self $p) {
            if (! array_key_exists($p->tipo, (array) config('juridico.tipos_prova'))) {
                throw new InvalidArgumentException("Tipo de prova desconhecido: {$p->tipo}.");
            }
            if (! in_array($p->leitura, self::LEITURAS, true) || ! in_array($p->origem, self::ORIGENS, true)) {
                throw new InvalidArgumentException('Leitura ou origem da prova desconhecida.');
            }
        });
    }

    /** @return BelongsTo<Caso, $this> */
    public function caso(): BelongsTo
    {
        return $this->belongsTo(Caso::class, 'caso_id');
    }

    /** @return HasMany<ProvaQuesito, $this> */
    public function quesitos(): HasMany
    {
        return $this->hasMany(ProvaQuesito::class, 'prova_id');
    }
}
