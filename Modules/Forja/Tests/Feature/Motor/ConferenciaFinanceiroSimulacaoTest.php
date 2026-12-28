<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Auth\User as Autenticavel;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Http\Controllers\UnificadoController;
use Modules\Financeiro\Http\Requests\UpdateTituloRequest;
use Modules\Financeiro\Services\ValorDoTituloPeloDono;
use Modules\Forja\Http\Controllers\Motor\ConferenciaController;
use Modules\Forja\Services\Motor\ConferenciaDeCobrancas;
use Modules\Forja\Services\Motor\ContextoDoCiclo;
use Modules\Forja\Services\Motor\Fontes\CobrancaVencidosFonte;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

uses(Tests\TestCase::class);

/**
 * Simulação (2026-12-14): quem cuida do financeiro da empresa 98, que NÃO é o dono, arruma pela
 * tela "Conferência das cobranças" os quatro tipos de título suspeito, e o motor só cobra depois.
 *
 *  - valor zero e vencimento fora do normal: corrigidos pelo mesmo `PUT /financeiro/unificado/{id}`
 *    que a gaveta "Editar" da Visão Unificada usa (UnificadoController::update + UpdateTituloRequest);
 *  - possível duplicado: um dos dois cancelado pelo `POST /financeiro/unificado/bulk` (ação cancelar);
 *  - cliente sem celular: celular digitado na linha (`POST /forja/motor/conferencia/{id}/celular`).
 *
 * Cada título sai da lista assim que é arrumado (a regra é recalculada a cada leitura) e a fonte de
 * cobrança do motor (`CobrancaVencidosFonte`, que pede `idsBloqueados()`) volta a levá-los. Empresas 98
 * e 99 apenas (nunca a 1 nem a 4), com o mesmo id de cliente nas duas de propósito (ADR 0093 Tier 0).
 * Controllers chamados direto, como em CartaoQueDecideNoTrabalhoTest, com usuário de mentira (o
 * Spatie não existe neste sqlite). Tabelas de origem sintéticas com as colunas lidas e gravadas; a do
 * motor pela própria migration. Só roda no sqlite :memory:. Hoje: segunda, 14/12/2026.
 */
function cfsHoje(): CarbonImmutable
{
    return CarbonImmutable::parse('2026-12-14');
}

function cfsMigration(): object
{
    return require base_path('Modules/Forja/Database/Migrations/2026_12_12_400000_motor_fase4_conferencia.php');
}

function cfsDerrubar(): void
{
    cfsMigration()->down();
    foreach (['fin_titulo_valor_pendencias', 'fin_titulo_baixas', 'fin_titulos', 'contacts', 'transactions'] as $t) {
        Schema::dropIfExists($t);
    }
}

