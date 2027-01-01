<?php
// @covers-us US-SELL-084

declare(strict_types=1);

use App\Http\Controllers\SellsV3Controller;
use App\Services\Sells\ProntidaoDaVendaParaFaturar;
use App\Services\Sells\RecebimentoDaVenda;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\Support\EstoqueFixture;

/**
 * Pronto para faturar e receber, na gaveta da venda (US-SELL-084) — `GET /sells/{id}/faturar-receber`,
 * `ProntidaoDaVendaParaFaturar`, `RecebimentoDaVenda` e o botão "Receber", que chama a baixa do Financeiro.
 *
 * Âncora: o pedido do núcleo da gráfica na Venda V3, frente F4 (2026-12-13): checklist em português com
 * onde arrumar (OS do PCP prontas, entregue, dados fiscais do cliente, natureza fiscal, local com série,
 * certificado A1) mais o aviso "Nota fiscal emitida manualmente: emissão automática desligada"; ao lado,
 * o a receber lido de `fin_titulos` e "Receber" pela baixa que já existe. Contrato: Sells/Index.casos.md
 * UC-SH-10..17.
 *
 * ⚠️ Eixo VALOR (só leitura, mas o número mostrado é dinheiro). Venda de 3 × 20,00 = 60,00.
 *   título aberto de 60,00 → a receber 60,00 · recebido 0,00
 *   baixa parcial de 25,00 pelo Financeiro → em aberto 60,00 − 25,00 = 35,00 · recebido 25,00 (à mão)
 *   2º caminho: a soma das baixas gravadas pelo Financeiro (fin_titulo_baixas) = 25,00.
 * Tenants: 98 (canônico, ADR 0358) × outro business semeado. Nunca biz=4.
 * Não roda local (proibicoes.md): lane sells-pest.yml (MySQL).
 */
uses(DatabaseTransactions::class);

