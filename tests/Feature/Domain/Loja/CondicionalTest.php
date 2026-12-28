<?php

declare(strict_types=1);
// Cobre UC-VLOJ-100 a UC-VLOJ-114 (condicional: peças que o cliente leva para provar em casa).

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;

/**
 * Condicional como tipo da remessa que já existia (ConsignacaoDaVenda), pelas rotas que a tela chama.
 *
 * CONTA À MÃO: loja com 5 P e 5 M a 80,00. O cliente leva 3 P e 1 M (320,00): sobram 2 P e 4 M.
 * Volta 1 P e o 1 M; ficam 2 P = 160,00. No fim: P 2 + 1 = 3, M 4 + 1 = 5, venda 160,00.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    CaixaDaLoja::semRede();
    // A consignação fica DESLIGADA: a condicional não pode depender dela.
    config(['sells.consignacao.ligada' => false, 'sells.consignacao.business_ids' => []]);
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->vizinha = (int) $this->seededSupportClientTenant()->id;
    DB::table('business')->whereIn('id', [$this->biz, $this->vizinha])->update(['pos_settings' => json_encode(['allow_overselling' => 0]), 'common_settings' => null]);
    $this->regras = app(RegrasDaLoja::class);
    $this->regras->definir($this->biz, 'condicional', true);
    $this->loja = EstoqueFixture::locationId($this->biz, '-VLOJ-A');
    $this->vendedora = $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'sell.delete', 'purchase.delete'], $empresa);
    $this->cliente = CaixaDaLoja::cliente($this->biz);
    CaixaDaLoja::entrar($this, $this->vendedora);
    $this->peca = CaixaDaLoja::peca($this->biz, ['P', 'M'], 80.0, [$this->loja => 5.0]);
    $this->saldo = fn (int $i) => EstoqueFixture::currentStock($this->peca, $i, $this->loja);
    $this->v = fn (int $i) => (int) $this->peca->variations[$i]['variation_id'];

    /** @param array<int, float> $qtds tamanho => quantidade */
    $this->sair = fn (array $qtds, array $mais = []) => $this->postJson('/vendas/condicionais', $mais + [
        'contact_id' => $this->cliente, 'location_id' => $this->loja, 'devolver_ate' => now()->addDays(3)->toDateString(),
        'itens' => array_map(fn ($i, $q) => ['variation_id' => ($this->v)($i), 'quantidade' => $q, 'preco_unitario' => 80], array_keys($qtds), $qtds)]);
    /** @param array<int, array{0: float, 1: float}> $linhas tamanho => [ficou, voltou] */
    $this->acertar = fn (int $id, array $linhas, array $mais = []) => $this->postJson("/vendas/condicionais/{$id}/acerto", $mais + ['forma' => 'dinheiro',
        'itens' => array_map(fn ($i, $l) => ['item_id' => (int) DB::table('consignacao_remessa_itens')->where('remessa_id', $id)
            ->where('variation_id', ($this->v)($i))->value('id'), 'vendeu' => $l[0], 'volta' => $l[1]], array_keys($linhas), $linhas)]);
    $this->vendas = fn () => [DB::table('transactions')->where('contact_id', $this->cliente)->where('type', 'sell')->count(),
        (float) DB::table('transactions')->where('contact_id', $this->cliente)->where('type', 'sell')->sum('final_total')];
    $this->tela = fn (string $url) => $this->withHeaders(['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => file_exists(public_path('build-inertia/manifest.json')) ? md5_file(public_path('build-inertia/manifest.json')) : '1'])->get($url);
    $this->admin = function () {
        $papel = Role::firstOrCreate(['name' => 'Admin#'.$this->biz, 'guard_name' => 'web', 'business_id' => $this->biz]);
        $this->vendedora->assignRole($papel);
        CaixaDaLoja::entrar($this, $this->vendedora->fresh());
    };
});

