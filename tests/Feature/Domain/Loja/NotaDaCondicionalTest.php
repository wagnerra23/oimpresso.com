<?php

declare(strict_types=1);
// Cobre UC-VLOJ-650 a UC-VLOJ-659 (nota de remessa e de retorno da condicional, em rascunho).

use App\Contracts\Fiscal\Nulo\SemRascunhosDeNota;
use App\Contracts\Fiscal\RascunhosDeNota;
use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;
use Tests\Support\NotaDaLojaFixture as Fiscal;

/**
 * Pelas rotas que a tela chama: saída, acerto, cancelamento e a tela do Fiscal. A SEFAZ é dublê; o XML da prévia é o de verdade.
 *
 * CONTA À MÃO: leva 3 P e 1 M a 80,00 = 320,00 na nota da saída. Voltam 1 P e 1 M = 160,00 na nota de retorno. Ficam 2 P = 160,00 na
 * entrada simbólica, e a venda é de 160,00. Segundo caminho: retorno + simbólica = saída (160 + 160 = 320).
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady() || ! Schema::hasTable('nfe_rascunhos') || ! Schema::hasTable('loja_notas')) {
        $this->markTestSkipped('Schema UltimatePOS MySQL com NfeBrasil ausente.');
    }
    CaixaDaLoja::semRede();
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->viz = (int) $this->seededSupportClientTenant()->id;
    DB::table('business')->whereIn('id', [$this->biz, $this->viz])->update(['common_settings' => null]);
    Fiscal::pacote([$this->biz => true, $this->viz => true]);
    Fiscal::empresa($this->biz, Fiscal::cnpj('11222333', '0001'));
    $this->regras = app(RegrasDaLoja::class);
    $this->regras->definir($this->biz, 'condicional', true);
    $this->regras->definir($this->biz, 'nota_da_condicional', true);
    $this->loja = EstoqueFixture::locationId($this->biz, '-NDC');
    $this->quem = $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'sell.delete', 'purchase.delete', 'fiscal.access', 'fiscal.nfe.view', 'fiscal.nfe.acoes'], $empresa);
    $this->cliente = CaixaDaLoja::cliente($this->biz);
    DB::table('contacts')->where('id', $this->cliente)->update(['tax_number' => '52998224725', 'address_line_1' => 'Rua Tres', 'neighborhood' => 'Centro', 'city' => 'Tubarao', 'state' => 'SC', 'zip_code' => '88700000']); // pii-allowlist
    CaixaDaLoja::entrar($this, $this->quem);
    $this->peca = CaixaDaLoja::peca($this->biz, ['P', 'M'], 80.0, [$this->loja => 5.0]);
    $v = fn (int $i) => (int) $this->peca->variations[$i]['variation_id'];
    $this->sair = function (array $qtds = [0 => 3, 1 => 1]) use ($v): int {
        return (int) $this->postJson('/vendas/condicionais', ['contact_id' => $this->cliente, 'location_id' => $this->loja, 'devolver_ate' => now()->addDays(3)->toDateString(),
            'itens' => array_map(fn ($i, $q) => ['variation_id' => $v($i), 'quantidade' => $q, 'preco_unitario' => 80], array_keys($qtds), $qtds)])->assertOk()->json('remessa.id');
    };
    /** @param array<int, array{0: float, 1: float}> $linhas tamanho => [ficou, voltou] */
    $this->acertar = fn (int $id, array $linhas = [0 => [2, 1], 1 => [0, 1]]) => (int) $this->postJson("/vendas/condicionais/{$id}/acerto", ['forma' => 'dinheiro',
        'itens' => array_map(fn ($i, $l) => ['item_id' => (int) DB::table('consignacao_remessa_itens')->where('remessa_id', $id)->where('variation_id', $v($i))->value('id'), 'vendeu' => $l[0], 'volta' => $l[1]],
            array_keys($linhas), $linhas)])->assertOk()->json('ocorrencia.id');
    $this->rascunho = fn (string $origem, int $id) => DB::table('nfe_rascunhos')->where('business_id', $this->biz)->where('origem', $origem)->where('origem_id', $id)->first();
    $this->ver = fn (string $origem, int $id) => $this->getJson('/fiscal/rascunhos/'.($this->rascunho)($origem, $id)->id)->assertOk()->json();
    $this->transmitir = fn (string $origem, int $id) => $this->postJson('/fiscal/rascunhos/'.($this->rascunho)($origem, $id)->id.'/transmitir');
    $this->gaveta = fn (int $id) => $this->withHeaders(['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => file_exists(public_path('build-inertia/manifest.json')) ? md5_file(public_path('build-inertia/manifest.json')) : '1'])->get('/vendas/condicionais?ver='.$id)->assertOk()->json('props');
    $this->emissoes = fn () => DB::table('nfe_emissoes')->where('business_id', $this->biz)->where('metadata', 'like', '%rascunho%')->count();
});

