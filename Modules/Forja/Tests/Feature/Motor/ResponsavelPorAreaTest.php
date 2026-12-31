<?php

declare(strict_types=1);

use App\Support\Plataforma\PlanoDaJana;
use Illuminate\Foundation\Auth\User as Autenticavel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Http\Controllers\Motor\MotorController;
use App\Contracts\Atendimento\AvisaUsuarioWhatsapp;
use App\Contracts\Motor\TelaDoDono;
use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\Politica;
use Modules\Forja\Services\Motor\CartaoDoTitulo;
use Modules\Forja\Services\Motor\Celular\AvisoAoResponsavel;
use Modules\Forja\Services\Motor\DecisaoDoDono;
use Modules\Forja\Services\Motor\PainelDoDono;
use Modules\Forja\Services\Motor\ResponsaveisDoMotor;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

uses(Tests\TestCase::class);

/**
 * Tarefa do motor com responsável por área (ADR 0506, UC-MOTOR-500 a 506).
 *
 * O dono escolhe quem responde por uma área; essa pessoa vê e decide só as tarefas da área, pelos
 * mesmos endpoints da tela do motor, do título do Financeiro e das telas do trabalho. O dono decide
 * qualquer uma, mas a Jana dele não mostra o que está com outra pessoa (ADR 0516), e o que é dele (pagamento, preço) não vai para ninguém.
 *
 * Empresas 98 e 99 (nunca a 1 nem a 4), com usuários de mesmo id nas duas de propósito (ADR 0093).
 * Tabelas de origem sintéticas com as colunas lidas; as do motor pelas próprias migrations. Só roda no
 * sqlite :memory:. Segunda, 21/12/2026.
 *
 * O plano vem de um {@see PlanoDaJana} trocado ({@see rspPlano}): as duas empresas começam no Jana
 * Pro, porque delegar é do Pro; o UC-MOTOR-506 tira o Pro e confere o que muda.
 *
 * @covers-us US-FORJA-012
 * @covers-us US-FORJA-014
 */
function rspMigrations(): array
{
    $dir = base_path('Modules/Forja/Database/Migrations/');

    return [
        require $dir.'2026_12_12_100000_create_forja_motor_tables.php',
        require $dir.'2026_12_12_200000_motor_fase2_objetivos_e_resumo.php',
        require $dir.'2026_12_12_300000_motor_fase3_execucao.php',
        require $dir.'2026_12_12_330000_motor_fase4_regras_do_dono.php',
        require $dir.'2026_12_12_400000_motor_fase4_conferencia.php',
        require $dir.'2026_12_12_510000_motor_fase4_aviso_dono_celular.php',
        require $dir.'2026_12_12_600000_motor_avisos_whatsapp_do_dono.php',
        require $dir.'2026_12_13_100000_forja_motor_desfazer_aprovacao.php',
        require $dir.'2026_12_13_110000_forja_motor_degraus_de_confianca.php',
        require $dir.'2026_12_13_300000_motor_envio_por_tipo_de_destinatario.php',
        require $dir.'2026_12_21_100000_create_forja_motor_responsaveis_table.php',
        require $dir.'2026_12_21_110000_forja_motor_tarefa_com_o_dono.php',
    ];
}

function rspDerrubar(): void
{
    foreach (array_reverse(rspMigrations()) as $m) {
        $m->down();
    }
    foreach (['business', 'users', 'contacts', 'transactions', 'pcp_ordens', 'fin_titulos', 'fin_titulo_baixas', 'jana_acao_aprovacoes'] as $t) {
        Schema::dropIfExists($t);
    }
}

