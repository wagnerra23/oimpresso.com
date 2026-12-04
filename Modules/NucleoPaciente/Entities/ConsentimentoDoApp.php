<?php

declare(strict_types=1);

namespace Modules\NucleoPaciente\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Consentimento dado pelo paciente no app (ADR 0485 D4 · LGPD Art. 8º): uma linha por finalidade e
 * versão, revogação por `revoked_at`. A linha é a prova do aceite, por isso o model recusa exclusão.
 *
 * A tabela continua `fisio_consents` (a mesma do Fisio): os aceites já dados seguem valendo sem
 * migração de dado, e `patient_id` é o id do paciente do núcleo, igual ao da ficha (ADR 0466 item 3).
 *
 * @property int $id
 * @property int $business_id
 * @property int $patient_id
 * @property string $purpose
 * @property ?int $study_id
 * @property string $version
 * @property \Illuminate\Support\Carbon $granted_at
 * @property ?\Illuminate\Support\Carbon $revoked_at
 * @property ?string $ip
 * @property string $channel
 */
class ConsentimentoDoApp extends Model
{
    use HasBusinessScope;

    protected $table = 'fisio_consents';

    protected $guarded = ['id'];

    protected $casts = [
        'granted_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::deleting(function (self $c): void {
            throw new LogicException("Consentimento é prova do aceite: não se exclui (tabela {$c->getTable()}). Revogue com revoked_at.");
        });
    }
}
