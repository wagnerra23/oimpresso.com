<?php

declare(strict_types=1);

use Modules\Jana\Services\Ai\OpenAiDirectDriver;

uses(Tests\TestCase::class);

/**
 * OpenAiDirectDriver (fallback legado do AiAdapter) — parâmetros por família de modelo.
 *
 * O padrão da Jana é gpt-6-luna desde 2026-12-14 (PR #12399). Medido em prod 2026-12-15:
 * gpt-6-luna + temperature -> HTTP 400 `unsupported_value`; o modelo também exige
 * `max_completion_tokens` no lugar de `max_tokens`. Em prod o adapter resolvido é o
 * LaravelAiSdkDriver; este driver só entra se `copiloto.ai_adapter=openai_direct`.
 */
it('gpt-6-luna recebe max_completion_tokens e nenhuma temperatura', function () {
    $p = OpenAiDirectDriver::parametrosDoModelo('gpt-6-luna', 2000);

    expect($p)->toBe(['model' => 'gpt-6-luna', 'max_completion_tokens' => 2000]);
});

it('família gpt-4 segue com max_tokens e temperatura da config', function () {
    config(['copiloto.openai.temperature' => 0.3]);

    $p = OpenAiDirectDriver::parametrosDoModelo('gpt-4o-mini', 4000);

    expect($p)->toBe(['model' => 'gpt-4o-mini', 'max_tokens' => 4000, 'temperature' => 0.3]);
});

it('nenhuma chamada do driver monta temperatura ou max_tokens fora do helper', function () {
    // As 4 chamadas (briefing, sugestões, chat, stream) passam por parametrosDoModelo.
    // Uma chave literal a mais no arquivo é a volta do HTTP 400 no gpt-6-luna.
    $fonte = file_get_contents((new ReflectionClass(OpenAiDirectDriver::class))->getFileName());

    expect(substr_count($fonte, "'temperature'"))->toBe(1);
    expect(substr_count($fonte, "'max_tokens'"))->toBe(1);
    expect(substr_count($fonte, '...self::parametrosDoModelo('))->toBe(4);
});