function rspMontar(): void
{
    rspDerrubar();
    foreach (rspMigrations() as $m) {
        $m->up();
    }
    Schema::create('business', function ($t) {
        $t->increments('id');
        $t->string('name');
        $t->string('time_zone')->nullable();
    });
    Schema::create('users', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        $t->string('first_name');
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
    Schema::create('fin_titulos', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->string('numero', 20)->nullable();
        $t->string('tipo');
        $t->string('status');
        $t->unsignedInteger('cliente_id')->nullable();
        $t->decimal('valor_total', 14, 2)->default(0);
        $t->decimal('valor_aberto', 14, 2)->default(0);
        $t->date('emissao')->nullable();
        $t->date('vencimento');
        $t->timestamp('deleted_at')->nullable();
    });
    Schema::create('fin_titulo_baixas', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedBigInteger('titulo_id');
        $t->decimal('valor_baixa', 14, 2);
        $t->date('data_baixa');
        $t->unsignedBigInteger('estorno_de_id')->nullable();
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
    // 7 = dono da 98; 8 = financeiro da 98; 9 = produção da 98; 30 = alguém da 99.
    DB::table('users')->insert([
        ['id' => 7, 'business_id' => 98, 'first_name' => 'Dono'],
        ['id' => 8, 'business_id' => 98, 'first_name' => 'Financeiro'],
        ['id' => 9, 'business_id' => 98, 'first_name' => 'Producao'],
        ['id' => 30, 'business_id' => 99, 'first_name' => 'Da Outra'],
    ]);
    DB::table('contacts')->insert([
        ['id' => 10, 'business_id' => 98, 'name' => 'Ana Souza', 'mobile' => '(48) 99999-1234', 'whatsapp_consent' => null, 'deleted_at' => null],
        ['id' => 20, 'business_id' => 99, 'name' => 'Cliente da Outra', 'mobile' => '48977776666', 'whatsapp_consent' => null, 'deleted_at' => null],
    ]);
    DB::table('transactions')->insert([
        ['id' => 70, 'business_id' => 98, 'type' => 'sell', 'status' => 'draft', 'invoice_no' => 'V-70', 'contact_id' => 10, 'final_total' => 100, 'created_by' => 7, 'commission_agent' => null],
    ]);
    DB::table('pcp_ordens')->insert([['id' => 5, 'business_id' => 98, 'transaction_id' => 70, 'pronta_em' => null]]);
    DB::table('fin_titulos')->insert([
        ['id' => 1, 'business_id' => 98, 'numero' => 'R-101', 'tipo' => 'receber', 'status' => 'aberto', 'cliente_id' => 10, 'valor_total' => 300.00, 'valor_aberto' => 300.00, 'emissao' => '2026-10-20', 'vencimento' => '2026-11-20', 'deleted_at' => null],
    ]);
}

/** @param  array<string, mixed>  $extra */
function rspTarefa(string $acao, string $chave, array $explicacao, int $biz = 98, array $extra = []): Tarefa
{
    static $dia = 0;
    $dia++;

    return Tarefa::query()->create(array_merge([
        'business_id'  => $biz,
        'ciclo_data'   => Carbon::parse('2026-11-01')->addDays($dia)->toDateString(),
        'objetivo'     => 'caixa',
        'acao_tipo'    => $acao,
        'acao_chave'   => $acao.':teste',
        'chave'        => $chave,
        'titulo'       => 'Cartão '.$acao.' da empresa '.$biz,
        'explicacao'   => $explicacao,
        'rs_em_jogo'   => 100.0,
        'chance'       => 0.5,
        'urgencia'     => 1.0,
        'minutos_dono' => 3,
        'risco'        => 0.1,
        'pontuacao'    => 50.0,
        'grupo'        => Tarefa::GRUPO_TRATADO,
        'aviso'        => 'lista',
        'status'       => Tarefa::PROPOSTA,
    ], $extra));
}

function rspCobranca(int $biz = 98): Tarefa
{
    return rspTarefa('cobrar_cliente', 'cliente:10', ['cliente' => 'Ana Souza', 'cliente_id' => 10, 'titulos' => [1 => 300.0], 'quantidade' => 1, 'maior_atraso_dias' => 31], $biz);
}

function rspAtraso(): Tarefa
{
    return rspTarefa('avisar_atraso_os', 'op:5', [
        'os_tipo' => 'pcp_ordem', 'os_id' => 5, 'numero' => 'OP 5', 'cliente' => 'Ana Souza', 'cliente_id' => 10,
        'prazo' => '2026-12-10', 'atraso' => 'atrasada', 'dias_atraso' => 4, 'etapa' => 'Impressão', 'valor' => 100.0,
    ], 98, ['objetivo' => 'entrega']);
}

/** Usuário de mentira com os papéis dados (o Spatie não existe no sqlite deste teste). */
function rspUsuario(int $id, array $papeis = []): Autenticavel
{
    $u = new class extends Autenticavel
    {
        /** @var list<string> */
        public array $papeis = [];

        public function hasRole(string $papel): bool
        {
            return in_array($papel, $this->papeis, true);
        }

        public function can($abilities, $arguments = []): bool
        {
            return false;
        }
    };
    $u->papeis = $papeis;
    $u->setAttribute('id', $id);

    return $u;
}

function rspDono(): Autenticavel
{
    return rspUsuario(7, ['Admin#98']);
}

/** @param  array<string, mixed>  $dados */
function rspReq(string $uri, string $metodo, array $dados, Autenticavel $user, int $biz = 98): Request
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
function rspJson(callable $chamada): array|int
{
    try {
        /** @var JsonResponse $r */
        $r = $chamada();

        return (array) $r->getData(true);
    } catch (HttpExceptionInterface $e) {
        return $e->getStatusCode();
    }
}

/** `POST /forja/motor/{id}/decidir`. Devolve o erro da tela (null = deu certo) ou "HTTP <código>". */
function rspDecidir(Tarefa $t, array $dados, Autenticavel $user, int $biz = 98): ?string
{
    $req = rspReq('/forja/motor/'.$t->id.'/decidir', 'POST', $dados, $user, $biz);
    try {
        app(MotorController::class)->decidir($req, (int) $t->id, app(DecisaoDoDono::class));
    } catch (HttpExceptionInterface $e) {
        return 'HTTP '.$e->getStatusCode();
    }
    $erros = app('session')->driver()->get('errors');

    return $erros?->getBag('default')->first('decisao') ?: null;
}

/** `POST /forja/motor/responsaveis`. Devolve o erro da tela (null = gravou) ou "HTTP <código>". */
/** Troca o plano da Jana: só as empresas listadas têm o Pro. */
function rspPlano(array $empresasPro): void
{
    app()->instance(PlanoDaJana::class, new class($empresasPro) extends PlanoDaJana
    {
        /** @param list<int> $pro */
        public function __construct(private readonly array $pro) {}

        public function ehPro(int $businessId): bool
        {
            return in_array($businessId, $this->pro, true);
        }
    });
}

function rspEscolher(string $area, ?int $userId, Autenticavel $user, int $biz = 98): ?string
{
    $req = rspReq('/forja/motor/responsaveis', 'POST', ['area' => $area, 'user_id' => $userId], $user, $biz);
    try {
        app(MotorController::class)->responsaveis($req, app(ResponsaveisDoMotor::class));
    } catch (HttpExceptionInterface $e) {
        return 'HTTP '.$e->getStatusCode();
    }
    $erros = app('session')->driver()->get('errors');

    return $erros?->getBag('default')->first('responsavel') ?: null;
}

function rspCartaoDoTitulo(int $titulo, Autenticavel $user, int $biz = 98): array|int
{
    $req = rspReq('/forja/motor/titulo/'.$titulo.'/cartao', 'GET', [], $user, $biz);

    return rspJson(fn () => app(MotorController::class)->cartaoDoTitulo($req, $titulo, app(CartaoDoTitulo::class)));
}

/** @param  list<int>  $ids */
function rspCartoes(array $ids, Autenticavel $user, int $biz = 98): array|int
{
    $req = rspReq('/forja/motor/cartoes-do-trabalho', 'GET', ['ids' => $ids], $user, $biz);

    return rspJson(fn () => app(MotorController::class)->cartoesDoTrabalho($req));
}

beforeEach(function () {
    if (config('database.default') !== 'sqlite') {
        $this->markTestSkipped('tabelas sintéticas só no sqlite :memory:');
    }
    Carbon::setTestNow(Carbon::parse('2026-12-21 13:00:00', 'UTC'));
    config(['projectmgmt.motor.envio_cliente' => false, 'financeiro.link_pagamento.enabled' => false]);
    rspMontar();
    rspPlano([98, 99]);
});

afterEach(function () {
    Carbon::setTestNow();
    CarbonImmutable::setTestNow();
    if (config('database.default') === 'sqlite') {
        rspDerrubar();
    }
});

it('UC-MOTOR-500 · todo tipo de ação do motor tem área declarada, e o que é do dono não vai para ninguém', function () {
    $acoes = [];
    $dir = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path('Modules/Forja/Services/Motor')));
    foreach ($dir as $arquivo) {
        if ($arquivo->isFile() && str_ends_with($arquivo->getFilename(), '.php')
            && preg_match_all("/const ACAO = '([a-z_]+)'/", (string) file_get_contents($arquivo->getPathname()), $m)) {
            array_push($acoes, ...$m[1]);
        }
    }
    $acoes = array_values(array_unique($acoes));
    sort($acoes);

    expect(count($acoes))->toBeGreaterThan(20)
        ->and(array_values(array_diff($acoes, array_keys(ResponsaveisDoMotor::AREAS))))->toBe([]);

    foreach (['aprovar_pagamento', 'pagar_conta_vencendo', 'revisar_preco_produto', 'revisar_margem_orcamento', 'mensagem_a_pessoa', 'orcamento_pela_conversa'] as $doDono) {
        expect(ResponsaveisDoMotor::area($doDono))->toBe(ResponsaveisDoMotor::DONO);
    }
    expect(ResponsaveisDoMotor::area('tipo_que_ainda_nao_existe'))->toBe(ResponsaveisDoMotor::DONO)
        ->and(array_keys(ResponsaveisDoMotor::ROTULOS))->not->toContain(ResponsaveisDoMotor::DONO);
});

