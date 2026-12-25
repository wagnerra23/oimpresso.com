<?php

declare(strict_types=1);
// Cobre UC-VLOJ-680 a UC-VLOJ-687 (o cliente passa as próprias peças num terminal da loja).

use App\Services\Loja\MenuDaLoja;
use App\Services\Loja\PedidoDoTerminal;
use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Spatie\Permission\Models\Permission;
use Tests\Support\BancoDePix;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;

/**
 * CONTA À MÃO: camiseta a 80,00 com promoção de 10% = 72,00; calça a 150,00 sem promoção; sacola de papel a 1,50.
 *   2 camisetas + 1 calça + 2 sacolas = 144,00 + 150,00 + 3,00 = 297,00.
 *   fechou no terminal: camiseta 5 → 3, calça 5 → 4, nenhuma venda; pagou: uma venda de 297,00, saldo igual; largou: 5 e 5.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    CaixaDaLoja::semRede();
    Cache::flush();
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->vizinha = (int) $this->seededSupportClientTenant()->id;
    DB::table('business')->whereIn('id', [$this->biz, $this->vizinha])->update(['pos_settings' => json_encode(['allow_overselling' => 0]), 'common_settings' => null]);
    $this->regras = app(RegrasDaLoja::class);
    $this->regras->definir($this->biz, 'autoatendimento', true);
    $this->regras->definir($this->biz, 'promocao_no_caixa', true);
    $this->loja = EstoqueFixture::locationId($this->biz, '-AUTO-A');
    $this->gerente = $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'business_settings.access'], $empresa);
    // A loja da pessoa é permissão dela, e não do papel (User::permitted_locations).
    $this->daLoja = function (int $loja) use ($empresa) {
        Permission::findOrCreate('location.'.$loja, 'web');
        $u = $this->usuarioComPermissoes(['sell.create'], $empresa);
        $u->givePermissionTo('location.'.$loja);

        return $u->fresh();
    };
    $this->atendente = ($this->daLoja)($this->loja);
    $this->camiseta = CaixaDaLoja::peca($this->biz, ['P', 'M'], 80.0, [$this->loja => 5.0]);
    $this->calca = CaixaDaLoja::peca($this->biz, ['38'], 150.0, [$this->loja => 5.0]);
    $this->sacola = CaixaDaLoja::peca($this->biz, ['Único'], 1.5, [$this->loja => 100.0]);
    CaixaDaLoja::promocao($this->biz, $this->loja, 'percentage', 10, [], [$this->camiseta->variations[0]['variation_id']]);
    $this->consumidor = (int) (DB::table('contacts')->where('business_id', $this->biz)->where('is_default', 1)->value('id')
        ?? DB::table('contacts')->insertGetId(['business_id' => $this->biz, 'type' => 'customer', 'name' => 'Consumidor final', 'mobile' => '0', 'is_default' => 1, 'contact_id' => 'CF-'.uniqid(), 'created_by' => $this->gerente->id, 'created_at' => now(), 'updated_at' => now()]));
    $this->sku = fn (object $p, int $i = 0) => (string) DB::table('variations')->where('id', $p->variations[$i]['variation_id'])->value('sub_sku');
    $this->saldo = fn (object $p, int $i = 0) => EstoqueFixture::currentStock($p, $i, $this->loja);
    $this->vendas = fn () => DB::table('transactions')->where('business_id', $this->biz)->where('type', 'sell')->where('location_id', $this->loja)->count();
    // O aparelho: ninguém entrou nele, só o cookie que o código da gerente gravou.
    $this->comoLoja = fn (object $quem) => CaixaDaLoja::entrar($this, $quem);
    $this->terminal = function (array $mais = []) {
        ($this->comoLoja)($this->gerente);
        $r = $this->postJson('/loja/autoatendimento/painel/terminais', $mais + ['nome' => 'Terminal 1', 'location_id' => $this->loja, 'conferir_a_cada' => 0, 'minutos' => 20,
            'sacola_variation_id' => $this->sacola->variations[0]['variation_id']])->assertOk();
        ($this->comoTerminal)(null);
        $c = $this->postJson('/loja/autoatendimento/ativar', ['codigo' => strtolower($r->json('codigo'))])->assertOk()->getCookie('loja_terminal');
        $this->cookie = $c->getValue();
        $this->terminalId = (int) $r->json('id');

        return $c;
    };
    $this->comoTerminal = function (?string $cookie) {
        auth()->logout();
        session()->flush();
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();

        return $cookie === null ? $this : $this->withCookie('loja_terminal', $cookie)->withCredentials();
    };
    $this->no = fn (string $rota, array $corpo = []) => ($this->comoTerminal)($this->cookie)->postJson("/loja/autoatendimento/{$rota}", $corpo);
    $this->ler = fn (string $sku) => ($this->no)('ler', ['codigo' => $sku]);
    $this->painel = function (object $quem, string $q = '') {
        ($this->comoLoja)($quem);

        return $this->get('/loja/autoatendimento/painel'.$q)->assertOk()->viewData('page')['props'];
    };
    $this->naLoja = function (string $rota, array $corpo = [], ?object $quem = null) {
        ($this->comoLoja)($quem ?? $this->atendente);

        return $this->postJson("/loja/autoatendimento/painel/{$rota}", $corpo);
    };
    $this->comprar = function (array $mais = []) {
        ($this->ler)(($this->sku)($this->camiseta))->assertOk();
        ($this->ler)(($this->sku)($this->camiseta))->assertOk();
        ($this->ler)(($this->sku)($this->calca))->assertOk();

        return ($this->no)('fechar', $mais + ['total' => 297, 'sacolas' => 2]);
    };
    $this->pedidoId = fn () => (int) DB::table('loja_auto_pedidos')->where('terminal_id', $this->terminalId)->max('id');
});

it('UC-VLOJ-680 · a gerente liga o terminal com um código que vale uma vez; desligada, nada existe; revogado, para na hora', function () {
    $c = ($this->terminal)();
    expect($c->isHttpOnly())->toBeTrue()->and($c->getPath())->toBe('/loja/autoatendimento')->and($c->getSameSite())->toBe('strict')
        // No banco fica só o resumo do segredo.
        ->and((string) DB::table('loja_terminais')->where('id', $this->terminalId)->value('token_hash'))->toHaveLength(64)->not->toContain(explode('|', $this->cookie)[1]);
    $tela = ($this->comoTerminal)($this->cookie)->get('/loja/autoatendimento')->assertOk()->viewData('page');
    expect($tela['component'])->toBe('Loja/Autoatendimento/Index')->and($tela['props']['terminal']['nome'])->toBe('Terminal 1')->and($tela['props']['auth']['user'])->toBeNull()
        ->and((array) $tela['props']['shell']['menu'])->toBe([]);
    // O aparelho não entra em mais nada do sistema.
    foreach (['/loja/autoatendimento/painel', '/loja/pedidos', '/sells', '/home'] as $rota) {
        ($this->comoTerminal)($this->cookie)->get($rota)->assertRedirect('/login');
    }

    // Código usado, código inventado e segredo trocado não ligam ninguém.
    ($this->comoLoja)($this->gerente);
    $codigo = $this->postJson("/loja/autoatendimento/painel/terminais/{$this->terminalId}/codigo")->assertOk()->json('codigo');
    ($this->comoTerminal)(null)->postJson('/loja/autoatendimento/ativar', ['codigo' => 'AAAAAAAA'])->assertStatus(422);
    $this->postJson('/loja/autoatendimento/ativar', ['codigo' => $codigo])->assertOk();
    $this->postJson('/loja/autoatendimento/ativar', ['codigo' => $codigo])->assertStatus(422)->assertJsonPath('message', 'Código errado ou vencido. Peça outro à gerente.');
    ($this->ler)('X')->assertStatus(401); // religou em outro aparelho: o de antes parou
    ($this->terminal)();
    ($this->comoTerminal)($this->terminalId.'|outro')->postJson('/loja/autoatendimento/ler', ['codigo' => 'X'])->assertStatus(401);
    ($this->ler)(($this->sku)($this->calca))->assertOk();

    // Vendedora sem a permissão não liga terminal; só a gerente.
    ($this->naLoja)('terminais', ['nome' => 'X', 'location_id' => $this->loja, 'conferir_a_cada' => 0, 'minutos' => 20])->assertForbidden();
    ($this->naLoja)("terminais/{$this->terminalId}/revogar", [], $this->gerente)->assertOk();
    ($this->ler)(($this->sku)($this->calca))->assertStatus(401)->assertJsonPath('desligado', true);
    expect(($this->comoTerminal)($this->cookie)->get('/loja/autoatendimento')->viewData('page')['props']['terminal'])->toBeNull();

    // Desligada: painel 404, item de menu some e o terminal ligado para.
    ($this->terminal)();
    expect(array_column(app(MenuDaLoja::class)->itens($this->gerente), 'url'))->toContain('/loja/autoatendimento/painel');
    $this->regras->definir($this->biz, 'autoatendimento', false);
    ($this->ler)('X')->assertStatus(401);
    ($this->comoLoja)($this->gerente);
    $this->get('/loja/autoatendimento/painel')->assertNotFound();
    $this->postJson('/loja/autoatendimento/painel/terminais', [])->assertNotFound();
    expect(array_column(app(MenuDaLoja::class)->itens($this->gerente), 'url'))->not->toContain('/loja/autoatendimento/painel');
});

it('UC-VLOJ-681 · lê a peça com o preço do caixa, promoção e leve e pague; peça desconhecida ou sem saldo chama a atendente', function () {
    ($this->terminal)();
    ($this->ler)(($this->sku)($this->camiseta))->assertOk();
    $r = ($this->ler)(($this->sku)($this->camiseta))->assertOk()->json();
    expect($r['total'])->toBe(144.0)->and($r['itens'][0])->toMatchArray(['quantidade' => 2, 'preco' => 72.0, 'cheio' => 80.0, 'total' => 144.0])->and($r['itens'][0]['nome'])->toEndWith(' P')
        ->and($r['sacola'])->toMatchArray(['preco' => 1.5]);
    ($this->ler)('NAO-EXISTE')->assertStatus(422)->assertJsonPath('message', 'Não achei esta peça. Chame a atendente.');
    // Só há 5 da P: a sexta não entra.
    foreach (range(3, 5) as $n) {
        ($this->ler)(($this->sku)($this->camiseta))->assertOk();
    }
    ($this->ler)(($this->sku)($this->camiseta))->assertStatus(422);
    // Nada sai do estoque nem vira venda enquanto o cliente passa as peças.
    expect([($this->saldo)($this->camiseta), ($this->vendas)()])->toBe([5.0, 0]);
    // Recomeçar limpa a tela para o próximo; o leve 3 pague 2 da loja vale aqui: 3 × 150 = 450, paga 300.
    ($this->no)('recomecar')->assertOk()->assertJson(['situacao' => 'vazio', 'itens' => []]);
    $this->regras->definir($this->biz, 'leve_pague', true);
    $campanha = (int) DB::table('leve_pague_campanhas')->insertGetId(['business_id' => $this->biz, 'nome' => 'Leve 3', 'leva' => 3, 'paga' => 2, 'inicio' => now()->subDay(), 'fim' => now()->addDay(), 'location_id' => $this->loja, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('leve_pague_alvos')->insert(['campanha_id' => $campanha, 'tipo' => 'peca', 'alvo_id' => $this->calca->productId]);
    foreach (range(1, 3) as $n) {
        $r = ($this->ler)(($this->sku)($this->calca))->assertOk()->json();
    }
    expect($r['total'])->toBe(300.0);
});

it('UC-VLOJ-682 · tirar peça só com a atendente, da tela dela, e fica escrito quem deixou', function () {
    ($this->terminal)();
    ($this->ler)(($this->sku)($this->camiseta))->assertOk();
    ($this->ler)(($this->sku)($this->calca))->assertOk();
    $v = $this->calca->variations[0]['variation_id'];
    $r = ($this->no)('tirar', ['variation_id' => $v])->assertOk()->json();
    expect($r['total'])->toBe(222.0)->and(array_column($r['itens'], 'tirar'))->toBe([false, true]);
    ($this->no)('fechar', ['total' => 222])->assertStatus(422);
    $pede = ($this->painel)($this->atendente)['agora']['retiradas'];
    expect($pede)->toHaveCount(1)->and($pede[0]['peca'])->toEndWith(' 38')->and($pede[0]['onde'])->toStartWith('Terminal 1');
    ($this->naLoja)("retiradas/{$pede[0]['id']}", ['libera' => false])->assertOk();
    ($this->no)('tirar', ['variation_id' => $v])->assertOk();
    ($this->naLoja)("retiradas/{$pede[0]['id']}", ['libera' => true])->assertOk();
    ($this->naLoja)("retiradas/{$pede[0]['id']}", ['libera' => true])->assertStatus(404); // já saiu
    $r = ($this->comoTerminal)($this->cookie)->getJson('/loja/autoatendimento/estado')->assertOk()->json();
    expect($r['total'])->toBe(72.0)->and($r['itens'])->toHaveCount(1);
    $feita = json_decode((string) DB::table('loja_auto_pedidos')->where('id', ($this->pedidoId)())->value('retiradas'), true);
    expect($feita)->toHaveCount(1)->and($feita[0]['user_id'])->toBe((int) $this->atendente->id);
    // Chamar a atendente aparece no painel, e ela marca que viu.
    ($this->no)('chamar', ['chamar' => true])->assertOk()->assertJsonPath('chamou', true);
    expect(($this->painel)($this->atendente)['agora']['chamadas'][0]['id'])->toBe($this->terminalId);
    ($this->naLoja)("terminais/{$this->terminalId}/atender")->assertOk();
    expect(($this->painel)($this->atendente)['agora']['chamadas'])->toBe([]);
});

it('UC-VLOJ-683 · fecha com sacola e CPF: guarda as peças e gera o código; o CPF não volta em tela nenhuma', function () {
    ($this->terminal)();
    $cpf = '529.982.247-25'; // pii-allowlist (documento fictício)
    $dono = CaixaDaLoja::cliente($this->biz);
    DB::table('contacts')->where('id', $dono)->update(['name' => 'Fulana Escondida', 'cpf_cnpj' => $cpf]);
    ($this->comprar)(['cpf' => '111.111.111-11'])->assertStatus(422)->assertJsonPath('message', 'Este CPF não confere. Digite de novo, ou siga sem CPF.'); // pii-allowlist
    ($this->no)('fechar', ['total' => 296.99, 'sacolas' => 2])->assertStatus(422); // preço que a tela viu não é o de agora
    $r = ($this->no)('fechar', ['total' => 297, 'sacolas' => 2, 'cpf' => $cpf])->assertOk()->json();
    expect($r['situacao'])->toBe('aguardando')->and($r['total'])->toBe(297.0)->and($r['codigo'])->toMatch('/^[A-Z2-9]{5}$/')->and($r['conferir'])->toBeFalse()
        ->and([($this->saldo)($this->camiseta), ($this->saldo)($this->calca), ($this->saldo)($this->sacola), ($this->vendas)()])->toBe([3.0, 4.0, 98.0, 0]);
    // Segundo toque no botão: o mesmo pedido.
    expect(($this->no)('fechar', ['total' => 297, 'sacolas' => 2])->assertOk()->json('codigo'))->toBe($r['codigo'])->and(($this->saldo)($this->camiseta))->toBe(3.0);
    $tudo = json_encode([$r, ($this->comoTerminal)($this->cookie)->getJson('/loja/autoatendimento/estado')->json(), $p = ($this->painel)($this->atendente, '?codigo='.PedidoDoTerminal::PREFIXO.strtolower($r['codigo']))]);
    expect($tudo)->not->toContain('Fulana')->not->toContain('52998224725')->not->toContain('529.982')
        ->and($p['aberto'])->toMatchArray(['total' => 297.0, 'com_cpf' => true, 'situacao' => 'aguardando'])->and(array_sum(array_column($p['aberto']['itens'], 'total')))->toBe(297.0);
    // Próximo cliente: a tela não mostra nada do anterior, e o pedido segue no caixa.
    ($this->no)('recomecar')->assertOk()->assertExactJson(['chamou' => false, 'sacola' => $r['sacola'], 'situacao' => 'vazio', 'itens' => [], 'total' => 0.0, 'pecas' => 0]);
    ($this->naLoja)('pedidos/'.($this->pedidoId)().'/receber', ['forma' => 'dinheiro'])->assertOk();
    $v = DB::table('transactions')->where('id', DB::table('loja_auto_pedidos')->where('id', ($this->pedidoId)())->value('venda_id'))->first();
    expect($v->cpf_nota)->toBe('52998224725')->and((int) $v->contact_id)->toBe($dono)->and(DB::table('loja_auto_pedidos')->where('id', ($this->pedidoId)())->value('cpf'))->toBeNull(); // pii-allowlist
});

it('UC-VLOJ-684 · o caixa lê o código e recebe: uma venda só, com o total que o cliente viu', function () {
    ($this->terminal)();
    $codigo = ($this->comprar)()->assertOk()->json('codigo');
    $id = ($this->pedidoId)();
    $venda = ($this->naLoja)("pedidos/{$id}/receber", ['forma' => 'cartao'])->assertOk()->json('venda_id');
    expect(($this->naLoja)("pedidos/{$id}/receber", ['forma' => 'cartao'])->assertOk()->json('venda_id'))->toBe($venda)->and(($this->vendas)())->toBe(1);
    $v = DB::table('transactions')->where('id', $venda)->first();
    // Segundo caminho: a soma das linhas da venda é o total, o saldo é o de partida menos o vendido e o recebido cobre tudo.
    expect((float) $v->final_total)->toBe(297.0)->and($v->payment_status)->toBe('paid')->and((int) $v->contact_id)->toBe($this->consumidor)
        ->and(round((float) DB::table('transaction_sell_lines')->where('transaction_id', $venda)->sum(DB::raw('quantity * unit_price_inc_tax')), 2))->toBe(297.0)
        ->and(DB::table('transaction_payments')->where('transaction_id', $venda)->pluck('amount', 'method')->map(fn ($x) => (float) $x)->all())->toBe(['card' => 297.0])
        ->and([($this->saldo)($this->camiseta), ($this->saldo)($this->calca)])->toBe([3.0, 4.0]);
    expect(($this->painel)($this->atendente)['hoje'])->toMatchArray(['pagos' => 1, 'valor' => 297.0]);
    ($this->naLoja)("pedidos/{$id}/cancelar", ['motivo' => 'engano'])->assertStatus(422);
    // A tela de Reservas não mexe no pedido do terminal (lá não há conferência nem Pix do banco).
    ($this->no)('recomecar');
    ($this->comprar)()->assertOk();
    $this->regras->definir($this->biz, 'reserva_com_sinal', true);
    $remessa = DB::table('loja_auto_pedidos')->where('id', ($this->pedidoId)())->value('remessa_id');
    ($this->comoLoja)($this->gerente);
    $this->postJson("/loja/pedidos/{$remessa}/concluir", ['forma' => 'dinheiro'])->assertNotFound();
    expect($this->get('/loja/pedidos')->assertOk()->viewData('page')['props']['pedidos'])->toBe([]);
    // Com pedido esperando, a chave não desliga.
    $this->postJson('/loja/regras', ['regra' => 'autoatendimento', 'ligar' => false])->assertStatus(422);
});

it('UC-VLOJ-685 · com o Pix confirmado no caixa, o terminal mostra o QR e conclui sozinho quando o banco confirma', function () {
    $this->regras->definir($this->biz, 'pix_confirmado_no_caixa', true);
    DB::table('business')->where('id', $this->biz)->update(['sales_cmsn_agnt' => 'logged_in_user']);
    BancoDePix::ligar($this->biz, (int) $this->gerente->id);
    ($this->terminal)();
    ($this->comprar)()->assertOk();
    $qr = ($this->no)('pix')->assertOk()->json('copia_cola');
    expect($qr)->toContain('SIMULADO-29700')->and(($this->no)('pix')->assertOk()->json('copia_cola'))->toBe($qr)
        ->and(DB::table('loja_pix_no_caixa')->where('business_id', $this->biz)->where('location_id', $this->loja)->count())->toBe(1);
    $estado = fn () => ($this->comoTerminal)($this->cookie)->getJson('/loja/autoatendimento/estado')->assertOk()->json('situacao');
    expect($estado())->toBe('aguardando')->and(($this->vendas)())->toBe(0);
    // No caixa, Pix também espera o banco.
    ($this->naLoja)('pedidos/'.($this->pedidoId)().'/receber', ['forma' => 'pix'])->assertStatus(422);
    BancoDePix::avisar($this->biz, (int) DB::table('loja_pix_no_caixa')->where('business_id', $this->biz)->where('location_id', $this->loja)->value('cobranca_id'));
    expect($estado())->toBe('pago')->and($estado())->toBe('pago')->and(($this->vendas)())->toBe(1);
    $v = DB::table('transactions')->where('id', DB::table('loja_auto_pedidos')->where('id', ($this->pedidoId)())->value('venda_id'))->first();
    // Ninguém vendeu nem estava no caixa: sem comissão, e o Pix fica preso a esta venda.
    expect((float) $v->final_total)->toBe(297.0)->and($v->payment_status)->toBe('paid')->and($v->commission_agent)->toBeNull()
        ->and((int) DB::table('loja_pix_no_caixa')->where('business_id', $this->biz)->where('location_id', $this->loja)->value('transaction_id'))->toBe((int) $v->id);
});

it('UC-VLOJ-686 · largou sem pagar: no prazo as peças voltam sozinhas; Pix pago no último minuto vira venda', function () {
    $this->regras->definir($this->biz, 'pix_confirmado_no_caixa', true);
    BancoDePix::ligar($this->biz, (int) $this->gerente->id);
    ($this->terminal)(['minutos' => 10]);
    ($this->comprar)()->assertOk();
    $id = ($this->pedidoId)();
    $this->artisan('loja:soltar-autoatendimento', ['--business' => $this->biz])->assertSuccessful();
    expect(($this->saldo)($this->camiseta))->toBe(3.0); // ainda no prazo
    ($this->no)('pix')->assertOk();
    $this->travel(11)->minutes();
    $this->artisan('loja:soltar-autoatendimento', ['--business' => $this->biz])->assertSuccessful();
    expect([($this->saldo)($this->camiseta), ($this->saldo)($this->calca), ($this->saldo)($this->sacola), ($this->vendas)()])->toBe([5.0, 5.0, 100.0, 0])
        ->and(DB::table('loja_auto_pedidos')->where('id', $id)->value('situacao'))->toBe('expirado')->and(DB::table('cobrancas')->where('business_id', $this->biz)->orderByDesc('id')->value('status'))->toBe('cancelada');
    ($this->naLoja)("pedidos/{$id}/receber", ['forma' => 'dinheiro'])->assertStatus(422)->assertJsonPath('message', 'O prazo deste pedido acabou e as peças voltaram a vender. Passe de novo.');

    ($this->no)('recomecar');
    ($this->comprar)()->assertOk();
    ($this->no)('pix')->assertOk();
    BancoDePix::avisar($this->biz, (int) DB::table('loja_pix_no_caixa')->where('business_id', $this->biz)->orderByDesc('id')->value('cobranca_id'));
    $this->travel(11)->minutes();
    $this->artisan('loja:soltar-autoatendimento', ['--business' => $this->biz])->assertSuccessful();
    expect(DB::table('loja_auto_pedidos')->where('id', ($this->pedidoId)())->value('situacao'))->toBe('pago')->and(($this->vendas)())->toBe(1);
});

it('UC-VLOJ-687 · um em cada 3 pedidos é sorteado: só paga depois da conferência; diferente cancela e solta', function () {
    ($this->terminal)(['conferir_a_cada' => 3]);
    $sorteados = [];
    foreach (range(1, 6) as $n) {
        ($this->ler)(($this->sku)($this->calca))->assertOk();
        $sorteados[] = ($this->no)('fechar', ['total' => 150])->assertOk()->json('conferir');
        $id = ($this->pedidoId)();
        if (end($sorteados)) {
            ($this->naLoja)("pedidos/{$id}/receber", ['forma' => 'dinheiro'])->assertStatus(422);
            ($this->naLoja)("pedidos/{$id}/conferir", ['certo' => false])->assertStatus(422); // diferente pede o motivo
            if ($n <= 3) {
                ($this->naLoja)("pedidos/{$id}/conferir", ['certo' => true])->assertOk();
                ($this->naLoja)("pedidos/{$id}/receber", ['forma' => 'dinheiro'])->assertOk();
            } else {
                ($this->naLoja)("pedidos/{$id}/conferir", ['certo' => false, 'motivo' => 'Uma calça a mais na mão'])->assertOk();
                expect(DB::table('loja_auto_pedidos')->where('id', $id)->value('situacao'))->toBe('cancelado');
            }
        } else {
            ($this->naLoja)("pedidos/{$id}/cancelar", ['motivo' => 'desistiu'])->assertOk();
        }
        ($this->no)('recomecar');
    }
    // Um por bloco de 3, sempre; vendeu 1 calça das 5.
    expect(count(array_filter(array_slice($sorteados, 0, 3))))->toBe(1)->and(count(array_filter(array_slice($sorteados, 3))))->toBe(1)
        ->and(($this->saldo)($this->calca))->toBe(4.0)->and(($this->painel)($this->atendente)['hoje'])->toMatchArray(['pagos' => 1, 'conferidos' => 2, 'diferentes' => 1]);
});

it('UC-VLOJ-680 · [T0] terminal, pedido e painel são só da loja e da empresa de quem abre', function () {
    ($this->terminal)();
    ($this->comprar)()->assertOk();
    $id = ($this->pedidoId)();
    $outraLoja = ($this->daLoja)(EstoqueFixture::locationId($this->biz, '-AUTO-B'));
    expect(($this->painel)($outraLoja)['agora'])->toBe(['chamadas' => [], 'retiradas' => [], 'pedidos' => []]);
    ($this->naLoja)("pedidos/{$id}/receber", ['forma' => 'dinheiro'], $outraLoja)->assertNotFound();
    $this->regras->definir($this->vizinha, 'autoatendimento', true);
    $dela = $this->usuarioComPermissoes(['sell.create', 'business_settings.access', 'access_all_locations'], $this->seededSupportClientTenant());
    ($this->naLoja)("pedidos/{$id}/receber", ['forma' => 'dinheiro'], $dela)->assertNotFound();
    ($this->naLoja)("terminais/{$this->terminalId}/revogar", [], $dela)->assertNotFound();
    ($this->naLoja)('terminais', ['nome' => 'X', 'location_id' => $this->loja, 'conferir_a_cada' => 0, 'minutos' => 20], $dela)->assertStatus(422);
    // Peça só da vizinha não é achada no terminal daqui.
    $daVizinha = CaixaDaLoja::peca($this->vizinha, ['P'], 10.0, []);
    ($this->no)('recomecar');
    ($this->ler)((string) DB::table('variations')->where('id', $daVizinha->variations[0]['variation_id'])->value('sub_sku'))->assertStatus(422);
    // Alguém entrou no sistema neste aparelho: a sessão cai.
    CaixaDaLoja::entrar($this, $this->gerente);
    $this->withCookie('loja_terminal', $this->cookie)->get('/loja/autoatendimento')->assertOk();
    $this->assertGuest();
});