function cfsMontar(): void
{
    cfsDerrubar();
    Schema::create('fin_titulos', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->string('numero', 20)->nullable();
        $t->string('tipo');
        $t->string('status');
        $t->unsignedInteger('cliente_id')->nullable();
        $t->string('cliente_descricao')->nullable();
        $t->decimal('valor_total', 14, 4)->default(0);
        $t->decimal('valor_aberto', 14, 4)->default(0);
        $t->date('emissao')->nullable();
        $t->date('vencimento');
        $t->string('origem')->default('manual');
        $t->unsignedInteger('origem_id')->nullable();
        $t->text('observacoes')->nullable();
        $t->unsignedInteger('categoria_id')->nullable();
        $t->unsignedInteger('plano_conta_id')->nullable();
        $t->string('forma_pagamento')->nullable();
        $t->unsignedInteger('conta_bancaria_id')->nullable();
        $t->unsignedInteger('created_by')->nullable();
        $t->unsignedInteger('updated_by')->nullable();
        $t->timestamps();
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
    Schema::create('contacts', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->string('name');
        $t->string('mobile')->nullable();
        $t->timestamp('updated_at')->nullable();
    });
    Schema::create('transactions', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->dateTime('transaction_date');
    });
    // Valor mudado por quem não é o dono espera o dono (decisão [W] 2026-12-14): a tabela pela
    // própria migration, sem as FKs (no sqlite deste teste a `business` só tem as regras).
    Schema::create('fin_titulo_valor_pendencias', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedInteger('titulo_id');
        $t->decimal('valor_anterior', 22, 4);
        $t->decimal('valor_novo', 22, 4);
        $t->string('status', 20)->default('pendente');
        $t->unsignedInteger('solicitado_por');
        $t->unsignedInteger('decidido_por')->nullable();
        $t->timestamp('decidido_em')->nullable();
        $t->timestamps();
    });
    // Adiar conta vencida consulta a regra de multa da empresa (UC-VLOJ-782): aqui, nenhuma ligada.
    if (! Schema::hasTable('business')) {
        Schema::create('business', function ($t) {
            $t->bigIncrements('id');
            $t->text('common_settings')->nullable();
        });
    }
    if (! Schema::hasTable('users')) {
        Schema::create('users', function ($t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('business_id')->nullable();
            $t->string('first_name')->nullable();
            $t->string('last_name')->nullable();
            $t->timestamp('deleted_at')->nullable();
        });
        DB::table('users')->insert([
            ['id' => 7, 'business_id' => 98, 'first_name' => 'Dono', 'last_name' => 'Gráfica'],
            ['id' => 21, 'business_id' => 98, 'first_name' => 'Fernanda', 'last_name' => 'Financeiro'],
            ['id' => 31, 'business_id' => 99, 'first_name' => 'Outra', 'last_name' => 'Empresa'],
        ]);
    }
    cfsMigration()->up();

    // Empresa 98: 10, 11 e 13 com celular, 12 sem. Na empresa 99 o id 12 NÃO existe (é da 98): um
    // título da 99 com cliente 12 não pode ler nem gravar o cadastro da 98.
    DB::table('contacts')->insert([
        ['id' => 10, 'business_id' => 98, 'name' => 'Gráfica Alfa', 'mobile' => '(48) 99999-1234', 'updated_at' => null],
        ['id' => 11, 'business_id' => 98, 'name' => 'Loja Beta', 'mobile' => '48988887777', 'updated_at' => null],
        ['id' => 12, 'business_id' => 98, 'name' => 'Papelaria Gama', 'mobile' => '', 'updated_at' => null],
        ['id' => 13, 'business_id' => 98, 'name' => 'Mercado Delta', 'mobile' => '48977776666', 'updated_at' => null],
        ['id' => 20, 'business_id' => 99, 'name' => 'Cliente da Outra', 'mobile' => null, 'updated_at' => null],
    ]);
}

/** @param  array<string, mixed>  $extra */
function cfsTitulo(int $biz, ?int $cliente, float $valor, string $venc, array $extra = []): int
{
    $id = (int) DB::table('fin_titulos')->insertGetId(array_merge([
        'business_id' => $biz, 'tipo' => 'receber', 'status' => 'aberto', 'cliente_id' => $cliente,
        'valor_total' => $valor, 'valor_aberto' => $valor,
        'emissao' => CarbonImmutable::parse($venc)->subDays(30)->toDateString(), 'vencimento' => $venc,
    ], $extra));
    DB::table('fin_titulos')->where('id', $id)->update(['numero' => 'R-'.$id]);

    return $id;
}

/**
 * Usuário de mentira: papéis e permissões Spatie que o código pergunta.
 *
 * @param  list<string>  $papeis
 * @param  list<string>  $permissoes
 */
function cfsUsuario(int $id, array $papeis, array $permissoes): Autenticavel
{
    $u = new class extends Autenticavel
    {
        /** @var list<string> */
        public array $papeis = [];

        /** @var list<string> */
        public array $permissoes = [];

        public function hasRole(string $papel): bool
        {
            return in_array($papel, $this->papeis, true);
        }

        public function can($abilities, $arguments = []): bool
        {
            return in_array($abilities, $this->permissoes, true);
        }
    };
    $u->papeis = $papeis;
    $u->permissoes = $permissoes;
    $u->setAttribute('id', $id);

    return $u;
}

/** Quem cuida do financeiro: vê e edita lançamentos e edita cliente. Não é o dono. */
function cfsFinanceiro(int $id = 21): Autenticavel
{
    return cfsUsuario($id, ['Financeiro#98'], ['financeiro.access', 'financeiro.contas_receber.view', 'financeiro.dashboard.view', 'customer.update']);
}

/** @param  array<string, mixed>  $dados */
function cfsReq(string $uri, string $metodo, array $dados, int $biz, Autenticavel $user): Request
{
    $req = Request::create($uri, $metodo, $dados);
    $sessao = app('session')->driver();
    $sessao->put('user.business_id', $biz);
    $sessao->forget('errors');
    $req->setLaravelSession($sessao);
    $req->setUserResolver(fn () => $user);

    return $req;
}

/** Roda a chamada; devolve o código do abort, ou null se passou. */
function cfsAbort(callable $chamada): ?int
{
    try {
        $chamada();
    } catch (HttpExceptionInterface $e) {
        return $e->getStatusCode();
    }

    return null;
}

