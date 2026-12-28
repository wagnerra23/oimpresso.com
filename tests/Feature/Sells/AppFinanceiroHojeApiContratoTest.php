<?php

declare(strict_types=1);

use App\User;
use App\Utils\ModuleUtil;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use Spatie\Permission\Models\Permission;

/**
 * Financeiro · Hoje, aprovação e comprovantes do app. Contrato: memory/requisitos/AppMobile/api/tela-06-financeiro.md
 * (§Hoje e §Aprovação e comprovantes) e `PainelDia` do oimpresso-app — NÃO o controller.
 *
 * REGRA MESTRE (valor): os totais são conferidos por delta em centavos, por dois caminhos (os títulos criados aqui e
 * UnificadoService::kpis), e pedir aprovação não muda nenhum deles. Tier 0 (ADR 0093): nada do business 2 aparece,
 * e agir em título dele = 404 sem gravar.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! file_exists(storage_path('oauth-public.key'))) {
        \Illuminate\Support\Facades\Artisan::call('passport:keys', ['--force' => true]);
    }
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Requer schema MySQL UltimatePOS (ADR 0358).');
    }
    foreach (['fin_titulos', 'fin_titulo_baixas', 'fin_titulo_anexos', 'cobrancas', 'app_idempotencia', 'activity_log'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Schema ausente ({$t}).");
        }
    }
    $this->tenant = $this->seededTenant();
    $this->outro = \App\Business::where('id', '!=', $this->tenant->id)->orderBy('id')->first();
    if (! $this->outro) {
        $this->markTestSkipped('Lane sem 2º business — contrato cross-tenant não exercitável.');
    }
    $mu = Mockery::mock(ModuleUtil::class)->makePartial();
    $mu->shouldReceive('hasThePermissionInSubscription')->andReturnUsing(fn ($biz, $perm) => $perm === 'financeiro_module');
    app()->instance(ModuleUtil::class, $mu);
    $this->hoje = CarbonImmutable::today();
    $this->eu = appHojeUsuario((int) $this->tenant->id, ['financeiro.access', 'financeiro.contas_receber.baixar', 'financeiro.contas_pagar.pagar']);
    Passport::actingAs($this->eu, [], 'api');
});

/** @param list<string> $perms */
function appHojeUsuario(int $biz, array $perms): User
{
    foreach ($perms as $p) {
        Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
    }
    $u = User::findOrFail(DB::table('users')->insertGetId([
        'first_name' => 'APP Hoje', 'username' => 'app_hoje_' . uniqid(), 'password' => 'x',
        'business_id' => $biz, 'created_at' => now(), 'updated_at' => now(),
    ]));
    if ($perms !== []) {
        $u->givePermissionTo($perms);
    }

    return $u;
}

/** @param array<string, mixed> $extra */
function appHojeTitulo($test, string $tipo, int $dias, int $centavos, array $extra = []): int
{
    $valor = sprintf('%d.%02d', intdiv($centavos, 100), $centavos % 100);
    $vence = $test->hoje->addDays($dias);

    return (int) DB::table('fin_titulos')->insertGetId($extra + [
        'business_id' => $test->tenant->id, 'numero' => 'APPHJ-' . strtoupper(Str::random(8)), 'tipo' => $tipo, 'status' => 'aberto',
        'valor_total' => $valor, 'valor_aberto' => $valor, 'emissao' => $vence->subDays(30)->toDateString(), 'vencimento' => $vence->toDateString(),
        'competencia_mes' => $vence->format('Y-m'), 'origem' => 'manual', 'created_by' => $test->eu->id,
        'cliente_descricao' => 'Cliente APP Hoje', 'created_at' => now(), 'updated_at' => now(),
    ]);
}

$centavos = fn ($v): int => (int) round(((float) $v) * 100);

it('sem token 401; sem acesso ao Financeiro 403', function () {
    Passport::actingAs(appHojeUsuario((int) $this->tenant->id, []), [], 'api');
    $this->getJson('/api/app/financeiro/hoje')->assertStatus(403)->assertJsonPath('erro', 'sem_permissao');
    app('auth')->forgetGuards();
    $this->getJson('/api/app/financeiro/hoje')->assertStatus(401);
});

