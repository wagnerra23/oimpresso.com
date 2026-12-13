<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\EmailEAgenda;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Forja\Entities\Motor\ContaDeEmail;
use Modules\Forja\Services\Motor\Celular\DonoDaEmpresa;

/**
 * O dono conecta, vê e desconecta o e-mail e a agenda dele (onda C, US-FORJA-018).
 *
 * - Conectar: só com o provedor configurado pelo administrador e só o DONO da empresa
 *   ({@see DonoDaEmpresa::confere}). Gera `state` aleatório e o verificador PKCE, guarda os dois na
 *   SESSÃO junto com a empresa, o usuário e o provedor, e manda o dono ao provedor.
 * - Retorno: o `state` tem de bater com o da sessão (mesma empresa, mesmo usuário, mesmo provedor,
 *   no máximo 10 minutos); é usado uma vez só. Troca o code, recusa escopo que não seja de leitura e
 *   guarda os tokens criptografados ({@see ContaDeEmail}).
 * - Desconectar: apaga a conta (tokens), os e-mails e os compromissos guardados; avisa o Google
 *   (melhor esforço).
 * - Aviso de compromisso próximo: chave do dono, desligada por padrão.
 *
 * Tier 0: `business_id` da sessão do dono em toda consulta.
 */
class ConexaoDoDono
{
    public const SESSAO = 'forja_motor_email_oauth';

    private const VALIDADE_SEGUNDOS = 600;

    public function __construct(
        private readonly Provedores $provedores,
        private readonly DonoDaEmpresa $dono,
    ) {}

    /** @return array{ok: bool, mensagem: string, url?: string} */
    public function iniciar(Request $request, int $businessId, int $userId, string $provedor): array
    {
        if (! LeituraDoEmailEAgenda::instalada()) {
            return ['ok' => false, 'mensagem' => 'A leitura do e-mail e da agenda ainda não foi instalada neste sistema.'];
        }
        if (! $this->dono->confere($businessId, $userId)) {
            return ['ok' => false, 'mensagem' => 'Só o dono da empresa conecta o e-mail e a agenda.'];
        }
        if (! Provedores::existe($provedor)) {
            return ['ok' => false, 'mensagem' => 'Provedor desconhecido.'];
        }
        if (! Provedores::configurado($provedor)) {
            return ['ok' => false, 'mensagem' => self::faltaConfig($provedor)];
        }

        $state = Str::random(48);
        $verificador = Str::random(64);
        $request->session()->put(self::SESSAO, [
            'state'       => $state,
            'verificador' => $verificador,
            'provedor'    => $provedor,
            'business_id' => $businessId,
            'user_id'     => $userId,
            'em'          => CarbonImmutable::now()->getTimestamp(),
        ]);
        $desafio = rtrim(strtr(base64_encode(hash('sha256', $verificador, true)), '+/', '-_'), '=');

        return ['ok' => true, 'mensagem' => '', 'url' => Provedores::urlDeAutorizacao($provedor, $state, $desafio)];
    }

