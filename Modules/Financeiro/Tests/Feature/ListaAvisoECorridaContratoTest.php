<?php

declare(strict_types=1);

require_once __DIR__.'/../Support/rotinas.php';

use App\Contracts\Jana\FichaAoLado;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Modules\Financeiro\Notifications\AvisoDoDiaNotification;
use Tests\Support\CenarioDoDinheiro;

/**
 * US-FIN-102 — o total que bate com a lista filtrada, quanto há a receber e a pagar em português, o aviso da manhã e duas
 * pessoas baixando a mesma conta. Empresa 98, fictícia; a vizinha é a 99. Nada sai do sistema.
 *
 * @covers-us US-FIN-102
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDoDinheiro::class);

beforeEach(function () {
    $this->travelTo('2031-04-15 10:00:00');
    $this->prepararDinheiro();
    $this->eu = $this->usuarioComPermissoes(['financeiro.dashboard.view', 'business_settings.access', 'access_all_locations'], $this->seededTenant());
    $this->conta = (int) DB::table('fin_contas_bancarias')->where('business_id', $this->biz)->orderByDesc('id')->value('id');
    $this->viz = (int) $this->seededSupportClientTenant()->id;
    // O que o banco de teste já tinha em aberto não entra na conta à mão.
    DB::table('fin_titulos')->whereIn('business_id', [$this->biz, $this->viz])->whereIn('status', ['aberto', 'parcial'])->update(['deleted_at' => now()]);
});
afterEach(fn () => $this->travelBack());

function lacLista(object $t, array $q): array
{
    $v = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $p = $t->como()->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) $v, 'X-Requested-With' => 'XMLHttpRequest'])
        ->get('/financeiro/unificado?'.http_build_query($q + ['data_inicio' => '2031-04-01', 'data_fim' => '2031-04-30']))->assertOk()->json('props');
    $t->flushHeaders();

    return $p;
}

it('US-FIN-102 · UC-FUNI-32 · o total é o da lista filtrada inteira, não o da página nem o da empresa vizinha', function () {
    foreach (range(1, 25) as $i) {
        rfTitulo($this, 'receber', 10.01, ['cliente_descricao' => 'Cliente Alfa']);
    }
    rfTitulo($this, 'pagar', 7.50, ['cliente_descricao' => 'Cliente Alfa']);
    rfTitulo($this, 'receber', 999, ['cliente_descricao' => 'Outro Beta']);
    rfTitulo($this, 'receber', 888, ['cliente_descricao' => 'Cliente Alfa', 'business_id' => $this->viz]);

    $p = lacLista($this, ['busca' => 'Alfa', 'per_page' => 20]);
    expect($p['lancamentos'])->toHaveCount(20)
        ->and($p['pagination']['total'])->toBe(26)
        ->and((float) $p['pagination']['entrada'])->toBe(250.25)
        ->and((float) $p['pagination']['saida'])->toBe(7.5);

    // Todas as páginas somadas dão o mesmo número que o total diz.
    $linhas = [...$p['lancamentos'], ...lacLista($this, ['busca' => 'Alfa', 'per_page' => 20, 'page' => 2])['lancamentos']];
    expect(round(array_sum(array_map(fn ($l) => $l['kind'] === 'receivable' ? $l['valor'] : 0, $linhas)), 2))->toBe(250.25);
});

it('US-FIN-102 · quanto tenho a receber e a pagar: tudo o que está em aberto, com o atraso, só desta empresa', function () {
    rfTitulo($this, 'receber', 100, ['vencimento' => '2031-04-10']);
    rfTitulo($this, 'receber', 300, ['vencimento' => '2031-09-10', 'valor_aberto' => 250, 'status' => 'parcial']);
    rfTitulo($this, 'pagar', 40, ['vencimento' => '2031-06-10']);
    rfTitulo($this, 'receber', 5000, ['business_id' => $this->viz]);
    $caixa = collect(app()->tagged(FichaAoLado::TAG))->first(fn ($f) => $f->tipo() === 'caixa');
    $campos = array_column($caixa->ficha($this->eu, $this->biz, 7)->campos, 'valor', 'rotulo');

    expect(str_replace("\u{a0}", ' ', $campos['Total a receber em aberto']))->toBe('R$ 350,00, sendo R$ 100,00 em atraso')
        ->and(str_replace("\u{a0}", ' ', $campos['Total a pagar em aberto']))->toBe('R$ 40,00');
});

it('US-FIN-102 · aviso da manhã: desligado não avisa; ligado avisa uma vez no sino da pessoa escolhida, e nada sai por e-mail', function () {
    // O sino é de verdade aqui (o cenário simula os avisos), e só traduz aviso de módulo instalado, como em produção.
    Notification::swap(new \Illuminate\Notifications\ChannelManager(app()));
    app()->instance(\Illuminate\Contracts\Notifications\Dispatcher::class, Notification::getFacadeRoot());
    \App\System::addProperty('financeiro_version', '1.0');
    rfTitulo($this, 'receber', 120, ['vencimento' => '2031-04-15']);
    rfTitulo($this, 'pagar', 30, ['vencimento' => '2031-04-15']);
    rfTitulo($this, 'pagar', 20, ['vencimento' => '2031-04-12']);
    rfTitulo($this, 'receber', 999, ['vencimento' => '2031-04-20']);
    $avisos = fn () => $this->eu->notifications()->where('type', AvisoDoDiaNotification::class)->get();
    Artisan::call('financeiro:aviso-do-dia');
    expect($avisos())->toHaveCount(0);

    $semPermissao = $this->usuarioComPermissoes(['sell.view'], $this->seededTenant());
    rfLigar($this, 'aviso_do_dia');
    rfPrevia($this, 'aviso-do-dia', ['pessoa' => $semPermissao->id])->assertStatus(422);
    rfFazer($this, 'aviso-do-dia', ['pessoa' => $this->eu->id])->assertSessionHas('success');
    Artisan::call('financeiro:aviso-do-dia');
    Artisan::call('financeiro:aviso-do-dia');

    expect($avisos())->toHaveCount(1);
    $sino = app(\App\Utils\Util::class)->parseNotifications($avisos())[0];
    expect($sino['msg'])->toBe('Financeiro de hoje: 1 a receber vence hoje (R$ 120,00); 1 a pagar vence hoje (R$ 30,00); 1 a pagar está em atraso (R$ 20,00).')
        ->and($sino['link'])->toContain('/financeiro/unificado');
    Mail::assertNothingOutgoing();
});

it('US-FIN-102 · duas pessoas baixando a mesma conta: a segunda espera, vê o que a primeira gravou e não baixa de novo', function () {
    $id = rfTitulo($this, 'receber', 70);
    // A corrida: a baixa da outra pessoa entra depois da primeira leitura desta e antes da trava dela.
    $rival = false;
    DB::beforeExecuting(function (string $sql) use (&$rival, $id): void {
        if ($rival || ! str_contains($sql, 'fin_titulos') || ! str_contains($sql, 'for update')) {
            return;
        }
        $rival = true;
        DB::table('fin_titulo_baixas')->insert(['business_id' => $this->biz, 'titulo_id' => $id, 'conta_bancaria_id' => $this->conta, 'valor_baixa' => 70, 'data_baixa' => '2031-04-15',
            'meio_pagamento' => 'pix', 'idempotency_key' => (string) Str::uuid(), 'created_by' => $this->eu->id, 'created_at' => now()]);
        DB::table('fin_titulos')->where('id', $id)->update(['status' => 'quitado', 'valor_aberto' => 0]);
    });

    $this->como()->post("/financeiro/unificado/{$id}/baixar", ['conta_bancaria_id' => $this->conta, 'idempotency_key' => (string) Str::uuid()])->assertSessionHas('error');

    expect($rival)->toBeTrue()
        ->and(DB::table('fin_titulo_baixas')->where('titulo_id', $id)->count())->toBe(1)
        ->and(rfT($id)->status)->toBe('quitado');

    // Controle: sem ninguém na frente, a mesma ação baixa.
    $outra = rfTitulo($this, 'receber', 70);
    $this->como()->post("/financeiro/unificado/{$outra}/baixar", ['conta_bancaria_id' => $this->conta, 'idempotency_key' => (string) Str::uuid()])->assertSessionHas('success');
    expect(rfT($outra)->status)->toBe('quitado');
});

it('US-FIN-102 · UC-FUNI-34 · valor com vírgula e milhar grava o que foi digitado, e o que pode ser duas coisas é recusado', function (string $digitado, ?float $vale) {
    $nome = 'Valor '.uniqid();
    $r = $this->como()->from('/financeiro/unificado')->post('/financeiro/unificado', ['tipo' => 'receber', 'valor_total' => $digitado, 'vencimento' => '2031-04-20', 'cliente_descricao' => $nome]);
    $vale === null ? $r->assertSessionHasErrors('valor_total') : $r->assertSessionHasNoErrors();
    $id = (int) DB::table('fin_titulos')->where('business_id', $this->biz)->where('cliente_descricao', $nome)->value('id');
    $outro = rfTitulo($this, 'receber', 5000);
    $baixa = $this->como()->from('/financeiro/unificado')->post("/financeiro/unificado/{$outro}/baixar", ['conta_bancaria_id' => $this->conta, 'valor_baixa' => $digitado, 'idempotency_key' => (string) Str::uuid()]);
    if ($vale === null) {
        $baixa->assertSessionHasErrors('valor_baixa');
        expect($id)->toBe(0)->and(rfT($outro)->aberto)->toBe(5000.0);

        return;
    }
    expect(rfT($id)->total)->toBe($vale)->and(rfT($outro)->aberto)->toBe(round(5000 - $vale, 2));
})->with([['1.234,56', 1234.56], ['1234,5', 1234.5], ['0,07', 0.07], ['1234.56', 1234.56], ['100.0000', 100.0], ['1.234', null], ['1,234', null], ['1.23,45', null], ['mil', null]]);
