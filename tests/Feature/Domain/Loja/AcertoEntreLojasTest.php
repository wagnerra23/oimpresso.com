<?php

declare(strict_types=1);
// Cobre UC-VLOJ-670 a UC-VLOJ-679 (quanto uma loja deve à outra, por vale, troca ou parcela feita na outra).

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\CaixaDaLoja;
use Tests\Support\CenarioDeLojas;
use Tests\Support\ClienteDaLojaFixture;
use Tests\Support\EstoqueFixture;
use Tests\Support\NotaDaLojaFixture as Fiscal;

/**
 * Venda, recebimento, troca e vale pelas rotas que as telas chamam; o acerto pela tela dele. A conta de cada caso está escrita nele.
 * Segundo caminho em toda leitura da tela: a soma dos saldos das lojas é zero, e o saldo de cada loja é o que ela recebe menos o que ela
 * deve, refeito aqui a partir das linhas.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady() || ! Schema::hasTable('fin_titulos') || ! Schema::hasTable('loja_acertos_entre_lojas')) {
        $this->markTestSkipped('Schema UltimatePOS MySQL com Financeiro ausente.');
    }
    CaixaDaLoja::semRede();
    $this->loja = new ClienteDaLojaFixture($this);
    $this->biz = $this->loja->biz;
    $this->travelTo(now()->startOfMonth()->addDays(9)->setTime(10, 0)); // dia 10: o mês corrente não vira no meio do caso
    $this->a = $this->loja->loc;
    [$this->b, $this->c] = [EstoqueFixture::locationId($this->biz, '-ACE-B'), EstoqueFixture::locationId($this->biz, '-ACE-C')];
    foreach (['a' => '0002', 'b' => '0003', 'c' => '0002'] as $l => $ordem) { // A e C são do mesmo CNPJ
        DB::table('business_locations')->where('id', $this->{$l})->update(['name' => 'Loja '.strtoupper($l), 'cnpj' => Fiscal::cnpj('11222333', $ordem)]);
    }
    $this->regra = fn (string $r, bool $v = true) => app(RegrasDaLoja::class)->definir($this->biz, $r, $v);
    foreach (['crediario', 'acerto_entre_lojas', 'vale_presente'] as $r) {
        ($this->regra)($r);
    }
    $papel = ['sell.create', 'sell.view', 'sell.update', 'direct_sell.view', 'sell.payments', 'delete_sell_payment', 'access_sell_return', 'view_cash_register', 'close_cash_register',
        'access_default_selling_price', 'access_all_locations', 'sell.delete'];
    foreach (['a', 'b', 'c'] as $l) {
        $this->{'da'.strtoupper($l)} = $this->usuarioComPermissoes($papel, $this->loja->empresa);
    }
    $this->dona = $this->usuarioComPermissoes(['purchase_n_sell_report.view', 'access_all_locations'], $this->loja->empresa);
    $this->peca = CaixaDaLoja::peca($this->biz, ['P'], 80.0, [$this->a => 20.0, $this->b => 20.0, $this->c => 20.0]);
    $this->cliente = $this->loja->cliente('Cliente Fictícia Acerto');
    $this->abrir = function (string $l): void {
        $this->loja->como($this->{'da'.$l});
        $this->post('/cash-register', ['amount' => '100,00', 'location_id' => $this->{strtolower($l)}])->assertRedirect();
    };
    /** Vende uma peça na loja, por quem está nela. `$pago` vazio = a prazo. */
    $this->vender = function (string $l, float $valor, array $pago = [], array $mais = []): int {
        $this->loja->como($this->{'da'.$l});
        $id = CaixaDaLoja::vender($this, $this->{strtolower($l)}, $this->cliente, [CaixaDaLoja::linha($this->peca, 0, 1, $valor)], $valor, $pago === [] && $mais === [] ? ['cash' => 0] : $pago,
            $mais + ($pago === [] && $mais === [] ? ['pay_term_number' => 30] : []));
        expect($id)->toBeGreaterThan(0, CaixaDaLoja::recusa());

        return $id;
    };
    $this->receber = function (string $l, string $valor): void {
        $this->loja->como($this->{'da'.$l});
        $this->loja->receberDivida($this->cliente, $valor)->assertSessionHas('status.success', true);
    };
    /** Devolve a venda inteira na loja `$l`: a peça entra nela, e o valor vira crédito da cliente ou volta em dinheiro. */
    $this->devolver = function (string $l, int $venda, string $opcao = 'vale'): int {
        $this->loja->como($this->{'da'.$l});
        $linha = (int) DB::table('transaction_sell_lines')->where('transaction_id', $venda)->value('id');

        return (int) $this->postJson("/vendas/devolucoes/venda/{$venda}/concluir", ['itens' => [['sell_line_id' => $linha, 'quantidade' => 1, 'motivo' => 'desistencia', 'destino_tipo' => 'estoque',
            'destino_location_id' => $this->{strtolower($l)}]]] + ($opcao === 'vale' ? ['financeiro' => ['opcao' => 'vale']] : []))->assertOk()->json('ocorrencia.id');
    };
    /** A tela, já conferida pelo segundo caminho. */
    $this->tela = function (string $busca = '', ?object $quem = null): array {
        $this->loja->como($quem ?? $this->dona);
        $manifesto = public_path('build-inertia/manifest.json');
        $props = $this->withHeaders(['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => file_exists($manifesto) ? md5_file($manifesto) : '1'])
            ->get('/loja/acerto-entre-lojas'.$busca)->assertOk()->json('props');
        $this->flushHeaders();
        $soma = 0;
        foreach ($props['resumo']['lojas'] as $l) {
            $soma += (int) round($l['saldo'] * 100);
        }
        $dosPares = [];
        foreach ($props['resumo']['pares'] as $p) {
            $dosPares[$p['recebe']] = ($dosPares[$p['recebe']] ?? 0) + (int) round($p['valor'] * 100);
            $dosPares[$p['deve']] = ($dosPares[$p['deve']] ?? 0) - (int) round($p['valor'] * 100);
        }
        $saldos = array_map(fn ($l) => (int) round($l['saldo'] * 100), array_column($props['resumo']['lojas'], null, 'nome'));
        ksort($saldos);
        ksort($dosPares);
        expect($soma)->toBe(0)->and($props['resumo']['soma'])->toEqual(0)->and($dosPares)->toBe($saldos);

        return $props;
    };
    $this->pares = fn (array $props) => array_map(fn ($p) => [$p['deve'], $p['recebe'], $p['valor']], $props['resumo']['pares']);
    $this->acertar = function (?array $props = null, array $mais = []) {
        $props ??= ($this->tela)();
        $this->loja->como($this->dona);

        return $this->postJson('/loja/acerto-entre-lojas', $mais + ['de' => $props['filtros']['de'], 'ate' => $props['filtros']['ate'], 'operacoes' => $props['fechar']['operacoes'], 'movimentado' => $props['fechar']['movimentado']]);
    };
});

