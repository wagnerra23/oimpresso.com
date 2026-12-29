<?php

declare(strict_types=1);

use App\Contracts\Motor\CartoesDoTrabalho;
use App\Contracts\Producao\ProducaoDaVenda;
use App\Http\Controllers\Sells\ProducaoDaVendaController;
use App\Utils\ModuleUtil;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Auth\User as Autenticavel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\ComunicacaoVisual\Http\Controllers\CartoesDoOrcamentoController;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Http\Controllers\Motor\MotorController;
use Modules\Forja\Services\Motor\Acoes\ExecutorDeAcoes;
use Modules\Forja\Services\Motor\CartoesDoTrabalhoDoMotor;
use Modules\Forja\Services\Motor\DecisaoDoDono;
use Modules\Producao\Http\Controllers\CartoesDaOsController;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

uses(Tests\TestCase::class);

/**
 * Onda D do gerente de gabinete, parte 1 (UC-MOTOR-300..310): o dono decide o cartão do motor sem sair da
 * tela do trabalho — a gaveta da venda e do orçamento, a ficha da OS na Produção e o orçamento da gráfica.
 *
 * Dois passos, como no front (`CartoesNoTrabalho.tsx`): a tela lista os cartões do trabalho pelo contrato do
 * núcleo `App\Contracts\Motor\CartoesDoTrabalho` (`/sells/{id}/cartoes-do-gerente`,
 * `/producao/ordens/{id}/cartoes-do-gerente`, `/comunicacao-visual/orcamentos/{id}/cartoes-do-gerente`) e pede
 * ao motor o cartão completo pelos ids (`GET /forja/motor/cartoes-do-trabalho`); a decisão vai pelo
 * `POST /forja/motor/{id}/decidir` de sempre, com o mesmo recibo.
 *
 * Empresas 98 e 99 (nunca a 1 nem a 4). A empresa 99 tem venda, OS e orçamento com ids vizinhos, e o orçamento
 * da gráfica 70 da empresa 98 tem o mesmo número da venda 70, de propósito (ADR 0093 Tier 0). Tabelas de origem
 * sintéticas com as colunas lidas; as do motor pelas próprias migrations. Só roda no sqlite :memory:.
 * Segunda, 14/12/2026.
 *
 * @covers-us US-FORJA-014
 * @covers-us US-SELL-083
 */
function cdtMigrations(): array
{
    $dir = base_path('Modules/Forja/Database/Migrations/');

    return [
        require $dir.'2026_12_12_100000_create_forja_motor_tables.php',
        require $dir.'2026_12_12_200000_motor_fase2_objetivos_e_resumo.php',
        require $dir.'2026_12_12_300000_motor_fase3_execucao.php',
        require $dir.'2026_12_12_330000_motor_fase4_regras_do_dono.php',
        require $dir.'2026_12_13_100000_forja_motor_desfazer_aprovacao.php',
        require $dir.'2026_12_13_110000_forja_motor_degraus_de_confianca.php',
        require $dir.'2026_12_13_300000_motor_envio_por_tipo_de_destinatario.php',
    ];
}

function cdtDerrubar(): void
{
    foreach (array_reverse(cdtMigrations()) as $m) {
        $m->down();
    }
    foreach (['business', 'contacts', 'transactions', 'pcp_ordens', 'comvis_orcamentos', 'comvis_os', 'jana_acao_aprovacoes'] as $t) {
        Schema::dropIfExists($t);
    }
}