it('UC-MOTOR-501 · sem responsável escolhido, nada muda: só o dono vê o cartão e decide', function () {
    $t = rspCobranca();

    expect(rspCartaoDoTitulo(1, rspUsuario(8)))->toBe(403)
        ->and(rspCartoes([$t->id], rspUsuario(8)))->toBe(403)
        ->and(rspDecidir($t, ['decisao' => 'parquear'], rspUsuario(8)))->toBe('HTTP 403')
        ->and($t->refresh()->status)->toBe(Tarefa::PROPOSTA)
        ->and(rspCartaoDoTitulo(1, rspDono())['situacao'])->toBe('cartao');
});

it('UC-MOTOR-502 · quem responde pelo financeiro vê a cobrança dentro do título e decide; o recibo diz que foi o responsável', function () {
    expect(rspEscolher('financeiro', 8, rspDono()))->toBeNull();
    $t = rspCobranca();

    $titulo = rspCartaoDoTitulo(1, rspUsuario(8));
    expect($titulo['situacao'])->toBe('cartao')
        ->and($titulo['cartao']['id'])->toBe($t->id);

    $hash = $titulo['cartao']['mensagem']['hash'];
    expect(rspDecidir($t, ['decisao' => 'aprovar', 'preparado_hash' => $hash], rspUsuario(8)))->toBeNull()
        ->and($t->refresh()->status)->toBe(Tarefa::APROVADA)
        ->and($t->decidida_por)->toBe(8);

    $recibo = DB::table('jana_acao_aprovacoes')->where('id', $t->aprovacao_id)->first();
    expect((int) $recibo->user_id)->toBe(8)
        ->and(json_decode((string) $recibo->contexto, true)['aprovador'])->toBe('responsavel:8');

    // O dono pode decidir qualquer uma, e a aprovação dele segue com o papel de dono.
    $outra = rspCobranca();
    expect(rspDecidir($outra, ['decisao' => 'aprovar', 'preparado_hash' => rspCartaoDoTitulo(1, rspDono())['cartao']['mensagem']['hash']], rspDono()))->toBeNull();
    $doDono = DB::table('jana_acao_aprovacoes')->where('id', $outra->refresh()->aprovacao_id)->first();
    expect(json_decode((string) $doDono->contexto, true)['aprovador'])->toBe('dono:7');
});

