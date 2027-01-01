<?php
// @covers-us US-CRM-099

declare(strict_types=1);

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Modules\Superadmin\Entities\Subscription;
use Spatie\Permission\Models\Permission;

require_once __DIR__.'/../../../Crm/Tests/Feature/Vendas/_ajuda.php';
uses(Tests\TestCase::class, DatabaseTransactions::class);

/** Cadastro da empresa do cliente novo e carga de clientes por planilha. Só empresas criadas aqui e a 98. */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Precisa do MySQL.');
    }
    Http::fake();
    Notification::fake();
    // O provider liga o observador uma vez por processo; no segundo teste a aplicação é outra e ele não estaria lá.
    \App\Business::observe(\Modules\Superadmin\Observers\BusinessAutoSubscriptionObserver::class);
    vdEmpresas();
    $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
});

/** @param array<string, mixed> $x */
function enEmpresa(string $nome, array $x = []): ?int
{
    config(['constants.administrator_usernames' => 'vd_super_98']);
    foreach (['sell.view', 'sell.create', 'sell.update', 'sell.delete', 'access_all_locations', 'view_cash_register', 'close_cash_register'] as $p) {
        Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
    }
    $u = vdPessoa('super', ['superadmin']);
    test()->actingAs($u)->withSession(['user' => ['id' => $u->id, 'business_id' => 98]])->post('/superadmin/business', $x + ['name' => $nome, 'currency_id' => 1, 'first_name' => 'Dono', 'username' => 'dono'.$nome, 'email' => "dono{$nome}@teste.local", 'password' => 'segredo123', 'country' => 'Brasil', 'state' => 'SC',
        'city' => 'Tubarao', 'zip_code' => '88700', 'time_zone' => 'America/Sao_Paulo', 'accounting_method' => 'fifo', 'fy_start_month' => 1, 'tax_number_1' => $x['tax_number_1'] ?? (string) random_int(10000000000000, 99999999999999)]);

    return ($id = DB::table('business')->where('name', $nome)->value('id')) === null ? null : (int) $id;
}

function enPacote(int $diasDeTeste = 7): int
{
    $p = (int) DB::table('packages')->insertGetId(['name' => 'Plano fictício', 'description' => 'd', 'location_count' => 1, 'user_count' => 5, 'product_count' => 0, 'invoice_count' => 0, 'interval' => 'months', 'interval_count' => 1, 'trial_days' => $diasDeTeste, 'price' => 100, 'custom_permissions' => json_encode(['crm_module' => 1]), 'created_by' => 1,
        'is_active' => 1, 'is_private' => 0, 'is_one_time' => 0, 'enable_custom_link' => 0, 'custom_link' => '', 'custom_link_text' => '', 'sort_order' => 1, 'created_at' => now(), 'updated_at' => now()]);
    \App\System::where('key', 'default_saas_package_id')->delete();
    \App\System::addProperty('default_saas_package_id', $p);

    return $p;
}

it('UC-SANEG-25 · empresa criada com plano escolhido tem uma assinatura só, e a cobrança do fim do teste não vai atrás dela', function () {
    $p = enPacote();
    $b = enEmpresa('vdcomplano', ['package_id' => $p, 'paid_via' => 'offline', 'payment_transaction_id' => null]);
    expect(DB::table('subscriptions')->where('business_id', $b)->pluck('status')->all())->toBe(['approved']);
    // a que já existia em dobro também fica fora da cobrança
    DB::table('subscriptions')->insert(['business_id' => $b, 'package_id' => $p, 'status' => 'waiting', 'paid_via' => 'paymentgateway_pix_automatico', 'package_price' => 100, 'package_details' => '{}', 'created_id' => 1, 'start_date' => now()->subDays(8), 'end_date' => now()->subDay(), 'trial_end_date' => now()->subDay(), 'created_at' => now(), 'updated_at' => now()]);
    $this->artisan('paymentgateway:emit-trial-expired', ['--dry-run' => true]);
    expect(DB::table('cobrancas')->where('origem_type', 'subscription_license')->whereIn('origem_id', DB::table('subscriptions')->where('business_id', $b)->pluck('id'))->count())->toBe(0);
});

it('UC-SANEG-26 · o comando que conta assinaturas em dobro acha a empresa e não muda nada', function () {
    $p = enPacote();
    $b = enEmpresa('vdemdobro', ['package_id' => $p, 'paid_via' => 'offline', 'payment_transaction_id' => null]);
    $so = enEmpresa('vdsouma');
    DB::table('subscriptions')->insert(['business_id' => $b, 'package_id' => $p, 'status' => 'waiting', 'paid_via' => 'paymentgateway_pix_automatico', 'package_price' => 100, 'package_details' => '{}', 'created_id' => 1, 'trial_end_date' => now()->addDays(3), 'created_at' => now(), 'updated_at' => now()]);
    $antes = DB::table('subscriptions')->orderBy('id')->get()->toJson();
    \Illuminate\Support\Facades\Artisan::call('superadmin:assinaturas-em-dobro', ['--json' => true]);
    $r = json_decode(\Illuminate\Support\Facades\Artisan::output(), true);
    expect(array_column($r['lista'], 'empresa'))->toContain($b)->not->toContain($so)->and($r['empresas'])->toBeGreaterThanOrEqual(1)->and(DB::table('subscriptions')->orderBy('id')->get()->toJson())->toBe($antes);
    expect(json_encode($r))->not->toContain('vdemdobro');
});