it('UC-VLOJ-650 · a peça sai e a nota de demonstração nasce em rascunho, sem transmitir nada', function () {
    $id = ($this->sair)();
    $r = ($this->rascunho)('condicional_saida', $id);
    expect([$r->situacao, $r->tipo, (float) $r->valor, $r->cfop, json_decode($r->pendencias, true)])->toBe(['rascunho', 'demonstracao', 320.0, '5912', []])
        ->and(($this->emissoes)())->toBe(0);

    $nota = ($this->ver)('condicional_saida', $id);
    expect($nota['natureza'])->toBe('REMESSA PARA DEMONSTRACAO')->and($nota['texto'])->toContain('Imposto suspenso nos termos do Ajuste Sinief 02/2018')
        ->and($nota['icms'])->toEqual(0)->and(array_sum(array_column($nota['itens'], 'total')))->toEqual(320.0)
        ->and(array_sum(array_map(fn ($i) => $i['quantidade'] * $i['unitario'], $nota['itens'])))->toEqual(320.0);
    // O CPF não é copiado para o rascunho.
    expect((string) json_encode($r))->not->toContain('52998224725'); // pii-allowlist

    // O XML de verdade, pela prévia: saída (tpNF 1), CSOSN 400, sem imposto e sem pagamento.
    $dados = app(\Modules\NfeBrasil\Services\Rascunho\MontadorDeRascunho::class)->montar(\Modules\NfeBrasil\Models\NfeRascunho::findOrFail($r->id))['dados'];
    $xml = app(\Modules\NfeBrasil\Services\NfeService::class)->previaXml($this->biz, $dados);
    foreach (['<tpNF>1</tpNF>', '<CFOP>5912</CFOP>', '<CSOSN>400</CSOSN>', '<vNF>320.00</vNF>', '<vICMS>0.00</vICMS>', '<tPag>90</tPag>'] as $trecho) {
        expect($xml)->toContain($trecho);
    }
});

it('UC-VLOJ-651 · no acerto, a nota do que voltou e a do que ficou somam a da saída, e citam a chave dela', function () {
    Fiscal::semSefaz();
    $id = ($this->sair)();
    $acerto = ($this->acertar)($id);
    [$volta, $ficou] = [($this->rascunho)('condicional_volta', $acerto), ($this->rascunho)('condicional_simbolica', $acerto)];
    expect([(float) $volta->valor, $volta->cfop, (float) $ficou->valor, $ficou->cfop])->toBe([160.0, '1913', 160.0, '1913'])
        ->and((float) $volta->valor + (float) $ficou->valor)->toBe((float) ($this->rascunho)('condicional_saida', $id)->valor)
        ->and((float) DB::table('transactions')->where('contact_id', $this->cliente)->where('type', 'sell')->sum('final_total'))->toBe(160.0);

    // Sem a nota da saída transmitida, a de volta não sai.
    expect((string) ($this->transmitir)('condicional_volta', $acerto)->assertStatus(422)->json('message'))->toContain('Transmita antes a nota da saída');
    ($this->transmitir)('condicional_saida', $id)->assertOk();
    ($this->transmitir)('condicional_volta', $acerto)->assertOk();
    ($this->transmitir)('condicional_simbolica', $acerto)->assertOk();
    $chave = DB::table('nfe_emissoes')->where('id', ($this->rascunho)('condicional_saida', $id)->nfe_emissao_id)->value('chave_44');
    expect(array_column(Fiscal::$enviadas, 'tp_nf'))->toBe([1, 0, 0])->and([Fiscal::$enviadas[1]['ref_nfe'], Fiscal::$enviadas[2]['ref_nfe']])->toBe([$chave, $chave])
        ->and(Fiscal::$enviadas[0])->not->toHaveKey('ref_nfe')->and(Fiscal::$enviadas[2]['inf_cpl'])->toContain('Entrada simbolica');
});

