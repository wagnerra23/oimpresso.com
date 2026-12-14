<?php

namespace Modules\NucleoPaciente\Entities;

use App\Concerns\HasBusinessScope;
use App\Contact;
use App\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * O paciente comum da plataforma de saúde (np_pacientes · ADR 0466 · ADR 0485 D1).
 *
 * Pessoa é o `contact`; paciente é o perfil clínico único dela na empresa — um contato tem no máximo
 * um paciente por empresa. Cada profissão guarda só a sua ficha no próprio módulo, ligada a este id
 * (no Fisio, `fisio_patients` tem o mesmo id; ADR 0466 item 3). Os módulos de saúde leem o paciente
 * por este Model, nunca pela tabela (ADR 0461 D5).
 *
 * Escopo por empresa (ADR 0093). "Excluir" é `blocked_at` (Lei 13.787/2018): sem DELETE.
 *
 * @property int $id
 * @property int $business_id
 * @property int $contact_id
 * @property string $situacao
 * @property ?int $responsavel_user_id
 * @property ?\Illuminate\Support\Carbon $blocked_at
 * @property ?\Illuminate\Support\Carbon $created_at
 */
class Paciente extends Model
{
    use HasBusinessScope;

    protected $table = 'np_pacientes';

    protected $fillable = ['business_id', 'contact_id', 'situacao', 'responsavel_user_id', 'blocked_at'];

    protected $casts = [
        'responsavel_user_id' => 'integer',
        'blocked_at' => 'datetime',
    ];

    /**
     * O paciente deste contato na empresa, criado na primeira vez. Empresa explícita, porque quem cria
     * pode estar fora de sessão (rotina, importação); a busca nunca sai da empresa pedida.
     *
     * @param  array{situacao?: string, responsavel_user_id?: ?int, blocked_at?: mixed}  $dados  usados só na criação
     */
    public static function garantir(int $businessId, int $contactId, array $dados = []): self
    {
        $existente = self::withoutGlobalScopes() // SUPERADMIN: empresa explícita logo abaixo; pode rodar fora de sessão.
            ->where('business_id', $businessId)
            ->where('contact_id', $contactId)
            ->first();
        if ($existente !== null) {
            return $existente;
        }

        $novo = new self();
        $novo->forceFill([
            'business_id' => $businessId,
            'contact_id' => $contactId,
            'situacao' => (string) ($dados['situacao'] ?? 'ativo'),
            'responsavel_user_id' => $dados['responsavel_user_id'] ?? null,
            'blocked_at' => $dados['blocked_at'] ?? null,
        ])->save();

        return $novo;
    }

    public function estaBloqueado(): bool
    {
        return $this->blocked_at !== null;
    }

    /** @return BelongsTo<Contact, $this> */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    /**
     * Profissional responsável. Inclui usuário excluído (soft delete) para a ficha continuar mostrando
     * quem atendia.
     *
     * @return BelongsTo<User, $this>
     */
    public function responsavel(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsavel_user_id')->withTrashed();
    }
}
