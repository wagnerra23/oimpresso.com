<?php

declare(strict_types=1);

use App\User;
use App\Utils\ModuleUtil;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Jana\Services\Modulos\FichasAoLado;

uses(Tests\TestCase::class);

/**
 * O orçamento da gráfica ao lado da conversa da Jana (ADR 0501 · UC-JUNICA-30). Passa pela etiqueta,
 * como a rota `/ia/unica/ficha/{tipo}/{id}`. Empresas fictícias 98 e 99 (ADR 0358).
 */
const OGL_TABELAS = [
    'contacts' => ['business_id', 'name'],
    'comvis_orcamentos' => ['business_id', 'numero', 'contato_id', 'status', 'total', 'data_emissao', 'data_validade', 'data_prazo', 'deleted_at'],
    'comvis_orcamento_itens' => ['business_id', 'orcamento_id', 'descricao', 'area_m2', 'ordem'],
];

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'sqlite') {
        $this->markTestSkipped('Cria tabelas sintéticas: só no sqlite em memória.');
    }
    session()->flush();
    foreach (OGL_TABELAS as $tabela => $colunas) {
        Schema::dropIfExists($tabela);
        Schema::create($tabela, function ($t) use ($colunas) {
            $t->increments('id');
            foreach ($colunas as $c) {
                str_ends_with($c, '_id') || $c === 'ordem' ? $t->unsignedInteger($c)->nullable() : $t->string($c)->nullable();
            }
        });
    }
    $this->pacotes = ['comunicacao_visual_module'];
    $this->partialMock(ModuleUtil::class, fn ($m) => $m->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($b, $modulo) => in_array($modulo, $this->pacotes, true)));

    DB::table('contacts')->insert([['id' => 5, 'business_id' => 98, 'name' => 'Cliente Fictício'], ['id' => 6, 'business_id' => 99, 'name' => 'Cliente da 99']]);
    $orc = ['business_id' => 98, 'contato_id' => 5, 'status' => 'enviado', 'total' => '1234.50', 'data_emissao' => '2026-12-10',
        'data_validade' => '2026-12-25', 'data_prazo' => null, 'deleted_at' => null];
    DB::table('comvis_orcamentos')->insert([
        ['id' => 1, 'numero' => 'ORC-2026-00012', 'data_prazo' => '2026-12-20'] + $orc,
        ['id' => 2, 'numero' => 'ORC-2026-00013', 'business_id' => 99, 'contato_id' => 6] + $orc,
        ['id' => 3, 'numero' => 'ORC-2026-00014', 'deleted_at' => '2026-12-11 10:00:00'] + $orc,
        // Cliente de outra empresa ligado por engano: o nome não vaza.
        ['id' => 4, 'numero' => 'ORC-2026-00015', 'contato_id' => 6, 'status' => 'rascunho'] + $orc,
    ]);
    DB::table('comvis_orcamento_itens')->insert([
        ['business_id' => 98, 'orcamento_id' => 1, 'descricao' => 'Lona fachada', 'area_m2' => '6.000', 'ordem' => 1],
        ['business_id' => 98, 'orcamento_id' => 1, 'descricao' => 'Adesivo vitrine', 'area_m2' => '1.500', 'ordem' => 2],
        // Item de outra empresa com o mesmo orcamento_id: não entra na conta.
        ['business_id' => 99, 'orcamento_id' => 1, 'descricao' => 'Item da 99', 'area_m2' => '100', 'ordem' => 3],
    ]);
});

afterEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        foreach (array_keys(OGL_TABELAS) as $t) {
            Schema::dropIfExists($t);
        }
    }
});

/** Usuário 10 da empresa 98, só com as permissões dadas. */
function oglUsuario(string ...$pode): User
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

function oglAbrir(int $id, User $u, int $empresa = 98): ?array
{
    return app(FichasAoLado::class)->abrir($u, $empresa, 'orcamento_grafica', $id)?->paraTela();
}

it('UC-JUNICA-30: o orçamento da gráfica mostra cliente, itens, m², valor, datas, prazo e situação, com link para reabrir', function () {
    $f = oglAbrir(1, oglUsuario('comvis.orcamento.view'));

    expect($f['titulo'])->toBe('Orçamento 2026-00012')
        ->and($f['caminho'])->toBe('Comunicação visual › Orçamentos')
        ->and($f['href'])->toBe('/comunicacao-visual?orcamento=1')
        ->and(array_column($f['campos'], 'valor', 'chave'))->toBe([
            'cliente' => 'Cliente Fictício', 'item' => 'Lona fachada e mais 1 item', 'area' => '7,50 m²', 'valor' => 'R$ 1.234,50',
            'data' => '10/12/2026', 'validade' => '25/12/2026', 'prazo' => '20/12/2026', 'situacao' => 'Enviado ao cliente',
        ]);
});

it('UC-JUNICA-30: quem cria orçamento também abre; o superadmin também', function () {
    expect(oglAbrir(1, oglUsuario('comvis.orcamento.create')))->not->toBeNull()
        ->and(oglAbrir(1, oglUsuario('superadmin')))->not->toBeNull();
});

it('UC-JUNICA-30 [T0]: outra empresa, apagado, sem permissão de orçamento ou sem o pacote dão a mesma resposta', function () {
    $u = oglUsuario('comvis.orcamento.view');

    expect(oglAbrir(2, $u))->toBeNull()
        ->and(oglAbrir(1, $u, 99))->toBeNull()
        ->and(oglAbrir(3, $u))->toBeNull()
        ->and(oglAbrir(999, $u))->toBeNull()
        // Quem só vê OS não vê orçamento (mesma regra de reabrir na Comunicação visual).
        ->and(oglAbrir(1, oglUsuario('comvis.os.view')))->toBeNull()
        ->and(oglAbrir(1, oglUsuario()))->toBeNull();

    $this->pacotes = [];
    expect(oglAbrir(1, $u))->toBeNull();
});

it('UC-JUNICA-30 [T0]: cliente de outra empresa ligado ao orçamento não aparece', function () {
    $campos = array_column(oglAbrir(4, oglUsuario('comvis.orcamento.view'))['campos'], 'valor', 'chave');

    expect($campos)->not->toHaveKey('cliente')
        ->and(implode(' ', $campos))->not->toContain('Cliente da 99')
        ->and($campos['situacao'])->toBe('Rascunho');
});
