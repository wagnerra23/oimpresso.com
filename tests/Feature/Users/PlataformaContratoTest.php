<?php
// @covers-us US-USER-001
// @covers-us US-SUPER-001

declare(strict_types=1);

use App\Http\Middleware\SemDetalheTecnico;
use App\Jobs\RunBackupJob;
use App\Listeners\AvisaFalhaDaCopia;
use App\Notifications\AvisoDaLojaNotification;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Spatie\Backup\Events\BackupHasFailed;
use Spatie\Backup\Tasks\Backup\DbDumperFactory;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\TokenPassport;

/**
 * Plataforma: cópia de segurança, mensagem de erro, sessão parada, cadastro de empresa uma vez só,
 * consultas da tela inicial e a API para quem integra. Empresa de teste 98 x 99 (ADR 0358).
 */

uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasColumn('users', 'is_cmmsn_agnt') || ! Schema::hasTable('acesso_regras')) {
        $this->markTestSkipped('Schema MySQL com as tabelas de acesso ausente — rode com DB_CONNECTION=mysql.');
    }
    Cache::flush();
    Notification::fake();
    $this->seededTenant();
    DB::table('business')->where('id', 98)->update(['is_active' => 1]);
    $papel = Role::firstOrCreate(['name' => 'Admin#98', 'guard_name' => 'web'], ['business_id' => 98]);
    $this->admin = User::findOrFail(User::factory()->create(['business_id' => 98, 'status' => 'active', 'allow_login' => 1, 'user_type' => 'user',
        'email' => 'pla'.uniqid().'@exemplo.test', 'username' => 'pla'.uniqid(), 'password' => Hash::make('Senha-atual-1')])->id);
    $this->admin->assignRole($papel);
    $this->admin = User::findOrFail($this->admin->id);
    config(['constants.administrator_usernames' => $this->admin->username]);
    $this->withoutVite();
});

/** Zip com um banco dentro, no formato que a rotina de cópia grava. */
function plaCopia(string $sql): string
{
    $arquivo = tempnam(sys_get_temp_dir(), 'copia').'.zip';
    $z = new ZipArchive;
    $z->open($arquivo, ZipArchive::CREATE);
    $z->addFromString('db-dumps/mysql-teste.sql', $sql);
    $z->close();

    return $arquivo;
}

function plaBanco(array $menos = [], bool $inteiro = true): string
{
    $sql = '';
    foreach (DB::getSchemaBuilder()->getTables(DB::getDatabaseName()) as $t) {
        if (! in_array($t['name'], $menos, true)) {
            $sql .= "CREATE TABLE `{$t['name']}` (`id` int);\nINSERT INTO `{$t['name']}` VALUES (1);\n";
        }
    }

    return $sql.($inteiro ? "/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;\n" : '');
}

it('a conferência da cópia passa com o banco inteiro e avisa a equipe quando falta algo', function () {
    config(['backup.backup.password' => null]);
    $this->artisan('backup:ensaiar', ['--arquivo' => plaCopia(plaBanco())])->assertSuccessful();
    Notification::assertNothingSent();

    $this->artisan('backup:ensaiar', ['--arquivo' => plaCopia(plaBanco(['transactions']))])->assertFailed();
    $this->artisan('backup:ensaiar', ['--arquivo' => plaCopia(plaBanco(inteiro: false))])->assertFailed();
    $this->artisan('backup:ensaiar', ['--arquivo' => plaCopia(plaBanco()), '--conexao' => 'mysql'])->assertFailed();
    Notification::assertSentTo($this->admin, AvisoDaLojaNotification::class, 1);
});

/** O banco copiado com o mesmo comando da cópia da madrugada. */
function plaCopiaDeVerdade(): string
{
    $sql = tempnam(sys_get_temp_dir(), 'banco').'.sql';
    $conexao = (string) config('backup.backup.source.databases')[0];
    // O teste roda dentro de uma transação: sem isto a cópia esperaria por ela para travar as tabelas.
    config(["database.connections.{$conexao}.dump.use_single_transaction" => true]);
    DbDumperFactory::createFromConnection($conexao)->dumpToFile($sql);

    return $sql;
}

