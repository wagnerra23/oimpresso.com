<?php

declare(strict_types=1);

// Contrato: resources/js/Pages/Fiscal/Nfe.casos.md (UC-FNFE-151).

use App\Transaction;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Services\DanfeService;
use Modules\NfeBrasil\Services\NfeService;
use Modules\NFSe\Jobs\EmitirNfseJob;
use Tests\Support\EstoqueFixture;

/** Empresas fictícias 98 e 99. Nada vai à SEFAZ nem à prefeitura: a emissão e a fila são dublês. */
uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: vendas e notas vêm do schema real.');
    }
    $this->biz = (int) $this->seededTenant()->id;
    Bus::fake([EmitirNfseJob::class]);
    Mail::fake();
    $this->emissoes = 0;
    $this->nfe = $this->partialMock(NfeService::class);
    $this->nfe->shouldReceive('emitirParaTransaction')->andReturnUsing(function (Transaction $tx) {
        $this->emissoes++;

        return NfeEmissao::where('transaction_id', $tx->id)->firstOrFail();
    });
    $this->nfe->shouldReceive('previaDaTransaction')->andReturn('<NFe><infNFe><ide><tpAmb>2</tpAmb></ide><total><ICMSTot><vNF>10.00</vNF></ICMSTot></total></infNFe></NFe>');
    $this->nfe->shouldReceive('exigirCertificadoDaVenda')->andReturnNull();
    $this->mock(DanfeService::class)->shouldReceive('lerOuGerar')->andReturn('%PDF-1.4')->shouldReceive('obterXmlContents')->andReturn('<x/>');

    $this->entrar = function (User $quem): void {
        $this->actingAs($quem)->withSession(['business.id' => $this->biz, 'user.business_id' => $this->biz]);
    };
    $this->venda = function (int $dono, array $mais = [], ?int $biz = null): object {
        $biz ??= $this->biz;
        $p = EstoqueFixture::singleProduct($biz, false);
        $cliente = (int) DB::table('contacts')->insertGetId(['business_id' => $biz, 'created_by' => $dono, 'type' => 'customer', 'name' => 'Cliente de Teste ' . uniqid(),
            'is_default' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $id = (int) DB::table('transactions')->insertGetId($mais + ['business_id' => $biz, 'location_id' => EstoqueFixture::locationId($biz), 'type' => 'sell', 'status' => 'final', 'payment_status' => 'due',
            'contact_id' => $cliente, 'invoice_no' => 'ALC-' . uniqid(), 'transaction_date' => now(), 'total_before_tax' => 10, 'final_total' => 10, 'created_by' => $dono, 'essentials_duration' => 0,
            'created_at' => now(), 'updated_at' => now()]);
        DB::table('transaction_sell_lines')->insert(['transaction_id' => $id, 'product_id' => $p->productId, 'variation_id' => $p->variationId(), 'quantity' => 1, 'quantity_returned' => 0,
            'unit_price' => 10, 'unit_price_inc_tax' => 10, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $nota = (int) DB::table('nfe_emissoes')->insertGetId(['business_id' => $biz, 'transaction_id' => $id, 'modelo' => '65', 'serie' => '91', 'numero' => $id, 'status' => 'autorizada',
            'valor_total' => 10, 'emitido_em' => now(), 'chave_44' => str_pad((string) $id, 44, '7', STR_PAD_LEFT), 'created_at' => now(), 'updated_at' => now()]);

        return (object) ['id' => $id, 'nota' => $nota];
    };
    // O que cada caminho responde para a venda: [alcança?] por caminho.
    $this->alcanca = function (object $v): array {
        $api = "/nfe-brasil/api/transactions/{$v->id}";

        return [
            'previa' => $this->getJson("{$api}/previa?modelo=65")->getStatusCode() === 200,
            'separacao' => $this->getJson("{$api}/separacao")->getStatusCode() === 200,
            'emissoes' => $this->getJson("{$api}/emissoes")->getStatusCode() === 200,
            'situacao' => $this->getJson("{$api}/nfe-status")->json('emissao_id') === $v->nota,
            'danfe' => $this->get("/nfe-brasil/emissoes/{$v->nota}/danfe-pdf")->getStatusCode() === 200,
            'lote' => $this->post('/nfe-brasil/emissoes/lote/xml', ['ids' => [$v->nota]])->getStatusCode() === 200,
            'email' => $this->postJson("/nfe-brasil/emissoes/{$v->nota}/reenviar-email")->getStatusCode() !== 404,
            'emitir' => $this->postJson("/nfe-brasil/transactions/{$v->id}/emitir", ['modelo' => '55'])->getStatusCode() !== 404,
            'nfse' => $this->postJson("/nfse/transactions/{$v->id}/emitir")->getStatusCode() !== 404,
        ];
    };
    $this->tudo = fn (bool $sim): array => array_fill_keys(['previa', 'separacao', 'emissoes', 'situacao', 'danfe', 'lote', 'email', 'emitir', 'nfse'], $sim);
    $this->base = ['nfebrasil.emit.manage', 'nfse.emit'];
});

it('UC-FNFE-151 · quem só vê as próprias vendas alcança a nota delas, e nenhuma dos colegas', function () {
    $ana = $this->usuarioComPermissoes([...$this->base, 'view_own_sell_only']);
    $bia = $this->usuarioComPermissoes([...$this->base, 'view_own_sell_only']);
    [$daAna, $daBia] = [($this->venda)((int) $ana->id), ($this->venda)((int) $bia->id)];

    ($this->entrar)($ana);
    expect(($this->alcanca)($daAna))->toBe(($this->tudo)(true));
    $emitidas = $this->emissoes;
    expect(($this->alcanca)($daBia))->toBe(($this->tudo)(false))->and($this->emissoes)->toBe($emitidas);

    // Lote misturado: só a dela sai, e a outra conta como fora.
    $this->post('/nfe-brasil/emissoes/lote/xml', ['ids' => [$daAna->nota, $daBia->nota]])->assertOk()->assertHeader('X-Lote-Fora', '1');
    // O formulário da NFS-e não abre com a venda do colega.
    $this->get("/nfse/emitir?transaction_id={$daAna->id}")->assertInertia(fn ($p) => $p->where('venda.transaction_id', $daAna->id)->etc());
    $this->get("/nfse/emitir?transaction_id={$daBia->id}")->assertNotFound();
    $this->postJson('/nfse/emitir', ['transaction_id' => $daBia->id, 'competencia' => now()->format('Y-m'), 'tomador_nome' => 'Cliente de Teste', 'descricao' => 'Serviço de teste',
        'lc116_codigo' => '01.07', 'valor_servicos' => 10, 'aliquota_iss' => 0.05])->assertNotFound();
    Bus::assertNotDispatched(EmitirNfseJob::class);
});

it('UC-FNFE-151 · quem não é limitado nas vendas não perde nada', function (array $permissoes) {
    $quem = $this->usuarioComPermissoes([...$this->base, ...$permissoes]);
    $venda = ($this->venda)((int) $this->usuarioComPermissoes([])->id);
    ($this->entrar)($quem);
    expect(($this->alcanca)($venda))->toBe(($this->tudo)(true));
})->with([
    'vê todas as vendas' => [['direct_sell.view']],
    'vê todas, mesmo com a de só as próprias marcada' => [['direct_sell.view', 'view_own_sell_only']],
    'caixa, sem limite de vendas' => [['sell.view']],
    'só o fiscal' => [['fiscal.nfe.view']],
]);

it('UC-FNFE-151 · quem vê as notas da empresa no painel Fiscal segue lendo a emitida, mas não monta nem emite a de venda alheia', function (string $permissao) {
    $quem = $this->usuarioComPermissoes([...$this->base, 'view_own_sell_only', $permissao]);
    $venda = ($this->venda)((int) $this->usuarioComPermissoes([])->id);
    ($this->entrar)($quem);
    expect(($this->alcanca)($venda))->toBe(['previa' => false, 'separacao' => false, 'emissoes' => true, 'situacao' => true, 'danfe' => true, 'lote' => true, 'email' => true, 'emitir' => false, 'nfse' => false]);
})->with(['fiscal.nfe.view', 'nfebrasil.consult.view']);

it('UC-FNFE-151 · o comissionado alcança a venda em que é o vendedor e a que ele mesmo lançou no caixa', function () {
    $quem = $this->usuarioComPermissoes([...$this->base, 'view_commission_agent_sell', 'sell.view']);
    $outro = (int) $this->usuarioComPermissoes([])->id;
    [$vendeu, $lancou, $alheia] = [($this->venda)($outro, ['commission_agent' => $quem->id]), ($this->venda)((int) $quem->id), ($this->venda)($outro)];
    ($this->entrar)($quem);
    expect(($this->alcanca)($vendeu))->toBe(($this->tudo)(true))->and(($this->alcanca)($lancou))->toBe(($this->tudo)(true))->and(($this->alcanca)($alheia))->toBe(($this->tudo)(false));
});

it('UC-FNFE-151 · nota sem venda só abre para quem vê todas, e a de outra empresa para ninguém daqui', function () {
    $quem = $this->usuarioComPermissoes([...$this->base, 'view_own_sell_only']);
    $avulsa = ($this->venda)((int) $quem->id);
    DB::table('nfe_emissoes')->where('id', $avulsa->nota)->update(['transaction_id' => null]);
    $vizinha = ($this->venda)((int) $quem->id, [], 99);
    ($this->entrar)($quem);
    $this->get("/nfe-brasil/emissoes/{$avulsa->nota}/danfe-pdf")->assertNotFound();
    expect(($this->alcanca)($vizinha))->toBe(($this->tudo)(false));

    ($this->entrar)($this->usuarioComPermissoes([...$this->base, 'direct_sell.view']));
    $this->get("/nfe-brasil/emissoes/{$avulsa->nota}/danfe-pdf")->assertOk();
});

/**
 * Nem toda empresa marcou "Ver todas as vendas" num cargo, e aí `direct_sell.view` nem existe no banco. Sem ela a lista de
 * vendas já mostra só as próprias a quem tem um dos limites, mesmo com `sell.view`: a nota não pode tirar o que a lista dá.
 */
it('UC-FNFE-151 · sem "ver todas" cadastrada no banco, toda venda que a lista mostra continua com a nota', function (array $permissoes, bool $geral, array $mostra) {
    DB::table('permissions')->where('name', 'direct_sell.view')->delete();
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    $outro = (int) $this->usuarioComPermissoes([])->id;
    $quem = $this->usuarioComPermissoes([...$this->base, 'access_all_locations', ...$permissoes]);
    $vendas = ['lançou' => ($this->venda)((int) $quem->id), 'vendeu' => ($this->venda)($outro, ['commission_agent' => $quem->id]), 'alheia' => ($this->venda)($outro)];
    ($this->entrar)($quem);
    $this->withSession(['user.id' => $quem->id]); // a lista tira a pessoa da sessão
    expect(DB::table('permissions')->where('name', 'direct_sell.view')->exists())->toBeFalse();

    $naLista = function (string $filtro) use ($vendas): array {
        $r = $this->getJson("/sells-list-json?{$filtro}&per_page=100");

        return $r->getStatusCode() === 403 ? ['403'] : array_keys(array_filter($vendas, fn ($v) => in_array($v->id, array_column($r->assertOk()->json('data'), 'id'), true)));
    };
    $comNota = array_keys(array_filter($vendas, fn ($v) => ($this->alcanca)($v) === ($this->tudo)(true)));
    [$lista, $pos] = [$naLista(''), $naLista('is_direct_sale=0')];
    expect($lista === ['403'])->toBe(! $geral);
    expect($pos)->toBe($mostra)->and($geral ? $lista : $mostra)->toBe($mostra);
    expect(array_values(array_diff($mostra, $comNota)))->toBe([]);
    // E a nota não abre o que nenhuma lista mostra, salvo o que a própria pessoa lançou.
    expect(array_values(array_diff($comNota, $mostra, ['lançou'])))->toBe([]);
})->with([
    'só as próprias' => [['view_own_sell_only'], true, ['lançou']],
    'só as próprias, e o resto do cargo de vendas' => [['view_own_sell_only', 'sell.view', 'sell.create', 'direct_sell.access', 'direct_sell.update', 'direct_sell.delete'], true, ['lançou']],
    'comissionado' => [['view_commission_agent_sell', 'sell.view'], true, ['vendeu']],
    'as próprias e as de comissão' => [['view_own_sell_only', 'view_commission_agent_sell', 'sell.view'], true, ['lançou', 'vendeu']],
    'só as entregas próprias' => [['access_own_shipping', 'sell.view'], false, ['lançou']],
    'só as entregas de comissão' => [['access_commission_agent_shipping', 'sell.view'], false, ['vendeu']],
    'caixa, sem limite' => [['sell.view', 'sell.create'], false, ['lançou', 'vendeu', 'alheia']],
]);
