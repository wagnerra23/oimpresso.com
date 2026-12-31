<?php

declare(strict_types=1);

// @covers-us US-NFE-002 — notas que não são venda: remessa, retorno, consignação, entrega futura, filial, complemento e estorno.
// Contrato: resources/js/Pages/Fiscal/Nfe.casos.md — UC-FNFE-111 a 120

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;
use Modules\NfeBrasil\Services\NfeService;
use Modules\NfeBrasil\Services\Operacoes\CatalogoDeOperacoes;
use Modules\NfeBrasil\Services\Operacoes\NotaDeOperacao;
use Tests\Support\EstoqueFixture;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/** Empresa fictícia 98. O XML é montado e conferido no esquema oficial; nada é assinado nem enviado. */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: produtos, contatos e configuração fiscal vêm do schema real.');
    }
    Storage::fake('local');
    Storage::fake('nfe_fiscal');
    $this->biz = (int) $this->seededTenant()->id;
    ndoRegime($this, 'simples');
    FuncoesDoFiscal::definir($this->biz, ['operacoes']);
    $cidade = (int) (DB::table('cities')->value('id') ?? DB::table('cities')->insertGetId(['nome' => 'Tubarao', 'uf' => 'SC']));
    DB::table('cidades')->updateOrInsert(['id' => $cidade], ['descricao' => 'Tubarao', 'uf' => 'SC', 'officeimpresso_codigo' => 4218707, 'business_id' => $this->biz]);
    DB::table('business')->where('id', $this->biz)->update(['cidade_id' => $cidade, 'cnpj' => '11222333000181', 'razao_social' => 'EMPRESA DE TESTE LTDA', 'ie' => '251040852',
        'rua' => 'RUA B', 'numero' => '1', 'bairro' => 'CENTRO', 'cep' => '88701000']);
    DB::table('business_locations')->where('business_id', $this->biz)->update(['state' => 'SC']);
    $this->produto = EstoqueFixture::singleProduct($this->biz, false)->productId;
    DB::table('products')->where('id', $this->produto)->update(['ncm' => '49111090']);
    $contato = fn (string $uf, string $cidade, string $cod, string $cnpj) => (int) DB::table('contacts')->insertGetId(['business_id' => $this->biz, 'created_by' => EstoqueFixture::userId($this->biz),
        'type' => 'customer', 'name' => 'Oficina de Teste Ltda', 'is_default' => 0, 'tax_number' => $cnpj, 'state' => $uf, 'city' => $cidade, 'city_code' => $cod,
        'address_line_1' => 'Rua D', 'numero' => '5', 'neighborhood' => 'Centro', 'zip_code' => '88701000', 'created_at' => now(), 'updated_at' => now()]);
    $this->contato = $contato('SC', 'Tubarao', '4218707', '99.888.777/0001-99'); // pii-allowlist (documento fictício)
    $this->contatoPr = $contato('PR', 'Curitiba', '4106902', '99.888.777/0002-70'); // pii-allowlist (documento fictício)
});

function ndoRegime(object $t, string $regime): void
{
    DB::table('nfe_business_configs')->where('business_id', $t->biz)->delete();
    DB::table('nfe_business_configs')->insert(['business_id' => $t->biz, 'regime' => $regime, 'created_at' => now(), 'updated_at' => now(), 'tributacao_default' => json_encode(
        ['ncm_default' => '49111090', 'cfop' => '5102'] + ($regime === 'simples' ? ['csosn' => '102'] : ['cst' => '00', 'aliquota_icms' => 0.17, 'aliquota_pis' => 0.0065, 'aliquota_cofins' => 0.03]),
    )]);
    DB::table('business')->where('id', $t->biz)->update(['regime' => $regime === 'simples' ? 1 : 3]);
}

/** @param array<string,mixed> $pedido */
function ndoXml(object $t, array $pedido): SimpleXMLElement
{
    $xml = app(NotaDeOperacao::class)->previa($t->biz, $pedido + ['pedido' => 'teste']);
    $normal = (int) DB::table('business')->where('id', $t->biz)->value('regime') === 3;
    $dom = new DOMDocument();
    $dom->loadXML($xml);
    libxml_use_internal_errors(true);
    $dom->schemaValidate(base_path('vendor/nfephp-org/sped-nfe/schemes/' . ($normal ? 'PL_010_V1' : 'PL_009_V4') . '/nfe_v4.00.xsd'));
    $erros = array_values(array_filter(array_map(fn ($e) => trim($e->message), libxml_get_errors()), fn ($e) => ! str_contains($e, 'Signature')));
    libxml_clear_errors();
    libxml_use_internal_errors(false);
    expect($erros)->toBe([]);

    return simplexml_load_string(str_replace(' xmlns="http://www.portalfiscal.inf.br/nfe"', '', $xml))->infNFe;
}