it('a conferência aceita a cópia feita pelo próprio sistema e recusa a mesma cópia cortada', function () {
    config(['backup.backup.password' => null]);
    $sql = (string) file_get_contents(plaCopiaDeVerdade());

    $this->artisan('backup:ensaiar', ['--arquivo' => plaCopia($sql)])->assertSuccessful();
    Notification::assertNothingSent();

    $semOFim = substr(rtrim($sql), 0, (int) strrpos(rtrim($sql), "\n"));
    foreach ([$semOFim, substr($sql, 0, intdiv(strlen($sql) * 9, 10))] as $cortada) {
        $this->artisan('backup:ensaiar', ['--arquivo' => plaCopia($cortada)])
            ->expectsOutputToContain('está cortado')->assertFailed();
    }
    Notification::assertSentTo($this->admin, AvisoDaLojaNotification::class, 1);
});

it('a conferência reconhece o fim da cópia feita pelo MariaDB', function () {
    config(['backup.backup.password' => null]);
    $sql = plaBanco(inteiro: false)."/*M!100616 SET NOTE_VERBOSITY=@OLD_NOTE_VERBOSITY */;\n";
    $this->artisan('backup:ensaiar', ['--arquivo' => plaCopia($sql)])->assertSuccessful();
});

it('cópia que falha avisa a equipe no mesmo dia, uma vez, e marca a tela', function () {
    foreach ([1, 2] as $_) {
        event(new BackupHasFailed(new Exception('disco cheio')));
    }
    Notification::assertSentTo($this->admin, AvisoDaLojaNotification::class, fn ($n) => str_contains($n->mensagem, 'falhou') && ! str_contains($n->mensagem, 'disco'));
    Notification::assertSentTimes(AvisoDaLojaNotification::class, 1);
    expect(Cache::get(RunBackupJob::CHAVE_FALHA))->not->toBeNull()->and(AvisaFalhaDaCopia::avisar('A cópia de segurança de hoje falhou.'))->toBe(0);
});

it('falha interna chega como mensagem simples, e a mensagem para a pessoa não muda', function (string $texto, bool $troca) {
    $r = (new SemDetalheTecnico)->handle(Request::create('/x', 'POST'), fn () => response()->json(['success' => 0, 'msg' => $texto, 'nota' => $texto]));
    expect($r->getData(true)['msg'])->toBe($troca ? __('messages.something_went_wrong') : $texto)->and($r->getData(true)['nota'])->toBe($texto);
})->with([
    'banco' => ['SQLSTATE[42S22]: Column not found: 1054 Unknown column', true],
    'arquivo e linha' => ['File:/var/www/app/X.phpLine:12Message:boom', true],
    'programa' => ['Attempt to read property "id" on null', true],
    'regra da empresa' => ['O valor passa do limite do cliente.', false],
    'nome de arquivo' => ['Envie o arquivo em PDF ou XML.', false],
]);

it('sessão parada além do prazo pede para entrar de novo', function () {
    config(['session.driver' => 'database', 'session.lifetime' => 30, 'session.table' => 'sessions']);
    if (! Schema::hasTable('sessions')) {
        config(['session.driver' => 'file', 'session.files' => sys_get_temp_dir()]);
    }
    app()->forgetInstance('session');
    app()->forgetInstance('session.store');
    $loja = app('session')->driver();
    $loja->start();
    $loja->put('quem', 'eu');
    $loja->save();
    $ler = function () use ($loja): mixed {
        $de_novo = app('session')->driver();
        $de_novo->setId($loja->getId());
        $de_novo->flush();
        $de_novo->start();

        return $de_novo->get('quem');
    };
    $this->travel(29)->minutes();
    expect($ler())->toBe('eu');
    $this->travel(2)->minutes();
    expect($ler())->toBeNull();
});