function cdtMontar(): void
{
    cdtDerrubar();
    foreach (cdtMigrations() as $m) {
        $m->up();
    }
    Schema::create('business', function ($t) {
        $t->increments('id');
        $t->string('name');
    });
    Schema::create('contacts', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        $t->string('name');
        $t->string('mobile')->nullable();
        $t->boolean('whatsapp_consent')->nullable();
        $t->timestamp('deleted_at')->nullable();
    });
    Schema::create('transactions', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        $t->string('type', 20);
        $t->string('status', 20)->default('draft');
        $t->string('invoice_no')->nullable();
        $t->unsignedInteger('contact_id')->nullable();
        $t->decimal('final_total', 14, 2)->default(0);
        $t->unsignedInteger('created_by')->nullable();
        $t->unsignedInteger('commission_agent')->nullable();
    });
    Schema::create('pcp_ordens', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedInteger('transaction_id')->nullable();
        $t->timestamp('pronta_em')->nullable();
    });
    Schema::create('comvis_orcamentos', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->string('numero', 20);
        $t->string('status', 20);
        $t->unsignedInteger('contato_id')->nullable();
        $t->decimal('total', 14, 2)->default(0);
        $t->date('data_validade')->nullable();
        $t->timestamp('deleted_at')->nullable();
    });
    Schema::create('comvis_os', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedBigInteger('orcamento_id')->nullable();
        $t->string('status_etapa', 30)->nullable();
        $t->timestamp('data_conclusao')->nullable();
        $t->timestamp('deleted_at')->nullable();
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

    DB::table('business')->insert([['id' => 98, 'name' => 'Gráfica Noventa e Oito'], ['id' => 99, 'name' => 'Gráfica Noventa e Nove']]);
    DB::table('contacts')->insert([
        ['id' => 10, 'business_id' => 98, 'name' => 'Ana Souza', 'mobile' => '(48) 99999-1234', 'whatsapp_consent' => null, 'deleted_at' => null],
        ['id' => 20, 'business_id' => 99, 'name' => 'Cliente da Outra', 'mobile' => '48977776666', 'whatsapp_consent' => null, 'deleted_at' => null],
    ]);
    // Venda 70 da empresa 98 com as OP 5 e 6; venda 71 da empresa 99 com a OP 9.
    DB::table('transactions')->insert([
        ['id' => 70, 'business_id' => 98, 'type' => 'sell', 'status' => 'draft', 'invoice_no' => 'V-70', 'contact_id' => 10, 'final_total' => 100, 'created_by' => 7, 'commission_agent' => null],
        ['id' => 71, 'business_id' => 99, 'type' => 'sell', 'status' => 'draft', 'invoice_no' => 'V-71', 'contact_id' => 20, 'final_total' => 100, 'created_by' => 7, 'commission_agent' => null],
    ]);
    DB::table('pcp_ordens')->insert([
        ['id' => 5, 'business_id' => 98, 'transaction_id' => 70, 'pronta_em' => null],
        ['id' => 6, 'business_id' => 98, 'transaction_id' => 70, 'pronta_em' => null],
        ['id' => 9, 'business_id' => 99, 'transaction_id' => 71, 'pronta_em' => null],
    ]);
    // Orçamento da gráfica 70 da empresa 98 (mesmo número da venda 70, outra tabela) com a OS 40; o 72 foi
    // apagado; o 73 é da empresa 99, com a OS 41.
    DB::table('comvis_orcamentos')->insert([
        ['id' => 70, 'business_id' => 98, 'numero' => 'ORC-70', 'status' => 'enviado', 'contato_id' => 10, 'total' => 100, 'data_validade' => null, 'deleted_at' => null],
        ['id' => 72, 'business_id' => 98, 'numero' => 'ORC-72', 'status' => 'enviado', 'contato_id' => 10, 'total' => 100, 'data_validade' => null, 'deleted_at' => '2026-12-10 10:00:00'],
        ['id' => 73, 'business_id' => 99, 'numero' => 'ORC-73', 'status' => 'enviado', 'contato_id' => 20, 'total' => 100, 'data_validade' => null, 'deleted_at' => null],
    ]);
    DB::table('comvis_os')->insert([
        ['id' => 40, 'business_id' => 98, 'orcamento_id' => 70, 'status_etapa' => 'impressao', 'data_conclusao' => null, 'deleted_at' => null],
        ['id' => 41, 'business_id' => 99, 'orcamento_id' => 73, 'status_etapa' => 'impressao', 'data_conclusao' => null, 'deleted_at' => null],
    ]);
}

/** @param  array<string, mixed>  $extra */
function cdtTarefa(int $biz, string $acao, string $chave, array $explicacao, array $extra = []): Tarefa
{
    // chave única (empresa, ciclo, ação, chave): cada tarefa do teste num dia diferente
    static $dia = 0;
    $dia++;

    return Tarefa::query()->create(array_merge([
        'business_id'  => $biz,
        'ciclo_data'   => Carbon::parse('2026-11-01')->addDays($dia)->toDateString(),
        'objetivo'     => 'entrega',
        'acao_tipo'    => $acao,
        'acao_chave'   => $acao.':teste',
        'chave'        => $chave,
        'titulo'       => 'Cartão '.$acao.' '.$chave.' da empresa '.$biz,
        'explicacao'   => $explicacao,
        'rs_em_jogo'   => 100.0,
        'chance'       => 0.5,
        'urgencia'     => 1.2,
        'minutos_dono' => 3,
        'risco'        => 0.1,
        'pontuacao'    => 50.0,
        'grupo'        => Tarefa::GRUPO_TRATADO,
        'aviso'        => 'lista',
        'status'       => Tarefa::PROPOSTA,
    ], $extra));
}

/** Atraso de uma OS (do PCP ou da gráfica), como o `OsAtrasadaFonte` grava. */
function cdtAtraso(int $biz, int $os, string $tipo = 'pcp_ordem', array $extra = []): Tarefa
{
    $chave = $tipo === 'pcp_ordem' ? 'op:'.$os : 'os:'.$os;

    return cdtTarefa($biz, 'avisar_atraso_os', $chave, [
        'os_tipo' => $tipo, 'os_id' => $os, 'numero' => 'OP '.$os, 'cliente' => $biz === 98 ? 'Ana Souza' : 'Cliente da Outra',
        'cliente_id' => $biz === 98 ? 10 : 20, 'prazo' => '2026-12-10', 'atraso' => 'atrasada', 'dias_atraso' => 4, 'etapa' => 'Impressão', 'valor' => 100.0,
    ], $extra);
}

