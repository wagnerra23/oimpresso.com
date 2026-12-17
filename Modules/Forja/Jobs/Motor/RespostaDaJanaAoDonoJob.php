<?php

declare(strict_types=1);

namespace Modules\Forja\Jobs\Motor;

use App\Contracts\Chat\ChatAssistente;
use App\Tenancy\ContextoEmpresa;
use App\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Modules\Forja\Services\Motor\Celular\AvisoAoDonoNoCelular;
use Modules\Forja\Services\Motor\Celular\RespostaDoDonoNoWhatsapp;
use Modules\Jana\Entities\Conversa;

/**
 * A Jana responde o dono no WhatsApp em segundo plano (UC-MOTOR-475): a mensagem recebida não espera
 * a IA. Um turno na conversa aberta da tela única do dono (a mesma que a tela abre; sem conversa
 * aberta, abre uma) e a resposta volta só para ele, por {@see AvisoAoDonoNoCelular::responderTextoAoDono}.
 * Só devolve texto: nada aqui aprova, decide ou manda mensagem a cliente (ADR 0499).
 *
 * Multi-tenant Tier 0 (ADR 0093): `businessId` e `userId` no construtor, nunca `session()`; roda com a
 * empresa no contexto (ADR 0453). Uma tentativa só: repetir mandaria duas respostas ao dono.
 * Fila `projectmgmt.motor.trabalho_longo_fila` (padrão `forja-motor`), com worker no Kernel.
 */
class RespostaDaJanaAoDonoJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public int $timeout = 180;

    public function __construct(
        public readonly int $businessId,
        public readonly int $userId,
        public readonly string $texto,
    ) {}

    public function handle(AvisoAoDonoNoCelular $aviso, ContextoEmpresa $contexto): void
    {
        if ($this->businessId <= 0 || $this->userId <= 0) {
            return;
        }
        $r = $contexto->comEmpresa($this->businessId, fn () => $aviso->conversaNoLimiteDoDia($this->businessId, $this->userId)
            // O limite do dia pode ter acabado enquanto a pergunta esperava na fila: a resposta não sairia,
            // então a Jana não é chamada (mesma conta e mesmo status de responderTextoAoDono).
            ? ['status' => 'limite_do_dia']
            : $aviso->responderTextoAoDono($this->businessId, $this->userId, $this->perguntar()));
        Log::info('forja.motor.aviso_celular.resposta', ['business_id' => $this->businessId, 'user_id' => $this->userId, 'tipo' => 'jana', 'status' => $r['status']]);
    }

    private function perguntar(): string
    {
        try {
            $user = User::find($this->userId);
            if (! $user instanceof User) {
                throw new \RuntimeException('dono sem usuário');
            }
            $conversa = Conversa::abertaDe($this->businessId, $this->userId) ?? Conversa::create([
                'business_id' => $this->businessId,
                'user_id'     => $this->userId,
                'titulo'      => 'Nova conversa',
                'status'      => 'ativa',
                'iniciada_em' => now(),
            ]);
            $r = app(ChatAssistente::class)->enviar($user, $this->businessId, $this->texto, (string) $conversa->id);
            if ($r === null || trim($r['texto']) === '') {
                throw new \RuntimeException('a Jana não respondeu');
            }

            return $r['texto'];
        } catch (\Throwable $e) {
            Log::warning('forja.motor.aviso_celular.jana_falhou', ['business_id' => $this->businessId, 'user_id' => $this->userId, 'erro' => $e->getMessage()]);

            return RespostaDoDonoNoWhatsapp::FALHA;
        }
    }
}
