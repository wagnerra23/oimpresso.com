<?php

declare(strict_types=1);
// Cobre UC-VLOJ-466 e UC-VLOJ-467 (o que combina com a peça e o tamanho da cliente).

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;
use Tests\Support\VendaDaLoja;

uses(DatabaseTransactions::class);

beforeEach(function () {
    CaixaDaLoja::semRede();
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->viz = (int) $this->seededSupportClientTenant()->id;
    $this->loja = EstoqueFixture::locationId($this->biz, '-ATE'.uniqid());
    $this->vendedora = $this->usuarioComPermissoes(['sell.create', 'customer.view', 'access_all_locations'], $empresa);
    $this->cat = fn (string $n) => (int) DB::table('categories')->insertGetId(['name' => $n, 'business_id' => $this->biz, 'parent_id' => 0, 'category_type' => 'product', 'created_by' => $this->vendedora->id, 'created_at' => now(), 'updated_at' => now()]);
    $this->peca = function (string $nome, array $grade, float $saldo, int $categoria, ?string $colecao = null): object {
        $p = CaixaDaLoja::peca($this->biz, $grade, 100, [$this->loja => $saldo], ['category_id' => $categoria, 'colecao' => $colecao]);
        DB::table('products')->where('id', $p->productId)->update(['name' => $nome]);

        return (object) ['id' => $p->productId, 'v' => array_combine($grade, array_column($p->variations, 'variation_id'))];
    };
    $this->ligar = function (string ...$c) {
        array_map(fn ($x) => app(RegrasDaLoja::class)->definir($this->biz, $x, true), $c);
        CaixaDaLoja::entrar($this, $this->vendedora);
    };
    $this->vender = fn (int $cliente, array $itens, string $quando = '-10 days') => VendaDaLoja::criar($this->biz, $this->loja, now()->modify($quando)->toDateTimeString(), $itens, $cliente);
});

it('UC-VLOJ-466 · mostra o que sai junto em 2 vendas ou mais e tem saldo; sem histórico, a mesma coleção de outra categoria', function () {
    [$saias, $blusas] = [($this->cat)('Saias A'), ($this->cat)('Blusas A')];
    $saia = ($this->peca)('Saia', ['P'], 5, $saias, 'Verão 27');
    $par = ($this->peca)('Blusa par', ['P', 'M'], 3, $blusas, 'Verão 27');
    $semSaldo = ($this->peca)('Blusa esgotada', ['P'], 0, $blusas);
    $umaVez = ($this->peca)('Cinto', ['P'], 5, $blusas);
    CaixaDaLoja::entrar($this, $this->vendedora);
    $url = "/loja/atendimento/sugestao?product_id={$saia->id}&loja={$this->loja}";
    $this->getJson($url)->assertNotFound();
    ($this->ligar)('combina_com');
    expect($this->getJson($url)->assertOk()->json('combina'))->toBe(['base' => 'colecao', 'pecas' => [['product_id' => $par->id, 'peca' => 'Blusa par', 'tamanhos' => ['P', 'M'], 'vendas' => null]]]);
    $c = CaixaDaLoja::cliente($this->biz);
    foreach (range(1, 2) as $i) {
        ($this->vender)($c, [[$saia->v['P'], 1, 100], [$par->v['M'], 1, 100], [$semSaldo->v['P'], 1, 100]]);
    }
    ($this->vender)($c, [[$saia->v['P'], 1, 100], [$umaVez->v['P'], 1, 100]]);
    ($this->vender)($c, [[$saia->v['P'], 1, 100], [$umaVez->v['P'], 1, 100, 1]]); // devolveu: não conta
    expect($this->getJson($url)->json('combina'))->toBe(['base' => 'vendas', 'pecas' => [['product_id' => $par->id, 'peca' => 'Blusa par', 'vendas' => 2, 'tamanhos' => ['P', 'M']]]]);
    $this->getJson('/loja/atendimento/sugestao?product_id='.CaixaDaLoja::peca($this->viz, ['P'], 10, [])->productId)->assertNotFound(); // [T0]
});

it('UC-VLOJ-467 · diz o tamanho pelo que a cliente levou e não devolveu na mesma categoria; sem compra, o da ficha', function () {
    ($this->ligar)('tamanho_da_cliente');
    [$vestidos, $calcas] = [($this->cat)('Vestidos B'), ($this->cat)('Calças B')];
    $novo = ($this->peca)('Vestido novo', ['P/Preto', 'M/Preto', 'G/Preto'], 2, $vestidos);
    $velho = ($this->peca)('Vestido velho', ['P', 'M', 'G'], 2, $vestidos);
    $calca = ($this->peca)('Calça', ['G'], 2, $calcas);
    $c = CaixaDaLoja::cliente($this->biz);
    DB::table('contacts')->where('id', $c)->update(['tamanho_blusa' => 'g', 'tamanho_calca' => '40']);
    $ver = fn (int $cliente) => $this->getJson("/loja/atendimento/sugestao?product_id={$novo->id}&contact_id={$cliente}");
    expect($ver($c)->assertOk()->json())->toBe(['combina' => null, 'tamanho' => ['tamanho' => 'G', 'porque' => 'É o tamanho anotado na ficha dela.', 'voltou' => []]]);
    ($this->vender)($c, [[$velho->v['M'], 1, 100]], '-90 days');
    ($this->vender)($c, [[$velho->v['M'], 1, 100], [$calca->v['G'], 5, 100]], '-60 days');  // a calça G não conta
    ($this->vender)($c, [[$novo->v['P/Preto'], 1, 100, 1]], '-30 days');                     // P voltou
    expect($ver($c)->json('tamanho'))->toBe(['tamanho' => 'M', 'porque' => 'Ela comprou 2 vezes peça parecida neste tamanho e não devolveu.', 'voltou' => ['P']]);
    $semNada = CaixaDaLoja::cliente($this->biz);
    expect($ver($semNada)->json('tamanho.tamanho'))->toBeNull();
    $ver(CaixaDaLoja::cliente($this->viz))->assertNotFound(); // [T0]
    $this->getJson('/loja/atendimento/clientes?q=Cliente')->assertOk()->assertJsonMissing(['id' => CaixaDaLoja::cliente($this->viz)]);
    // Sem poder ver clientes, a vendedora não consulta a cliente por aqui.
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes(['sell.create', 'access_all_locations'], $this->seededTenant()));
    $ver($c)->assertNotFound();
    $this->getJson('/loja/atendimento/clientes?q=Cliente')->assertForbidden();
});