it('UC-VLOJ-670 · parcela da loja A paga no caixa da B: a B deve à A o que entrou na gaveta dela', function () {
    // CONTA À MÃO: compra 150,00 na A; paga 100,00 na B e 50,00 na própria A. B deve à A 100,00.
    ($this->abrir)('A');
    ($this->abrir)('B');
    ($this->vender)('A', 150);
    ($this->receber)('B', '100,00');
    ($this->receber)('A', '50,00');
    $props = ($this->tela)();
    expect(($this->pares)($props))->toEqual([['Loja B', 'Loja A e Loja C', 100]])->and($props['resumo']['pares'][0]['linhas'])->toHaveCount(1)
        ->and($props['resumo']['pares'][0]['linhas'][0])->toMatchArray(['tipo' => 'parcela', 'deve' => 'Loja B', 'recebe' => 'Loja A'])
        ->and($props['fechar'])->toEqual(['operacoes' => 1, 'movimentado' => 100]);
    // Só registro: a tela não criou título nem pagamento.
    expect(DB::table('fin_titulos')->where('business_id', $this->biz)->whereNotIn('origem', ['venda'])->count())->toBe(0);
});

it('UC-VLOJ-671 · troca na B de peça da A: a A deve à B; gastar o crédito de volta na A abate, na própria B não muda', function () {
    // CONTA À MÃO: devolve na B uma peça de 80,00 da A → A deve à B 80,00. Gasta 50,00 do crédito na A → B deve à A 50,00. Saldo: A deve 30,00.
    $venda = ($this->vender)('A', 80, ['cash' => 80]);
    ($this->devolver)('B', $venda);
    expect(($this->pares)(($this->tela)()))->toEqual([['Loja A e Loja C', 'Loja B', 80]]);
    ($this->vender)('A', 50, ['advance' => 50]);
    $props = ($this->tela)();
    expect(($this->pares)($props))->toEqual([['Loja A e Loja C', 'Loja B', 30]])->and(array_column($props['resumo']['pares'][0]['linhas'], 'tipo'))->toEqualCanonicalizing(['troca', 'credito'])
        ->and($props['fechar'])->toEqual(['operacoes' => 2, 'movimentado' => 130]);
    ($this->vender)('B', 30, ['advance' => 30]); // os 30,00 que sobraram, na B que os deu
    expect(($this->pares)(($this->tela)()))->toEqual([['Loja A e Loja C', 'Loja B', 30]]);
});

