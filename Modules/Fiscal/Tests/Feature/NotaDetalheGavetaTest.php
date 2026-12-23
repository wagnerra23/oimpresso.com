<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Models\NfeEvento;
use Modules\NfeBrasil\Support\ArquivoFiscal;

uses(Tests\TestCase::class);

/**
 * UC-FNFE-88 · Itens, Eventos SEFAZ e Auditoria na gaveta da nota (`GET /fiscal/nfe/{id}/detalhe`).
 * UC-FNFE-97 · Cobrança da venda da nota, pelo contrato `CobrancaDasVendas`.
 *
 * Tenants fictícios 98 (o da sessão) e 99 (a vizinha), ADR 0358. Nunca biz=4 nem biz=1.
 * Nada aqui fala com a SEFAZ.
 */
const NDG_TAG = 'NDGFISCAL';

function ndgExigeBanco(\Tests\TestCase $t): void
{
    if (DB::connection()->getDriverName() === 'sqlite') {
        $t->markTestSkipped('SQLite-incompatível: tabelas do NfeBrasil exigem o schema MySQL (ADR 0101)');
    }
    foreach (['nfe_emissoes', 'nfe_eventos', 'activity_log'] as $tabela) {
        if (! Schema::hasTable($tabela)) {
            $t->markTestSkipped("{$tabela} ausente — rode as migrations do NfeBrasil");
        }
    }
}

function ndgNota(int $biz, int $numero, array $extra = []): NfeEmissao
{
    // SUPERADMIN: plantar o fixture das duas empresas fora do escopo é o setup do teste de isolamento
    return NfeEmissao::withoutGlobalScopes()->create($extra + [
        'business_id' => $biz, 'modelo' => '55', 'serie' => '948', 'numero' => $numero,
        'status' => 'pendente', 'cstat' => null, 'valor_total' => 30.00,
        'emitido_em' => now()->addYears(5),
        'chave_44' => str_pad($numero . NDG_TAG, 44, '0', STR_PAD_RIGHT),
    ]);
}

function ndgEvento(int $biz, int $emissaoId, string $justificativa): void
{
    NfeEvento::withoutGlobalScopes()->create([ // SUPERADMIN: fixture
        'business_id' => $biz, 'emissao_id' => $emissaoId, 'tipo' => '110110',
        'justificativa' => $justificativa, 'status' => 'autorizado', 'cstat_evento' => '135',
        'payload_json' => ['n_seq_evento' => 1],
    ]);
}

/**
 * Produto com unidade e variação. O seed da lane não cria produto, e sem ele o UC-FNFE-95 se pulava.
 *
 * @return array{produto: int, variacao: int, unidade: int}
 */
function ndgProduto(int $biz, int $uid): array
{
    $quando = ['created_at' => now(), 'updated_at' => now()];
    $unidade = (int) DB::table('units')->insertGetId($quando + [
        'business_id' => $biz, 'actual_name' => 'Unidade ' . NDG_TAG, 'short_name' => 'UN',
        'allow_decimal' => 0, 'created_by' => $uid,
    ]);
    $produto = (int) DB::table('products')->insertGetId($quando + [
        'business_id' => $biz, 'name' => 'Produto ' . NDG_TAG, 'type' => 'single', 'unit_id' => $unidade,
        'tax_type' => 'exclusive', 'sku' => 'NDG' . uniqid(), 'created_by' => $uid,
    ]);
    $grupo = (int) DB::table('product_variations')->insertGetId($quando + [
        'name' => 'DUMMY', 'product_id' => $produto, 'is_dummy' => 1,
    ]);
    $variacao = (int) DB::table('variations')->insertGetId($quando + [
        'name' => 'DUMMY', 'product_id' => $produto, 'product_variation_id' => $grupo, 'sub_sku' => 'NDG' . uniqid(),
    ]);

    return ['produto' => $produto, 'variacao' => $variacao, 'unidade' => $unidade];
}