it('UC-VLOJ-100 · condicional desligada não existe; ligada abre sozinha, sem abrir a consignação', function () {
    ($this->tela)('/vendas/condicionais')->assertOk()->assertJsonPath('component', 'Sells/Consignacao/Index')
        ->assertJsonPath('props.tipo', 'condicional')->assertJsonPath('props.prazo_padrao', now()->addDays(3)->toDateString());
    expect((string) json_encode($this->withHeaders([])->get('/vendas/condicionais')->json('props.shell.menu')))->toContain('Condicionais')->not->toContain('onsigna');
    $this->get('/vendas/consignacoes')->assertNotFound();
    $this->regras->definir($this->biz, 'condicional', 5);
    ($this->tela)('/vendas/condicionais')->assertJsonPath('props.prazo_padrao', now()->addDays(5)->toDateString());

    $this->regras->definir($this->biz, 'condicional', false);
    $this->flushHeaders();
    $this->get('/vendas/condicionais')->assertNotFound();
    ($this->sair)([0 => 1])->assertNotFound();
    expect(($this->saldo)(0))->toBe(5.0);

    // Consignação ligada e condicional desligada: a tela da consignação não recebe nada novo.
    config(['sells.consignacao.ligada' => true]);
    $props = ($this->tela)('/vendas/consignacoes')->assertOk()->json('props');
    expect(array_intersect(array_keys($props), ['tipo', 'vencidas', 'vendedoras', 'prazo_padrao', 'hoje']))->toBe([])
        ->and(array_column($props['abas'], 'estado'))->toBe(['aberta', 'encerrada', 'cancelada', 'todas'])
        ->and((string) json_encode($props['shell']['menu'] ?? []))->not->toContain('Condicionais');
});

it('UC-VLOJ-101 · a saída registra cliente, vendedora e prazo, e tira as peças da loja', function () {
    $r = ($this->sair)([0 => 3, 1 => 1], ['vendedora_id' => $this->vendedora->id])->assertOk();
    $gravada = DB::table('consignacao_remessas')->where('id', $r->json('remessa.id'))->first();
    expect($r->json('remessa.numero'))->toStartWith('CD-')
        ->and([$gravada->tipo, $gravada->estado, $gravada->devolver_ate, (int) $gravada->vendedora_id])
        ->toBe(['condicional', 'aberta', now()->addDays(3)->toDateString(), (int) $this->vendedora->id])
        ->and([($this->saldo)(0), ($this->saldo)(1)])->toBe([2.0, 4.0])
        ->and(($this->vendas)())->toBe([0, 0.0]);

    $tela = ($this->tela)('/vendas/condicionais?ver='.$gravada->id)->assertOk();
    // 3 × 80 + 1 × 80 = 320,00; pelo segundo caminho, a soma dos itens gravados.
    expect((float) $tela->json('props.kpis.valor_em_poder'))->toBe(320.0)
        ->and((float) DB::table('consignacao_remessa_itens')->where('remessa_id', $gravada->id)->sum(DB::raw('quantidade * preco_unitario')))->toBe(320.0)
        ->and($tela->json('props.detalhe.itens.0.grade'))->toBe('P');

    // Vendedora de outra empresa não entra.
    $alheia = $this->usuarioComPermissoes([], $this->seededSupportClientTenant());
    ($this->sair)([0 => 1], ['vendedora_id' => $alheia->id])->assertStatus(422)->assertJsonPath('mensagem', 'Vendedora não encontrada.');
});

it('UC-VLOJ-102 · sem saldo a peça não sai, nem na loja que vende sem estoque; e a peça que saiu não vende no balcão', function () {
    expect((string) ($this->sair)([0 => 6])->assertStatus(422)->json('mensagem'))->toContain('Estoque insuficiente')->toContain('a condicional pede 6');
    DB::table('business')->where('id', $this->biz)->update(['pos_settings' => json_encode(['allow_overselling' => 1])]);
    ($this->sair)([0 => 6])->assertStatus(422);
    DB::table('business')->where('id', $this->biz)->update(['pos_settings' => json_encode(['allow_overselling' => 0])]);
    expect(($this->saldo)(0))->toBe(5.0);

    ($this->sair)([0 => 5])->assertOk();
    CaixaDaLoja::entrar($this, $this->vendedora);
    expect(CaixaDaLoja::vender($this, $this->loja, $this->cliente, [CaixaDaLoja::linha($this->peca, 0, 1, 80)], 80, ['cash' => 80]))->toBe(0)
        ->and(($this->saldo)(0))->toBe(0.0);
});