/** Nota própria autorizada, com o XML guardado, para servir de origem. */
function ndoOrigem(object $t, array $pedido, array $campos = []): NfeEmissao
{
    static $n = 987100;
    $n++;
    $xml = app(NotaDeOperacao::class)->previa($t->biz, $pedido + ['pedido' => 'o' . $n]);
    $caminho = "teste/{$t->biz}-{$n}.xml";
    Storage::disk('local')->put($caminho, $xml);

    return NfeEmissao::create($campos + ['business_id' => $t->biz, 'modelo' => '55', 'serie' => '9', 'numero' => $n, 'status' => 'autorizada', 'cstat' => '100', 'valor_total' => 100,
        'chave_44' => str_pad('4226' . $n, 44, '1'), 'emitido_em' => now()->subDays(20), 'xml_path' => $caminho]);
}

function ndoItem(object $t, float $q = 2, float $v = 50): array
{
    return ['itens' => [['product_id' => $t->produto, 'quantidade' => $q, 'valor' => $v]]];
}

it('UC-FNFE-111 · remessa para conserto, demonstração e feira sai sem imposto e sem cobrança, com o CFOP do destino', function () {
    foreach (['conserto_ida' => '915', 'conserto_volta' => '916', 'demonstracao_ida' => '912', 'feira_ida' => '914'] as $op => $cfop) {
        $n = ndoXml($this, ['operacao' => $op, 'contact_id' => $this->contato] + ndoItem($this));
        expect((string) $n->det->prod->CFOP)->toBe('5' . $cfop)
            ->and((string) $n->det->imposto->ICMS->ICMSSN102->CSOSN)->toBe('400')
            ->and((string) $n->total->ICMSTot->vNF)->toBe('100.00')
            ->and((string) $n->pag->detPag->tPag)->toBe('90')
            ->and((string) $n->ide->tpNF)->toBe('1');
    }
    // Fora do estado, no regime normal: 6915, suspensão e IBS/CBS só com o código, sem valor.
    ndoRegime($this, 'lucro_presumido');
    $n = ndoXml($this, ['operacao' => 'conserto_ida', 'contact_id' => $this->contatoPr] + ndoItem($this));
    expect((string) $n->det->prod->CFOP)->toBe('6915')
        ->and((string) $n->det->imposto->ICMS->ICMS40->CST)->toBe('50')
        ->and((string) $n->det->imposto->IBSCBS->CST)->toBe('410')
        ->and((string) $n->det->imposto->IBSCBS->cClassTrib)->toBe('410999')
        ->and(isset($n->det->imposto->IBSCBS->gIBSCBS))->toBeFalse()
        ->and((string) $n->total->ICMSTot->vICMS)->toBe('0.00');
});

it('UC-FNFE-112 · o retorno cita a nota de ida e não passa do que ela tem', function () {
    $ida = ndoOrigem($this, ['operacao' => 'conserto_ida', 'contact_id' => $this->contato] + ndoItem($this));
    $volta = ['operacao' => 'conserto_entrada', 'origem_id' => $ida->id];
    $n = ndoXml($this, $volta + ['itens' => [['n_item' => 1, 'quantidade' => 1.5]]]);
    expect((string) $n->ide->NFref->refNFe)->toBe($ida->chave_44)
        ->and((string) $n->ide->tpNF)->toBe('0')
        ->and((string) $n->det->prod->CFOP)->toBe('1916')
        ->and((string) $n->total->ICMSTot->vNF)->toBe('75.00')
        ->and((string) $n->dest->CNPJ)->toBe('99888777000199');

    // Com 1,5 já devolvido, só resta 0,5; a tentativa rejeitada não conta.
    $meta = fn (string $status, float $q, int $num) => NfeEmissao::create(['business_id' => $this->biz, 'modelo' => '55', 'serie' => '9', 'numero' => $num, 'status' => $status, 'valor_total' => 1,
        'metadata' => ['operacao' => ['chave' => 'conserto_entrada', 'origem_id' => $ida->id, 'itens' => [1 => $q]]]]);
    $meta('autorizada', 1.5, 987900);
    $meta('rejeitada', 2, 987901);
    expect(fn () => ndoXml($this, $volta + ['itens' => [['n_item' => 1, 'quantidade' => 1]]]))->toThrow(RuntimeException::class, 'passa do que resta');
    ndoXml($this, $volta + ['itens' => [['n_item' => 1, 'quantidade' => 0.5]]]);

    // Nota de outra empresa não serve de origem.
    $ida->forceFill(['business_id' => (int) $this->seededSupportClientTenant()->id])->save();
    expect(fn () => ndoXml($this, $volta + ['itens' => [['n_item' => 1, 'quantidade' => 0.5]]]))->toThrow(RuntimeException::class, 'Escolha a nota de origem');
});

