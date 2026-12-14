<?php

declare(strict_types=1);

use App\Contracts\Jana\Ajuste;
use App\Contracts\Jana\ModuloConectado;
use App\Utils\ModuleUtil;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Jana\Services\Modulos\ModulosConectados;
use Modules\Manufacturing\Services\Jana\FabricacaoNaJana;

uses(Tests\TestCase::class);

/**
 * O padrão de conexão dos módulos com a Jana (ADR 0501 · RUNBOOK-conectar-modulo), com a Fabricação,
 * a primeira conectada. Empresas fictícias 98 e 99 (ADR 0358).
 */

/**
 * Módulos ligados que ainda não se conectaram. Esta lista SÓ DIMINUI: ao conectar um módulo, tire-o
 * daqui. Módulo novo nasce conectado e não entra nela.
 */
const JANA_FALTA_CONECTAR = [
    'Arquivos', 'AssetManagement', 'Associacoes', 'Auditoria', 'Captacao', 'Clinica', 'Cms', 'Compras',
    'ComunicacaoVisual', 'Connector', 'ConsultaOs', 'Crm', 'DiagnosticoFibro', 'Direitos', 'EducacaoFisica',
    'Essentials', 'Financeiro', 'Fiscal', 'Fisio', 'Forja', 'Governance', 'Juridico', 'KB', 'LinhaCuidado',
    'Marketplaces', 'Medicina', 'NFSe', 'NfeBrasil', 'NucleoPaciente', 'Nutricao', 'Officeimpresso',
    'OficinaAuto', 'PaymentGateway', 'Ponto', 'Producao', 'ProductCatalogue', 'Psicologia', 'RecurringBilling',
    'Repair', 'ServicoSocial', 'Spreadsheet', 'Superadmin', 'TerapiaOcupacional', 'Vestuario', 'VozDoCliente',
    'Whatsapp', 'Woocommerce',
];

/** Usuário só com as permissões dadas. */
function mcjUsuario(string ...$pode): Authorizable
{
    return new class($pode) implements Authorizable
    {
        public function __construct(private array $pode) {}

        public function can($abilities, $arguments = [])
        {
            return in_array($abilities, $this->pode, true);
        }
    };
}

beforeEach(function () {
    if (config('database.default') !== 'sqlite') {
        $this->markTestSkipped('Cria tabelas sintéticas: só no sqlite em memória.');
    }
});

function mcjMontar(): void
{
    Schema::dropIfExists('business');
    Schema::dropIfExists('activity_log');
    Schema::create('business', function ($t) {
        $t->increments('id');
        $t->text('manufacturing_settings')->nullable();
        $t->timestamps();
    });
    Schema::create('activity_log', function ($t) {
        $t->bigIncrements('id');
        foreach (['log_name', 'description', 'subject_type', 'causer_type', 'event', 'batch_uuid', 'causer_kind'] as $c) {
            $t->string($c)->nullable();
        }
        $t->unsignedBigInteger('subject_id')->nullable();
        $t->unsignedBigInteger('causer_id')->nullable();
        $t->unsignedInteger('business_id')->nullable();
        $t->text('properties')->nullable();
        $t->timestamps();
    });
    $antes = json_encode(['ref_no_prefix' => 'OP', 'disable_editing_ingredient_qty' => true, 'enable_updating_product_price' => false]);
    DB::table('business')->insert([['id' => 98, 'manufacturing_settings' => $antes], ['id' => 99, 'manufacturing_settings' => $antes]]);
    // O pacote da empresa 98 tem Fabricação; o da 99, não.
    app()->bind(ModuleUtil::class, fn () => new class extends ModuleUtil
    {
        public function hasThePermissionInSubscription($business_id, $permission, $callback_function = null)
        {
            return (int) $business_id === 98 && $permission === 'manufacturing_module';
        }
    });
}

function mcjGravado(int $empresa): array
{
    return (array) json_decode((string) DB::table('business')->where('id', $empresa)->value('manufacturing_settings'), true);
}

it('todo módulo ligado está conectado à Jana ou na lista do que falta', function () {
    $ligados = array_keys(array_filter((array) json_decode((string) file_get_contents(base_path('modules_statuses.json')), true)));
    $conectados = array_map(fn (ModuloConectado $m) => $m->modulo(), app(ModulosConectados::class)->todos());

    $soltos = array_values(array_diff($ligados, $conectados, JANA_FALTA_CONECTAR, ['Jana']));
    expect($soltos)->toBe([], 'Módulo sem conexão com a Jana. Siga memory/requisitos/Jana/RUNBOOK-conectar-modulo.md.');
    expect(array_values(array_intersect($conectados, JANA_FALTA_CONECTAR)))->toBe([], 'Já conectado: tire da lista do que falta.');
    expect(array_values(array_diff($conectados, $ligados)))->toBe([], 'modulo() precisa ser o nome da pasta em Modules/.');
});

it('a Jana mostra os ajustes da Fabricação com o valor gravado', function () {
    mcjMontar();
    $tela = app(ModulosConectados::class)->paraTela(mcjUsuario('manufacturing.access_production'), 98);
    $fabricacao = collect($tela)->firstWhere('modulo', 'Manufacturing');

    expect($fabricacao['nome'])->toBe('Fabricação')
        ->and(array_column($fabricacao['ajustes'], 'valor', 'chave'))->toBe([
            'ref_no_prefix' => 'OP', 'disable_editing_ingredient_qty' => true, 'enable_updating_product_price' => false,
        ]);
});