it('UC-MOTOR-503 · o responsável não vê nem decide tarefa de outra área, nem a que é do dono', function () {
    rspEscolher('financeiro', 8, rspDono());
    rspEscolher('producao', 9, rspDono());
    $cobranca = rspCobranca();
    $atraso = rspAtraso();
    $pagamento = rspTarefa('aprovar_pagamento', 'titulo_pagar:4', ['titulo_id' => 4], 98, ['objetivo' => 'caixa']);

    // A produção pede os três cartões: só volta o atraso da OS.
    $daProducao = rspCartoes([$cobranca->id, $atraso->id, $pagamento->id], rspUsuario(9));
    expect(array_column($daProducao['cartoes'], 'id'))->toBe([$atraso->id])
        // e dentro do título a produção não entra
        ->and(rspCartaoDoTitulo(1, rspUsuario(9)))->toBe(403);

    expect(rspDecidir($cobranca, ['decisao' => 'parquear'], rspUsuario(9)))->toBe('HTTP 403')
        ->and(rspDecidir($pagamento, ['decisao' => 'parquear'], rspUsuario(8)))->toBe('HTTP 403')
        ->and(rspDecidir($atraso, ['decisao' => 'parquear'], rspUsuario(9)))->toBeNull()
        ->and($cobranca->refresh()->status)->toBe(Tarefa::PROPOSTA)
        ->and($pagamento->refresh()->status)->toBe(Tarefa::PROPOSTA)
        ->and($atraso->refresh()->status)->toBe(Tarefa::PARQUEADA);
});

