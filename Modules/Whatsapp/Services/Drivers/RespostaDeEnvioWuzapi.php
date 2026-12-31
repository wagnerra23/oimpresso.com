<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Drivers;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Log;
use Modules\Whatsapp\Entities\Channel;
use Modules\Whatsapp\Entities\Message;
use Modules\Whatsapp\Services\Canais\RecebimentoNoCanal;

/**
 * Leitura da resposta de `/chat/send/*` do WuzAPI (whatsmeow) e gravação do desfecho na mensagem.
 *
 * O envelope real é {code, data: {Details, Id, Timestamp}, success}, com `data` minúsculo
 * (`Respond()` em handlers.go de asternic/wuzapi). O Id devolvido é o que nós mandamos no
 * payload; por isso ele serve de reserva quando a resposta não traz um.
 */
final class RespostaDeEnvioWuzapi
{
    /** @param mixed $json corpo decodificado da resposta 2xx */
    public static function id(mixed $json, string $idEnviado): string
    {
        foreach (['data.Id', 'Data.Id', 'Id'] as $caminho) {
            $id = data_get($json, $caminho);
            if (is_string($id) && $id !== '') {
                return $id;
            }
        }

        return $idEnviado;
    }

    /**
     * Marca como enviada a mensagem que o daemon aceitou.
     *
     * `provider_message_id` é único no banco inteiro. Se outra linha já tem o Id (o destino também
     * é canal do sistema e recebeu primeiro), grava com o prefixo do canal. Deixar a exceção subir
     * marcaria como falha, ou reenviaria pela fila, algo que o cliente já recebeu.
     */
    public static function gravarEnviada(Message $message, Channel $canal, string $id): void
    {
        foreach ([$id, RecebimentoNoCanal::idNoBanco($canal, $id), null] as $candidato) {
            try {
                $message->forceFill(['status' => Message::STATUS_SENT, 'provider_message_id' => $candidato])->save();

                return;
            } catch (UniqueConstraintViolationException) {
                Log::warning('[whatsapp.envio.provider_message_id_colisao]', [
                    'business_id' => $message->business_id,
                    'message_id' => $message->id,
                ]);
            }
        }
    }
}
