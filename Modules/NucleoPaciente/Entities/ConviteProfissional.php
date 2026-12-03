<?php

namespace Modules\NucleoPaciente\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Convite que o PACIENTE manda ao profissional dele (np_convites_profissional · ADR 0474 D2). Mora na
 * empresa do paciente. Só o hash do token; uso único; vence em `nucleopaciente.convite_profissional_dias`.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $contact_id
 * @property string                          $token_hash
 * @property string                          $canal
 * @property string                          $contato_mascara
 * @property string                          $nome_profissional
 * @property string                          $nome_paciente
 * @property array<string, bool>             $permissoes
 * @property \Illuminate\Support\Carbon      $expira_em
 * @property \Illuminate\Support\Carbon|null $usado_em
 * @property \Illuminate\Support\Carbon|null $revogado_em
 * @property int|null                        $compartilhamento_id
 */
class ConviteProfissional extends Model
{
    use HasBusinessScope;

    public const CANAIS = ['whatsapp', 'email'];

    protected $table = 'np_convites_profissional';

    protected $fillable = [
        'business_id', 'contact_id', 'token_hash', 'canal', 'contato_mascara', 'nome_profissional', 'nome_paciente', 'permissoes',
        'expira_em', 'usado_em', 'revogado_em', 'compartilhamento_id',
    ];

    protected $casts = [
        'permissoes' => 'array',
        'expira_em' => 'datetime',
        'usado_em' => 'datetime',
        'revogado_em' => 'datetime',
    ];

    public function vivo(): bool
    {
        return $this->usado_em === null && $this->revogado_em === null && $this->expira_em->isFuture();
    }
}