/** Orçamento parado (da venda ou da gráfica), como o `OrcamentoParadoFonte` grava. */
function cdtOrcamento(int $biz, int $id, string $origem = 'venda', array $extra = []): Tarefa
{
    $chave = $origem === 'venda' ? 'orcamento_venda:'.$id : 'orcamento:'.$id;

    return cdtTarefa($biz, 'lembrar_orcamento', $chave, [
        'origem' => $origem, 'orcamento_id' => $id, 'numero' => 'ORC-'.$id, 'cliente_id' => $biz === 98 ? 10 : 20, 'dias_parado' => 5, 'expira_em_dias' => null,
    ], array_merge(['objetivo' => 'vendas'], $extra));
}

/**
 * Usuário de mentira (o Spatie não existe no sqlite deste teste): papéis do motor e permissões das telas.
 *
 * @param  list<string>  $papeis
 * @param  list<string>  $permissoes
 */
function cdtUsuario(array $papeis, array $permissoes = ['direct_sell.view', 'producao.access', 'comvis.orcamento.view'], bool $superadmin = false): Autenticavel
{
    $u = new class extends Autenticavel
    {
        /** @var list<string> */
        public array $papeis = [];

        /** @var list<string> */
        public array $permissoes = [];

        public bool $superadmin = false;

        public function hasRole(string $papel): bool
        {
            return in_array($papel, $this->papeis, true);
        }

        public function can($abilities, $arguments = []): bool
        {
            return $abilities === 'superadmin' ? $this->superadmin : in_array($abilities, $this->permissoes, true);
        }
    };
    $u->papeis = $papeis;
    $u->permissoes = $permissoes;
    $u->superadmin = $superadmin;
    $u->setAttribute('id', 7);

    return $u;
}

function cdtDono(int $biz = 98): Autenticavel
{
    return cdtUsuario(['Admin#'.$biz]);
}

/** @param  array<string, mixed>  $dados */
function cdtReq(string $uri, string $metodo, array $dados, int $biz, Autenticavel $user): Request
{
    $req = Request::create($uri, $metodo, $dados);
    $sessao = app('session')->driver();
    $sessao->put('user.business_id', $biz);
    $sessao->forget('errors');
    $req->setLaravelSession($sessao);
    $req->setUserResolver(fn () => $user);

    return $req;
}

/** Roda a chamada e devolve o JSON, ou o código do abort. */
function cdtChamar(callable $chamada): array|int
{
    try {
        /** @var JsonResponse $r */
        $r = $chamada();

        return (array) $r->getData(true);
    } catch (HttpExceptionInterface $e) {
        return $e->getStatusCode();
    }
}

/** Passo 1 na gaveta da venda: `GET /sells/{id}/cartoes-do-gerente`. */
function cdtDaVenda(int $venda, ?Autenticavel $user = null, int $biz = 98): array|int
{
    $req = cdtReq('/sells/'.$venda.'/cartoes-do-gerente', 'GET', [], $biz, $user ?? cdtDono($biz));

    return cdtChamar(fn () => app(ProducaoDaVendaController::class)->cartoes($req, $venda, app(ProducaoDaVenda::class), app(CartoesDoTrabalho::class)));
}

/** Passo 1 na ficha da OS: `GET /producao/ordens/{id}/cartoes-do-gerente`. */
function cdtDaOs(int $os, ?Autenticavel $user = null, int $biz = 98): array|int
{
    $req = cdtReq('/producao/ordens/'.$os.'/cartoes-do-gerente', 'GET', [], $biz, $user ?? cdtDono($biz));

    return cdtChamar(fn () => app(CartoesDaOsController::class)->index($req, $os, app(CartoesDoTrabalho::class)));
}

/** Passo 1 no orçamento da gráfica: `GET /comunicacao-visual/orcamentos/{id}/cartoes-do-gerente`. */
function cdtDoOrcamento(int $orcamento, ?Autenticavel $user = null, int $biz = 98): array|int
{
    $req = cdtReq('/comunicacao-visual/orcamentos/'.$orcamento.'/cartoes-do-gerente', 'GET', [], $biz, $user ?? cdtDono($biz));

    return cdtChamar(fn () => app(CartoesDoOrcamentoController::class)->index($req, $orcamento, app(CartoesDoTrabalho::class)));
}

/**
 * Passo 2: `GET /forja/motor/cartoes-do-trabalho?ids[]=`.
 *
 * @param  list<int>  $ids
 */
function cdtDoMotor(array $ids, ?Autenticavel $user = null, int $biz = 98): array|int
{
    $req = cdtReq('/forja/motor/cartoes-do-trabalho', 'GET', ['ids' => $ids], $biz, $user ?? cdtDono($biz));

    return cdtChamar(fn () => app(MotorController::class)->cartoesDoTrabalho($req));
}

/**
 * A decisão, pelo mesmo `POST /forja/motor/{id}/decidir` da tela do motor. Devolve o erro que a tela
 * mostraria no cartão (null = deu certo) ou o código do abort.
 *
 * @param  array<string, mixed>  $dados
 */
