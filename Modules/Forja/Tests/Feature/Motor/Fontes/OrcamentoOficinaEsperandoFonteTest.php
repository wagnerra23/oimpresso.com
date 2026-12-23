<?php

declare(strict_types=1);

use App\Contracts\Motor\LeitorDeSinais;
use App\Contracts\Motor\SinaisDoModulo;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Candidata;
use Modules\Forja\Services\Motor\ContextoDoCiclo;
use Modules\Forja\Services\Motor\Fontes\OrcamentoOficinaEsperandoFonte;
use Modules\Forja\Services\Motor\RegistroDeFontes;
use Modules\Forja\Services\Motor\TelaDoCartao;
use Modules\OficinaAuto\Services\Motor\OrcamentoEsperandoClienteSinal;

uses(Tests\TestCase::class);

/**
 * Orçamento da oficina parado vira cartão da Jana (US-FORJA-014, UC-MOTOR-530 a 534).
 *
 * Empresas fictícias 98 e 99. Tabelas sintéticas, só com as colunas que o sinal lê. Só no sqlite :memory:.
 */
const OFI_TABELAS = ['contacts', 'sale_process_stages', 'service_orders', 'oficina_service_order_items'];

function ofiDerrubar(): void
{
    foreach (OFI_TABELAS as $t) {
        Schema::dropIfExists($t);
    }
}

/** @param array<string, mixed> $extra */
function ofiOs(int $id, ?string $enviado, array $extra = [], float $valor = 0, int $biz = 98): void
{
    DB::table('service_orders')->insert($extra + [
        'id' => $id, 'business_id' => $biz, 'status' => 'orcamento', 'current_stage_id' => 3, 'approval_requested_at' => $enviado,
    ]);
    if ($valor > 0) {
        DB::table('oficina_service_order_items')->insert(['business_id' => $biz, 'service_order_id' => $id, 'valor_total' => $valor]);
    }
}

/** @return array<string, Candidata> por chave */
function ofiCartoes(int $biz = 98): array
{
    $ctx = new ContextoDoCiclo($biz, CarbonImmutable::parse('2026-12-14'), (array) config('projectmgmt.motor', []), null, 100000.0);

    return collect(app(OrcamentoOficinaEsperandoFonte::class)->candidatas($ctx))->keyBy('chave')->all();
}

/** @return array<string, mixed>|null */
function ofiMedir(int $osId, int $biz = 98): ?array
{
    $tarefa = new Tarefa([
        'business_id' => $biz, 'ciclo_data' => '2026-12-14', 'acao_tipo' => OrcamentoOficinaEsperandoFonte::ACAO,
        'explicacao' => ['oficina_os_id' => $osId], 'rs_em_jogo' => 300.0,
    ]);

    return app(OrcamentoOficinaEsperandoFonte::class)->medir($biz, $tarefa, CarbonImmutable::parse('2026-12-21'));
}

beforeEach(function () {
    if (config('database.default') !== 'sqlite') {
        $this->markTestSkipped('tabelas sintéticas só no sqlite :memory:');
    }
    Carbon::setTestNow(Carbon::parse('2026-12-14 05:30:00'));
    ofiDerrubar();
    Schema::create('contacts', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        $t->string('name');
    });
    Schema::create('sale_process_stages', function ($t) {
        $t->increments('id');
        $t->string('key');
    });
    Schema::create('service_orders', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedInteger('contact_id')->nullable();
        $t->unsignedInteger('current_stage_id')->nullable();
        $t->string('status');
        $t->dateTime('approval_requested_at')->nullable();
        $t->dateTime('approval_decided_at')->nullable();
        $t->string('approval_decision')->nullable();
        $t->timestamp('deleted_at')->nullable();
    });
    Schema::create('oficina_service_order_items', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedBigInteger('service_order_id');
        $t->decimal('valor_total', 10, 2)->default(0);
        $t->timestamp('deleted_at')->nullable();
    });
    DB::table('contacts')->insert([
        ['id' => 10, 'business_id' => 98, 'name' => 'Transportes Alfa'],
        ['id' => 20, 'business_id' => 99, 'name' => 'Cliente da Outra'],
    ]);
    DB::table('sale_process_stages')->insert([
        ['id' => 1, 'key' => 'recepcao'], ['id' => 2, 'key' => 'em_diagnostico'],
        ['id' => 3, 'key' => 'aguardando_aprovacao'], ['id' => 5, 'key' => 'em_execucao'],
    ]);
});

afterEach(function () {
    Carbon::setTestNow();
    if (config('database.default') === 'sqlite') {
        ofiDerrubar();
    }
});

