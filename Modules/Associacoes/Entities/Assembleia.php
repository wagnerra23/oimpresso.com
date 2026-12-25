<?php

namespace Modules\Associacoes\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Assembleia da associação (assoc_assembleias · ADR 0470): ordinária ou extraordinária, com
 * data, local, pauta e a data em que o edital de convocação foi publicado. Nasce `convocada`;
 * vira `realizada` ou `cancelada`. A ata gerada é um documento da associação (tipo
 * `ata_assembleia`), apontado em `ata_documento_id`. Escopo por empresa (ADR 0093).
 *
 * @property int $id
 * @property int $business_id
 * @property int $associacao_id
 * @property string $tipo
 * @property \Illuminate\Support\Carbon $data
 * @property string $local
 * @property string $pauta
 * @property \Illuminate\Support\Carbon|null $edital_publicado_em
 * @property string $situacao
 * @property int|null $ata_documento_id
 * @property int|null $created_by
 * @property bool $avisar_whatsapp
 * @property bool $mostrar_no_portal
 * @property array<int, array{item: string, favor?: int|null, contra?: int|null, abstencao?: int|null, resultado?: string|null}>|null $deliberacoes
 * @property \Illuminate\Support\Carbon|null $segunda_em
 * @property \Illuminate\Support\Carbon|null $instalada_em
 * @property bool $online
 * @property int|null $convocacao
 * @property int|null $aptos_congelados
 * @property-read Associacao $associacao
 * @property-read \Illuminate\Database\Eloquent\Collection<int, PresencaAssembleia> $presencas
 */
class Assembleia extends Model
{
    use HasBusinessScope;

    public const TIPOS = ['ordinaria', 'extraordinaria'];

    public const SITUACOES = ['convocada', 'realizada', 'cancelada'];

    protected $table = 'assoc_assembleias';

    protected $fillable = [
        'business_id', 'associacao_id', 'tipo', 'data', 'local', 'pauta', 'edital_publicado_em',
        'situacao', 'ata_documento_id', 'created_by', 'deliberacoes',
        // US-ASSOC-032: chaves da convocação.
        'avisar_whatsapp', 'mostrar_no_portal', 'segunda_em', 'online',
    ];

    /** Resultados possíveis de cada item da pauta (canvas AssocAssembleias). */
    public const RESULTADOS = ['pendente', 'aprovado', 'rejeitado', 'adiado'];

    protected $casts = [
        'data' => 'datetime',
        'edital_publicado_em' => 'date',
        'deliberacoes' => 'array',
        'avisar_whatsapp' => 'boolean',
        'mostrar_no_portal' => 'boolean',
        'segunda_em' => 'datetime',
        'instalada_em' => 'datetime',
        'online' => 'boolean',
        'convocacao' => 'integer',
        'aptos_congelados' => 'integer',
    ];

    public function associacao(): BelongsTo
    {
        return $this->belongsTo(Associacao::class, 'associacao_id');
    }

    public function presencas(): HasMany
    {
        return $this->hasMany(PresencaAssembleia::class, 'assembleia_id');
    }

    public function ata(): BelongsTo
    {
        return $this->belongsTo(DocumentoAssociacao::class, 'ata_documento_id');
    }
}