it('UC-VLOJ-103 · sem prazo, com prazo no passado ou para consumidor final a saída é recusada, com texto de cliente', function () {
    ($this->sair)([0 => 1], ['devolver_ate' => null])->assertStatus(422);
    ($this->sair)([0 => 1], ['devolver_ate' => now()->subDay()->toDateString()])->assertStatus(422)->assertJsonPath('mensagem', 'O prazo da condicional não pode ser antes de hoje.');
    $balcao = CaixaDaLoja::cliente($this->biz);
    DB::table('contacts')->where('id', $balcao)->update(['is_default' => 1]);
    ($this->sair)([0 => 1], ['contact_id' => $balcao])->assertStatus(422)->assertJsonPath('mensagem', 'Consumidor final não leva condicional. Escolha o cliente cadastrado.');
    ($this->sair)([0 => 1], ['contact_id' => CaixaDaLoja::cliente($this->vizinha)])->assertStatus(422)->assertJsonPath('mensagem', 'Cliente não encontrado.');
    expect(($this->saldo)(0))->toBe(5.0);
});

it('UC-VLOJ-104 · o limite de crédito conta o que deve, o que já está fora e o que vai levar', function () {
    DB::table('contacts')->where('id', $this->cliente)->update(['credit_limit' => 300]);
    // Deve 80,00 (uma peça a prazo) e leva 2 = 160,00: 240,00 cabe em 300,00.
    expect(CaixaDaLoja::vender($this, $this->loja, $this->cliente, [CaixaDaLoja::linha($this->peca, 1, 1, 80)], 80, []))->toBeGreaterThan(0, CaixaDaLoja::recusa());
    ($this->sair)([0 => 2])->assertOk();
    // Mais uma: 80 + 160 + 80 = 320,00 passa.
    expect((string) ($this->sair)([0 => 1])->assertStatus(422)->json('mensagem'))
        ->toContain('Condicional recusada: passa do limite')->toContain('Limite R$ 300,00')->toContain('já deve R$ 80,00')->toContain('está com R$ 160,00');
    expect(($this->saldo)(0))->toBe(3.0);
});

it('UC-VLOJ-105 · cliente com parcela vencida não leva condicional; o administrador libera', function () {
    $this->regras->definir($this->biz, 'bloqueio_por_atraso', 10);
    $venda = CaixaDaLoja::vender($this, $this->loja, $this->cliente, [CaixaDaLoja::linha($this->peca, 1, 1, 80)], 80, []);
    expect($venda)->toBeGreaterThan(0, CaixaDaLoja::recusa());
    ($this->sair)([0 => 1])->assertOk(); // ainda não venceu
    DB::table('transactions')->where('id', $venda)->update(['transaction_date' => now()->subDays(40), 'pay_term_number' => 0, 'pay_term_type' => 'days']);
    DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem', 'venda')->where('origem_id', $venda)->update(['vencimento' => now()->subDays(40)->toDateString()]);

    expect((string) ($this->sair)([0 => 1])->assertStatus(422)->json('mensagem'))->toContain('Condicional recusada: este cliente tem R$ 80,00 vencido');
    expect(($this->saldo)(0))->toBe(4.0);
    ($this->admin)();
    ($this->sair)([0 => 1])->assertOk();
});

it('UC-VLOJ-106 · volta parte e o resto vira venda pelo preço da saída, com a comissão de quem atendeu', function () {
    DB::table('business')->where('id', $this->biz)->update(['sales_cmsn_agnt' => 'user']);
    $atendeu = $this->usuarioComPermissoes(CaixaDaLoja::VENDEDORA, $this->seededTenant());
    $id = (int) ($this->sair)([0 => 3, 1 => 1], ['vendedora_id' => $atendeu->id])->json('remessa.id');
    // O preço do cadastro muda depois: vale o combinado na saída.
    DB::table('variations')->where('id', ($this->v)(0))->update(['sell_price_inc_tax' => 99]);

    ($this->acertar)($id, [0 => [0, 1]])->assertOk()->assertJsonPath('remessa.estado', 'aberta');
    expect([($this->saldo)(0), ($this->saldo)(1)])->toBe([3.0, 4.0]);
    $r = ($this->acertar)($id, [0 => [2, 0], 1 => [0, 1]])->assertOk()->assertJsonPath('remessa.estado', 'encerrada');

    $venda = DB::table('transactions')->where('id', $r->json('ocorrencia.venda_id'))->first();
    expect([(float) $venda->final_total, $venda->payment_status, (int) $venda->commission_agent, (int) $venda->contact_id])
        ->toBe([160.0, 'paid', (int) $atendeu->id, $this->cliente])
        ->and((float) DB::table('transaction_sell_lines')->where('transaction_id', $venda->id)->sum(DB::raw('quantity * unit_price_inc_tax')))->toBe(160.0)
        ->and([($this->saldo)(0), ($this->saldo)(1)])->toBe([3.0, 5.0])
        ->and(($this->vendas)())->toBe([1, 160.0]);
    // Histórico na gaveta: os dois acertos.
    expect(($this->tela)("/vendas/condicionais?estado=todas&ver={$id}")->json('props.detalhe.acertos'))->toHaveCount(2);
});

