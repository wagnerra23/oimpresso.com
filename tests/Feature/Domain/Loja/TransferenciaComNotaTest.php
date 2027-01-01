<?php

declare(strict_types=1);
// Cobre UC-VLOJ-660 a UC-VLOJ-667 (transferência entre CNPJs da mesma empresa, com nota em rascunho).

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\CaixaDaLoja;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\EstoqueFixture;
use Tests\Support\NotaDaLojaFixture as Fiscal;

/**
 * Pelas rotas das telas de transferência, de recebimento e do Fiscal. A SEFAZ é dublê; o XML da prévia é o de verdade.
 *
 * CONTA À MÃO: vão 4 P a 10,00 e 2 M a 12,50, pelo custo: 40,00 + 25,00 = 65,00. Com outro estado e levando o crédito a 12%:
 * 4,80 + 3,00 = 7,80. Segundo caminho: a soma quantidade × custo das linhas da transferência gravada.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady() || ! Schema::hasTable('nfe_rascunhos') || ! Schema::hasTable('loja_notas')) {
        $this->markTestSkipped('Schema UltimatePOS MySQL com NfeBrasil ausente.');
    }
    CaixaDaLoja::semRede();
    $this->empresa = $this->seededTenant();
    $this->vizinha = $this->seededSupportClientTenant();
    $this->biz = (int) $this->empresa->id;
    DB::table('business')->whereIn('id', [$this->biz, $this->vizinha->id])->update(['common_settings' => null]);
    Fiscal::pacote([$this->biz => true, (int) $this->vizinha->id => true]);
    Fiscal::empresa($this->biz, Fiscal::cnpj('11222333', '0001'));
    $this->a = EstoqueFixture::locationId($this->biz, '-TCN-A-'.uniqid());
    $this->b = EstoqueFixture::locationId($this->biz, '-TCN-B-'.uniqid());
    Fiscal::loja($this->biz, $this->a, Fiscal::cnpj('11222333', '0002'), 'SC', '2');
    Fiscal::loja($this->biz, $this->b, Fiscal::cnpj('11222333', '0003'), 'SC', '3');
    $this->grade = EstoqueFixture::variableProduct($this->biz, 2);
    Lojas::abastecer($this->grade, 0, $this->a, 10);
    Lojas::abastecer($this->grade, 1, $this->a, 6);
    $this->regras = app(RegrasDaLoja::class);
    $this->regras->definir($this->biz, 'transferencia_com_nota', true);
    $this->gerente = $this->usuarioComPermissoes(['access_all_locations', 'purchase.create', 'purchase.update', 'purchase.view', 'purchase.delete', 'view_purchase_price', 'fiscal.access', 'fiscal.nfe.view',
        'fiscal.nfe.acoes'], $this->empresa);
    Lojas::entrar($this, $this->gerente);

    $this->corpo = function (array $itens, string $status): array {
        $c = Lojas::transferencia($this->grade, $itens, $this->a, $this->b, $status);
        foreach ($c['products'] as $i => $p) {
            $c['products'][$i]['unit_price'] = $p['variation_id'] === $this->grade->variations[0]['variation_id'] ? '10' : '12.5';
        }
        $c['final_total'] = array_sum(array_map(fn ($p) => (float) $p['quantity'] * (float) $p['unit_price'], $c['products']));

        return $c;
    };
    $this->enviar = function (string $status = 'in_transit', array $itens = [0 => 4, 1 => 2]): int {
        $this->post('/stock-transfers', ($this->corpo)($itens, $status));
        expect(session('status.success'))->toBe(1, 'a transferência não gravou: '.json_encode(session('status'), JSON_UNESCAPED_UNICODE));

        return (int) DB::table('transactions')->where('business_id', $this->biz)->where('type', 'sell_transfer')->where('location_id', $this->a)->max('id');
    };
    $this->editar = function (int $id, array $itens): mixed {
        $corpo = ($this->corpo)($itens, 'in_transit');
        $linhas = DB::table('transaction_sell_lines')->where('transaction_id', $id)->pluck('id', 'variation_id');
        foreach ($corpo['products'] as $i => $p) {
            if (isset($linhas[$p['variation_id']])) {
                $corpo['products'][$i]['transaction_sell_lines_id'] = $linhas[$p['variation_id']];
            }
        }
        $this->put("/stock-transfers/{$id}", $corpo);

        return session('status.success');
    };
    $this->situacao = fn (int $id, string $status) => $this->postJson("/stock-transfers/update-status/{$id}", ['status' => $status]);
    $this->rascunho = fn (int $id) => DB::table('nfe_rascunhos')->where('business_id', $this->biz)->where('origem', 'transferencia')->where('origem_id', $id)->get();
    $this->ver = fn (int $id) => $this->getJson('/fiscal/rascunhos/'.($this->rascunho)($id)[0]->id)->assertOk()->json();
    $this->transmitir = fn (int $id) => $this->postJson('/fiscal/rascunhos/'.($this->rascunho)($id)[0]->id.'/transmitir');
    /** A linha desta transferência na tela "Notas de transferência"; nulo = não aparece. */
    $this->naTela = fn (int $id) => collect(paginaTcn($this, '/loja/notas-de-transferencia')['transferencias'])->firstWhere('id', $id);
    $this->contar = function (int $id, array $chegou) {
        $linhas = DB::table('transaction_sell_lines')->where('transaction_id', $id)->pluck('id', 'variation_id');

        return $this->postJson("/loja/receber-transferencias/{$id}", ['linhas' => collect($chegou)
            ->map(fn ($q, $i) => ['linha' => (int) $linhas[$this->grade->variations[$i]['variation_id']], 'chegou' => $q])->values()->all()]);
    };
});

