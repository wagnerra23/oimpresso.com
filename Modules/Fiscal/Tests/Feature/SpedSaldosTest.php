<?php

declare(strict_types=1);

// @covers-us US-FISCAL-028 — Bloco K só dos saldos: K200 do fim do mês e K280 do mês já entregue.

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Fiscal\Models\SpedEntregue;
use Modules\Fiscal\Services\SpedDasNotasService;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;
use Tests\Support\EstoqueFixture;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/** REGRA MESTRE DE VALOR E ESTOQUE: a conta à mão está ao lado de cada saldo. Empresas fictícias 98 e 99; nada é transmitido. */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: estoque e notas vêm do schema real.');
    }
    Storage::fake('local');
    Storage::fake('nfe_fiscal');
    $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
    $this->biz = (int) $this->seededTenant()->id;
    $this->outra = (int) $this->seededSupportClientTenant()->id;
    $this->travelTo('2026-12-10 10:00:00');
    $cidade = (int) (DB::table('cities')->value('id') ?? DB::table('cities')->insertGetId(['nome' => 'Tubarao', 'uf' => 'SC']));
    DB::table('cidades')->updateOrInsert(['id' => $cidade], ['descricao' => 'Tubarao', 'uf' => 'SC', 'officeimpresso_codigo' => 4218707, 'business_id' => $this->biz]);
    foreach ([$this->biz => '11222333000181', $this->outra => '99888777000199'] as $biz => $cnpj) { // pii-allowlist (documento fictício)
        DB::table('nfe_emissoes')->where('business_id', $biz)->delete();
        DB::table('nfe_dfe_recebidos')->where('business_id', $biz)->delete();
        DB::table('nfe_certificados')->where('business_id', $biz)->delete();
        DB::table('estoque_com_terceiros')->where('business_id', $biz)->delete();
        DB::table('consignacao_remessas')->where('business_id', $biz)->delete();
        DB::table('stock_reservations')->where('business_id', $biz)->delete();
        DB::table('transactions')->where('business_id', $biz)->where('type', 'purchase')->delete();
        DB::table('products')->where('business_id', $biz)->update(['enable_stock' => 0]);
        DB::table('business')->where('id', $biz)->update(['cnpj' => $cnpj, 'ie' => '251040852', 'razao_social' => 'EMPRESA DE TESTE LTDA',
            'cidade_id' => $cidade, 'rua' => 'RUA B', 'numero' => '1', 'bairro' => 'CENTRO', 'cep' => '88701000']);
        DB::table('business_locations')->where('business_id', $biz)->update(['state' => 'SC', 'cnpj' => null]);
        DB::table('nfe_business_configs')->updateOrInsert(['business_id' => $biz], ['regime' => 'lucro_presumido', 'tributacao_default' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        FuncoesDoFiscal::definir($biz, ['sped_das_notas', 'sped_saldos'], ['sped_cod_receita' => '1449']);
    }
});

function ssdLocal(int $biz): int
{
    return (int) DB::table('business_locations')->where('business_id', $biz)->orderBy('id')->value('id');
}

/** Produto com o saldo de HOJE. Devolve a variação. */
function ssdProduto(int $biz, string $codigo, float $saldo, ?string $tipo = 'produto', ?int $local = null): int
{
    $p = EstoqueFixture::singleProduct($biz);
    DB::table('variations')->where('id', $p->variationId())->update(['sub_sku' => $codigo]);
    DB::table('products')->where('id', $p->productId)->update(['name' => "Item {$codigo}", 'ncm' => '39199090', 'tipo_item' => $tipo]);
    EstoqueFixture::setStock($p, 0, $local ?? ssdLocal($biz), $saldo);

    return $p->variationId();
}