function cdtDecidir(int $tarefa, array $dados, ?Autenticavel $user = null, int $biz = 98): ?string
{
    $req = cdtReq('/forja/motor/'.$tarefa.'/decidir', 'POST', $dados, $biz, $user ?? cdtDono($biz));
    try {
        app(MotorController::class)->decidir($req, $tarefa, app(DecisaoDoDono::class));
    } catch (HttpExceptionInterface $e) {
        return 'HTTP '.$e->getStatusCode();
    }
    $erros = app('session')->driver()->get('errors');

    return $erros?->getBag('default')->first('decisao') ?: null;
}

/** O recibo da aprovação no livro da Jana. */
function cdtRecibo(Tarefa $t): array
{
    $r = DB::table('jana_acao_aprovacoes')->where('id', $t->refresh()->aprovacao_id)->first();

    return $r === null ? [] : ['business_id' => (int) $r->business_id, 'user_id' => (int) $r->user_id, 'acao_key' => (string) $r->acao_key, 'previa' => (string) $r->previa, 'contexto' => json_decode((string) $r->contexto, true)];
}

beforeEach(function () {
    if (config('database.default') !== 'sqlite') {
        $this->markTestSkipped('tabelas sintéticas só no sqlite :memory:');
    }
    Carbon::setTestNow(Carbon::parse('2026-12-14 13:00:00', 'UTC'));
    config(['projectmgmt.motor.envio_cliente' => false]);
    // O pacote da Produção (assinatura) não existe no sqlite: a empresa tem o módulo.
    app()->instance(ModuleUtil::class, new class extends ModuleUtil
    {
        public function hasThePermissionInSubscription($business_id, $permission, $callback_function = null)
        {
            return $permission === 'producao_module';
        }
    });
    cdtMontar();
});

afterEach(function () {
    Carbon::setTestNow();
    if (config('database.default') === 'sqlite') {
        cdtDerrubar();
    }
});

it('UC-MOTOR-300 · UC-SH-06 · na gaveta da venda o dono recebe o cartão inteiro, com a mensagem exata e o hash que aprova', function () {
    $atraso = cdtAtraso(98, 6, extra: ['pontuacao' => 90.0]);
    $orc = cdtOrcamento(98, 70, extra: ['pontuacao' => 10.0]);
    $esperado = app(ExecutorDeAcoes::class)->acao('avisar_atraso_os')->preparar(98, $atraso);

    $lista = cdtDaVenda(70);
    expect(array_column($lista['cartoes'], 'id'))->toBe([$orc->id, $atraso->id]);

    $m = cdtDoMotor(array_column($lista['cartoes'], 'id'));
    expect(array_column($m['cartoes'], 'id'))->toBe([$orc->id, $atraso->id]) // a ordem é a da tela
        ->and($m['envio_ligado'])->toBeFalse()
        ->and(array_column($m['motivos_recusa'], 'chave'))->toContain('outro');

    $c = $m['cartoes'][1];
    expect($c['status'])->toBe('proposta')
        ->and($c['acao'])->toBe('avisar_atraso_os')
        ->and($c['estado']['chave'])->toBe('proposta')
        ->and($c['mensagem']['status'])->toBe('pronto')
        ->and($c['mensagem']['texto'])->toBe($esperado['mensagem'])
        ->and($c['mensagem']['texto'])->toContain('OP 6')
        ->and($c['mensagem']['hash'])->toBe($esperado['hash'])
        ->and($c['mensagem']['destinatario'])->toBe(['nome' => 'Ana Souza', 'celular' => '(••) •••••-1234']);

    // id repetido sai uma vez; mais de 10 ids de uma vez é recusado
    expect(array_column(cdtDoMotor([$atraso->id, $atraso->id])['cartoes'], 'id'))->toBe([$atraso->id]);
    expect(fn () => app(MotorController::class)->cartoesDoTrabalho(cdtReq('/forja/motor/cartoes-do-trabalho', 'GET', ['ids' => range(1, 11)], 98, cdtDono())))
        ->toThrow(ValidationException::class);
});