it('repetir o cadastro da empresa não cria a segunda', function () {
    // Funções que toda empresa nova ganha: o banco de teste nem sempre traz as permissões do Caixa.
    foreach (['sell.view', 'sell.create', 'sell.update', 'sell.delete', 'access_all_locations', 'view_cash_register', 'close_cash_register'] as $p) {
        \Spatie\Permission\Models\Permission::findOrCreate($p, 'web');
    }
    config(['constants.allow_registration' => true]);
    $usuario = 'uma'.uniqid();
    $corpo = ['name' => 'Empresa '.$usuario, 'currency_id' => DB::table('currencies')->value('id'), 'country' => 'Brasil', 'state' => 'SC', 'city' => 'Tubarão',
        'zip_code' => '88700000', 'landmark' => 'Centro', 'time_zone' => 'America/Sao_Paulo', 'surname' => '', 'first_name' => 'Dono', 'last_name' => '', 'email' => $usuario.'@exemplo.test',
        'username' => $usuario, 'password' => 'Senha-nova-1', 'confirm_password' => 'Senha-nova-1', 'fy_start_month' => 1, 'accounting_method' => 'fifo', 'start_date' => '',
        'mobile' => '', 'alternate_number' => '', 'website' => '', 'tax_label_1' => '', 'tax_number_1' => '', 'tax_label_2' => '', 'tax_number_2' => ''];
    $this->post('/business/register', $corpo)->assertSessionHasNoErrors();
    $this->post('/business/register', $corpo)->assertSessionHasErrors('username');
    $ids = DB::table('business')->where('name', $corpo['name'])->pluck('id');
    expect($ids)->toHaveCount(1);
    foreach (['business_locations', 'invoice_schemes', 'invoice_layouts', 'units', 'contacts'] as $t) {
        expect(DB::table($t)->where('business_id', $ids[0])->count())->toBe(1, $t);
    }
    expect(User::where('business_id', $ids[0])->sole()->hasRole('Admin#'.$ids[0]))->toBeTrue();
});

it('a tela inicial não repete consulta por linha', function () {
    $this->actingAs($this->admin);
    session(['user.business_id' => 98, 'user.id' => $this->admin->id, 'business.id' => 98]);
    $medir = function (): int {
        $n = 0;
        DB::listen(function () use (&$n): void { $n++; });
        $this->get('/home')->assertOk();

        return $n;
    };
    $medir();
    $poucas = $medir();
    $contato = DB::table('contacts')->insertGetId(['business_id' => 98, 'type' => 'customer', 'name' => 'Cliente', 'mobile' => '1', 'contact_id' => 'P'.uniqid(), 'created_by' => $this->admin->id]);
    $loja = DB::table('business_locations')->where('business_id', 98)->value('id');
    foreach (range(1, 40) as $i) {
        DB::table('transactions')->insert(['business_id' => 98, 'location_id' => $loja, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'due', 'contact_id' => $contato,
            'invoice_no' => 'P'.$i.uniqid(), 'transaction_date' => now(), 'final_total' => 10, 'created_by' => $this->admin->id]);
    }
    // O contador soma os ouvintes de cada medição: compara o que entrou só nesta.
    expect($medir())->toBeLessThanOrEqual($poucas + 5);
});

it('UC-CONN-42 repetir a mesma gravação com a chave não duplica', function () {
    foreach (['customer.create'] as $p) {
        Permission::findOrCreate($p, 'web');
    }
    $token = TokenPassport::emitir($this->admin);
    $nome = 'Integrado '.uniqid();
    $gravar = function (array $mais = [], ?string $chave = 'pedido-0001') use ($token, $nome) {
        app('auth')->forgetGuards();

        return $this->postJson('/connector/api/contactapi', $mais + ['type' => 'customer', 'first_name' => $nome, 'mobile' => '48999990000'], array_filter(['Authorization' => 'Bearer '.$token, 'Idempotency-Key' => $chave]));
    };
    $primeira = $gravar()->assertSuccessful();
    $segunda = $gravar()->assertSuccessful()->assertHeader('Idempotency-Replayed', 'true');
    expect($segunda->json())->toEqual($primeira->json())->and(DB::table('contacts')->where('business_id', 98)->where('name', $nome)->count())->toBe(1);
    $gravar(['mobile' => '48999991111'])->assertStatus(409);
    $gravar(chave: 'x')->assertStatus(422);
    $gravar(chave: null)->assertSuccessful();
    expect(DB::table('contacts')->where('business_id', 98)->where('name', $nome)->count())->toBe(2);
});