    /** @return array{ok: bool, mensagem: string} */
    public function concluir(Request $request, int $businessId, int $userId, string $provedor): array
    {
        // o state vale uma vez só: sai da sessão antes de qualquer conferência
        $guardado = $request->session()->pull(self::SESSAO);
        $recebido = $request->query('state');
        if (
            ! is_array($guardado)
            || ! is_string($recebido)
            || ! hash_equals((string) ($guardado['state'] ?? ''), $recebido)
            || ($guardado['provedor'] ?? null) !== $provedor
            || (int) ($guardado['business_id'] ?? 0) !== $businessId
            || (int) ($guardado['user_id'] ?? 0) !== $userId
            || CarbonImmutable::now()->getTimestamp() - (int) ($guardado['em'] ?? 0) > self::VALIDADE_SEGUNDOS
        ) {
            return ['ok' => false, 'mensagem' => 'A conexão não foi confirmada: o pedido venceu ou veio de outra tela. Clique em Conectar de novo.'];
        }
        if (! $this->dono->confere($businessId, $userId)) {
            return ['ok' => false, 'mensagem' => 'Só o dono da empresa conecta o e-mail e a agenda.'];
        }
        if (! Provedores::configurado($provedor)) {
            return ['ok' => false, 'mensagem' => self::faltaConfig($provedor)];
        }
        if ($request->query('error') !== null) {
            return ['ok' => false, 'mensagem' => 'Você não autorizou o acesso. Nada foi conectado.'];
        }
        $code = $request->query('code');
        if (! is_string($code) || $code === '' || mb_strlen($code) > 2048) {
            return ['ok' => false, 'mensagem' => 'O provedor não devolveu a autorização. Nada foi conectado.'];
        }

        $rotulo = ContaDeEmail::ROTULOS[$provedor];
        try {
            $tokens = $this->provedores->trocarCodigo($provedor, $code, (string) ($guardado['verificador'] ?? ''));
        } catch (TokenRecusado|ConnectionException $e) {
            Log::warning('forja.motor.email_agenda.conectar_falhou', ['business_id' => $businessId, 'provedor' => $provedor, 'erro' => $e->getMessage()]);

            return ['ok' => false, 'mensagem' => 'O '.$rotulo.' não confirmou a conexão. Tente de novo em instantes.'];
        }
        if (! Provedores::soLeitura($provedor, $tokens['escopos'])) {
            return ['ok' => false, 'mensagem' => 'O '.$rotulo.' concedeu mais do que leitura. Por segurança, nada foi conectado.'];
        }
        $temEmail = self::concedeu($tokens['escopos'], $provedor === ContaDeEmail::GOOGLE ? Provedores::GMAIL : Provedores::MAIL_MS);
        $temAgenda = self::concedeu($tokens['escopos'], $provedor === ContaDeEmail::GOOGLE ? Provedores::AGENDA_GOOGLE : Provedores::AGENDA_MS);
        if (! $temEmail && ! $temAgenda) {
            return ['ok' => false, 'mensagem' => 'Você não marcou o e-mail nem a agenda na tela do '.$rotulo.'. Nada foi conectado.'];
        }

        $conta = $provedor === ContaDeEmail::GOOGLE ? $this->contaGoogle($tokens['access_token'], $temEmail) : Provedores::contaDoIdToken($tokens['id_token']);

        $existente = ContaDeEmail::query()->where('business_id', $businessId)->where('user_id', $userId)->where('provedor', $provedor)->first();
        $registro = $existente ?? new ContaDeEmail(['business_id' => $businessId, 'user_id' => $userId, 'provedor' => $provedor]);
        $registro->forceFill([
            'conta'                 => $conta,
            'access_token'          => $tokens['access_token'],
            'refresh_token'         => $tokens['refresh_token'] ?? $existente?->refresh_token,
            'token_expira_em'       => $tokens['expira_em'],
            'escopos'               => $tokens['escopos'],
            'estado'                => ContaDeEmail::ATIVA,
            'cursores'              => null, // a primeira leitura recomeça
            'conectada_em'          => CarbonImmutable::now(),
            'ultimo_erro'           => null,
            'reconectar_avisado_em' => null,
        ])->save();

        return ['ok' => true, 'mensagem' => $rotulo.' conectado'.($conta !== null ? ' ('.$conta.')' : '').'. O gerente só lê: nunca envia nem muda nada.'];
    }

    /** @return array{ok: bool, mensagem: string} */
    public function desconectar(int $businessId, int $userId, string $provedor): array
    {
        if (! $this->dono->confere($businessId, $userId)) {
            return ['ok' => false, 'mensagem' => 'Só o dono da empresa desconecta o e-mail e a agenda.'];
        }
        if (! LeituraDoEmailEAgenda::instalada()) {
            return ['ok' => false, 'mensagem' => 'Nada conectado.'];
        }
        $conta = ContaDeEmail::query()->where('business_id', $businessId)->where('user_id', $userId)->where('provedor', $provedor)->first();
        if ($conta === null) {
            return ['ok' => false, 'mensagem' => 'Nada conectado neste provedor.'];
        }
        try {
            $this->provedores->revogar($conta);
        } catch (\Throwable $e) {
            Log::info('forja.motor.email_agenda.revogar_falhou', ['business_id' => $businessId, 'provedor' => $provedor, 'erro' => $e->getMessage()]);
        }
        DB::transaction(function () use ($businessId, $conta): void {
            DB::table(LeituraDoEmailEAgenda::TABELA_EMAILS)->where('business_id', $businessId)->where('conta_id', $conta->id)->delete();
            DB::table(LeituraDoEmailEAgenda::TABELA_COMPROMISSOS)->where('business_id', $businessId)->where('conta_id', $conta->id)->delete();
            ContaDeEmail::query()->where('business_id', $businessId)->whereKey($conta->id)->delete();
        });

        return ['ok' => true, 'mensagem' => (ContaDeEmail::ROTULOS[$provedor] ?? $provedor).' desconectado. Os acessos e o que o gerente tinha lido foram apagados.'];
    }