it('UC-VLOJ-652 · acerto parcial faz uma nota por vez, e acerto só com venda não faz nota de volta', function () {
    $id = ($this->sair)();
    $um = ($this->acertar)($id, [0 => [1, 0]]);      // ficou 1 P: 80,00 só no papel
    $dois = ($this->acertar)($id, [0 => [0, 2], 1 => [0, 1]]); // voltaram 2 P e 1 M: 240,00
    expect(($this->rascunho)('condicional_volta', $um))->toBeNull()->and((float) ($this->rascunho)('condicional_simbolica', $um)->valor)->toBe(80.0)
        ->and((float) ($this->rascunho)('condicional_volta', $dois)->valor)->toBe(240.0)->and(($this->rascunho)('condicional_simbolica', $dois))->toBeNull()
        ->and((float) DB::table('nfe_rascunhos')->where('business_id', $this->biz)->where('origem', '<>', 'condicional_saida')->sum('valor'))->toBe(320.0);
    // Clicar de novo em "Preparar nota" não cria outra.
    $antes = DB::table('nfe_rascunhos')->where('business_id', $this->biz)->count();
    $this->postJson("/vendas/condicionais/{$id}/nota")->assertOk()->assertJsonCount(3, 'notas');
    expect(DB::table('nfe_rascunhos')->where('business_id', $this->biz)->count())->toBe($antes);
});

it('UC-VLOJ-653 · cliente de outro estado leva 6.912 e volta em 2.913; contribuinte emite a própria nota de retorno', function () {
    DB::table('contacts')->where('id', $this->cliente)->update(['state' => 'PR', 'city' => 'Curitiba']);
    $id = ($this->sair)([0 => 2]);
    $acerto = ($this->acertar)($id, [0 => [0, 1]]);
    expect([($this->rascunho)('condicional_saida', $id)->cfop, ($this->rascunho)('condicional_volta', $acerto)->cfop])->toBe(['6912', '2913']);

    DB::table('contacts')->where('id', $this->cliente)->update(['ind_ie_dest' => 1, 'inscricao_estadual' => '1234567890']);
    $outro = ($this->acertar)($id, [0 => [0, 1]]);
    expect(($this->rascunho)('condicional_volta', $outro))->toBeNull();
    expect((string) collect(($this->gaveta)($id)['detalhe']['fiscal']['notas'])->firstWhere('situacao', 'fora')['texto'])->toContain('quem emite a nota de retorno');
});

it('UC-VLOJ-654 · avisa do prazo de 60 dias, e depois dele a nota de volta sem imposto não sai', function () {
    Fiscal::semSefaz();
    $id = ($this->sair)();
    expect(($this->gaveta)($id)['notasVencendo'])->toBe([])->and(($this->gaveta)($id)['detalhe']['fiscal']['prazo']['dias'])->toBe(60);
    ($this->transmitir)('condicional_saida', $id)->assertOk();
    $nota = (int) ($this->rascunho)('condicional_saida', $id)->nfe_emissao_id;

    $emitidaHa = fn (int $dias) => DB::table('nfe_emissoes')->where('id', $nota)->update(['emitido_em' => now()->subDays($dias)]);
    $emitidaHa(55);
    expect(array_column(($this->gaveta)($id)['notasVencendo'], 'dias', 'id'))->toBe([$id => 5]);
    $emitidaHa(61);
    $props = ($this->gaveta)($id);
    expect($props['notasVencendo'][0]['dias'])->toBe(-1)->and($props['notasVencendo'][0]['texto'])->toContain('Passou dos 60 dias');
    $acerto = ($this->acertar)($id, [0 => [0, 3], 1 => [0, 1]]);
    expect((string) ($this->transmitir)('condicional_volta', $acerto)->assertStatus(422)->json('message'))->toContain('depois de 60 dias')->and(Fiscal::$enviadas)->toHaveCount(1);
    // No último dia ainda vale.
    $emitidaHa(60);
    ($this->transmitir)('condicional_volta', $acerto)->assertOk();
});

