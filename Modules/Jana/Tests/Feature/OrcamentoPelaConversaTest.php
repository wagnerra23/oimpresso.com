<?php

declare(strict_types=1);

use App\Contracts\Motor\OrcamentoNaConversa;
use App\Services\FeatureFlagService;
use App\Utils\ModuleUtil;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Laravel\Ai\Tools\Request as ToolRequest;
use Modules\ComunicacaoVisual\Services\OrcamentoPelaConversa;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Jobs\Motor\RespostaDaJanaAoDonoJob;
use Modules\Forja\Services\Motor\Acoes\ExecutorDeAcoes;
use Modules\Forja\Services\Motor\Acoes\OrcamentoPelaConversaAcao;
use Modules\Forja\Services\Motor\DecisaoDoDono;
use Modules\Forja\Services\Motor\DegrausDeConfianca;
use Modules\Forja\Services\Motor\Orcamentos\OrcamentoPedidoPeloDono;
use Modules\Jana\Ai\Agents\ChatCopilotoAgent;
use Modules\Jana\Ai\Tools\Motor\MotorPerguntarChatTool;
use Modules\Jana\Ai\Tools\Orcamento\OrcamentoPelaConversaTool;
use Modules\Jana\Entities\Conversa;
use Modules\Jana\Services\Cache\RegraDaRespostaGuardada;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(Tests\TestCase::class);

/**
 * UC-JUNICA-28 — [T0] Orçamento pela conversa só grava depois do sim (RUNBOOK-tela-unica, etapa 7).
 *
 * O dono pede na conversa ("orçamento pro João Silva: 2 banners de lona 3x1,5m com ilhós"); a Jana
 * passa só nomes, medidas e quantidades; o valor sai do OrcamentoCalculator da Comunicação Visual com
 * o preço do cadastro; o pedido vira CARTÃO do motor; o orçamento só é gravado no sim do dono, com o
 * mesmo valor do cartão. Nada sai para o cliente.
 *
 * REGRA MESTRE de valor: cada total esperado é conta à mão (segundo caminho, sem banco) e o valor
 * gravado é comparado com o valor do cartão. O pacote é dublê. Empresas fictícias 98 e
 * 99 (ADR 0358; nunca a 1 nem a 4). Era-sqlite: tabelas sintéticas, só na lane sqlite.
 *
 * @covers-us US-FORJA-014
 */
function opcMigrations(): array
{
    $dir = base_path('Modules/Forja/Database/Migrations/');

    return [
        require $dir.'2026_12_12_100000_create_forja_motor_tables.php',
        require $dir.'2026_12_12_200000_motor_fase2_objetivos_e_resumo.php',
        require $dir.'2026_12_12_300000_motor_fase3_execucao.php',
        require $dir.'2026_12_12_330000_motor_fase4_regras_do_dono.php',
        require $dir.'2026_12_12_510000_motor_fase4_aviso_dono_celular.php',
        require $dir.'2026_12_12_600000_motor_avisos_whatsapp_do_dono.php',
        require $dir.'2026_12_13_100000_forja_motor_desfazer_aprovacao.php',
        require $dir.'2026_12_13_110000_forja_motor_degraus_de_confianca.php',
        require $dir.'2026_12_13_300000_motor_envio_por_tipo_de_destinatario.php',
        require $dir.'2026_12_14_200000_create_forja_motor_codigos_cartao_table.php',
    ];
}

function opcOrigem(): array
{
    return ['comvis_orcamento_itens', 'comvis_orcamentos', 'cv_acabamentos', 'comvis_materiais', 'contacts', 'business',
        'jana_acao_aprovacoes', 'users', 'activity_log', 'model_has_permissions', 'model_has_roles', 'role_has_permissions',
        'permissions', 'roles', 'jana_conversas', 'jana_rascunhos'];
}

function opcDerrubar(): void
{
    foreach (array_reverse(opcMigrations()) as $m) {
        $m->down();
    }
    foreach (opcOrigem() as $t) {
        Schema::dropIfExists($t);
    }
}

