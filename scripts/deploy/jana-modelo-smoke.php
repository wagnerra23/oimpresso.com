<?php

/**
 * Smoke do modelo da Jana em produção — SÓ LEITURA, não grava nada no banco.
 *
 * Roda pelo workflow jana-modelo-smoke.yml depois do deploy. Imprime um JSON com:
 *  - as linhas do .env cujo NOME fixa modelo (nome de modelo não é segredo; chave e token não saem);
 *  - os modelos que a config carregada resolve (chat, sugestão, chat_model, default do laravel/ai);
 *  - uma chamada mínima de chat e uma de sugestão no modelo resolvido: qual modelo respondeu, ou o erro.
 * Não usa empresa nenhuma: a chamada não lê dado de cliente (o business_id é só 98 no rótulo).
 */

$base = dirname(__DIR__, 2);
require $base . '/vendor/autoload.php';
$app = require $base . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$saida = ['_meta' => ['schema' => 'jana-modelo-smoke/v1', 'business_id_rotulo' => 98]];

// 1. Variáveis do .env que fixam modelo — só nome=valor de linhas com MODEL no nome.
$env = [];
foreach (@file($base . '/.env', FILE_IGNORE_NEW_LINES) ?: [] as $linha) {
    if (preg_match('/^\s*([A-Z0-9_]*MODEL[A-Z0-9_]*|AI_OPENAI_TEXT_[A-Z]+|COPILOTO_AI_ADAPTER)\s*=\s*(.*)$/', $linha, $m)) {
        $env[$m[1]] = trim($m[2], " \"'");
    }
}
ksort($env);
$saida['env_que_fixa_modelo'] = $env;

// 2. O que a config carregada resolve (pega também config:cache).
$saida['config_resolvida'] = [
    'config_em_cache'        => $app->configurationIsCached(),
    'copiloto.ai_adapter'    => config('copiloto.ai_adapter'),
    'openai.model_chat'      => config('copiloto.openai.model_chat'),
    'openai.model_suggestions' => config('copiloto.openai.model_suggestions'),
    'chat_model (agente)'    => config('copiloto.chat_model'),
    'ai.openai.text.default' => config('ai.providers.openai.models.text.default'),
    'pricing_default_model'  => config('copiloto.ai.pricing_default_model'),
    'dry_run'                => (bool) config('copiloto.dry_run'),
];

// 3. Uma chamada de chat e uma de sugestão pelo mesmo caminho da Jana em produção: o adapter
// canônico é o LaravelAiSdkDriver (laravel/ai). O chat usa copiloto.chat_model ou, vazio, o
// default do provedor; o SugestoesMetasAgent não fixa modelo e usa o default do provedor.
$saida['adapter'] = get_class(app(Modules\Jana\Contracts\AiAdapter::class));
$chamar = function (?string $modelo, string $pergunta): array {
    try {
        $agente = new Laravel\Ai\AnonymousAgent(instructions: 'Você é a Jana. Responda em português, curto.', messages: [], tools: []);
        $r = $modelo ? $agente->prompt($pergunta, provider: 'openai', model: $modelo) : $agente->prompt($pergunta, provider: 'openai');

        return ['pedido' => $modelo ?: '(default do provedor)', 'ok' => true,
            'respondeu' => $r->meta->model ?? null,
            'texto' => mb_substr(trim((string) $r), 0, 120)];
    } catch (Throwable $e) {
        $status = method_exists($e, 'getStatusCode') ? $e->getStatusCode() : (method_exists($e, 'getCode') ? $e->getCode() : null);

        return ['pedido' => $modelo ?: '(default do provedor)', 'ok' => false, 'erro_classe' => get_class($e),
            'status' => $status, 'erro' => mb_substr($e->getMessage(), 0, 300)];
    }
};
$saida['chat'] = $chamar(config('copiloto.chat_model') ?: null, 'Responda só: OK');
$saida['sugestao'] = $chamar(null, 'Sugira em uma frase curta uma meta de vendas mensal para uma loja pequena.');

echo json_encode($saida, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), "\n";