it('UC-CONN-41 e UC-CONN-43 limite por empresa, e o uso de cada credencial', function () {
    config(['acesso.conector_por_minuto_empresa' => 60, 'connector.delphi_master_user_ids' => []]);
    $token = TokenPassport::emitir($this->admin);
    $chamar = function () use ($token) {
        app('auth')->forgetGuards();

        return $this->getJson('/connector/api/business-location', ['Authorization' => 'Bearer '.$token]);
    };
    $chamar()->assertOk();
    foreach (range(1, 60) as $_) {
        \Illuminate\Support\Facades\RateLimiter::hit(md5('connectorempresa:98'), 60);
    }
    config(['acesso.conector_por_minuto_empresa' => 0]);
    $chamar()->assertOk(); // nasce sem esse limite
    config(['acesso.conector_por_minuto_empresa' => 60]);
    expect($chamar()->assertStatus(429)->json('message'))->toContain('limite de chamadas');
    $cliente = DB::table('oauth_access_tokens')->where('user_id', $this->admin->id)->value('client_id');
    expect(DB::table('licenca_log')->where('client_id', (string) $cliente)->where('http_status', 200)->exists())->toBeTrue();
});

it('UC-SEGU-32 com a regra ligada, o menu não oferece tela que a pessoa não abre', function (array $permissoes) {
    app(App\Services\Acesso\RegrasDaEmpresa::class)->salvar(98, ['menu_segue_permissao' => true]);
    DB::table('system')->updateOrInsert(['key' => 'superadmin_version'], ['value' => '1']);
    DB::table('system')->updateOrInsert(['key' => 'essentials_version'], ['value' => '1']);
    DB::table('subscriptions')->where('business_id', 98)->delete();
    DB::table('subscriptions')->insert(['business_id' => 98, 'package_id' => 1, 'start_date' => now()->subMonth(), 'end_date' => now()->addMonth(), 'package_price' => 1, 'created_id' => 1, 'status' => 'approved',
        'package_details' => json_encode(['name' => 'P', 'user_count' => 0, 'location_count' => 0, 'product_count' => 0, 'invoice_count' => 0, 'essentials_module' => 1])]);
    foreach ($permissoes as $p) {
        Permission::findOrCreate($p, 'web');
    }
    $papel = Role::create(['name' => 'Menu'.uniqid().'#98', 'business_id' => 98, 'guard_name' => 'web'])->syncPermissions($permissoes);
    $pessoa = User::factory()->create(['business_id' => 98, 'status' => 'active', 'allow_login' => 1, 'user_type' => 'user', 'username' => 'm'.uniqid(), 'password' => Hash::make('Senha-atual-1')]);
    $pessoa->assignRole($papel);
    $this->actingAs(User::findOrFail($pessoa->id));
    session(['user.business_id' => 98, 'user.id' => $pessoa->id, 'business.id' => 98]);
    $menu = $this->get('/perfil', ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) (new App\Http\Middleware\HandleInertiaRequests)->version(request()), 'X-Requested-With' => 'XMLHttpRequest'])->json('props.shell.menu');
    $links = [];
    array_walk_recursive($menu, function ($x, $k) use (&$links): void {
        if ($k === 'href' && is_string($x) && ! str_contains($x, '#')) {
            $links[$x] = true;
        }
    });
    expect(count($links))->toBeGreaterThan(3);
    $fechadas = array_filter(array_keys($links), fn (string $l): bool => $this->get($l)->baseResponse->getStatusCode() === 403);
    expect(array_values($fechadas))->toBe([]);
})->with([
    'sem permissão' => [[]],
    'caixa' => [['sell.view', 'sell.create', 'view_cash_register', 'dashboard.data', 'customer.view', 'essentials.crud_own_leave']],
    'estoque' => [['product.view', 'product.create', 'stock_report.view', 'purchase.view']],
]);