function opcMontar(): void
{
    opcDerrubar();
    foreach (opcMigrations() as $m) {
        $m->up();
    }
    Schema::create('business', function ($t) {
        $t->increments('id');
        $t->string('name');
        $t->unsignedInteger('owner_id')->nullable();
        $t->string('time_zone')->nullable();
    });
    Schema::create('contacts', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        $t->string('name');
        $t->string('supplier_business_name')->nullable();
        $t->string('type')->default('customer');
        $t->timestamp('deleted_at')->nullable();
    });
    Schema::create('comvis_materiais', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->string('nome');
        $t->string('categoria')->default('lona');
        $t->string('unidade')->default('m2');
        $t->decimal('preco_custo_m2', 10, 2)->default(0);
        $t->decimal('preco_venda_m2', 10, 2)->default(0);
        $t->decimal('minimo_m2', 8, 3)->nullable();
        $t->decimal('perda_pct', 5, 2)->nullable();
        $t->decimal('largura_bobina_m', 6, 3)->nullable();
        $t->decimal('preco_solda_m', 10, 2)->nullable();
        $t->boolean('ativo')->default(true);
        $t->timestamps();
        $t->softDeletes();
    });
    // US-COMVIS-024: as chaves das funções da gráfica. Vazia = tudo desligado, como na empresa que nunca ligou nada.
    Schema::create('comvis_recursos', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        $t->string('recurso', 40);
        $t->boolean('ligado')->default(false);
        $t->text('config_json')->nullable();
    });
    Schema::create('cv_acabamentos', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->string('nome');
        $t->string('tipo');
        $t->decimal('preco', 8, 2)->default(0);
        $t->boolean('ativo')->default(true);
        $t->timestamps();
        $t->softDeletes();
    });
    Schema::create('comvis_orcamentos', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->string('numero', 20);
        $t->unsignedBigInteger('contato_id')->nullable();
        $t->unsignedInteger('vendedor_id')->nullable();
        $t->date('data_emissao');
        $t->date('data_validade')->nullable();
        $t->date('data_prazo')->nullable();
        $t->string('status')->default('rascunho');
        foreach (['subtotal', 'desconto', 'extras', 'acabamentos', 'custo_instalacao', 'custo_entrega', 'total'] as $c) {
            $t->decimal($c, 15, 2)->default(0);
        }
        $t->text('observacoes')->nullable();
        $t->softDeletes();
        $t->timestamps();
    });
    Schema::create('comvis_orcamento_itens', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedBigInteger('orcamento_id');
        $t->unsignedInteger('business_id');
        $t->unsignedBigInteger('material_id')->nullable();
        $t->string('descricao');
        $t->decimal('largura_m', 8, 3)->nullable();
        $t->decimal('altura_m', 8, 3)->nullable();
        $t->integer('quantidade')->default(1);
        $t->decimal('area_m2', 10, 3)->nullable();
        $t->decimal('area_cobrada_m2', 10, 3)->nullable();
        $t->decimal('preco_unitario_m2', 10, 2)->default(0);
        $t->decimal('subtotal', 15, 2)->default(0);
        $t->decimal('valor_acabamentos', 15, 2)->default(0);
        $t->json('acabamentos_json')->nullable();
        $t->text('observacoes')->nullable();
        $t->integer('ordem')->default(0);
        $t->decimal('custo_previsto_m2', 10, 2)->nullable();
        $t->decimal('custo_previsto', 15, 2)->nullable();
        $t->date('custo_previsto_em')->nullable();
        $t->unsignedBigInteger('posto_id')->nullable();
        $t->decimal('horas_maquina_previstas', 8, 2)->nullable();
        $t->decimal('custo_hora_previsto', 12, 2)->nullable();
        $t->decimal('custo_maquina_previsto', 15, 2)->nullable();
        $t->timestamps();
    });
    Schema::create('activity_log', function ($t) {
        $t->id();
        $t->string('log_name')->nullable();
        $t->text('description');
        $t->nullableMorphs('subject', 'subject');
        $t->string('event')->nullable();
        $t->nullableMorphs('causer', 'causer');
        $t->longText('properties')->nullable();
        $t->uuid('batch_uuid')->nullable();
        $t->timestamps();
    });
    Schema::create('jana_acao_aprovacoes', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedInteger('user_id');
        $t->string('acao_key', 64);
        $t->string('status', 16)->default('aprovada');
        $t->text('previa');
        $t->json('contexto')->nullable();
        $t->timestamp('aprovada_em')->nullable();
        $t->timestamps();
    });
    Schema::create('users', function ($t) {
        $t->increments('id');
        $t->string('username', 100)->nullable();
        $t->string('email', 100)->nullable();
        $t->unsignedInteger('business_id');
        $t->string('status')->default('active');
        $t->boolean('allow_login')->default(true);
        $t->string('password')->nullable();
        $t->softDeletes();
        $t->timestamps();
    });
    Schema::create('permissions', function ($t) {
        $t->bigIncrements('id');
        $t->string('name');
        $t->string('guard_name')->default('web');
        $t->timestamps();
        $t->unique(['name', 'guard_name']);
    });
    Schema::create('roles', function ($t) {
        $t->bigIncrements('id');
        $t->string('name');
        $t->string('guard_name')->default('web');
        $t->unsignedInteger('business_id')->nullable();
        $t->timestamps();
        $t->unique(['name', 'guard_name']);
    });
    Schema::create('model_has_permissions', function ($t) {
        $t->unsignedBigInteger('permission_id');
        $t->string('model_type');
        $t->unsignedBigInteger('model_id');
        $t->primary(['permission_id', 'model_id', 'model_type']);
    });
    Schema::create('model_has_roles', function ($t) {
        $t->unsignedBigInteger('role_id');
        $t->string('model_type');
        $t->unsignedBigInteger('model_id');
        $t->primary(['role_id', 'model_id', 'model_type']);
    });
    Schema::create('role_has_permissions', function ($t) {
        $t->unsignedBigInteger('permission_id');
        $t->unsignedBigInteger('role_id');
        $t->primary(['permission_id', 'role_id']);
    });
    app(PermissionRegistrar::class)->forgetCachedPermissions();
}

function opcUsuario(int $id, int $biz, bool $dono): void
{
    DB::table('users')->insert(['id' => $id, 'username' => 'teste'.$id, 'email' => 'teste'.$id.'@exemplo.test', 'business_id' => $biz, 'status' => 'active', 'allow_login' => 1, 'created_at' => now(), 'updated_at' => now()]);
    if ($dono) {
        \App\User::query()->findOrFail($id)->assignRole(Role::findOrCreate('Admin#'.$biz, 'web'));
    }
    app(PermissionRegistrar::class)->forgetCachedPermissions();
}