it('UC-FNFE-113 · industrialização: remessa, retorno de quem industrializou e retorno recebido', function () {
    $ida = ndoOrigem($this, ['operacao' => 'industrializacao_ida', 'contact_id' => $this->contato] + ndoItem($this));
    expect((string) ndoXml($this, ['operacao' => 'industrializacao_ida', 'contact_id' => $this->contato] + ndoItem($this))->det->prod->CFOP)->toBe('5901')
        ->and((string) ndoXml($this, ['operacao' => 'industrializacao_volta', 'contact_id' => $this->contato] + ndoItem($this))->det->prod->CFOP)->toBe('5902')
        ->and((string) ndoXml($this, ['operacao' => 'industrializacao_entrada', 'origem_id' => $ida->id, 'itens' => [['n_item' => 1, 'quantidade' => 2]]])->det->prod->CFOP)->toBe('1902');
});

it('UC-FNFE-114 · consignação: a remessa destaca o ICMS, a venda cobra sem destacar de novo, e a volta estorna', function () {
    ndoRegime($this, 'lucro_presumido');
    $ida = ['operacao' => 'consignacao_ida', 'contact_id' => $this->contato] + ndoItem($this);
    $n = ndoXml($this, $ida);
    expect((string) $n->det->prod->CFOP)->toBe('5917')->and((string) $n->total->ICMSTot->vICMS)->toBe('17.00')->and((string) $n->pag->detPag->tPag)->toBe('90');
    $origem = ndoOrigem($this, $ida);
    $n = ndoXml($this, ['operacao' => 'consignacao_venda', 'origem_id' => $origem->id, 'itens' => [['n_item' => 1, 'quantidade' => 1]]]);
    expect((string) $n->det->prod->CFOP)->toBe('5114')->and((string) $n->total->ICMSTot->vICMS)->toBe('0.00')
        ->and("{$n->pag->detPag->tPag}:{$n->pag->detPag->vPag}")->toBe('99:50.00');
    $n = ndoXml($this, ['operacao' => 'consignacao_volta', 'origem_id' => $origem->id, 'itens' => [['n_item' => 1, 'quantidade' => 1]]]);
    expect((string) $n->det->prod->CFOP)->toBe('1918')->and((string) $n->total->ICMSTot->vICMS)->toBe('8.50')->and((string) $n->ide->tpNF)->toBe('0');
});

it('UC-FNFE-115 · entrega futura: a fatura cobra sem ICMS e a remessa destaca, sem cobrar de novo', function () {
    ndoRegime($this, 'lucro_presumido');
    $fatura = ['operacao' => 'futura_fatura', 'contact_id' => $this->contato] + ndoItem($this);
    $n = ndoXml($this, $fatura);
    expect((string) $n->det->prod->CFOP)->toBe('5922')->and((string) $n->total->ICMSTot->vICMS)->toBe('0.00')->and((string) $n->pag->detPag->vPag)->toBe('100.00');
    $n = ndoXml($this, ['operacao' => 'futura_remessa', 'origem_id' => ndoOrigem($this, $fatura)->id, 'itens' => [['n_item' => 1, 'quantidade' => 2]]]);
    expect((string) $n->det->prod->CFOP)->toBe('5117')->and((string) $n->total->ICMSTot->vICMS)->toBe('17.00')->and((string) $n->pag->detPag->tPag)->toBe('90');
});

it('UC-FNFE-116 · transferência vai para a filial da mesma empresa que tem CNPJ próprio', function () {
    $loc = (array) DB::table('business_locations')->where('business_id', $this->biz)->first();
    unset($loc['id']);
    // O local do seed nasce com esquema 0 (sem linha na tabela), então a checagem desliga só nesta linha.
    DB::statement('SET FOREIGN_KEY_CHECKS=0');
    $filial = (int) DB::table('business_locations')->insertGetId(['location_id' => 'NDO2', 'name' => 'Filial de Teste', 'razao_social' => 'EMPRESA DE TESTE LTDA', 'cnpj' => '11222333000262',
        'inscricao_estadual' => '251040860', 'state' => 'SC', 'city' => 'Tubarao'] + $loc);
    DB::statement('SET FOREIGN_KEY_CHECKS=1');
    DB::table('nfe_locais_emissores')->insert(['business_id' => $this->biz, 'location_id' => $filial, 'serie_nfe' => '77', 'logradouro' => 'Rua F', 'numero' => '7', 'bairro' => 'Centro',
        'cod_municipio' => '4218707', 'cep' => '88701000', 'created_at' => now(), 'updated_at' => now()]);
    $n = ndoXml($this, ['operacao' => 'transferencia', 'local_destino' => $filial] + ndoItem($this));
    expect((string) $n->det->prod->CFOP)->toBe('5152')->and((string) $n->dest->CNPJ)->toBe('11222333000262')->and((string) $n->dest->IE)->toBe('251040860');
    expect(fn () => ndoXml($this, ['operacao' => 'transferencia', 'local_destino' => 0] + ndoItem($this)))->toThrow(RuntimeException::class, 'Escolha uma loja');
});

