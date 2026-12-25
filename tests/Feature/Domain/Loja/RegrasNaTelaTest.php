<?php

declare(strict_types=1);
// Cobre UC-VLOJ-450 a UC-VLOJ-454, UC-VLOJ-545 e UC-VLOJ-546 (tela Regras da loja: permissão, liga e desliga, número, histórico, desfazer e o que segura a chave).

use App\Services\Loja\ConsignadoDoFornecedor;
use App\Services\Loja\MenuDaLoja;
use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;

uses(DatabaseTransactions::class);

beforeEach(function () {
    CaixaDaLoja::semRede();
    $this->empresa = $this->seededTenant();
    $this->biz = (int) $this->empresa->id;
    $this->vizinha = $this->seededSupportClientTenant();
    $this->gerente = $this->usuarioComPermissoes(['business_settings.access'], $this->empresa);
    $this->gerente->forceFill(['first_name' => 'Gerente', 'last_name' => 'Fictícia'])->save();
    $this->regras = app(RegrasDaLoja::class);
    $this->tela = fn (string $q = ''): array => $this->get('/loja/regras'.$q)->assertOk()->viewData('page')['props'];
    $this->regra = fn (array $p, string $chave): array => collect($p['grupos'])->flatMap(fn ($g) => $g['regras'])->firstWhere('chave', $chave);
});

it('UC-VLOJ-450 · só quem mexe nas configurações da empresa abre a tela, grava ou desfaz', function () {
    $vendedora = $this->usuarioComPermissoes(['sell.create'], $this->empresa);
    CaixaDaLoja::entrar($this, $vendedora);
    $this->get('/loja/regras')->assertForbidden();
    $this->postJson('/loja/regras', ['regra' => 'cupom', 'ligar' => true])->assertForbidden();
    $this->postJson('/loja/regras/desfazer', ['id' => 1])->assertForbidden();
    expect($this->regras->ligada($this->biz, 'cupom'))->toBeFalse()
        ->and(array_column(app(MenuDaLoja::class)->itens($vendedora), 'url'))->not->toContain('/loja/regras');

    CaixaDaLoja::entrar($this, $this->gerente);
    $p = ($this->tela)();
    // Toda chave conhecida aparece uma vez, com texto; e o item do menu não espera chave ligada.
    $chaves = collect($p['grupos'])->flatMap(fn ($g) => $g['regras'])->pluck('chave');
    expect($chaves->sort()->values()->all())->toBe(collect(array_keys(RegrasDaLoja::REGRAS))->sort()->values()->all())
        ->and($p['empresas'])->toBeNull()->and($p['historico'])->toBe([])
        ->and(array_column(app(MenuDaLoja::class)->itens($this->gerente), 'url'))->toContain('/loja/regras');
});

it('UC-VLOJ-451 · [T0] liga e desliga pela tela só na própria empresa; pedir outra dá 403, e o superadmin escolhe', function () {
    $viz = (int) $this->vizinha->id;
    CaixaDaLoja::entrar($this, $this->gerente);
    $this->postJson('/loja/regras', ['regra' => 'cupom', 'ligar' => true])->assertOk();
    expect($this->regras->ligada($this->biz, 'cupom'))->toBeTrue()->and($this->regras->todas($viz))->toBe([])
        ->and(($this->regra)(($this->tela)(), 'cupom')['ligada'])->toBeTrue();
    $this->postJson('/loja/regras', ['regra' => 'cupom', 'ligar' => true, 'empresa' => $viz])->assertForbidden();
    $this->get("/loja/regras?empresa={$viz}")->assertForbidden();
    $this->postJson('/loja/regras', ['regra' => 'nao_existe', 'ligar' => true])->assertStatus(422);
    $this->postJson('/loja/regras', ['regra' => 'cupom', 'ligar' => false])->assertOk();
    expect($this->regras->todas($this->biz))->toBe([])->and($this->regras->todas($viz))->toBe([]);

    $super = $this->usuarioComPermissoes(['superadmin'], $this->empresa);
    config(['constants.administrator_usernames' => $super->username]);
    CaixaDaLoja::entrar($this, $super);
    expect(($this->tela)("?empresa={$viz}")['empresa']['id'])->toBe($viz);
    $this->postJson('/loja/regras', ['regra' => 'cupom', 'ligar' => true, 'empresa' => $viz])->assertOk();
    expect($this->regras->ligada($viz, 'cupom'))->toBeTrue()->and($this->regras->todas($this->biz))->toBe([]);
});

