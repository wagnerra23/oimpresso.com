<?php

declare(strict_types=1);

use App\Exceptions\PurchaseSellMismatch;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Modules\Connector\Http\Controllers\Api\ApiController;

uses(Tests\TestCase::class);

/**
 * Auditoria do Connector, lote 4 (A9): a API não devolve mensagem crua de exceção interna.
 *
 * Contrato: falha interna → texto genérico + código que casa com o log; regra de negócio
 * → a mensagem chega intacta (o app precisa dela, ex.: trava da consignação em SellController).
 * Não usa banco: a QueryException é montada à mão, então roda em qualquer lane.
 */
const EXC_SEGREDO = 'valor-que-nao-pode-sair-981';

function excResposta(mixed $e, string $metodo = 'otherExceptions'): array
{
    $r = (new ApiController())->{$metodo}($e);

    return [$r->getStatusCode(), $r->getData(true)['error']['message']];
}

function excQuery(): QueryException
{
    $pdo = new PDOException("SQLSTATE[23000]: Duplicate entry '".EXC_SEGREDO."' for key 'contacts_tax'");

    return new QueryException('mysql', 'insert into `contacts` (`tax_number`) values (?)', [EXC_SEGREDO], $pdo);
}

it('erro de banco não vaza SQL nem valor, e o código da resposta está no log', function () {
    Log::spy();
    $e = excQuery();
    expect($e->getMessage())->toContain(EXC_SEGREDO); // controle: a mensagem crua tem o valor

    [$status, $msg] = excResposta($e);

    expect($status)->toBe(400);
    expect($msg)->not->toContain(EXC_SEGREDO);
    expect($msg)->not->toContain('contacts');
    expect(preg_match('/código ([A-Z0-9]{10}) /u', $msg, $m))->toBe(1);

    Log::shouldHaveReceived('error')->once()->withArgs(function ($evento, $ctx) use ($m) {
        return $evento === 'connector.api.falha_interna'
            && $ctx['codigo'] === $m[1]
            && $ctx['classe'] === QueryException::class
            && str_contains($ctx['sql'], 'insert into `contacts`')
            && ! str_contains(json_encode($ctx), EXC_SEGREDO);
    });
});

it('exceção de biblioteca ou de tipo também sai genérica, e o log não leva CPF', function () {
    Log::spy();

    [, $msg] = excResposta(new RuntimeException('falhou para 111.444.777-35 em /home/x/y.php')); // pii-allowlist (CPF de teste)

    expect($msg)->toStartWith('Erro interno');
    expect($msg)->not->toContain('/home/x');
    Log::shouldHaveReceived('error')->once()->withArgs(
        fn ($evento, $ctx) => ! str_contains($ctx['mensagem'], '111.444.777-35') // pii-allowlist (CPF de teste)
    );
});

it('exceção genérica que embrulha outra não é tratada como regra de negócio', function () {
    [, $msg] = excResposta(new Exception(EXC_SEGREDO, 0, excQuery()));

    expect($msg)->not->toContain(EXC_SEGREDO);
});

it('mensagem de negócio chega intacta ao app e não vira log de falha', function (Closure $entrada, string $esperado) {
    Log::spy();

    [$status, $msg] = excResposta($entrada());

    expect($status)->toBe(400);
    expect($msg)->toBe($esperado);
    Log::shouldNotHaveReceived('error');
})->with([
    'texto do controller (trava da consignação)' => [fn () => 'Esta venda é de um acerto de consignação.', 'Esta venda é de um acerto de consignação.'],
    'throw à mão no SellController' => [fn () => new Exception('No products added'), 'No products added'],
    'exceção de domínio' => [fn () => new PurchaseSellMismatch('Estoque insuficiente do item'), 'Estoque insuficiente do item'],
]);

it('registro inexistente responde sem expor a classe do model nem o id', function () {
    $e = (new ModelNotFoundException())->setModel('App\Transaction', [98123]);

    expect(excResposta($e, 'modelNotFoundExceptionResult'))->toBe([404, 'Registro não encontrado.']);
    expect(excResposta($e))->toBe([400, 'Registro não encontrado.']);
});