/** Um movimento com uma linha. Devolve o id da linha. @param array<string,mixed> $o */
function ssdMovimento(int $biz, string $tipo, string $dia, int $variacao, float $qtd, array $o = []): int
{
    $t = (int) DB::table('transactions')->insertGetId($o + ['business_id' => $biz, 'location_id' => ssdLocal($biz), 'type' => $tipo, 'status' => str_starts_with($tipo, 'sell') ? 'final' : 'received',
        'payment_status' => 'due', 'transaction_date' => "{$dia} 08:00:00", 'total_before_tax' => 1, 'final_total' => 1, 'created_by' => EstoqueFixture::userId($biz), 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $linha = ['transaction_id' => $t, 'product_id' => DB::table('variations')->where('id', $variacao)->value('product_id'), 'variation_id' => $variacao, 'quantity' => $qtd, 'created_at' => now(), 'updated_at' => now()];

    return (int) (str_starts_with($tipo, 'sell')
        ? DB::table('transaction_sell_lines')->insertGetId($linha + ['unit_price' => 1, 'unit_price_inc_tax' => 1, 'item_tax' => 0])
        : DB::table('purchase_lines')->insertGetId($linha + ['purchase_price' => 1, 'purchase_price_inc_tax' => 1, 'pp_without_discount' => 1, 'item_tax' => 0]));
}

function ssdContato(int $biz, string $nome, ?string $documento): int
{
    return (int) DB::table('contacts')->insertGetId(['business_id' => $biz, 'type' => 'customer', 'name' => $nome, 'tax_number' => $documento, 'mobile' => '0', 'city_code' => '4218707',
        'created_by' => EstoqueFixture::userId($biz), 'created_at' => now(), 'updated_at' => now()]);
}

/** @return array<string,list<string>> registro => linhas sem o nome e sem as barras das pontas */
function ssdArquivo(int $biz, int $ano = 2026, int $mes = 11): array
{
    session(['business.id' => $biz, 'user.business_id' => $biz]);
    $s = app(SpedDasNotasService::class);
    $txt = $s->gerar($biz, $ano, $mes);
    $r = ['_txt' => [$txt], '_avisos' => [implode("\n", $s->pendencias())]];
    foreach (array_filter(explode("\r\n", $txt)) as $l) {
        [, $reg, $resto] = explode('|', $l, 3);
        $r[$reg][] = substr($resto, 0, -1);
    }

    return $r;
}

it('UC-FSPED-28 · o saldo do último dia do mês sai certo pelas duas contas, com o tipo de cada item', function () {
    // Vinil, por dois caminhos em 30/11: do começo, 100 − 30 = 70; de hoje para trás, 100 − 40 + 10 = 70.
    $vinil = ssdProduto($this->biz, 'VINIL', 100, 'materia_prima');
    ssdMovimento($this->biz, 'purchase', '2026-10-05', $vinil, 100);
    ssdMovimento($this->biz, 'sell', '2026-11-20', $vinil, 30);
    ssdMovimento($this->biz, 'purchase', '2026-12-03', $vinil, 40);
    ssdMovimento($this->biz, 'sell', '2026-12-05', $vinil, 10);
    ssdMovimento($this->biz, 'sell', '2026-12-06', $vinil, 500, ['status' => 'draft']);
    // Faixa: 12 hoje. Em dezembro saíram 3 em trânsito e 2 pela etapa da OS: 12 + 3 + 2 = 17.
    $faixa = ssdProduto($this->biz, 'FAIXA', 12);
    ssdMovimento($this->biz, 'sell_transfer', '2026-12-02', $faixa, 3, ['status' => 'in_transit', 'sub_status' => 'origem_baixada']);
    DB::table('stock_reservations')->insert(['business_id' => $this->biz, 'transaction_id' => 1, 'product_id' => DB::table('variations')->where('id', $faixa)->value('product_id'), 'variation_id' => $faixa,
        'location_id' => ssdLocal($this->biz), 'qty_reserved' => 2, 'status' => 'consumed', 'created_at' => '2026-11-10 08:00:00', 'updated_at' => '2026-12-04 08:00:00']);
    ssdProduto($this->biz, 'LIMPEZA', 5, 'uso_consumo');
    ssdProduto($this->biz, 'ZERADO', 0);
    ssdProduto($this->biz, 'FURO', -2);
    ssdProduto($this->outra, 'DELES', 999);

    $r = ssdArquivo($this->biz);
    expect($r['K001'])->toBe(['0'])->and($r['K010'])->toBe(['2'])->and($r['K100'])->toBe(['01112026|30112026'])
        ->and($r['K200'])->toBe(['30112026|FAIXA|17,000|0|', '30112026|VINIL|70,000|0|'])
        ->and($r)->not->toHaveKey('K280')
        ->and($r['K990'])->toBe(['6']) // K001, K010, K100, dois K200 e o próprio K990
        ->and($r['9900'])->toContain('K200|2')->toContain('K990|1');
    expect($r['0200'])->toHaveCount(2)->and($r['0200'][0])->toStartWith('FAIXA|Item FAIXA|||')->toContain('|00|39199090|')
        ->and($r['0200'][1])->toStartWith('VINIL|Item VINIL|||')->toContain('|01|39199090|');
    expect($r['_avisos'][0])->toContain('"Item FURO" estava com saldo negativo em 30/11/2026')->toContain('O contador confirma se a empresa é obrigada');
    expect($r['_txt'][0])->not->toContain('LIMPEZA')->not->toContain('DELES')->not->toContain('ZERADO');
});

it('UC-FSPED-29 · o que está com outro e o que é de outro vão separados, e o total sempre fecha', function () {
    $oficina = ssdContato($this->biz, 'Oficina de Teste', '99888777000199'); // pii-allowlist (documento fictício)
    $revenda = ssdContato($this->biz, 'Revenda de Teste', '52998224725'); // pii-allowlist (documento fictício)
    $dono = ssdContato($this->biz, 'Fornecedor de Teste', '11444777000161'); // pii-allowlist (documento fictício)
    $semCpf = ssdContato($this->biz, 'Sem Documento', null);
    $terceiro = fn (int $v, int $c, float $q) => DB::table('estoque_com_terceiros')->insert(['business_id' => $this->biz, 'contact_id' => $c, 'location_id' => ssdLocal($this->biz), 'variation_id' => $v,
        'quantidade' => $q, 'saiu_em' => '2026-11-10', 'created_by' => EstoqueFixture::userId($this->biz), 'created_at' => '2026-11-10 08:00:00', 'updated_at' => '2026-11-10 08:00:00']);

    // Tecido: 100 no saldo, 8 deles na oficina → 92 na casa e 8 fora.
    $terceiro(ssdProduto($this->biz, 'TECIDO', 100, 'materia_prima'), $oficina, 8);
    // Camisa: havia 25 e 6 foram em consignação (19). Em 05/12 a revenda vendeu 2 e devolveu 1: o saldo de hoje é 20.
    // Em 30/11: 19 na casa e as 6 com ela, total 25. Outras 3 estão com quem não tem documento: seguem na casa, com aviso.
    $camisa = ssdProduto($this->biz, 'CAMISA', 20);
    $terceiro($camisa, $semCpf, 3);
    $produto = (int) DB::table('variations')->where('id', $camisa)->value('product_id');
    $remessa = (int) DB::table('consignacao_remessas')->insertGetId(['business_id' => $this->biz, 'sequencial' => 90001, 'numero' => 'CS90001', 'contact_id' => $revenda, 'location_id' => ssdLocal($this->biz), 'saida_em' => '2026-11-12', 'created_at' => now(), 'updated_at' => now()]);
    $item = (int) DB::table('consignacao_remessa_itens')->insertGetId(['business_id' => $this->biz, 'remessa_id' => $remessa, 'product_id' => $produto, 'variation_id' => $camisa, 'quantidade' => 6, 'quantidade_vendida' => 2, 'quantidade_devolvida' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $venda = ssdMovimento($this->biz, 'sell', '2026-12-05', $camisa, 2);
    $acerto = (int) DB::table('devolucao_ocorrencias')->insertGetId(['business_id' => $this->biz, 'sequencial' => 90001, 'numero' => 'DV90001', 'origem_transaction_id' => DB::table('transaction_sell_lines')->where('id', $venda)->value('transaction_id'),
        'consignacao_remessa_id' => $remessa, 'efetivada_em' => '2026-12-05 09:00:00', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('devolucao_ocorrencia_itens')->insert(['business_id' => $this->biz, 'ocorrencia_id' => $acerto, 'consignacao_item_id' => $item, 'quantidade' => 1, 'quantidade_vendida' => 2, 'created_at' => now(), 'updated_at' => now()]);
    // Boné do fornecedor: vieram 10 em consignação e 4 foram vendidos → 6, todos dele.
    $bone = ssdProduto($this->biz, 'BONE', 6);
    $entrada = ssdMovimento($this->biz, 'purchase', '2026-11-20', $bone, 10, ['sub_type' => 'consignado', 'contact_id' => $dono]);
    DB::table('transaction_sell_lines_purchase_lines')->insert(['sell_line_id' => ssdMovimento($this->biz, 'sell', '2026-11-25', $bone, 4), 'purchase_line_id' => $entrada, 'quantity' => 4, 'qty_returned' => 0, 'created_at' => now(), 'updated_at' => now()]);
    // A filial com CNPJ próprio entrega o arquivo dela.
    $filial = EstoqueFixture::locationId($this->biz, '-SPED');
    DB::table('business_locations')->where('id', $filial)->update(['cnpj' => '11222333000262', 'name' => 'Filial de Teste']); // pii-allowlist (documento fictício)
    ssdProduto($this->biz, 'NAFILIAL', 50, 'produto', $filial);

    $r = ssdArquivo($this->biz);
    expect($r['K200'])->toBe([
        '30112026|BONE|6,000|2|P-11444777000161', // pii-allowlist (documento fictício)
        '30112026|CAMISA|19,000|0|',
        '30112026|CAMISA|6,000|1|P-52998224725', // pii-allowlist (documento fictício)
        '30112026|TECIDO|92,000|0|',
        '30112026|TECIDO|8,000|1|P-99888777000199', // pii-allowlist (documento fictício)
    ]);
    // Quem aparece no K200 está cadastrado no 0150.
    expect(array_map(fn (string $l): string => explode('|', $l)[0], $r['0150']))->toContain('P-11444777000161', 'P-52998224725', 'P-99888777000199'); // pii-allowlist (documento fictício)
    expect($r['_avisos'][0])->toContain('"Sem Documento" tem mercadoria envolvida e está sem CPF ou CNPJ')->toContain('Filial de Teste');
});

it('UC-FSPED-30 · movimento lançado com data de mês entregue vira correção, uma vez só', function () {
    $this->actingAs($this->usuarioComPermissoes(['fiscal.access', 'fiscal.sped.export']))->withSession(['business.id' => $this->biz, 'user.business_id' => $this->biz]);
    $enviar = fn (string $txt) => $this->postJson('/fiscal/sped/entregue', ['arquivo' => UploadedFile::fake()->createWithContent('sped.txt', $txt)]);
    $saldo = fn (int $v, float $q) => DB::table('variation_location_details')->where('variation_id', $v)->update(['qty_available' => $q]);

    $vinil = ssdProduto($this->biz, 'VINIL', 100, 'materia_prima');
    $outubro = ssdArquivo($this->biz, 2026, 10);
    expect($outubro['K200'])->toBe(['31102026|VINIL|100,000|0|'])->and(ssdArquivo($this->biz)['_avisos'][0])->toContain('falta guardar o arquivo entregue de 10 mês(es)');

    // Duas vezes o mesmo envio deixam um registro só.
    $enviar($outubro['_txt'][0])->assertOk()->assertJson(['mes' => '10/2026', 'saldos' => 1]);
    $enviar($outubro['_txt'][0])->assertOk();
    expect(SpedEntregue::withoutGlobalScopes()->where('business_id', $this->biz)->count())->toBe(1);
    expect(ssdArquivo($this->biz))->not->toHaveKey('K280');

    // Depois da entrega: uma saída de 4 em 28/10, uma entrada de 7 em 15/10 e a venda de 30 em novembro.
    ssdMovimento($this->biz, 'sell', '2026-10-28', $vinil, 4);
    ssdMovimento($this->biz, 'sell', '2026-11-20', $vinil, 30);
    $saldo($vinil, 66);
    ssdMovimento($this->biz, 'purchase', '2026-10-15', ssdProduto($this->biz, 'TINTA', 7, 'materia_prima'), 7);

    // Vinil em 31/10: 100 declarados − 4 = 96; de hoje para trás, 66 + 30 = 96. Correção de 4 a menos. Tinta: 0 → 7.
    $novembro = ssdArquivo($this->biz);
    expect($novembro['K200'])->toBe(['30112026|TINTA|7,000|0|', '30112026|VINIL|66,000|0|'])
        ->and($novembro['K280'])->toBe(['31102026|TINTA|7,000||0|', '31102026|VINIL||4,000|0|'])
        ->and($novembro['K990'])->toBe(['8']);
    $this->getJson('/fiscal/sped/saldos/2026/11')->assertOk()->assertJson(['itens' => 2, 'guardado' => false])->assertJsonCount(2, 'correcoes');

    // Entregue novembro com as correções, dezembro não corrige outubro de novo.
    $enviar($novembro['_txt'][0])->assertOk();
    $this->travelTo('2027-01-10 10:00:00');
    expect(ssdArquivo($this->biz, 2026, 12))->not->toHaveKey('K280');
    // E a correção não passa do inventário de 31/12.
    ssdMovimento($this->biz, 'sell', '2026-10-29', $vinil, 1);
    $saldo($vinil, 65);
    $this->travelTo('2027-02-10 10:00:00');
    expect(ssdArquivo($this->biz, 2027, 1))->not->toHaveKey('K280');
});

it('UC-FSPED-31 · nasce desligado, e só a própria empresa, com permissão e arquivo dela, guarda o entregue', function () {
    ssdProduto($this->biz, 'VINIL', 100);
    $arquivo = ssdArquivo($this->biz)['_txt'][0];
    $enviar = fn (string $txt) => $this->postJson('/fiscal/sped/entregue', ['arquivo' => UploadedFile::fake()->createWithContent('sped.txt', $txt)]);
    $como = fn (int $biz, array $permissoes) => $this->actingAs($this->usuarioComPermissoes($permissoes, \App\Business::find($biz)))->withSession(['business.id' => $biz, 'user.business_id' => $biz]);

    // Sem a permissão do SPED: recusado na rota.
    $como($this->biz, ['fiscal.access']);
    $enviar($arquivo)->assertForbidden();
    $this->getJson('/fiscal/sped/saldos/2026/11')->assertForbidden();

    // Outra empresa não guarda o arquivo desta, nem vê o saldo dela.
    $como($this->outra, ['fiscal.access', 'fiscal.sped.export']);
    expect($enviar($arquivo)->assertStatus(422)->json('message'))->toContain('outro CNPJ');
    $this->getJson('/fiscal/sped/saldos/2026/11')->assertOk()->assertJson(['itens' => 0]);

    $como($this->biz, ['fiscal.access', 'fiscal.sped.export']);
    expect($enviar('qualquer coisa')->assertStatus(422)->json('message'))->toContain('não é um arquivo do SPED Fiscal');
    expect($enviar(substr($arquivo, 0, (int) strpos($arquivo, '|9999|')))->assertStatus(422)->json('message'))->toContain('incompleto');
    $this->getJson('/fiscal/sped/saldos/2026/12')->assertStatus(422); // dezembro ainda não terminou
    expect(SpedEntregue::withoutGlobalScopes()->whereIn('business_id', [$this->biz, $this->outra])->count())->toBe(0);

    // O Simples é dispensado: o bloco vai vazio, com o motivo.
    DB::table('nfe_business_configs')->where('business_id', $this->biz)->update(['regime' => 'simples']);
    $r = ssdArquivo($this->biz);
    expect($r['K001'])->toBe(['1'])->and($r['_avisos'][0])->toContain('empresa do Simples é dispensada');
    DB::table('nfe_business_configs')->where('business_id', $this->biz)->update(['regime' => 'lucro_presumido']);

    // Desligada: bloco vazio como sempre foi, nenhum produto a mais e as rotas não existem.
    FuncoesDoFiscal::definir($this->biz, ['sped_das_notas'], []);
    $r = ssdArquivo($this->biz);
    expect($r['K001'])->toBe(['1'])->and($r['K990'])->toBe(['2'])->and($r)->not->toHaveKey('K200')->not->toHaveKey('0200')->and($r['_avisos'][0])->not->toContain('Bloco K');
    $enviar($arquivo)->assertNotFound();
    $this->getJson('/fiscal/sped/saldos/2026/11')->assertNotFound();
    expect(fn () => FuncoesDoFiscal::definir($this->biz, ['sped_saldos'], []))->toThrow(InvalidArgumentException::class, 'ligue as duas funções');
});