it('UC-VLOJ-452 · a regra que é um número só liga com o número certo, e o prazo da condicional é opcional', function () {
    CaixaDaLoja::entrar($this, $this->gerente);
    $post = fn (string $regra, mixed $numero) => $this->postJson('/loja/regras', ['regra' => $regra, 'ligar' => true, 'numero' => $numero]);
    $post('bloqueio_por_atraso', null)->assertStatus(422)->assertJsonValidationErrors('numero');
    $post('bloqueio_por_atraso', 0)->assertStatus(422);
    $post('bloqueio_por_atraso', 2.5)->assertStatus(422);
    $post('bloqueio_por_atraso', 366)->assertStatus(422);
    expect($this->regras->todas($this->biz))->toBe([]);
    $post('bloqueio_por_atraso', 30)->assertOk();
    $post('crediario_juros_mes_pct', 1.99)->assertOk();
    $post('condicional', null)->assertOk();
    expect($this->regras->todas($this->biz))->toBe(['bloqueio_por_atraso' => 30, 'crediario_juros_mes_pct' => 1.99, 'condicional' => true]);
});

it('UC-VLOJ-453 · o histórico diz quem, o quê e quando, inclusive pelo comando, e desfaz a última mudança', function () {
    CaixaDaLoja::entrar($this, $this->gerente);
    $this->postJson('/loja/regras', ['regra' => 'bloqueio_por_atraso', 'ligar' => true, 'numero' => 30])->assertOk();
    $this->postJson('/loja/regras', ['regra' => 'bloqueio_por_atraso', 'ligar' => true, 'numero' => 45])->assertOk();
    $this->postJson('/loja/regras', ['regra' => 'bloqueio_por_atraso', 'ligar' => true, 'numero' => 45])->assertOk(); // igual: não é mudança
    $h = ($this->tela)()['historico'];
    expect($h)->toHaveCount(2)
        ->and($h[0])->toMatchArray(['nome' => 'Bloquear quem está em atraso', 'quem' => 'Gerente Fictícia', 'antes' => '30 dias', 'depois' => '45 dias', 'desfaz' => true])
        ->and($h[1])->toMatchArray(['antes' => 'desligada', 'depois' => '30 dias', 'desfaz' => false]);

    $this->postJson('/loja/regras/desfazer', ['id' => $h[1]['id']])->assertStatus(422); // já mudou depois
    $this->postJson('/loja/regras/desfazer', ['id' => $h[0]['id']])->assertOk();
    expect($this->regras->valor($this->biz, 'bloqueio_por_atraso'))->toBe(30);

    auth()->logout();
    $this->artisan("loja:regras {$this->biz} --desligar=bloqueio_por_atraso")->assertSuccessful();
    CaixaDaLoja::entrar($this, $this->gerente);
    expect(($this->tela)()['historico'][0])->toMatchArray(['quem' => 'Pelo computador', 'depois' => 'desligada']);

    // A mudança de uma empresa não aparece nem se desfaz na outra.
    $daVizinha = $this->usuarioComPermissoes(['business_settings.access'], $this->vizinha);
    CaixaDaLoja::entrar($this, $daVizinha);
    expect(($this->tela)()['historico'])->toBe([]);
    $this->postJson('/loja/regras/desfazer', ['id' => $h[0]['id']])->assertNotFound();
});