/** `GET /forja/motor/conferencia` como o Inertia pede (JSON da página): [status, props]. */
function cfsTela(Autenticavel $user, int $biz = 98): array
{
    $req = cfsReq('/forja/motor/conferencia', 'GET', [], $biz, $user);
    $req->headers->set('X-Inertia', 'true');
    try {
        $r = app(ConferenciaController::class)->index($req, new ConferenciaDeCobrancas)->toResponse($req);
    } catch (HttpExceptionInterface $e) {
        return [$e->getStatusCode(), []];
    }

    return [$r->getStatusCode(), $r->getData(true)['props'] ?? []];
}

/** Ids dos títulos na lista, com os motivos de cada um. */
function cfsLista(int $biz = 98): array
{
    $saida = [];
    foreach ((new ConferenciaDeCobrancas)->conferir($biz, cfsHoje())['titulos'] as $t) {
        $saida[$t['id']] = array_column($t['motivos'], 'motivo');
    }

    return $saida;
}

/** `POST /forja/motor/conferencia/{id}/celular`: devolve o erro da linha, null se gravou, ou 'HTTP <código>'. */
function cfsCelular(int $titulo, string $celular, Autenticavel $user, int $biz = 98): ?string
{
    $req = cfsReq('/forja/motor/conferencia/'.$titulo.'/celular', 'POST', ['celular' => $celular], $biz, $user);
    $codigo = cfsAbort(fn () => app(ConferenciaController::class)->celular($req, $titulo, new ConferenciaDeCobrancas));
    if ($codigo !== null) {
        return 'HTTP '.$codigo;
    }
    $erros = app('session')->driver()->get('errors');

    return $erros?->getBag('default')->first('celular') ?: null;
}

/**
 * `PUT /financeiro/unificado/{id}` com o formulário da gaveta "Editar" (os campos que ela manda).
 *
 * @param  array<string, mixed>  $mudanca
 */
function cfsEditarNaUnificada(int $titulo, array $mudanca, Autenticavel $user, int $biz = 98): void
{
    $atual = DB::table('fin_titulos')->where('business_id', $biz)->where('id', $titulo)->first();
    $dados = array_merge([
        'cliente_descricao' => $atual->cliente_descricao,
        'observacoes'       => $atual->observacoes,
        'vencimento'        => substr((string) $atual->vencimento, 0, 10),
    ], $mudanca);
    $base = cfsReq('/financeiro/unificado/'.$titulo, 'PUT', $dados, $biz, $user);
    $req = UpdateTituloRequest::createFrom($base);
    $req->setContainer(app())->setRedirector(app('redirect'));
    $req->setUserResolver(fn () => $user);
    $req->setLaravelSession($base->session());
    $req->validateResolved();

    app(UnificadoController::class)->update($req, $titulo);
}

/** O dono da empresa 98 (papel Admin#98). */
function cfsDono(int $id = 7, int $biz = 98): Autenticavel
{
    return cfsUsuario($id, ['Admin#'.$biz], ['financeiro.access', 'financeiro.dashboard.view', 'financeiro.contas_receber.view']);
}

/** Pendências de valor da empresa: título => [valor anterior, valor novo, status] (a última de cada título). */
function cfsPendencias(int $biz = 98): array
{
    $saida = [];
    foreach (DB::table('fin_titulo_valor_pendencias')->where('business_id', $biz)->orderBy('id')->get() as $p) {
        $saida[(int) $p->titulo_id] = [(float) $p->valor_anterior, (float) $p->valor_novo, $p->status];
    }

    return $saida;
}

function cfsPendenciaAberta(int $titulo, int $biz = 98): int
{
    return (int) DB::table('fin_titulo_valor_pendencias')->where('business_id', $biz)
        ->where('titulo_id', $titulo)->where('status', 'pendente')->value('id');
}

/**
 * `POST /forja/motor/valor-pendente/{id}/confirmar|recusar`: null se passou, o erro da tela, ou
 * 'HTTP <código>' (registro de outra empresa vira 404, como o handler responde ao findOrFail).
 */
function cfsDecidirValor(int $pendencia, string $acao, Autenticavel $user, int $biz = 98): ?string
{
    $req = cfsReq('/forja/motor/valor-pendente/'.$pendencia.'/'.$acao, 'POST', [], $biz, $user);
    $metodo = $acao === 'confirmar' ? 'confirmarValor' : 'recusarValor';
    try {
        app(ConferenciaController::class)->{$metodo}($req, $pendencia, app(ValorDoTituloPeloDono::class));
    } catch (HttpExceptionInterface $e) {
        return 'HTTP '.$e->getStatusCode();
    } catch (ModelNotFoundException) {
        return 'HTTP 404';
    }
    $erros = app('session')->driver()->get('errors');

    return $erros?->getBag('default')->first('valor_pendente') ?: null;
}

