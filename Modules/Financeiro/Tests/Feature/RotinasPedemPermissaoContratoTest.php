<?php

declare(strict_types=1);

require_once __DIR__.'/../Support/rotinas.php';

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Financeiro\Services\Rotinas\Consulta;
use Modules\Financeiro\Services\Rotinas\RotinasDoFinanceiro;
use Tests\Support\CenarioDoDinheiro;

/**
 * US-FIN-112 — cada rotina pede a permissão da ação que faz, na tela e na rota. Empresa 98, fictícia.
 *
 * @covers-us US-FIN-112
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDoDinheiro::class);

/** Quem pode o quê, escrito aqui de novo: mudar na rotina sem mudar aqui é mudar quem alcança o dinheiro. */
const RP_PEDE = [
    'renegociar' => ['financeiro.titulo.agrupar', 'financeiro.contas_receber.baixar'],
    'importar-planilha' => ['financeiro.lancamentos.create'],
    'reter-imposto' => ['financeiro.contas_pagar.pagar'],
    'reembolso' => ['financeiro.lancamentos.create', 'financeiro.contas_pagar.create'],
    'dividir-entre-centros' => ['financeiro.lancamentos.create'],
    'centros-de-custo' => ['business_settings.access'],
    'cheque-recebido' => ['financeiro.contas_receber.baixar'],
    'cheque-destino' => ['financeiro.contas_receber.baixar'],
    'promessa' => ['financeiro.contas_receber.baixar', 'financeiro.contas_receber.create'],
    'reajuste' => ['recurringbilling.subscriptions.manage'],
    'comissao-do-mes' => ['financeiro.lancamentos.create', 'financeiro.contas_pagar.create'],
    'orcamento' => ['financeiro.lancamentos.create'],
    'fechar-mes' => ['business_settings.access'],
    'reabrir-mes' => ['business_settings.access'],
    'emprestimo' => ['financeiro.lancamentos.create'],
    'aplicacao' => ['financeiro.contas_bancarias.manage'],
    'antecipacao' => ['financeiro.contas_receber.baixar'],
    'definir-cobrador' => ['financeiro.contas_receber.baixar', 'financeiro.contas_receber.create'],
    'dados-bancarios' => ['financeiro.contas_pagar.create', 'financeiro.contas_pagar.pagar', 'financeiro.lancamentos.create'],
    'confirmar-dados-bancarios' => ['financeiro.titulo.aprovar', 'financeiro.contas_pagar.pagar'],
    'lote-de-pagamentos' => ['financeiro.contas_pagar.pagar_banco'],
    'boletos-em-lote' => ['financeiro.contas_receber.create', 'financeiro.lancamentos.create'],
    'cobrar-no-cartao' => ['financeiro.contas_receber.create', 'financeiro.lancamentos.create'],
    'conciliar-cartao' => ['financeiro.conciliacao.manage'],
    'regra-do-extrato' => ['financeiro.conciliacao.manage'],
    'conta-em-moeda' => ['financeiro.lancamentos.create'],
    'atualizar-cambio' => ['financeiro.lancamentos.create'],
    'novo-contrato' => ['financeiro.lancamentos.create'],
    'medicao' => ['financeiro.lancamentos.create'],
    'protesto' => ['financeiro.contas_receber.baixar', 'financeiro.contas_receber.create', 'financeiro.titulo.aprovar'],
    'negativar' => ['financeiro.titulo.aprovar'],
    'devolver-pix' => ['financeiro.titulo.aprovar'],
    'convidar-empresa' => ['business_settings.access'],
    'aceitar-convite' => ['business_settings.access'],
    'chave-de-integracao' => ['business_settings.access'],
    'acesso-do-contador' => ['financeiro.advisor.grant', 'business_settings.access'],
    'pausar-lembretes' => ['financeiro.contas_receber.baixar', 'financeiro.contas_receber.create'],
    'boletos-recebidos' => ['financeiro.lancamentos.create', 'financeiro.contas_pagar.create'],
    // As regras da empresa.
    'alcada' => ['business_settings.access'],
    'taxas-do-cartao' => ['business_settings.access'],
    'comissao-por-faixa' => ['business_settings.access'],
    'banco-de-reserva' => ['business_settings.access'],
    'dividir-recebimento' => ['business_settings.access'],
    'aviso-do-dia' => ['business_settings.access'],
    'regua-por-grupo' => ['business_settings.access'],
    'reservar-conta' => ['business_settings.access'],
];

