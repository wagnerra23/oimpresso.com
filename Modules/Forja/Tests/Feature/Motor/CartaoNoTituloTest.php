<?php

declare(strict_types=1);

use Illuminate\Foundation\Auth\User as Autenticavel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Http\Controllers\Motor\MotorController;
use Modules\Forja\Services\Motor\Acoes\ExecutorDeAcoes;
use Modules\Forja\Services\Motor\CartaoDoTitulo;
use Modules\Forja\Services\Motor\ConferenciaDeCobrancas;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

uses(Tests\TestCase::class);

/**
 * Cartão do motor dentro do título a receber da Visão Unificada do financeiro
 * (`GET forja/motor/titulo/{titulo}/cartao`). O financeiro aprova sem sair da tela; a ligação
 * com o Financeiro é só no front, por HTTP.
 *
 * Empresas 1 e 2 apenas (nunca a 4, que é produção), com o mesmo id de título referenciado
 * nas duas de propósito (ADR 0093 Tier 0). Tabelas de origem sintéticas com as colunas lidas;
 * as do motor pelas próprias migrations. Só roda no sqlite :memory:. Segunda, 14/12/2026.
 *
 * @covers-us US-FORJA-012
 */
function ctMigrations(): array
{
    return [
        require base_path('Modules/Forja/Database/Migrations/2026_12_12_100000_create_forja_motor_tables.php'),
        require base_path('Modules/Forja/Database/Migrations/2026_12_12_200000_motor_fase2_objetivos_e_resumo.php'),
        require base_path('Modules/Forja/Database/Migrations/2026_12_12_300000_motor_fase3_execucao.php'),
        require base_path('Modules/Forja/Database/Migrations/2026_12_12_330000_motor_fase4_regras_do_dono.php'),
        require base_path('Modules/Forja/Database/Migrations/2026_12_12_400000_motor_fase4_conferencia.php'),
    ];
}

function ctDerrubar(): void
{
    foreach (array_reverse(ctMigrations()) as $m) {
        $m->down();
    }
    foreach (['fin_titulos', 'fin_titulo_baixas', 'contacts', 'business'] as $t) {
        Schema::dropIfExists($t);
    }
}