/** `POST /financeiro/unificado/bulk` com `action=cancelar`, o cancelar da Visão Unificada. */
function cfsCancelarNaUnificada(int $titulo, Autenticavel $user, int $biz = 98): void
{
    $req = cfsReq('/financeiro/unificado/bulk', 'POST', ['action' => 'cancelar', 'ids' => [$titulo]], $biz, $user);
    app(UnificadoController::class)->bulk($req);
}

function cfsCiclo(int $biz = 98): ContextoDoCiclo
{
    return new ContextoDoCiclo($biz, cfsHoje(), (array) config('projectmgmt.motor', []), null, 50000.0);
}

/** O que o motor cobraria hoje: cliente_id => [título => valor]. */
function cfsCobranca(int $biz = 98): array
{
    $saida = [];
    foreach (app(CobrancaVencidosFonte::class)->candidatas(cfsCiclo($biz)) as $c) {
        $saida[$c->explicacao['cliente_id']] = $c->explicacao['titulos'];
    }
    ksort($saida);

    return $saida;
}

beforeEach(function () {
    if (config('database.default') !== 'sqlite') {
        $this->markTestSkipped('tabelas sintéticas só no sqlite :memory:');
    }
    Carbon::setTestNow(Carbon::parse('2026-12-14 12:00:00', 'UTC'));
    activity()->disableLogging();
    cfsMontar();
});

afterEach(function () {
    Carbon::setTestNow();
    activity()->enableLogging();
    if (config('database.default') === 'sqlite') {
        cfsDerrubar();
    }
});

it('UC-MOTOR-390 · UC-MOTOR-391 · UC-MOTOR-392 · UC-MOTOR-393 · o financeiro arruma os quatro tipos pela conferência e o motor só cobra depois', function () {
    $zero = cfsTitulo(98, 10, 0.0, '2026-12-01');                                       // valor zero
    $longe = cfsTitulo(98, 11, 500.0, '2029-11-30', ['emissao' => '2026-11-01']);      // vencimento digitado errado
    $dupA = cfsTitulo(98, 13, 250.0, '2026-12-05');                                     // repetidos
    $dupB = cfsTitulo(98, 13, 250.0, '2026-12-06');
    $semCel = cfsTitulo(98, 12, 180.0, '2026-12-02');                                   // cliente sem celular
    $fin = cfsFinanceiro();

    // Antes: os cinco na lista, e o motor não cobra nenhum (os três vencidos com valor estão bloqueados).
    expect(cfsLista())->toBe([
        $zero   => ['valor_zero_ou_negativo'],
        $longe  => ['vencimento_fora_do_normal'],
        $dupA   => ['possivel_duplicado'],
        $dupB   => ['possivel_duplicado'],
        $semCel => ['sem_celular'],
    ]);
    $ctx = cfsCiclo();
    expect(app(CobrancaVencidosFonte::class)->candidatas($ctx))->toBe([])
        ->and($ctx->contador('conferencia_suspeitos'))->toBe(3);

    // O financeiro abre a tela: 200, a lista, e a tela sabe o que ele pode fazer.
    [$status, $props] = cfsTela($fin);
    $porId = array_column($props['titulos'], null, 'id');
    expect($status)->toBe(200)
        ->and(array_keys($porId))->toBe([$zero, $longe, $dupA, $dupB, $semCel])
        ->and($props['pode'])->toBe(['papel' => 'financeiro', 'marcar_certo' => false, 'editar_celular' => true, 'corrigir_no_financeiro' => true])
        ->and($porId[$semCel]['celular_editavel'])->toBeTrue()
        ->and($porId[$zero]['href'])->toBe('/financeiro/unificado?lente=receber&busca=R-'.$zero.'&data_campo=vencimento&data_inicio=2026-12-01&data_fim=2026-12-01');

    // 1. Valor zero: corrige o valor na gaveta da Visão Unificada. Quem mexe é o financeiro, então
    //    o valor novo espera o dono (decisão [W] 2026-12-14): o título segue zerado e na lista até o
    //    dono confirmar; confirmado, passa a 350 e sai da lista.
    cfsEditarNaUnificada($zero, ['valor_total' => '350.00'], $fin);
    expect((float) DB::table('fin_titulos')->where('id', $zero)->value('valor_aberto'))->toBe(0.0)
        ->and(cfsLista())->toHaveKey($zero)
        ->and(cfsPendencias())->toBe([$zero => [0.0, 350.0, 'pendente']]);
    expect(cfsDecidirValor(cfsPendenciaAberta($zero), 'confirmar', cfsDono()))->toBeNull();
    expect((float) DB::table('fin_titulos')->where('id', $zero)->value('valor_aberto'))->toBe(350.0)
        ->and(cfsLista())->not->toHaveKey($zero);

    // 2. Vencimento fora do normal: corrige a data. Sai da lista.
    cfsEditarNaUnificada($longe, ['vencimento' => '2026-11-30'], $fin);
    expect(substr((string) DB::table('fin_titulos')->where('id', $longe)->value('vencimento'), 0, 10))->toBe('2026-11-30')
        ->and(cfsLista())->not->toHaveKey($longe);

    // 3. Repetido: cancela o segundo na Visão Unificada. Os dois saem (o que ficou não tem mais par).
    cfsCancelarNaUnificada($dupB, $fin);
    expect(DB::table('fin_titulos')->where('id', $dupB)->value('status'))->toBe('cancelado')
        ->and(cfsLista())->not->toHaveKey($dupA)
        ->and(cfsLista())->not->toHaveKey($dupB);

    // 4. Sem celular: digita o celular na linha. Grava só dígitos, com o nono dígito, e sai da lista.
    expect(cfsCelular($semCel, '(48) 9 9123-4567', $fin))->toBeNull()
        ->and(DB::table('contacts')->where('business_id', 98)->where('id', 12)->value('mobile'))->toBe('48991234567')
        ->and(cfsLista())->toBe([]);

    // Depois: a lista vazia na tela, nada bloqueado, e o motor cobra os quatro clientes no próximo ciclo.
    [, $depois] = cfsTela($fin);
    expect($depois['titulos'])->toBe([])
        ->and($depois['geral']['quantidade'])->toBe(0)
        ->and((new ConferenciaDeCobrancas)->idsBloqueados(98, cfsHoje()))->toBe([])
        ->and(cfsCobranca())->toBe([
            10 => [$zero => 350.0],
            11 => [$longe => 500.0],
            12 => [$semCel => 180.0],
            13 => [$dupA => 250.0],
        ]);
});

