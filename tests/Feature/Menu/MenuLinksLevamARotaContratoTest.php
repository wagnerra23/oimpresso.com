<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Nwidart\Modules\Facades\Module;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

// O TestCase já vem do tests/Pest.php (->in('Feature')); repetir aqui aborta a lane.
uses(DatabaseTransactions::class);

/**
 * Todo link que o menu entrega leva a uma rota que existe.
 *
 * Origem: #10285 (2026-11-03). A varredura das 230 entradas do menu em produção achou
 * "Novo título" do Financeiro apontando para `/financeiro/lancamentos/create`, rota que
 * não existe (404). O conserto trocou o link e não deixou teste — e o link é texto solto
 * num DataController, então o próximo erro igual também passaria verde no CI. Levantamento
 * de 2026-12-18: dos 15 erros que chegaram a produção no trimestre, este era um dos dois
 * consertos sem teste.
 *
 * Como mede: monta o menu de VERDADE (a requisição passa pelo `AdminSidebarMenu`, que chama o
 * `modifyAdminMenu` de cada módulo instalado) e lê o `shell.menu` que o React recebe — mesmo
 * caminho do `Modules/Financeiro/Tests/Feature/MenuPermissaoContratoTest`. Para o menu vir
 * inteiro, o usuário é Admin do tenant 98 e está em `administrator_usernames` (passa pelo
 * pacote da assinatura), e todo módulo presente é marcado como instalado.
 *
 * Cada `href` (entrada, filho, aba e botão principal) é casado contra o registro de rotas,
 * que é o oráculo — não a leitura do routes.php (§5 2026-07-29).
 *
 * O que NÃO pega: rota que existe e responde 500 ou 403 (os outros dois itens do #10285).
 * Isso exige abrir cada tela, e GET de rota legada pode escrever; fica para medir à parte.
 *
 * Tenant 98 (ADR 0358). ⚠️ Skip fora do MySQL: leia as assertions, não "0 failed" (LC-13).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Schema real do UltimatePOS (MySQL).');
    }
    $this->biz = $this->seededTenant();

    // Todo módulo presente no repo conta como instalado: o menu de módulo não instalado nem
    // é montado, e o teste leria uma lista menor do que a de produção.
    foreach (array_keys(Module::all()) as $nome) {
        $chave = strtolower($nome).'_version';
        if (empty(\App\System::getProperty($chave))) {
            DB::table('system')->insert(['key' => $chave, 'value' => 'teste']);
        }
    }
});

/** Usuário que vê o menu inteiro: Admin da empresa e administrador da plataforma. */
function menuLinksEntrar(object $test): void
{
    $user = \App\User::factory()->create(['business_id' => $test->biz->id]);
    $papel = Role::firstOrCreate(
        ['name' => 'Admin#'.$test->biz->id, 'business_id' => $test->biz->id, 'guard_name' => 'web'],
        ['is_default' => 0],
    );
    $user->assignRole($papel);
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    config(['constants.administrator_usernames' => $user->username]);

    session(['user.business_id' => $test->biz->id, 'user.id' => $user->id, 'business.id' => $test->biz->id,
        'business' => ['id' => $test->biz->id, 'name' => 'Teste', 'currency_symbol' => 'R$']]);
    $test->actingAs(\App\User::findOrFail($user->id));
}

/**
 * Todos os links internos do menu, com a origem de cada um para a mensagem de erro.
 *
 * @return array<string, string> caminho => onde apareceu
 */
function menuLinksColetar(object $test): array
{
    $resposta = $test->get('/financeiro/configuracoes/contador');
    $resposta->assertOk();

    $host = parse_url((string) config('app.url'), PHP_URL_HOST);
    $links = [];
    $anotar = function (mixed $href, string $onde) use (&$links, $host): void {
        $href = trim((string) $href);
        if ($href === '' || $href === '#' || str_starts_with($href, 'javascript:') || str_starts_with($href, 'mailto:')) {
            return;
        }
        $partes = parse_url($href);
        // Link para fora do app (documentação, site do parceiro) não é rota nossa.
        if (isset($partes['host']) && $partes['host'] !== $host && $partes['host'] !== 'localhost') {
            return;
        }
        $caminho = '/'.ltrim((string) ($partes['path'] ?? '/'), '/');
        $links[$caminho] ??= $onde;
    };

    $varrer = function (array $itens, string $pai) use (&$varrer, $anotar): void {
        foreach ($itens as $item) {
            $rotulo = $pai.(string) ($item['label'] ?? '?');
            $anotar($item['href'] ?? '', $rotulo);
            $anotar(data_get($item, 'primary.href', ''), $rotulo.' › botão principal');
            foreach ((array) ($item['ghosts'] ?? []) as $aba) {
                $anotar($aba['href'] ?? '', $rotulo.' › aba '.($aba['label'] ?? '?'));
            }
            $varrer((array) ($item['children'] ?? []), $rotulo.' › ');
        }
    };
    $varrer((array) data_get($resposta->viewData('page'), 'props.shell.menu', []), '');

    return $links;
}

it('todo link do menu (entrada, filho, aba e botão principal) casa com uma rota GET registrada', function () {
    menuLinksEntrar($this);
    $links = menuLinksColetar($this);

    // Controle contra verde por menu vazio: o menu de produção tem mais de 200 entradas
    // (varredura do #10285). Se o setup não montar os módulos, este número cai e o teste avisa.
    expect(count($links))->toBeGreaterThan(100);

    $quebrados = [];
    foreach ($links as $caminho => $onde) {
        try {
            Route::getRoutes()->match(Request::create($caminho, 'GET'));
        } catch (NotFoundHttpException) {
            $quebrados[] = "404  {$caminho}  ({$onde})";
        } catch (MethodNotAllowedHttpException) {
            $quebrados[] = "405  {$caminho}  ({$onde})";
        }
    }

    expect($quebrados)->toBe([], "Links do menu sem rota GET:\n".implode("\n", $quebrados));
});

it('controle positivo: o link que o #10285 consertou está no menu e casa com a rota da tela nova', function () {
    menuLinksEntrar($this);
    $links = menuLinksColetar($this);

    expect($links)->toHaveKey('/financeiro/unificado/novo')
        ->and($links)->not->toHaveKey('/financeiro/lancamentos/create');
});
