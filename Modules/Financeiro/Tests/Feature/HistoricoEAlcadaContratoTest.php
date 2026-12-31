<?php

declare(strict_types=1);

require_once __DIR__.'/../Support/rotinas.php';

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Financeiro\Services\LancamentoDeTitulo;
use Spatie\Permission\Models\Permission;
use Tests\Support\CenarioDoDinheiro;
use Tests\Support\PessoaLimitada;

/**
 * US-FIN-118 · o motivo de desfazer aparece no histórico da conta certa, a alçada volta a "sem limite" e a trilha se lê.
 * Âncoras: Financeiro/Unificado/Index.casos.md (UC-FUNI-48, UC-FUNI-49) e Financeiro/Rotinas/Index.casos.md (UC-FROT-22, UC-FROT-23).
 * Empresa 98, fictícia; a vizinha é a 99.
 *
 * @covers-us US-FIN-118
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDoDinheiro::class);

beforeEach(function () {
    $this->travelTo('2031-04-15 10:00:00');
    $this->prepararDinheiro();
    array_map(fn (string $p) => Permission::findOrCreate($p, 'web'), $pode = ['business_settings.access', 'financeiro.titulo.aprovar', 'financeiro.contas_pagar.pagar', 'access_all_locations']);
    $this->eu->givePermissionTo($pode);
    $this->conta = (int) DB::table('fin_contas_bancarias')->where('business_id', $this->biz)->orderByDesc('id')->value('id');
    $this->tela = function (string $url): array {
        $v = app(App\Http\Middleware\HandleInertiaRequests::class)->version(request());
        $p = $this->como()->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) $v, 'X-Requested-With' => 'XMLHttpRequest'])->get($url)->assertOk()->json('props');
        $this->flushHeaders();

        return $p;
    };
    $this->receber = fn (int $id, string $v = '') => $this->como()->post("/financeiro/unificado/{$id}/baixar", ['conta_bancaria_id' => $this->conta, 'meio_pagamento' => 'pix',
        'data' => '2031-04-15', 'idempotency_key' => (string) Str::uuid()] + ($v === '' ? [] : ['valor_baixa' => $v]))->assertSessionHas('success');
    $this->desfazer = fn (int $id) => $this->como()->post("/financeiro/unificado/{$id}/estornar", ['motivo' => 'Cliente trocou de forma']);
    $this->historico = fn (int $id) => collect($this->como()->getJson("/financeiro/unificado/{$id}/audit")->assertOk()->json('entries'))->pluck('texto')->filter()->values()->all();
    $this->numero = fn (int $id) => (string) DB::table('fin_titulos')->where('id', $id)->value('numero');
});

afterEach(fn () => $this->travelBack());

it('UC-FUNI-48 · desfeito inteiro: o motivo aparece no histórico da conta', function (string $porta) {
    $porta === 'tela' ? rfLigar($this, 'estornar_na_tela') : app(App\Services\Loja\RegrasDaLoja::class)->definir($this->biz, App\Services\Loja\Crediario::REGRA, true);
    $id = rfTitulo($this, 'receber', 100);
    ($this->receber)($id);
    ($this->desfazer)($id)->assertSessionHas('success');
    expect(collect(($this->historico)($id))->filter(fn (string $t) => str_contains($t, 'Motivo: Cliente trocou de forma')))->toHaveCount(1);
})->with(['tela', 'crediario']);

it('UC-FUNI-48 · desfeito um pedaço: a conta de origem mostra o valor que voltou e o motivo, e o aviso cita ela', function () {
    rfLigar($this, 'estornar_na_tela');
    $id = rfTitulo($this, 'receber', 100);
    ($this->receber)($id, '40,00');
    $pedaco = (int) DB::table('fin_titulos')->where('titulo_pai_id', $id)->value('id');
    $r = ($this->desfazer)($pedaco)->assertSessionHas('success');
    expect(session('success'))->toContain(($this->numero)($id))->not->toContain(($this->numero)($pedaco))
        ->and(($this->historico)($id)[0])->toBe('Voltaram R$ 40,00 da '.($this->numero)($pedaco).'. Motivo: Cliente trocou de forma')
        ->and(rfT($id)->aberto)->toBe(100.0);
});

it('US-FIN-102 · UC-FUNI-48 · desfeito um pedaço, o aviso só cita a conta de origem a quem a vê', function () {
    rfLigar($this, 'estornar_na_tela');
    $id = rfTitulo($this, 'receber', 100);
    ($this->receber)($id, '40,00');
    $pedaco = (int) DB::table('fin_titulos')->where('titulo_pai_id', $id)->value('id');
    $u = PessoaLimitada::limitar($this->usuarioComPermissoes(['financeiro.dashboard.view', 'financeiro.contas_receber.view', 'financeiro.contas_receber.baixar'], $this->seededTenant()), 'centro');
    DB::table('fin_titulos')->where('id', $pedaco)->update(['created_by' => $u->id]);
    $this->como($u)->post("/financeiro/unificado/{$pedaco}/estornar", ['motivo' => 'Cliente trocou de forma'])->assertSessionHas('success');
    expect(session('success'))->toBe('Recebimento desfeito: o valor voltou para a conta de onde saiu.')->and(rfT($id)->aberto)->toBe(100.0);
});

it('US-FIN-102 · quem só vê parte das contas não abre o Resultado nem a trilha, que são da empresa inteira', function (string $tipo) {
    rfLigar($this, 'resultado_recebido', 'trilha');
    $pode = ['financeiro.dashboard.view', 'financeiro.relatorios.view', 'business_settings.access', 'profit_loss_report.view'];
    $livre = $this->usuarioComPermissoes([...$pode, 'access_all_locations'], $this->seededTenant());
    $u = PessoaLimitada::limitar($this->usuarioComPermissoes($pode, $this->seededTenant()), $tipo);
    foreach (['resultado-recebido' => ['mes' => '2031-04'], 'trilha-financeira' => ['de' => '2031-04-01', 'ate' => '2031-04-15']] as $rotina => $dados) {
        rfPrevia($this, $rotina, $dados, $livre)->assertOk();
        expect(rfPrevia($this, $rotina, $dados, $u)->status())->toBeIn([403, 404]);
    }
})->with(PessoaLimitada::TIPOS);

it('UC-FUNI-49 · a busca acha a conta pelo número da compra, só da própria empresa', function () {
    $compra = $this->transacao('purchase', 80);
    DB::table('transactions')->where('id', $compra->id)->update(['ref_no' => 'PEDIDO-F80']);
    $titulo = (int) $this->tituloDe($compra)->id;
    DB::table('fin_titulos')->where('id', $titulo)->update(['vencimento' => '2031-04-20']);
    $achados = fn (string $q) => collect(($this->tela)('/financeiro/unificado?busca='.$q)['lancamentos'])->pluck('id')->all();
    expect($achados('PEDIDO-F80'))->toBe([$titulo])->and($achados('PEDIDO-F81'))->toBe([]);
});

it('UC-FROT-22 · alçada: tirar o limite faz a conta nova não pedir aprovação; a que esperava continua', function () {
    rfLigar($this, 'alcada');
    $lancar = fn () => app(LancamentoDeTitulo::class)->criar(['business_id' => $this->biz, 'tipo' => 'pagar', 'valor_total' => 5000, 'cliente_descricao' => 'HA', 'vencimento' => '2031-04-30', 'created_by' => $this->eu->id])->fresh()->getAttribute('aprovacao_status');
    rfPrevia($this, 'alcada', ['acao' => 'tirar'])->assertStatus(422);
    rfFazer($this, 'alcada', ['acao' => 'pedir', 'limite' => 1000])->assertSessionHas('success');
    expect($lancar())->toBe('pendente');
    $previa = rfPrevia($this, 'alcada', ['acao' => 'tirar', 'limite' => 1000])->assertOk();
    expect(json_encode($previa->json(), JSON_UNESCAPED_UNICODE))->toContain('Sem limite')->toContain('continuam esperando')->toContain('quem lançou uma delas passa a poder aprová-la');
    $minha = (int) DB::table('fin_titulos')->where('business_id', $this->biz)->where('cliente_descricao', 'HA')->value('id');
    $aprovar = fn () => app(\Modules\Financeiro\Services\AprovacaoDePagamentoDoTitulo::class)->aprovarComo($this->biz, $minha, $this->eu)['aprovado'];
    expect($aprovar())->toBeFalse();
    rfFazer($this, 'alcada', ['acao' => 'tirar'])->assertSessionHas('success');
    expect($lancar())->toBeNull()->and(DB::table('fin_titulos')->where('business_id', $this->biz)->where('cliente_descricao', 'HA')->where('aprovacao_status', 'pendente')->count())->toBe(1);
    expect($aprovar())->toBeTrue(); // é o que a prévia avisou
    // Quem não mexe nas regras da empresa não vê a rotina.
    $outro = $this->usuarioComPermissoes(['financeiro.dashboard.view', 'financeiro.contas_pagar.pagar'], $this->seededTenant());
    rfPrevia($this, 'alcada', ['acao' => 'tirar'], $outro)->assertNotFound();
});

it('UC-FROT-23 · trilha: guarda o motivo e a rotina feita, e mostra em palavras', function () {
    rfLigar($this, 'trilha', 'estornar_na_tela', 'alcada');
    $id = rfTitulo($this, 'receber', 50);
    ($this->receber)($id);
    ($this->desfazer)($id)->assertSessionHas('success');
    rfFazer($this, 'alcada', ['acao' => 'pedir', 'limite' => 500])->assertSessionHas('success');
    $linhas = collect(rfPrevia($this, 'trilha-financeira', ['de' => '2031-04-15', 'ate' => '2031-04-15'])->assertOk()->json('linhas'));
    $texto = $linhas->map(fn ($l) => $l[3].' | '.$l[4])->implode("\n");
    expect($texto)->toContain('Conta '.($this->numero)($id))->toContain('Situação: em aberto → quitada')->toContain('Situação: quitada → em aberto')
        ->toContain('Observação: Desfeita: Cliente trocou de forma')->toContain('Valor: -R$ 50,00')->toContain('Rotina feita | Rotina: ')->toContain('R$ 500,00')
        ->not->toContain('{')->not->toContain('"');
});

it('UC-FROT-23 · os avisos dizem o que foi feito, e a lista de vencidas marca a que já está separada', function () {
    rfLigar($this, 'protesto', 'centros_de_custo');
    $id = rfTitulo($this, 'receber', 70);
    $texto = function () use ($id): string {
        $campos = ($this->tela)('/financeiro/rotinas?r=protesto')['aberta']['campos'];

        return (string) collect($campos)->flatMap(fn ($c) => $c['opcoes'] ?? [])->firstWhere('id', $id)['texto'];
    };
    expect($texto())->not->toContain('Separada');
    rfFazer($this, 'protesto', ['acao' => 'separar', 'dias' => 1, 'titulos' => [$id]])->assertSessionHas('success', '1 conta separada para protesto.');
    expect($texto())->toEndWith(' · Separada');
    rfFazer($this, 'protesto', ['acao' => 'retirar', 'dias' => 1, 'titulos' => [$id]])->assertSessionHas('success', '1 conta fora da lista de protesto.');
    rfFazer($this, 'centros-de-custo', ['acao' => 'criar', 'nome' => 'Vendas HA'])->assertSessionHas('success', 'Centro criado: Vendas HA.');
});