/** "orçamento pro João Silva: 2 banners de lona 3x1,5m com ilhós" — como a IA passa para a ferramenta. */
function opcBanners(string $cliente = 'João Silva'): array
{
    return ['cliente' => $cliente, 'itens' => [
        ['material' => 'lona', 'descricao' => 'Banner', 'largura_m' => 3, 'altura_m' => 1.5, 'quantidade' => 2, 'acabamentos' => ['ilhós']],
    ]];
}

function opcMontarCartao(int $biz = 98, int $user = 7, ?array $pedido = null): array
{
    return app(OrcamentoNaConversa::class)->montar($biz, $user, $pedido ?? opcBanners());
}

function opcTarefa(array $r): Tarefa
{
    return Tarefa::query()->findOrFail($r['cartoes'][0]);
}

function opcCartao(int $biz, Tarefa $t): array
{
    return app(ExecutorDeAcoes::class)->acao(OrcamentoPelaConversaAcao::ACAO)->preparar($biz, $t);
}

function opcSim(int $biz, Tarefa $t, ?string $hash, int $dono = 7): Tarefa
{
    return app(DecisaoDoDono::class)->decidir($biz, (int) $t->id, 'aprovar', $dono, null, $hash);
}

function opcGravados(int $biz): int
{
    return DB::table('comvis_orcamentos')->where('business_id', $biz)->count();
}

beforeEach(function () {
    if (config('database.default') !== 'sqlite') {
        $this->markTestSkipped('roda na lane sqlite (ci-sqlite-pest.list): tabelas sintéticas só no sqlite :memory:');
    }
    Carbon::setTestNow(Carbon::parse('2026-12-15 14:00:00', 'UTC')->setTimezone((string) config('app.timezone')));
    config([
        'projectmgmt.motor.controle_percent' => 0,
        'projectmgmt.motor.desfazer_minutos' => 5,
        'projectmgmt.motor.conversa_ia'      => false,
    ]);
    session()->flush();
    opcMontar();
    $this->pacotes = ['comunicacao_visual_module'];
    $this->partialMock(ModuleUtil::class, fn ($m) => $m->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($b, $modulo) => in_array($modulo, $this->pacotes, true)));
    Mail::fake();
    Notification::fake();
    Queue::fake();
    Bus::fake();
    Http::fake();

    DB::table('business')->insert([['id' => 98, 'name' => 'Gráfica Teste'], ['id' => 99, 'name' => 'Gráfica Outra']]);
    DB::table('contacts')->insert([
        ['id' => 30, 'business_id' => 98, 'name' => 'João Silva', 'type' => 'customer'],
        ['id' => 31, 'business_id' => 98, 'name' => 'Gráfica Alfa', 'type' => 'both'],
        ['id' => 32, 'business_id' => 98, 'name' => 'Maria Souza', 'type' => 'customer'],
        ['id' => 33, 'business_id' => 98, 'name' => 'Maria Souza', 'type' => 'customer'],
        ['id' => 40, 'business_id' => 99, 'name' => 'João Silva', 'type' => 'customer'],
        ['id' => 41, 'business_id' => 99, 'name' => 'Cliente Só da Outra', 'type' => 'customer'],
    ]);
    $agora = now();
    DB::table('comvis_materiais')->insert([
        ['id' => 1, 'business_id' => 98, 'nome' => 'Lona 440g', 'preco_venda_m2' => 50.00, 'created_at' => $agora, 'updated_at' => $agora],
        ['id' => 2, 'business_id' => 98, 'nome' => 'Adesivo Vinil', 'preco_venda_m2' => 35.00, 'created_at' => $agora, 'updated_at' => $agora],
        ['id' => 3, 'business_id' => 99, 'nome' => 'Lona 440g', 'preco_venda_m2' => 10.00, 'created_at' => $agora, 'updated_at' => $agora],
        ['id' => 4, 'business_id' => 99, 'nome' => 'Placa ACM', 'preco_venda_m2' => 200.00, 'created_at' => $agora, 'updated_at' => $agora],
    ]);
    DB::table('cv_acabamentos')->insert([
        ['id' => 1, 'business_id' => 98, 'nome' => 'Ilhós', 'tipo' => 'unitario', 'preco' => 0.80, 'created_at' => $agora, 'updated_at' => $agora],
        ['id' => 2, 'business_id' => 99, 'nome' => 'Bainha', 'tipo' => 'm_linear', 'preco' => 3.00, 'created_at' => $agora, 'updated_at' => $agora],
    ]);
    opcUsuario(7, 98, true);   // o dono da 98
    opcUsuario(8, 98, false);  // da 98, não é dono
    opcUsuario(9, 99, true);   // o dono da 99
});

afterEach(function () {
    Carbon::setTestNow();
    app()->forgetInstance(FeatureFlagService::class);
    if (config('database.default') !== 'sqlite') {
        return;
    }
    opcDerrubar();
});