it('UC-VLOJ-672 · devolução paga em dinheiro no caixa da B, de venda da A: a A deve à B o que saiu da gaveta', function () {
    $venda = ($this->vender)('A', 80, ['cash' => 80]);
    ($this->abrir)('B');
    $id = ($this->devolver)('B', $venda, 'depois');
    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
        ->post("/vendas/devolucoes/{$id}/reembolso", ['valor' => 80, 'metodo' => 'cash', 'data' => now()->toDateString(), 'conta_id' => null, 'observacao' => null])->assertOk();
    $this->flushHeaders();
    $props = ($this->tela)();
    expect(($this->pares)($props))->toEqual([['Loja A e Loja C', 'Loja B', 80]])->and($props['resumo']['pares'][0]['linhas'][0]['tipo'])->toBe('troca');
});

it('UC-VLOJ-673 · vale-presente: quem vendeu ficou com o dinheiro e deve a quem entregou a peça', function () {
    // CONTA À MÃO: vale de 100,00 vendido no caixa da A, da loja A; usa 80,00 na B → A deve à B 80,00.
    //              Vale de 60,00 da loja A vendido no caixa da B → B deve à A 60,00. Saldo: A deve 20,00.
    ($this->abrir)('A');
    ($this->abrir)('B');
    $vale = function (string $quem, float $valor): array {
        $this->loja->como($this->{'da'.$quem});
        $v = $this->withHeader('X-Chave-De-Envio', uniqid('env-'))->postJson('/loja/vales-presente', ['valor' => $valor, 'metodo' => 'cash', 'location_id' => $this->a])->assertOk()->json();
        $this->flushHeaders();

        return $v;
    };
    $v = $vale('A', 100);
    expect(($this->tela)()['resumo']['pares'])->toBe([]);
    ($this->vender)('B', 80, [], ['vales_presente' => [['codigo' => $v['codigo'], 'valor' => 80]]]);
    expect(($this->pares)(($this->tela)()))->toEqual([['Loja A e Loja C', 'Loja B', 80]]);
    $vale('B', 60);
    $props = ($this->tela)();
    expect(($this->pares)($props))->toEqual([['Loja A e Loja C', 'Loja B', 20]]);
    // O detalhe mostra só o final do código: o código inteiro é dinheiro.
    expect(json_encode($props))->not->toContain($v['codigo']);
});