function sfrUsuario(int $bizId, array $permissoes): User
{
    $id = DB::table('users')->insertGetId([
        'first_name' => 'SFR', 'username' => 'sfr_'.uniqid(), 'password' => bcrypt('ci'),
        'business_id' => $bizId, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $user = User::findOrFail($id);
    foreach ($permissoes as $p) {
        Permission::findOrCreate($p, 'web');
        $user->givePermissionTo($p);
    }
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    return User::findOrFail($id);
}

/** Requisição como em produção: a sessão é montada pelo SetSessionData a partir do usuário. */
function sfrGet($t, User $user, int $vendaId)
{
    session()->forget(['user', 'business']);

    return $t->actingAs($user)->getJson("/sells/{$vendaId}/faturar-receber", ['X-Requested-With' => 'XMLHttpRequest']);
}

/** CPF/CNPJ de teste gerado na hora (só dígitos, tamanho certo; sem literal no fonte). */
function sfrDocumento(int $tamanho): string
{
    $doc = '9';
    while (strlen($doc) < $tamanho) {
        $doc .= (string) random_int(0, 9);
    }

    return $doc;
}

/** Cliente com os dados que a NF-e lê; `$sobrescreve` tira ou troca campos. */
function sfrCliente(int $bizId, int $userId, array $sobrescreve = []): int
{
    return (int) DB::table('contacts')->insertGetId(array_merge([
        'business_id' => $bizId, 'type' => 'customer', 'name' => 'Cliente SFR '.uniqid(), 'contact_id' => 'SFR-'.uniqid(),
        'mobile' => '', 'tax_number' => sfrDocumento(11), 'address_line_1' => 'Rua de Teste', 'neighborhood' => 'Centro', 'city' => 'Cidade Teste',
        'state' => 'SC', 'zip_code' => '88000000', 'is_default' => 0, 'created_by' => $userId,
        'created_at' => now(), 'updated_at' => now(),
    ], $sobrescreve));
}

/** Título a receber da venda, inserido como o Financeiro o deixaria. */
function sfrTitulo(int $bizId, int $vendaId, int $userId, float $total, float $aberto, string $vencimento, string $status = 'aberto'): int
{
    return (int) DB::table('fin_titulos')->insertGetId([
        'business_id' => $bizId, 'numero' => 'SFR-'.substr(uniqid(), -8), 'tipo' => 'receber', 'status' => $status,
        'valor_total' => $total, 'valor_aberto' => $aberto, 'moeda' => 'BRL', 'emissao' => now()->toDateString(),
        'vencimento' => $vencimento, 'competencia_mes' => now()->format('Y-m'), 'origem' => 'venda', 'origem_id' => $vendaId,
        'created_by' => $userId, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** O módulo fiscal respondendo o que o teste pede, no lugar da emissão de verdade. */
function sfrEmitirAceita(array $recusas = ['55' => [], '65' => []]): void
{
    foreach ([\Modules\NfeBrasil\Services\Venda\RecusasDoEmitirNfeBrasil::class, \Modules\NFSe\Services\RecusasDoEmitirNfse::class] as $fonte) {
        app()->instance($fonte, new class($recusas) implements \App\Contracts\Fiscal\RecusasDoEmitir
        {
            public function __construct(private array $recusas) {}

            public function daVenda(int $businessId, int $transactionId, array $botoes): array
            {
                return array_intersect_key($this->recusas, array_flip($botoes));
            }
        });
    }
}

/** @return array<string, array<string, mixed>> */
function sfrItens(array $prontidao): array
{
    return collect($prontidao['itens'])->keyBy('chave')->all();
}

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente — roda na lane sells-pest.yml / CT 100.');
    }
    $this->biz = EstoqueFixture::businessId();
    expect($this->biz)->toBe(98);
    $this->outra = EstoqueFixture::secondBusinessId();
    if ($this->outra === null) {
        $this->markTestSkipped('Lane sem 2º business semeado — contrato entre empresas não exercitável.');
    }
    expect($this->outra)->not->toBe(4);

    $this->dono = EstoqueFixture::userId($this->biz);
    $this->loc = EstoqueFixture::locationId($this->biz, '-SFR');
    $this->produto = EstoqueFixture::singleProduct($this->biz, false);
    $venda = EstoqueFixture::saleWithLine($this->produto, 0, $this->loc, 3.0, 20.0); // 60,00
    $this->venda = (int) $venda['transaction_id'];
    $this->linha = (int) $venda['sell_line_id'];
    $this->cliente = sfrCliente($this->biz, $this->dono);
    DB::table('transactions')->where('id', $this->venda)->update(['payment_status' => 'due', 'contact_id' => $this->cliente]);

    $this->prontidao = app(ProntidaoDaVendaParaFaturar::class);
    $this->recebimento = app(RecebimentoDaVenda::class);
    $this->vendedor = sfrUsuario($this->biz, ['direct_sell.view']);
});

it('UC-SH-10 · o checklist diz o que falta, cada linha com onde arrumar, e fica pronto quando nada falta', function () {
    // Orçamento sem entrega, sem natureza e sem certificado: as linhas dizem o que falta e onde.
    DB::table('transactions')->where('id', $this->venda)->update(['status' => 'quotation', 'shipping_status' => null]);
    if (Schema::hasTable('nfe_certificados')) {
        DB::table('nfe_certificados')->where('business_id', $this->biz)->update(['ativo' => 0]);
    }
    $r = $this->prontidao->daVenda($this->biz, $this->venda);
    $i = sfrItens($r);
    expect($r['pronto'])->toBeFalse()
        ->and($i['venda_final']['ok'])->toBeFalse()
        ->and($i['entregue']['ok'])->toBeFalse()
        ->and($i['entregue']['informativo'])->toBeTrue() // entrega não impede a nota: é aviso (UC-SH-35)
        ->and($i['certificado']['ok'])->toBeFalse()
        ->and($i['certificado']['informativo'])->toBeFalse()
        ->and($i['cliente_fiscal']['ok'])->toBeTrue();
    foreach ($r['itens'] as $item) {
        if (! $item['ok']) {
            expect(($item['onde'] ?? '').($item['acao']['label'] ?? ''))->not->toBeEmpty("a linha {$item['chave']} diz onde arrumar");
        }
    }
    expect($r['faltam'])->toBe(count(array_filter($r['itens'], fn ($x) => ! $x['ok'] && ! $x['informativo'])));

    // A linha da nota manual está sempre lá, é aviso e não conta como falta.
    expect($i['emissao_manual']['texto'])->toBe('Nota fiscal emitida manualmente: emissão automática desligada.')
        ->and($i['emissao_manual']['informativo'])->toBeTrue()
        ->and(RecebimentoDaVenda::emissaoLigada($this->biz))->toBeFalse();

    // Arrumado: venda final, entregue, natureza decidida, certificado válido → pronto.
    DB::table('transactions')->where('id', $this->venda)->update(['status' => 'final', 'shipping_status' => 'delivered']);
    if (! Schema::hasTable('nfe_naturezas_produto') || ! Schema::hasTable('nfe_certificados')) {
        // Sem o módulo fiscal as duas linhas dizem isso e o checklist não fica pronto.
        $i = sfrItens($this->prontidao->daVenda($this->biz, $this->venda));
        expect($i['natureza']['texto'] . $i['certificado']['texto'])->toContain('módulo fiscal não está instalado');

        return;
    }
    DB::table('nfe_naturezas_produto')->insert(['business_id' => $this->biz, 'product_id' => $this->produto->productId,
        'natureza' => 'mercadoria', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('nfe_certificados')->insert(['business_id' => $this->biz, 'cnpj_titular' => sfrDocumento(14),
        'valido_ate' => now()->addYear()->toDateString(), 'ativo' => 1, 'created_at' => now(), 'updated_at' => now()]);
    // Quem diz se a nota sai é o Emitir (UC-SH-35, provado com a emissão de verdade no módulo fiscal). Aqui ele aceita as duas.
    sfrEmitirAceita();

    $r = $this->prontidao->daVenda($this->biz, $this->venda);
    expect($r['pronto'])->toBeTrue()->and($r['faltam'])->toBe(0)->and($r['resumo'])->toBe('Tudo certo para emitir a nota.');
    foreach ($r['itens'] as $item) {
        expect($item['ok'])->toBeTrue("linha {$item['chave']}")
            ->and($item['onde'])->toBeNull();
    }
});

it('UC-SH-33 [T0] · a emissão automática só aparece ligada com a chave do sistema e a desta empresa', function () {
    if (! Schema::hasColumn('nfe_business_configs', 'auto_emission_enabled')) {
        $this->markTestSkipped('Sem o módulo fiscal nesta lane.');
    }
    $empresa = fn (int $biz, bool $ligada) => DB::table('nfe_business_configs')->updateOrInsert(['business_id' => $biz],
        ['regime' => 'simples', 'tributacao_default' => '{"ncm_default":"49111090"}', 'auto_emission_enabled' => $ligada, 'created_at' => now(), 'updated_at' => now()]);
    $texto = fn () => sfrItens($this->prontidao->daVenda($this->biz, $this->venda))['emissao_manual']['texto'];
    $desligada = 'Nota fiscal emitida manualmente: emissão automática desligada.';

    config(['nfebrasil.auto_emission_on_sell_completed' => true]);
    $empresa($this->biz, false);
    $empresa($this->outra, true);
    expect($texto())->toBe($desligada);
    $empresa($this->biz, true);
    expect($texto())->toBe('Emissão automática da nota ligada nesta empresa.');
    config(['nfebrasil.auto_emission_on_sell_completed' => false]);
    expect($texto())->toBe($desligada);
});

it('UC-SH-11 · a linha da produção só aparece com OS do PCP e fica pronta com todas as OS concluídas', function () {
    $semOs = sfrItens($this->prontidao->daVenda($this->biz, $this->venda));
    expect($semOs)->not->toHaveKey('os_producao');
    if (! Schema::hasTable('pcp_ordens')) {
        return; // Produção fora desta lane: venda sem OS, sem linha — o que já foi conferido acima.
    }

    $proc = DB::table('sale_processes')->insertGetId(['business_id' => $this->biz, 'key' => 'sfr_os_'.uniqid(),
        'name' => 'OS SFR', 'created_at' => now(), 'updated_at' => now()]);
    $etapa = fn (string $key) => (int) DB::table('sale_process_stages')->insertGetId(['process_id' => $proc, 'key' => $key,
        'name' => $key, 'created_at' => now(), 'updated_at' => now()]);
    [$emProducao, $concluida, $cancelada] = [$etapa('em_producao'), $etapa('concluida'), $etapa('cancelada')];
    // Um produto por linha: no MySQL a venda não aceita o mesmo produto+variação duas vezes (uk_tsl_dup_prevent).
    $novaLinha = function (): array {
        $produto = EstoqueFixture::singleProduct($this->biz, false);
        $id = (int) DB::table('transaction_sell_lines')->insertGetId(['transaction_id' => $this->venda,
            'product_id' => $produto->productId, 'variation_id' => $produto->variations[0]['variation_id'],
            'quantity' => 1, 'unit_price' => 0, 'unit_price_inc_tax' => 0, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now()]);

        return [$id, $produto->productId];
    };
    [$linha2, $produto2] = $novaLinha();
    [$linha3, $produto3] = $novaLinha();
    $os = fn (int $linha, int $produtoId, int $etapaId) => (int) DB::table('pcp_ordens')->insertGetId(['business_id' => $this->biz,
        'transaction_id' => $this->venda, 'transaction_sell_line_id' => $linha, 'product_id' => $produtoId,
        'quantidade' => 1, 'current_stage_id' => $etapaId, 'created_at' => now(), 'updated_at' => now()]);
    $a = $os($this->linha, $this->produto->productId, $concluida);
    $b = $os($linha2, $produto2, $emProducao);
    $os($linha3, $produto3, $cancelada); // cancelada não conta

    $i = sfrItens($this->prontidao->daVenda($this->biz, $this->venda));
    expect($i['os_producao']['ok'])->toBeFalse()
        ->and($i['os_producao']['texto'])->toBe('Produção por terminar: 1 de 2 OS prontas.')
        ->and($i['os_producao']['link'])->toBe('/producao/painel');

    DB::table('pcp_ordens')->where('id', $b)->update(['current_stage_id' => $concluida]);
    $i = sfrItens($this->prontidao->daVenda($this->biz, $this->venda));
    expect($i['os_producao']['ok'])->toBeTrue()
        ->and($i['os_producao']['texto'])->toBe('OS de produção prontas (2 de 2).');
    expect($a)->toBeGreaterThan(0);
});

it('UC-SH-12 · dados fiscais do cliente: o que falta aparece por nome, com o cadastro para arrumar', function () {
    $semDados = sfrCliente($this->biz, $this->dono, ['tax_number' => null, 'zip_code' => '880', 'state' => 'Santa Cat.']);
    DB::table('transactions')->where('id', $this->venda)->update(['contact_id' => $semDados]);
    $i = sfrItens($this->prontidao->daVenda($this->biz, $this->venda));
    expect($i['cliente_fiscal']['ok'])->toBeFalse()
        ->and($i['cliente_fiscal']['texto'])->toBe('Faltam dados fiscais do cliente: CPF/CNPJ, UF, CEP.')
        ->and($i['cliente_fiscal']['link'])->toBe("/contacts/{$semDados}/edit");
    // O estado por extenso serve: a nota leva a sigla (UC-FNFE-154).
    DB::table('contacts')->where('id', $semDados)->update(['state' => 'Santa Catarina']);
    expect(sfrItens($this->prontidao->daVenda($this->biz, $this->venda))['cliente_fiscal']['texto'])->toBe('Faltam dados fiscais do cliente: CPF/CNPJ, CEP.');

    // Contribuinte (ind_ie_dest = 1) sem inscrição estadual.
    $contribuinte = sfrCliente($this->biz, $this->dono, ['tax_number' => sfrDocumento(14), 'ind_ie_dest' => 1, 'inscricao_estadual' => null, 'ie' => null]);
    DB::table('transactions')->where('id', $this->venda)->update(['contact_id' => $contribuinte]);
    expect(sfrItens($this->prontidao->daVenda($this->biz, $this->venda))['cliente_fiscal']['texto'])
        ->toBe('Faltam dados fiscais do cliente: inscrição estadual (cliente contribuinte).');

    // Consumidor final não serve para a nota.
    $cf = sfrCliente($this->biz, $this->dono, ['is_default' => 1]);
    DB::table('transactions')->where('id', $this->venda)->update(['contact_id' => $cf]);
    expect(sfrItens($this->prontidao->daVenda($this->biz, $this->venda))['cliente_fiscal']['ok'])->toBeFalse();

    // Cliente completo.
    DB::table('transactions')->where('id', $this->venda)->update(['contact_id' => $this->cliente]);
    expect(sfrItens($this->prontidao->daVenda($this->biz, $this->venda))['cliente_fiscal']['ok'])->toBeTrue();
});

it('UC-SH-13 · entregue vale pela entrega marcada ou pela etapa Entregue do processo da venda', function () {
    DB::table('transactions')->where('id', $this->venda)->update(['shipping_status' => 'shipped']);
    $i = sfrItens($this->prontidao->daVenda($this->biz, $this->venda));
    expect($i['entregue']['ok'])->toBeFalse()->and($i['entregue']['onde'])->not->toBeEmpty();

    DB::table('transactions')->where('id', $this->venda)->update(['shipping_status' => 'delivered']);
    expect(sfrItens($this->prontidao->daVenda($this->biz, $this->venda))['entregue']['ok'])->toBeTrue();

    $proc = DB::table('sale_processes')->insertGetId(['business_id' => $this->biz, 'key' => 'sfr_venda_'.uniqid(),
        'name' => 'Venda SFR', 'created_at' => now(), 'updated_at' => now()]);
    $entregue = DB::table('sale_process_stages')->insertGetId(['process_id' => $proc, 'key' => 'entregue', 'name' => 'Entregue',
        'created_at' => now(), 'updated_at' => now()]);
    DB::table('transactions')->where('id', $this->venda)->update(['shipping_status' => null, 'current_stage_id' => $entregue]);
    expect(sfrItens($this->prontidao->daVenda($this->biz, $this->venda))['entregue']['ok'])->toBeTrue();
});

it('UC-SH-14 · natureza fiscal, local com série e certificado A1 dizem o que falta e onde', function () {
    // Local apontando para uma série de outra empresa e sem série padrão: falta a série.
    $serieAlheia = (int) DB::table('invoice_schemes')->insertGetId(['business_id' => $this->outra, 'name' => 'SFR-ALHEIA',
        'scheme_type' => 'blank', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('invoice_schemes')->where('business_id', $this->biz)->update(['is_default' => 0]);
    DB::table('business_locations')->where('id', $this->loc)->update(['invoice_scheme_id' => $serieAlheia]);
    $i = sfrItens($this->prontidao->daVenda($this->biz, $this->venda));
    expect($i['local_serie']['ok'])->toBeFalse()->and($i['local_serie']['link'])->toBe('/invoice-schemes');
    // Nas três frases a unidade se chama loja, e a linha é aviso: a loja sem série não impede a nota, que tem série própria.
    $aviso = function (string $texto): void {
        $linha = sfrItens($this->prontidao->daVenda($this->biz, $this->venda))['local_serie'];
        expect($linha['texto'])->toContain($texto)->and($linha['ok'])->toBeFalse()->and($linha['informativo'])->toBeTrue()
            ->and($linha['texto'].$linha['onde'])->not->toMatch('/\blocal\b|\blocais\b/i');
    };
    $aviso('não tem série de numeração');
    DB::table('business_locations')->where('id', $this->loc)->update(['is_active' => 0]);
    $aviso('está desativada');
    DB::table('business_locations')->where('id', $this->loc)->update(['is_active' => 1]);
    DB::table('transactions')->where('id', $this->venda)->update(['location_id' => null]);
    $aviso('não tem loja desta empresa');
    DB::table('transactions')->where('id', $this->venda)->update(['location_id' => $this->loc]);

    $serie = (int) DB::table('invoice_schemes')->insertGetId(['business_id' => $this->biz, 'name' => 'SFR-PROPRIA',
        'scheme_type' => 'blank', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('business_locations')->where('id', $this->loc)->update(['invoice_scheme_id' => $serie]);
    expect(sfrItens($this->prontidao->daVenda($this->biz, $this->venda))['local_serie']['ok'])->toBeTrue();

    if (! Schema::hasTable('nfe_naturezas_produto') || ! Schema::hasTable('nfe_certificados')) {
        $i = sfrItens($this->prontidao->daVenda($this->biz, $this->venda));
        expect($i['natureza']['ok'])->toBeFalse()->and($i['certificado']['ok'])->toBeFalse();

        return;
    }

    // Natureza não dita aponta o produto, em palavras simples e como aviso; decidida (serviço) fica ok.
    DB::table('nfe_naturezas_produto')->where('business_id', $this->biz)->where('product_id', $this->produto->productId)->delete();
    $i = sfrItens($this->prontidao->daVenda($this->biz, $this->venda));
    expect($i['natureza']['ok'])->toBeFalse()
        ->and($i['natureza']['link'])->toBe('/products/'.$this->produto->productId.'/edit')
        ->and($i['natureza']['informativo'])->toBeTrue()
        ->and($i['natureza']['onde'])->toBe('Quem decide é a empresa: diga no cadastro do produto, em Natureza fiscal.')
        ->and($i['natureza']['texto'].$i['natureza']['onde'])->not->toMatch('/contador|permiss|nfe\.|pendente|Falta/i');
    DB::table('nfe_naturezas_produto')->insert(['business_id' => $this->biz, 'product_id' => $this->produto->productId,
        'natureza' => 'servico', 'created_at' => now(), 'updated_at' => now()]);
    expect(sfrItens($this->prontidao->daVenda($this->biz, $this->venda))['natureza']['ok'])->toBeTrue();

    // Certificado vencido diz a data; o de outra empresa não conta.
    DB::table('nfe_certificados')->where('business_id', $this->biz)->update(['ativo' => 0]);
    DB::table('nfe_certificados')->insert(['business_id' => $this->biz, 'cnpj_titular' => sfrDocumento(14),
        'valido_ate' => now()->subDays(3)->toDateString(), 'ativo' => 1, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('nfe_certificados')->insert(['business_id' => $this->outra, 'cnpj_titular' => sfrDocumento(14),
        'valido_ate' => now()->addYear()->toDateString(), 'ativo' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $i = sfrItens($this->prontidao->daVenda($this->biz, $this->venda));
    expect($i['certificado']['ok'])->toBeFalse()
        ->and($i['certificado']['texto'])->toBe('O certificado A1 venceu em '.now()->subDays(3)->format('d/m/Y').'.')
        ->and($i['certificado']['link'])->toBe('/fiscal/config');
});

it('UC-SH-15 · a receber, vencido, recebido em parte e recebido saem dos títulos do Financeiro', function () {
    if (! Schema::hasTable('fin_titulos')) {
        expect($this->recebimento->recebivel($this->biz, $this->venda)['situacao'])->toBe('sem_titulo');

        return;
    }
    // Sem título e a prazo: o Financeiro ainda não criou.
    expect($this->recebimento->recebivel($this->biz, $this->venda)['situacao'])->toBe('sem_titulo');

    $t = sfrTitulo($this->biz, $this->venda, $this->dono, 60, 60, now()->addDays(10)->toDateString());
    $r = $this->recebimento->recebivel($this->biz, $this->venda);
    expect($r['situacao'])->toBe('a_receber')
        ->and($r['valor_total'])->toBe(60.0)->and($r['valor_aberto'])->toBe(60.0)->and($r['valor_recebido'])->toBe(0.0)
        ->and($r['vencimento'])->toBe(now()->addDays(10)->toDateString())->and($r['titulo_id'])->toBe($t);

    DB::table('fin_titulos')->where('id', $t)->update(['vencimento' => now()->subDay()->toDateString()]);
    expect($this->recebimento->recebivel($this->biz, $this->venda)['situacao'])->toBe('vencido');

    // Baixa parcial como o Financeiro grava: o original cai para o restante e nasce um filho quitado.
    DB::table('fin_titulos')->where('id', $t)->update(['valor_total' => 35, 'valor_aberto' => 35, 'vencimento' => now()->addDays(10)->toDateString()]);
    DB::table('fin_titulos')->insert(['business_id' => $this->biz, 'numero' => 'SFR-F'.substr(uniqid(), -6), 'tipo' => 'receber',
        'status' => 'quitado', 'valor_total' => 25, 'valor_aberto' => 0, 'moeda' => 'BRL', 'emissao' => now()->toDateString(),
        'vencimento' => now()->toDateString(), 'competencia_mes' => now()->format('Y-m'), 'origem' => 'manual',
        'titulo_pai_id' => $t, 'created_by' => $this->dono, 'created_at' => now(), 'updated_at' => now()]);
    $r = $this->recebimento->recebivel($this->biz, $this->venda);
    expect($r['situacao'])->toBe('a_receber')->and($r['texto'])->toBe('A receber (recebido em parte).')
        ->and($r['valor_aberto'])->toBe(35.0)->and($r['valor_recebido'])->toBe(25.0);

    // Quitado: recebido, com a data da última baixa.
    DB::table('fin_titulos')->where('id', $t)->update(['valor_aberto' => 0, 'status' => 'quitado']);
    DB::table('fin_titulo_baixas')->insert(['business_id' => $this->biz, 'titulo_id' => $t, 'valor_baixa' => 35,
        'data_baixa' => now()->toDateString(), 'meio_pagamento' => 'pix', 'idempotency_key' => (string) \Illuminate\Support\Str::uuid(),
        'created_by' => $this->dono]);
    $r = $this->recebimento->recebivel($this->biz, $this->venda);
    expect($r['situacao'])->toBe('recebido')->and($r['valor_recebido'])->toBe(60.0)->and($r['valor_aberto'])->toBe(0.0)
        ->and($r['recebido_em'])->toBe(now()->toDateString())->and($r['titulo_id'])->toBeNull();

    // Paga no caixa: o Financeiro cancela o título; a venda paga aparece recebida.
    DB::table('fin_titulos')->where('id', $t)->update(['status' => 'cancelado']);
    DB::table('transactions')->where('id', $this->venda)->update(['payment_status' => 'paid']);
    expect($this->recebimento->recebivel($this->biz, $this->venda)['texto'])->toBe('Recebido no caixa.');
});

it('UC-SH-15 · "Receber" é a baixa do Financeiro: 25,00 de 60,00 deixa 35,00 em aberto, pelos dois caminhos', function () {
    $financeiro = sfrUsuario($this->biz, ['direct_sell.view', 'financeiro.contas_receber.view', 'financeiro.contas_receber.baixar']);
    if (! Schema::hasTable('fin_titulos') || ! Route::has('financeiro.unificado.baixar')) {
        expect(sfrGet($this, $financeiro, $this->venda)->assertOk()->json('data.pode.receber'))->toBeFalse();

        return;
    }
    if (! DB::table('fin_contas_bancarias')->where('business_id', $this->biz)->whereNull('deleted_at')->exists()) {
        $conta = DB::table('accounts')->insertGetId(['business_id' => $this->biz, 'name' => 'SFR-'.uniqid(), 'account_number' => '999',
            'created_at' => now(), 'updated_at' => now()]);
        DB::table('fin_contas_bancarias')->insert(['business_id' => $this->biz, 'account_id' => $conta, 'banco_codigo' => '077',
            'agencia' => '0001', 'carteira' => '112', 'beneficiario_documento' => sfrDocumento(14),
            'beneficiario_razao_social' => 'Teste SFR', 'created_at' => now(), 'updated_at' => now()]);
    }
    $t = sfrTitulo($this->biz, $this->venda, $this->dono, 60, 60, now()->addDays(10)->toDateString());

    $antes = sfrGet($this, $financeiro, $this->venda)->assertOk()->json('data');
    expect($antes['pode']['receber'])->toBeTrue()
        ->and($antes['recebivel']['titulo_id'])->toBe($t)
        ->and($antes['recebivel']['conta_bancaria'])->toBeTrue();

    session()->forget(['user', 'business']);
    $this->actingAs($financeiro)->post("/financeiro/unificado/{$t}/baixar", ['valor_baixa' => '25.00', 'meio_pagamento' => 'pix'])
        ->assertRedirect();

    $depois = sfrGet($this, $financeiro, $this->venda)->assertOk()->json('data.recebivel');
    // Pelo JSON, 35.0 chega como 35: compara como número decimal.
    expect($depois['situacao'])->toBe('a_receber')
        ->and((float) $depois['valor_aberto'])->toBe(35.0)   // 60,00 − 25,00 à mão
        ->and((float) $depois['valor_recebido'])->toBe(25.0)
        ->and($depois['recebido_em'])->toBe(now()->toDateString());
    // 2º caminho: as baixas que o Financeiro gravou para o título e os filhos dele.
    $ids = DB::table('fin_titulos')->where('business_id', $this->biz)->where('titulo_pai_id', $t)->pluck('id')->push($t)->all();
    expect((float) DB::table('fin_titulo_baixas')->whereIn('titulo_id', $ids)->sum('valor_baixa'))->toBe(25.0);
});

it('UC-SH-16 [T0] · venda de outra empresa é 404 e título de outra empresa não entra no a receber', function () {
    $alheia = (int) DB::table('transactions')->insertGetId(['business_id' => $this->outra, 'type' => 'sell', 'status' => 'final',
        'payment_status' => 'due', 'transaction_date' => now(), 'final_total' => 60, 'created_by' => EstoqueFixture::userId($this->outra),
        'created_at' => now(), 'updated_at' => now()]);

    sfrGet($this, $this->vendedor, $alheia)->assertNotFound();
    expect($this->prontidao->daVenda($this->biz, $alheia))->toBeNull()
        ->and($this->recebimento->recebivel($this->biz, $alheia))->toBeNull();
    // Controle positivo: a da própria empresa abre.
    sfrGet($this, $this->vendedor, $this->venda)->assertOk()->assertJsonPath('data.venda.id', $this->venda);

    if (! Schema::hasTable('fin_titulos')) {
        return;
    }
    // Um título gravado à força na outra empresa com o id desta venda não vira a receber aqui.
    sfrTitulo($this->outra, $this->venda, EstoqueFixture::userId($this->outra), 60, 60, now()->addDays(5)->toDateString());
    expect($this->recebimento->recebivel($this->biz, $this->venda)['situacao'])->toBe('sem_titulo');
});

it('UC-SH-17 · permissão: quem não vê vendas leva 403, quem vê só as próprias não lê a dos outros, e o bloco segue a flag da V3', function () {
    sfrGet($this, sfrUsuario($this->biz, []), $this->venda)->assertForbidden();

    $proprias = sfrUsuario($this->biz, ['view_own_sell_only']);
    sfrGet($this, $proprias, $this->venda)->assertNotFound(); // a venda é do dono, não dele
    DB::table('transactions')->where('id', $this->venda)->update(['created_by' => $proprias->id]);
    sfrGet($this, $proprias, $this->venda)->assertOk();

    // Vendedor sem Financeiro não ganha o botão Receber; a baixa do Financeiro confere de novo.
    $r = sfrGet($this, $this->vendedor, $this->venda)->assertOk()->json('data');
    expect($r['pode']['receber'])->toBeFalse();

    // Flag da venda V3 desligada por padrão → o bloco não aparece, e a nota nem é montada; ligada → aparece.
    expect($r['ligado'])->toBeFalse()->and($r['prontidao'])->toBeNull();
    config(['feature-flags.forced_on' => SellsV3Controller::FLAG_GRAVAR]);
    $r = sfrGet($this, $this->vendedor, $this->venda)->json('data');
    expect($r['ligado'])->toBeTrue()->and($r['prontidao']['itens'])->not->toBeEmpty();
    // A aba Pagamento não lê a lista: não monta a nota à toa.
    session()->forget(['user', 'business']);
    expect($this->actingAs($this->vendedor)->getJson("/sells/{$this->venda}/faturar-receber?parte=receber")->assertOk()->json('data.prontidao'))->toBeNull();
});

it('UC-SH-35 · só falta o que o Emitir recusa; o resto é aviso, e a frase diz qual nota sai', function () {
    $semDoc = ['error' => 'cliente_sem_documento', 'message' => 'O cliente está sem CPF ou CNPJ válido no cadastro. Preencha e emita de novo.', 'acao' => ['label' => 'Abrir o cadastro do cliente', 'url' => '/x']];
    $ncm = ['error' => 'ncm_padrao_ausente', 'message' => 'Empresa sem NCM padrão configurado.', 'acao' => ['label' => 'Escolher NCM padrão', 'url' => '/y']];
    $ler = function (array $recusas): array {
        sfrEmitirAceita($recusas);
        $r = $this->prontidao->daVenda($this->biz, $this->venda);

        return [$r['resumo'], $r['faltam'], $r['pronto'], sfrItens($r)];
    };
    DB::table('transactions')->where('id', $this->venda)->update(['shipping_status' => null]); // não entregue: é só aviso
    $aviso = ' O que está como aviso não impede a nota.';

    // O Emitir aceita as duas notas: nada falta, mesmo sem entrega, e nenhuma linha de aviso diz que falta.
    [$resumo, $faltam, $pronto, $itens] = $ler(['55' => [], '65' => []]);
    expect($resumo)->toBe('Tudo certo para emitir a nota.'.$aviso)->and($faltam)->toBe(0)->and($pronto)->toBeTrue()
        ->and(collect($itens)->where('ok', false)->pluck('texto')->implode(' '))->toContain('ainda não foi entregue')->not->toMatch('/falta/i');

    // A recusa que a lista não conhecia vira linha, com a mesma frase e o mesmo botão.
    [$resumo, $faltam, $pronto, $itens] = $ler(['55' => [$ncm], '65' => [$ncm]]);
    expect($resumo)->toBe('Falta 1 item para emitir a nota.'.$aviso)->and($faltam)->toBe(1)->and($pronto)->toBeFalse()
        ->and($itens['nota_ncm_padrao_ausente'])->toMatchArray(['ok' => false, 'informativo' => false, 'texto' => $ncm['message'], 'acao' => $ncm['acao']]);

    // O balcão sem CPF: a NFC-e sai, a NF-e não.
    [$resumo, , , $itens] = $ler(['55' => [$semDoc], '65' => []]);
    expect($resumo)->toBe('Tudo certo para a NFC-e. Para a NF-e, falta 1 item.'.$aviso)
        ->and($itens['cliente_fiscal'])->toMatchArray(['ok' => false, 'informativo' => false, 'texto' => $semDoc['message'], 'acao' => $semDoc['acao']]);

    // Recusa que manda usar outro botão não é falta da venda.
    expect($ler(['55' => [['error' => 'tem_servico', 'message' => 'Esta venda tem serviço.']], '65' => [['error' => 'tem_servico', 'message' => 'Esta venda tem serviço.']]])[0])
        ->toBe('Esta venda sai em duas notas: use Emitir NF-e + NFS-e.'.$aviso)
        ->and($ler(['55' => [], '65' => [['error' => 'venda_bonificacao', 'message' => 'Esta venda é bonificação.']]])[0])->toBe('Tudo certo para a NF-e.'.$aviso);
});
