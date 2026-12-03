<?php

declare(strict_types=1);

namespace Modules\NucleoPaciente\Support;

use App\Contracts\Atendimento\EnviaConviteWhatsapp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\NucleoPaciente\Entities\Auditoria;
use Modules\NucleoPaciente\Entities\Compartilhamento;
use Modules\NucleoPaciente\Entities\ConviteProfissional;
use Modules\NucleoPaciente\Mail\ConviteProfissionalMail;

/**
 * Convite do PACIENTE ao profissional dele (PR C4 · ADR 0474 D2 · C4-01).
 *
 * Link único (token de 48 caracteres por CSPRNG), de uso único, com validade. Só o sha256 do token
 * vai ao banco; o token puro existe no retorno de {@see self::criar()} e na mensagem enviada. O
 * número ou e-mail do profissional passa pelo envio e não fica: guardamos só a máscara, para o
 * paciente reconhecer a quem mandou.
 *
 * Envio: WhatsApp pelo contrato do núcleo {@see EnviaConviteWhatsapp} (Modules/Whatsapp; driver
 * falso nos testes) ou e-mail ({@see ConviteProfissionalMail}). Se o envio não sair, o convite
 * existe do mesmo jeito e a tela mostra o link para o paciente mandar ele mesmo.
 */
final class ConvitesProfissionais
{
    public const TAMANHO = 48;

    /**
     * @param  array<string, mixed>  $permissoes  as 4 permissões marcadas na tela
     * @return array{convite: ConviteProfissional, token: string, link: string, envio: array{enviado: bool, motivo: ?string}}
     */
    public function criar(int $businessId, int $contactId, string $nomePaciente, string $nomeProfissional, string $canal, string $contato, array $permissoes): array
    {
        if (! in_array($canal, ConviteProfissional::CANAIS, true)) {
            throw ValidationException::withMessages(['canal' => 'Escolha WhatsApp ou e-mail.']);
        }
        $contato = trim($contato);
        if ($canal === 'email' && filter_var($contato, FILTER_VALIDATE_EMAIL) === false) {
            throw ValidationException::withMessages(['contato' => 'Confira o e-mail do profissional.']);
        }
        if ($canal === 'whatsapp' && strlen((string) preg_replace('/\D/', '', $contato)) < 10) {
            throw ValidationException::withMessages(['contato' => 'Confira o celular do profissional, com DDD.']);
        }

        $nomePaciente = trim($nomePaciente) !== '' ? trim($nomePaciente) : 'Paciente';
        $primeiroNome = explode(' ', $nomePaciente)[0];
        $token = Str::random(self::TAMANHO);
        $expira = now()->addDays(max(1, (int) config('nucleopaciente.convite_profissional_dias', 7)));

        $convite = DB::transaction(function () use ($businessId, $contactId, $nomePaciente, $nomeProfissional, $canal, $contato, $permissoes, $token, $expira) {
            $c = ConviteProfissional::withoutGlobalScopes() // SUPERADMIN: grava na empresa do PACIENTE (do token do portal), não na da sessão.
                ->create([
                    'business_id' => $businessId,
                    'contact_id' => $contactId,
                    'token_hash' => self::hash($token),
                    'canal' => $canal,
                    'contato_mascara' => self::mascarar($canal, $contato),
                    'nome_profissional' => mb_substr(trim($nomeProfissional), 0, 120),
                    'nome_paciente' => mb_substr($nomePaciente, 0, 120),
                    'permissoes' => Compartilhamento::normalizar($permissoes),
                    'expira_em' => $expira,
                ]);
            Auditoria::create([
                'business_id' => $businessId, 'evento' => 'convite_profissional_enviado', 'ator' => 'paciente',
                'referencia_tipo' => 'np_convites_profissional', 'referencia_id' => $c->id,
                'detalhes' => ['contact_id' => $contactId, 'canal' => $canal],
            ]);

            return $c;
        });

        $link = self::link($token);
        $texto = "{$primeiroNome} indicou você na VivaFibro para acompanhar o cuidado dele(a) junto com a equipe. "
            .'A conta do profissional é grátis: crie a sua clínica pelo link e veja só o que '.$primeiroNome.' liberou. '
            ."{$link} (vale até {$expira->format('d/m/Y')} e funciona uma vez).";

        return ['convite' => $convite, 'token' => $token, 'link' => $link, 'envio' => $this->enviar($businessId, $canal, $contato, $nomeProfissional, $texto, $primeiroNome, $link, $expira->format('d/m/Y'))];
    }

    /** Convite vivo (não usado, não revogado, dentro da validade), ou null. Falha é sempre o mesmo null. */
    public function resolver(string $token): ?ConviteProfissional
    {
        if (strlen($token) !== self::TAMANHO || ! ctype_alnum($token)) {
            return null;
        }
        $c = ConviteProfissional::withoutGlobalScopes() // SUPERADMIN: rota pública; a empresa vem da linha achada pelo hash do token.
            ->where('token_hash', self::hash($token))->first();

        return $c !== null && $c->vivo() ? $c : null;
    }

    public function revogar(ConviteProfissional $c): void
    {
        if ($c->usado_em !== null || $c->revogado_em !== null) {
            return;
        }
        $c->forceFill(['revogado_em' => now()])->save();
        Auditoria::create([
            'business_id' => (int) $c->business_id, 'evento' => 'convite_profissional_revogado', 'ator' => 'paciente',
            'referencia_tipo' => 'np_convites_profissional', 'referencia_id' => $c->id, 'detalhes' => ['contact_id' => (int) $c->contact_id],
        ]);
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function link(string $token): string
    {
        return rtrim((string) config('app.url'), '/').'/convite/profissional/'.$token;
    }

    public static function mascarar(string $canal, string $contato): string
    {
        if ($canal === 'email') {
            [$u, $d] = array_pad(explode('@', $contato, 2), 2, '');

            return mb_substr($u, 0, 1).'***@'.$d;
        }
        $dig = (string) preg_replace('/\D/', '', $contato);

        return '('.substr($dig, -11, 2).') *****-'.substr($dig, -4);
    }

    /** @return array{enviado: bool, motivo: ?string} */
    private function enviar(int $businessId, string $canal, string $contato, string $nome, string $texto, string $primeiroNome, string $link, string $validoAte): array
    {
        if ($canal === 'email') {
            Mail::to($contato)->send(new ConviteProfissionalMail($primeiroNome, $link, $validoAte));

            return ['enviado' => true, 'motivo' => null];
        }
        if (! app()->bound(EnviaConviteWhatsapp::class)) {
            return ['enviado' => false, 'motivo' => 'whatsapp_indisponivel'];
        }
        $r = app(EnviaConviteWhatsapp::class)->enviar($businessId, $contato, $nome, $texto);

        return ['enviado' => (bool) $r['enviado'], 'motivo' => $r['motivo'] ?? null];
    }
}