it('UC-MOTOR-530 · orçamento da oficina sem resposta há 3 dias vira cartão, com cliente, espera e total', function () {
    ofiOs(501, '2026-12-11 23:50:00', ['contact_id' => 10], 1000.50);
    DB::table('oficina_service_order_items')->insert([
        ['business_id' => 98, 'service_order_id' => 501, 'valor_total' => 200.25, 'deleted_at' => null],
        ['business_id' => 98, 'service_order_id' => 501, 'valor_total' => 999.99, 'deleted_at' => '2026-12-10 08:00:00'],
    ]);
    ofiOs(502, '2026-12-01 09:00:00', ['current_stage_id' => null]);

    $c = ofiCartoes();

    expect(array_keys($c))->toBe(['os_oficina:501', 'os_oficina:502']);
    // 1.000,50 + 200,25, sem o item excluído
    expect($c['os_oficina:501']->titulo)->toBe('Orçamento da OS 501 de Transportes Alfa espera resposta há 3 dias, R$ 1.200,75')
        ->and($c['os_oficina:501']->rsEmJogo)->toBe(1200.75)
        ->and($c['os_oficina:501']->urgencia)->toBe(1.75)
        ->and($c['os_oficina:501']->assunto())->toBe('cliente:10')
        ->and($c['os_oficina:501']->prazoCurto)->toBeFalse();
    expect($c['os_oficina:502']->titulo)->toBe('Orçamento da OS 502 espera resposta há 13 dias e o link venceu, R$ 0,00')
        ->and($c['os_oficina:502']->acaoChave)->toBe('cobrar_aprovacao_oficina:link_vencido')
        ->and($c['os_oficina:502']->prazoCurto)->toBeTrue()
        ->and($c['os_oficina:502']->urgencia)->toBe(2.5);
});

it('UC-MOTOR-531 · enviado há pouco, respondido, não enviado, já em serviço ou apagado fica fora', function () {
    ofiOs(510, '2026-12-12 00:10:00');
    ofiOs(511, '2026-12-01 09:00:00', ['approval_decision' => 'declined', 'approval_decided_at' => '2026-12-02 09:00:00']);
    ofiOs(512, '2026-12-01 09:00:00', ['status' => 'aprovada']);
    ofiOs(513, null);
    ofiOs(514, '2026-12-01 09:00:00', ['current_stage_id' => 5]);
    ofiOs(515, '2026-12-01 09:00:00', ['deleted_at' => '2026-12-05 09:00:00']);

    expect(ofiCartoes())->toBe([]);
});

it('UC-MOTOR-532 · orçamento de outra empresa nunca vira cartão, nem cliente ou item dela entra na conta', function () {
    ofiOs(901, '2026-12-01 09:00:00', ['contact_id' => 20], 5000, 99);
    // OS da 98 apontando, por engano, para o cliente da 99 e com um item gravado na 99.
    ofiOs(520, '2026-12-01 09:00:00', ['contact_id' => 20], 100);
    DB::table('oficina_service_order_items')->insert(['business_id' => 99, 'service_order_id' => 520, 'valor_total' => 7000]);

    $c = ofiCartoes();
    expect(array_keys($c))->toBe(['os_oficina:520'])
        ->and($c['os_oficina:520']->rsEmJogo)->toBe(100.0)
        ->and($c['os_oficina:520']->titulo)->not->toContain('Cliente da Outra')
        ->and($c['os_oficina:520']->assunto())->toBe('os_oficina:520');
    expect(array_keys(ofiCartoes(99)))->toBe(['os_oficina:901']);
    expect(ofiMedir(901))->toBeNull();
});

it('UC-MOTOR-533 · rendeu quando o cliente respondeu na janela; o valor só conta se aprovou', function () {
    ofiOs(530, '2026-12-10 09:00:00');
    $responder = fn (?string $decisao, ?string $em) => DB::table('service_orders')->where('id', 530)
        ->update(['approval_decision' => $decisao, 'approval_decided_at' => $em]);

    expect(ofiMedir(530))->toMatchArray(['sucesso' => false, 'rs_recuperado' => 0.0]);
    $responder('approved', '2026-12-16 10:00:00');
    expect(ofiMedir(530))->toMatchArray(['sucesso' => true, 'rs_recuperado' => 300.0]);
    $responder('declined', '2026-12-16 10:00:00');
    expect(ofiMedir(530))->toMatchArray(['sucesso' => true, 'rs_recuperado' => 0.0]);
    // A janela é de 7 dias: vai até 21/12.
    $responder('approved', '2026-12-22 10:00:00');
    expect(ofiMedir(530))->toMatchArray(['sucesso' => false, 'rs_recuperado' => 0.0]);
});

it('UC-MOTOR-534 · está no catálogo, vai para o Comercial e leva à aba Aprovações; sem o módulo, fica vazio', function () {
    $fonte = app(RegistroDeFontes::class)->porAcao(OrcamentoOficinaEsperandoFonte::ACAO);
    expect($fonte)->toBeInstanceOf(OrcamentoOficinaEsperandoFonte::class)
        ->and($fonte->objetivo())->toBe('vendas')
        ->and(Modules\Forja\Services\Motor\ResponsaveisDoMotor::area(OrcamentoOficinaEsperandoFonte::ACAO))->toBe('comercial')
        ->and(TelaDoCartao::para(OrcamentoOficinaEsperandoFonte::ACAO, []))
        ->toBe(['rotulo' => 'Abrir as aprovações da oficina', 'href' => '/oficina-auto/aprovacoes']);
    // Marcado pelo provider da oficina, não por este teste.
    expect(app(LeitorDeSinais::class)->porNome(OrcamentoOficinaEsperandoFonte::SINAL))->toBeInstanceOf(OrcamentoEsperandoClienteSinal::class);

    ofiOs(540, '2026-12-01 09:00:00');
    expect(ofiCartoes())->toHaveCount(1);
    Schema::drop('oficina_service_order_items');
    expect(ofiCartoes())->toBe([])->and(ofiMedir(540))->toBeNull();
});