it('UC-FNFE-117 · complemento de preço e de ICMS levam só a diferença, com o CFOP da nota original', function () {
    ndoRegime($this, 'lucro_presumido');
    $origem = ndoOrigem($this, ['operacao' => 'futura_remessa', 'origem_id' => ndoOrigem($this, ['operacao' => 'futura_fatura', 'contact_id' => $this->contato] + ndoItem($this))->id,
        'itens' => [['n_item' => 1, 'quantidade' => 2]]]);
    // Preço: faltaram 10,00; ICMS de 17% = 1,70.
    $n = ndoXml($this, ['operacao' => 'complemento_preco', 'origem_id' => $origem->id, 'itens' => [['n_item' => 1, 'valor' => 10]]]);
    expect((string) $n->ide->finNFe)->toBe('2')->and((string) $n->det->prod->CFOP)->toBe('5117')->and((string) $n->total->ICMSTot->vNF)->toBe('10.00')
        ->and((string) $n->total->ICMSTot->vICMS)->toBe('1.70')->and((string) $n->ide->NFref->refNFe)->toBe($origem->chave_44);
    // ICMS: base que faltou 20,00; imposto 3,40; produto e total zerados.
    $n = ndoXml($this, ['operacao' => 'complemento_icms', 'origem_id' => $origem->id, 'itens' => [['n_item' => 1, 'valor' => 20]]]);
    expect((string) $n->total->ICMSTot->vNF)->toBe('0.00')->and((string) $n->total->ICMSTot->vBC)->toBe('20.00')->and((string) $n->total->ICMSTot->vICMS)->toBe('3.40')
        ->and((string) $n->pag->detPag->tPag)->toBe('90');
});

it('UC-FNFE-118 · o estorno só sai depois do prazo de cancelar, com os valores da nota e o CFOP inverso', function () {
    $origem = ndoOrigem($this, ['operacao' => 'conserto_ida', 'contact_id' => $this->contato] + ndoItem($this), ['emitido_em' => now()]);
    expect(fn () => ndoXml($this, ['operacao' => 'estorno', 'origem_id' => $origem->id]))->toThrow(RuntimeException::class, 'prazo de cancelar');
    // Passado o prazo: entrada de ajuste, mesmos valores e imposto, 5117 vira 1117.
    ndoRegime($this, 'lucro_presumido');
    $fatura = ndoOrigem($this, ['operacao' => 'futura_fatura', 'contact_id' => $this->contato] + ndoItem($this));
    $velha = ndoOrigem($this, ['operacao' => 'futura_remessa', 'origem_id' => $fatura->id, 'itens' => [['n_item' => 1, 'quantidade' => 2]]]);
    $n = ndoXml($this, ['operacao' => 'estorno', 'origem_id' => $velha->id]);
    expect((string) $n->ide->finNFe)->toBe('3')->and((string) $n->ide->tpNF)->toBe('0')->and((string) $n->ide->natOp)->toStartWith('999 - Estorno')
        ->and((string) $n->ide->NFref->refNFe)->toBe($velha->chave_44)->and((string) $n->det->prod->CFOP)->toBe('1117')
        ->and((string) $n->total->ICMSTot->vNF)->toBe('100.00')->and((string) $n->total->ICMSTot->vICMS)->toBe('17.00')->and((string) $n->pag->detPag->tPag)->toBe('90');
    expect(CatalogoDeOperacoes::cfopInverso('5405'))->toBe('1403')->and(CatalogoDeOperacoes::cfopInverso('6102'))->toBe('2102')
        ->and(fn () => CatalogoDeOperacoes::cfopInverso('5933'))->toThrow(RuntimeException::class, 'contador');
});

it('UC-FNFE-111 · a natureza da empresa com o mesmo CFOP vence o padrão', function () {
    ndoRegime($this, 'lucro_presumido');
    DB::table('nfe_operacoes_fiscais')->insert(['business_id' => $this->biz, 'nome' => 'Conserto com isenção', 'cfop' => '5915', 'ativa' => 1,
        'config_tela' => json_encode(['icms' => ['cst' => '40']]), 'created_at' => now(), 'updated_at' => now()]);
    $n = ndoXml($this, ['operacao' => 'conserto_ida', 'contact_id' => $this->contato] + ndoItem($this));
    expect((string) $n->det->imposto->ICMS->ICMS40->CST)->toBe('40')->and((string) $n->det->prod->CFOP)->toBe('5915');
});