it('UC-VLOJ-107 · não acerta mais do que o cliente levou', function () {
    $id = (int) ($this->sair)([0 => 2])->json('remessa.id');
    foreach ([[2, 1], [3, 0], [0, 3]] as [$ficou, $voltou]) {
        ($this->acertar)($id, [0 => [$ficou, $voltou]])->assertStatus(422)->assertJsonPath('mensagem', 'Quantidade acima do que está em poder do cliente (2).');
    }
    ($this->acertar)($id, [0 => [1, 1]])->assertOk();
    ($this->acertar)($id, [0 => [1, 0]])->assertStatus(422)->assertJsonPath('mensagem', 'Só condicional aberta recebe acerto.');
    expect(($this->saldo)(0))->toBe(4.0)->and(($this->vendas)())->toBe([1, 80.0]);
});

it('UC-VLOJ-108 · o mesmo envio repetido não gera duas vendas nem duas saídas', function () {
    $saida = ['chave' => 'saida-'.uniqid()];
    $id = (int) ($this->sair)([0 => 3], $saida)->json('remessa.id');
    expect((int) ($this->sair)([0 => 3], $saida)->assertOk()->json('remessa.id'))->toBe($id)->and(($this->saldo)(0))->toBe(2.0);
    // A chave de outra saída com conteúdo diferente é tela velha.
    expect((string) ($this->sair)([0 => 1], $saida)->assertStatus(422)->json('mensagem'))->toContain('já foi registrada');

    // Acerto PARCIAL: a condicional continua aberta, então só a chave impede a segunda venda.
    $acerto = ['chave' => 'acerto-'.uniqid()];
    $primeiro = ($this->acertar)($id, [0 => [1, 0]], $acerto)->assertOk()->json('ocorrencia.id');
    ($this->acertar)($id, [0 => [1, 0]], $acerto)->assertOk()->assertJsonPath('ocorrencia.id', $primeiro);
    expect(($this->vendas)())->toBe([1, 80.0])->and(($this->saldo)(0))->toBe(2.0);
    expect((string) ($this->acertar)($id, [0 => [2, 0]], $acerto)->assertStatus(422)->json('mensagem'))->toContain('já foi enviado');
    // Outro acerto igual, de propósito, tem outra chave e vale.
    ($this->acertar)($id, [0 => [1, 0]], ['chave' => 'acerto-'.uniqid()])->assertOk();
    expect(($this->vendas)())->toBe([2, 160.0]);
});

it('UC-VLOJ-109 · o comprovante sai em A4 e 80 mm com peças, tamanho, valores, prazo e assinatura, e escapa o que foi digitado', function () {
    DB::table('contacts')->where('id', $this->cliente)->update(['name' => 'Ana <b>Fictícia</b>', 'cpf_cnpj' => '000.000.000-00']); // pii-allowlist (documento fictício)
    $id = (int) ($this->sair)([0 => 3, 1 => 1], ['observacao' => '<script>x</script>', 'vendedora_id' => $this->vendedora->id])->json('remessa.id');
    foreach (['a4', '80'] as $papel) {
        $this->get("/vendas/condicionais/{$id}/comprovante?papel={$papel}")->assertOk()
            ->assertSee('Devolver até '.now()->addDays(3)->format('d/m/Y'))->assertSee('4 peças · Total R$ 320,00')
            ->assertSee('Ana <b>Fictícia</b>')->assertDontSee('<b>Fictícia</b>', false)->assertDontSee('<script>x', false)
            ->assertSee('class="assina"', false)->assertSee($papel === '80' ? 'size: 80mm auto' : 'size: A4', false);
    }
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes(['access_all_locations'], $this->seededTenant()));
    $this->get("/vendas/condicionais/{$id}/comprovante")->assertForbidden();
});