it('UC-JUNICA-28 · cálculo por m² com números, conferido por dois caminhos (o valor sai do Calculator)', function () {
    $cv = app(OrcamentoPelaConversa::class);

    $r = $cv->resolver(98, opcBanners()['itens']);
    expect($r['ok'])->toBeTrue()
        ->and($r['itens'][0]['material_id'])->toBe(1)
        ->and($r['itens'][0]['acabamentos'][0]['acabamento_id'])->toBe(1);
    $c = $cv->calcular(98, 30, 7, $r['itens']);

    // Segundo caminho, à mão: 3 × 1,5 × 2 = 9 m² × R$ 50,00 = 450,00; ilhós 2 × 0,80 = 1,60; total 451,60.
    $area = round(3 * 1.5 * 2, 3);
    $mao = round(round($area * 50.00, 2) + round(2 * 0.80, 2), 2);
    expect($area)->toBe(9.0)->and($mao)->toBe(451.6);
    expect($c['itens'][0]['area_m2'])->toBe(9.0)
        ->and($c['itens'][0]['area_cobrada_m2'])->toBe(9.0)
        ->and($c['itens'][0]['preco_unitario_m2'])->toBe(50.0)
        ->and($c['itens'][0]['subtotal'])->toBe(450.0)
        ->and($c['itens'][0]['valor_acabamentos'])->toBe(1.6)
        ->and($c['total'])->toBe($mao);

    // "quanto fica 10m² de adesivo vinil": área falada = uma peça de 10 × 1 m; 10 × 35,00 = 350,00.
    $r2 = $cv->resolver(98, [['material' => 'adesivo vinil', 'area_m2' => 10]]);
    $c2 = $cv->calcular(98, 31, 7, $r2['itens']);
    expect($r2['itens'][0]['por_area'])->toBeTrue()
        ->and($c2['itens'][0]['area_m2'])->toBe(10.0)
        ->and($c2['total'])->toBe(round(10 * 35.00, 2));
});

it('UC-JUNICA-28 · [T0] o pedido monta o cartão com o resumo e NADA é gravado antes do sim', function () {
    $r = opcMontarCartao();

    expect($r['atendida'])->toBeTrue()->and($r['cartoes'])->toHaveCount(1);
    $t = opcTarefa($r);
    expect($t->business_id)->toBe(98)
        ->and($t->acao_tipo)->toBe(OrcamentoPelaConversaAcao::ACAO)
        ->and($t->status)->toBe(Tarefa::PROPOSTA)
        ->and($t->rs_em_jogo)->toBe(451.6)
        ->and(((array) $t->explicacao)['cliente'])->toBe(['id' => 30, 'nome' => 'João Silva']);

    $cartao = opcCartao(98, $t);
    expect($cartao['status'])->toBe('pronto')
        ->and($cartao['mensagem'])->toContain('João Silva')->toContain('Banner (Lona 440g)')->toContain('2 × 3 m × 1,5 m = 9 m²')
        ->toContain('R$ 50,00/m² = R$ 450,00')->toContain('Ilhós')->toContain('Total: R$ 451,60')
        ->toContain('Nada é enviado ao cliente')
        ->and($r['resposta'])->toContain($cartao['mensagem'])->toContain('Só gravo depois do seu sim');

    expect(opcGravados(98))->toBe(0)->and(DB::table('comvis_orcamento_itens')->count())->toBe(0);

    // O mesmo pedido de novo não cria outro cartão.
    expect(opcMontarCartao()['cartoes'])->toBe($r['cartoes'])
        ->and(Tarefa::query()->where('acao_tipo', OrcamentoPelaConversaAcao::ACAO)->count())->toBe(1);
});

it('UC-JUNICA-28 · [T0] o sim grava o orçamento com o MESMO valor do cartão, em rascunho e uma vez só', function () {
    $t = opcTarefa(opcMontarCartao());
    $cartao = opcCartao(98, $t);

    $t = opcSim(98, $t, $cartao['hash']);
    expect($t->status)->toBe(Tarefa::APROVADA)->and($t->desfazer_ate)->toBeNull(); // interno: sem janela
    expect(opcGravados(98))->toBe(0); // aprovar sozinho não grava: quem grava é o executor

    $exec = app(OrcamentoPedidoPeloDono::class)->gravarAposSim(98, $t, 7);
    expect($exec['status'])->toBe(OrcamentoPelaConversaAcao::GRAVADO)
        ->and($exec['motivo'])->toContain('Nada foi enviado ao cliente');

    $orc = DB::table('comvis_orcamentos')->where('business_id', 98)->sole();
    expect((float) $orc->total)->toBe($cartao['campos']['total'])->toBe(451.6)
        ->and((int) $orc->contato_id)->toBe(30)
        ->and($orc->status)->toBe('rascunho')
        ->and($orc->observacoes)->toBe(OrcamentoPelaConversaAcao::marca((int) $t->id));
    $item = DB::table('comvis_orcamento_itens')->where('orcamento_id', $orc->id)->sole();
    expect((int) $item->business_id)->toBe(98)
        ->and((float) $item->area_m2)->toBe(9.0)
        ->and((float) $item->subtotal)->toBe(450.0)
        ->and((float) $item->valor_acabamentos)->toBe(1.6);

    // Rodar de novo (rodada do cron) não grava outro.
    expect(app(OrcamentoPedidoPeloDono::class)->gravarAposSim(98, $t, 7)['status'])->toBe('ja_executada')
        ->and(opcGravados(98))->toBe(1);

    // Nada sai para o cliente: nenhum job, fila, e-mail, notificação ou chamada HTTP (WhatsApp).
    Bus::assertNothingDispatched();
    Queue::assertNothingPushed();
    Mail::assertNothingSent();
    Notification::assertNothingSent();
    Http::assertNothingSent();
});

