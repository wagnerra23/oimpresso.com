<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Modules\Whatsapp\Entities\Channel;
use Modules\Whatsapp\Services\Canais\NormalizadorMetaGraph;
use Modules\Whatsapp\Services\Canais\RecebimentoNoCanal;

/**
 * Instagram e Messenger chegam aqui (US-WA-335). A empresa é a do canal do endereço, nunca a do pedido.
 *
 * Chaves do canal (`config_json`): `verify_token`, `app_secret` e `conta_id` (a página ou conta no Meta).
 * Sem segredo, sem assinatura certa ou com a conta de outro dono, nada é gravado.
 */
class CanalSocialWebhookController extends Controller
{
    public function verificar(Request $r, string $channelUuid): Response|JsonResponse
    {
        $token = (string) ($this->canal($channelUuid)->config_json['verify_token'] ?? '');
        $mandou = $r->query('hub_verify_token');
        if ($token === '' || $r->query('hub_mode') !== 'subscribe' || ! is_string($mandou) || ! hash_equals($token, $mandou)) {
            return response()->json(['error' => 'verify_token_mismatch'], 403);
        }

        return response((string) $r->string('hub_challenge'), 200)->header('Content-Type', 'text/plain');
    }

    public function receber(Request $r, string $channelUuid, RecebimentoNoCanal $recebimento): JsonResponse
    {
        $canal = $this->canal($channelUuid);
        $segredo = (string) ($canal->config_json['app_secret'] ?? '');
        $conta = (string) ($canal->config_json['conta_id'] ?? '');
        $assinatura = (string) $r->header('X-Hub-Signature-256', '');
        if ($segredo === '' || $conta === '' || ! hash_equals('sha256='.hash_hmac('sha256', $r->getContent(), $segredo), $assinatura)) {
            return response()->json(['error' => 'invalid_signature'], 401);
        }

        $gravadas = 0;
        foreach (NormalizadorMetaGraph::normalizar($r->json()->all()) as $m) {
            $doCanal = $m['conta'] === $conta && ($m['objeto'] === 'instagram') === ($canal->type === Channel::TYPE_INSTAGRAM);
            $gravadas += $doCanal && $recebimento->receber($canal, $m['mensagem']) === 'gravada' ? 1 : 0;
        }

        return response()->json(['ok' => true, 'gravadas' => $gravadas]);
    }

    private function canal(string $uuid): Channel
    {
        // SUPERADMIN: webhook sem sessão; o endereço do canal diz de que empresa é (ADR 0093).
        return Channel::query()->withoutGlobalScopes()->where('channel_uuid', $uuid)
            ->whereIn('type', [Channel::TYPE_INSTAGRAM, Channel::TYPE_MESSENGER])->where('status', 'active')->firstOrFail();
    }
}
