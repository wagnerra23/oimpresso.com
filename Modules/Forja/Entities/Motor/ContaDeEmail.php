<?php

declare(strict_types=1);

namespace Modules\Forja\Entities\Motor;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Conexão do DONO com o e-mail e a agenda dele (onda C, US-FORJA-018), só leitura.
 *
 * - `google`: Gmail e Google Agenda (escopos gmail.readonly e calendar.readonly).
 * - `microsoft`: Outlook e calendário pelo Microsoft Graph (Mail.Read, Calendars.Read, offline_access).
 *
 * Os tokens ficam criptografados no banco (cast `encrypted`, chave do app) e nunca vão para a tela,
 * o log ou a IA. `estado = reconectar` quando o provedor recusou o token: a leitura para até o dono
 * conectar de novo. Desconectar apaga a linha (e com ela os tokens).
 *
 * Tier 0 (ADR 0093): HasBusinessScope; em CLI quem lê passa `business_id` explícito.
 *
 * @property int $id
 * @property int $business_id
 * @property int $user_id
 * @property string $provedor
 * @property string|null $conta
 * @property string|null $access_token
 * @property string|null $refresh_token
 * @property \Illuminate\Support\Carbon|null $token_expira_em
 * @property string|null $escopos
 * @property string $estado
 * @property array<string, mixed>|null $cursores
 * @property bool $aviso_compromisso
 * @property \Illuminate\Support\Carbon|null $conectada_em
 * @property \Illuminate\Support\Carbon|null $ultima_leitura_em
 * @property string|null $ultimo_erro
 * @property \Illuminate\Support\Carbon|null $reconectar_avisado_em
 */
class ContaDeEmail extends Model
{
    use HasBusinessScope;

    protected $table = 'forja_motor_contas_email';

    protected $fillable = [
        'business_id', 'user_id', 'provedor', 'conta', 'access_token', 'refresh_token', 'token_expira_em',
        'escopos', 'estado', 'cursores', 'aviso_compromisso', 'conectada_em', 'ultima_leitura_em',
        'ultimo_erro', 'reconectar_avisado_em',
    ];

    /** Nunca serializa token (tela, log, resposta JSON). */
    protected $hidden = ['access_token', 'refresh_token', 'cursores'];

    protected $casts = [
        'user_id'               => 'integer',
        'access_token'          => 'encrypted',
        'refresh_token'         => 'encrypted',
        'token_expira_em'       => 'datetime',
        'cursores'              => 'array',
        'aviso_compromisso'     => 'boolean',
        'conectada_em'          => 'datetime',
        'ultima_leitura_em'     => 'datetime',
        'reconectar_avisado_em' => 'datetime',
    ];

    public const GOOGLE = 'google';
    public const MICROSOFT = 'microsoft';
    public const PROVEDORES = [self::GOOGLE, self::MICROSOFT];

    public const ATIVA = 'ativa';
    public const RECONECTAR = 'reconectar';

    public const ROTULOS = [self::GOOGLE => 'Google', self::MICROSOFT => 'Microsoft'];

    /**
     * O provedor concedeu este escopo? A Microsoft devolve `Mail.Read` ou
     * `https://graph.microsoft.com/Mail.Read`; o Google, a URL inteira. Compara pelo fim, sem caixa.
     */
    public function temEscopo(string $escopo): bool
    {
        $alvo = mb_strtolower($escopo);
        foreach (preg_split('/\s+/', mb_strtolower((string) $this->escopos)) ?: [] as $dado) {
            if ($dado !== '' && ($dado === $alvo || str_ends_with($dado, '/'.$alvo) || str_ends_with($alvo, '/'.$dado))) {
                return true;
            }
        }

        return false;
    }
}