it('UC-VLOJ-655 · sem módulo, sem pacote ou sem cadastro fiscal a condicional segue, e a tela diz o que falta', function (string $caso, string $texto) {
    match ($caso) {
        'módulo' => app()->bind(RascunhosDeNota::class, SemRascunhosDeNota::class),
        'pacote' => Fiscal::pacote([$this->biz => false]),
        'tributação' => DB::table('nfe_business_configs')->where('business_id', $this->biz)->delete(),
        'CNPJ' => DB::table('business')->where('id', $this->biz)->update(['cnpj' => '00.000.000/0000-00']), // pii-allowlist (documento fictício)
    };
    $id = ($this->sair)();
    expect(EstoqueFixture::currentStock($this->peca, 0, $this->loja))->toBe(2.0)->and(($this->rascunho)('condicional_saida', $id))->toBeNull();
    $nota = ($this->gaveta)($id)['detalhe']['fiscal']['notas'][0];
    expect([$nota['situacao'], $nota['texto']])->toBe(['falta', $texto]);
    ($this->acertar)($id);
    expect(EstoqueFixture::currentStock($this->peca, 0, $this->loja))->toBe(3.0)->and(DB::table('nfe_rascunhos')->where('business_id', $this->biz)->count())->toBe(0);
})->with([
    ['módulo', 'O módulo de nota fiscal não está ligado nesta instalação.'],
    ['pacote', 'O plano da empresa não tem o módulo Fiscal.'],
    ['tributação', 'A tributação da empresa ainda não foi configurada (Fiscal › Tributação).'],
    ['CNPJ', 'A empresa está sem CNPJ no cadastro (Fiscal › Certificado).'],
]);

it('UC-VLOJ-656 · cadastro incompleto deixa o rascunho parado; completar e conferir de novo libera', function () {
    DB::table('contacts')->where('id', $this->cliente)->update(['tax_number' => null, 'cpf_cnpj' => null]);
    $id = ($this->sair)();
    expect(json_decode(($this->rascunho)('condicional_saida', $id)->pendencias, true))->toBe(['O cliente está sem CPF ou CNPJ no cadastro.'])
        ->and(($this->gaveta)($id)['detalhe']['fiscal']['notas'][0]['situacao'])->toBe('incompleta');
    // Sem o bairro também não sai, e a pendência diz o que falta (UC-FNFE-154).
    DB::table('contacts')->where('id', $this->cliente)->update(['tax_number' => '52998224725', 'neighborhood' => null]); // pii-allowlist
    $this->postJson("/vendas/condicionais/{$id}/nota")->assertOk()->assertJsonPath('notas.0.situacao', 'incompleta');
    expect(json_decode(($this->rascunho)('condicional_saida', $id)->pendencias, true))->toBe(['Complete o cadastro do cliente: falta o bairro.']);
    DB::table('contacts')->where('id', $this->cliente)->update(['neighborhood' => 'Centro']);
    $this->postJson("/vendas/condicionais/{$id}/nota")->assertOk()->assertJsonPath('notas.0.situacao', 'pronta');

    // Loja com CNPJ próprio e sem cadastro de emissora não sai com o CNPJ da matriz.
    Fiscal::loja($this->biz, $this->loja, Fiscal::cnpj('11222333', '0002'), 'SC', '2', false);
    $this->postJson("/vendas/condicionais/{$id}/nota")->assertOk()->assertJsonPath('notas.0.situacao', 'incompleta');
    expect(json_decode(($this->rascunho)('condicional_saida', $id)->pendencias, true)[0])->toContain('ainda não está cadastrada como emissora');
});

it('UC-VLOJ-657 · desfazer leva o rascunho junto; com a nota transmitida, a condicional não se desfaz', function () {
    Fiscal::semSefaz();
    $id = ($this->sair)();
    $acerto = ($this->acertar)($id);
    $this->postJson("/vendas/condicionais/acertos/{$acerto}/cancelar", ['motivo' => 'Contagem errada'])->assertOk();
    expect([($this->rascunho)('condicional_volta', $acerto)->situacao, ($this->rascunho)('condicional_simbolica', $acerto)->situacao, ($this->rascunho)('condicional_saida', $id)->situacao])
        ->toBe(['descartado', 'descartado', 'rascunho']);

    ($this->transmitir)('condicional_saida', $id)->assertOk();
    expect((string) $this->postJson("/vendas/condicionais/{$id}/cancelar")->assertStatus(422)->json('mensagem'))->toContain('já foi transmitida')
        ->and(EstoqueFixture::currentStock($this->peca, 0, $this->loja))->toBe(2.0);
    $outro = ($this->acertar)($id);
    ($this->transmitir)('condicional_volta', $outro)->assertOk();
    $this->postJson("/vendas/condicionais/acertos/{$outro}/cancelar", ['motivo' => 'Contagem errada'])->assertStatus(422);

    // Cancelada na SEFAZ, a trava solta.
    DB::table('nfe_emissoes')->where('id', ($this->rascunho)('condicional_volta', $outro)->nfe_emissao_id)->update(['status' => 'cancelada']);
    expect(collect(($this->gaveta)($id)['detalhe']['fiscal']['notas'])->firstWhere('situacao', 'cancelada')['texto'] ?? null)->toContain('foi cancelada');
    $this->postJson("/vendas/condicionais/acertos/{$outro}/cancelar", ['motivo' => 'Contagem errada'])->assertOk();
});