function ctMontar(): void
{
    ctDerrubar();
    foreach (ctMigrations() as $m) {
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

    DB::table('business')->insert([['id' => 1, 'name' => 'Gráfica Um'], ['id' => 2, 'name' => 'Gráfica Dois']]);
    DB::table('contacts')->insert([
        ['id' => 10, 'business_id' => 1, 'name' => 'Ana Souza', 'mobile' => '(48) 99999-1234', 'whatsapp_consent' => null, 'deleted_at' => null],
        ['id' => 11, 'business_id' => 1, 'name' => 'Bruno Lima', 'mobile' => '48988887777', 'whatsapp_consent' => null, 'deleted_at' => null],
        ['id' => 20, 'business_id' => 2, 'name' => 'Cliente da Outra', 'mobile' => '48977776666', 'whatsapp_consent' => null, 'deleted_at' => null],
    ]);
    // Títulos 1 e 2 da Ana (empresa 1), 3 da empresa 2, 4 a pagar, 5 apagado, 11 do Bruno.
    DB::table('fin_titulos')->insert([
        ['id' => 1, 'business_id' => 1, 'numero' => 'R-101', 'tipo' => 'receber', 'status' => 'aberto', 'cliente_id' => 10, 'valor_total' => 3000.00, 'valor_aberto' => 3000.00, 'emissao' => '2026-10-20', 'vencimento' => '2026-11-20', 'deleted_at' => null],
        ['id' => 2, 'business_id' => 1, 'numero' => 'R-102', 'tipo' => 'receber', 'status' => 'parcial', 'cliente_id' => 10, 'valor_total' => 800.00, 'valor_aberto' => 500.00, 'emissao' => '2026-11-01', 'vencimento' => '2026-12-01', 'deleted_at' => null],
        ['id' => 3, 'business_id' => 2, 'numero' => 'R-900', 'tipo' => 'receber', 'status' => 'aberto', 'cliente_id' => 20, 'valor_total' => 7000.00, 'valor_aberto' => 7000.00, 'emissao' => '2026-10-01', 'vencimento' => '2026-11-01', 'deleted_at' => null],
        ['id' => 4, 'business_id' => 1, 'numero' => 'P-1', 'tipo' => 'pagar', 'status' => 'aberto', 'cliente_id' => null, 'valor_total' => 90.00, 'valor_aberto' => 90.00, 'emissao' => '2026-11-01', 'vencimento' => '2026-12-01', 'deleted_at' => null],
        ['id' => 5, 'business_id' => 1, 'numero' => 'R-105', 'tipo' => 'receber', 'status' => 'aberto', 'cliente_id' => 10, 'valor_total' => 70.00, 'valor_aberto' => 70.00, 'emissao' => '2026-11-01', 'vencimento' => '2026-12-01', 'deleted_at' => '2026-12-10 10:00:00'],
        ['id' => 11, 'business_id' => 1, 'numero' => 'R-111', 'tipo' => 'receber', 'status' => 'aberto', 'cliente_id' => 11, 'valor_total' => 260.00, 'valor_aberto' => 260.00, 'emissao' => '2026-11-01', 'vencimento' => '2026-12-01', 'deleted_at' => null],
    ]);
}

/**
 * @param  array<int, float>  $titulos  id do título => valor em aberto
 * @param  array<string, mixed>  $extra
 */
function ctTarefa(int $biz, int $cliente, array $titulos, array $extra = []): Tarefa
{
    // a tabela tem chave única (empresa, ciclo, ação, chave): várias tarefas do mesmo cliente no teste
    // precisam de chaves diferentes; o cartão do título não olha a chave.
    static $seq = 0;
    $seq++;

    return Tarefa::query()->create(array_merge([
        'business_id'  => $biz,
        'ciclo_data'   => '2026-12-14',
        'objetivo'     => 'caixa',
        'acao_tipo'    => 'cobrar_cliente',
        'acao_chave'   => 'cobrar_cliente:teste',
        'chave'        => 'cliente:'.$cliente.':'.$seq,
        'titulo'       => 'Cobrar cliente '.$cliente,
        'explicacao'   => ['cliente' => 'Cliente '.$cliente, 'cliente_id' => $cliente, 'titulos' => $titulos, 'quantidade' => count($titulos), 'maior_atraso_dias' => 24],
        'rs_em_jogo'   => round(array_sum($titulos), 2),
        'chance'       => 0.5,
        'urgencia'     => 1.0,
        'minutos_dono' => 3,
        'risco'        => 0.1,
        'pontuacao'    => 150.0,
        'grupo'        => Tarefa::GRUPO_TRATADO,
        'aviso'        => 'lista',
        'status'       => Tarefa::PROPOSTA,
    ], $extra));
}

/** Usuário de mentira com os papéis dados (o Spatie não existe no sqlite deste teste). */
function ctUsuario(array $papeis, bool $superadmin = false): Autenticavel
{
    $u = new class extends Autenticavel
    {
        /** @var list<string> */
        public array $papeis = [];

        public bool $superadmin = false;

        public function hasRole(string $papel): bool
        {
            return in_array($papel, $this->papeis, true);
        }

        public function can($abilities, $arguments = []): bool
        {
            return $abilities === 'superadmin' && $this->superadmin;
        }
    };
    $u->papeis = $papeis;
    $u->superadmin = $superadmin;
    $u->setAttribute('id', 7);

    return $u;
}

/** Chama o endpoint de verdade (controller + serviço) com a empresa na sessão. */
function ctPedir(int $biz, Autenticavel $user, int $titulo): JsonResponse
{
    $req = Request::create('/forja/motor/titulo/'.$titulo.'/cartao', 'GET');
    $sessao = app('session')->driver();
    $sessao->put('user.business_id', $biz);
    $req->setLaravelSession($sessao);
    $req->setUserResolver(fn () => $user);

    return app(MotorController::class)->cartaoDoTitulo($req, $titulo, app(CartaoDoTitulo::class));
}

/** @return array<string, mixed> */
function ctCorpo(int $biz, int $titulo, ?Autenticavel $user = null): array
{
    $r = ctPedir($biz, $user ?? ctUsuario(['Admin#'.$biz]), $titulo);
    expect($r->getStatusCode())->toBe(200);

    return (array) $r->getData(true);
}

/** Código HTTP do abort, ou 200 se respondeu. */
function ctStatus(int $biz, int $titulo, Autenticavel $user): int
{
    try {
        return ctPedir($biz, $user, $titulo)->getStatusCode();
    } catch (HttpExceptionInterface $e) {
        return $e->getStatusCode();
    }
}

beforeEach(function () {
    if (config('database.default') !== 'sqlite') {
        $this->markTestSkipped('tabelas sintéticas só no sqlite :memory:');
    }
    Carbon::setTestNow(Carbon::parse('2026-12-14 13:00:00', 'UTC'));
    config(['projectmgmt.motor.envio_cliente' => false, 'financeiro.link_pagamento.enabled' => false]);
    ctMontar();
});

afterEach(function () {
    Carbon::setTestNow();
    if (config('database.default') === 'sqlite') {
        ctDerrubar();
    }
});

it('UC-MOTOR-140 · UC-FMOT-01 · proposta pendente aparece dentro do título, com o texto exato e o hash que o dono aprova', function () {
    $t = ctTarefa(1, 10, [1 => 3000.0, 2 => 500.0]);
    $esperado = app(ExecutorDeAcoes::class)->acao('cobrar_cliente')->preparar(1, $t);

    $r = ctCorpo(1, 1);

    expect($r['situacao'])->toBe('cartao')
        ->and($r['titulo_id'])->toBe(1)
        ->and($r['suspeito'])->toBeNull()
        ->and($r['outros_titulos'])->toBe(1)
        ->and($r['envio_ligado'])->toBeFalse()
        ->and(array_column($r['motivos_recusa'], 'chave'))->toContain('valor_errado')
        ->and($r['cartao']['id'])->toBe($t->id)
        ->and($r['cartao']['status'])->toBe('proposta')
        ->and($r['cartao']['acao'])->toBe('cobrar_cliente')
        ->and($r['cartao']['estado']['chave'])->toBe('proposta')
        ->and($r['cartao']['mensagem']['status'])->toBe('pronto')
        ->and($r['cartao']['mensagem']['texto'])->toBe($esperado['mensagem'])
        ->and($r['cartao']['mensagem']['texto'])->toContain('R-101')->toContain('R-102')
        ->and($r['cartao']['mensagem']['hash'])->toBe($esperado['hash'])
        ->and($r['cartao']['mensagem']['destinatario'])->toBe(['nome' => 'Ana Souza', 'celular' => '(••) •••••-1234']);

    // o outro título da mesma cobrança mostra o mesmo cartão
    expect(ctCorpo(1, 2)['cartao']['id'])->toBe($t->id);
});

it('UC-MOTOR-141 · tarefa já decidida mostra em que pé está, e a proposta nova vence a decidida', function () {
    $mensagem = "Olá, Ana! Aqui é da Gráfica Um.\n\nConsta em aberto o título R-101.";
    $enviada = ctTarefa(1, 10, [1 => 3000.0], [
        'status'       => Tarefa::APROVADA,
        'decidida_em'  => '2026-12-10 12:00:00',
        'decidida_por' => 7,
        'preparado'    => ['status' => 'pronto', 'mensagem' => $mensagem, 'destinatario' => ['cliente_id' => 10, 'nome' => 'Ana Souza', 'celular_final' => '1234'], 'campos' => ['titulos' => [['id' => 1, 'valor_aberto' => 3000.0]]]],
        'executada_em' => '2026-12-10 13:00:00',
        'execucao'     => ['status' => 'enviada', 'canal' => 'whatsapp', 'em' => '2026-12-10T13:00:00+00:00'],
    ]);
    // decidida há mais de 30 dias: não conta
    ctTarefa(1, 10, [1 => 3000.0], ['status' => Tarefa::RECUSADA, 'decidida_em' => '2026-10-01 12:00:00', 'motivo' => 'antiga']);

    $r = ctCorpo(1, 1);
    expect($r['situacao'])->toBe('cartao')
        ->and($r['cartao']['id'])->toBe($enviada->id)
        ->and($r['cartao']['estado']['chave'])->toBe('esperando')
        ->and($r['cartao']['estado']['rotulo'])->toBe('Esperando o cliente')
        ->and($r['cartao']['mensagem']['status'])->toBe('registro')
        ->and($r['cartao']['mensagem']['texto'])->toBe($mensagem)
        ->and($r['outros_titulos'])->toBe(0);

    // o cliente pagou depois da mensagem: o mesmo cartão vira "Resolvido"
    DB::table('fin_titulo_baixas')->insert(['business_id' => 1, 'titulo_id' => 1, 'valor_baixa' => 3000.0, 'data_baixa' => '2026-12-11']);
    DB::table('fin_titulos')->where('id', 1)->update(['status' => 'quitado', 'valor_aberto' => 0]);
    expect(ctCorpo(1, 1)['cartao']['estado']['chave'])->toBe('resolvido');

    // uma proposta nova com o mesmo título passa na frente da decidida
    DB::table('fin_titulos')->where('id', 1)->update(['status' => 'aberto', 'valor_aberto' => 3000.0]);
    DB::table('fin_titulo_baixas')->delete();
    $nova = ctTarefa(1, 10, [1 => 3000.0]);
    expect(ctCorpo(1, 1)['cartao']['id'])->toBe($nova->id);
});

it('UC-MOTOR-142 · título sem cartão, título a pagar e grupo de controle devolvem vazio', function () {
    // tarefa do título 11 não pode aparecer no título 1 (o id "1" não casa com "11")
    ctTarefa(1, 11, [11 => 260.0]);
    // controle nunca aparece: mostrar estragaria a medição
    ctTarefa(1, 10, [1 => 3000.0], ['grupo' => Tarefa::GRUPO_CONTROLE, 'status' => Tarefa::CONTROLE]);
    // tarefa expirada também não
    ctTarefa(1, 10, [1 => 3000.0], ['status' => Tarefa::EXPIRADA]);

    foreach ([1, 2, 4] as $titulo) {
        $r = ctCorpo(1, $titulo);
        expect($r['situacao'])->toBe('vazio', "título {$titulo}")
            ->and($r['cartao'])->toBeNull()
            ->and($r['suspeito'])->toBeNull();
    }
    expect(ctCorpo(1, 11)['situacao'])->toBe('cartao');
});

it('UC-MOTOR-143 · título suspeito na conferência: devolve o motivo e nenhum cartão de cobrança', function () {
    $t = ctTarefa(1, 10, [1 => 3000.0, 2 => 500.0]);
    // pagamentos lançados já cobrem o valor do título 2, mas ele segue em aberto
    DB::table('fin_titulo_baixas')->insert(['business_id' => 1, 'titulo_id' => 2, 'valor_baixa' => 800.0, 'data_baixa' => '2026-12-05']);

    $r = ctCorpo(1, 2);
    expect($r['situacao'])->toBe('suspeito')
        ->and($r['cartao'])->toBeNull()
        ->and($r['suspeito']['href'])->toBe('/forja/motor/conferencia')
        ->and(array_column($r['suspeito']['motivos'], 'motivo'))->toBe([ConferenciaDeCobrancas::BAIXAS_COBREM_VALOR])
        ->and($r['suspeito']['motivos'][0]['rotulo'])->toBe('Pagamentos já cobrem o valor')
        ->and($r['suspeito']['motivos'][0]['explicacao'])->toContain('R$ 800,00');

    // o título 1, da mesma cobrança e sem suspeita, continua com o cartão
    expect(ctCorpo(1, 1)['cartao']['id'])->toBe($t->id);

    // motivo fora de `conferencia_bloqueia` não segura a cobrança
    config(['projectmgmt.motor.conferencia_bloqueia' => [ConferenciaDeCobrancas::SEM_CELULAR]]);
    expect(ctCorpo(1, 2)['situacao'])->toBe('cartao');
    config(['projectmgmt.motor.conferencia_bloqueia' => array_keys(ConferenciaDeCobrancas::MOTIVOS)]);

    // o dono confere: o cartão volta
    (new ConferenciaDeCobrancas)->marcar(1, 2, ConferenciaDeCobrancas::BAIXAS_COBREM_VALOR, 7, null, \Carbon\CarbonImmutable::parse('2026-12-14'));
    $depois = ctCorpo(1, 2);
    expect($depois['situacao'])->toBe('cartao')
        ->and($depois['cartao']['id'])->toBe($t->id);
});

it('UC-MOTOR-144 · título de outra empresa, apagado ou inexistente responde 404, e tarefa de outra empresa não vaza', function () {
    $dono1 = ctUsuario(['Admin#1']);
    expect(ctStatus(1, 3, $dono1))->toBe(404)   // título da empresa 2
        ->and(ctStatus(1, 5, $dono1))->toBe(404) // apagado
        ->and(ctStatus(1, 999, $dono1))->toBe(404);

    // a empresa 2 tem uma tarefa que cita o id 1 (que lá não existe como título dela)
    ctTarefa(2, 20, [1 => 9999.0, 3 => 7000.0]);
    expect(ctCorpo(1, 1)['situacao'])->toBe('vazio');
    expect(ctStatus(2, 1, ctUsuario(['Admin#2'])))->toBe(404);
    expect(ctCorpo(2, 3)['cartao']['mensagem']['destinatario']['nome'])->toBe('Cliente da Outra');
});

it('UC-MOTOR-145 · só o dono da empresa (ou o superadmin) vê o cartão; o resto recebe 403', function () {
    ctTarefa(1, 10, [1 => 3000.0]);

    expect(ctStatus(1, 1, ctUsuario([])))->toBe(403)
        ->and(ctStatus(1, 1, ctUsuario(['Admin#2'])))->toBe(403) // dono de outra empresa
        ->and(ctStatus(0, 1, ctUsuario(['Admin#1'])))->toBe(403) // sem empresa na sessão
        ->and(ctStatus(1, 1, ctUsuario(['Admin#1'])))->toBe(200)
        ->and(ctStatus(1, 1, ctUsuario([], true)))->toBe(200);

    $rota = Route::getRoutes()->getByName('forja.motor.titulo.cartao');
    expect($rota)->not->toBeNull()
        ->and($rota->uri())->toBe('forja/motor/titulo/{titulo}/cartao')
        ->and($rota->methods())->toContain('GET')
        ->and($rota->getActionName())->toBe(MotorController::class.'@cartaoDoTitulo')
        ->and($rota->gatherMiddleware())->toContain('auth')->toContain('SetSessionData');

    $src = (string) file_get_contents(base_path('Modules/Forja/Http/Controllers/Motor/MotorController.php'));
    expect(preg_match('/public function cartaoDoTitulo\(.*?\n    \}/s', $src, $m))->toBe(1)
        // ADR 0506: o dono, ou quem responde pelo financeiro (a trava confere a área, não só o dono).
        ->and($m[0])->toContain('$this->empresaDaArea($request, \'financeiro\')');
});

it('UC-MOTOR-146 · a ligação com o Financeiro é só no front: o PHP do Financeiro não conhece o motor', function () {
    $php = array_merge(
        glob(base_path('Modules/Financeiro/Http/Controllers/*.php')) ?: [],
        glob(base_path('Modules/Financeiro/Services/*.php')) ?: [],
    );
    expect(count($php))->toBeGreaterThan(0);
    foreach ($php as $arq) {
        $src = (string) file_get_contents($arq);
        expect(str_contains($src, 'Modules\\Forja\\Services\\Motor') || str_contains($src, 'CartaoDoTitulo'))
            ->toBeFalse("o Financeiro não pode depender do motor em PHP: {$arq}");
    }

    // a tela do título usa o componente do motor só para a receber, e ele aprova pelo endpoint de sempre
    $tela = (string) file_get_contents(base_path('resources/js/Pages/Financeiro/Unificado/Index.tsx'));
    $componente = (string) file_get_contents(base_path('Modules/Forja/Resources/js/Pages/Forja/Motor/_components/CartaoNoTitulo.tsx'));
    // onda D (UC-MOTOR-309): a decisão saiu para o DecisaoDoCartao, o mesmo da gaveta da venda e da ficha da OS
    $decisao = (string) file_get_contents(base_path('Modules/Forja/Resources/js/Pages/Forja/Motor/_components/DecisaoDoCartao.tsx'));
    expect($tela)->toContain('CartaoNoTitulo')
        ->and($tela)->toMatch("/kind === 'receivable' && \\(\\s*<CartaoNoTitulo/")
        ->and($componente)->toContain('/forja/motor/titulo/')
        ->and($componente)->toContain("import DecisaoDoCartao from './DecisaoDoCartao'")
        ->and($decisao)->toContain('/decidir')
        ->and($decisao)->toContain('preparado_hash')
        ->and($componente)->not->toContain('/envio')
        ->and($decisao)->not->toContain('/envio');
});