it('soma hoje, atraso e próximos 7 dias em centavos; parcial entra pelo que falta; pago, cancelado e outro business ficam fora', function () use ($centavos) {
    $antes = $this->getJson('/api/app/financeiro/hoje')->assertOk()->json();
    $kpi = fn () => app(\Modules\Financeiro\Services\UnificadoService::class)->kpis((int) $this->tenant->id);
    $kAntes = $kpi();

    $pagarHoje = appHojeTitulo($this, 'pagar', 0, 28990);
    appHojeTitulo($this, 'pagar', -1, 438001);
    $receberHoje = appHojeTitulo($this, 'receber', 0, 100000, ['status' => 'parcial', 'valor_aberto' => '333.33']);
    appHojeTitulo($this, 'receber', -12, 45550);
    appHojeTitulo($this, 'receber', 1, 1010);
    appHojeTitulo($this, 'pagar', 7, 2020);
    appHojeTitulo($this, 'pagar', 8, 999999); // fora da janela
    $fora = [
        appHojeTitulo($this, 'pagar', 0, 77700, ['status' => 'quitado', 'valor_aberto' => '0.00']),
        appHojeTitulo($this, 'pagar', 0, 77700, ['status' => 'cancelado']),
        appHojeTitulo($this, 'pagar', 0, 77700, ['business_id' => $this->outro->id]),
    ];

    $d = $this->getJson('/api/app/financeiro/hoje')->assertOk()->json();
    $delta = fn (string $lado, string $q) => [$d[$lado][$q]['qtd'] - $antes[$lado][$q]['qtd'], $centavos($d[$lado][$q]['total']) - $centavos($antes[$lado][$q]['total'])];
    expect($d['hoje'])->toBe($this->hoje->toDateString());
    expect($delta('pagar', 'hoje'))->toBe([1, 28990]);
    expect($delta('pagar', 'atrasado'))->toBe([1, 438001]);
    expect($delta('receber', 'hoje'))->toBe([1, 33333]);
    expect($delta('receber', 'atrasado'))->toBe([1, 45550]);

    // 2º caminho: o total em aberto dos kpis sobe exatamente a soma dos títulos criados.
    $k = $kpi();
    expect($centavos($k['total_pagar']) - $centavos($kAntes['total_pagar']))->toBe(28990 + 438001 + 2020 + 999999);
    expect($centavos($k['total_receber']) - $centavos($kAntes['total_receber']))->toBe(33333 + 45550 + 1010);

    $dia = fn (array $p, int $n) => collect($p['proximos'])->firstWhere('data', $this->hoje->addDays($n)->toDateString()) ?? ['entra' => 0, 'sai' => 0];
    expect($centavos($dia($d, 1)['entra']) - $centavos($dia($antes, 1)['entra']))->toBe(1010);
    expect($centavos($dia($d, 7)['sai']) - $centavos($dia($antes, 7)['sai']))->toBe(2020);
    expect(collect($d['proximos'])->max('data'))->toBe($this->hoje->addDays(7)->toDateString());

    $ids = array_column($d['pagar']['itens'], 'id');
    expect($ids)->toContain($pagarHoje);
    expect(array_intersect($ids, $fora))->toBe([]);
    expect(array_column($d['receber']['itens'], 'id'))->toContain($receberHoje);
    expect(array_unique(array_column($d['receber']['itens'], 'vencimento')))->toBe([$this->hoje->toDateString()]);
    expect($d['pagar']['pode_baixar'])->toBeTrue();
});

