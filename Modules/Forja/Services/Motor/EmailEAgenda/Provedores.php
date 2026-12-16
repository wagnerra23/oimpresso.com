<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\EmailEAgenda;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Modules\Forja\Entities\Motor\ContaDeEmail;

/**
 * OAuth do Google e da Microsoft com o cliente HTTP do Laravel (o projeto não tem o Socialite).
 *
 * Só leitura, nos dois sentidos:
 * - pede só os escopos de leitura (Google: gmail.readonly e calendar.readonly; Microsoft: Mail.Read,
 *   Calendars.Read e offline_access, mais openid e email para saber qual conta foi conectada);
 * - recusa a conexão se o provedor devolver qualquer escopo fora dessa lista (ex.: um que envia).
 *
 * Configuração em `config/services.php` (chaves `google` e `microsoft`, as mesmas do login): sem
 * `client_id` e `client_secret`, o provedor fica desligado e a tela diz que o administrador precisa
 * configurar. A URL de retorno é `email_redirect` ou, sem ela, /forja/motor/email-agenda/{provedor}/retorno.
 * PKCE (S256) e `state` ligado à sessão no {@see ConexaoDoDono}.
 */
class Provedores
{
    public const GMAIL = 'https://www.googleapis.com/auth/gmail.readonly';
    public const AGENDA_GOOGLE = 'https://www.googleapis.com/auth/calendar.readonly';
    public const MAIL_MS = 'https://graph.microsoft.com/Mail.Read';
    public const AGENDA_MS = 'https://graph.microsoft.com/Calendars.Read';

    /** Escopos que o provedor pode devolver sem a conexão deixar de ser só leitura. */
    private const PERMITIDOS = [
        ContaDeEmail::GOOGLE    => ['gmail.readonly', 'calendar.readonly', 'openid', 'email', 'profile', 'userinfo.email', 'userinfo.profile'],
        ContaDeEmail::MICROSOFT => ['mail.read', 'calendars.read', 'offline_access', 'openid', 'email', 'profile', 'user.read'],
    ];

    public static function existe(string $provedor): bool
    {
        return in_array($provedor, ContaDeEmail::PROVEDORES, true);
    }

    /** O administrador pôs `client_id` e `client_secret` (e a chave geral do motor está ligada). */
    public static function configurado(string $provedor): bool
    {
        if (! self::existe($provedor) || ! (bool) config('projectmgmt.motor.email_agenda_ligado', true)) {
            return false;
        }

        return trim((string) config('services.'.$provedor.'.client_id')) !== ''
            && trim((string) config('services.'.$provedor.'.client_secret')) !== '';
    }

    public static function retorno(string $provedor): string
    {
        $cfg = trim((string) config('services.'.$provedor.'.email_redirect'));

        return $cfg !== '' ? (str_starts_with($cfg, 'http') ? $cfg : url($cfg)) : url('/forja/motor/email-agenda/'.$provedor.'/retorno');
    }

    /** @return list<string> */
    public static function escopos(string $provedor): array
    {
        return $provedor === ContaDeEmail::GOOGLE
            ? [self::GMAIL, self::AGENDA_GOOGLE]
            : ['openid', 'email', 'offline_access', self::MAIL_MS, self::AGENDA_MS];
    }

    public static function urlDeAutorizacao(string $provedor, string $state, string $desafioPkce): string
    {
        $comum = [
            'client_id'             => (string) config('services.'.$provedor.'.client_id'),
            'redirect_uri'          => self::retorno($provedor),
            'response_type'         => 'code',
            'scope'                 => implode(' ', self::escopos($provedor)),
            'state'                 => $state,
            'code_challenge'        => $desafioPkce,
            'code_challenge_method' => 'S256',
        ];
        if ($provedor === ContaDeEmail::GOOGLE) {
            // offline + consent: o Google só manda o refresh_token assim.
            return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query($comum + ['access_type' => 'offline', 'prompt' => 'consent']);
        }

        return 'https://login.microsoftonline.com/'.rawurlencode(self::tenant()).'/oauth2/v2.0/authorize?'
            .http_build_query($comum + ['response_mode' => 'query', 'prompt' => 'select_account']);
    }

    /**
     * Troca o `code` do retorno pelos tokens.
     *
     * @return array{access_token: string, refresh_token: ?string, expira_em: CarbonImmutable, escopos: string, id_token: ?string}
     */
    public function trocarCodigo(string $provedor, string $code, string $verificador): array
    {
        $dados = [
            'grant_type'    => 'authorization_code',
            'code'          => $code,
            'redirect_uri'  => self::retorno($provedor),
            'client_id'     => (string) config('services.'.$provedor.'.client_id'),
            'client_secret' => (string) config('services.'.$provedor.'.client_secret'),
            'code_verifier' => $verificador,
        ];
        if ($provedor === ContaDeEmail::MICROSOFT) {
            $dados['scope'] = implode(' ', self::escopos($provedor));
        }
        $r = self::http()->asForm()->post(self::urlDoToken($provedor), $dados);
        if (! $r->successful() || ! is_string($r->json('access_token'))) {
            throw new TokenRecusado('o provedor não aceitou o código ('.$r->status().')');
        }

        return self::tokens($r->json(), null);
    }