it('UC-FNFE-119 · clicar duas vezes devolve a mesma nota, e com a função desligada nada sai', function () {
    $vezes = 0;
    $this->partialMock(NfeService::class, function ($m) use (&$vezes) {
        $m->shouldReceive('emitir')->andReturnUsing(function (int $biz, array $dados) use (&$vezes) {
            $vezes++;

            return NfeEmissao::create(['business_id' => $biz, 'modelo' => '55', 'serie' => '9', 'numero' => 987990 + $vezes, 'status' => 'autorizada', 'valor_total' => 100, 'metadata' => $dados['metadata']]);
        });
    });
    $pedido = ['operacao' => 'conserto_ida', 'contact_id' => $this->contato, 'pedido' => 'clique'] + ndoItem($this);
    $a = app(NotaDeOperacao::class)->emitir($this->biz, $pedido);
    $b = app(NotaDeOperacao::class)->emitir($this->biz, $pedido);
    expect($vezes)->toBe(1)->and($b->id)->toBe($a->id);

    FuncoesDoFiscal::definir($this->biz, []);
    expect(fn () => app(NotaDeOperacao::class)->emitir($this->biz, ['pedido' => 'outro'] + $pedido))->toThrow(RuntimeException::class, 'desligadas')
        ->and($vezes)->toBe(1);
});

it('UC-FNFE-120 · a tela busca, confere e emite só na empresa da sessão, com permissão e função ligada', function () {
    $sessao = ['business.id' => $this->biz, 'user.business_id' => $this->biz];
    $pedido = ['operacao' => 'conserto_ida', 'contact_id' => $this->contato, 'pedido' => 'tela'] + ndoItem($this);
    $this->actingAs($this->usuarioComPermissoes(['fiscal.access', 'fiscal.nfe.view']))->withSession($sessao)->postJson('/fiscal/acoes/operacoes/previa', $pedido)->assertStatus(403);

    $this->actingAs($this->usuarioComPermissoes(['fiscal.access', 'fiscal.nfe.view', 'fiscal.nfe.acoes']))->withSession($sessao);
    $this->getJson('/fiscal/nfe/operacoes?tipo=contato&q=Oficina de Teste')->assertOk()->assertJsonCount(2);

    // UC-EST-95: o valor sugerido é o custo do cadastro; sem ver o custo, a pessoa o digita.
    $sugerido = fn () => collect($this->getJson('/fiscal/nfe/operacoes?tipo=produto&q=')->assertOk()->json())->pluck('valor')->unique()->values()->all();
    expect($sugerido())->not->toBe([null]);
    app(App\Services\Suprimentos\RegrasDeSuprimentos::class)->definir($this->biz, 'custo_so_para_quem_ve', true);
    expect($sugerido())->toBe([null]);
    $semValor = $pedido;
    $semValor['itens'][0]['valor'] = 0;
    $this->postJson('/fiscal/acoes/operacoes/previa', $semValor)->assertStatus(422)->assertSee('Digite o valor de cada produto');
    $this->postJson('/fiscal/acoes/operacoes/previa', $pedido)->assertOk()
        ->assertJson(['tipo' => 'Saída', 'para' => 'Oficina de Teste Ltda', 'cfops' => ['5915'], 'total' => 100, 'icms' => 0, 'cobra' => false]);
    $this->postJson('/fiscal/acoes/operacoes/previa', ['contact_id' => 0] + $pedido)->assertStatus(422)->assertJson(['erro' => 'Escolha para quem vai a nota.']);
    $this->postJson('/fiscal/acoes/operacoes/previa', ['operacao' => 'inventada'] + $pedido)->assertStatus(422);
    expect(NfeEmissao::where('business_id', $this->biz)->where('metadata->operacao->pedido', 'tela')->count())->toBe(0);

    // A nota de origem traz os itens; a da outra empresa não aparece.
    $minha = ndoOrigem($this, ['operacao' => 'conserto_ida', 'contact_id' => $this->contato] + ndoItem($this));
    $this->getJson("/fiscal/nfe/operacoes?tipo=nota&q={$minha->numero}")->assertOk()->assertJsonPath('0.itens.0.quantidade', 2);
    $minha->forceFill(['business_id' => (int) $this->seededSupportClientTenant()->id])->save();
    $this->getJson("/fiscal/nfe/operacoes?tipo=nota&q={$minha->numero}")->assertOk()->assertJsonCount(0);

    $this->partialMock(NfeService::class)->shouldReceive('emitir')->once()->withArgs(fn ($b, $d) => $b === $this->biz && $d['nat_op'] === 'REMESSA PARA CONSERTO OU REPARO')
        ->andReturn(new NfeEmissao(['numero' => 7, 'status' => 'autorizada']));
    $this->post('/fiscal/acoes/operacoes', $pedido)->assertSessionHas('success', 'Mandar para conserto: NF-e 7 autorizada.');

    FuncoesDoFiscal::definir($this->biz, []);
    $this->postJson('/fiscal/acoes/operacoes/previa', $pedido)->assertStatus(404);
    $this->getJson('/fiscal/nfe/operacoes?tipo=contato&q=a')->assertStatus(404);
});