it('UC-MOTOR-504 · a escolha de uma empresa não vale na outra, e só entra gente da própria empresa', function () {
    rspEscolher('financeiro', 8, rspDono());
    $daOutra = rspTarefa('cobrar_cliente', 'cliente:20', ['cliente' => 'Cliente da Outra', 'cliente_id' => 20, 'titulos' => [], 'quantidade' => 0], 99);

    // O mesmo usuário 8 com a sessão na empresa 99 não é responsável de nada lá.
    expect(rspCartoes([$daOutra->id], rspUsuario(8), 99))->toBe(403);

    // Escolher alguém de outra empresa, ou uma área que é do dono, não grava.
    expect(rspEscolher('fiscal', 30, rspDono()))->toBe('Escolha alguém da sua empresa.')
        ->and(fn () => rspEscolher('dono', 8, rspDono()))->toThrow(ValidationException::class)
        ->and(app(ResponsaveisDoMotor::class)->lista(98))->toBe(['financeiro' => 8, 'fiscal' => null, 'producao' => null, 'compras' => null, 'comercial' => null, 'pessoas' => null])
        ->and(app(ResponsaveisDoMotor::class)->lista(99)['financeiro'])->toBeNull();
});

it('UC-MOTOR-505 · só o dono escolhe quem responde, e devolver a área tira o acesso na hora', function () {
    rspEscolher('financeiro', 8, rspDono());
    $t = rspCobranca();

    // O responsável não escolhe ninguém, nem a si mesmo para outra área.
    expect(rspEscolher('producao', 8, rspUsuario(8)))->toBe('HTTP 403')
        ->and(app(ResponsaveisDoMotor::class)->areasDe(98, 8))->toBe(['financeiro']);

    // O dono devolve a área para si: o responsável deixa de ver o cartão.
    expect(rspEscolher('financeiro', null, rspDono()))->toBeNull()
        ->and(rspCartaoDoTitulo(1, rspUsuario(8)))->toBe(403)
        ->and(rspDecidir($t, ['decisao' => 'parquear'], rspUsuario(8)))->toBe('HTTP 403');
});

it('UC-MOTOR-506 · passar uma área para outra pessoa é do Jana Pro: sem ele, nada vai para ninguém', function () {
    rspEscolher('financeiro', 8, rspDono());
    $t = rspCobranca();
    expect(rspCartaoDoTitulo(1, rspUsuario(8)))->toBeArray();

    // A empresa sai do Pro: a responsável deixa de ver e decidir, e escolher outra pessoa é recusado.
    rspPlano([99]);
    expect(rspCartaoDoTitulo(1, rspUsuario(8)))->toBe(403)
        ->and(rspDecidir($t, ['decisao' => 'parquear'], rspUsuario(8)))->toBe('HTTP 403')
        ->and(rspEscolher('producao', 9, rspDono()))->toBe(ResponsaveisDoMotor::SO_NO_PRO)
        ->and(app(ResponsaveisDoMotor::class)->lista(98))->toBe(['financeiro' => 8, 'fiscal' => null, 'producao' => null, 'compras' => null, 'comercial' => null, 'pessoas' => null]);

    // O dono segue decidindo tudo.
    expect(rspDecidir($t, ['decisao' => 'parquear'], rspDono()))->toBeNull();

    // O Pro volta: a escolha guardada volta a valer, sem o dono refazer nada.
    rspPlano([98, 99]);
    expect(app(ResponsaveisDoMotor::class)->areasDe(98, 8))->toBe(['financeiro']);
});

it('UC-JUNICA-84 · Ajustes › Quem responde recebe o plano, as áreas e só gente da própria empresa', function () {
    rspEscolher('financeiro', 8, rspDono());
    $tela = app(ResponsaveisDoMotor::class)->paraTela(98, 7);

    expect($tela['pro'])->toBeTrue()
        ->and(array_column($tela['areas'], 'area'))->toBe(array_keys(ResponsaveisDoMotor::ROTULOS))
        ->and($tela['areas'][0])->toBe(['area' => 'financeiro', 'rotulo' => 'Financeiro', 'descricao' => ResponsaveisDoMotor::DESCRICOES['financeiro'], 'user_id' => 8])
        ->and($tela['areas'][1]['user_id'])->toBeNull()
        // O dono não aparece na lista (ele é o "Você"), e ninguém da empresa 99 entra.
        ->and(array_column($tela['equipe'], 'id'))->toBe([8, 9]);

    rspPlano([99]);
    expect(app(ResponsaveisDoMotor::class)->paraTela(98, 7)['pro'])->toBeFalse()
        ->and(array_column(app(ResponsaveisDoMotor::class)->paraTela(99, 7)['equipe'], 'id'))->toBe([30]);
});