/** As props da página, como a tela recebe. */
function paginaTcn(object $t, string $url): array
{
    $manifesto = public_path('build-inertia/manifest.json');

    return $t->withHeaders(['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => file_exists($manifesto) ? md5_file($manifesto) : '1'])->get($url)->assertOk()->json('props');
}

it('UC-VLOJ-660 · a transferência sai e a nota de transferência nasce em rascunho, pelo custo, uma vez só', function () {
    $id = ($this->enviar)();
    $r = ($this->rascunho)($id);
    $gravado = (float) DB::table('transaction_sell_lines')->where('transaction_id', $id)->selectRaw('SUM(quantity * unit_price) as t')->value('t');
    expect($r)->toHaveCount(1)->and([$r[0]->situacao, $r[0]->tipo, (float) $r[0]->valor, $r[0]->cfop, json_decode($r[0]->pendencias, true)])->toBe(['rascunho', 'transferencia', 65.0, '5152', []])
        ->and($gravado)->toBe(65.0)
        ->and(DB::table('nfe_emissoes')->where('business_id', $this->biz)->where('metadata', 'like', '%rascunho%')->count())->toBe(0);

    $nota = ($this->ver)($id);
    expect($nota['natureza'])->toBe('TRANSFERENCIA DE MERCADORIA MESMO TITULAR')->and($nota['destinatario'])->toBe('Loja Ficticia 3')->and($nota['icms'])->toEqual(0)
        ->and($nota['texto'])->toContain('Convenio ICMS n. 109/24')->toContain('LC 87/1996')
        ->and(array_map(fn ($i) => [$i['quantidade'], $i['unitario'], $i['total']], $nota['itens']))->toEqual([[4, 10, 40], [2, 12.5, 25]]);

    // Na tela da loja, a nota certa; preparar de novo não faz outra.
    $linha = ($this->naTela)($id);
    expect([$linha['nota']['situacao'], $linha['nota']['cfop'], $linha['cnpj_origem'], $linha['cnpj_destino']])->toBe(['pronta', '5152', '11.222.333/0002-62', '11.222.333/0003-43']); // pii-allowlist (documento fictício)
    $this->postJson("/loja/notas-de-transferencia/{$id}")->assertOk()->assertJsonPath('nota.situacao', 'pronta');
    expect(($this->rascunho)($id))->toHaveCount(1);
});

it('UC-VLOJ-661 · mesmo CNPJ não tem nota; raiz diferente não é transferência, e a tela explica', function () {
    DB::table('business_locations')->where('id', $this->b)->update(['cnpj' => Fiscal::cnpj('11222333', '0002')]);
    $mesmo = ($this->enviar)();
    expect(($this->rascunho)($mesmo))->toHaveCount(0)->and(($this->naTela)($mesmo))->toBeNull();

    DB::table('business_locations')->where('id', $this->b)->update(['cnpj' => Fiscal::cnpj('44555666', '0001')]);
    $outra = ($this->enviar)('in_transit', [0 => 1]);
    $linha = ($this->naTela)($outra);
    expect(($this->rascunho)($outra))->toHaveCount(0)->and($linha['nota']['situacao'])->toBe('fora')
        ->and($linha['nota']['texto'])->toContain('empresas diferentes')->toContain('É venda')
        ->and(DB::table('transactions')->where('id', $outra)->value('status'))->toBe('in_transit'); // a peça vai do mesmo jeito
});

it('UC-VLOJ-662 · a nota acompanha a edição, a volta para pendente e a exclusão', function () {
    $pendente = ($this->enviar)('pending', [0 => 1]);
    expect(($this->rascunho)($pendente))->toHaveCount(0);
    ($this->situacao)($pendente, 'in_transit')->assertOk();
    expect((float) ($this->rascunho)($pendente)[0]->valor)->toBe(10.0);

    // 3 P e 2 M: 30,00 + 25,00 = 55,00.
    $id = ($this->enviar)();
    expect(($this->editar)($id, [0 => 3, 1 => 2]))->toBe(1)->and(($this->rascunho)($id))->toHaveCount(1)->and((float) ($this->rascunho)($id)[0]->valor)->toBe(55.0);
    ($this->situacao)($id, 'pending')->assertOk();
    expect(($this->rascunho)($id)[0]->situacao)->toBe('descartado');
    ($this->situacao)($id, 'in_transit')->assertOk();
    expect([($this->rascunho)($id)[0]->situacao, (float) ($this->rascunho)($id)[0]->valor])->toBe(['rascunho', 55.0]);

    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->delete("/stock-transfers/{$id}")->assertJson(['success' => 1]);
    expect(($this->rascunho)($id)[0]->situacao)->toBe('descartado');
});

it('UC-VLOJ-663 · com a nota transmitida, a transferência não muda, não volta nem some; cancelada a nota, solta', function () {
    Fiscal::semSefaz();
    $id = ($this->enviar)();
    ($this->transmitir)($id)->assertOk();
    $enviada = Fiscal::$enviadas[0];
    expect(Fiscal::$enviadas)->toHaveCount(1)->and([$enviada['dets'][0]['cfop'], $enviada['valor_total'], $enviada['serie'], $enviada['location_id']])->toEqual(['5152', 65.0, '2', $this->a]);

    expect(($this->editar)($id, [0 => 1, 1 => 2]))->not->toBe(1);
    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->delete("/stock-transfers/{$id}")->assertJson(['success' => 0]);
    ($this->situacao)($id, 'pending')->assertJson(['success' => 0]);
    expect((float) DB::table('transaction_sell_lines')->where('transaction_id', $id)->sum('quantity'))->toBe(6.0)->and(($this->naTela)($id)['nota']['situacao'])->toBe('emitida');
    // Concluir segue livre.
    ($this->situacao)($id, 'completed')->assertJson(['success' => 1]);

    DB::table('nfe_emissoes')->where('id', ($this->rascunho)($id)[0]->nfe_emissao_id)->update(['status' => 'cancelada']);
    expect(($this->naTela)($id)['nota']['situacao'])->toBe('cancelada');
    $this->flushHeaders()->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->delete("/stock-transfers/{$id}")->assertJson(['success' => 1]); // a tela antiga, sem o X-Inertia que a leitura acima deixou
});

it('UC-VLOJ-664 · quem recebe confere com a nota: a falta fica escrita, e a nota não muda', function () {
    $this->regras->definir($this->biz, 'receber_conferindo', true);
    $id = ($this->enviar)();
    $chegando = collect(paginaTcn($this, '/loja/receber-transferencias')['chegando'])->firstWhere('id', $id);
    expect($chegando['nota']['situacao'])->toBe('pronta');

    $frase = (string) ($this->contar)($id, [0 => 3, 1 => 2])->assertOk()->json('nota');
    expect($frase)->toContain('Não confere com a nota')->toContain('a nota diz 4 e chegaram 3')->and((float) ($this->rascunho)($id)[0]->valor)->toBe(65.0);
    $conferencia = ($this->naTela)($id)['nota']['conferencia'];
    expect([$conferencia['na_nota'], $conferencia['chegou'], $conferencia['contada'], count($conferencia['diferencas'])])->toEqual([6, 5, true, 1]);
    // A falta é outro documento: não ganha nota.
    $falta = (int) DB::table('transferencia_faltas')->where('transferencia_id', $id)->value('falta_transferencia_id');
    expect(($this->rascunho)($falta))->toHaveCount(0)->and(($this->naTela)($falta))->toBeNull();

    $certa = ($this->enviar)('in_transit', [0 => 2]);
    ($this->contar)($certa, [0 => 2])->assertOk()->assertJsonPath('nota', 'Confere com a nota.');
});

it('UC-VLOJ-665 · recebida sem contar, a conferência diz que ninguém contou', function () {
    $id = ($this->enviar)();
    ($this->situacao)($id, 'completed')->assertJson(['success' => 1]);
    $nota = ($this->naTela)($id)['nota'];
    expect([$nota['situacao'], $nota['conferencia']['contada'], $nota['conferencia']['diferencas']])->toBe(['pronta', false, []])->and((float) ($this->rascunho)($id)[0]->valor)->toBe(65.0);
});

it('UC-VLOJ-666 · outro estado: 6.152; no regime normal a pessoa escolhe levar o crédito, até a alíquota interestadual', function () {
    Fiscal::empresa($this->biz, Fiscal::cnpj('11222333', '0001'), 3);
    DB::table('business_locations')->where('id', $this->b)->update(['state' => 'PR', 'city' => 'Curitiba']);
    $id = ($this->enviar)();
    $r = ($this->rascunho)($id)[0];
    $antes = ($this->ver)($id);
    expect([$r->cfop, $antes['icms'], $antes['podeLevarCredito'], $antes['levarCredito']])->toEqual(['6152', 0, true, false]);

    // Sem a alíquota do par cadastrada, avisa em vez de inventar.
    DB::table('nfe_icms_uf')->where('business_id', $this->biz)->delete();
    $this->postJson("/fiscal/rascunhos/{$r->id}/credito", ['levar' => true])->assertOk();
    expect(implode(' ', ($this->ver)($id)['pendencias']))->toContain('interestadual de SC para PR');

    DB::table('nfe_icms_uf')->insert(['business_id' => $this->biz, 'uf_origem' => 'SC', 'uf_destino' => 'PR', 'aliquota_interestadual' => 0.12, 'created_at' => now(), 'updated_at' => now()]);
    $this->postJson("/fiscal/rascunhos/{$r->id}/credito", ['levar' => true])->assertOk();
    $com = ($this->ver)($id);
    expect([$com['icms'], $com['valor'], $com['pendencias']])->toEqual([7.8, 65.0, []])->and(array_column($com['itens'], 'icms'))->toEqual([4.8, 3])
        ->and($com['texto'])->toContain('Credito de ICMS transferido: R$ 7,80');

    Fiscal::semSefaz();
    ($this->transmitir)($id)->assertOk();
    expect(Fiscal::$enviadas[0]['dets'][0]['icms'])->toMatchArray(['cst_csosn' => '90', 'vbc' => 40.0, 'picms' => 12.0, 'vicms' => 4.8]);
});

it('UC-VLOJ-667 · [T0] chave desligada é como antes; a empresa vizinha e a loja de fora não alcançam', function () {
    $this->regras->definir($this->biz, 'transferencia_com_nota', false);
    $antes = ($this->enviar)('in_transit', [0 => 1]);
    expect(($this->rascunho)($antes))->toHaveCount(0)->and(DB::table('loja_notas')->where('business_id', $this->biz)->where('origem_id', $antes)->count())->toBe(0);
    $this->get('/loja/notas-de-transferencia')->assertNotFound();

    // Ligada depois: a que saiu antes aparece sem nota, e a pessoa prepara.
    $this->regras->definir($this->biz, 'transferencia_com_nota', true);
    expect(($this->naTela)($antes)['nota'])->toBeNull();
    $this->postJson("/loja/notas-de-transferencia/{$antes}")->assertOk()->assertJsonPath('nota.situacao', 'pronta');

    $terceira = EstoqueFixture::locationId($this->biz, '-TCN-C-'.uniqid());
    Lojas::entrar($this, Lojas::daLoja($this->usuarioComPermissoes(['purchase.view', 'purchase.create'], $this->empresa), [$terceira]));
    expect(($this->naTela)($antes))->toBeNull();
    $this->postJson("/loja/notas-de-transferencia/{$antes}")->assertNotFound();

    $this->regras->definir((int) $this->vizinha->id, 'transferencia_com_nota', true);
    Lojas::entrar($this, $this->usuarioComPermissoes(['access_all_locations', 'purchase.view', 'purchase.create', 'fiscal.access', 'fiscal.nfe.view', 'fiscal.nfe.acoes'], $this->vizinha));
    expect(paginaTcn($this, '/loja/notas-de-transferencia')['transferencias'])->toBe([]);
    $this->postJson("/loja/notas-de-transferencia/{$antes}")->assertNotFound();
    $this->getJson('/fiscal/rascunhos/'.($this->rascunho)($antes)[0]->id)->assertNotFound();
});
