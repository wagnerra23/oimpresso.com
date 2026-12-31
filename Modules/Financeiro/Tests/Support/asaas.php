<?php

declare(strict_types=1);

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\PaymentGateway\Jobs\ConferirCobrancaDoAvisoJob;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\Webhook\CobrancaWebhookResolver;

/** Asaas de mentira, que lembra o que foi pedido. `$t->asaas` guarda as cobranças, as negativações e o que ele responde. */
function rqAsaas(object $t): int
{
    $core = (int) DB::table('fin_contas_bancarias')->where('id', $t->conta)->value('account_id');
    PaymentGatewayCredential::query()->create(['business_id' => $t->biz, 'gateway_key' => 'asaas', 'ambiente' => 'sandbox', 'config_json' => ['api_key' => 'x'], 'conta_bancaria_id' => $core, 'ativo' => true]);
    $t->asaas = (object) ['pagamentos' => [], 'negativas' => [], 'some' => false, 'recusa' => null, 'pedidos' => [], 'fora' => false];
    Http::swap(new HttpFactory(app('events'))); // o do cenário responde a tudo, e viria antes
    Http::preventStrayRequests();
    Http::fake(['*asaas.com/*' => function (Request $r) use ($t) {
        $a = $t->asaas;
        $rota = Str::before(Str::after($r->url(), '/v3'), '?');
        $a->pedidos[] = $r->method().' '.$rota;
        parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);
        $tem = fn (string $como) => preg_match("#^{$como}$#", $r->method().' '.$rota, $a->m) === 1;
        $novo = null;
        if ($tem('POST /payments')) {
            $n = (int) ($r['installmentCount'] ?? 1);
            $total = (float) ($r['totalValue'] ?? $r['value']);
            $cada = floor($total * 100 / $n) / 100;
            foreach (range(1, $n) as $i) {
                $a->pagamentos[$id = 'pay_'.uniqid()] = ['id' => $id, 'status' => 'PENDING', 'value' => $i === $n ? round($total - $cada * ($n - 1), 2) : $cada, 'billingType' => $r['billingType'], 'customer' => $r['customer'] ?? null, 'externalReference' => $r['externalReference'],
                    'invoiceUrl' => "https://sandbox.asaas.com/i/{$id}", 'pedido' => $r->data()] + ($n > 1 ? ['installment' => $parcelamento ??= 'ins_'.uniqid(), 'installmentNumber' => $i] : []);
                $novo ??= $a->pagamentos[$id];
            }
        }
        if ($tem('POST /paymentDunnings') && $a->recusa === null) {
            $a->negativas[$id = 'dun_'.uniqid()] = $novo = ['id' => $id, 'status' => 'PENDING', 'pedido' => $r->data()];
        }
        if ($a->some && ($r->method() === 'POST' || $a->some === 'tudo')) {
            throw new ConnectionException('sem resposta'); // chegou lá, e a resposta não voltou
        }
        if ($r->method() === 'POST' && $a->recusa !== null) {
            return Http::response(['errors' => [['code' => 'x', 'description' => $a->recusa]]], 400);
        }

        // `fora`: 'conta' = a chave é de outra conta, e tudo parece não existir; 'cobranca' = a cobrança sumiu, e o cliente está lá.
        if ($a->fora === 'conta' || ($a->fora === 'cobranca' && ! $tem('GET /customers/(\w+)'))) {
            return Http::response(['errors' => [['code' => 'not_found']]], 404);
        }

        return match (true) {
            $novo !== null => Http::response($novo),
            // Já apagada no painel do Asaas, ou já paga: não se apaga.
            $tem('DELETE /(payments|installments)/(\w+)') && collect($a->pagamentos)->filter(fn ($p, $id) => ($a->m[1] === 'payments' ? $id : ($p['installment'] ?? null)) === $a->m[2])
                ->every(fn ($p) => ! empty($p['deleted']) || $p['status'] !== 'PENDING') => Http::response(['errors' => [['code' => 'invalid_action']]], 400),
            $tem('GET /customers/(\w+)') => Http::response(['id' => $a->m[1]]),
            $tem('DELETE /(payments|installments)/(\w+)') => tap(Http::response(['deleted' => true]), function () use ($a) {
                foreach ($a->pagamentos as $id => $p) {
                    if (($p[$a->m[1] === 'payments' ? 'id' : 'installment'] ?? null) === $a->m[2]) {
                        $a->pagamentos[$id]['deleted'] = true;
                    }
                }
            }),
            $tem('GET /customers') => Http::response(['data' => [['id' => 'cus_1']]]),
            $tem('GET /payments') => Http::response(['data' => array_values(array_filter($a->pagamentos, fn ($p) => $p['externalReference'] === $q['externalReference']))]),
            $tem('GET /payments/(\w+)') => Http::response($a->pagamentos[$a->m[1]]),
            $tem('GET /installments/(\w+)/payments') => Http::response(['data' => array_values(array_filter($a->pagamentos, fn ($p) => ($p['installment'] ?? null) === $a->m[1]))]),
            $tem('GET /paymentDunnings') => Http::response(['data' => array_values(array_filter($a->negativas, fn ($n) => $n['pedido']['payment'] === $q['payment']))]),
            $tem('GET /paymentDunnings/(\w+)') => Http::response($a->negativas[$a->m[1]]),
            $tem('POST /paymentDunnings/(\w+)/cancel') => Http::response(tap($a->negativas[$a->m[1]], fn () => $a->negativas[$a->m[1]]['status'] = 'CANCELLED')),
            default => Http::response(['deleted' => true]),
        };
    }, '127.0.0.1*' => Http::response('')]);

    return $core;
}

/** O Asaas avisa que uma cobrança dele mudou, e o sistema pergunta como ela está. */
function rqAvisoDoAsaas(object $t, string $pagamento, string $evento = 'PAYMENT_CONFIRMED'): ?int
{
    $payload = ['id' => uniqid('evt_'), 'event' => $evento, 'payment' => array_diff_key($t->asaas->pagamentos[$pagamento], ['pedido' => 1])];
    $cred = PaymentGatewayCredential::query()->where('business_id', $t->biz)->where('gateway_key', 'asaas')->firstOrFail();
    $c = app(CobrancaWebhookResolver::class)->resolve($t->biz, 'asaas', $payload, $cred);
    $id = (int) DB::table('gateway_webhook_events')->insertGetId(['business_id' => $t->biz, 'gateway_key' => 'asaas', 'evento' => $evento, 'gateway_event_id' => $payload['id'], 'cobranca_id' => $c?->id,
        'payload' => json_encode($payload), 'signature_valid' => true, 'created_at' => now(), 'updated_at' => now()]);
    app()->call([new ConferirCobrancaDoAvisoJob($t->biz, $id), 'handle']);

    return $c?->id;
}

function rqComentario(int $titulo): string
{
    return (string) DB::table('fin_titulo_comments')->where('titulo_id', $titulo)->orderByDesc('id')->value('body');
}