it('UC-JUNICA-94 · [T0] quem responde recebe o que ela mesma adiou ou decidiu, e nada do dono, de outra área ou de outra empresa', function () {
    rspEscolher('financeiro', 8, rspDono());
    $decidida = ['status' => Tarefa::PARQUEADA, 'decidida_em' => now(), 'decidida_por' => 8];
    $dela = rspCobranca();
    expect(rspDecidir($dela, ['decisao' => 'parquear'], rspUsuario(8)))->toBeNull();
    // Da mesma área, mas decidida pelo dono; de outra área, com o nome dela; e a mesma pessoa na 99.
    rspTarefa('cobrar_cliente', 'rsp:dono', [], 98, ['decidida_por' => 1] + $decidida);
    rspTarefa(rspAtraso()->acao_tipo, 'rsp:producao', [], 98, $decidida);
    rspTarefa('cobrar_cliente', 'rsp:outra', [], 99, $decidida);

    $dados = app(MotorController::class)->dadosDoResponsavel(rspReq('/ia/unica', 'GET', [], rspUsuario(8)));
    expect(array_column($dados['decididas'], 'id'))->toBe([(int) $dela->id])
        ->and($dados['decididas'][0]['status'])->toBe(Tarefa::PARQUEADA)
        ->and($dados['propostas'])->toBe([]);
});

it('UC-JUNICA-85 · [T0] a Jana de quem responde traz só os cartões das áreas dele; o dono e quem não responde recebem null', function () {
    rspEscolher('financeiro', 8, rspDono());
    $cobranca = rspCobranca();
    $atraso = rspAtraso();
    rspCobranca(99);
    $ler = fn (Autenticavel $u, int $biz = 98) => app(MotorController::class)->dadosDoResponsavel(rspReq('/ia/unica', 'GET', [], $u, $biz));

    $fin = $ler(rspUsuario(8));
    expect($fin['areas'])->toBe(['Financeiro'])
        // Só a cobrança da 98: nem o atraso de produção, nem a cobrança da 99.
        ->and(array_column($fin['propostas'], 'id'))->toBe([(int) $cobranca->id])
        ->and(array_column($fin['motivosRecusa'], 'chave'))->toBe(array_keys(DecisaoDoDono::MOTIVOS))
        // Quem não responde por nada, o dono e o mesmo id na outra empresa: nada.
        ->and($ler(rspUsuario(9)))->toBeNull()
        ->and($ler(rspDono()))->toBeNull()
        ->and($ler(rspUsuario(8), 99))->toBeNull();

    rspEscolher('producao', 9, rspDono());
    expect(array_column($ler(rspUsuario(9))['propostas'], 'id'))->toBe([(int) $atraso->id]);

    // Sem o Jana Pro ninguém responde por área.
    rspPlano([99]);
    expect($ler(rspUsuario(8)))->toBeNull();
});

it('UC-JUNICA-86 · [T0] na lista do dono, cada tarefa diz com quem está, e volta para ele depois de um dia sem resposta', function () {
    rspEscolher('financeiro', 8, rspDono());
    $cobranca = rspCobranca();
    $atraso = rspAtraso();
    $daOutra = rspCobranca(99);
    $servico = app(ResponsaveisDoMotor::class);
    $agora = Carbon::now();

    // A cobrança é do financeiro (com a pessoa 8); o atraso de produção segue com o dono; a da 99 não entra.
    expect($servico->comQuemEsta(98, [$cobranca, $atraso, $daOutra], $agora))
        ->toBe([(int) $cobranca->id => ['nome' => 'Financeiro', 'voltou' => false, 'pegou' => false]]);

    // Um dia depois sem resposta, volta para o dono, ainda dizendo com quem estava.
    expect($servico->comQuemEsta(98, [$cobranca], $agora->copy()->addHours(ResponsaveisDoMotor::HORAS_ATE_VOLTAR)))
        ->toBe([(int) $cobranca->id => ['nome' => 'Financeiro', 'voltou' => true, 'pegou' => false]]);

    // Sem o Pro, tudo é do dono. O serviço recebe o plano no construtor: relê do container depois da troca.
    rspPlano([99]);
    expect(app(ResponsaveisDoMotor::class)->comQuemEsta(98, [$cobranca], $agora))->toBe([]);
});

