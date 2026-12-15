<?php

declare(strict_types=1);

namespace Modules\Jana\Services\IaFora;

use App\Contracts\Atendimento\AvisaUsuarioWhatsapp;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Modules\Jana\Mail\AvisoIaForaMail;

/**
 * Leva o aviso de "a IA parou" e de "a IA voltou" a quem paga a conta da OpenAI ([W], decisão de
 * 2026-12-15: WhatsApp + e-mail + faixa em /ia/unica). A faixa lê o estado do {@see MonitorDaIa};
 * aqui ficam os dois canais que chegam a ele fora da tela.
 *
 * Destinatário: `services.jana_ia_fora.avisar_user_id` (+ `avisar_business_id`, `avisar_email`) quando
 * configurado; senão o primeiro usuário de `ADMINISTRATOR_USERNAMES` (o superadmin do sistema).
 * É um usuário interno, nunca cliente final. Sem valores de cobrança no texto.
 *
 * Cada canal falha sozinho: o WhatsApp da empresa pode estar fora junto, por isso o e-mail.
 */
class AvisoDaIaFora
{
    private const MOTIVOS = [
        MonitorDaIa::SEM_CREDITO => 'a OpenAI recusou por falta de crédito ou limite de uso da conta (HTTP 429)',
        MonitorDaIa::CHAVE_INVALIDA => 'a OpenAI recusou a chave de acesso (HTTP 401/403)',
        MonitorDaIa::FORA_DO_AR => 'a OpenAI está fora do ar ou sem conexão (HTTP 5xx)',
    ];

    /** @return list<string> canais pelos quais o aviso saiu */
    public function comecou(string $motivo, CarbonImmutable $desde, int $falhas): array
    {
        $texto = 'Jana: a IA parou de responder desde ' . $this->hora($desde) . '. Motivo: '
            . (self::MOTIVOS[$motivo] ?? $motivo) . ". Foram {$falhas} falhas seguidas. "
            . 'Enquanto isso, a conversa da Jana avisa que não consegue responder agora. '
            . ($motivo === MonitorDaIa::SEM_CREDITO ? 'Recarregar a conta da OpenAI resolve. ' : '')
            . 'Você recebe outro aviso quando ela voltar.';

        return $this->enviar('Jana: a IA parou de responder', $texto);
    }

    /** @return list<string> */
    public function voltou(string $motivo, CarbonImmutable $desde, CarbonImmutable $agora): array
    {
        $texto = 'Jana: a IA voltou a responder às ' . $this->hora($agora) . '. Ficou fora desde '
            . $this->hora($desde) . ' (' . (self::MOTIVOS[$motivo] ?? $motivo) . ').';

        return $this->enviar('Jana: a IA voltou a responder', $texto);
    }

    /** @return array{business_id: int, user_id: int, email: ?string}|null */
    public function destinatario(): ?array
    {
        $userId = config('services.jana_ia_fora.avisar_user_id');
        $usuario = null;

        if ($userId) {
            $usuario = DB::table('users')->where('id', (int) $userId)->first(['id', 'business_id', 'email']);
        } else {
            $username = trim(explode(',', (string) config('constants.administrator_usernames', ''))[0]);
            if ($username !== '') {
                $usuario = DB::table('users')->where('username', $username)->first(['id', 'business_id', 'email']);
            }
        }

        $businessId = config('services.jana_ia_fora.avisar_business_id') ?: ($usuario->business_id ?? null);
        $id = $userId ?: ($usuario->id ?? null);
        if (! $businessId || ! $id) {
            return null;
        }

        return [
            'business_id' => (int) $businessId,
            'user_id' => (int) $id,
            'email' => config('services.jana_ia_fora.avisar_email') ?: ($usuario->email ?? null),
        ];
    }

    /** @return list<string> */
    private function enviar(string $assunto, string $texto): array
    {
        Log::channel('single')->alert('jana:ia-fora — ' . $texto);

        try {
            $para = $this->destinatario();
        } catch (\Throwable $e) {
            $para = null;
        }
        if ($para === null) {
            Log::channel('single')->warning('jana:ia-fora — sem destinatário (configure JANA_IA_FORA_AVISAR_USER_ID)');

            return [];
        }

        $canais = [];

        try {
            if (app()->bound(AvisaUsuarioWhatsapp::class)) {
                $r = app(AvisaUsuarioWhatsapp::class)->avisarUsuario($para['business_id'], $para['user_id'], $texto, $texto);
                if ($r['enviado']) {
                    $canais[] = 'whatsapp';
                }
            }
        } catch (\Throwable $e) {
            Log::channel('single')->warning('jana:ia-fora — WhatsApp falhou: ' . mb_substr($e->getMessage(), 0, 160));
        }

        try {
            if ($para['email']) {
                Mail::to($para['email'])->send(new AvisoIaForaMail($assunto, $texto));
                $canais[] = 'email';
            }
        } catch (\Throwable $e) {
            Log::channel('single')->warning('jana:ia-fora — e-mail falhou: ' . mb_substr($e->getMessage(), 0, 160));
        }

        return $canais;
    }

    private function hora(CarbonImmutable $quando): string
    {
        return $quando->setTimezone((string) config('copiloto.ia_fora.fuso', 'America/Sao_Paulo'))->format('d/m H:i');
    }
}
