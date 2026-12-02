<?php

declare(strict_types=1);

namespace Modules\Fisio\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * `fisio_professional_certificates` — o A1 pessoal (e-CPF, ICP-Brasil) do fisioterapeuta, para o
 * documento da clínica sair assinado por quem emitiu (US-FISIO-090). Uma linha por empresa e
 * usuário; escopo por empresa (ADR 0093).
 *
 * PFX (base64) e senha cifrados com a chave da aplicação; fora de `toArray()` e de log.
 *
 * @property int $id
 * @property int $business_id
 * @property int $user_id
 * @property string $pfx
 * @property string $senha
 * @property string $titular
 * @property ?\Illuminate\Support\Carbon $valid_until
 */
class CertificadoProfissional extends Model
{
    use HasBusinessScope;

    protected $table = 'fisio_professional_certificates';

    protected $guarded = ['id'];

    protected $hidden = ['pfx', 'senha'];

    protected $casts = [
        'pfx' => 'encrypted',
        'senha' => 'encrypted',
        'valid_until' => 'datetime',
    ];
}