it('UC-JUNICA-86 · [T0] a Jana do dono não recebe nem conta o que está com outra pessoa; volta depois de um dia', function () {
    rspEscolher('financeiro', 8, rspDono());
    $cobranca = rspCobranca();
    $atraso = rspAtraso();
    rspCobranca(99);
    $painel = app(PainelDoDono::class);
    $ids = fn (?int $dono): array => $painel->propostas(98, soDoDono: $dono)->pluck('id')->map(fn ($id): int => (int) $id)->sort()->values()->all();
    $conta = fn (?int $dono): int => array_sum(array_column($painel->objetivos(98, $dono), 'total'));
    $menu = fn (Autenticavel $u): int => app(TelaDoDono::class)->esperando(rspReq('/ia/unica', 'GET', [], $u));
    $todas = [(int) $cobranca->id, (int) $atraso->id];
    sort($todas);

    // Só o atraso de produção é do dono: a lista, a conta do botão e o número do menu dizem o mesmo.
    expect($ids(7))->toBe([(int) $atraso->id])
        ->and($conta(7))->toBe(1)
        ->and($menu(rspDono()))->toBe(1)
        // /forja/motor segue com a empresa inteira.
        ->and($ids(null))->toBe($todas)
        ->and($conta(null))->toBe(2)
        // Quem responde também é administrador: a área dele aparece na Jana dele.
        ->and($ids(8))->toBe($todas)
        ->and($menu(rspUsuario(8, ['Admin#98'])))->toBe(2);

    // Um dia sem resposta: volta para o dono.
    Carbon::setTestNow(Carbon::now()->addHours(ResponsaveisDoMotor::HORAS_ATE_VOLTAR));
    expect($ids(7))->toBe($todas)->and($menu(rspDono()))->toBe(2);

    // Sem o Pro, tudo é do dono.
    Carbon::setTestNow(Carbon::now()->subHours(ResponsaveisDoMotor::HORAS_ATE_VOLTAR));
    expect($ids(7))->toBe([(int) $atraso->id]);
    rspPlano([99]);
    expect($ids(7))->toBe($todas);
});

it('UC-JUNICA-86 · o que a pessoa da área decidiu fica na Jana dela, e a tela do dono pede só o que é dele', function () {
    rspEscolher('financeiro', 8, rspDono());
    $decidir = function (Tarefa $t, ?int $por): int {
        Tarefa::query()->whereKey($t->id)->update(['status' => Tarefa::RECUSADA, 'decidida_em' => now(), 'decidida_por' => $por]);

        return (int) $t->id;
    };
    $dela = $decidir(rspCobranca(), 8);
    $doDono = $decidir(rspAtraso(), 7);
    $sozinho = $decidir(rspCobranca(), null);
    $equipe = app(ResponsaveisDoMotor::class)->pessoasDaEquipe(98, 7);
    $ler = fn (array $menosDe): array => (new ReflectionMethod(MotorController::class, 'decididasDaSemana'))
        ->invoke(null, 98, null, $menosDe)->pluck('id')->map(fn ($id): int => (int) $id)->all();

    expect($equipe)->toBe([8])
        ->and($ler($equipe))->toEqualCanonicalizing([$doDono, $sozinho])
        ->and($ler([]))->toEqualCanonicalizing([$dela, $doDono, $sozinho])
        ->and((string) file_get_contents(base_path('Modules/Forja/Services/Motor/TelaDoDonoDoMotor.php')))->toContain('dadosDaTela($request, soDoDono: true)');
});

