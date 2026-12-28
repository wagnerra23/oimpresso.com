<?php

declare(strict_types=1);

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Laravel\Passport\Passport;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\Support\EmpresaVizinha;
use Tests\Support\EstoqueFixture;

/**
 * Toda rota com login, inclusive a que nascer amanhã, é chamada pelo dono da empresa 98 com os ids da empresa 2 (ADR 0093).
 * Passa quando nenhum dado da vizinha aparece na resposta e nenhuma linha dela muda. A rota nova entra sozinha: não há lista a manter.
 *
 * Limite: rota que recusa o pedido na validação não chega à consulta. O teste próprio da tela continua necessário.
 */
uses(DatabaseTransactions::class);

/** Rotas que encerram o processo do PHP (exit) ou que instalam módulo: não dá para chamar daqui. */
const ISOLAMENTO_FORA = '#logout|install|^_|telescope|horizon|^oauth/|check_product_sku|get-expense-sub-categories|check-contacts-id|check_ref_number|check-location-id|^taxonomies/\{taxonomy\}/edit$#';

const ISOLAMENTO_CHAVES = ['id', 'location_id', 'contact_id', 'customer_id', 'supplier_id', 'variation_id', 'product_id', 'transaction_id', 'user_id',
    'account_id', 'payment_id', 'category_id', 'brand_id', 'titulo_id', 'venda_id', 'cliente_id', 'produto_id', 'conta_bancaria_id', 'emissao_id',
    'cobranca_id', 'job_sheet_id', 'employee_id', 'row_id', 'price_group_id', 'product_variation_id'];

/** @return list<Route> */
function isolamentoRotas(bool $leitura): array
{
    return array_values(array_filter(app('router')->getRoutes()->getRoutes(), function (Route $r) use ($leitura) {
        $comLogin = array_filter($r->gatherMiddleware(), fn ($m) => is_string($m) && ($m === 'auth' || str_starts_with($m, 'auth:')));

        return in_array('GET', $r->methods(), true) === $leitura
            && (! $leitura || $r->parameterNames() !== [])
            && $comLogin !== [] && ! preg_match(ISOLAMENTO_FORA, $r->uri());
    }));
}

/** @return list<string> o que cada rota deixou passar */
function isolamentoAtacar(object $teste, EmpresaVizinha $vizinha, User $dono, bool $leitura): array
{
    $escritas = [];
    DB::listen(function ($q) use (&$escritas) {
        if (preg_match('/^\s*(?:insert(?: ignore)? into|update|delete from|replace into)\s+`?(\w+)`?/i', $q->sql, $m)) {
            $escritas[$m[1]] = true;
        }
    });
    // exit() dentro de uma tela mata a lane sem dizer onde: este aviso diz.
    static $chamando = null;
    register_shutdown_function(function () use (&$chamando) {
        if ($chamando !== null) {
            fwrite(STDERR, PHP_EOL."A rota {$chamando} encerrou o PHP com exit.".PHP_EOL);
        }
    });
    $antes = $falhas = [];
    $base = DB::transactionLevel();

    foreach (isolamentoRotas($leitura) as $rota) {
        $uri = preg_replace('/\{\w+(?::\w+)?\??\}/', (string) EmpresaVizinha::ID, $rota->uri());
        $corpo = array_fill_keys(ISOLAMENTO_CHAVES, EmpresaVizinha::ID) + ['name' => 'x', 'amount' => '1', 'quantity' => '1', 'ids' => [EmpresaVizinha::ID],
            'status' => 'final', 'type' => 'sell', 'method' => 'cash', 'motivo' => 'motivo com mais de quinze letras', 'length' => 25, 'draw' => 1];

        app('auth')->forgetGuards();
        app('session')->driver()->flush();
        array_filter($rota->gatherMiddleware(), fn ($m) => is_string($m) && str_starts_with($m, 'auth:api')) !== []
            ? Passport::actingAs($dono, ['*']) : $teste->actingAs($dono, 'web');

        $escritas = [];
        DB::beginTransaction();
        $metodo = $leitura ? 'GET' : $rota->methods()[0];
        $chamando = "{$metodo} {$rota->uri()}";
        ob_start();
        $resposta = $teste->call($metodo, '/'.$uri, $corpo, [], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        $chamando = null;
        $texto = $resposta->baseResponse instanceof StreamedResponse ? $resposta->streamedContent() : (string) $resposta->getContent();
        ob_end_clean();

        $quem = "{$metodo} {$rota->uri()}";
        $mexidas = array_diff(array_keys($escritas), ['sessions', 'cache', 'activity_log']);
        $agora = array_combine($mexidas, array_map($vizinha->digital(...), $mexidas));
        while (DB::transactionLevel() > $base) {
            DB::rollBack();
        }
        if (DB::transactionLevel() < $base || DB::table('transactions')->where('id', EmpresaVizinha::ID)->doesntExist()) {
            // A tela desfez também a transação do teste: refaz a base e segue.
            while (DB::transactionLevel() < $base) {
                DB::beginTransaction();
            }
            $vizinha->semear();
            $antes = [];
        }
        // Página de erro de desenvolvimento lista as consultas do próprio teste; em produção ela não existe.
        preg_match_all('/VIZ7x([a-z_]+)/', $resposta->getStatusCode() >= 500 ? '' : $texto, $m);
        $vazou = array_filter(array_unique($m[1]), fn ($t) => isset($vizinha->comEmpresa[$t]));
        if ($vazou !== []) {
            $falhas[] = "{$quem} mostra ".implode(', ', $vazou);
        }
        foreach ($mexidas as $t) {
            $antes[$t] ??= $vizinha->digital($t);
            if ($agora[$t] !== $antes[$t]) {
                $falhas[] = "{$quem} muda {$t}";
            }
        }
    }

    return $falhas;
}

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Precisa do banco MySQL da lane.');
    }
    config(['logging.default' => 'null', 'app.debug' => false]);
    Http::preventStrayRequests();
    Mail::fake();
    if (! file_exists(storage_path('oauth-public.key'))) {
        Artisan::call('passport:keys', ['--force' => true]);
    }
    $this->vizinha = new EmpresaVizinha;
    expect($this->vizinha->semear())->toBeGreaterThan(300);

    $this->dono = User::where('business_id', 98)->orderBy('id')->firstOrFail();
    $this->dono->assignRole(Role::firstOrCreate(['name' => 'Admin#98', 'business_id' => 98, 'guard_name' => 'web'], ['is_default' => 1]));
});

it('nenhuma tela mostra dado de outra empresa', function () {
    expect(count(isolamentoRotas(true)))->toBeGreaterThan(300);
    expect(isolamentoAtacar($this, $this->vizinha, $this->dono, true))->toBe([]);
});

it('nenhuma gravação muda linha de outra empresa', function () {
    expect(count(isolamentoRotas(false)))->toBeGreaterThan(500);
    expect(isolamentoAtacar($this, $this->vizinha, $this->dono, false))->toBe([]);
});
