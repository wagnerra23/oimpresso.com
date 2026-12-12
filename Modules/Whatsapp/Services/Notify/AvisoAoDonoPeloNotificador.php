<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Notify;

use App\Contracts\Atendimento\AvisaUsuarioWhatsapp;
use App\Contracts\Atendimento\CanalDoUsuarioWhatsapp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Liga os contratos do núcleo `AvisaUsuarioWhatsapp` e `CanalDoUsuarioWhatsapp` (US-FORJA-014) ao
 * {@see NotificadorClienteWhatsapp}: o aviso do motor de decisão vai ao DONO da empresa pelo canal de
 * WhatsApp de saída padrão da própria empresa, no modo sigiloso (E1 · ADR 0478). O link do aviso é
 * credencial de 12 h: só viaja no job cifrado; a conversa guarda `$gravado`, com o link trocado por
 * um marcador.
 *
 * Travas, na ordem (nunca lança; devolve o motivo e loga sem o número):
 *  1. Só o dono cadastrado da empresa (`business.owner_id`), e da mesma empresa (`nao_e_o_dono`).
 *     Nunca cliente: aqui não há `contact_id` nem régua.
 *  2. Celular do cadastro do usuário: `users.contact_number`, senão `users.contact_no` (`sem_celular`).
 *  3. Canal de saída padrão ativo e no ar (`sem_canal`).
 *  4. O celular do dono não pode ser o próprio número do canal (`mesmo_numero_do_canal`): mandar
 *     para si mesmo não chega e embaralharia a caixa da empresa.
 *
 * Com tudo certo, o celular do dono vira número interno da empresa ({@see NumerosInternos}): a conversa
 * dele some da caixa de entrada e o robô de menu não responde a ele.
 */
final class AvisoAoDonoPeloNotificador implements AvisaUsuarioWhatsapp, CanalDoUsuarioWhatsapp
{
    public const ROTULO = 'Avisos do motor (dono)';

    public function __construct(private readonly NotificadorClienteWhatsapp $notificador) {}

    public function avisarUsuario(int $businessId, int $userId, string $texto, string $gravado): array
    {
        $conferido = $this->conferir($businessId, $userId);
        if ($conferido['motivo'] !== null) {
            return ['enviado' => false, 'motivo' => $conferido['motivo']];
        }
        $celular = (string) $conferido['celular'];
        NumerosInternos::reservar($businessId, $userId, $celular);

        $r = $this->notificador->notificarNumero($businessId, $celular, self::ROTULO, $texto, $gravado, self::ROTULO);
        if (! $r->enviado()) {
            Log::info('[whatsapp.aviso_dono] não saiu', ['business_id' => $businessId, 'user_id' => $userId, 'motivo' => $r->value]);

            return ['enviado' => false, 'motivo' => $r === ResultadoNotificacao::SemNumeroConfigurado ? 'sem_canal' : $r->value];
        }

        return ['enviado' => true, 'motivo' => null];
    }

    public function situacao(int $businessId, int $userId): array
    {
        $c = $this->conferir($businessId, $userId);

        return ['pronto' => $c['motivo'] === null, 'motivo' => $c['motivo']];
    }

    public function reservar(int $businessId, int $userId): array
    {
        $c = $this->conferir($businessId, $userId);
        if ($c['motivo'] === null) {
            NumerosInternos::reservar($businessId, $userId, (string) $c['celular']);
        }

        return ['pronto' => $c['motivo'] === null, 'motivo' => $c['motivo']];
    }

    /**
     * @return array{motivo: ?string, celular: ?string}
     */
    private function conferir(int $businessId, int $userId): array
    {
        $ctx = ['business_id' => $businessId, 'user_id' => $userId];
        if ($businessId <= 0 || $userId <= 0) {
            return ['motivo' => 'nao_e_o_dono', 'celular' => null];
        }
        $dono = (int) DB::table('business')->where('id', $businessId)->value('owner_id');
        $user = DB::table('users')->where('id', $userId)->where('business_id', $businessId)->first(['id', 'contact_number', 'contact_no']);
        if ($dono !== $userId || $user === null) {
            Log::warning('[whatsapp.aviso_dono] usuário não é o dono da empresa — skip', $ctx);

            return ['motivo' => 'nao_e_o_dono', 'celular' => null];
        }

        $celular = '';
        foreach ([$user->contact_number ?? null, $user->contact_no ?? null] as $campo) {
            if (is_string($campo) && NumerosInternos::digitos($campo) !== null) {
                $celular = $campo;
                break;
            }
        }
        if ($celular === '') {
            return ['motivo' => 'sem_celular', 'celular' => null];
        }

        $canal = $this->notificador->canalDeSaida($businessId);
        if ($canal === null) {
            return ['motivo' => 'sem_canal', 'celular' => $celular];
        }
        if (NumerosInternos::mesmoNumero($celular, (string) ($canal->display_identifier ?? ''))) {
            Log::warning('[whatsapp.aviso_dono] celular do dono é o número do canal — não envia', $ctx + ['channel_id' => (int) $canal->id]);

            return ['motivo' => 'mesmo_numero_do_canal', 'celular' => $celular];
        }

        return ['motivo' => null, 'celular' => $celular];
    }
}