it('UC-VLOJ-674 · junta por CNPJ; loja do mesmo CNPJ só aparece se pedir', function () {
    // CONTA À MÃO: A e C são do mesmo CNPJ. Compra 100,00 na A e 60,00 na C, paga tudo na B: B deve 160,00 ao CNPJ. Compra 40,00 na A e paga na C: não sai do CNPJ.
    foreach (['A', 'B', 'C'] as $l) {
        ($this->abrir)($l);
    }
    ($this->vender)('A', 100);
    ($this->receber)('B', '100,00');
    ($this->vender)('C', 60);
    ($this->receber)('B', '60,00');
    ($this->vender)('A', 40);
    ($this->receber)('C', '40,00');
    $junto = ($this->tela)();
    expect(($this->pares)($junto))->toEqual([['Loja B', 'Loja A e Loja C', 160]])->and($junto['resumo']['escondidas'])->toBe(1)->and($junto['resumo']['umCnpjSo'])->toBeFalse();
    $porLoja = ($this->tela)('?mesmo_cnpj=1');
    expect(($this->pares)($porLoja))->toEqual([['Loja B', 'Loja A', 100], ['Loja B', 'Loja C', 60], ['Loja C', 'Loja A', 40]])->and($porLoja['resumo']['escondidas'])->toBe(0);
    // A 100 + 40 = 140 · C 60 − 40 = 20 · B −160.
    expect(array_column($porLoja['resumo']['lojas'], 'saldo', 'nome'))->toEqual(['Loja A' => 140, 'Loja C' => 20, 'Loja B' => -160]);
});

it('UC-VLOJ-675 · acertar fecha o período; o que chega depois entra no próximo, e o fechado não se refaz', function () {
    ($this->abrir)('B');
    ($this->vender)('A', 150);
    ($this->receber)('B', '100,00');
    $antiga = ($this->tela)();
    ($this->receber)('B', '20,00');
    // Os números mudaram com a tela aberta: recusa.
    expect((string) ($this->acertar)($antiga)->assertStatus(422)->json('message'))->toContain('números mudaram');
    $props = ($this->tela)();
    $id = (int) ($this->acertar)($props)->assertOk()->json('id');
    ($this->acertar)($props)->assertStatus(422); // segundo clique
    expect(DB::table('loja_acertos_entre_lojas')->where('business_id', $this->biz)->count())->toBe(1)
        ->and((float) DB::table('loja_acerto_entre_lojas_itens')->where('acerto_id', $id)->sum('valor'))->toBe(120.0);
    $depois = ($this->tela)();
    expect($depois['resumo']['pares'])->toBe([])->and($depois['inicioFixo'])->toBeTrue()->and($depois['acertos'][0])->toMatchArray(['id' => $id, 'operacoes' => 2, 'desfaz' => true]);

    // Mais 30,00 no mesmo dia já fechado: fica para o próximo, marcada; hoje não dá para fechar de novo.
    ($this->receber)('B', '30,00');
    $props = ($this->tela)();
    expect(($this->pares)($props))->toEqual([['Loja B', 'Loja A e Loja C', 30]])->and($props['resumo']['pares'][0]['linhas'][0]['depois'])->toBeTrue();
    expect((string) ($this->acertar)($props)->assertStatus(422)->json('message'))->toContain('Já acertado até');
    $this->travel(1)->days();
    $novo = (int) ($this->acertar)()->assertOk()->json('id');
    // O fechado continua como foi: 120,00; o novo tem só os 30,00. Soma 150, a dívida inteira.
    expect(($this->pares)(($this->tela)("?ver={$id}")))->toEqual([['Loja B', 'Loja A e Loja C', 120]])->and(($this->pares)(($this->tela)("?ver={$novo}")))->toEqual([['Loja B', 'Loja A e Loja C', 30]]);
});

it('UC-VLOJ-676 · desfaz só o último, e as operações dele voltam a ficar abertas', function () {
    ($this->abrir)('B');
    ($this->vender)('A', 150);
    ($this->receber)('B', '100,00');
    $primeiro = (int) ($this->acertar)()->assertOk()->json('id');
    $this->travel(1)->days();
    ($this->receber)('B', '50,00');
    $segundo = (int) ($this->acertar)()->assertOk()->json('id');
    expect((string) $this->postJson("/loja/acerto-entre-lojas/{$primeiro}/desfazer")->assertStatus(422)->json('message'))->toContain('outro acerto depois');
    $this->postJson("/loja/acerto-entre-lojas/{$segundo}/desfazer")->assertOk();
    expect(($this->pares)(($this->tela)()))->toEqual([['Loja B', 'Loja A e Loja C', 50]]);
    $this->postJson("/loja/acerto-entre-lojas/{$segundo}/desfazer")->assertStatus(422);
    $this->postJson("/loja/acerto-entre-lojas/{$primeiro}/desfazer")->assertOk();
    expect(($this->pares)(($this->tela)()))->toEqual([['Loja B', 'Loja A e Loja C', 150]]);
});