/** Alguém de fora do Brasil, sem CNPJ. */
function ndoExterior(object $t): int
{
    return (int) DB::table('contacts')->insertGetId(['business_id' => $t->biz, 'created_by' => EstoqueFixture::userId($t->biz), 'type' => 'both', 'name' => 'Test Trading Inc', 'is_default' => 0,
        'address_line_1' => 'Main Street', 'numero' => '10', 'created_at' => now(), 'updated_at' => now()]);
}

it('UC-FNFE-127 · exportação sai sem imposto, com o país, o local de embarque e o IBS e a CBS imunes', function () {
    ndoRegime($this, 'lucro_presumido');
    $pedido = ['operacao' => 'exportacao', 'contact_id' => ndoExterior($this), 'extra' => ['pais_codigo' => '2496', 'pais_nome' => 'Estados Unidos', 'cidade' => 'Miami', 'embarque_uf' => 'sc', 'embarque_local' => 'Porto de Imbituba']] + ndoItem($this);
    $n = ndoXml($this, $pedido);
    expect((string) $n->ide->idDest)->toBe('3')->and((string) $n->dest->enderDest->UF)->toBe('EX')->and((string) $n->dest->enderDest->cMun)->toBe('9999999')
        ->and((string) $n->dest->enderDest->cPais)->toBe('2496')->and(isset($n->dest->idEstrangeiro))->toBeTrue()->and(isset($n->dest->CNPJ))->toBeFalse()
        ->and((string) $n->det->prod->CFOP)->toBe('7102')->and((string) $n->det->imposto->ICMS->ICMS40->CST)->toBe('41')
        ->and((string) $n->det->imposto->PIS->PISNT->CST)->toBe('08')->and((string) $n->exporta->UFSaidaPais)->toBe('SC')->and((string) $n->exporta->xLocExporta)->toBe('Porto de Imbituba')
        ->and((string) $n->total->ICMSTot->vNF)->toBe('100.00')->and((string) $n->pag->detPag->vPag)->toBe('100.00');
    expect((string) ndoXml($this, ['fabricado' => true] + $pedido)->det->prod->CFOP)->toBe('7101');
    expect(fn () => ndoXml($this, ['extra' => ['embarque_uf' => 'XX'] + $pedido['extra']] + $pedido))->toThrow(RuntimeException::class, 'estado do embarque')
        ->and(fn () => ndoXml($this, ['extra' => ['pais_codigo' => '1058'] + $pedido['extra']] + $pedido))->toThrow(RuntimeException::class, 'código do país');

    ndoRegime($this, 'simples');
    expect((string) ndoXml($this, $pedido)->det->imposto->ICMS->ICMSSN102->CSOSN)->toBe('300');
});

it('UC-FNFE-128 · importação é nota de entrada com a declaração, e o ICMS entra na própria base', function () {
    ndoRegime($this, 'lucro_presumido');
    $pedido = ['operacao' => 'importacao', 'contact_id' => ndoExterior($this), 'extra' => ['pais_codigo' => '1600', 'pais_nome' => 'China', 'cidade' => 'Shenzhen', 'di_numero' => '26BR00001234567', 'di_data' => '01/12/2026',
        'di_local' => 'Itajai', 'di_uf' => 'SC', 'di_desembaraco' => '2026-12-05', 'di_via' => '1', 'di_afrmm' => '12,50', 'di_exportador' => 'EXP1'],
        'itens' => [['product_id' => $this->produto, 'quantidade' => 10, 'valor' => 100, 'extra' => ['ii' => '140,00', 'ipi' => '57,00', 'pis' => '21,00', 'cofins' => '96,50', 'despesas' => '15,50', 'icms' => '17', 'adicao' => '1', 'fabricante' => 'FAB9']]]];
    $n = ndoXml($this, $pedido);
    // Aduaneiro 1.000,00 + II 140,00 + IPI 57,00 + PIS 21,00 + COFINS 96,50 + despesas 15,50 = 1.330,00. Base 1.330,00 / 0,83 = 1.602,41; ICMS 272,41.
    // Outras despesas: 21,00 + 96,50 + 15,50 + 272,41 = 405,41. Total: 1.000,00 + 140,00 + 57,00 + 405,41 = 1.602,41, igual à base.
    $i = $n->det->imposto;
    expect((string) $n->ide->tpNF)->toBe('0')->and((string) $n->det->prod->CFOP)->toBe('3102')->and((string) $n->det->prod->DI->nDI)->toBe('26BR00001234567')->and((string) $n->det->prod->DI->dDI)->toBe('2026-12-01')
        ->and((string) $n->det->prod->DI->vAFRMM)->toBe('12.50')->and((string) $n->det->prod->DI->adi->cFabricante)->toBe('FAB9')
        ->and((string) $i->ICMS->ICMS00->vBC)->toBe('1602.41')->and((string) $i->ICMS->ICMS00->vICMS)->toBe('272.41')->and((string) $i->ICMS->ICMS00->orig)->toBe('1')
        ->and((string) $i->II->vII)->toBe('140.00')->and((string) $i->IPI->IPITrib->vIPI)->toBe('57.00')->and((string) $i->IPI->IPITrib->pIPI)->toBe('5.0000')->and((string) $i->PIS->PISOutr->vPIS)->toBe('21.00')
        ->and((string) $n->det->prod->vOutro)->toBe('405.41')->and((string) $n->total->ICMSTot->vII)->toBe('140.00')->and((string) $n->total->ICMSTot->vNF)->toBe('1602.41')
        ->and((string) $n->pag->detPag->tPag)->toBe('90');
    expect(fn () => ndoXml($this, ['extra' => ['di_numero' => ''] + $pedido['extra']] + $pedido))->toThrow(RuntimeException::class, 'DI ou da Duimp');
    $pedido['itens'][0]['extra']['icms'] = '';
    expect(fn () => ndoXml($this, $pedido))->toThrow(RuntimeException::class, 'alíquota do ICMS da importação');
});

