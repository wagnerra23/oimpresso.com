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
use Modules\Forja\Services\Motor\Celular\DonoDaEmpresa;
use Modules\Jana\Entities\Conversa;

/**
 * O dono escreveu do celular dele um texto que vai para a Jana (UC-MOTOR-474): a pergunta à Jana sai
 * do tratamento da mensagem recebida e roda aqui, na fila, para o webhook do WhatsApp não esperar a IA.
 * A resposta (ou a frase de falha) volta só para o dono, por {@see AvisoAoDonoNoCelular::responderTextoAoDono},
 * que confere de novo o aviso ligado, o dono de agora e o limite do dia.
 *
 * Multi-tenant Tier 0 (ADR 0093): `businessId` e `userId` no construtor, nunca `session()`; roda com a
 * empresa no contexto (ADR 0453). Uma tentativa só: repetir poderia mandar duas respostas ao dono.
 * A mesma mensagem recebida duas vezes não chega aqui duas vezes ({@see \Modules\Forja\Services\Motor\Celular\RespostaDoDonoNoWhatsapp}).
 */
class ResponderDonoComJanaJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public const FALHA = 'Não consegui responder agora. Abra os cartões pelo link ou tente de novo daqui a pouco.';

    public int $tries = 1;

    public int $timeout = 180;

    public function __construct(
        public readonly int $businessId,
        public readonly int $userId,
        public readonly string $texto,
    ) {}

    public function handle(AvisoAoDonoNoCelular $aviso, ContextoEmpresa $contexto, DonoDaEmpresa $dono): void
    {
        if ($this->businessId <= 0 || $this->userId <= 0) {
            return;
        }
        $r = $contexto->comEmpresa($this->businessId, function () use ($aviso, $dono): array {
            // Entre a mensagem e a fila o aviso pode ter sido desligado ou o dono ter mudado: aí nem pergunta à Jana.
            if (! AvisoAoDonoNoCelular::ligadoNaEmpresa($this->businessId)) {
                return ['status' => 'desligado'];
            }
            if ($dono->doNegocio($this->businessId) !== $this->userId) {
                return ['status' => 'nao_e_o_dono'];
            }

            return $aviso->responderTextoAoDono($this->businessId, $this->userId, $this->perguntarAJana());
        });
        Log::info('forja.motor.aviso_celular.resposta', ['business_id' => $this->businessId, 'user_id' => $this->userId, 'tipo' => 'jana', 'status' => $r['status']]);
    }

    /**
     * Um turno da Jana na conversa aberta da tela única do dono (a mesma que a tela abre), para a troca
     * aparecer lá também. Sem conversa aberta, abre uma, como a tela faz. Só devolve texto: nada aqui
     * aprova, decide ou manda mensagem a cliente.
     */
    private function perguntarAJana(): string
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

            return self::FALHA;
        }
    }
}