it('UC-MOTOR-301 · aprovar na tela do trabalho grava o mesmo recibo que a tela do motor, e o cartão mostra em que pé ficou', function () {
    $doTrabalho = cdtAtraso(98, 5);
    $doMotor = cdtAtraso(98, 6);

    // Pela gaveta: o hash veio do cartão que a tela do trabalho mostrou.
    $visto = cdtDoMotor([$doTrabalho->id])['cartoes'][0]['mensagem'];
    expect(cdtDecidir($doTrabalho->id, ['decisao' => 'aprovar', 'preparado_hash' => $visto['hash']]))->toBeNull();

    // Pela tela do motor: o hash da mensagem que o motor monta para o cartão dele.
    $hashDoMotor = app(ExecutorDeAcoes::class)->acao('avisar_atraso_os')->preparar(98, $doMotor)['hash'];
    expect(cdtDecidir($doMotor->id, ['decisao' => 'aprovar', 'preparado_hash' => $hashDoMotor]))->toBeNull();

    $a = cdtRecibo($doTrabalho);
    $b = cdtRecibo($doMotor);
    expect($doTrabalho->refresh()->status)->toBe(Tarefa::APROVADA)
        ->and($doTrabalho->decidida_por)->toBe(7)
        ->and($a['business_id'])->toBe(98)
        ->and($a['user_id'])->toBe(7)
        ->and($a['acao_key'])->toBe('forja_motor.avisar_atraso_os')
        ->and($a['previa'])->toBe($visto['texto'])
        ->and($a['contexto']['preparado_hash'])->toBe($visto['hash'])
        ->and($a['contexto'])->not->toHaveKey('origem') // tela do computador, como a do motor
        ->and(array_keys($a['contexto']))->toBe(array_keys($b['contexto']))
        ->and($a['acao_key'])->toBe($b['acao_key']);

    // O cartão não some: relido, mostra que foi aprovado e em que pé está (o texto aprovado está no recibo;
    // a tarefa só guarda a mensagem quando o executor roda).
    $depois = cdtDoMotor([$doTrabalho->id])['cartoes'][0];
    expect($depois['status'])->toBe('aprovada')
        ->and($depois['estado'])->not->toBeNull()
        ->and($depois['estado']['chave'])->not->toBe('proposta');

    // Decidir de novo o mesmo cartão: recusado, sem segundo recibo.
    expect(cdtDecidir($doTrabalho->id, ['decisao' => 'aprovar', 'preparado_hash' => $visto['hash']]))->toBe('Esta tarefa já foi decidida ou expirou.')
        ->and(DB::table('jana_acao_aprovacoes')->count())->toBe(2);
});

it('UC-MOTOR-302 · o texto editado na tela do trabalho é o que vale; hash de mensagem que mudou não aprova nada', function () {
    $t = cdtAtraso(98, 5);
    $visto = cdtDoMotor([$t->id])['cartoes'][0]['mensagem'];
    $editado = str_replace('Assim que ficar pronto, avisamos por aqui.', 'Assim que ficar pronto, eu mesmo aviso você.', $visto['texto']);
    expect($editado)->not->toBe($visto['texto']);

    // hash de outra mensagem (o que a tela mostrou não é o que sairia): nada é aprovado
    expect(cdtDecidir($t->id, ['decisao' => 'aprovar', 'preparado_hash' => str_repeat('a', 64)]))->toBe(DecisaoDoDono::MENSAGEM_MUDOU)
        ->and($t->refresh()->status)->toBe(Tarefa::PROPOSTA)
        ->and(DB::table('jana_acao_aprovacoes')->count())->toBe(0);

    // o texto do dono, com o hash do texto do sistema que ele viu
    expect(cdtDecidir($t->id, ['decisao' => 'aprovar', 'preparado_hash' => $visto['hash'], 'mensagem' => $editado]))->toBeNull();

    $r = cdtRecibo($t);
    expect($t->refresh()->status)->toBe(Tarefa::APROVADA)
        ->and($r['previa'])->toBe($editado)
        ->and($r['contexto']['mensagem_aprovada'])->toBe($editado)
        ->and($r['contexto']['hash_sistema'])->toBe($visto['hash'])
        ->and($r['contexto']['preparado_hash'])->not->toBe($visto['hash']); // o hash do texto do dono

    // é o texto do recibo que o executor manda (ExecutorDeAcoes lê `mensagem_aprovada`)
    expect(cdtDoMotor([$t->id])['cartoes'][0]['status'])->toBe('aprovada');
});

it('UC-MOTOR-303 · parquear e recusar com motivo na tela do trabalho, como na tela do motor', function () {
    $parquear = cdtAtraso(98, 5);
    $recusar = cdtAtraso(98, 6);

    expect(cdtDecidir($parquear->id, ['decisao' => 'parquear']))->toBeNull()
        ->and($parquear->refresh()->status)->toBe(Tarefa::PARQUEADA)
        ->and(cdtDoMotor([$parquear->id])['cartoes'][0]['estado']['chave'])->toBe('parqueada');

    // recusar sem dizer por quê: não passa, o cartão continua esperando
    expect(cdtDecidir($recusar->id, ['decisao' => 'recusar', 'motivo_tipo' => 'outro', 'motivo' => '']))->toBe('Recusar pede um motivo: é ele que ensina o motor.')
        ->and($recusar->refresh()->status)->toBe(Tarefa::PROPOSTA);

    expect(cdtDecidir($recusar->id, ['decisao' => 'recusar', 'motivo_tipo' => 'outro', 'motivo' => 'Cliente já sabe do atraso']))->toBeNull();
    $recusar->refresh();
    $c = cdtDoMotor([$recusar->id])['cartoes'][0];
    expect($recusar->status)->toBe(Tarefa::RECUSADA)
        ->and($recusar->motivo)->toBe('Cliente já sabe do atraso')
        ->and($recusar->explicacao['recusa']['tipo'])->toBe('outro')
        ->and($c['estado']['chave'])->toBe('recusada')
        ->and(DB::table('jana_acao_aprovacoes')->count())->toBe(0); // só aprovar grava recibo
});

