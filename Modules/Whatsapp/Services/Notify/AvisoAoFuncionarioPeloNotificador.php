<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Notify;

use App\Contracts\Atendimento\AvisaFuncionarioWhatsapp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Liga o contrato do núcleo `AvisaFuncionarioWhatsapp` (US-FORJA-014, onda B) ao
 * {@see NotificadorClienteWhatsapp}: a mensagem que o DONO aprovou no cartão do motor vai a um
 * funcionário da empresa pelo canal de WhatsApp de saída padrão da própria empresa.
 *
 * Travas, na ordem (nunca lança; devolve o motivo e loga sem o número):
 *  1. Usuário da mesma empresa, não apagado (`usuario_de_outra_empresa`).
 *  2. Celular do cadastro: `users.contact_number`, senão `users.contact_no` (`sem_celular`).
 *  3. Canal de saída padrão ativo e no ar (`sem_canal`).
 *  4. O celular não pode ser o próprio número do canal (`mesmo_numero_do_canal`).
 *
 * A conversa nasce com o nome do funcionário e fica na caixa de entrada como as outras: a resposta
 * dele chega ao atendimento da empresa. Diferente do celular do dono, o número NÃO é reservado como
 * interno (o dono quer ver a resposta de quem ele avisou).
 */
final class AvisoAoFuncionarioPeloNotificador implements AvisaFuncionarioWhatsapp
{
    public function __construct(private readonly NotificadorClienteWhatsapp $notificador) {}

    public function avisarFuncionario(int $businessId, int $userId, string $texto): array
    {
        $ctx = ['business_id' => $businessId, 'user_id' => $userId];
        $user = $this->usuario($businessId, $userId);
        if ($user === null) {
            Log::warning('[whatsapp.aviso_funcionario] usuário não é desta empresa — skip', $ctx);

            return ['enviado' => false, 'motivo' => 'usuario_de_outra_empresa'];
        }
        if ($user['celular'] === null) {
            return ['enviado' => false, 'motivo' => 'sem_celular'];
        }
        $canal = $this->notificador->canalDeSaida($businessId);
        if ($canal !== null && NumerosInternos::mesmoNumero($user['celular'], (string) ($canal->display_identifier ?? ''))) {
            Log::warning('[whatsapp.aviso_funcionario] celular do funcionário é o número do canal — não envia', $ctx);

            return ['enviado' => false, 'motivo' => 'mesmo_numero_do_canal'];
        }

        $r = $this->notificador->notificarNumero($businessId, $user['celular'], $user['nome'], $texto, null, $user['nome'] !== '' ? $user['nome'] : null);
        if (! $r->enviado()) {
            Log::info('[whatsapp.aviso_funcionario] não saiu', $ctx + ['motivo' => $r->value]);

            return ['enviado' => false, 'motivo' => $r === ResultadoNotificacao::SemNumeroConfigurado ? 'sem_canal' : $r->value];
        }

        $id = $this->notificador->ultimaMensagemId;

        return ['enviado' => true, 'motivo' => null] + ($id !== null ? ['mensagem_id' => $id] : []);
    }

    /** @return array{nome: string, celular: ?string}|null */
    private function usuario(int $businessId, int $userId): ?array
    {
        if ($businessId <= 0 || $userId <= 0 || ! Schema::hasTable('users')) {
            return null;
        }
        $colunas = ['id', 'contact_number', 'contact_no'];
        foreach (['first_name', 'last_name', 'deleted_at'] as $c) {
            if (Schema::hasColumn('users', $c)) {
                $colunas[] = $c;
            }
        }
        $u = DB::table('users')->where('id', $userId)->where('business_id', $businessId)->first($colunas);
        if ($u === null || isset($u->deleted_at)) {
            return null;
        }
        $celular = null;
        foreach ([$u->contact_number ?? null, $u->contact_no ?? null] as $campo) {
            if (is_string($campo) && NumerosInternos::digitos($campo) !== null) {
                $celular = $campo;
                break;
            }
        }

        return ['nome' => trim(((string) ($u->first_name ?? '')).' '.((string) ($u->last_name ?? ''))), 'celular' => $celular];
    }
}