    /**
     * Novo access_token pelo refresh_token. Recusa do provedor (400/401, `invalid_grant`) vira
     * {@see TokenRecusado}; falha passageira sobe como está, para tentar na próxima rodada.
     *
     * @return array{access_token: string, refresh_token: ?string, expira_em: CarbonImmutable, escopos: string, id_token: ?string}
     */
    public function renovar(ContaDeEmail $conta): array
    {
        $refresh = (string) $conta->refresh_token;
        if ($refresh === '') {
            throw new TokenRecusado('sem refresh_token');
        }
        $dados = [
            'grant_type'    => 'refresh_token',
            'refresh_token' => $refresh,
            'client_id'     => (string) config('services.'.$conta->provedor.'.client_id'),
            'client_secret' => (string) config('services.'.$conta->provedor.'.client_secret'),
        ];
        if ($conta->provedor === ContaDeEmail::MICROSOFT) {
            $dados['scope'] = implode(' ', self::escopos($conta->provedor));
        }
        $r = self::http()->asForm()->post(self::urlDoToken($conta->provedor), $dados);
        if (in_array($r->status(), [400, 401], true)) {
            throw new TokenRecusado('o provedor recusou o refresh_token ('.(string) ($r->json('error') ?? $r->status()).')');
        }
        if (! $r->successful() || ! is_string($r->json('access_token'))) {
            throw new \RuntimeException('falha passageira ao renovar o token ('.$r->status().')');
        }

        return self::tokens($r->json(), $conta->escopos);
    }

    /** Desconectar: avisa o Google que o acesso acabou (melhor esforço; a Microsoft não tem esta rota). */
    public function revogar(ContaDeEmail $conta): void
    {
        if ($conta->provedor !== ContaDeEmail::GOOGLE) {
            return;
        }
        $token = (string) ($conta->refresh_token ?: $conta->access_token);
        if ($token === '') {
            return;
        }
        try {
            self::http()->asForm()->post('https://oauth2.googleapis.com/revoke', ['token' => $token]);
        } catch (ConnectionException) {
            // Os tokens já saem do banco de qualquer jeito; revogar é só higiene.
        }
    }

    /** Todo escopo devolvido está na lista de leitura? */
    public static function soLeitura(string $provedor, string $escopos): bool
    {
        $permitidos = self::PERMITIDOS[$provedor] ?? [];
        foreach (preg_split('/\s+/', mb_strtolower(trim($escopos))) ?: [] as $e) {
            if ($e === '') {
                continue;
            }
            $nome = str_contains($e, '/') ? substr($e, (int) strrpos($e, '/') + 1) : $e;
            if (! in_array($nome, $permitidos, true)) {
                return false;
            }
        }

        return true;
    }

    /** Conta conectada, do id_token da Microsoft (veio direto do endpoint de token, por TLS). */
    public static function contaDoIdToken(?string $idToken): ?string
    {
        $partes = explode('.', (string) $idToken);
        if (count($partes) < 2) {
            return null;
        }
        $dados = json_decode((string) base64_decode(strtr($partes[1], '-_', '+/'), true), true);
        $conta = is_array($dados) ? ($dados['email'] ?? $dados['preferred_username'] ?? null) : null;

        return is_string($conta) && filter_var($conta, FILTER_VALIDATE_EMAIL) ? mb_strtolower($conta) : null;
    }

    /** Cliente HTTP com tempo curto: o provedor fora do ar nunca trava a rodada. */
    public static function http(): PendingRequest
    {
        $segundos = max(2, min(30, (int) config('projectmgmt.motor.email_timeout_segundos', 10)));

        return Http::timeout($segundos)->connectTimeout(min(5, $segundos))->acceptJson();
    }

    private static function tenant(): string
    {
        $t = trim((string) config('services.microsoft.tenant'));

        return $t !== '' ? $t : 'common';
    }

    private static function urlDoToken(string $provedor): string
    {
        return $provedor === ContaDeEmail::GOOGLE
            ? 'https://oauth2.googleapis.com/token'
            : 'https://login.microsoftonline.com/'.rawurlencode(self::tenant()).'/oauth2/v2.0/token';
    }

    /**
     * @param  mixed  $json
     * @return array{access_token: string, refresh_token: ?string, expira_em: CarbonImmutable, escopos: string, id_token: ?string}
     */
    private static function tokens(mixed $json, ?string $escoposAntes): array
    {
        $json = is_array($json) ? $json : [];
        $segundos = max(60, (int) ($json['expires_in'] ?? 3600));

        return [
            'access_token'  => (string) $json['access_token'],
            'refresh_token' => isset($json['refresh_token']) && is_string($json['refresh_token']) && $json['refresh_token'] !== '' ? $json['refresh_token'] : null,
            // um minuto de folga: renova antes de o provedor recusar
            'expira_em'     => CarbonImmutable::now()->addSeconds($segundos - 60),
            'escopos'       => isset($json['scope']) && is_string($json['scope']) ? $json['scope'] : (string) $escoposAntes,
            'id_token'      => isset($json['id_token']) && is_string($json['id_token']) ? $json['id_token'] : null,
        ];
    }
}
