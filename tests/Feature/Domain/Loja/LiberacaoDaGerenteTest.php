<?php

declare(strict_types=1);
// Cobre UC-VLOJ-235 e UC-VLOJ-236 (a gerente libera, com a senha dela, a venda acima do limite de desconto).

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;

/**
 * Peça de 80,00, vendedora com teto de 10%, gerente com teto de 30%.
 *   25% no item: 80 → 60,00. Passa dos 10% dela e cabe nos 30% da gerente.
 *   40% no item: 80 → 48,00. Passa dos dois.
 */
uses(DatabaseTransactions::class);

const LIB_SENHA = 'Segredo-da-gerente-7391';

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    CaixaDaLoja::semRede();
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->loja = EstoqueFixture::locationId($this->biz, '-VLOJ-A');
    $papel = [...CaixaDaLoja::VENDEDORA, 'edit_product_discount_from_sale_screen'];
    $this->vendedora = $this->usuarioComPermissoes($papel, $empresa);
    $this->vendedora->forceFill(['max_sales_discount_percent' => 10])->save();
    $this->pessoa = function (array $permissoes, ?float $teto, $negocio = null) use ($empresa) {
        $u = $this->usuarioComPermissoes($permissoes, $negocio ?? $empresa);
        $u->forceFill(['max_sales_discount_percent' => $teto, 'password' => Hash::make(LIB_SENHA), 'username' => 'ger'.uniqid(), 'first_name' => 'Gerente', 'last_name' => 'Teste', 'status' => 'active', 'allow_login' => 1])->save();

        return $u;
    };
    $this->papel = $papel;
    $this->gerente = ($this->pessoa)($papel, 30.0);
    $this->cliente = CaixaDaLoja::cliente($this->biz);
    $this->peca = CaixaDaLoja::peca($this->biz, ['P', 'M'], 80.0, [$this->loja => 20.0]);
    $this->regras = app(RegrasDaLoja::class);
    $this->regras->definir($this->biz, 'desconto_do_item_no_limite', true);
    CaixaDaLoja::entrar($this, $this->vendedora);
    RateLimiter::clear('liberacao-desconto:v:'.$this->vendedora->id);
    $this->pedido = fn (): string => (string) session('errors')?->first('precisa_da_gerente');
    // O aviso fica na tela depois da resposta: guarda o pedido como ela guarda.
    $this->naTela = '';
    $this->vender = function (float $pct, float $total, int $i = 0): int {
        $venda = CaixaDaLoja::vender($this, $this->loja, $this->cliente, [CaixaDaLoja::linha($this->peca, $i, 1, 80, $pct, 'percentage')], $total, ['cash' => $total]);
        $this->naTela = ($this->pedido)();

        return $venda;
    };
    $this->liberar = fn ($quem, string $senha = LIB_SENHA, ?string $pedido = null) => $this->postJson('/sells/liberar-desconto',
        ['pedido' => $pedido ?? $this->naTela, 'username' => is_string($quem) ? $quem : $quem->username, 'password' => $senha]);
});

it('UC-VLOJ-235 · a gerente libera só aquela venda, uma vez, e fica registrado quem liberou', function () {
    expect(($this->vender)(25, 60))->toBe(0)->and(CaixaDaLoja::recusa())->toContain('limite de 10%')->and(($this->pedido)())->not->toBe('');
    ($this->liberar)($this->gerente)->assertOk()->assertExactJson(['gerente' => 'Gerente Teste']);

    // Liberou 25% na P. Com 26%, ou na M, é outra venda.
    expect(($this->vender)(26, 59.20))->toBe(0)->and(($this->vender)(25, 60, 1))->toBe(0);
    $venda = ($this->vender)(25, 60);
    expect($venda)->toBeGreaterThan(0, CaixaDaLoja::recusa());
    $r = DB::table('loja_liberacoes_de_desconto')->where('transaction_id', $venda)->first();
    expect([(int) $r->business_id, (int) $r->user_id, (int) $r->gerente_id, (float) $r->limite])->toBe([$this->biz, (int) $this->vendedora->id, (int) $this->gerente->id, 10.0]);
    // Valor à mão: 80 − 25% = 60. Segundo caminho: pagamento = total; estoque 20 − 1 = 19.
    expect((float) DB::table('transactions')->where('id', $venda)->value('final_total'))->toBe(60.0)
        ->and((float) DB::table('transaction_payments')->where('transaction_id', $venda)->sum('amount'))->toBe(60.0)
        ->and(EstoqueFixture::currentStock($this->peca, 0, $this->loja))->toBe(19.0);
    expect(DB::table('activity_log')->where('subject_id', $venda)->where('subject_type', App\Transaction::class)->pluck('description')->all())->toContain('Desconto liberado por Gerente Teste');
    // Quem está no caixa continua sendo a vendedora.
    expect((int) auth()->id())->toBe((int) $this->vendedora->id)->and((int) DB::table('transactions')->where('id', $venda)->value('created_by'))->toBe((int) $this->vendedora->id);

    // A mesma venda de novo pede de novo.
    expect(($this->vender)(25, 60))->toBe(0);
    // E a liberação vence em 10 minutos.
    ($this->liberar)($this->gerente)->assertOk();
    $this->travel(11)->minutes();
    expect(($this->vender)(25, 60))->toBe(0);
});