it('UC-JUNICA-28 · "Depois" (parquear) e recusar não gravam nada', function () {
    $t = opcTarefa(opcMontarCartao());
    $t = app(DecisaoDoDono::class)->decidir(98, (int) $t->id, 'parquear', 7);
    expect($t->status)->toBe(Tarefa::PARQUEADA);
    expect(fn () => app(OrcamentoPedidoPeloDono::class)->gravarAposSim(98, $t, 7))->toThrow(DomainException::class);

    $t2 = opcTarefa(opcMontarCartao(98, 7, opcBanners('Gráfica Alfa')));
    app(DecisaoDoDono::class)->decidir(98, (int) $t2->id, 'recusar', 7, 'cliente desistiu', null, null, 'outro');
    expect(fn () => app(OrcamentoPedidoPeloDono::class)->gravarAposSim(98, $t2->refresh(), 7))->toThrow(DomainException::class);

    expect(opcGravados(98))->toBe(0);
});

it('UC-JUNICA-28 · preço do cadastro mudou: o sim do cartão velho é recusado, e o que mudou depois do sim não grava', function () {
    $t = opcTarefa(opcMontarCartao());
    $velho = opcCartao(98, $t);

    // Entre o cartão e o sim: o hash do que o dono viu não confere, nada é aprovado.
    DB::table('comvis_materiais')->where('id', 1)->update(['preco_venda_m2' => 60.00]);
    expect(fn () => opcSim(98, $t, $velho['hash']))->toThrow(DomainException::class, DecisaoDoDono::MENSAGEM_MUDOU);
    expect($t->refresh()->status)->toBe(Tarefa::PROPOSTA);

    // O cartão de agora mostra o preço novo: 9 × 60 = 540,00 + 1,60 = 541,60.
    $novo = opcCartao(98, $t);
    expect($novo['campos']['total'])->toBe(541.6)->and($novo['mensagem'])->toContain('Total: R$ 541,60');
    $t = opcSim(98, $t, $novo['hash']);

    // Entre o sim e a gravação: nada é gravado, e o motivo diz para pedir de novo.
    DB::table('comvis_materiais')->where('id', 1)->update(['preco_venda_m2' => 70.00]);
    $exec = app(OrcamentoPedidoPeloDono::class)->gravarAposSim(98, $t, 7);
    expect($exec['status'])->toBe(ExecutorDeAcoes::AGUARDA_APROVACAO)
        ->and($exec['motivo'])->toBe(OrcamentoPelaConversaAcao::PRECO_MUDOU)
        ->and(opcGravados(98))->toBe(0);
});

it('UC-JUNICA-28 · aprovar sem o hash do cartão (lote às cegas) não vale para orçamento', function () {
    $t = opcTarefa(opcMontarCartao());

    expect(fn () => opcSim(98, $t, null))->toThrow(DomainException::class, OrcamentoPelaConversaAcao::SEM_SIM_NO_CARTAO);
    $lote = app(DecisaoDoDono::class)->aprovarLote(98, [['tarefa' => (int) $t->id]], 7);
    expect($lote['aprovadas'])->toBe([])->and($lote['falhas'])->toHaveCount(1)
        ->and(app(DegrausDeConfianca::class)->podeFazerSozinho(OrcamentoPelaConversaAcao::ACAO))->toBeFalse()
        ->and(opcGravados(98))->toBe(0);
});

it('UC-JUNICA-28 · [T0] cliente e material de outra empresa não são achados; o cartão de uma empresa não se decide pela outra', function () {
    $semCliente = opcMontarCartao(98, 7, opcBanners('Cliente Só da Outra'));
    $semMaterial = opcMontarCartao(98, 7, ['cliente' => 'João Silva', 'itens' => [['material' => 'placa acm', 'largura_m' => 1, 'altura_m' => 1]]]);
    $acabOutra = opcMontarCartao(98, 7, ['cliente' => 'João Silva', 'itens' => [['material' => 'lona', 'largura_m' => 1, 'altura_m' => 1, 'acabamentos' => ['bainha']]]]);

    expect($semCliente['cartoes'])->toBe([])->and($semCliente['resposta'])->toContain('Não achei o cliente')
        ->and($semMaterial['cartoes'])->toBe([])->and($semMaterial['resposta'])->toContain('não achei o material')->not->toContain('Placa ACM')
        ->and($acabOutra['cartoes'])->toBe([])->and($acabOutra['resposta'])->toContain('não achei o acabamento');

    // O dono da 99 pede o mesmo: o cliente e o preço são os da 99 (10,00/m²: 9 × 10 = 90,00).
    $t99 = opcTarefa(opcMontarCartao(99, 9, ['cliente' => 'João Silva', 'itens' => [['material' => 'lona', 'largura_m' => 3, 'altura_m' => 1.5, 'quantidade' => 2]]]));
    expect($t99->business_id)->toBe(99)->and(((array) $t99->explicacao)['cliente']['id'])->toBe(40)->and($t99->rs_em_jogo)->toBe(90.0);

    $t98 = opcTarefa(opcMontarCartao());
    expect(fn () => opcSim(99, $t98, opcCartao(98, $t98)['hash'], 9))->toThrow(ModelNotFoundException::class);
    expect(opcGravados(98))->toBe(0)->and(opcGravados(99))->toBe(0);
});

