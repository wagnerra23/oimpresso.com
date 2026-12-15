<?php

declare(strict_types=1);

use App\Contracts\Jana\Ficha;
use App\Contracts\Jana\FichaAoLado;
use App\User;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Modules\Jana\Http\Controllers\ChatController;
use Modules\Jana\Http\Controllers\TelaUnicaController;
use Modules\Jana\Services\Ai\RegistrosCitados;

uses(Tests\TestCase::class);

/**
 * O registro de que a Jana fala abre ao lado (UC-JUNICA-24): os registros vêm do RESULTADO das
 * ferramentas do turno, nunca do texto da IA, e só saem os que a pessoa abre pela porta das fichas.
 * Empresas fictícias 98 e 99 (ADR 0358).
 */

/** Um módulo de mentira que mostra `rc_teste`: só o id 1, só na empresa 98, só com a permissão. */
final class RcFichaDeTeste implements FichaAoLado
{
    public function tipo(): string
    {
        return 'rc_teste';
    }

    public function ficha(Authorizable $usuario, int $businessId, int $id): ?Ficha
    {
        if ($businessId !== 98 || ! in_array($id, [1, 2, 3, 4, 5, 6, 7, 8, 9, 10], true) || ! $usuario->can('rc.ver')) {
            return null;
        }

        return new Ficha('Teste › Registros', "Registro {$id}", [], "/rc/{$id}", 'Abrir');
    }
}

beforeEach(function () {
    $this->app->tag([RcFichaDeTeste::class], FichaAoLado::TAG);
    config(['feature-flags.forced_on' => '']);
});

function rcUsuario(string ...$pode): User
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

function rcJson(mixed $v): string
{
    return json_encode($v, JSON_THROW_ON_ERROR);
}

it('UC-JUNICA-24: lê os registros do resultado de cada ferramenta conhecida e da chave `registros`', function () {
    expect(RegistrosCitados::doResultado('InadimplenciaTool', rcJson(['ok' => true, 'top_5_devedores' => [['id' => 5, 'name' => 'A', 'devido' => 10.0], ['id' => 6, 'name' => 'B']]])))
        ->toBe([['tipo' => 'cliente', 'id' => 5], ['tipo' => 'cliente', 'id' => 6]])
        ->and(RegistrosCitados::doResultado('OportunidadesTool', rcJson([
            'combo_candidatos' => [['contact_id' => 5, 'product_id' => 9]],
            'reativacao_candidatos' => [['contact_id' => 7]],
        ])))->toBe([['tipo' => 'cliente', 'id' => 5], ['tipo' => 'produto', 'id' => 9], ['tipo' => 'cliente', 'id' => 7]])
        ->and(RegistrosCitados::doResultado('ProdutoFiscalTool', rcJson([['id' => 3, 'nome' => 'Banner']])))
        ->toBe([['tipo' => 'produto', 'id' => 3]])
        ->and(RegistrosCitados::doResultado('QualquerTool', rcJson(['registros' => [['tipo' => 'orcamento_grafica', 'id' => 12], ['tipo' => 'os_grafica', 'id' => 4]]])))
        ->toBe([['tipo' => 'orcamento_grafica', 'id' => 12], ['tipo' => 'os_grafica', 'id' => 4]]);
});

it('UC-JUNICA-24: a resposta do motor cita título e OS, que viram registro para abrir ao lado', function () {
    $doMotor = rcJson(['resposta' => '...', 'atendida' => true, 'cartoes' => [3], 'registros' => [
        ['tipo' => 'cliente', 'id' => 5], ['tipo' => 'titulo', 'id' => 2231], ['tipo' => 'os_grafica', 'id' => 44], ['tipo' => 'op', 'id' => 9],
    ]]);
    expect(RegistrosCitados::doResultado('MotorPerguntarChatTool', $doMotor))->toBe([
        ['tipo' => 'cliente', 'id' => 5], ['tipo' => 'titulo', 'id' => 2231], ['tipo' => 'os_grafica', 'id' => 44], ['tipo' => 'op', 'id' => 9],
    ]);
});

