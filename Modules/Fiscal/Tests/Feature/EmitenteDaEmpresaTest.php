<?php

declare(strict_types=1);

// @covers-us US-FISCAL-009 — os dados da empresa que saem na nota, preenchidos pela própria empresa.

use App\Contracts\Enderecos\BuscaCep;
use App\Transaction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Modules\NfeBrasil\Models\NfeBusinessConfig;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Services\CertificadoService;
use Modules\NfeBrasil\Services\Emitente\CadastroDoEmitente;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;
use Modules\NfeBrasil\Services\NfeService;
use NFePHP\NFe\Tools;
use Tests\Support\EstoqueFixture;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/** Empresa fictícia 98 como nasce no cadastro online: sem CNPJ, endereço nem cidade. SEFAZ e certificado de mentira. */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: a venda e a configuração fiscal vêm do schema real.');
    }
    $this->withoutVite();
    Storage::fake('local');
    Storage::fake('nfe_fiscal');
    $this->biz = (int) $this->seededTenant()->id;
    session(['user.business_id' => $this->biz, 'business.id' => $this->biz]);
    DB::table('business')->where('id', $this->biz)->update(['cnpj' => '00.000.000/0000-00', 'razao_social' => '*', 'ie' => '00000000000', 'rua' => '*', 'numero' => '*', // pii-allowlist (valor de enfeite da coluna, só zeros)
        'bairro' => '*', 'cep' => '00000-000', 'cidade_id' => null, 'regime' => 1, 'ambiente' => 2, 'is_officeimpresso' => 0]);
    DB::table('business_locations')->where('business_id', $this->biz)->update(['state' => 'SC']);
    DB::table('nfe_business_configs')->where('business_id', $this->biz)->delete();
    DB::table('nfe_business_configs')->insert(['business_id' => $this->biz, 'regime' => 'simples', 'created_at' => now(), 'updated_at' => now(),
        'tributacao_default' => json_encode(['ncm_default' => '49111090', 'cfop' => '5102', 'csosn' => '102'])]);
    DB::table('licenca_computador')->where('business_id', $this->biz)->delete();
    FuncoesDoFiscal::definir($this->biz, [CadastroDoEmitente::FUNCAO]);
    $this->cep = ['88701000' => ['Tubarao', 'SC', '4218707'], '80010000' => ['Curitiba', 'PR', '4106902']];
    app()->instance(BuscaCep::class, new class($this->cep) implements BuscaCep
    {
        public function __construct(private array $ceps) {}

        public function buscar(string $cep): ?array
        {
            [$cidade, $uf, $ibge] = $this->ceps[$cep] ?? [null, null, null];

            return $cidade === null ? null : ['logradouro' => 'Rua B', 'complemento' => '', 'bairro' => 'Centro', 'cidade' => $cidade, 'uf' => $uf, 'codigo_ibge' => $ibge];
        }
    });
    $cert = Mockery::mock(CertificadoService::class);
    $cert->shouldReceive('carregarParaSefaz')->andReturn(['pfx' => 'x', 'senha' => 'x']);
    $this->enviadas = $enviadas = new ArrayObject();
    app()->instance(NfeService::class, new NfeService($cert, function (string $config, array $c) use ($enviadas): Tools {
        $m = Mockery::mock(Tools::class);
        $m->shouldReceive('model')->andReturn(55);
        $m->shouldReceive('signNFe')->andReturnArg(0);
        $m->shouldReceive('sefazEnviaLote')->andReturnUsing(function (array $xmls) use ($enviadas) {
            $enviadas[] = $xmls[0];
            preg_match('/Id="NFe(\d{44})"/', $xmls[0], $ch);

            return '<retEnviNFe xmlns="http://www.portalfiscal.inf.br/nfe" versao="4.00"><tpAmb>2</tpAmb><cStat>104</cStat><xMotivo>Lote processado</xMotivo><protNFe versao="4.00"><infProt><cStat>100</cStat>'
                . "<xMotivo>Autorizado o uso da NF-e</xMotivo><chNFe>{$ch[1]}</chNFe><nProt>142260000000001</nProt><dhRecbto>" . now()->toIso8601String() . '</dhRecbto></infProt></protNFe></retEnviNFe>';
        });

        return $m;
    }));
});

