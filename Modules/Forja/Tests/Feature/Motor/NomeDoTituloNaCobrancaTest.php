<?php

declare(strict_types=1);

use App\Tenancy\ContextoEmpresa;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Acoes\AcaoDeCobranca;
use Modules\Forja\Services\Motor\Acoes\ExecutorDeAcoes;
use Modules\Forja\Services\Motor\Acoes\NomeDoTitulo;

uses(Tests\TestCase::class);

/**
 * UC-MOTOR-546 e 547 (US-FORJA-014): a cobrança e o lembrete chamam a mensalidade pelo mês, e não pelo
 * código interno. Empresas 98 e 99, clientes e valores inventados. Tabelas sintéticas, só no sqlite :memory:.
 *
 * @covers-us US-FORJA-014
 */
function nomeTitMigrations(): array
{
    $dir = base_path('Modules/Forja/Database/Migrations/');

    return array_map(static fn (string $arq): object => require $dir.$arq, [
        '2026_12_12_100000_create_forja_motor_tables.php',
        '2026_12_12_200000_motor_fase2_objetivos_e_resumo.php',
        '2026_12_12_300000_motor_fase3_execucao.php',
        '2026_12_12_330000_motor_fase4_regras_do_dono.php',
    ]);
}

function nomeTitDerrubar(): void
{
    foreach (array_reverse(nomeTitMigrations()) as $m) {
        $m->down();
    }
    foreach (['fin_titulos', 'contacts', 'business'] as $t) {
        Schema::dropIfExists($t);
    }
}

function nomeTitRs(float $v): string
{
    return 'R$ '.number_format($v, 2, ',', '.');
}

/** Os títulos do cliente 101 (empresa 98): [id => [numero, observação, vencimento, valor]]. */
function nomeTitGravar(array $titulos, int $biz = 98, int $cliente = 101): void
{
    foreach ($titulos as $id => [$numero, $obs, $vence, $valor]) {
        DB::table('fin_titulos')->insert([
            'id' => $id, 'business_id' => $biz, 'numero' => $numero, 'tipo' => 'receber', 'status' => 'aberto',
            'cliente_id' => $cliente, 'observacoes' => $obs, 'vencimento' => $vence, 'valor_aberto' => $valor,
        ]);
    }
}

/** @param  list<int>  $ids */
function nomeTitPreparar(array $ids, string $acao = 'cobrar_cliente'): array
{
    static $n = 0;
    $n++;
    $t = Tarefa::query()->create([
        'business_id' => 98, 'ciclo_data' => '2026-12-14', 'objetivo' => 'caixa', 'acao_tipo' => $acao,
        'acao_chave' => $acao.':teste', 'chave' => $acao.':nome-'.$n, 'titulo' => 'Teste', 'rs_em_jogo' => 100.0,
        'explicacao' => ['cliente' => 'Ana Souza', 'cliente_id' => 101, 'titulos' => array_fill_keys($ids, 1.0)],
        'chance' => 0.5, 'urgencia' => 1.0, 'minutos_dono' => 3, 'risco' => 0.1, 'pontuacao' => 50.0,
        'grupo' => Tarefa::GRUPO_TRATADO, 'aviso' => 'lista', 'status' => Tarefa::PROPOSTA,
    ]);

    return app(ContextoEmpresa::class)->comEmpresa(98, fn () => app(ExecutorDeAcoes::class)->acao($acao)->preparar(98, $t));
}

beforeEach(function () {
    if (config('database.default') !== 'sqlite') {
        $this->markTestSkipped('tabelas sintéticas só no sqlite :memory:');
    }
    Carbon::setTestNow(Carbon::parse('2026-12-14 13:00:00', 'UTC')->setTimezone((string) config('app.timezone')));
    config(['financeiro.link_pagamento.enabled' => false]);
    nomeTitDerrubar();
    foreach (nomeTitMigrations() as $m) {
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
    });
    Schema::create('fin_titulos', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->string('numero', 20)->nullable();
        $t->string('tipo');
        $t->string('status');
        $t->unsignedInteger('cliente_id')->nullable();
        $t->text('observacoes')->nullable();
        $t->decimal('valor_aberto', 14, 2)->default(0);
        $t->date('vencimento');
        $t->timestamp('deleted_at')->nullable();
    });
    DB::table('business')->insert([['id' => 98, 'name' => 'Gráfica Noventa e Oito'], ['id' => 99, 'name' => 'Gráfica Noventa e Nove']]);
    DB::table('contacts')->insert([
        ['id' => 101, 'business_id' => 98, 'name' => 'Ana Souza', 'mobile' => '48999991234'],
        ['id' => 201, 'business_id' => 99, 'name' => 'Cliente da Outra', 'mobile' => '48966664444'],
    ]);
});

