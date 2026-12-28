<?php

declare(strict_types=1);
// A mensagem do servidor leva um id, para a tela não repetir o mesmo aviso a cada filtro (par de tests/js/flash-toast.test.ts).

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;

/** O `flash` que uma resposta levaria com esta sessão. */
function flashDe(array $sessao): array
{
    $pedido = Request::create('/qualquer');
    $guardado = new Store('teste', new ArraySessionHandler(10));
    foreach ($sessao as $chave => $valor) {
        $guardado->put($chave, $valor);
    }
    $pedido->setLaravelSession($guardado);

    return array_map(fn ($v) => $v instanceof Closure ? $v() : $v, app(HandleInertiaRequests::class)->share($pedido)['flash']);
}

it('toda mensagem sai com id, e cada resposta com o seu', function (array $sessao, string $tipo) {
    $uma = flashDe($sessao);
    $outra = flashDe($sessao);

    expect($uma[$tipo])->toBe('Baixa registrada')
        ->and($uma['id'])->toBeString()->not->toBe('')
        ->and($outra['id'])->not->toBe($uma['id']);
})->with([
    'certo do núcleo' => [['status' => ['success' => 1, 'msg' => 'Baixa registrada']], 'success'],
    'erro do núcleo' => [['status' => ['success' => 0, 'msg' => 'Baixa registrada']], 'error'],
    'certo solto' => [['success' => 'Baixa registrada'], 'success'],
    'erro solto' => [['error' => 'Baixa registrada'], 'error'],
    'informação' => [['info' => 'Baixa registrada'], 'info'],
    'atenção' => [['warning' => 'Baixa registrada'], 'warning'],
]);

it('sem mensagem não há id, e o id de quem gravou vale', function () {
    expect(flashDe([])['id'])->toBeNull()
        ->and(flashDe(['status' => ['success' => 1, 'msg' => 'Gravou', 'id' => 'meu-id']])['id'])->toBe('meu-id');
});