it('junta os atrasos por cliente, com o mais antigo e no máximo 5 títulos', function () use ($centavos) {
    $nome = 'Devedor APP ' . Str::random(6);
    $ids = array_map(fn ($n) => appHojeTitulo($this, 'receber', -10 * $n, 90_000_000 + $n, ['cliente_descricao' => $nome]), [1, 2, 3, 4, 5, 6]);
    appHojeTitulo($this, 'receber', -90, 5, ['cliente_descricao' => $nome, 'business_id' => $this->outro->id]);

    $c = collect($this->getJson('/api/app/financeiro/hoje')->assertOk()->json('clientes_em_atraso'))->firstWhere('parte', $nome);
    expect($c)->not->toBeNull();
    expect([$c['qtd'], $centavos($c['total']), $c['desde']])->toBe([6, 540_000_021, $this->hoje->subDays(60)->toDateString()]);
    expect(array_column($c['itens'], 'id'))->toBe(array_slice(array_reverse($ids), 0, 5));
});

it('quem só vê um lado recebe só aquele; sem permissão de baixa, pode_baixar é falso', function () {
    Passport::actingAs(appHojeUsuario((int) $this->tenant->id, ['financeiro.access', 'financeiro.contas_pagar.view']), [], 'api');
    appHojeTitulo($this, 'receber', -3, 1000);
    $d = $this->getJson('/api/app/financeiro/hoje')->assertOk()->json();
    expect($d['receber'])->toBeNull();
    expect($d['clientes_em_atraso'])->toBe([]);
    expect($d['clientes_total'])->toBe(0);
    expect($d['pagar']['pode_baixar'])->toBeFalse();
    $alheio = appHojeTitulo($this, 'receber', 0, 1000);
    $this->getJson("/api/app/financeiro/lancamentos/{$alheio}/anexos")->assertStatus(403);
});

it('pedir aprovação trava a baixa sem mudar dinheiro; de novo não repete o histórico; rejeitado volta a pendente', function () use ($centavos) {
    $id = appHojeTitulo($this, 'pagar', 0, 115000);
    $pedir = fn (int $n) => $this->postJson("/api/app/financeiro/lancamentos/{$n}/pedir-aprovacao", [], ['Idempotency-Key' => (string) Str::uuid()]);
    $kpi = fn () => $centavos(app(\Modules\Financeiro\Services\UnificadoService::class)->kpis((int) $this->tenant->id)['total_pagar']);
    $antes = $kpi();

    $this->getJson("/api/app/financeiro/lancamentos/{$id}")->assertOk()->assertJsonPath('aprovacao', null);
    $pedir($id)->assertOk()->assertJsonPath('aprovacao', 'pendente')->assertJsonPath('valor', 1150);
    $r = $pedir($id)->assertOk()->json('historico');
    expect(count(array_filter($r, fn ($h) => $h['texto'] === 'Aprovação pedida')))->toBe(1);
    expect($kpi())->toBe($antes);

    $this->postJson("/api/app/financeiro/lancamentos/{$id}/baixar", ['valor_pago' => 1150, 'pago_em' => $this->hoje->toDateString()],
        ['Idempotency-Key' => (string) Str::uuid()])->assertStatus(409)->assertJsonPath('erro', 'estado');
    expect(DB::table('fin_titulo_baixas')->where('titulo_id', $id)->count())->toBe(0);

    DB::table('fin_titulos')->where('id', $id)->update(['aprovacao_status' => 'rejeitado', 'aprovacao_motivo' => 'Conferir a nota']);
    $this->getJson("/api/app/financeiro/lancamentos/{$id}")->assertJsonPath('aprovacao_motivo', 'Conferir a nota');
    $pedir($id)->assertOk()->assertJsonPath('aprovacao', 'pendente')->assertJsonPath('aprovacao_motivo', null);
    DB::table('fin_titulos')->where('id', $id)->update(['aprovacao_status' => 'aprovado']);
    $pedir($id)->assertStatus(409);
    $pedir(appHojeTitulo($this, 'receber', 0, 100))->assertStatus(409);

    $fora = appHojeTitulo($this, 'pagar', 0, 100, ['business_id' => $this->outro->id]);
    $pedir($fora)->assertStatus(404);
    expect(DB::table('fin_titulos')->where('id', $fora)->value('aprovacao_status'))->toBeNull();
});

