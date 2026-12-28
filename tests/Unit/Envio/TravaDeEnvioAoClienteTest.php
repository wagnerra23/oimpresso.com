<?php

declare(strict_types=1);

use App\Services\Envio\TravaDeEnvioAoCliente;
use Illuminate\Support\Facades\Log;

/**
 * Trava do envio automático a cliente (config/envio_cliente.php · [W] 2026-12-23: "Não envie nada para
 * cliente ainda. Só teste para nossos números", "Inclui os antigos", "Com as exceções").
 *
 * Âncora: a ordem do [W]. Números e e-mails fictícios: os nossos ficam só no ambiente do servidor.
 */
uses(Tests\TestCase::class);

function travaLigada(array $permitidos = []): TravaDeEnvioAoCliente
{
    config(['envio_cliente.trava_ligada' => true, 'envio_cliente.destinos_permitidos' => $permitidos]);

    return app(TravaDeEnvioAoCliente::class);
}

it('nasce ligada e com a lista vazia: sem nada no ambiente, nenhum aviso automático sai', function () {
    // O phpunit.xml desliga a trava para os testes antigos; o padrão de produção é o do arquivo.
    $fonte = (string) file_get_contents(config_path('envio_cliente.php'));

    expect($fonte)->toContain("env('ENVIO_CLIENTE_TRAVA', true)")
        ->toContain("env('ENVIO_CLIENTE_DESTINOS_PERMITIDOS', '')");
    // Repositório público: nenhum número de telefone nem e-mail escrito no arquivo.
    expect(preg_match('/\d{8,}|[\w.]+@[\w.]+/', $fonte))->toBe(0);
});

it('ligada e com a lista vazia, barra WhatsApp, SMS e e-mail', function (?string $destino) {
    expect(travaLigada()->permite($destino, 'teste'))->toBeFalse();
})->with([['+5548911112222'], ['(48) 91111-2222'], ['cliente@example.test'], [''], [null], ['   ']]);

it('ligada, número de fora da lista é barrado e o da lista passa em qualquer escrita', function () {
    $trava = travaLigada(['5548911112222', 'nosso@example.test']);

    foreach (['+5548911112222', '48911112222', '(48) 9 1111-2222', '554811112222', '048911112222'] as $nosso) {
        // Sem o nono dígito só vale para celular; 1111-2222 sem o 9 é fixo e não é o mesmo número.
        expect($trava->permite($nosso, 'teste'))->toBe($nosso !== '554811112222', $nosso);
    }
    expect($trava->permite('Nosso@Example.test', 'teste'))->toBeTrue()
        ->and($trava->permite('+5548911112223', 'teste'))->toBeFalse()
        ->and($trava->permite('11112222', 'teste'))->toBeFalse()
        ->and($trava->permite('outro@example.test', 'teste'))->toBeFalse();
});

it('celular antigo, sem o nono dígito, é o mesmo número da lista', function () {
    expect(travaLigada(['5548988887777'])->permite('554888887777', 'teste'))->toBeTrue();
});

it('dois destinos no mesmo campo só saem se os dois estiverem na lista', function () {
    $trava = travaLigada(['48911112222', '48933334444']);

    expect($trava->permite('48911112222,48933334444', 'teste'))->toBeTrue()
        ->and($trava->permite('48911112222, 48955556666', 'teste'))->toBeFalse();
});

it('campanha sai inteira ou não sai', function () {
    $trava = travaLigada(['48911112222']);

    expect($trava->permiteTodos(['48911112222'], 'teste'))->toBeTrue()
        ->and($trava->permiteTodos(['48911112222', '48955556666'], 'teste'))->toBeFalse();
});

it('desligada, nada muda: todo destino passa', function () {
    config(['envio_cliente.trava_ligada' => false, 'envio_cliente.destinos_permitidos' => []]);

    expect(app(TravaDeEnvioAoCliente::class)->permite('+5548911112222', 'teste'))->toBeTrue();
});

it('fora da trava vale só dentro do envio, mesmo quando ele falha', function () {
    $trava = travaLigada();

    expect($trava->foraDaTrava(fn () => app(TravaDeEnvioAoCliente::class)->permite('48911112222', 'teste')))->toBeTrue()
        ->and($trava->permite('48911112222', 'teste'))->toBeFalse();

    try {
        $trava->foraDaTrava(fn () => throw new RuntimeException('falhou'));
    } catch (RuntimeException) {
        // segue: o que importa é a trava voltar
    }
    expect($trava->permite('48911112222', 'teste'))->toBeFalse();
});

it('o barrado fica no log com a origem e a empresa, sem o número nem o e-mail', function () {
    Log::spy();

    travaLigada()->permite('+5548911112222', 'whatsapp.notificador.billing', 98);

    Log::shouldHaveReceived('info')->once()->withArgs(fn (string $m, array $ctx) => $ctx === ['origem' => 'whatsapp.notificador.billing', 'business_id' => 98]
        && ! str_contains($m.json_encode($ctx), '1111'));
});