it('UC-VLOJ-236 · quem não pode liberar, tentativas limitadas, senha fora do log e chave desligada', function () {
    $log = [];
    Event::listen(MessageLogged::class, function (MessageLogged $m) use (&$log) {
        $log[] = $m->message.' '.json_encode($m->context, JSON_PARTIAL_OUTPUT_ON_ERROR);
    });
    expect(($this->vender)(40, 48))->toBe(0);
    ($this->liberar)($this->gerente)->assertUnprocessable()->assertJsonPath('message', 'O desconto passa também do limite de quem está liberando.');
    ($this->liberar)($this->gerente, LIB_SENHA, 'outro-pedido')->assertUnprocessable()->assertJsonPath('message', 'Este pedido venceu. Salve a venda de novo para pedir a liberação.');

    expect(($this->vender)(25, 60))->toBe(0);
    $naoConfere = 'Usuário ou senha não conferem.';
    $naoVende = ($this->pessoa)(['product.view'], null);
    ($this->liberar)($naoVende)->assertUnprocessable()->assertJsonPath('message', 'Esta pessoa não vende nesta loja, então não pode liberar.');
    // Da empresa vizinha, sem acesso e senha errada: a mesma resposta.
    $vizinha = ($this->pessoa)($this->papel, null, $this->seededSupportClientTenant());
    ($this->liberar)($vizinha)->assertUnprocessable()->assertJsonPath('message', $naoConfere);
    $saiu = ($this->pessoa)($this->papel, null);
    $saiu->forceFill(['allow_login' => 0])->save();
    ($this->liberar)($saiu)->assertUnprocessable()->assertJsonPath('message', $naoConfere);
    foreach ([1, 2, 3] as $ignorado) {
        ($this->liberar)($this->gerente, 'Errada-de-proposito-55')->assertUnprocessable()->assertJsonPath('message', $naoConfere);
    }
    // Cinco erros desta vendedora: nem a senha certa entra agora.
    expect((string) ($this->liberar)($this->gerente)->assertUnprocessable()->json('message'))->toContain('Muitas tentativas');
    expect(DB::table('loja_liberacoes_de_desconto')->where('user_id', $this->vendedora->id)->count())->toBe(0);
    $this->travel(11)->minutes();
    expect(($this->vender)(25, 60))->toBe(0);
    ($this->liberar)($this->gerente)->assertOk();

    // Nem a senha certa nem a errada em log, sessão ou banco.
    $rastro = implode("\n", $log).json_encode(session()->all(), JSON_PARTIAL_OUTPUT_ON_ERROR)
        .json_encode(DB::table('activity_log')->orderByDesc('id')->limit(50)->get()).json_encode(DB::table('loja_liberacoes_de_desconto')->get());
    expect($log)->not->toBe([])->and($rastro)->toContain('venda.liberacao.recusada')->not->toContain(LIB_SENHA)->not->toContain('Errada-de-proposito-55');

    // Total adulterado não é limite de desconto: não oferece liberação.
    expect(($this->vender)(25, 20))->toBe(0)->and(($this->pedido)())->toBe('');
    $this->regras->definir($this->biz, 'desconto_do_item_no_limite', false);
    expect(CaixaDaLoja::vender($this, $this->loja, $this->cliente, [CaixaDaLoja::linha($this->peca, 0, 1, 80)], 60, ['cash' => 60], ['discount_amount' => 25]))->toBe(0)
        ->and(CaixaDaLoja::recusa())->toContain('limite de 10%')->and(($this->pedido)())->toBe('');
    ($this->liberar)($this->gerente, LIB_SENHA, 'x')->assertNotFound();
});