beforeEach(function () {
    $this->travelTo('2031-04-15 10:00:00');
    $this->prepararDinheiro();
    $this->conta = (int) DB::table('fin_contas_bancarias')->where('business_id', $this->biz)->orderByDesc('id')->value('id');
});
afterEach(fn () => $this->travelBack());

/** @return array<string, Modules\Financeiro\Services\Rotinas\Rotina> */
function rpTodas(): array
{
    return collect(RotinasDoFinanceiro::TODAS)->mapWithKeys(fn (string $c) => [RotinasDoFinanceiro::nomeCurto($c) => app($c)])->all();
}

it('UC-FROT-19 · US-FIN-112 · quem só vê o painel não acha rotina que grava, nem pela tela nem pela rota', function () {
    $todas = rpTodas();
    rfLigar($this, ...array_values(array_unique(array_map(fn ($r) => $r->chave(), $todas))));
    $soVe = $this->usuarioComPermissoes(['financeiro.dashboard.view', 'financeiro.relatorios.view'], $this->seededTenant());

    $vistas = array_column($this->como($soVe)->get('/financeiro/rotinas')->assertOk()->viewData('page')['props']['rotinas'], 'nome');
    $gravam = array_keys(array_filter($todas, fn ($r) => ! $r->soConsulta() && RotinasDoFinanceiro::nomeCurto($r::class) !== 'exportar-contas'));
    expect(array_values(array_intersect($vistas, $gravam)))->toBe([])->and($vistas)->toContain('exportar-contas');
    foreach ($gravam as $nome) {
        expect(rfPrevia($this, $nome, [], $soVe)->status())->toBe(404, $nome);
        expect($this->como($soVe)->post("/financeiro/rotinas/{$nome}", ['dados' => [], 'marca' => str_repeat('a', 64), 'idempotency_key' => (string) Str::uuid()])->status())->toBe(404, $nome);
    }
});

it('UC-FROT-19 · US-FIN-112 · quem só vê o painel não fecha o mês; quem mexe nas configurações fecha', function () {
    rfLigar($this, 'fechar_mes');
    $dados = ['mes' => '2031-03'];
    $fechados = fn () => DB::table('fin_meses_fechados')->where('business_id', $this->biz)->count();
    $soVe = $this->usuarioComPermissoes(['financeiro.dashboard.view'], $this->seededTenant());
    rfPrevia($this, 'fechar-mes', $dados, $soVe)->assertNotFound();
    expect($fechados())->toBe(0);
    rfFazer($this, 'fechar-mes', $dados, $this->usuarioComPermissoes(['financeiro.dashboard.view', 'business_settings.access'], $this->seededTenant()))->assertSessionHas('success');
    expect($fechados())->toBe(1);
});

it('UC-FROT-19 · US-FIN-112 · com a permissão da ação a rotina aparece, e com qualquer outra não', function (string $nome) {
    $r = rpTodas()[$nome];
    rfLigar($this, $r->chave());
    $acha = function (array $permissoes) use ($nome): bool {
        $quem = $this->usuarioComPermissoes($permissoes, $this->seededTenant());

        return array_key_exists($nome, app(RotinasDoFinanceiro::class)->para($this->biz, $quem));
    };
    $abre = $r->permissoes();
    foreach (RP_PEDE[$nome] as $p) {
        expect($acha([...$abre, $p]))->toBeTrue("{$nome}: {$p} deveria bastar");
    }
    $todas = array_values(array_unique(array_merge(...array_values(RP_PEDE))));
    $outras = array_values(array_diff([...$todas, 'financeiro.dashboard.view', 'financeiro.relatorios.view'], RP_PEDE[$nome]));
    expect($acha($outras))->toBeFalse("{$nome}: sem a permissão da ação não podia aparecer");
})->with(array_keys(RP_PEDE));

it('US-FIN-112 · rotina nova que grava precisa dizer a permissão dela, e a que só mostra não pede nenhuma', function () {
    $semNada = [];
    foreach (rpTodas() as $nome => $r) {
        expect($r instanceof Consulta)->toBe($r->soConsulta(), $nome);
        if ($r->paraFazer() === []) {
            $r->soConsulta() || $semNada[] = $nome;
        } else {
            expect(collect($r->paraFazer())->sort()->values()->all())->toBe(collect(RP_PEDE[$nome] ?? [])->sort()->values()->all(), $nome);
        }
    }
    expect($semNada)->toBe(['exportar-contas']);
});
