<?php

declare(strict_types=1);

/**
 * Faz UM pedido HTTP pela aplicação num processo PHP próprio, com conexão própria ao MySQL: é o segundo caixa dos
 * testes de concorrência (UC-VLOJ-25). Uso: php pedido_em_outro_processo.php '{"user":1,"uri":"/pos","body":{…}}'.
 * Responde uma linha JSON com o `status` da sessão. Só roda em ambiente de teste.
 */
use App\Business;
use App\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap(); // como o CreatesApplication dos testes
if (! $app->environment('testing')) {
    fwrite(STDERR, 'só em ambiente de teste');
    exit(1);
}

$pedido = json_decode((string) $argv[1], true, 512, JSON_THROW_ON_ERROR);
config($pedido['config'] ?? []); // o que o teste ligou só para ele, como uma tela nova
$user = User::findOrFail($pedido['user']);
$business = Business::findOrFail($user->business_id);
$business->date_format = 'd/m/Y';
$business->time_format = 24;
$app['auth']->guard()->setUser($user);
$app['session']->start();
$app['session']->put([
    'user' => ['id' => (int) $user->id, 'business_id' => (int) $user->business_id], 'business' => $business,
    'currency' => ['id' => (int) $business->currency_id, 'code' => 'BRL', 'symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ','],
]);

$resposta = $app->make(Kernel::class)->handle(Request::create($pedido['uri'], $pedido['metodo'] ?? 'POST', $pedido['body'], $pedido['cookies'] ?? [], [], $pedido['server'] ?? []));
echo "\n@@".json_encode(['http' => $resposta->getStatusCode(), 'status' => $app['session']->get('status'),
    'corpo' => isset($pedido['server']) ? json_decode((string) $resposta->getContent(), true) : null], JSON_UNESCAPED_UNICODE)."\n";