it('UC-VLOJ-454 · a tela avisa do cadastro ou da outra chave de que a regra depende, e o aviso some quando resolve', function () {
    CaixaDaLoja::entrar($this, $this->gerente);
    Illuminate\Support\Facades\DB::table('discounts')->where('business_id', $this->biz)->delete();
    $aviso = fn (string $c): array => array_column(($this->regra)(($this->tela)(), $c)['avisos'], 'texto');
    expect($aviso('promocao_no_caixa'))->toBe(['Cadastre a promoção em Descontos.'])
        ->and($aviso('juros_no_crediario'))->toBe(['Só vale com "Multa do atraso" ou "Juros do atraso" ligada.'])
        ->and($aviso('crediario_multa_pct'))->toBe(['Só vale com "Multa e juros no atraso" ligada.']);
    $loja = Tests\Support\EstoqueFixture::locationId($this->biz, '-REGRA'.uniqid());
    CaixaDaLoja::promocao($this->biz, $loja, 'percentage', 10);
    $this->postJson('/loja/regras', ['regra' => 'crediario_multa_pct', 'ligar' => true, 'numero' => 2])->assertOk();
    expect($aviso('promocao_no_caixa'))->toBe([])->and($aviso('juros_no_crediario'))->toBe([]);
});

it('UC-VLOJ-545 · com trabalho aberto a chave não desliga, nem pela tela, nem desfazendo, nem pelo comando, e a recusa diz quanto falta', function (string $chave, string $frase, Closure $abrir, Closure $fechar) {
    $loja = EstoqueFixture::locationId($this->biz, '-VLOJ-'.uniqid());
    $lojaDela = EstoqueFixture::locationId((int) $this->vizinha->id, '-VLOJ-'.uniqid());
    CaixaDaLoja::entrar($this, $this->gerente);
    // [T0] o trabalho aberto da vizinha não segura a chave desta empresa.
    $abrir((int) $this->vizinha->id, $lojaDela, (int) $this->gerente->id);
    foreach ([true, false, true] as $ligar) {
        $this->postJson('/loja/regras', ['regra' => $chave, 'ligar' => $ligar])->assertOk();
    }
    $abrir($this->biz, $loja, (int) $this->gerente->id);
    $abrir($this->biz, $loja, (int) $this->gerente->id);

    $recusa = "Não dá para desligar: há 2 {$frase}. Termine ou cancele antes.";
    $this->postJson('/loja/regras', ['regra' => $chave, 'ligar' => false])->assertStatus(422)->assertJsonValidationErrors(['regra' => $recusa]);
    $this->postJson('/loja/regras/desfazer', ['id' => ($this->tela)()['historico'][0]['id']])->assertStatus(422)->assertJsonValidationErrors(['regra' => $recusa]);
    $this->artisan('loja:regras', ['empresa' => $this->biz, '--desligar' => $chave])->expectsOutputToContain($recusa)->assertFailed();
    expect($this->regras->ligada($this->biz, $chave))->toBeTrue();

    $fechar($this->biz);
    $this->postJson('/loja/regras', ['regra' => $chave, 'ligar' => false])->assertOk();
    expect($this->regras->ligada($this->biz, $chave))->toBeFalse();
})->with([
    'falta da transferência' => ['receber_conferindo', 'faltas de transferência sem decisão',
        fn (int $biz, int $loja, int $quem) => DB::table('transferencia_faltas')->insert(['business_id' => $biz, 'transferencia_id' => 1, 'transferencia_ref' => 'ST', 'falta_transferencia_id' => 1, 'origem_id' => $loja, 'destino_id' => $loja,
            'product_id' => 1, 'variation_id' => 1, 'enviada' => 5, 'recebida' => 4, 'falta' => 1, 'conferida_por' => $quem, 'created_at' => now()]),
        fn (int $biz) => DB::table('transferencia_faltas')->where('business_id', $biz)->update(['decisao' => 'chegou'])],
    'peça de outra loja' => ['peca_de_outra_loja', 'peças para separar ou entregar', fn (int $biz, int $loja, int $quem) => vloj545Separacao('venda', $biz, $loja, $quem),
        fn (int $biz) => DB::table('loja_separacoes')->where('business_id', $biz)->update(['situacao' => 'entregue'])],
    'pedido do site' => ['pedido_do_site_na_loja', 'pedidos do site para separar ou entregar', fn (int $biz, int $loja, int $quem) => vloj545Separacao('site', $biz, $loja, $quem),
        fn (int $biz) => DB::table('loja_separacoes')->where('business_id', $biz)->update(['situacao' => 'cancelada'])],
    'condicional' => ['condicional', 'condicionais com clientes', fn (int $biz, int $loja, int $quem) => vloj545Remessa('condicional', $biz, $loja, $quem),
        fn (int $biz) => DB::table('consignacao_remessas')->where('business_id', $biz)->update(['estado' => 'encerrada'])],
    'contagem' => ['contagem_de_estoque', 'contagens abertas ou esperando aprovação',
        fn (int $biz, int $loja, int $quem) => DB::table('estoque_contagens')->insert(['business_id' => $biz, 'location_id' => $loja, 'descricao' => 'Arara', 'status' => DB::table('estoque_contagens')->where('business_id', $biz)->exists() ? 'fechada' : 'aberta', 'aberta_por' => $quem, 'aberta_em' => now()]),
        fn (int $biz) => DB::table('estoque_contagens')->where('business_id', $biz)->update(['status' => 'ajustada'])],
    'reserva' => ['reserva_com_sinal', 'reservas ou pedidos em aberto',
        fn (int $biz, int $loja, int $quem) => DB::table('loja_pedidos')->insert(['business_id' => $biz, 'remessa_id' => vloj545Remessa('reserva', $biz, $loja, $quem), 'origem' => 'balcao', 'etapa' => 'reservado', 'entrega' => 'retirada', 'created_at' => now()]),
        fn (int $biz) => DB::table('loja_pedidos')->where('business_id', $biz)->update(['etapa' => 'cancelado'])],
    'consignado do fornecedor' => ['consignado_do_fornecedor', 'consignados do fornecedor sem acerto final',
        function (int $biz, int $loja, int $quem) {
            $peca = EstoqueFixture::singleProduct($biz);
            request()->setLaravelSession(app('session.store')); // a numeração da compra lê a sessão
            app(ConsignadoDoFornecedor::class)->receber($biz, $quem, ['contact_id' => CaixaDaLoja::cliente($biz), 'location_id' => $loja, 'acertar_ate' => null, 'observacao' => null],
                [['product_id' => $peca->productId, 'variation_id' => $peca->variationId(), 'quantidade' => 10.0, 'custo' => 40.0]]);
        },
        fn (int $biz) => DB::table('purchase_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->where('t.business_id', $biz)->where('t.sub_type', 'consignado')->update(['l.quantity_returned' => 10])],
    'devolução pelo correio' => ['devolucao_pelo_correio', 'devoluções pelo correio em aberto',
        function (int $biz, int $loja, int $quem) {
            // Uma no caminho e outra que chegou, com o reembolso no canal por fazer.
            $chegou = DB::table('loja_devolucoes_correio')->where('business_id', $biz)->exists();
            DB::table('loja_devolucoes_correio')->insert(['business_id' => $biz, 'codigo' => strtoupper(substr(uniqid(), -8)), 'transaction_id' => random_int(1, 1_000_000), 'ocorrencia_id' => random_int(1, 1_000_000), 'loja_recebe' => $loja, 'postar_ate' => now()->addDays(7),
                'situacao' => $chegou ? 'recebida' : 'autorizada', 'reembolso_pendente' => $chegou, 'created_by' => $quem, 'created_at' => now()]);
        },
        fn (int $biz) => DB::table('loja_devolucoes_correio')->where('business_id', $biz)->update(['situacao' => 'cancelada', 'reembolso_pendente' => 0])],
]);

it('UC-VLOJ-546 · trocar o número segue livre; reserva e pedido dividem a tela, então só a última chave segura; vale com saldo só avisa', function () {
    $loja = EstoqueFixture::locationId($this->biz, '-VLOJ-'.uniqid());
    CaixaDaLoja::entrar($this, $this->gerente);
    $mudar = fn (string $regra, bool $ligar, ?int $n = null) => $this->postJson('/loja/regras', ['regra' => $regra, 'ligar' => $ligar, 'numero' => $n]);
    $mudar('reserva_com_sinal', true, 7)->assertOk();
    $mudar('pedido_online', true)->assertOk();
    DB::table('loja_pedidos')->insert(['business_id' => $this->biz, 'remessa_id' => vloj545Remessa('reserva', $this->biz, $loja, (int) $this->gerente->id), 'origem' => 'whatsapp', 'etapa' => 'saiu', 'entrega' => 'entrega', 'created_at' => now()]);
    $mudar('reserva_com_sinal', true, 10)->assertOk();
    $mudar('reserva_com_sinal', false)->assertOk();
    $mudar('pedido_online', false)->assertStatus(422)->assertJsonPath('errors.regra.0', 'Não dá para desligar: há 1 reserva ou pedido em aberto. Termine ou cancele antes.');
    expect(array_keys($this->regras->todas($this->biz)))->toBe(['pedido_online']);

    // CONTA À MÃO: 100,00 + 35,50 = 135,50. O vencido (20,00) e o cancelado (9,00) não contam, nem o da vizinha (500,00).
    $vale = fn (int $biz, float $saldo, array $mais = []) => DB::table('vales_presente')->insert($mais + ['business_id' => $biz, 'codigo' => strtoupper(substr(md5(uniqid('', true)), 0, 12)), 'valor' => 500, 'saldo' => $saldo,
        'location_id' => $loja, 'created_by' => $this->gerente->id, 'created_at' => now()]);
    $mudar('vale_presente', true)->assertOk();
    expect(($this->regra)(($this->tela)(), 'vale_presente')['avisos'])->toBe([]);
    $vale($this->biz, 100);
    $vale($this->biz, 35.5);
    $vale($this->biz, 20, ['validade' => now()->subDay()->toDateString()]);
    $vale($this->biz, 9, ['cancelado_em' => now()]);
    $vale((int) $this->vizinha->id, 500);
    $aviso = 'Há 2 vales com saldo, R$ 135,50 ao todo. Desligada, a loja para de aceitar.';
    expect(($this->regra)(($this->tela)(), 'vale_presente')['avisos'])->toBe([['texto' => $aviso, 'url' => null, 'rotulo' => 'Antes de desligar:']]);
    $this->artisan('loja:regras', ['empresa' => $this->biz, '--desligar' => 'vale_presente'])->expectsOutputToContain($aviso)->assertSuccessful();
    expect($this->regras->ligada($this->biz, 'vale_presente'))->toBeFalse()->and(($this->regra)(($this->tela)(), 'vale_presente')['avisos'])->toBe([]);
});

/** Peça na fila de separação, à espera. *
 * @covers-us US-VEST-033
 */
function vloj545Separacao(string $origem, int $biz, int $loja, int $quem): void
{
    DB::table('loja_separacoes')->insert(['business_id' => $biz, 'origem' => $origem, 'transaction_id' => random_int(1, 1_000_000), 'loja_sai' => $loja, 'loja_vendeu' => $loja, 'modo' => 'retirada',
        'situacao' => 'separar', 'created_by' => $quem, 'created_at' => now()]);
}

function vloj545Remessa(string $tipo, int $biz, int $loja, int $quem): int
{
    $n = random_int(100_000, 9_999_999);

    return (int) DB::table('consignacao_remessas')->insertGetId(['business_id' => $biz, 'tipo' => $tipo, 'sequencial' => $n, 'numero' => 'T-'.$n, 'contact_id' => CaixaDaLoja::cliente($biz), 'location_id' => $loja, 'estado' => 'aberta',
        'saida_em' => now(), 'devolver_ate' => now()->addDays(3), 'created_by' => $quem, 'created_at' => now()]);
}