    /** @return array{ok: bool, mensagem: string} */
    public function mudarAviso(int $businessId, int $userId, bool $ligado): array
    {
        if (! $this->dono->confere($businessId, $userId)) {
            return ['ok' => false, 'mensagem' => 'Só o dono da empresa muda o aviso de compromisso.'];
        }
        if (! LeituraDoEmailEAgenda::instalada()) {
            return ['ok' => false, 'mensagem' => 'Conecte a agenda primeiro.'];
        }
        $n = ContaDeEmail::query()->where('business_id', $businessId)->where('user_id', $userId)->update(['aviso_compromisso' => $ligado, 'updated_at' => now()]);
        if ($n === 0) {
            return ['ok' => false, 'mensagem' => 'Conecte a agenda primeiro.'];
        }

        return ['ok' => true, 'mensagem' => $ligado
            ? 'Combinado: aviso no seu WhatsApp quando um compromisso começar na próxima hora.'
            : 'Aviso de compromisso desligado.'];
    }

    /**
     * Para a seção "E-mail e agenda" da tela. Null para quem não é o dono (nem o superadmin vê).
     *
     * @return array{sistema: bool, aviso_compromisso: bool, provedores: list<array<string, mixed>>}|null
     */
    public function paraTela(int $businessId, int $quemVe): ?array
    {
        if (! $this->dono->confere($businessId, $quemVe)) {
            return null;
        }
        $contas = LeituraDoEmailEAgenda::instalada()
            ? ContaDeEmail::query()->where('business_id', $businessId)->where('user_id', $quemVe)->get()->keyBy('provedor')
            : collect();

        $provedores = [];
        foreach (ContaDeEmail::PROVEDORES as $p) {
            /** @var ContaDeEmail|null $c */
            $c = $contas->get($p);
            $le = [];
            if ($c !== null && $c->temEscopo($p === ContaDeEmail::GOOGLE ? Provedores::GMAIL : Provedores::MAIL_MS)) {
                $le[] = 'e-mail';
            }
            if ($c !== null && $c->temEscopo($p === ContaDeEmail::GOOGLE ? Provedores::AGENDA_GOOGLE : Provedores::AGENDA_MS)) {
                $le[] = 'agenda';
            }
            $provedores[] = [
                'provedor'     => $p,
                'rotulo'       => ContaDeEmail::ROTULOS[$p],
                'produtos'     => $p === ContaDeEmail::GOOGLE ? 'Gmail e Google Agenda' : 'Outlook e calendário',
                'configurado'  => Provedores::configurado($p),
                'falta_config' => Provedores::configurado($p) ? null : self::faltaConfig($p),
                'conectado'    => $c !== null,
                'estado'       => $c?->estado,
                'conta'        => $c?->conta,
                'le'           => $le,
                'lido_em'      => $c?->ultima_leitura_em?->setTimezone('America/Sao_Paulo')->format('d/m H:i'),
                'problema'     => $c?->ultimo_erro,
            ];
        }

        return [
            'sistema'           => (bool) config('projectmgmt.motor.email_agenda_ligado', true),
            'aviso_compromisso' => $contas->contains(fn (ContaDeEmail $c) => $c->aviso_compromisso),
            'provedores'        => $provedores,
        ];
    }

    public static function faltaConfig(string $provedor): string
    {
        return 'O administrador do sistema precisa configurar a conexão com o '.(ContaDeEmail::ROTULOS[$provedor] ?? $provedor).' antes.';
    }

    private static function concedeu(string $escopos, string $escopo): bool
    {
        return (new ContaDeEmail(['escopos' => $escopos]))->temEscopo($escopo);
    }

    /** O e-mail da conta Google: do perfil do Gmail ou do id da agenda principal (só GET). */
    private function contaGoogle(string $token, bool $temEmail): ?string
    {
        try {
            $r = $temEmail
                ? Provedores::http()->withToken($token)->get('https://gmail.googleapis.com/gmail/v1/users/me/profile')
                : Provedores::http()->withToken($token)->get('https://www.googleapis.com/calendar/v3/calendars/primary');
            $conta = $temEmail ? $r->json('emailAddress') : $r->json('id');
        } catch (\Throwable) {
            return null;
        }

        return is_string($conta) && filter_var($conta, FILTER_VALIDATE_EMAIL) ? mb_strtolower($conta) : null;
    }
}