it('UC-MOTOR-391 · celular que não é celular brasileiro é recusado na linha e nada muda', function () {
    $semCel = cfsTitulo(98, 12, 180.0, '2026-12-02');
    $semCliente = cfsTitulo(98, null, 90.0, '2026-12-03', ['cliente_descricao' => 'Balcão']);
    $fin = cfsFinanceiro();

    expect(cfsCelular($semCel, '9912', $fin))->toBe('Digite um celular com DDD, por exemplo (48) 99999-1234.')
        ->and(cfsCelular($semCel, '(48) 3333-4444', $fin))->toBe('Digite um celular com DDD, por exemplo (48) 99999-1234.') // fixo
        ->and(cfsCelular($semCel, '(48) 8123-4567', $fin))->toBeNull() // celular antigo de 10 dígitos ganha o nono
        ->and(DB::table('contacts')->where('id', 12)->value('mobile'))->toBe('48981234567')
        // título sem cliente cadastrado: o conserto é no financeiro, não aqui
        ->and(cfsCelular($semCliente, '48991234567', $fin))->toBe('Este título não tem cliente cadastrado. Ligue o título a um cliente no financeiro.')
        ->and(cfsLista())->toBe([$semCliente => ['sem_celular']]);

    // título que não está na conferência por falta de celular não grava nada
    $comCel = cfsTitulo(98, 10, 70.0, '2026-12-04');
    expect(cfsCelular($comCel, '48991110000', $fin))->toBe('Este título não está mais na conferência por falta de celular.')
        ->and(DB::table('contacts')->where('id', 10)->value('mobile'))->toBe('(48) 99999-1234');
});