it('UC-MOTOR-304 · outra empresa não vê nem decide o cartão, nem com o mesmo número de venda, OS ou orçamento', function () {
    $da98 = cdtAtraso(98, 5);
    $da99 = cdtAtraso(99, 9);
    $orc99 = cdtOrcamento(99, 71);
    cdtAtraso(99, 41, 'comvis_os');

    // a tela do trabalho de outra empresa: 404, sem confirmar que o id existe
    expect(cdtDaVenda(71))->toBe(404)
        ->and(cdtDaOs(9))->toBe(404)
        ->and(cdtDoOrcamento(73))->toBe(404)
        ->and(cdtDoOrcamento(72))->toBe(404) // apagado
        ->and(cdtDaOs(999))->toBe(404);

    // o motor não devolve cartão de outra empresa, mesmo pedido pelo id
    expect(cdtDoMotor([$da99->id, $da98->id])['cartoes'])->toHaveCount(1)
        ->and(cdtDoMotor([$da99->id])['cartoes'])->toBe([]);

    // decidir o cartão da outra empresa: não acha (404 na rota), e o cartão fica como estava
    expect(fn () => cdtDecidir($da99->id, ['decisao' => 'parquear']))->toThrow(ModelNotFoundException::class);
    expect($da99->refresh()->status)->toBe(Tarefa::PROPOSTA)
        ->and($da99->decidida_por)->toBeNull();

    // a empresa 99 vê o dela: o atraso da OP 9 e o orçamento parado da venda 71, que originou a OP
    expect(array_column(cdtDaOs(9, cdtDono(99), 99)['cartoes'], 'id'))->toBe([$da99->id, $orc99->id])
        ->and(array_column(cdtDoMotor([$da99->id], cdtDono(99), 99)['cartoes'], 'id'))->toBe([$da99->id]);
});

it('UC-MOTOR-305 · quem não é dono não vê o cartão nem decide; o superadmin vê', function () {
    $t = cdtAtraso(98, 5);
    $vendedor = cdtUsuario([]);
    $donoDaOutra = cdtUsuario(['Admin#99']);

    // a tela do trabalho devolve lista vazia: nada aparece
    expect(cdtDaVenda(70, $vendedor)['cartoes'])->toBe([])
        ->and(cdtDaOs(5, $vendedor)['cartoes'])->toBe([])
        ->and(cdtDoOrcamento(70, $vendedor)['cartoes'])->toBe([])
        ->and(cdtDaVenda(70, $donoDaOutra)['cartoes'])->toBe([]);

    // o motor recusa o cartão completo e a decisão
    expect(cdtDoMotor([$t->id], $vendedor))->toBe(403)
        ->and(cdtDoMotor([$t->id], $donoDaOutra))->toBe(403)
        ->and(cdtDecidir($t->id, ['decisao' => 'parquear'], $vendedor))->toBe('HTTP 403')
        ->and($t->refresh()->status)->toBe(Tarefa::PROPOSTA);

    // superadmin vê e pode decidir, como na tela do motor
    $super = cdtUsuario([], ['direct_sell.view', 'producao.access', 'comvis.orcamento.view'], true);
    expect(array_column(cdtDaOs(5, $super)['cartoes'], 'id'))->toBe([$t->id])
        ->and(array_column(cdtDoMotor([$t->id], $super)['cartoes'], 'id'))->toBe([$t->id]);
});

it('UC-MOTOR-306 · o grupo de controle nunca aparece na tela do trabalho, nem pedido pelo id', function () {
    $controle = cdtAtraso(98, 5, extra: ['grupo' => Tarefa::GRUPO_CONTROLE, 'status' => Tarefa::CONTROLE]);
    $expirada = cdtAtraso(98, 5, extra: ['status' => Tarefa::EXPIRADA]);
    $tratada = cdtAtraso(98, 5);

    expect(array_column(cdtDaOs(5)['cartoes'], 'id'))->toBe([$tratada->id])
        ->and(array_column(cdtDaVenda(70)['cartoes'], 'id'))->toBe([$tratada->id])
        ->and(cdtDoMotor([$controle->id, $expirada->id])['cartoes'])->toBe([])
        ->and(array_column(cdtDoMotor([$controle->id, $tratada->id])['cartoes'], 'id'))->toBe([$tratada->id]);

    // e decidir o controle pela rota não acha a tarefa como proposta
    expect(cdtDecidir($controle->id, ['decisao' => 'parquear']))->toBe('Esta tarefa já foi decidida ou expirou.')
        ->and($controle->refresh()->status)->toBe(Tarefa::CONTROLE);
});