it('UC-JUNICA-86 · [T0] a que o dono já tinha pegado segue dele: fora da lista, do decidir e do aviso da pessoa da área', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-21 11:00:00', 'UTC')); // 8h em Brasília (o app roda no fuso de Brasília: a hora vai em UTC): dentro da janela do resumo, 7h às 10h
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-21 11:00:00', 'UTC')); // o aviso lê CarbonImmutable::now(), que não segue o Carbon
    rspEscolher('financeiro', 8, rspDono());
    $cobranca = rspCobranca();
    $paraOito = fn () => array_column(app(MotorController::class)->dadosDoResponsavel(rspReq('/ia/unica', 'GET', [], rspUsuario(8)))['propostas'] ?? [], 'id');
    expect($paraOito())->toBe([(int) $cobranca->id]);

    Tarefa::query()->whereKey($cobranca->id)->update(['com_o_dono_em' => now()]);
    $pegada = $cobranca->fresh();
    expect($paraOito())->toBe([])
        ->and(app(ResponsaveisDoMotor::class)->podeDecidir(98, rspUsuario(8), $pegada))->toBeFalse()
        ->and(app(ResponsaveisDoMotor::class)->podeDecidir(98, rspDono(), $pegada))->toBeTrue()
        ->and(app(PainelDoDono::class)->propostas(98, soDoDono: 7)->pluck('id')->map(fn ($id): int => (int) $id)->all())->toBe([(int) $cobranca->id])
        ->and(app(ResponsaveisDoMotor::class)->comQuemEsta(98, [$pegada], Carbon::now()->addDays(2)))
        ->toBe([(int) $cobranca->id => ['nome' => 'Financeiro', 'voltou' => false, 'pegou' => true]]);

    // E não vai no aviso da manhã.
    $canal = new class implements AvisaUsuarioWhatsapp
    {
        public int $vezes = 0;

        public function avisarUsuario(int $businessId, int $userId, string $texto, string $gravado): array
        {
            $this->vezes++;

            return ['enviado' => true, 'motivo' => null];
        }
    };
    app()->instance(AvisaUsuarioWhatsapp::class, $canal);
    Politica::query()->updateOrCreate(['business_id' => 98], ['ligado' => true, 'resumo_whatsapp' => true, 'hora_resumo' => '07:00']);
    expect(app(AvisoAoResponsavel::class)->rodada(98, CarbonImmutable::now()))->toBe(['status' => 'feito', 'avisados' => 0])
        ->and($canal->vezes)->toBe(0);
    Carbon::setTestNow();
    CarbonImmutable::setTestNow();
});

it('UC-MOTOR-507 · [T0] quem responde recebe no WhatsApp, uma vez de manhã, só o que é das áreas dele e ainda está com ele', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-21 11:00:00', 'UTC')); // 8h em Brasília (o app roda no fuso de Brasília: a hora vai em UTC): dentro da janela do resumo, 7h às 10h
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-21 11:00:00', 'UTC')); // o aviso lê CarbonImmutable::now(), que não segue o Carbon
    $canal = new class implements AvisaUsuarioWhatsapp
    {
        /** @var list<array{business_id: int, user_id: int, texto: string}> */
        public array $chamadas = [];

        public function avisarUsuario(int $businessId, int $userId, string $texto, string $gravado): array
        {
            $this->chamadas[] = ['business_id' => $businessId, 'user_id' => $userId, 'texto' => $texto];

            return ['enviado' => true, 'motivo' => null];
        }
    };
    app()->instance(AvisaUsuarioWhatsapp::class, $canal);
    config(['app.url' => 'https://oimpresso.test']);
    Politica::query()->updateOrCreate(['business_id' => 98], ['ligado' => true, 'resumo_whatsapp' => true, 'hora_resumo' => '07:00']);
    rspEscolher('financeiro', 8, rspDono());
    rspCobranca();
    rspAtraso();
    rspCobranca(99);
    $aviso = app(AvisoAoResponsavel::class);
    $agora = CarbonImmutable::now();

    // A pessoa 8 recebe a cobrança da área dela; produção (com o dono) e a empresa 99 não entram.
    expect($aviso->rodada(98, $agora))->toBe(['status' => 'feito', 'avisados' => 1])
        ->and($canal->chamadas)->toBe([['business_id' => 98, 'user_id' => 8, 'texto' => 'Bom dia, Financeiro! 1 decisão de financeiro espera você na Jana: https://oimpresso.test/ia']]);

    // Uma vez por dia.
    $aviso->rodada(98, $agora->addMinutes(15));
    expect($canal->chamadas)->toHaveCount(1);

    // No dia seguinte a cobrança já voltou ao dono: nada vai à pessoa.
    $aviso->rodada(98, $agora->addDay());
    expect($canal->chamadas)->toHaveCount(1)
        // Antes da hora do resumo, nada; e sem o aviso ligado na empresa, nada.
        ->and($aviso->rodada(98, CarbonImmutable::parse('2026-12-21 09:00:00', 'UTC')))->toBe(['status' => 'fora_do_horario'])
        ->and($aviso->rodada(99, $agora))->toBe(['status' => 'desligado_empresa']);

    // Sem o Pro, ninguém responde por área: não avisa.
    DB::table('forja_motor_avisos_dono')->delete();
    rspPlano([99]);
    // O aviso recebe o serviço (e o plano) no construtor: relê do container depois da troca.
    expect(app(AvisoAoResponsavel::class)->rodada(98, $agora))->toBe(['status' => 'feito', 'avisados' => 0])
        ->and($canal->chamadas)->toHaveCount(1);
    Carbon::setTestNow();
    CarbonImmutable::setTestNow();
});