it('UC-VLOJ-658 · só o clique da pessoa transmite, uma vez só; recusada pela SEFAZ, continua na lista', function () {
    $lista = fn () => array_column($this->withHeaders(['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => file_exists(public_path('build-inertia/manifest.json')) ? md5_file(public_path('build-inertia/manifest.json')) : '1'])->get('/fiscal/rascunhos')->assertOk()->json('props.rascunhos'), 'titulo');
    Fiscal::semSefaz('rejeitada');
    $id = ($this->sair)();
    expect($lista())->toHaveCount(1)->and(($this->emissoes)())->toBe(0);
    expect((string) ($this->transmitir)('condicional_saida', $id)->assertStatus(422)->json('message'))->toContain('Recusa de teste')->and($lista())->toHaveCount(1);

    Fiscal::semSefaz();
    ($this->transmitir)('condicional_saida', $id)->assertOk()->assertJson(['status' => 'autorizada']);
    ($this->transmitir)('condicional_saida', $id)->assertNotFound(); // segundo clique
    expect(Fiscal::$enviadas)->toHaveCount(1)->and($lista())->toBe([])->and(Fiscal::$enviadas[0])->not->toHaveKey('transaction_id');
    // Preparar de novo não mexe na que já saiu.
    $this->postJson("/vendas/condicionais/{$id}/nota")->assertOk()->assertJsonPath('notas.0.situacao', 'emitida');
    expect(($this->rascunho)('condicional_saida', $id)->situacao)->toBe('emitida');

    // Quem só vê não transmite nem descarta.
    $outra = ($this->sair)([0 => 1]);
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes(['fiscal.access', 'fiscal.nfe.view'], $this->seededTenant()));
    ($this->ver)('condicional_saida', $outra);
    foreach (['transmitir', 'descartar'] as $acao) {
        $this->postJson('/fiscal/rascunhos/'.($this->rascunho)('condicional_saida', $outra)->id."/{$acao}")->assertForbidden();
    }
});

it('UC-VLOJ-659 · [T0] chave desligada é como antes; a empresa vizinha não vê nem transmite', function () {
    $id = ($this->sair)();
    $rascunho = (int) ($this->rascunho)('condicional_saida', $id)->id;
    $this->regras->definir($this->viz, 'condicional', true);
    $this->regras->definir($this->viz, 'nota_da_condicional', true);
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'fiscal.access', 'fiscal.nfe.view', 'fiscal.nfe.acoes'], $this->seededSupportClientTenant()));
    $this->getJson("/fiscal/rascunhos/{$rascunho}")->assertNotFound();
    $this->postJson("/fiscal/rascunhos/{$rascunho}/transmitir")->assertNotFound();
    $this->postJson("/vendas/condicionais/{$id}/nota")->assertNotFound();

    $this->regras->definir($this->biz, 'nota_da_condicional', false);
    CaixaDaLoja::entrar($this, $this->quem);
    $antes = DB::table('loja_notas')->count();
    $outra = ($this->sair)([0 => 1]);
    $props = ($this->gaveta)($outra);
    expect(DB::table('loja_notas')->count())->toBe($antes)->and(($this->rascunho)('condicional_saida', $outra))->toBeNull()
        ->and($props)->not->toHaveKey('notasVencendo')->and($props['detalhe'])->not->toHaveKey('fiscal');
    $this->flushHeaders();
    CaixaDaLoja::entrar($this, $this->quem);
    $this->postJson("/vendas/condicionais/{$outra}/nota")->assertNotFound();
    $this->get('/fiscal/rascunhos')->assertNotFound();
});
