<?php

declare(strict_types=1);

use App\Contracts\Jana\EncontraAoLado;
use App\Contracts\Jana\Ficha;
use App\Contracts\Jana\FichaAoLado;
use App\User;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Modules\Jana\Services\Ai\RegistrosCitados;
use Modules\Jana\Services\Modulos\EncontrarAoLado;

uses(Tests\TestCase::class);

/**
 * Pedir no chat abre a tela do registro ao lado (UC-JUNICA-31): o módulo dono acha, a ficha confere
 * de novo, e só o pedido de UM registro abre sozinho. Empresas fictícias 98 e 99 (ADR 0358). Sem banco.
 */

/** Ficha de mentira: ids 1..9 na empresa 98, com a permissão; o 7 a pessoa não abre. */
final class AbFichaDeTeste implements FichaAoLado
{
    public function tipo(): string
    {
        return 'ab_teste';
    }

    public function ficha(Authorizable $usuario, int $businessId, int $id): ?Ficha
    {
        if ($businessId !== 98 || $id < 1 || $id > 9 || $id === 7 || ! $usuario->can('ab.ver')) {
            return null;
        }

        return new Ficha('Teste › Abrir', "Registro {$id}", [], "/ab/{$id}", 'Abrir');
    }
}

/** Achador de mentira: "um" acha o 3; "dois" acha 4 e 5; "sete" acha só o 7; "muitos" acha 1..9. */
final class AbAchadorDeTeste implements EncontraAoLado
{
    public function tipo(): string
    {
        return 'ab_teste';
    }

    public function comoPedir(): string
    {
        return 'ab_teste: registro de teste';
    }

    public function encontrar(Authorizable $usuario, int $businessId, string $pedido, int $limite): array
    {
        $ids = match ($pedido) {
            'um' => [3],
            'dois' => [5, 4],
            'sete' => [7],
            'muitos' => [9, 8, 7, 6, 5, 4, 3, 2, 1],
            default => [],
        };

        return array_slice($ids, 0, $limite);
    }
}

beforeEach(function () {
    $this->app->tag([AbFichaDeTeste::class], FichaAoLado::TAG);
    $this->app->tag([AbAchadorDeTeste::class], EncontraAoLado::TAG);
});

function abUsuario(string ...$pode): User
{
    $u = new class extends User
    {
        /** @var list<string> */
        public array $pode = [];

        public function can($abilities, $arguments = [])
        {
            return in_array($abilities, $this->pode, true);
        }
    };
    $u->forceFill(['id' => 10, 'business_id' => 98]);
    $u->pode = $pode;

    return $u;
}

it('UC-JUNICA-31: um pedido que casa com um registro devolve só ele, com o título da ficha', function () {
    expect(app(EncontrarAoLado::class)->procurar(abUsuario('ab.ver'), 98, 'ab_teste', '  um  '))
        ->toBe([['tipo' => 'ab_teste', 'id' => 3, 'titulo' => 'Registro 3']]);
});

it('UC-JUNICA-31: vários devolvem a lista curta, sem o que a pessoa não abre', function () {
    $lista = app(EncontrarAoLado::class)->procurar(abUsuario('ab.ver'), 98, 'ab_teste', 'muitos');

    expect(array_column($lista, 'id'))->toBe([9, 8, 6, 5, 4])
        ->and($lista)->toHaveCount(EncontrarAoLado::LISTA_CURTA);
});

it('UC-JUNICA-31 [T0]: outra empresa, sem permissão, tipo desconhecido ou pedido vazio não acham nada', function () {
    $procurar = app(EncontrarAoLado::class);

    expect($procurar->procurar(abUsuario('ab.ver'), 99, 'ab_teste', 'um'))->toBe([])
        ->and($procurar->procurar(abUsuario(), 98, 'ab_teste', 'um'))->toBe([])
        ->and($procurar->procurar(abUsuario('ab.ver'), 98, 'ab_teste', 'sete'))->toBe([])
        ->and($procurar->procurar(abUsuario('ab.ver'), 98, 'tipo_que_nao_existe', 'um'))->toBe([])
        ->and($procurar->procurar(abUsuario('ab.ver'), 98, 'ab_teste', '   '))->toBe([])
        ->and($procurar->procurar(abUsuario('ab.ver'), 0, 'ab_teste', 'um'))->toBe([]);
});

it('UC-JUNICA-31: o resultado com `abrir` vira o registro que abre sozinho; o formato estranho não', function () {
    $json = fn ($v) => json_encode($v, JSON_THROW_ON_ERROR);

    expect(RegistrosCitados::doResultado('AbrirAoLadoTool', $json(['ok' => true, 'abrir' => ['tipo' => 'os_grafica', 'id' => 4]])))
        ->toBe([['tipo' => 'os_grafica', 'id' => 4, 'abrir' => true]])
        // Vários: só botões, nada abre sozinho.
        ->and(RegistrosCitados::doResultado('AbrirAoLadoTool', $json(['ok' => true, 'registros' => [['tipo' => 'os_grafica', 'id' => 4], ['tipo' => 'os_grafica', 'id' => 5]]])))
        ->toBe([['tipo' => 'os_grafica', 'id' => 4], ['tipo' => 'os_grafica', 'id' => 5]])
        ->and(RegistrosCitados::doResultado('AbrirAoLadoTool', $json(['abrir' => ['tipo' => 'OS', 'id' => 4]])))->toBe([])
        ->and(RegistrosCitados::doResultado('AbrirAoLadoTool', $json(['abrir' => ['tipo' => 'os_grafica', 'id' => '4']])))->toBe([])
        ->and(RegistrosCitados::doResultado('AbrirAoLadoTool', $json(['abrir' => ['tipo' => 'os_grafica', 'id' => 0]])))->toBe([]);
});

it('UC-JUNICA-31 [T0]: a conferência mantém o pedido de abrir na frente, e o registro que a pessoa não abre some', function () {
    $conferir = app(RegistrosCitados::class);
    $citados = [
        ['tipo' => 'ab_teste', 'id' => 1],
        ['tipo' => 'ab_teste', 'id' => 3],
        ['tipo' => 'ab_teste', 'id' => 3, 'abrir' => true],
    ];

    expect($conferir->conferir(abUsuario('ab.ver'), 98, $citados))->toBe([
        ['tipo' => 'ab_teste', 'id' => 3, 'rotulo' => 'Registro 3', 'valor' => null, 'destaque' => null, 'abrir' => true],
        ['tipo' => 'ab_teste', 'id' => 1, 'rotulo' => 'Registro 1', 'valor' => null, 'destaque' => null],
    ])
        ->and($conferir->conferir(abUsuario('ab.ver'), 99, $citados))->toBe([])
        ->and($conferir->conferir(abUsuario('ab.ver'), 98, [['tipo' => 'ab_teste', 'id' => 7, 'abrir' => true]]))->toBe([]);
});