it('UC-VLOJ-110 · vencidas têm aba e contador, a mais antiga primeiro, e o lembrete vem pronto sem ser enviado', function () {
    $emDia = (int) ($this->sair)([0 => 1])->json('remessa.id');
    $venceu = (int) ($this->sair)([0 => 1])->json('remessa.id');
    $venceuAntes = (int) ($this->sair)([1 => 1])->json('remessa.id');
    DB::table('consignacao_remessas')->where('id', $venceu)->update(['devolver_ate' => now()->subDay()->toDateString()]);
    DB::table('consignacao_remessas')->where('id', $venceuAntes)->update(['devolver_ate' => now()->subDays(9)->toDateString()]);

    $props = ($this->tela)("/vendas/condicionais?estado=vencidas&ver={$venceu}")->assertOk()->json('props');
    expect($props['vencidas'])->toBe(2)
        ->and(array_column($props['remessas']['data'], 'id'))->toBe([$venceuAntes, $venceu])
        ->and(array_column($props['abas'], 'n', 'estado'))->toMatchArray(['aberta' => 3, 'vencidas' => 2])
        ->and($props['detalhe']['remessa']['vencida'])->toBeTrue()
        ->and($props['detalhe']['remessa']['lembrete'])->toContain('Oi, Cliente!')->toContain('- 1 x Peça VLOJ')
        ->toContain('O prazo para devolver era '.now()->subDay()->format('d/m/Y'));
    expect(($this->tela)("/vendas/condicionais?ver={$emDia}")->json('props.detalhe.remessa.lembrete'))->toContain('O prazo para devolver é '.now()->addDays(3)->format('d/m/Y'));

    // Acertada, some das vencidas e não tem mais lembrete.
    ($this->acertar)($venceu, [0 => [0, 1]])->assertOk();
    $props = ($this->tela)("/vendas/condicionais?estado=vencidas&ver={$venceu}")->json('props');
    expect($props['vencidas'])->toBe(1)->and($props['detalhe']['remessa']['lembrete'])->toBeNull();
    Illuminate\Support\Facades\Queue::assertNothingPushed();
    Illuminate\Support\Facades\Notification::assertNothingSent();
});

it('UC-VLOJ-111 · [T0] a condicional não aparece na consignação nem na empresa vizinha', function () {
    $id = (int) ($this->sair)([0 => 2])->json('remessa.id');
    config(['sells.consignacao.ligada' => true]);
    expect(($this->tela)('/vendas/consignacoes?estado=todas')->json('props.remessas.data'))->toBe([]);
    $this->flushHeaders();
    $this->get("/vendas/consignacoes/{$id}/acerto")->assertNotFound();
    $this->postJson("/vendas/consignacoes/{$id}/cancelar")->assertNotFound();
    // E a consignação não aparece na condicional.
    $cs = (int) $this->postJson('/vendas/consignacoes', ['contact_id' => $this->cliente, 'location_id' => $this->loja,
        'itens' => [['variation_id' => ($this->v)(1), 'quantidade' => 1, 'preco_unitario' => 80]]])->assertOk()->json('remessa.id');
    $this->get("/vendas/condicionais/{$cs}/acerto")->assertNotFound();

    $this->regras->definir($this->vizinha, 'condicional', true);
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'sell.delete'], $this->seededSupportClientTenant()));
    foreach (["/vendas/condicionais/{$id}/acerto", "/vendas/condicionais/{$id}/comprovante"] as $url) {
        $this->get($url)->assertNotFound();
    }
    $this->postJson("/vendas/condicionais/{$id}/cancelar")->assertNotFound();
    ($this->acertar)($id, [0 => [2, 0]])->assertNotFound();
    expect(($this->tela)("/vendas/condicionais?estado=todas&ver={$id}")->json('props.remessas.data'))->toBe([])
        ->and(($this->saldo)(0))->toBe(3.0);
});