it('[T0] quem não pode configurar o módulo não vê nem muda', function (array $pode, int $empresa) {
    mcjMontar();
    $modulos = app(ModulosConectados::class);
    $usuario = mcjUsuario(...$pode);

    expect(collect($modulos->paraTela($usuario, $empresa))->firstWhere('modulo', 'Manufacturing'))->toBeNull()
        ->and(fn () => $modulos->salvar($usuario, $empresa, 'Manufacturing', 'ref_no_prefix', 'X', true))->toThrow(AuthorizationException::class)
        ->and(mcjGravado($empresa)['ref_no_prefix'])->toBe('OP');
})->with([
    'sem a permissão do módulo' => [['jana.access'], 98],
    'empresa sem o módulo no pacote' => [['manufacturing.access_production'], 99],
]);

it('[T0] salvar muda só aquele ajuste, só naquela empresa, e registra quem mudou o quê', function () {
    mcjMontar();
    app(ModulosConectados::class)->salvar(mcjUsuario('manufacturing.access_production'), 98, 'Manufacturing', 'ref_no_prefix', ' PROD ', false);

    expect(mcjGravado(98))->toEqual(['ref_no_prefix' => 'PROD', 'disable_editing_ingredient_qty' => true, 'enable_updating_product_price' => false])
        ->and(mcjGravado(99)['ref_no_prefix'])->toBe('OP');
    $registro = DB::table('activity_log')->where('log_name', 'jana.modulos')->sole();
    expect((int) $registro->business_id)->toBe(98)
        ->and(json_decode($registro->properties, true))->toMatchArray(['ajuste' => 'ref_no_prefix', 'de' => 'OP', 'para' => 'PROD']);
});

it('ajuste que mexe em preço só muda depois do sim', function () {
    mcjMontar();
    $modulos = app(ModulosConectados::class);
    $usuario = mcjUsuario('manufacturing.access_production');

    expect(fn () => $modulos->salvar($usuario, 98, 'Manufacturing', 'enable_updating_product_price', true, false))->toThrow(InvalidArgumentException::class)
        ->and(mcjGravado(98)['enable_updating_product_price'])->toBeFalse();
    $modulos->salvar($usuario, 98, 'Manufacturing', 'enable_updating_product_price', true, true);
    expect(mcjGravado(98)['enable_updating_product_price'])->toBeTrue();
});

it('ajuste que não existe é recusado e não vira campo novo', function () {
    mcjMontar();
    expect(fn () => app(ModulosConectados::class)->salvar(mcjUsuario('manufacturing.access_production'), 98, 'Manufacturing', 'inventado', '1', true))
        ->toThrow(AuthorizationException::class)
        ->and(mcjGravado(98))->not->toHaveKey('inventado');
});

it('módulo com defeito fica de fora e não derruba os outros', function () {
    mcjMontar();
    $quebrado = new class implements ModuloConectado
    {
        public function modulo(): string { return 'Quebrado'; }
        public function nome(): string { return 'Quebrado'; }
        public function podeConfigurar(Authorizable $usuario, int $businessId): bool { return true; }
        public function ajustes(int $businessId): array { throw new RuntimeException('defeito'); }
        public function salvar(int $businessId, string $chave, bool|int|string $valor): void {}
        public function telaCompleta(): ?string { return null; }
    };
    app()->instance('jana.teste.quebrado', $quebrado);
    app()->tag(['jana.teste.quebrado'], ModuloConectado::TAG);

    expect(array_column(app(ModulosConectados::class)->paraTela(mcjUsuario('manufacturing.access_production'), 98), 'modulo'))
        ->toContain('Manufacturing')->not->toContain('Quebrado');
});

it('o valor é conferido pelo tipo do ajuste', function (Ajuste $ajuste, mixed $entra, mixed $esperado) {
    if ($esperado === 'recusa') {
        expect(fn () => $ajuste->conferir($entra))->toThrow(InvalidArgumentException::class);
    } else {
        expect($ajuste->conferir($entra))->toBe($esperado);
    }
})->with([
    'liga: "0" desliga' => [fn () => Ajuste::liga('a', 'A', true), '0', false],
    'liga: lixo' => [fn () => Ajuste::liga('a', 'A', true), 'talvez', 'recusa'],
    'número no limite' => [fn () => Ajuste::numero('a', 'A', 1, 1, 30), '30', 30],
    'número fora' => [fn () => Ajuste::numero('a', 'A', 1, 1, 30), '31', 'recusa'],
    'número quebrado' => [fn () => Ajuste::numero('a', 'A', 1, 1, 30), '2.5', 'recusa'],
    'texto vazio chega nulo' => [fn () => Ajuste::texto('a', 'A', 'x', 5), null, ''],
    'texto comprido' => [fn () => Ajuste::texto('a', 'A', 'x', 5), 'abcdef', 'recusa'],
    'texto em lista' => [fn () => Ajuste::texto('a', 'A', 'x', 5), ['x'], 'recusa'],
    'escolha da lista' => [fn () => Ajuste::escolha('a', 'A', 'x', ['x' => 'X', 'y' => 'Y']), 'y', 'y'],
    'escolha de fora' => [fn () => Ajuste::escolha('a', 'A', 'x', ['x' => 'X']), 'z', 'recusa'],
]);

it('a conexão da Fabricação usa a etiqueta do contrato, e a rota fica no grupo protegido da Jana', function () {
    expect(app(ModulosConectados::class)->todos())->toContainOnlyInstancesOf(ModuloConectado::class)
        ->and(collect(app(ModulosConectados::class)->todos())->contains(fn ($m) => $m instanceof FabricacaoNaJana))->toBeTrue();
    $rota = app('router')->getRoutes()->getByName('jana.modulos.ajustes.salvar');
    expect($rota->methods())->toBe(['POST'])->and($rota->gatherMiddleware())->toContain('auth', 'SetSessionData', 'can:jana.access');
});