it('UC-FNFE-129 · venda para a Zona Franca desconta o ICMS do preço e zera PIS, COFINS, IBS e CBS', function () {
    ndoRegime($this, 'lucro_presumido');
    $manaus = (int) DB::table('contacts')->insertGetId(['business_id' => $this->biz, 'created_by' => EstoqueFixture::userId($this->biz), 'type' => 'customer', 'name' => 'Loja de Teste de Manaus', 'is_default' => 0,
        'tax_number' => '99.888.777/0003-50', 'inscricao_estadual' => '063001234', 'state' => 'AM', 'city' => 'Manaus', 'city_code' => '1302603', 'address_line_1' => 'Rua M', 'numero' => '7', 'neighborhood' => 'Centro', // pii-allowlist (documento fictício)
        'zip_code' => '69005000', 'created_at' => now(), 'updated_at' => now()]);
    $pedido = ['operacao' => 'zona_franca', 'contact_id' => $manaus, 'extra' => ['suframa' => '20.0123.456']] + ndoItem($this, 2, 500);
    $n = ndoXml($this, $pedido);
    $icms = $n->det->imposto->ICMS->ICMS40;
    $desconto = (float) $icms->vICMSDeson;
    // De SC para o Amazonas a alíquota é 7%: 1.000,00 × 7% = 70,00 a descontar; o cliente paga 930,00.
    expect((string) $n->det->prod->CFOP)->toBe('6110')->and((string) $n->dest->ISUF)->toBe('200123456')->and((string) $icms->CST)->toBe('40')->and((string) $icms->motDesICMS)->toBe('7')->and((string) $icms->indDeduzDeson)->toBe('1')
        ->and($desconto)->toBe(70.0)->and((string) $n->total->ICMSTot->vICMSDeson)->toBe('70.00')->and((string) $n->total->ICMSTot->vProd)->toBe('1000.00')->and((string) $n->total->ICMSTot->vNF)->toBe('930.00')
        ->and((string) $n->pag->detPag->vPag)->toBe('930.00')->and((string) $n->det->imposto->PIS->PISNT->CST)->toBe('06');
    expect(fn () => ndoXml($this, ['contact_id' => $this->contatoPr] + $pedido))->toThrow(RuntimeException::class, 'outro estado')
        ->and(fn () => ndoXml($this, ['extra' => []] + $pedido))->toThrow(RuntimeException::class, 'SUFRAMA');
    DB::table('products')->where('id', $this->produto)->update(['origem_mercadoria' => 1]);
    expect(fn () => ndoXml($this, $pedido))->toThrow(RuntimeException::class, 'só para produto nacional');
    ndoRegime($this, 'simples');
    expect(fn () => ndoXml($this, $pedido))->toThrow(RuntimeException::class, 'No Simples');
});

it('UC-FNFE-130 · compra de produtor rural é nota de entrada com a nota dele referenciada', function () {
    $produtor = (int) DB::table('contacts')->insertGetId(['business_id' => $this->biz, 'created_by' => EstoqueFixture::userId($this->biz), 'type' => 'supplier', 'name' => 'Produtor de Teste', 'is_default' => 0,
        'tax_number' => '529.982.247-25', 'state' => 'SC', 'city' => 'Tubarao', 'city_code' => '4218707', 'address_line_1' => 'Estrada', 'numero' => 'SN', 'neighborhood' => 'Interior', 'zip_code' => '88701000', // pii-allowlist (documento fictício)
        'created_at' => now(), 'updated_at' => now()]);
    $pedido = ['operacao' => 'produtor_rural', 'contact_id' => $produtor, 'extra' => ['produtor_numero' => '321', 'produtor_serie' => '1', 'produtor_mes' => '11/2026']] + ndoItem($this);
    $n = ndoXml($this, $pedido);
    expect((string) $n->ide->tpNF)->toBe('0')->and((string) $n->det->prod->CFOP)->toBe('1102')->and((string) $n->ide->NFref->refNFP->nNF)->toBe('321')->and((string) $n->ide->NFref->refNFP->AAMM)->toBe('2611')
        ->and((string) $n->det->imposto->ICMS->ICMSSN900->CSOSN)->toBe('900')->and((string) $n->total->ICMSTot->vICMS)->toBe('0.00')->and((string) $n->total->ICMSTot->vNF)->toBe('100.00');
    ndoRegime($this, 'lucro_presumido');
    $chave = str_repeat('4226', 11);
    $n = ndoXml($this, ['extra' => ['produtor_chave' => $chave], 'fabricado' => true] + $pedido);
    expect((string) $n->det->prod->CFOP)->toBe('1101')->and((string) $n->ide->NFref->refNFe)->toBe($chave)->and((string) $n->det->imposto->ICMS->ICMS51->CST)->toBe('51');
    expect(fn () => ndoXml($this, ['extra' => ['produtor_chave' => '123']] + $pedido))->toThrow(RuntimeException::class, '44 números');
});