it('UC-MOTOR-307 · UC-PCOSF-11 · na ficha da OS vêm os cartões da OS e da venda que a originou, e só eles', function () {
    $daOs = cdtAtraso(98, 5, extra: ['pontuacao' => 90.0]);
    $daVenda = cdtOrcamento(98, 70, extra: ['pontuacao' => 10.0]);
    $outraOs = cdtAtraso(98, 6); // OS irmã da mesma venda: é da ficha dela, não desta
    $aprovada = cdtAtraso(98, 5, extra: ['status' => Tarefa::APROVADA, 'decidida_em' => '2026-12-13 12:00:00']);

    $c = cdtDaOs(5)['cartoes'];
    expect(array_column($c, 'id'))->toBe([$daOs->id, $daVenda->id, $aprovada->id]) // propostas antes da aprovada
        ->and($c[0]['origem'])->toBe('op')
        ->and($c[0]['ref_id'])->toBe(5)
        ->and($c[1]['origem'])->toBe('venda')
        ->and($c[1]['ref_id'])->toBe(70)
        ->and(array_column($c, 'id'))->not->toContain($outraOs->id);

    // os cartões listados viram cartões completos no motor, e decidir na ficha usa o mesmo POST
    $m = cdtDoMotor(array_column($c, 'id'));
    expect(array_column($m['cartoes'], 'id'))->toBe([$daOs->id, $daVenda->id, $aprovada->id])
        ->and(cdtDecidir($daOs->id, ['decisao' => 'aprovar', 'preparado_hash' => $m['cartoes'][0]['mensagem']['hash']]))->toBeNull()
        ->and(cdtRecibo($daOs)['contexto']['preparado_hash'])->toBe($m['cartoes'][0]['mensagem']['hash']);

    // OS sem venda: só os da OS
    DB::table('pcp_ordens')->insert(['id' => 8, 'business_id' => 98, 'transaction_id' => null, 'pronta_em' => null]);
    $semVenda = cdtAtraso(98, 8);
    expect(array_column(cdtDaOs(8)['cartoes'], 'id'))->toBe([$semVenda->id]);

    // portões da Ficha: sem producao.access, ou sem o módulo no pacote, 403
    expect(cdtDaOs(5, cdtUsuario(['Admin#98'], ['direct_sell.view'])))->toBe(403);
    app()->instance(ModuleUtil::class, new class extends ModuleUtil
    {
        public function hasThePermissionInSubscription($business_id, $permission, $callback_function = null)
        {
            return false;
        }
    });
    expect(cdtDaOs(5))->toBe(403);
});

it('UC-MOTOR-308 · UC-CVGER-01 · no orçamento da gráfica vêm os cartões dele e das OS dele; a venda de mesmo número não entra', function () {
    $doOrc = cdtOrcamento(98, 70, 'grafica', ['pontuacao' => 90.0]);
    $daOs = cdtAtraso(98, 40, 'comvis_os', ['pontuacao' => 10.0]);
    $daVenda = cdtOrcamento(98, 70); // orcamento_venda:70, outra tabela com o mesmo número
    $opMesmoNumero = cdtAtraso(98, 40); // op:40, OS do PCP com o mesmo número da OS da gráfica

    $c = cdtDoOrcamento(70)['cartoes'];
    expect(array_column($c, 'id'))->toBe([$doOrc->id, $daOs->id])
        ->and($c[0]['origem'])->toBe('orcamento_grafica')
        ->and($c[0]['proposta'])->toBe('Lembrar o cliente do orçamento')
        ->and($c[1]['origem'])->toBe('os_grafica')
        ->and($c[1]['ref_id'])->toBe(40)
        ->and(array_column($c, 'id'))->not->toContain($daVenda->id)
        ->and(array_column($c, 'id'))->not->toContain($opMesmoNumero->id);

    // e a gaveta da venda 70 não mostra o orçamento da gráfica 70
    expect(array_column(cdtDaVenda(70)['cartoes'], 'id'))->toBe([$daVenda->id]);

    // o contrato direto: cada origem só casa com a sua chave E a sua explicação
    $motor = app(CartoesDoTrabalhoDoMotor::class);
    cdtTarefa(98, 'lembrar_orcamento', 'orcamento:70', ['origem' => 'venda', 'orcamento_id' => 70]);
    cdtTarefa(98, 'avisar_atraso_os', 'os:40', ['os_tipo' => 'pcp_ordem', 'os_id' => 40]);
    expect(array_column($motor->cartoes(98, cdtDono(), 'orcamento_grafica', 70), 'id'))->toBe([$doOrc->id])
        ->and(array_column($motor->cartoes(98, cdtDono(), 'os_grafica', 40), 'id'))->toBe([$daOs->id])
        ->and($motor->cartoes(98, cdtUsuario([]), 'os_grafica', 40))->toBe([]);

    // o cartão do orçamento da gráfica vem inteiro do motor, com a mensagem pronta
    $m = cdtDoMotor([$doOrc->id])['cartoes'][0];
    expect($m['mensagem']['status'])->toBe('pronto')
        ->and($m['mensagem']['texto'])->toContain('ORC-70');

    // portão de abrir orçamento: sem permissão de orçamento, 403
    expect(cdtDoOrcamento(70, cdtUsuario(['Admin#98'], ['producao.access'])))->toBe(403);
});