function edeVenda(int $biz): Transaction
{
    $loc = (int) DB::table('business_locations')->where('business_id', $biz)->value('id');
    $cliente = (int) DB::table('contacts')->where('business_id', $biz)->where('name', 'Cliente de Teste')->value('id') ?: (int) DB::table('contacts')->insertGetId(['business_id' => $biz, 'created_by' => EstoqueFixture::userId($biz), 'type' => 'customer', 'name' => 'Cliente de Teste', 'is_default' => 0,
        'tax_number' => '529.982.247-25', 'state' => 'SC', 'city' => 'Tubarao', 'city_code' => '4218707', 'address_line_1' => 'Rua D', 'numero' => '5', // pii-allowlist (documento fictício)
        'neighborhood' => 'Centro', 'zip_code' => '88701000', 'created_at' => now(), 'updated_at' => now()]);
    $p = EstoqueFixture::singleProduct($biz, false);
    $id = (int) DB::table('transactions')->insertGetId(['business_id' => $biz, 'location_id' => $loc, 'contact_id' => $cliente, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'paid',
        'invoice_no' => 'EDE-' . uniqid(), 'transaction_date' => now(), 'total_before_tax' => 80, 'final_total' => 80, 'created_by' => EstoqueFixture::userId($biz), 'essentials_duration' => 0,
        'created_at' => now(), 'updated_at' => now()]);
    DB::table('transaction_sell_lines')->insert(['transaction_id' => $id, 'product_id' => $p->productId, 'variation_id' => $p->variationId(), 'quantity' => 1, 'quantity_returned' => 0,
        'unit_price' => 80, 'unit_price_inc_tax' => 80, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now()]);

    return Transaction::findOrFail($id);
}

it('UC-FCFG-30 · empresa só do online, com certificado, não emite sem os dados dela', function (string $modelo) {
    expect(fn () => app(NfeService::class)->emitirParaTransaction(edeVenda($this->biz), $modelo))->toThrow(RuntimeException::class, 'Faltam os dados da empresa');
    expect($this->enviadas)->toHaveCount(0);
})->with(['55', '65']);

const EDE_DADOS = ['cnpj' => '11.222.333/0001-81', 'razao_social' => 'EMPRESA DE TESTE LTDA', 'ie' => '251.040.852', 'rua' => 'RUA B', 'numero' => '1', 'bairro' => 'CENTRO', 'cep' => '88701-000']; // pii-allowlist (documento fictício)

function edeComo(object $t, int $biz, array $permissoes = ['fiscal.config.edit'], ?object $empresa = null): void
{
    $t->actingAs($t->usuarioComPermissoes($permissoes, $empresa))->withSession(['business.id' => $biz, 'user.business_id' => $biz]);
}

it('UC-FCFG-31 · preenchido o quadro, a NF-e e a NFC-e saem com os dados da empresa', function () {
    edeComo($this, $this->biz);
    $this->post('/fiscal/config/emitente', EDE_DADOS)->assertSessionHasNoErrors();
    app(NfeService::class)->emitirParaTransaction(edeVenda($this->biz), '55');
    app(NfeService::class)->emitirParaTransaction(edeVenda($this->biz), '65');
    expect($this->enviadas)->toHaveCount(2);
    $emit = simplexml_load_string($this->enviadas[0])->infNFe->emit;
    expect([(string) $emit->CNPJ, (string) $emit->xNome, (string) $emit->IE, (string) $emit->CRT, (string) $emit->enderEmit->cMun, (string) $emit->enderEmit->xMun, (string) $emit->enderEmit->UF, (string) $emit->enderEmit->CEP])
        ->toBe(['11222333000181', 'EMPRESA DE TESTE LTDA', '251040852', '1', '4218707', 'TUBARAO', 'SC', '88701000']); // pii-allowlist (documento fictício)

    // Salvar de novo não cria outra cidade, e a tela mostra o que ficou.
    $this->post('/fiscal/config/emitente', ['bairro' => 'OFICINAS'] + EDE_DADOS)->assertSessionHasNoErrors();
    expect(DB::table('cidades')->where('business_id', $this->biz)->where('officeimpresso_codigo', 4218707)->count())->toBe(1);
    $this->get('/fiscal/config')->assertOk()->assertInertia(fn ($p) => $p->where('emitente.bairro', 'OFICINAS')->where('emitente.cidade', 'Tubarao')->where('emitente.completo', true)->where('emitente.soLeitura', false));
});

