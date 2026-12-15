<?php

declare(strict_types=1);

namespace Modules\Ponto\Services\Push;

use App\Contracts\Notificacao\PushNoApp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Ponto\Entities\PushDispositivo;

/**
 * Push no app das lojas para qualquer usuário da empresa, sobre a tabela de aparelhos e o cliente FCM do
 * lembrete de ponto (ADR 0423). O registro pela rota do Ponto continua só para quem bate ponto; este
 * contrato é a porta do app (`/api/app/push/dispositivo`) e do aviso da Jana ao dono.
 *
 * Tier 0 (ADR 0093): fora de sessão o scope não filtra, por isso cada consulta tem `business_id` e
 * `user_id` explícitos.
 */
final class PushNoAppPorFcm implements PushNoApp
{
    public function __construct(private readonly FcmClient $fcm) {}

    public function registrar(int $businessId, int $userId, string $token, string $plataforma): void
    {
        DB::transaction(function () use ($businessId, $userId, $token, $plataforma) {
            // SUPERADMIN: o token identifica o APARELHO, não o tenant (ADR 0423): aparelho que trocou de
            // usuário passa a ser do autenticado, senão o aviso iria para quem saiu.
            $disp = PushDispositivo::withoutGlobalScopes()->where('token', $token)->lockForUpdate()->first()
                ?? new PushDispositivo(['token' => $token]);
            $disp->fill([
                'business_id' => $businessId,
                'user_id' => $userId,
                'plataforma' => $plataforma,
                'ativo' => true,
                'ultimo_uso_at' => now(),
            ])->save();
        });
    }

    public function desativar(int $businessId, int $userId, string $token): int
    {
        // SUPERADMIN: filtro explícito por empresa e usuário (rota de API sem sessão).
        return PushDispositivo::withoutGlobalScopes()->where('business_id', $businessId)->where('user_id', $userId)
            ->where('token', $token)->update(['ativo' => false]);
    }

    public function temAparelho(int $businessId, int $userId): bool
    {
        // SUPERADMIN: chamado pelo agendador, sem sessão; o where explícito é a defesa.
        return PushDispositivo::withoutGlobalScopes()->where('business_id', $businessId)->where('user_id', $userId)
            ->where('ativo', true)->exists();
    }

    public function enviar(int $businessId, int $userId, string $titulo, string $corpo, array $dados = []): array
    {
        // SUPERADMIN: chamado pelo agendador, sem sessão; o where explícito é a defesa.
        $aparelhos = PushDispositivo::withoutGlobalScopes()->where('business_id', $businessId)
            ->where('user_id', $userId)->where('ativo', true)->get();
        if ($aparelhos->isEmpty()) {
            return ['enviados' => 0, 'motivo' => 'sem_aparelho'];
        }

        $enviados = 0;
        foreach ($aparelhos as $aparelho) {
            try {
                $r = $this->fcm->enviar($aparelho->token, $titulo, $corpo, $dados);
            } catch (\RuntimeException $e) {
                // FCM sem configuração neste servidor: nada sai, e não adianta tentar os outros aparelhos.
                Log::warning('app.push.sem_fcm', ['business_id' => $businessId, 'erro' => $e->getMessage()]);

                return ['enviados' => $enviados, 'motivo' => $enviados > 0 ? null : 'sem_fcm'];
            }
            if ($r === FcmClient::TOKEN_INVALIDO) {
                $aparelho->update(['ativo' => false]);
            } elseif ($r === FcmClient::OK) {
                $aparelho->update(['ultimo_uso_at' => now()]);
                $enviados++;
            }
        }

        return ['enviados' => $enviados, 'motivo' => $enviados > 0 ? null : 'erro'];
    }
}