it('UC-JUNICA-28 · dúvida vira pergunta, sem cartão: homônimos, material que não existe, medida faltando', function () {
    $homonimos = opcMontarCartao(98, 7, opcBanners('Maria Souza'));
    $semMedida = opcMontarCartao(98, 7, ['cliente' => 'João Silva', 'itens' => [['material' => 'lona', 'quantidade' => 2]]]);
    $semCliente = opcMontarCartao(98, 7, ['cliente' => '', 'itens' => opcBanners()['itens']]);
    $semItem = opcMontarCartao(98, 7, ['cliente' => 'João Silva', 'itens' => []]);

    expect($homonimos['resposta'])->toContain('Achei 2 clientes')
        ->and($semMedida['resposta'])->toContain('faltou a medida')
        ->and($semCliente['resposta'])->toContain('Para quem é o orçamento')
        ->and($semItem['resposta'])->toContain('Diga o que vai no orçamento');
    foreach ([$homonimos, $semMedida, $semCliente, $semItem] as $r) {
        expect($r['cartoes'])->toBe([]);
    }
    expect(Tarefa::query()->count())->toBe(0)->and(opcGravados(98))->toBe(0);
});

it('UC-JUNICA-28 · quem não é dono ou pacote inativo: sem ferramenta e sem cartão (sem chave desde 2026-12-17)', function () {
    // Não é dono.
    expect(opcMontarCartao(98, 8)['atendida'])->toBeFalse()
        ->and(app(OrcamentoNaConversa::class)->disponivelPara(98, 8))->toBeFalse();

    // Pacote da Comunicação Visual inativo.
    $this->pacotes = [];
    $semPacote = opcMontarCartao();
    expect($semPacote['atendida'])->toBeFalse()->and($semPacote['resposta'])->toContain('Comunicação Visual não está ativo');

    expect(Tarefa::query()->count())->toBe(0)->and(opcGravados(98))->toBe(0);

    // Pacote ativo + dono: a Jana oferece a ferramenta e o prompt diz que só grava no sim.
    $this->pacotes = ['comunicacao_visual_module'];
    expect(app(OrcamentoNaConversa::class)->disponivelPara(98, 7))->toBeTrue();
    $agente = new ChatCopilotoAgent(new Conversa(['business_id' => 98, 'user_id' => 7]));
    $comChave = array_values(array_filter(iterator_to_array($agente->tools(), false), fn ($t) => $t instanceof OrcamentoPelaConversaTool));
    expect($comChave)->toHaveCount(1)
        ->and((string) $agente->instructions())->toContain('ORÇAMENTO DE GRÁFICA')->toContain('NUNCA invente nem calcule preço');
    $naoDono = array_filter(iterator_to_array((new ChatCopilotoAgent(new Conversa(['business_id' => 98, 'user_id' => 8])))->tools(), false), fn ($t) => $t instanceof OrcamentoPelaConversaTool);
    expect($naoDono)->toBe([]);
});

it('UC-JUNICA-28 · [T0] a ferramenta usa empresa e usuário da conversa, ignora preço vindo da IA e devolve o cartão para a tela', function () {
    $tool = new OrcamentoPelaConversaTool(98, 7);
    $json = (string) $tool->handle(new ToolRequest([
        'cliente'     => 'João Silva',
        'business_id' => 99,
        'user_id'     => 9,
        'itens'       => [['material' => 'lona', 'largura_m' => 3, 'altura_m' => 1.5, 'quantidade' => 2, 'acabamentos' => ['ilhós'], 'preco_unitario_m2' => 1.0]],
    ]));
    $r = json_decode($json, true);
    $ids = MotorPerguntarChatTool::cartoesDoResultado('OrcamentoPelaConversaTool', $json);

    expect($ids)->toHaveCount(1)->toBe($r['cartoes'])
        ->and(Tarefa::query()->findOrFail($ids[0])->business_id)->toBe(98)
        ->and(Tarefa::query()->findOrFail($ids[0])->rs_em_jogo)->toBe(451.6) // o preço da IA (1,00) não entrou
        ->and($r['resposta'])->toContain('Total: R$ 451,60')
        ->and($tool->permission())->toBe('Admin#98')
        ->and(opcGravados(98))->toBe(0);

    // Resposta de pedido de orçamento nunca é guardada nem reaproveitada (o preço é o de agora).
    $regra = app(RegraDaRespostaGuardada::class);
    expect($regra->podeUsar('quanto fica 10m² de adesivo vinil pra Gráfica Alfa?'))->toBeFalse()
        ->and($regra->podeGuardar('qualquer frase', [(object) ['name' => 'OrcamentoPelaConversaTool']]))->toBeFalse();
});