it('UC-SANEG-23 · o mesmo CNPJ em outra empresa avisa e deixa criar; com a recusa ligada não cria, escrito de qualquer jeito, e a senha digitada não volta para a tela', function () {
    enPacote();
    expect(enEmpresa('vdcnpjum', ['tax_number_1' => '11222333000181']))->not->toBeNull()->and(session('status')['msg'])->not->toContain('Atenção');
    expect(enEmpresa('vdcnpjtres', ['tax_number_1' => '11222333000181']))->not->toBeNull()->and(session('status')['msg'])->toContain('já é da empresa vdcnpjum');
    config(['superadmin_empresas.recusar_documento_repetido' => true]);
    expect(enEmpresa('vdcnpjdois', ['tax_number_1' => '11.222.333/0001-81']))->toBeNull(); // pii-allowlist (número fictício de teste)
    expect(session()->getOldInput('password'))->toBeNull();
});

function enPlanilha(array $linhas): UploadedFile
{
    $csv = str_repeat('h,', 26)."h\n";
    foreach ($linhas as [$nome, $doc, $fone]) {
        $l = array_fill(0, 27, '');
        [$l[0], $l[2], $l[7], $l[13]] = [1, $nome, $doc, $fone];
        $csv .= implode(',', $l)."\n";
    }

    return UploadedFile::fake()->createWithContent('c.csv', $csv);
}

it('UC-CIMP-02 · importar a mesma planilha de clientes de novo não repete, com ou sem CNPJ, e diz quantos pulou', function () {
    $u = vdPessoa('ana', ['customer.create', 'customer.view']);
    $n = DB::table('contacts')->where('business_id', 98)->count();
    foreach ([1, 2] as $i) {
        $this->actingAs($u)->post('/contacts/import', ['contacts_csv' => enPlanilha([['Um', '11222333000181', '48999990001'], ['Dois', '', '48999990002']])]);
    }
    expect(DB::table('contacts')->where('business_id', 98)->count())->toBe($n + 2);
    $aviso = json_encode(session('notification') ?? session('status'), JSON_UNESCAPED_UNICODE);
    expect($aviso)->toContain('2')->not->toContain('SQLSTATE')->not->toContain('insert into');
});

it('UC-CIMP-03 · linha com erro desfaz tudo e diz a linha, em português', function () {
    $n = DB::table('contacts')->where('business_id', 98)->count();
    $this->actingAs(vdPessoa('ana', ['customer.create', 'customer.view']))->post('/contacts/import', ['contacts_csv' => enPlanilha([['Um', '1', '48999990001'], ['', '2', '48999990002']])]);
    expect(DB::table('contacts')->where('business_id', 98)->count())->toBe($n);
    expect(json_encode(session('notification') ?? session('status'), JSON_UNESCAPED_UNICODE))->toContain('Linha 2');
});

it('UC-CIMP-04 · o modelo que a tela baixa tem a coluna Bairro, e ele chega ao cadastro; a planilha antiga, sem ela, também entra', function () {
    $tela = (string) file_get_contents(base_path('resources/js/Pages/Cliente/Import.tsx'));
    expect(preg_match('~href="(/files/[\w-]+\.xlsx)"~', $tela, $m))->toBe(1);
    $titulos = \Maatwebsite\Excel\Facades\Excel::toArray([], public_path($m[1]))[0][0];
    expect($titulos)->toHaveCount(28)->and($titulos[27])->toBe('Bairro')->and($titulos[19])->toBe('Rua e número');

    $linha = array_fill(0, 28, '');
    [$linha[0], $linha[2], $linha[13], $linha[16], $linha[17], $linha[19], $linha[27]] = [1, 'Com Bairro', '48999990003', 'Tubarao', 'SC', 'Rua D', 'Vila Nova'];
    $csv = UploadedFile::fake()->createWithContent('c.csv', str_repeat('h,', 27)."h\n".implode(',', $linha)."\n");
    $u = vdPessoa('ana', ['customer.create', 'customer.view']);
    $this->actingAs($u)->post('/contacts/import', ['contacts_csv' => $csv]);
    $this->actingAs($u)->post('/contacts/import', ['contacts_csv' => enPlanilha([['Planilha Antiga', '', '48999990004']])]);

    $c = fn (string $nome) => DB::table('contacts')->where('business_id', 98)->whereRaw('trim(name) = ?', [$nome])->first();
    expect($c('Com Bairro')->neighborhood)->toBe('Vila Nova')->and($c('Com Bairro')->address_line_1)->toBe('Rua D')
        ->and($c('Planilha Antiga'))->not->toBeNull()->and($c('Planilha Antiga')->neighborhood)->toBeNull();
});
