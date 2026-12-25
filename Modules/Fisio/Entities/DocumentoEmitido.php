<?php

declare(strict_types=1);

namespace Modules\Fisio\Entities;

use Modules\Fisio\Casts\CorpoClinico;
use App\Concerns\HasBusinessScope;
use App\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Fisio\Entities\Concerns\SemExclusaoDeDadoClinico;
use Modules\Fisio\Exceptions\DadoClinicoImutavelException;

/**
 * `fisio_issued_documents` — documento que a clínica EMITIU para o paciente (US-FISIO-085..079):
 * declaração de comparecimento, receituário, atestado, solicitação de exames, encaminhamento.
 *
 * Faz parte do prontuário (Res. COFFITO 414/2012): não muda nem some — aqui no model e no banco
 * (trigger da migration). Reimprimir e reenviar leem `conteudo`, que guarda o texto já pronto,
 * então a segunda via sai igual à primeira. Escopo por empresa (ADR 0093).
 *
 * @property int $id
 * @property int $business_id
 * @property int $patient_id
 * @property string $kind
 * @property array<string, mixed> $conteudo
 * @property ?string $hash
 * @property int $issued_by
 * @property ?string $issued_crefito
 * @property string $origem
 * @property \Illuminate\Support\Carbon $created_at
 */
class DocumentoEmitido extends Model
{
    use HasBusinessScope;
    use SemExclusaoDeDadoClinico;

    public const UPDATED_AT = null;

    public const ORIGEM_FICHA = 'ficha';

    public const ORIGEM_RECEPCAO = 'recepcao';

    protected $table = 'fisio_issued_documents';

    protected $guarded = ['id'];

    protected $casts = [
        'conteudo' => CorpoClinico::class,
        'created_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function (self $doc): void {
            throw DadoClinicoImutavelException::alteracao($doc->getTable());
        });
    }

    /** @return BelongsTo<Patient, $this> */
    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id');
    }

    /** @return BelongsTo<User, $this> */
    public function emissor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by')->withTrashed();
    }
}