it('UC-JUNICA-39 · [T0] com a calculadora ao lado, o pedido guarda o rascunho e abre a calculadora: sem cartão e nada gravado', function () {
    $tabela = require base_path('database/migrations/2026_12_19_100000_create_jana_rascunhos_table.php');
    $tabela->up();
    try {
        // Sem chave desde 2026-12-17: com a tabela dos rascunhos, o pedido abre a calculadora ao lado.
        $json = (string) (new OrcamentoPelaConversaTool(98, 7))->handle(new ToolRequest([
            'cliente' => 'João Silva',
            'itens'   => [['material' => 'lona', 'descricao' => 'Banner', 'largura_m' => 3, 'altura_m' => 1.5, 'quantidade' => 2, 'acabamentos' => ['ilhós'], 'preco_unitario_m2' => 1.0]],
        ]));
        $r = json_decode($json, true);

        $rascunho = DB::table('jana_rascunhos')->where('business_id', 98)->where('user_id', 7)->where('estado', 'aberto')->first();
        expect($r['cartoes'])->toBe([])
            ->and($r['abrir'])->toBe(['tipo' => 'orcamento_grafica_novo', 'id' => (int) $rascunho->id])
            ->and($r['resposta'])->toContain('João Silva')->toContain('Nada foi gravado')->not->toContain('R$')
            ->and($r['lembrete'])->toContain('calculadora ao lado')
            // A conversa abre a calculadora sozinha: o `abrir` é lido do resultado da ferramenta, não do texto da IA.
            ->and(\Modules\Jana\Services\Ai\RegistrosCitados::doResultado('OrcamentoPelaConversaTool', $json))
            ->toBe([['tipo' => 'orcamento_grafica_novo', 'id' => (int) $rascunho->id, 'abrir' => true]])
            ->and(Tarefa::query()->count())->toBe(0)
            ->and(opcGravados(98))->toBe(0);

        // O rascunho guarda só ids, medidas e quantidades: o preço que a IA mandou (1,00) não entra.
        // Gravado em JSON, 3.0 m volta como 3 (sem casa decimal): a medida é a mesma.
        $itens = json_decode((string) $rascunho->campos, true)[0]['itens'];
        expect(json_decode((string) $rascunho->campos, true)[0]['cliente_id'])->toBe(30)
            ->and($itens)->toBe([[
                'material_id' => 1, 'descricao' => 'Banner', 'largura_m' => 3, 'altura_m' => 1.5, 'quantidade' => 2,
                'acabamentos' => [['acabamento_id' => 1]],
            ]]);

        // Dois caminhos para o mesmo valor: a calculadora (itens do rascunho + preço do cadastro de agora, como a tela
        // manda ao conferir) dá o total que o cartão daria. À mão: 9 m² × 50,00 + 2 ilhós × 0,80 = 451,60.
        $naTela = app(\Modules\ComunicacaoVisual\Services\OrcamentoCalculator::class)->calcular([
            'data_emissao' => now()->toDateString(), 'data_validade' => null, 'contato_id' => 30, 'vendedor_id' => 7, 'observacoes' => null,
            'itens' => array_map(fn (array $i) => $i + ['preco_unitario_m2' => 50.00], $itens),
        ], 98);
        $cv = app(OrcamentoPelaConversa::class);
        expect($naTela['total'])->toBe(451.6)
            ->and($cv->calcular(98, 30, 7, $cv->resolver(98, opcBanners()['itens'])['itens'])['total'])->toBe($naTela['total']);

        // Sem a tabela dos rascunhos (na dúvida), o pedido segue no cartão de sempre.
        $tabela->down();
        expect(opcMontarCartao(99, 9, ['cliente' => 'João Silva', 'itens' => [['material' => 'lona', 'largura_m' => 1, 'altura_m' => 1]]])['cartoes'])->toHaveCount(1);
    } finally {
        $tabela->down();
    }
});

/**
 * UC-JUNICA-64 — [T0] Aprovar o orçamento pelo WhatsApp do dono. Liga os avisos no WhatsApp da 98 e da 99,
 * com o canal FALSO (nada sai, nenhum número real) e a Jana FALSA: ela monta o orçamento como a ferramenta
 * faz e responde um total ERRADO, para provar que o dono recebe o texto do cartão, não o da IA. Com a
 * calculadora ao lado existindo (tabela dos rascunhos), para provar que pelo celular vale o cartão.
 */
function opcWhatsapp(): object
{
    config(['projectmgmt.motor.aviso_dono_celular' => true, 'projectmgmt.motor.codigo_whatsapp' => true,
        'projectmgmt.motor.codigo_whatsapp_minutos' => 30, 'projectmgmt.motor.codigo_whatsapp_erros' => 5]);
    DB::table('business')->where('id', 98)->update(['owner_id' => 7, 'time_zone' => 'America/Sao_Paulo']);
    DB::table('business')->where('id', 99)->update(['owner_id' => 9, 'time_zone' => 'America/Sao_Paulo']);
    foreach ([98, 99] as $biz) {
        \Modules\Forja\Entities\Motor\Politica::query()->updateOrCreate(['business_id' => $biz], ['ligado' => true, 'resumo_whatsapp' => true, 'hora_resumo' => '07:30']);
        foreach ([7, 8, 9] as $u) {
            \Illuminate\Support\Facades\RateLimiter::clear(\Modules\Forja\Services\Motor\Celular\CodigoDoCartao::chaveDoBloqueio($biz, $u));
        }
    }
    Schema::create('jana_conversas', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        $t->unsignedInteger('user_id');
        $t->string('titulo')->nullable();
        $t->string('status')->default('ativa');
        $t->timestamp('iniciada_em')->nullable();
        $t->timestamps();
    });
    Schema::create('jana_rascunhos', fn ($t) => $t->increments('id'));
    app()->instance(\App\Contracts\Chat\ChatAssistente::class, new class implements \App\Contracts\Chat\ChatAssistente
    {
        public function enviar(\App\User $user, int $businessId, string $texto, ?string $conversaId): ?array
        {
            app(OrcamentoNaConversa::class)->montar($businessId, (int) $user->id, opcBanners());

            return ['conversa_id' => (string) $conversaId, 'texto' => 'Pronto, o total ficou em 999,00.', 'criada_em' => null];
        }

        public function historico(\App\User $user, int $businessId, string $conversaId): ?array
        {
            return [];
        }
    });
    $canal = new class implements \App\Contracts\Atendimento\AvisaUsuarioWhatsapp
    {
        /** @var list<array{business_id: int, user_id: int, texto: string}> */
        public array $chamadas = [];

        public function avisarUsuario(int $businessId, int $userId, string $texto, string $gravado): array
        {
            $this->chamadas[] = ['business_id' => $businessId, 'user_id' => $userId, 'texto' => $texto];

            return ['enviado' => true, 'motivo' => null];
        }

        public function ultima(): string
        {
            return $this->chamadas === [] ? '' : $this->chamadas[count($this->chamadas) - 1]['texto'];
        }
    };
    app()->instance(\App\Contracts\Atendimento\AvisaUsuarioWhatsapp::class, $canal);

    return $canal;
}