afterEach(function () {
    Carbon::setTestNow();
    if (config('database.default') === 'sqlite') {
        nomeTitDerrubar();
    }
});

it('UC-MOTOR-546 · o mês sai só da observação que diz com clareza que é a mensalidade', function (?string $obs, ?string $mes) {
    expect(NomeDoTitulo::mesDaMensalidade($obs))->toBe($mes);
})->with([
    'contrato e mês curto'   => ['MENSALIDADE REFERENTE AO MÊS DE 12-1/JUL/2026', '2026-07'],
    'só o mês'               => ['MENSALIDADE REFERENTE AO MÊS DE AGO/2026', '2026-08'],
    'mês só em número'       => ['MENSALIDADE REFERENTE AO MÊS DE 2026-07', null],
    'mês por extenso'        => ['REFERENTE A MENSALIDADE DO MÊS 1234/MARÇO/2026', '2026-03'],
    'março sem cedilha'      => ['Referente a mensalidade do mes 1234/marco/2026', '2026-03'],
    'sem a barra do ano'     => ['REFERENTE A MENSALIDADE DO MÊS 123/JAN2026', '2026-01'],
    'renegociação'           => ['RENEGOCIAÇÃO REF MENSALIDADES DE JAN/2026 A MAR/2026', null],
    'parcelamento'           => ['PARCELAMENTO DE DÍVIDA REFERENTE A MENSALIDADE E BOLETO', null],
    'com texto depois'       => ['REFERENTE A MENSALIDADE DO MÊS 1234/MAR/2026 (RESTANTE)', null],
    'palavra que não é mês'  => ['MENSALIDADE REFERENTE AO MÊS DE JULGAMENTO/2026', null],
    'mês 13'                 => ['MENSALIDADE REFERENTE AO MÊS DE 2026-13', null],
    'plano anual'            => ['ANUIDADE 2026', null],
    'vazia'                  => ['', null],
    'nula'                   => [null, null],
]);

it('UC-MOTOR-546 · a cobrança diz "Mensalidade de julho", pelo mês da observação e não pelo do vencimento', function () {
    nomeTitGravar([
        1 => ['12-1M-7', 'MENSALIDADE REFERENTE AO MÊS DE 12-1/JUL/2026', '2026-08-10', 350.10],
        2 => ['12-1M-8', 'MENSALIDADE REFERENTE AO MÊS DE 12-1/AGO/2026', '2026-09-10', 350.20],
    ]);
    $p = nomeTitPreparar([1, 2]);

    expect($p['mensagem'])->toBe(
        "Olá, Ana! Aqui é da Gráfica Noventa e Oito.\n\n"
        ."Constam em aberto as mensalidades abaixo:\n"
        ."- Mensalidade de julho, vencida em 10/08/2026: ".nomeTitRs(350.10)."\n"
        ."- Mensalidade de agosto, vencida em 10/09/2026: ".nomeTitRs(350.20)."\n\n"
        ."Total em aberto: ".nomeTitRs(700.30).".\n\n"
        .'Se já pagou, por favor desconsidere esta mensagem.'
    )
        // A soma por dois caminhos: a do sistema e a do banco.
        ->and($p['campos']['total'])->toBe(700.30)
        ->and(round((float) DB::table('fin_titulos')->where('business_id', 98)->sum('valor_aberto'), 2))->toBe(700.30);
});

it('UC-MOTOR-546 · mensalidade e título comum juntos: cada um com o seu nome, no mesmo total', function () {
    nomeTitGravar([
        1 => ['12-1M-7', 'MENSALIDADE REFERENTE AO MÊS DE 12-1/JUL/2026', '2026-08-10', 350.00],
        2 => ['R-20', null, '2026-09-10', 150.00],
    ]);

    expect(nomeTitPreparar([1, 2])['mensagem'])
        ->toContain('Constam em aberto os valores abaixo:')
        ->toContain('- Mensalidade de julho, vencida em 10/08/2026: '.nomeTitRs(350.00))
        ->toContain('- Título R-20, vencido em 10/09/2026: '.nomeTitRs(150.00))
        ->toContain('Total em aberto: '.nomeTitRs(500.00).'.');
});

it('UC-MOTOR-546 · o ano aparece quando não é o do vencimento, e a virada do ano não muda o texto aprovado', function () {
    nomeTitGravar([1 => ['12-1M-12', 'MENSALIDADE REFERENTE AO MÊS DE 12-1/DEZ/2025', '2026-01-10', 350.00]]);
    $antes = nomeTitPreparar([1]);
    Carbon::setTestNow(Carbon::parse('2027-01-04 13:00:00', 'UTC'));
    $depois = nomeTitPreparar([1]);

    expect($antes['mensagem'])->toContain('Consta em aberto a mensalidade abaixo:')
        ->toContain('- Mensalidade de dezembro de 2025, vencida em 10/01/2026: '.nomeTitRs(350.00))
        ->and($depois['hash'])->toBe($antes['hash']);
});