afterEach(function () {
    if (! Schema::hasTable('nfe_emissoes')) {
        return;
    }
    $ids = NfeEmissao::withoutGlobalScopes() // SUPERADMIN: limpeza do fixture das duas empresas
        ->where('chave_44', 'like', '%' . NDG_TAG . '%')->pluck('id');
    if ($ids->isEmpty()) {
        return;
    }
    if (Schema::hasTable('nfe_eventos')) {
        NfeEvento::withoutGlobalScopes()->whereIn('emissao_id', $ids)->delete(); // SUPERADMIN: idem
    }
    if (Schema::hasTable('activity_log')) {
        DB::table('activity_log')->where('subject_type', (new NfeEmissao())->getMorphClass())
            ->whereIn('subject_id', $ids)->delete();
    }
    NfeEmissao::withoutGlobalScopes()->whereIn('id', $ids)->forceDelete(); // SUPERADMIN: idem
});

it('UC-FNFE-88 · a gaveta recebe itens do XML, eventos e a trilha da nota, só da empresa', function () {
    ndgExigeBanco($this);
    Storage::fake(ArquivoFiscal::DISCO);

    $tenant = $this->seededTenant();
    $biz = (int) $tenant->id;
    $vizinha = (int) $this->seededSupportClientTenant()->id;

    $this->actingAs($this->usuarioComPermissoes(['fiscal.access', 'fiscal.nfe.view'], $tenant));
    session(['business.id' => $biz, 'user.business_id' => $biz]);

    $xmlPath = 'nfe-brasil/' . $biz . '/notas/948-9481001.xml';
    Storage::disk(ArquivoFiscal::DISCO)->put($xmlPath, '<?xml version="1.0" encoding="UTF-8"?>'
        . '<nfeProc xmlns="http://www.portalfiscal.inf.br/nfe"><NFe><infNFe>'
        . '<det nItem="1"><prod><cProd>CAM-01</cProd><xProd>Camiseta lisa</xProd><uCom>UN</uCom>'
        . '<qCom>2.0000</qCom><vProd>59.80</vProd></prod></det>'
        . '<det nItem="2"><prod><cProd>BON-02</cProd><xProd>Bone</xProd><uCom>PC</uCom>'
        . '<qCom>1.0000</qCom><vProd>25.00</vProd></prod></det>'
        . '</infNFe></NFe></nfeProc>');

    $minha = ndgNota($biz, 9481001, ['xml_path' => $xmlPath]);
    $minha->update(['status' => 'autorizada', 'cstat' => 100]);
    ndgEvento($biz, $minha->id, 'Correcao do endereco de entrega');
    // evento gravado com a empresa vizinha apontando para a minha nota: não pode aparecer
    ndgEvento($vizinha, $minha->id, 'Evento de outra empresa ' . NDG_TAG);

    $resposta = $this->getJson('/fiscal/nfe/' . $minha->id . '/detalhe')->assertOk();

    expect($resposta->json('itensOrigem'))->toBe('xml')
        ->and($resposta->json('itens'))->toHaveCount(2)
        ->and($resposta->json('itens.0'))->toMatchArray(['nome' => 'Camiseta lisa', 'codigo' => 'CAM-01', 'qtd' => 2, 'unidade' => 'UN', 'valor' => 59.8])
        ->and($resposta->json('itens.1.valor'))->toEqual(25)
        ->and($resposta->json('eventos'))->toHaveCount(1)
        ->and($resposta->json('eventos.0'))->toMatchArray(['tipo' => 'Carta de correção', 'sequencia' => 1, 'cstat' => 135])
        ->and(collect($resposta->json('auditoria'))->pluck('acao')->all())->toContain('situação pendente → autorizada · cstat 100');
});