it('UC-FNFE-131 · em 2027 a exportação é imune, a importação calcula sobre o valor aduaneiro e a Zona Franca mostra o que foi dispensado', function () {
    ndoRegime($this, 'lucro_presumido');
    $this->travelTo('2027-03-10 10:00:00');
    DB::table('products')->where('id', $this->produto)->update(['ncm' => '77071027']);
    DB::table('nfe_fiscal_rules')->where('business_id', $this->biz)->where('ncm', '77071027')->delete();
    DB::table('nfe_fiscal_rules')->insert(['business_id' => $this->biz, 'ncm' => '77071027', 'uf_origem' => 'SC', 'uf_destino' => null, 'cfop' => '5102', 'cst' => '00', 'aliquota_icms' => 0.17, 'aliquota_pis' => 0, 'aliquota_cofins' => 0,
        'aliquota_ipi' => 0, 'cst_pis' => '08', 'cst_cofins' => '08', 'cst_ibs' => '000', 'cst_cbs' => '000', 'c_class_trib' => '000001', 'aliquota_ibs' => 0.001, 'aliquota_cbs' => 0.009, 'created_at' => now(), 'updated_at' => now()]);
    $fora = ndoExterior($this);
    $pais = ['pais_codigo' => '1600', 'pais_nome' => 'China', 'cidade' => 'Shenzhen'];
    $g = ndoXml($this, ['operacao' => 'exportacao', 'contact_id' => $fora, 'extra' => $pais + ['embarque_uf' => 'SC', 'embarque_local' => 'Itajai']] + ndoItem($this))->det->imposto->IBSCBS;
    expect((string) $g->CST)->toBe('410')->and((string) $g->cClassTrib)->toBe('410004')->and(isset($g->gIBSCBS))->toBeFalse();

    $n = ndoXml($this, ['operacao' => 'importacao', 'contact_id' => $fora, 'extra' => $pais + ['di_numero' => '1', 'di_data' => '01/03/2027', 'di_local' => 'Itajai', 'di_uf' => 'SC', 'di_desembaraco' => '02/03/2027', 'di_via' => '4', 'di_exportador' => 'E'],
        'itens' => [['product_id' => $this->produto, 'quantidade' => 1, 'valor' => 1000, 'extra' => ['ii' => '140', 'despesas' => '60', 'icms' => '17']]]]);
    // Base 1.000,00 + 140,00 + 60,00 = 1.200,00; CBS de 2027 a 10,4% = 124,80. A nota segue sem somar a CBS no total.
    expect((string) $n->det->imposto->IBSCBS->gIBSCBS->vBC)->toBe('1200.00')->and((string) $n->det->imposto->IBSCBS->gIBSCBS->gCBS->vCBS)->toBe('124.80')->and((string) $n->total->IBSCBSTot->gCBS->vCBS)->toBe('124.80')
        ->and((string) $n->total->ICMSTot->vNF)->toBe('1445.78');

    DB::table('contacts')->where('id', $this->contatoPr)->update(['state' => 'AM', 'city' => 'Manaus', 'city_code' => '1302603']);
    $g = ndoXml($this, ['operacao' => 'zona_franca', 'contact_id' => $this->contatoPr, 'extra' => ['suframa' => '200123456']] + ndoItem($this, 2, 500))->det->imposto->IBSCBS;
    // O que seria devido: 930,00 × 10,4% = 96,72.
    expect((string) $g->CST)->toBe('200')->and((string) $g->cClassTrib)->toBe('200022')->and((string) $g->gIBSCBS->gCBS->vCBS)->toBe('0.00')->and((string) $g->gIBSCBS->gCBS->gRed->pRedAliq)->toBe('100.0000')
        ->and((string) $g->gIBSCBS->gTribRegular->CSTReg)->toBe('000')->and((string) $g->gIBSCBS->gTribRegular->vTribRegCBS)->toBe('96.72');
});
