<?php

declare(strict_types=1);

use App\Services\Acesso\ModelosDeFuncao;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Laravel\Passport\Passport;
use Spatie\Permission\Models\Permission;
use Tests\Support\EmpresaVizinha;
use Tests\Support\EstoqueFixture;

uses(DatabaseTransactions::class);

/**
 * O que uma pessoa sem nenhum papel PODE gravar: só registro de uso e o que é dela.
 * Rota nova que grava sem conferir permissão deixa este teste vermelho: confira a permissão no controller,
 * não some a rota aqui.
 */
const TABELAS_DE_REGISTRO = ['sessions', 'cache', 'activity_log', 'oauth_access_tokens', 'users', 'licenca_log', 'error_groups', 'notifications', 'voz_sinais', 'acesso_aparelhos', 'acesso_uso', 'acesso_entradas'];
const SO_O_QUE_E_DA_PESSOA = [ // o comando filtra pelo dono (created_by, user_id, comment_by)
    'DELETE essentials/todo/{todo}',
    'DELETE essentials/todo/delete-comment/{id}',
    'DELETE essentials/reminder/{reminder}',
];

it('quem não tem permissão de gravar não muda dinheiro, estoque nem cadastro da própria empresa', function (array $permissoes) {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Precisa do banco MySQL da lane.');
    }
    config(['logging.default' => 'null', 'app.debug' => false]);
    Http::preventStrayRequests();
    Mail::fake();
    if (! file_exists(storage_path('oauth-public.key'))) {
        Artisan::call('passport:keys', ['--force' => true]);
    }
    $empresa = new EmpresaVizinha;
    expect($empresa->semear())->toBeGreaterThan(300);
    $id = EmpresaVizinha::ID;
    $pessoa = User::factory()->create(['business_id' => EmpresaVizinha::EMPRESA, 'user_type' => 'user', 'allow_login' => 1]);
    foreach ($permissoes as $p) {
        $pessoa->givePermissionTo(Permission::findOrCreate($p, 'web'));
    }

    $escritas = [];
    DB::listen(function ($q) use (&$escritas) {
        if (preg_match('/^\s*(?:insert(?: ignore)? into|update|delete from|replace into)\s+`?(\w+)`?/i', $q->sql, $m)) {
            $escritas[$m[1]] = true;
        }
    });
    $base = DB::transactionLevel();
    $abertas = [];
    $corpo = array_fill_keys(['id', 'location_id', 'contact_id', 'customer_id', 'supplier_id', 'variation_id', 'product_id', 'transaction_id', 'user_id',
        'account_id', 'payment_id', 'category_id', 'brand_id', 'titulo_id', 'venda_id', 'cliente_id', 'produto_id', 'conta_bancaria_id', 'res_waiter_id'], $id)
        + ['name' => 'x', 'amount' => '1', 'quantity' => '1', 'ids' => [$id], 'status' => 'final', 'type' => 'sell', 'method' => 'cash', 'motivo' => 'motivo com mais de quinze letras'];

    foreach (app('router')->getRoutes()->getRoutes() as $rota) {
        $mw = array_filter($rota->gatherMiddleware(), 'is_string');
        if (in_array('GET', $rota->methods(), true) || ! preg_grep('/^auth(:|$)/', $mw) || preg_match('#logout|install|^_|telescope|horizon|^oauth/|check_product_sku|get-expense-sub-categories|check-contacts-id|check_ref_number|check-location-id#', $rota->uri())) {
            continue;
        }
        app('auth')->forgetGuards();
        app('session')->driver()->flush();
        preg_grep('/^auth:api/', $mw) ? Passport::actingAs($pessoa, ['*']) : $this->actingAs($pessoa, 'web');
        $escritas = [];
        DB::beginTransaction();
        ob_start();
        $r = $this->call($rota->methods()[0], '/'.preg_replace('/\{\w+(?::\w+)?\??\}/', (string) $id, $rota->uri()), $corpo, [], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        ob_end_clean();
        $mexidas = array_diff(array_keys($escritas), TABELAS_DE_REGISTRO);
        while (DB::transactionLevel() > $base) {
            DB::rollBack();
        }
        if (DB::transactionLevel() < $base || DB::table('transactions')->where('id', $id)->doesntExist()) {
            while (DB::transactionLevel() < $base) {
                DB::beginTransaction();
            }
            $empresa->semear();
        }
        if ($mexidas !== [] && ! in_array($rota->methods()[0].' '.$rota->uri(), SO_O_QUE_E_DA_PESSOA, true)) {
            $abertas[] = $r->getStatusCode().' '.$rota->methods()[0].' '.$rota->uri().' => '.implode(',', $mexidas);
        }
    }
    expect($abertas)->toBe([]);
})->with([
    'sem nenhuma permissão' => [[]],
    'modelo só de consulta' => fn () => collect(ModelosDeFuncao::todos())->firstWhere('chave', 'contador')['permissoes'],
]);