it('UC-FCFG-32 · quem recebe os dados do programa instalado só vê, e nada muda', function (string $sinal) {
    DB::table('business')->where('id', $this->biz)->update(['razao_social' => 'DO PROGRAMA LTDA', 'is_officeimpresso' => $sinal === 'marca' ? 1 : 0]);
    if ($sinal === 'maquina') {
        DB::table('licenca_computador')->insert(['business_id' => $this->biz, 'hd' => 'TESTE', 'created_at' => now(), 'updated_at' => now()]);
    }
    $antes = DB::table('business')->where('id', $this->biz)->first();
    edeComo($this, $this->biz);
    $this->post('/fiscal/config/emitente', EDE_DADOS)->assertSessionHasErrors('cnpj');
    NfeBusinessConfig::withoutGlobalScopes()->where('business_id', $this->biz)->first()->update(['regime' => 'lucro_presumido']);
    expect(DB::table('business')->where('id', $this->biz)->first())->toEqual($antes);
    $this->get('/fiscal/config')->assertInertia(fn ($p) => $p->where('emitente.soLeitura', true)->where('emitente.razao_social', 'DO PROGRAMA LTDA'));
})->with(['marca', 'maquina']);

it('UC-FCFG-33 · desligada, sem permissão ou de outra empresa, nada é gravado', function () {
    $vizinha = $this->seededSupportClientTenant();
    $daVizinha = DB::table('business')->where('id', $vizinha->id)->first();
    edeComo($this, $this->biz, ['fiscal.access']);
    $this->post('/fiscal/config/emitente', EDE_DADOS)->assertForbidden();
    $this->get('/fiscal/config/emitente/consulta?cep=88701000')->assertForbidden();
    edeComo($this, $this->biz);
    $this->post('/fiscal/config/emitente', EDE_DADOS + ['business_id' => $vizinha->id])->assertSessionHasNoErrors();
    expect(DB::table('business')->where('id', $vizinha->id)->first())->toEqual($daVizinha);
    FuncoesDoFiscal::definir($this->biz, []);
    $this->post('/fiscal/config/emitente', EDE_DADOS)->assertNotFound();
    $this->get('/fiscal/config')->assertInertia(fn ($p) => $p->where('emitente', null));
});

it('UC-FCFG-34 · dado que a SEFAZ recusaria não é gravado, e a tela diz por quê', function (array $troca, string $campo) {
    edeComo($this, $this->biz);
    $this->post('/fiscal/config/emitente', $troca + EDE_DADOS)->assertSessionHasErrors($campo);
    expect(DB::table('business')->where('id', $this->biz)->value('razao_social'))->toBe('*');
})->with([
    'CNPJ errado' => [['cnpj' => '11.222.333/0001-80'], 'cnpj'], // pii-allowlist (documento fictício e inválido)
    'CNPJ com letras' => [['cnpj' => '12.ABC.345/01DE-35'], 'cnpj'],
    'sem inscrição' => [['ie' => 'ISENTO'], 'ie'],
    'CEP que não existe' => [['cep' => '99999-999'], 'cep'],
    'CEP de outro estado' => [['cep' => '80010-000'], 'cep'],
    'rua vazia' => [['rua' => ''], 'rua'],
]);

it('UC-FCFG-34 · CNPJ diferente do certificado é recusado; filial com o mesmo certificado passa', function () {
    \Modules\NfeBrasil\Models\NfeCertificado::withoutGlobalScopes()->where('business_id', $this->biz)->delete();
    DB::table('nfe_certificados')->insert(['business_id' => $this->biz, 'uuid' => (string) \Illuminate\Support\Str::uuid(), 'cnpj_titular' => '11222333000262', 'ativo' => 1, // pii-allowlist (documento fictício)
        'valido_ate' => now()->addYear(), 'created_at' => now(), 'updated_at' => now()]);
    edeComo($this, $this->biz);
    $this->post('/fiscal/config/emitente', ['cnpj' => '11.444.777/0001-61'] + EDE_DADOS)->assertSessionHasErrors('cnpj'); // pii-allowlist (documento fictício)
    $this->post('/fiscal/config/emitente', EDE_DADOS)->assertSessionHasNoErrors();
});