it('UC-FNFE-88 · nota da vizinha dá 404 e, sem fiscal.nfe.view, a rota recusa', function () {
    ndgExigeBanco($this);

    $tenant = $this->seededTenant();
    $biz = (int) $tenant->id;
    $daVizinha = ndgNota((int) $this->seededSupportClientTenant()->id, 9481002);
    $minha = ndgNota($biz, 9481003);

    $this->actingAs($this->usuarioComPermissoes(['fiscal.access', 'fiscal.nfe.view'], $tenant));
    session(['business.id' => $biz, 'user.business_id' => $biz]);

    $this->getJson('/fiscal/nfe/' . $daVizinha->id . '/detalhe')->assertNotFound();
    $this->getJson('/fiscal/nfe/' . $minha->id . '/detalhe')->assertOk()
        ->assertJsonPath('itens', [])->assertJsonPath('itensOrigem', null);

    // controle: sem a permissão da tela, a mesma nota recusa
    $this->actingAs($this->usuarioComPermissoes(['fiscal.access'], $tenant));
    $this->getJson('/fiscal/nfe/' . $minha->id . '/detalhe')->assertForbidden();
});

it('UC-FNFE-95 · nota recusada traz o cliente da venda e o produto do item; canal recusado não sai; autorizada não traz cliente', function () {
    ndgExigeBanco($this);

    $tenant = $this->seededTenant();
    $biz = (int) $tenant->id;
    $usuario = $this->usuarioComPermissoes(['fiscal.access', 'fiscal.nfe.view'], $tenant);
    $uid = (int) $usuario->id;
    $cadastro = ndgProduto($biz, $uid);

    $contato = (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => 'Cliente ' . NDG_TAG,
        'mobile' => '(48) 99999-0000', 'email' => 'cliente@exemplo.test', 'email_consent' => false,
        'created_by' => $uid, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $venda = (int) DB::table('transactions')->insertGetId([
        'business_id' => $biz, 'type' => 'sell', 'status' => 'final',
        'payment_status' => 'due', 'contact_id' => $contato, 'transaction_date' => now(),
        'final_total' => 10.00, 'invoice_no' => 'NDG-' . uniqid(), 'created_by' => $uid,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('transaction_sell_lines')->insert([
        'transaction_id' => $venda, 'product_id' => $cadastro['produto'], 'variation_id' => $cadastro['variacao'],
        'quantity' => 1, 'unit_price' => 10.00, 'unit_price_inc_tax' => 10.00, 'unit_price_before_discount' => 10.00,
        'item_tax' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);

    try {
        $this->actingAs($usuario);
        session(['business.id' => $biz, 'user.business_id' => $biz]);

        $denegada = ndgNota($biz, 9481004, ['transaction_id' => $venda]);
        $denegada->update(['status' => 'denegada', 'cstat' => 302]);
        $resposta = $this->getJson('/fiscal/nfe/' . $denegada->id . '/detalhe')->assertOk();

        expect($resposta->json('cliente'))->toBe([
            'id' => $contato, 'nome' => 'Cliente ' . NDG_TAG, 'telefone' => '(48) 99999-0000', 'email' => null,
        ])
            ->and($resposta->json('itensOrigem'))->toBe('venda')
            ->and($resposta->json('itens.0.produtoId'))->toBe($cadastro['produto']);

        // controle: a mesma nota, autorizada, não carrega contato (o banco só aceita uma nota por venda)
        $denegada->update(['status' => 'autorizada', 'cstat' => 100]);
        $this->getJson('/fiscal/nfe/' . $denegada->id . '/detalhe')->assertOk()->assertJsonPath('cliente', null);
    } finally {
        DB::table('transaction_sell_lines')->where('transaction_id', $venda)->delete();
        DB::table('transactions')->where('business_id', $biz)->where('id', $venda)->delete();
        DB::table('products')->where('business_id', $biz)->where('id', $cadastro['produto'])->delete(); // variação sai em cascata
        DB::table('units')->where('business_id', $biz)->where('id', $cadastro['unidade'])->delete();
        DB::table('contacts')->where('business_id', $biz)->where('id', $contato)->delete();
    }
});

it('UC-FNFE-97 · a gaveta traz a cobrança da venda da nota, só da empresa e sem título importado; sem contas a receber, só "restrita"', function () {
    ndgExigeBanco($this);
    if (! Schema::hasTable('fin_titulos') || ! class_exists(\Modules\Financeiro\Services\CobrancaDasVendas::class)) {
        $this->markTestSkipped('fin_titulos ausente ou Financeiro não carregado.');
    }

    $tenant = $this->seededTenant();
    $biz = (int) $tenant->id;
    $vizinha = (int) $this->seededSupportClientTenant()->id;
    $uid = (int) DB::table('users')->where('business_id', $biz)->value('id');
    // Id de venda fictício: a cobrança é lida por `origem_id`, e o título da vizinha usa o mesmo id.
    $venda = 948100000 + random_int(1, 99999);
    $vence = now()->addDays(10)->startOfDay();

    $soImportado = $venda + 100000; // venda sem título próprio, só com a coincidência do importado
    $titulo = fn (int $empresa, string $numero, float $total, float $aberto, ?int $origem = null, ?string $legado = null) => (int) DB::table('fin_titulos')->insertGetId([
        'business_id' => $empresa, 'numero' => $numero, 'tipo' => 'receber',
        'status' => $aberto > 0 ? 'aberto' : 'quitado', 'valor_total' => $total, 'valor_aberto' => $aberto,
        'moeda' => 'BRL', 'emissao' => now()->toDateString(), 'vencimento' => $vence->toDateString(),
        'competencia_mes' => now()->format('Y-m'), 'origem' => 'venda', 'origem_id' => $origem ?? $venda,
        'legacy_id' => $legado, 'created_by' => $uid ?: 1, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $ids = [
        $titulo($biz, 'NDG-' . substr(uniqid(), -8), 100.00, 40.00),
        $titulo($vizinha, 'NDGV-' . substr(uniqid(), -7), 900.00, 900.00),
        // importados do sistema antigo: `origem_id` é a linha do arquivo e só coincide com a venda (US-FIN-092)
        $titulo($biz, 'NDGL-' . substr(uniqid(), -7), 475.00, 475.00, $venda, '1-0-' . random_int(10000, 99999)),
        $titulo($biz, 'NDGL-' . substr(uniqid(), -7), 500.00, 0.00, $soImportado, '1-1-' . random_int(10000, 99999)),
    ];

    try {
        session(['business.id' => $biz, 'user.business_id' => $biz]);
        $nota = ndgNota($biz, 9481006, ['transaction_id' => $venda]);
        $semVenda = ndgNota($biz, 9481007);
        $comImportado = ndgNota($biz, 9481008, ['transaction_id' => $soImportado]);

        $this->actingAs($this->usuarioComPermissoes(['fiscal.access', 'fiscal.nfe.view', 'financeiro.contas_receber.view'], $tenant));
        $cobranca = $this->getJson('/fiscal/nfe/' . $nota->id . '/detalhe')->assertOk()->json('cobranca');

        // valor e aberto só do título da empresa: o da vizinha e o importado, com o mesmo id de venda, não somam
        expect($cobranca)->toMatchArray(['situacao' => 'aberta', 'valor' => 100, 'aberto' => 40, 'vencimento' => $vence->format('d/m/Y')])
            ->and($cobranca['titulo'])->toStartWith('NDG-')
            ->and($cobranca['href'])->toContain('/financeiro/unificado?');
        $this->getJson('/fiscal/nfe/' . $semVenda->id . '/detalhe')->assertOk()->assertJsonPath('cobranca', null);
        $this->getJson('/fiscal/nfe/' . $comImportado->id . '/detalhe')->assertOk()->assertJsonPath('cobranca', ['situacao' => 'sem_titulo']);

        // controle: sem contas a receber, a mesma nota diz só que há cobrança
        $this->actingAs($this->usuarioComPermissoes(['fiscal.access', 'fiscal.nfe.view'], $tenant));
        $this->getJson('/fiscal/nfe/' . $nota->id . '/detalhe')->assertOk()->assertJsonPath('cobranca', ['situacao' => 'restrita']);
    } finally {
        DB::table('fin_titulos')->whereIn('id', $ids)->delete();
    }
});