it('UC-MOTOR-309 · uma decisão só, no componente do motor, usada no título, na gaveta da venda, na ficha da OS e no orçamento da gráfica', function () {
    $dir = base_path('Modules/Forja/Resources/js/Pages/Forja/Motor/_components/');
    $decisao = (string) file_get_contents($dir.'DecisaoDoCartao.tsx');
    $titulo = (string) file_get_contents($dir.'CartaoNoTitulo.tsx');
    $trabalho = (string) file_get_contents($dir.'CartoesNoTrabalho.tsx');

    // a decisão mora num lugar só: o POST do motor com o hash do que a pessoa viu e o texto editado
    expect($decisao)->toContain('/forja/motor/${c.id}/decidir')
        ->and($decisao)->toContain('preparado_hash')
        ->and($decisao)->toContain("mensagem: decisao === 'aprovar' && editada ? texto : null")
        ->and($decisao)->toContain("motivo_tipo: decisao === 'recusar'")
        ->and($decisao)->not->toContain('/envio');
    foreach (['CartaoNoTitulo' => $titulo, 'CartoesNoTrabalho' => $trabalho] as $nome => $src) {
        expect($src)->toContain("import DecisaoDoCartao from './DecisaoDoCartao'")
            // um needle por assert: no Pest 4 cada argumento de toContain é um texto a procurar, e a
            // frase de mensagem (que nunca está no fonte) tornava este `not` sempre verde. ({$nome}
            // não decide sozinho.)
            ->and($src)->not->toContain('router.post')
            ->and($src)->not->toContain('preparado_hash');
    }
    expect($trabalho)->toContain('/forja/motor/cartoes-do-trabalho');

    // as três telas do trabalho usam o mesmo componente, cada uma com o endereço dela
    $telas = [
        'resources/js/Pages/Sells/_components/sale-sheet/CartaoDoGerente.tsx'          => '/sells/${transactionId}/cartoes-do-gerente',
        'Modules/Producao/Resources/js/Pages/Producao/_components/FichaDaOs.tsx'       => '/producao/ordens/${os.id}/cartoes-do-gerente',
        'resources/js/Pages/ComunicacaoVisual/Index.tsx'                               => '/comunicacao-visual/orcamentos/${salvo.id}/cartoes-do-gerente',
    ];
    foreach ($telas as $arq => $fonte) {
        $src = (string) file_get_contents(base_path($arq));
        expect($src)->toContain('Forja/Resources/js/Pages/Forja/Motor/_components/CartoesNoTrabalho')
            ->and($src)->toContain($fonte)
            ->and($src)->not->toContain('preparado_hash');
    }
    expect((string) file_get_contents(base_path('resources/js/Pages/Sells/_components/SaleSheet.tsx')))->toContain('<CartaoDoGerente transactionId={data.id} enabled={open} />');

    // o PHP da Produção e da Comunicação Visual não conhece o motor: só o contrato do núcleo
    foreach (['Modules/Producao/Http/Controllers/CartoesDaOsController.php', 'Modules/ComunicacaoVisual/Http/Controllers/CartoesDoOrcamentoController.php', 'app/Support/Motor/CartoesDoTrabalhoJuntos.php'] as $arq) {
        $src = (string) file_get_contents(base_path($arq));
        expect($src)->toContain('use App\Contracts\Motor\CartoesDoTrabalho;')
            ->and($src)->not->toContain('Modules\Forja');
    }
});

it('UC-MOTOR-310 · as rotas novas são de quem está logado, e o cartão inteiro só sai pelo portão do dono', function () {
    $rotas = [
        'forja.motor.cartoes-do-trabalho'                    => ['forja/motor/cartoes-do-trabalho', MotorController::class.'@cartoesDoTrabalho'],
        'producao.ordens.cartoes-do-gerente'                 => ['producao/ordens/{id}/cartoes-do-gerente', CartoesDaOsController::class.'@index'],
        'comunicacao-visual.orcamento.cartoes-do-gerente'    => ['comunicacao-visual/orcamentos/{id}/cartoes-do-gerente', CartoesDoOrcamentoController::class.'@index'],
    ];
    foreach ($rotas as $nome => [$uri, $acao]) {
        $rota = Route::getRoutes()->getByName($nome);
        expect($rota)->not->toBeNull("rota {$nome}")
            ->and($rota->uri())->toBe($uri)
            ->and($rota->methods())->toContain('GET')
            ->and($rota->getActionName())->toBe($acao)
            ->and($rota->gatherMiddleware())->toContain('auth')->toContain('SetSessionData');
    }

    $src = (string) file_get_contents(base_path('Modules/Forja/Http/Controllers/Motor/MotorController.php'));
    expect(preg_match('/public function cartoesDoTrabalho\(.*?\n    \}/s', $src, $m))->toBe(1)
        // ADR 0506: o dono ou quem responde por alguma área; cada cartão passa por podeDecidir.
        ->and($m[0])->toContain('$this->empresaDeQuemDecide($request)')
        ->and($m[0])->toContain('podeDecidir(')
        ->and($m[0])->toContain("->where('grupo', Tarefa::GRUPO_TRATADO)")
        ->and($m[0])->toContain("->where('business_id', \$businessId)");

    // sem empresa na sessão: 403 mesmo para o dono
    expect(cdtDoMotor([1], cdtDono(), 0))->toBe(403);
});