it('UC-VLOJ-112 · o ajuste e a venda da condicional não se excluem por fora, e a mensagem fala em condicional; cancelar devolve tudo', function () {
    $id = (int) ($this->sair)([0 => 3])->json('remessa.id');
    $ajuste = (int) DB::table('consignacao_remessas')->where('id', $id)->value('stock_adjustment_id');
    $trava = app(App\Domain\Devolucao\Services\TravaDaConsignacao::class);
    expect($trava->doAjuste($this->biz, $ajuste))->toContain('da condicional CD-')->toContain('Vendas › Condicionais')->not->toContain('onsigna');
    $this->deleteJson("/stock-adjustments/{$ajuste}");
    expect(DB::table('transactions')->where('id', $ajuste)->exists())->toBeTrue()->and(($this->saldo)(0))->toBe(2.0);

    $acerto = ($this->acertar)($id, [0 => [1, 1]])->assertOk();
    expect($trava->daVenda($this->biz, (int) $acerto->json('ocorrencia.venda_id')))->toContain('acerto de condicional')->toContain('Vendas › Condicionais');
    $this->postJson("/vendas/condicionais/{$id}/cancelar")->assertStatus(422)
        ->assertJsonPath('mensagem', 'A condicional tem acerto. Cancele os acertos antes de cancelar a condicional.');
    $this->postJson("/vendas/condicionais/acertos/{$acerto->json('ocorrencia.id')}/cancelar", ['motivo' => 'erro'])->assertOk();
    expect(($this->saldo)(0))->toBe(2.0)->and(($this->vendas)())->toBe([0, 0.0]);
    $this->postJson("/vendas/condicionais/{$id}/cancelar")->assertOk();
    expect(($this->saldo)(0))->toBe(5.0);
});

it('UC-VLOJ-113 · a condicional sai com o preço da promoção e não é atalho para passar do desconto da vendedora', function () {
    $this->regras->definir($this->biz, 'promocao_no_caixa', true);
    $this->regras->definir($this->biz, 'desconto_do_item_no_limite', true);
    DB::table('users')->where('id', $this->vendedora->id)->update(['max_sales_discount_percent' => 10]);
    CaixaDaLoja::entrar($this, $this->vendedora->fresh());
    CaixaDaLoja::promocao($this->biz, $this->loja, 'percentage', 25, [], [($this->v)(0)]);
    $nome = (string) DB::table('products')->where('id', $this->peca->productId)->value('name');
    $precos = array_column($this->getJson("/vendas/condicionais/produtos?local={$this->loja}&q=".urlencode($nome))->assertOk()->json('produtos'), 'preco', 'variation_id');
    // P com 25%: 60,00. M sem promoção: 80,00.
    expect([(float) $precos[($this->v)(0)], (float) $precos[($this->v)(1)]])->toBe([60.0, 80.0]);

    $com = fn (int $i, float $preco) => ($this->sair)([], ['itens' => [['variation_id' => ($this->v)($i), 'quantidade' => 1, 'preco_unitario' => $preco]]]);
    $com(0, 60)->assertOk();   // preço da promoção não é desconto dela
    $com(1, 72)->assertOk();   // 10% exatos
    expect((string) $com(1, 40)->assertStatus(422)->json('mensagem'))->toContain('Desconto acima do seu limite de 10%');
    expect((string) $com(0, 40)->assertStatus(422)->json('mensagem'))->toContain('Desconto acima do seu limite de 10%');
    expect([($this->saldo)(0), ($this->saldo)(1)])->toBe([4.0, 4.0]);
});

it('UC-VLOJ-114 · o que ficou vendido a prazo passa pela mesma porta de crédito; à vista passa sempre', function () {
    $id = (int) ($this->sair)([0 => 3])->json('remessa.id');
    // O limite caiu depois da saída: 3 × 80 = 240,00 não cabe em 200,00.
    DB::table('contacts')->where('id', $this->cliente)->update(['credit_limit' => 200]);
    $prazo = ['forma' => 'prazo', 'vencimento' => now()->addDays(30)->toDateString()];
    expect((string) ($this->acertar)($id, [0 => [3, 0]], $prazo)->assertStatus(422)->json('mensagem'))->toContain('Venda a prazo recusada: passa do limite');
    expect(($this->vendas)())->toBe([0, 0.0])->and(($this->saldo)(0))->toBe(2.0);
    // Devolve uma e fica com duas: 160,00 cabe.
    ($this->acertar)($id, [0 => [2, 1]], $prazo)->assertOk()->assertJsonPath('ocorrencia.estado', 'financeiro_pendente');
    expect(($this->vendas)())->toBe([1, 160.0]);

    $outra = CaixaDaLoja::cliente($this->biz);
    $id = (int) ($this->sair)([0 => 1], ['contact_id' => $outra])->json('remessa.id');
    DB::table('contacts')->where('id', $outra)->update(['credit_limit' => 1]);
    ($this->acertar)($id, [0 => [1, 0]])->assertOk();
});