it('UC-MOTOR-394 · a empresa 99 não vê nem arruma título da 98, e o cadastro da 98 não vaza para a 99', function () {
    $da98 = cfsTitulo(98, 12, 180.0, '2026-12-02');
    $mesmoId = cfsTitulo(99, 12, 300.0, '2026-12-02');   // cliente 12 é da 98: na 99, "não encontrado"
    $da99 = cfsTitulo(99, 20, 400.0, '2026-12-03');
    $fin99 = cfsUsuario(31, ['Financeiro#99'], ['financeiro.contas_receber.view', 'financeiro.dashboard.view', 'customer.update']);

    [$status, $props] = cfsTela($fin99, 99);
    $porId = array_column($props['titulos'], null, 'id');
    expect($status)->toBe(200)
        ->and(array_keys($porId))->toBe([$mesmoId, $da99])
        ->and($porId[$mesmoId]['cliente'])->not->toBe('Papelaria Gama')
        ->and($porId[$mesmoId]['celular_editavel'])->toBeFalse()
        ->and($porId[$da99]['celular_editavel'])->toBeTrue();

    // pela sessão da 99: o título da 98 não existe, e o cliente 12 do título da 99 não é cadastro dela
    expect(cfsCelular($da98, '48991234567', $fin99, 99))->toBe('Este título não está mais na conferência por falta de celular.')
        ->and(cfsCelular($mesmoId, '48991234567', $fin99, 99))->toBe('Este título não tem cliente cadastrado. Ligue o título a um cliente no financeiro.')
        ->and(DB::table('contacts')->where('business_id', 98)->where('id', 12)->value('mobile'))->toBe('');

    // a 99 grava o próprio cliente; a 98 continua igual e o título dela segue na lista dela
    expect(cfsCelular($da99, '48991234567', $fin99, 99))->toBeNull()
        ->and(DB::table('contacts')->where('business_id', 99)->where('id', 20)->value('mobile'))->toBe('48991234567')
        ->and(DB::table('contacts')->where('business_id', 98)->where('id', 12)->value('mobile'))->toBe('')
        ->and(cfsLista(98))->toBe([$da98 => ['sem_celular']])
        ->and(cfsLista(99))->toBe([$mesmoId => ['sem_celular']]);
});

it('UC-MOTOR-390 · sem a permissão do financeiro é 403; sem editar cliente não grava celular; "Está certo" segue do dono', function () {
    $semCel = cfsTitulo(98, 12, 180.0, '2026-12-02');
    $vendedor = cfsUsuario(41, ['Vendas#98'], ['sell.view', 'customer.update']);
    $soVe = cfsUsuario(42, ['Financeiro#98'], ['financeiro.contas_receber.view']);
    $dono = cfsUsuario(7, ['Admin#98'], []);

    expect(cfsTela($vendedor)[0])->toBe(403)
        ->and(cfsCelular($semCel, '48991234567', $vendedor))->toBe('HTTP 403');

    [$status, $props] = cfsTela($soVe);
    expect($status)->toBe(200)
        ->and($props['pode'])->toBe(['papel' => 'financeiro', 'marcar_certo' => false, 'editar_celular' => false, 'corrigir_no_financeiro' => false])
        ->and(cfsCelular($semCel, '48991234567', $soVe))->toBe('HTTP 403')
        ->and(DB::table('contacts')->where('id', 12)->value('mobile'))->toBe('');

    // "Está certo" é a decisão de cobrar do jeito que está: o financeiro recebe 403, o dono marca
    $marcar = fn (Autenticavel $u) => cfsAbort(fn () => app(ConferenciaController::class)->marcar(
        cfsReq('/forja/motor/conferencia/'.$semCel, 'POST', ['motivo' => 'sem_celular'], 98, $u), $semCel, new ConferenciaDeCobrancas,
    ));
    expect($marcar(cfsFinanceiro()))->toBe(403)
        ->and($marcar($dono))->toBeNull()
        ->and(cfsLista())->toBe([])
        ->and(cfsTela($dono)[1]['pode'])->toBe(['papel' => 'dono', 'marcar_certo' => true, 'editar_celular' => true, 'corrigir_no_financeiro' => true]);
});