function opcEscreve(int $biz, int $user, string $texto): void
{
    $antes = Bus::dispatched(RespostaDaJanaAoDonoJob::class)->count();
    app(\App\Contracts\Atendimento\RecebeMensagemDoDono::class)->mensagemDoDono($biz, $user, $texto);
    // A pergunta à Jana vai por job na fila (#12657) e o Bus está falso neste arquivo: roda aqui o que
    // esta mensagem despachou, como o worker faria.
    Bus::dispatched(RespostaDaJanaAoDonoJob::class)->slice($antes)->each(fn (RespostaDaJanaAoDonoJob $job) => app()->call([$job, 'handle']));
}

function opcCodigoNaResposta(string $resposta): string
{
    expect(preg_match('/responda ([A-Z2-9]{4}) \(vale até \d{2}:\d{2}\)/', $resposta, $m))->toBe(1);

    return $m[1];
}

it('UC-JUNICA-64 · [T0] pelo WhatsApp, o pedido vira o cartão com o texto exato e o código; o código grava o MESMO valor em rascunho', function () {
    $canal = opcWhatsapp();

    opcEscreve(98, 7, 'orçamento pro João Silva: 2 banners de lona 3x1,5m com ilhós');

    $t = Tarefa::query()->where('business_id', 98)->where('acao_tipo', OrcamentoPelaConversaAcao::ACAO)->sole();
    $cartao = opcCartao(98, $t);
    $resposta = $canal->ultima();
    expect($t->status)->toBe(Tarefa::PROPOSTA)
        ->and($resposta)->toContain('Só gravo depois do seu sim')->toContain(trim($cartao['mensagem']))->toContain('451,60')
        ->and($resposta)->not->toContain('999,00')
        ->and(DB::table('jana_rascunhos')->count())->toBe(0)
        ->and(opcGravados(98))->toBe(0);

    opcEscreve(98, 7, opcCodigoNaResposta($resposta));

    $t->refresh();
    $orc = DB::table('comvis_orcamentos')->where('business_id', 98)->sole();
    // Dois caminhos: a conta à mão (9 m² × 50,00 + 2 ilhós × 0,80, em reais) e o total do cartão que o dono leu.
    $mao = round(round(3 * 1.5 * 2 * 50.00, 2) + round(2 * 0.80, 2), 2);
    expect($t->status)->toBe(Tarefa::APROVADA)
        ->and($mao)->toBe(451.6)
        ->and((float) $orc->total)->toBe($mao)->toBe($cartao['campos']['total'])
        ->and((int) $orc->contato_id)->toBe(30)
        ->and($orc->status)->toBe('rascunho')
        ->and($canal->ultima())->toContain('Aprovado:')->toContain('gravado em rascunho')->toContain('451,60')->toContain('Nada foi enviado ao cliente');
    $recibo = DB::table('jana_acao_aprovacoes')->where('id', $t->aprovacao_id)->sole();
    expect((int) $recibo->business_id)->toBe(98)
        ->and(json_decode((string) $recibo->contexto, true))->toMatchArray(['origem' => DecisaoDoDono::ORIGEM_WHATSAPP, 'preparado_hash' => $cartao['hash']]);

    // Só ao dono, pelo canal falso: nada ao cliente.
    expect(array_unique(array_column($canal->chamadas, 'user_id')))->toBe([7]);
    Mail::assertNothingSent();
    Http::assertNothingSent();
});

it('UC-JUNICA-64 · [T0] preço mudado depois do código: nada é aprovado nem gravado', function () {
    $canal = opcWhatsapp();
    opcEscreve(98, 7, 'orçamento pro João Silva: 2 banners de lona 3x1,5m com ilhós');
    $codigo = opcCodigoNaResposta($canal->ultima());

    DB::table('comvis_materiais')->where('id', 1)->update(['preco_venda_m2' => 60.00]);
    opcEscreve(98, 7, $codigo);

    expect(Tarefa::query()->where('business_id', 98)->where('acao_tipo', OrcamentoPelaConversaAcao::ACAO)->sole()->status)->toBe(Tarefa::PROPOSTA)
        ->and(opcGravados(98))->toBe(0)
        ->and($canal->ultima())->toContain('Nada foi aprovado');
});

it('UC-JUNICA-64 · [T0] o código só vale do dono e na empresa dele', function () {
    $canal = opcWhatsapp();
    opcEscreve(98, 7, 'orçamento pro João Silva: 2 banners de lona 3x1,5m com ilhós');
    $codigo = opcCodigoNaResposta($canal->ultima());

    opcEscreve(98, 8, $codigo); // da 98, não é o dono
    opcEscreve(99, 9, $codigo); // o dono da outra empresa

    expect(Tarefa::query()->where('business_id', 98)->where('acao_tipo', OrcamentoPelaConversaAcao::ACAO)->sole()->status)->toBe(Tarefa::PROPOSTA)
        ->and(opcGravados(98))->toBe(0)->and(opcGravados(99))->toBe(0)
        ->and(array_column($canal->chamadas, 'user_id'))->not->toContain(8);
});