it('UC-MOTOR-546 · duas mensalidades do mesmo mês levam o número, para o cliente saber qual é qual', function () {
    nomeTitGravar([
        1 => ['12-1M-7', 'MENSALIDADE REFERENTE AO MÊS DE 12-1/JUL/2026', '2026-08-10', 350.00],
        2 => ['34-1M-7', 'MENSALIDADE REFERENTE AO MÊS DE 34-1/JUL/2026', '2026-08-10', 90.00],
    ]);

    expect(nomeTitPreparar([1, 2])['mensagem'])
        ->toContain('- Mensalidade de julho (título 12-1M-7), vencida em 10/08/2026: '.nomeTitRs(350.00))
        ->toContain('- Mensalidade de julho (título 34-1M-7), vencida em 10/08/2026: '.nomeTitRs(90.00));
});

it('UC-MOTOR-546 · mês só em número não é confiável: diz "Mensalidade" e o vencimento, sem inventar o mês', function () {
    nomeTitGravar([
        1 => ['RB-AUTO-1-2026-07', 'MENSALIDADE REFERENTE AO MÊS DE 2026-07', '2026-07-10', 350.00],
        2 => ['RB-AUTO-1-2026-08', 'MENSALIDADE REFERENTE AO MÊS DE 2026-08', '2026-08-10', 350.00],
    ]);
    $p = nomeTitPreparar([1, 2]);

    expect($p['mensagem'])->toContain('Constam em aberto as mensalidades abaixo:')
        ->toContain('- Mensalidade, vencida em 10/07/2026: '.nomeTitRs(350.00))
        ->toContain('- Mensalidade, vencida em 10/08/2026: '.nomeTitRs(350.00))
        ->toContain('Total em aberto: '.nomeTitRs(700.00).'.')
        ->not->toContain('RB-AUTO')->not->toContain('julho')
        ->and(array_column($p['campos']['titulos'], 'nome_no_link'))
        ->toBe(['Mensalidade com vencimento em 10/07/2026', 'Mensalidade com vencimento em 10/08/2026']);
});

it('UC-MOTOR-546 · o lembrete antes do vencimento usa o mesmo nome', function () {
    nomeTitGravar([1 => ['12-1M-11', 'MENSALIDADE REFERENTE AO MÊS DE 12-1/NOV/2026', '2026-12-16', 350.00]]);

    expect(nomeTitPreparar([1], 'lembrar_antes_vencimento')['mensagem'])
        ->toContain('Passando para lembrar que a mensalidade abaixo vence em breve:')
        ->toContain('- Mensalidade de novembro, vence em 16/12/2026: '.nomeTitRs(350.00));
});

it('UC-MOTOR-546 · [T0] título de outra empresa não entra na mensagem nem na soma', function () {
    nomeTitGravar([1 => ['12-1M-7', 'MENSALIDADE REFERENTE AO MÊS DE 12-1/JUL/2026', '2026-08-10', 350.00]]);
    nomeTitGravar([9 => ['77-1M-6', 'MENSALIDADE REFERENTE AO MÊS DE 77-1/JUN/2026', '2026-07-10', 999.00]], 99, 201);

    expect(nomeTitPreparar([1, 9])['mensagem'])->not->toContain('junho')->not->toContain('999,00')
        ->toContain('Total em aberto: '.nomeTitRs(350.00).'.');
});

it('UC-MOTOR-547 · sem mensalidade, a mensagem é a mesma de antes, letra por letra', function () {
    nomeTitGravar([
        1 => ['R-10', 'Venda no balcão', '2026-08-10', 100.00],
        2 => ['R-11', null, '2026-09-10', 50.00],
    ]);

    // Quem não cobra mensalidade não vê mudança, e o texto já aprovado continua valendo (mesmo hash).
    $antes = "Olá, Ana! Aqui é da Gráfica Noventa e Oito.\n\nConstam em aberto os títulos abaixo:\n"
        ."- Título R-10, vencido em 10/08/2026: ".nomeTitRs(100.00)."\n- Título R-11, vencido em 10/09/2026: ".nomeTitRs(50.00)."\n\n"
        ."Total em aberto: ".nomeTitRs(150.00).".\n\nSe já pagou, por favor desconsidere esta mensagem.";
    $p = nomeTitPreparar([1, 2]);

    expect($p['mensagem'])->toBe($antes)
        ->and($p['hash'])->toBe(AcaoDeCobranca::hash('cobrar_cliente', 'whatsapp', 101, $antes));
});