it('UC-MOTOR-392 · o link de cada linha cai no título na Visão Unificada (filtros que ela lê)', function () {
    $longe = cfsTitulo(98, 11, 500.0, '2029-11-30', ['emissao' => '2026-11-01']);
    $outroDia = cfsTitulo(98, 11, 500.0, '2029-11-29', ['emissao' => '2026-11-01']);
    $semNumero = cfsTitulo(98, 11, 0.0, '2026-12-01');
    DB::table('fin_titulos')->where('id', $semNumero)->update(['numero' => null]);
    $porId = array_column((new ConferenciaDeCobrancas)->conferir(98, cfsHoje())['titulos'], null, 'id');

    // Os filtros que o link leva, lidos pelo próprio parseFilters da Visão Unificada.
    $filtros = function (string $href): array {
        parse_str((string) parse_url($href, PHP_URL_QUERY), $q);
        $m = new ReflectionMethod(UnificadoController::class, 'parseFilters');

        return $m->invoke(app(UnificadoController::class), Request::create('/financeiro/unificado', 'GET', $q));
    };
    $f = $filtros($porId[$longe]['href']);
    expect([$f['lente'], $f['busca'], $f['data_campo'], $f['data_inicio'], $f['data_fim']])
        ->toBe(['receber', 'R-'.$longe, 'vencimento', '2029-11-30', '2029-11-30']);

    // A mesma consulta da lista (empresa, tipo, aberto, busca no número, dia do vencimento) acha só ele.
    $acha = fn (array $f) => DB::table('fin_titulos')->where('business_id', 98)->where('tipo', $f['lente'])
        ->whereIn('status', ['aberto', 'parcial'])->whereNull('deleted_at')
        ->when($f['busca'] !== '', fn ($q) => $q->where('numero', 'like', '%'.$f['busca'].'%'))
        ->whereBetween('vencimento', [$f['data_inicio'], $f['data_fim']])->pluck('id')->map(fn ($id) => (int) $id)->all();
    expect($acha($f))->toBe([$longe]);

    // Título sem número também ganha link: o dia do vencimento na aba A receber.
    $fs = $filtros($porId[$semNumero]['href']);
    expect($fs['busca'])->toBe('')
        ->and($acha($fs))->toContain($semNumero)
        ->and($acha($fs))->not->toContain($outroDia);
});

it('UC-MOTOR-390 · rota do celular no grupo do motor, apontando para a conferência', function () {
    $rota = Route::getRoutes()->getByName('forja.motor.conferencia.celular');

    expect($rota)->not->toBeNull()
        ->and($rota->uri())->toBe('forja/motor/conferencia/{titulo}/celular')
        ->and($rota->methods())->toContain('POST')
        ->and($rota->getActionName())->toBe(ConferenciaController::class.'@celular')
        ->and($rota->gatherMiddleware())->toContain('auth')->toContain('SetSessionData');
});

it('UC-MOTOR-410 · valor mudado pelo financeiro espera o dono: o motor cobra o antigo até a confirmação e o novo depois', function () {
    // Título de 300 com 100 já pagos: em aberto 200. O financeiro pede 450.
    $t = cfsTitulo(98, 10, 300.0, '2026-12-01');
    DB::table('fin_titulo_baixas')->insert(['business_id' => 98, 'titulo_id' => $t, 'valor_baixa' => 100, 'data_baixa' => '2026-12-02']);
    DB::table('fin_titulos')->where('id', $t)->update(['valor_aberto' => 200, 'status' => 'parcial']);
    $fin = cfsFinanceiro();

    expect(cfsCobranca())->toBe([10 => [$t => 200.0]]);

    cfsEditarNaUnificada($t, ['valor_total' => '450.00'], $fin);

    // Antes de o dono confirmar: o título não mudou, o motor cobra os mesmos 200 e o dono vê o pedido.
    $titulo = DB::table('fin_titulos')->where('id', $t)->first();
    expect((float) $titulo->valor_total)->toBe(300.0)
        ->and((float) $titulo->valor_aberto)->toBe(200.0)
        ->and(cfsCobranca())->toBe([10 => [$t => 200.0]])
        ->and(cfsPendencias())->toBe([$t => [300.0, 450.0, 'pendente']]);
    $paraODono = app(ValorDoTituloPeloDono::class)->abertas(98);
    expect($paraODono)->toHaveCount(1)
        ->and($paraODono[0]['titulo_id'])->toBe($t)
        ->and($paraODono[0]['valor_anterior'])->toBe(300.0)
        ->and($paraODono[0]['valor_novo'])->toBe(450.0)
        ->and($paraODono[0]['solicitado_por'])->toBe('Fernanda Financeiro');

    // Quem não é o dono não confirma.
    expect(cfsDecidirValor(cfsPendenciaAberta($t), 'confirmar', $fin))->toBe('HTTP 403')
        ->and((float) DB::table('fin_titulos')->where('id', $t)->value('valor_total'))->toBe(300.0);

    // O dono confirma: 450 de total, 450 − 100 pagos = 350 em aberto, e é isso que o motor cobra.
    expect(cfsDecidirValor(cfsPendenciaAberta($t), 'confirmar', cfsDono()))->toBeNull();
    $titulo = DB::table('fin_titulos')->where('id', $t)->first();
    expect((float) $titulo->valor_total)->toBe(450.0)
        ->and((float) $titulo->valor_aberto)->toBe(350.0)
        ->and(cfsCobranca())->toBe([10 => [$t => 350.0]])
        ->and(cfsPendencias())->toBe([$t => [300.0, 450.0, 'confirmado']])
        ->and(app(ValorDoTituloPeloDono::class)->abertas(98))->toBe([]);

    // Segundo caminho da mesma conta: o dono muda direto um título igual e chega nos mesmos 350.
    $igual = cfsTitulo(98, 11, 300.0, '2026-12-01');
    DB::table('fin_titulo_baixas')->insert(['business_id' => 98, 'titulo_id' => $igual, 'valor_baixa' => 100, 'data_baixa' => '2026-12-02']);
    DB::table('fin_titulos')->where('id', $igual)->update(['valor_aberto' => 200, 'status' => 'parcial']);
    cfsEditarNaUnificada($igual, ['valor_total' => '450.00'], cfsDono());
    expect((float) DB::table('fin_titulos')->where('id', $igual)->value('valor_aberto'))->toBe(350.0)
        ->and(cfsPendencias())->not->toHaveKey($igual);
});