function edeNota(int $biz, string $status, int $numero = 990001): void
{
    if (str_starts_with($status, 'nfse:')) {
        DB::table('nfse_emissoes')->insert(['business_id' => $biz, 'rps_numero' => (string) $numero, 'competencia' => now()->toDateString(), 'tomador_nome' => 'Cliente de Teste', 'lc116_codigo' => '13.05', 'descricao' => 'Teste',
            'valor_servicos' => 1, 'aliquota_iss' => 0, 'valor_iss' => 0, 'status' => substr($status, 5), 'idempotency_key' => 'EDE-' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);

        return;
    }
    NfeEmissao::create(['business_id' => $biz, 'modelo' => '55', 'serie' => '1', 'numero' => $numero, 'status' => $status, 'valor_total' => 1, 'emitido_em' => now()]);
}

it('UC-FCFG-34 · empresa que já emitiu não troca de CNPJ', function (string $status) {
    edeComo($this, $this->biz);
    $this->post('/fiscal/config/emitente', EDE_DADOS)->assertSessionHasNoErrors();
    edeNota($this->biz, $status);
    $this->post('/fiscal/config/emitente', ['cnpj' => '11.444.777/0001-61'] + EDE_DADOS)->assertSessionHasErrors('cnpj'); // pii-allowlist (documento fictício)
    $this->post('/fiscal/config/emitente', ['rua' => 'RUA NOVA'] + EDE_DADOS)->assertSessionHasNoErrors();
    expect(DB::table('business')->where('id', $this->biz)->first(['cnpj', 'rua']))->toEqual((object) ['cnpj' => '11222333000181', 'rua' => 'RUA NOVA']); // pii-allowlist (documento fictício)
})->with(['autorizada', 'cancelada', 'contingencia', 'enviando', 'erro_envio', 'pendente', 'denegada', 'inutilizada', 'nfse:processando', 'nfse:emitida', 'nfse:cancelada']);

it('UC-FCFG-34 · nota recusada, ou nota de outra empresa, não prende o CNPJ digitado errado', function () {
    edeComo($this, $this->biz);
    $this->post('/fiscal/config/emitente', EDE_DADOS)->assertSessionHasNoErrors();
    edeNota($this->biz, 'rejeitada');
    edeNota($this->biz, 'nfse:erro');
    edeNota($this->biz, 'nfse:rascunho', 990002);
    edeNota((int) $this->seededSupportClientTenant()->id, 'autorizada');
    $this->post('/fiscal/config/emitente', ['cnpj' => '11.444.777/0001-61'] + EDE_DADOS)->assertSessionHasNoErrors(); // pii-allowlist (documento fictício)
});

it('UC-FCFG-34 · estado da loja escrito de outro jeito vira a sigla, e estado diferente nunca é trocado', function (string $escrito, ?string $fica) {
    DB::table('business_locations')->where('business_id', $this->biz)->update(['state' => $escrito]);
    edeComo($this, $this->biz);
    $r = $this->post('/fiscal/config/emitente', EDE_DADOS);
    $fica === null ? $r->assertSessionHasErrors('cep') : $r->assertSessionHasNoErrors();
    expect(DB::table('business_locations')->where('business_id', $this->biz)->orderBy('id')->value('state'))->toBe($fica ?? $escrito);
})->with([
    'vazio' => ['', 'SC'], 'minúsculo' => ['sc', 'SC'], 'por extenso' => ['Santa Catarina', 'SC'], 'sem acento e maiúsculo' => ['SANTA  CATARINA', 'SC'],
    'outro por extenso' => ['Paraná', null], 'outro minúsculo' => ['pr', null], 'não dá para saber' => ['Sul', null],
]);

it('UC-FCFG-34 · CNPJ que está em outra empresa gera aviso, sem dizer qual, e vazio não gera', function () {
    $aviso = fn () => CadastroDoEmitente::ler($this->biz)['cnpjRepetido'];
    expect($aviso())->toBeFalse();
    edeComo($this, $this->biz);
    $this->post('/fiscal/config/emitente', EDE_DADOS)->assertSessionHasNoErrors();
    expect($aviso())->toBeFalse();
    DB::table('business')->where('id', $this->seededSupportClientTenant()->id)->update(['cnpj' => EDE_DADOS['cnpj']]);
    expect($aviso())->toBeTrue();
});

it('UC-FCFG-35 · o regime da nota acompanha o escolhido na Tributação, e o Simples acima do limite fica', function () {
    $regime = fn () => (int) DB::table('business')->where('id', $this->biz)->value('regime');
    $config = NfeBusinessConfig::withoutGlobalScopes()->where('business_id', $this->biz)->first();
    $config->update(['regime' => 'lucro_presumido']);
    expect($regime())->toBe(3);
    $config->update(['regime' => 'simples']);
    expect($regime())->toBe(1);
    DB::table('business')->where('id', $this->biz)->update(['regime' => 2]);
    $config->update(['regime' => 'mei']);
    expect($regime())->toBe(2);
    FuncoesDoFiscal::definir($this->biz, []);
    DB::table('business')->where('id', $this->biz)->update(['regime' => 1]);
    $config->update(['regime' => 'lucro_real']);
    expect($regime())->toBe(1); // desligada: como hoje
});

it('UC-FCFG-31 · buscar pelo CNPJ ou pelo CEP preenche e não grava', function () {
    Http::preventStrayRequests();
    Http::fake(['brasilapi.com.br/*' => Http::response(['razao_social' => 'EMPRESA DE TESTE LTDA', 'cep' => '88701000', 'logradouro' => 'RUA B', 'numero' => '1', 'bairro' => 'CENTRO', 'municipio' => 'TUBARAO', 'uf' => 'SC'])]);
    edeComo($this, $this->biz);
    $this->getJson('/fiscal/config/emitente/consulta?cnpj=11.222.333/0001-81')->assertOk() // pii-allowlist (documento fictício)
        ->assertExactJson(['razao_social' => 'EMPRESA DE TESTE LTDA', 'rua' => 'RUA B', 'numero' => '1', 'bairro' => 'CENTRO', 'cep' => '88701000', 'cidade' => 'Tubarao', 'uf' => 'SC']);
    $this->getJson('/fiscal/config/emitente/consulta?cep=88701000')->assertOk()->assertJsonPath('cidade', 'Tubarao');
    $this->getJson('/fiscal/config/emitente/consulta?cep=99999999')->assertNotFound();
    expect(DB::table('business')->where('id', $this->biz)->value('razao_social'))->toBe('*');
});

it('UC-FCFG-35 · salvar o endereço, ou gravar a Tributação pela primeira vez, não rebaixa o regime normal', function () {
    $regime = fn () => (int) DB::table('business')->where('id', $this->biz)->value('regime');
    DB::table('business')->where('id', $this->biz)->update(['regime' => 3]);
    edeComo($this, $this->biz);
    $this->post('/fiscal/config/emitente', EDE_DADOS)->assertSessionHasNoErrors();
    expect($regime())->toBe(3);
    NfeBusinessConfig::withoutGlobalScopes()->where('business_id', $this->biz)->delete();
    $this->post('/fiscal/config/emitente', ['rua' => 'RUA NOVA'] + EDE_DADOS)->assertSessionHasNoErrors();
    $config = NfeBusinessConfig::create(['business_id' => $this->biz, 'regime' => 'simples', 'tributacao_default' => ['ncm_default' => '49111090']]);
    expect($regime())->toBe(3);
    $config->update(['tributacao_default' => ['ncm_default' => '48211000']]);
    expect($regime())->toBe(3);

    // Quem já tinha escolhido Presumido antes de a função ligar sai como regime normal; o contrário não acontece.
    DB::table('nfe_business_configs')->where('business_id', $this->biz)->update(['regime' => 'lucro_presumido']);
    DB::table('business')->where('id', $this->biz)->update(['regime' => 1]);
    $this->post('/fiscal/config/emitente', EDE_DADOS)->assertSessionHasNoErrors();
    expect($regime())->toBe(3);
});