it('UC-JUNICA-24: formato estranho, id que não é número e lista longa de produtos não viram registro', function () {
    $muitos = array_map(fn ($i) => ['id' => $i, 'nome' => "P{$i}"], range(1, 30));

    expect(RegistrosCitados::doResultado('InadimplenciaTool', 'não é json'))->toBe([])
        ->and(RegistrosCitados::doResultado('InadimplenciaTool', ['top_5_devedores' => [['id' => 5]]]))->toBe([])
        ->and(RegistrosCitados::doResultado('InadimplenciaTool', rcJson(['top_5_devedores' => [['id' => '5'], ['id' => -1], ['id' => 0], 'x']])))->toBe([])
        ->and(RegistrosCitados::doResultado('ProdutoFiscalTool', rcJson($muitos)))->toBe([])
        ->and(RegistrosCitados::doResultado('QualquerTool', rcJson(['registros' => [['tipo' => '../titulo', 'id' => 1], ['tipo' => 'Titulo', 'id' => 1], ['id' => 1]]])))->toBe([])
        // Ferramenta que não declara registros: nada, mesmo com ids no resultado.
        ->and(RegistrosCitados::doResultado('VendasPeriodoTool', rcJson(['id' => 5, 'contact_id' => 6])))->toBe([]);
});

it('UC-JUNICA-24 [T0]: só saem os que a pessoa abre agora; tipo desconhecido, id inexistente e outra empresa ficam de fora', function () {
    $citados = [
        ['tipo' => 'rc_teste', 'id' => 1],
        ['tipo' => 'rc_teste', 'id' => 1],
        ['tipo' => 'tipo_que_nao_existe', 'id' => 1],
        ['tipo' => 'rc_teste', 'id' => 999],
        ['tipo' => 'rc_teste', 'id' => 2],
    ];
    $conferir = app(RegistrosCitados::class);

    expect($conferir->conferir(rcUsuario('rc.ver'), 98, $citados))->toBe([
        ['tipo' => 'rc_teste', 'id' => 1, 'rotulo' => 'Registro 1', 'valor' => null, 'destaque' => null],
        ['tipo' => 'rc_teste', 'id' => 2, 'rotulo' => 'Registro 2', 'valor' => null, 'destaque' => null],
    ])
        ->and($conferir->conferir(rcUsuario('rc.ver'), 99, $citados))->toBe([])
        ->and($conferir->conferir(rcUsuario(), 98, $citados))->toBe([]);
});

it('UC-JUNICA-24: no máximo oito registros por resposta', function () {
    $citados = array_map(fn ($i) => ['tipo' => 'rc_teste', 'id' => $i], range(1, 10));

    expect(app(RegistrosCitados::class)->conferir(rcUsuario('rc.ver'), 98, $citados))->toHaveCount(RegistrosCitados::MAXIMO);
});

it('UC-JUNICA-24: chave desligada = o fim da resposta nem leva `ligadas`; ligada, leva os conferidos', function () {
    $ligadas = function (array $citados) {
        $c = (new ReflectionClass(ChatController::class))->newInstanceWithoutConstructor();
        $m = new ReflectionMethod(ChatController::class, 'ligadasDoTurno');

        return $m->invoke($c, rcUsuario('rc.ver'), 98, $citados);
    };
    $citados = [['tipo' => 'rc_teste', 'id' => 1]];

    expect(RegistrosCitados::ligada(98))->toBeFalse()
        ->and($ligadas($citados))->toBe([]);

    // Só a chave nova, sem a tela única (onde a ficha abre): continua desligada.
    config(['feature-flags.forced_on' => RegistrosCitados::CHAVE]);
    expect(RegistrosCitados::ligada(98))->toBeFalse()
        ->and($ligadas($citados))->toBe([]);

    config(['feature-flags.forced_on' => RegistrosCitados::CHAVE.','.TelaUnicaController::CHAVE]);
    expect(RegistrosCitados::ligada(98))->toBeTrue()
        ->and(RegistrosCitados::ligada(0))->toBeFalse()
        ->and($ligadas($citados))->toBe(['ligadas' => [['tipo' => 'rc_teste', 'id' => 1, 'rotulo' => 'Registro 1', 'valor' => null, 'destaque' => null]]])
        ->and($ligadas([]))->toBe(['ligadas' => []]);
});