it('UC-MOTOR-411 · recusar mantém o valor; pedir de novo substitui; título mudado depois do pedido não é confirmado', function () {
    $t = cfsTitulo(98, 10, 300.0, '2026-12-01');
    $fin = cfsFinanceiro();

    // Recusado: o título fica em 300 e o motor segue cobrando 300.
    cfsEditarNaUnificada($t, ['valor_total' => '280.00'], $fin);
    expect(cfsDecidirValor(cfsPendenciaAberta($t), 'recusar', cfsDono()))->toBeNull()
        ->and((float) DB::table('fin_titulos')->where('id', $t)->value('valor_total'))->toBe(300.0)
        ->and(cfsPendencias())->toBe([$t => [300.0, 280.0, 'recusado']])
        ->and(cfsCobranca())->toBe([10 => [$t => 300.0]]);

    // Pedir duas vezes: só a última fica aberta; a primeira vira "substituído".
    cfsEditarNaUnificada($t, ['valor_total' => '310.00'], $fin);
    $primeira = cfsPendenciaAberta($t);
    cfsEditarNaUnificada($t, ['valor_total' => '320.00'], $fin);
    expect(DB::table('fin_titulo_valor_pendencias')->where('id', $primeira)->value('status'))->toBe('substituido')
        ->and(cfsPendencias())->toBe([$t => [300.0, 320.0, 'pendente']]);

    // O título mudou depois do pedido (aqui, o próprio dono pôs 305): confirmar o pedido velho é
    // recusado com o motivo, e o título fica com o que o dono pôs.
    cfsEditarNaUnificada($t, ['valor_total' => '305.00'], cfsDono());
    expect(cfsDecidirValor(cfsPendenciaAberta($t), 'confirmar', cfsDono()))
        ->toBe('O título mudou depois do pedido (valor, pagamento ou cancelamento). Nada foi alterado; peça o valor de novo se ainda for o caso.')
        ->and((float) DB::table('fin_titulos')->where('id', $t)->value('valor_total'))->toBe(305.0)
        ->and(cfsPendencias())->toBe([$t => [300.0, 320.0, 'substituido']]);

    // Mudar outra coisa sem mexer no valor não cria pedido.
    $outro = cfsTitulo(98, 11, 90.0, '2026-12-03');
    cfsEditarNaUnificada($outro, ['valor_total' => '90.00', 'vencimento' => '2026-12-04'], $fin);
    expect(cfsPendencias())->not->toHaveKey($outro);
});

it('UC-MOTOR-412 · o dono da 99 não vê nem confirma o pedido de valor da 98', function () {
    $t = cfsTitulo(98, 10, 300.0, '2026-12-01');
    cfsEditarNaUnificada($t, ['valor_total' => '450.00'], cfsFinanceiro());
    $pendencia = cfsPendenciaAberta($t);

    $dono99 = cfsDono(31, 99);
    cfsReq('/forja/motor', 'GET', [], 99, $dono99);
    expect(app(ValorDoTituloPeloDono::class)->abertas(99))->toBe([])
        ->and(cfsDecidirValor($pendencia, 'confirmar', $dono99, 99))->toBe('HTTP 404')
        ->and(cfsDecidirValor($pendencia, 'recusar', $dono99, 99))->toBe('HTTP 404')
        ->and((float) DB::table('fin_titulos')->where('id', $t)->value('valor_total'))->toBe(300.0)
        ->and(cfsPendencias())->toBe([$t => [300.0, 450.0, 'pendente']]);
});
