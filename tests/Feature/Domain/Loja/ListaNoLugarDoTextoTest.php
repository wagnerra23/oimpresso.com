<?php

declare(strict_types=1);
// Cobre UC-VLOJ-606 e UC-VLOJ-607 (lista no lugar do texto, da data ou do código nos pedidos das telas da loja).

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Modules\Vestuario\Services\VestuarioSettingsResolver;
use Spatie\Permission\Models\Permission;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;

/**
 * Um pedido montado fora da tela (ou uma tela velha) manda `inicio[]=…` no lugar de `inicio=…`. O servidor recusa com 422;
 * erro 500 não diz nada a quem está no balcão e enche o registro de falhas. Nada é gravado.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    CaixaDaLoja::semRede();
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->loja = EstoqueFixture::locationId($this->biz, '-VLOJ-A');
    foreach (array_keys(RegrasDaLoja::REGRAS) as $chave) {
        app(RegrasDaLoja::class)->definir($this->biz, $chave, true);
    }
    app(VestuarioSettingsResolver::class)->forBusiness($this->biz)->set('remarcacao.enabled', true);
    $this->withoutMiddleware(ThrottleRequests::class);
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes(Permission::query()->where('guard_name', 'web')->pluck('name')
        ->merge(['discount.manage', 'discount.view', 'access_all_locations', 'view_purchase_price', 'purchase.create', 'essentials.access_sales_target', 'access_sell_return', 'close_cash_register',
            'manufacturing.access_production', 'estoque.contar', 'estoque.aprovar_contagem', 'vestuario.remarcacao.aplicar', 'customer.update'])->unique()->values()->all(), $empresa));
});

it('UC-VLOJ-606 · cupom e campanha com lista no lugar da data ou do código são recusados com 422, sem gravar', function () {
    $peca = CaixaDaLoja::peca($this->biz, ['P'], 80.0, [$this->loja => 5.0]);
    $rotas = [
        '/descontos/loja/cupons' => ['codigo' => 'LISTA10', 'tipo' => 'percentual', 'valor' => 10, 'valor_minimo' => 5, 'valido_de' => '2026-12-01T00:00', 'valido_ate' => '2026-12-31T00:00', 'limite_usos' => 3, 'acumula_promocao' => false],
        '/descontos/loja/campanhas' => ['nome' => 'Leve 3', 'leva' => 3, 'paga' => 2, 'inicio' => '2026-12-01T00:00', 'fim' => '2026-12-31T00:00', 'tipo' => 'peca', 'alvos' => [$peca->productId], 'location_id' => $this->loja],
    ];
    $antes = [DB::table('sell_coupons')->count(), DB::table('leve_pague_campanhas')->count()];
    foreach ($rotas as $rota => $certo) {
        foreach (array_keys($certo) as $campo) {
            $r = $this->postJson($rota, [$campo => [['x']]] + $certo);
            expect($r->status())->toBe(422, "{$rota} com lista em {$campo}");
        }
        $this->postJson($rota, ['id' => [1]] + $certo)->assertStatus(422);
    }
    expect([DB::table('sell_coupons')->count(), DB::table('leve_pague_campanhas')->count()])->toBe($antes);
    foreach ($rotas as $rota => $certo) {
        $this->postJson($rota, $certo)->assertOk();
    }
});

it('UC-VLOJ-607 · nenhuma rota das telas da loja quebra com lista no lugar de texto, data ou código', function () {
    $quebradas = [];
    $medidas = 0;
    $fora = [];
    foreach (Route::getRoutes()->getRoutes() as $rota) {
        [$classe, $metodo] = explode('@', $rota->getActionName()) + [1 => '__invoke'];
        if (! class_exists($classe) || ! preg_match(TELAS_DA_LOJA, $classe) || ! method_exists($classe, $metodo)) {
            continue;
        }
        $campos = camposDoPedido($classe);
        $uri = '/'.preg_replace('/\{[^}]+\}/', '1', $rota->uri());
        foreach ($rota->wheres as $nome => $padrao) {
            if (preg_match('/^\(?([a-z_-]+)\|/', (string) $padrao, $m)) {
                $uri = '/'.preg_replace('/\{[^}]+\}/', '1', str_replace('{'.$nome.'}', $m[1], $rota->uri()));
            }
        }
        foreach (array_diff($rota->methods(), ['HEAD']) as $verbo) {
            // Quatro pedidos por rota: texto em todos (a busca de verdade não pode quebrar); lista em todos; e, onde há regra que compara dois campos, lista em metade com data na outra, para um lado e para o outro.
            $lista = array_map(fn ($filhos) => $filhos === [] ? [['x']] : [array_fill_keys($filhos, ['x'])], $campos);
            $pares = array_filter(array_keys($campos), fn (int $i) => $i % 2 === 0, ARRAY_FILTER_USE_KEY);
            $texto = array_fill_keys(array_keys($campos), '2026-12-01');
            $pedidos = ['todos' => $lista, 'pares' => array_intersect_key($lista, array_flip($pares)) + $texto, 'ímpares' => array_diff_key($lista, array_flip($pares)) + $texto, 'texto' => $texto];
            if (! preg_match('/after|before|lt:|gt:/', (string) file_get_contents((string) (new ReflectionClass($classe))->getFileName()))) {
                unset($pedidos['pares'], $pedidos['ímpares']);
            }
            foreach ($pedidos as $qual => $corpo) {
                $r = $verbo === 'GET' ? $this->getJson($uri.'?'.http_build_query($corpo)) : $this->json($verbo, $uri, $corpo);
                $medidas++;
                if ($r->status() >= 500) {
                    $quebradas["{$verbo} {$uri}"][$qual] = mb_substr((string) $r->json('message'), 0, 90);
                } elseif (in_array($r->status(), [403, 404], true)) {
                    $fora["{$verbo} {$uri}"] = $r->status();
                }
            }
        }
    }
    // Rota que responde 403 ou 404 antes de ler o pedido não prova nada: as que quebravam têm de ter sido lidas.
    expect(array_intersect(['GET /descontos/loja/pecas', 'POST /descontos/loja/campanhas', 'POST /descontos/loja/cupons', 'POST /loja/packs', 'GET /loja/ia/pecas', 'GET /loja/mais-vendidas',
        'GET /loja/atendimento/clientes', 'GET /loja/previsao/pecas', 'GET /loja/comparar', 'POST /loja/campanhas/previa', 'GET /loja/fora-do-padrao', 'GET /loja/pedidos/clientes',
        'GET /loja/compra-da-funcionaria/clientes', 'GET /loja/faccao/pecas', 'GET /vestuario/remarcacao'], array_keys($fora)))->toBe([]);
    expect($quebradas)->toBe([])->and($medidas)->toBeGreaterThan(250);
});

const TELAS_DA_LOJA = '#^App\\\\Http\\\\Controllers\\\\(Loja\\\\|DescontosDaLoja|SellCupom|SaldoNasLojas|AutorizadosDaCliente|Condicional|Consignacao|ContagemDeEstoque|Sells\\\\Carne)'
    .'|^Modules\\\\(Compras\\\\Http\\\\Controllers\\\\(PrecoDaCompra|Qualidade|AlcadaDaCompra|EntradaXml)|Vestuario\\\\Http\\\\Controllers\\\\(CurvaCompra|Remarcacao))#';

/**
 * Os campos que o controller lê, tirados do próprio arquivo: `'nome' =>` das regras e `->input('nome')`. Campo novo entra sozinho.
 *
 * @return array<string, list<string>> campo => campos de cada linha, quando é uma lista de linhas
 */
function camposDoPedido(string $classe): array
{
    $fonte = (string) file_get_contents((string) (new ReflectionClass($classe))->getFileName());
    preg_match_all("/'([a-z_]+)(?:\.\*)?(?:\.([a-z_]+))?' ?=> ?(?:\[|\\$)|->(?:input|query|get|integer|boolean|string|date)\('([a-z_]+)'/", $fonte, $m, PREG_SET_ORDER);
    $campos = [];
    foreach ($m as $a) {
        $campo = $a[3] ?? $a[1];
        $campos[$campo] ??= [];
        if (($a[2] ?? '') !== '') {
            $campos[$campo][] = $a[2];
        }
    }

    return $campos;
}