it('UC-VLOJ-677 · recebimento apagado depois do acerto volta no próximo com o sinal trocado', function () {
    ($this->abrir)('B');
    ($this->vender)('A', 150);
    ($this->receber)('B', '100,00');
    ($this->acertar)()->assertOk();
    $pai = (int) DB::table('transaction_payments')->where('payment_for', $this->cliente)->whereNull('parent_id')->value('id');
    $this->loja->como($this->daB);
    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->delete("/payments/{$pai}")->assertJson(['success' => true]);
    $this->flushHeaders();
    $this->travel(1)->days();
    $props = ($this->tela)();
    expect(($this->pares)($props))->toEqual([['Loja A e Loja C', 'Loja B', 100]]);
    ($this->acertar)($props)->assertOk();
    // Nos dois acertos somados, a A não tem nada a receber: 100 − 100.
    $daA = fn (string $lado) => (float) DB::table('loja_acerto_entre_lojas_itens')->where('business_id', $this->biz)->where($lado, $this->a)->sum('valor');
    expect($daA('recebe') - $daA('deve'))->toBe(0.0)->and(($this->tela)()['resumo']['pares'])->toBe([]);
});

it('UC-VLOJ-678 · quem tem só uma loja vê o que é dela e não fecha; sem a permissão, não abre', function () {
    foreach (['A', 'B', 'C'] as $l) {
        ($this->abrir)($l);
    }
    ($this->vender)('A', 100);
    ($this->receber)('B', '100,00');
    ($this->vender)('A', 40);
    ($this->receber)('C', '40,00');
    $soB = CenarioDeLojas::daLoja($this->usuarioComPermissoes(['purchase_n_sell_report.view'], $this->loja->empresa), [$this->b]);
    $props = ($this->tela)('?mesmo_cnpj=1', $soB);
    expect(($this->pares)($props))->toEqual([['Loja B', 'Loja A', 100]])->and($props['podeAcertar'])->toBeFalse()->and($props['fechar'])->toBeNull();
    $this->postJson('/loja/acerto-entre-lojas', ['ate' => now()->toDateString(), 'operacoes' => 1, 'movimentado' => 100])->assertForbidden();
    $this->loja->como($this->daA);
    $this->get('/loja/acerto-entre-lojas')->assertForbidden();
});

it('UC-VLOJ-679 · [T0] chave desligada responde 404 e nada muda nas vendas; a empresa vizinha não vê nem desfaz', function () {
    ($this->abrir)('B');
    ($this->vender)('A', 150);
    ($this->receber)('B', '100,00');
    $id = (int) ($this->acertar)()->assertOk()->json('id');
    $viz = (int) $this->loja->vizinha->id;
    app(RegrasDaLoja::class)->definir($viz, 'acerto_entre_lojas', true);
    $dela = $this->usuarioComPermissoes(['purchase_n_sell_report.view', 'access_all_locations'], $this->loja->vizinha);
    $props = ($this->tela)('', $dela);
    expect($props['resumo']['pares'])->toBe([])->and($props['acertos'])->toBe([])->and(json_encode($props))->not->toContain('Loja B');
    $this->get("/loja/acerto-entre-lojas?ver={$id}")->assertNotFound();
    $this->postJson("/loja/acerto-entre-lojas/{$id}/desfazer")->assertNotFound();

    ($this->regra)('acerto_entre_lojas', false);
    $this->loja->como($this->dona);
    $this->get('/loja/acerto-entre-lojas')->assertNotFound();
    $this->postJson("/loja/acerto-entre-lojas/{$id}/desfazer")->assertNotFound();
});