it('meio de pagar: só a cobrança pagável do próprio título a receber', function () {
    $id = appHojeTitulo($this, 'receber', 0, 5000);
    $cobrar = fn (int $biz, string $status, string $pix) => DB::table('cobrancas')->insert([
        'business_id' => $biz, 'tipo' => 'pix_cobv', 'status' => $status, 'valor_centavos' => 5000, 'vencimento' => $this->hoje->toDateString(),
        'descricao' => 'Cobrança APP', 'origem_type' => 'fin_titulo', 'origem_id' => $id, 'pix_emv' => $pix,
        'idempotency_key' => (string) Str::uuid(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $meio = fn () => $this->getJson("/api/app/financeiro/lancamentos/{$id}")->assertOk()->json('meio_de_pagar');
    expect($meio())->toBeNull();
    $cobrar((int) $this->outro->id, 'emitida', 'PIX-ALHEIO');
    $cobrar((int) $this->tenant->id, 'cancelada', 'PIX-CANCELADO');
    expect($meio())->toBeNull();
    $cobrar((int) $this->tenant->id, 'emitida', 'PIX-CERTO');
    expect($meio()['pix_copia_cola'])->toBe('PIX-CERTO');
});

it('comprovante: guarda uma vez, abre só pela URL assinada e não alcança outro business', function () {
    Storage::fake('local');
    $id = appHojeTitulo($this, 'pagar', 0, 5000);
    $foto = UploadedFile::fake()->createWithContent('../recibo.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
    $enviar = fn (int $n, $arq, string $chave) => $this->post("/api/app/financeiro/lancamentos/{$n}/anexos", ['arquivo' => $arq], ['Idempotency-Key' => $chave, 'Accept' => 'application/json']);

    $a = $enviar($id, $foto, 'app-hoje-1')->assertStatus(201)->json();
    expect($enviar($id, $foto, 'app-hoje-1')->assertStatus(201)->json('id'))->toBe($a['id']);
    expect($enviar($id, $foto, 'app-hoje-2')->assertStatus(201)->json('id'))->toBe($a['id']);
    $linhas = DB::table('fin_titulo_anexos')->where('titulo_id', $id)->get();
    expect($linhas)->toHaveCount(1);
    expect($linhas[0]->path)->toStartWith("financeiro/anexos/{$this->tenant->id}/{$id}/")->not->toContain('recibo');

    $lista = $this->getJson("/api/app/financeiro/lancamentos/{$id}/anexos")->assertOk()->json();
    expect([count($lista['itens']), $lista['pode_enviar'], $lista['itens'][0]['miniatura'] !== null])->toBe([1, true, true]);
    $this->get($a['url'])->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->get(str_replace("biz={$this->tenant->id}", "biz={$this->outro->id}", $a['url']))->assertStatus(403);

    $enviar($id, UploadedFile::fake()->createWithContent('pagina.html', '<script>1</script>'), 'app-hoje-3')->assertStatus(422);
    $enviar($id, UploadedFile::fake()->createWithContent('outra.pdf', "%PDF-1.4\noutro"), 'app-hoje-1')->assertStatus(422)->assertJsonPath('erro', 'idempotencia_conflito');
    $fora = appHojeTitulo($this, 'pagar', 0, 100, ['business_id' => $this->outro->id]);
    $enviar($fora, $foto, 'app-hoje-4')->assertStatus(404);
    $this->getJson("/api/app/financeiro/lancamentos/{$fora}/anexos")->assertStatus(404);
    expect(DB::table('fin_titulo_anexos')->where('titulo_id', $fora)->count())->toBe(0);
});

it('Pagamentos diz se dá para gerar cobrança e se a pessoa pode cancelar', function () {
    $r = $this->getJson('/api/app/pagamentos')->assertOk()->json();
    expect($r['pode_gerar'])->toBe(\Modules\Financeiro\Models\ContaBancaria::padraoParaCobranca((int) $this->tenant->id) !== null);
    expect($r['pode_cancelar'])->toBeFalse();
    Passport::actingAs(appHojeUsuario((int) $this->tenant->id, ['financeiro.access', 'financeiro.cobranca.cancelar']), [], 'api');
    expect($this->getJson('/api/app/pagamentos')->json('pode_cancelar'))->toBeTrue();
});
