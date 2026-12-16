<?php

// @covers-us US-SELL-066

declare(strict_types=1);

use App\Domain\Devolucao\Models\DevolucaoOcorrencia;
use App\Domain\Devolucao\Services\OcorrenciaDevolucaoVenda;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Services\CertificadoService;
use Modules\NfeBrasil\Services\DevolucaoService;
use Modules\NfeBrasil\Services\NfeService;
use Spatie\Permission\Models\Permission;
use Tests\Support\EstoqueFixture;

/**
 * Devolução V3.2 · ONDA 4 — "Vendas: Refazer e Abater". Cada item da ocorrência escolhe Não entra,
 * Devolver, Refazer ou Abater; o Resultado da ocorrência mostra o que sai da venda e os documentos:
 *
 *   tela de registro: abatimento e refação nas props; partes acima do saldo e "nada escolhido" ..... UC-DVREG-13
 *   abater: % sobre o que o item ainda vale; devolver depois usa o preço que sobrou ................ UC-DVREG-14
 *   refazer: OS de retrabalho (garantia) e venda nova em rascunho (cobrável) ....................... UC-DVREG-15
 *   as três juntas: NF-e de devolução → Nota de Crédito → OS, nessa ordem ............................ UC-DVREG-16
 *   a chave da Nota de Crédito: desligada bloqueia a venda com NF-e; sem NF-e abate no financeiro ... UC-DVREG-17
 *   Tier 0: abater e refazer na venda do 99 → 404, nada muda ........................................ UC-DVREG-18
 *   gaveta: resolução de cada item, refação, Nota de Crédito e abatimento ........................... UC-DVOC-29
 *   "Gerar documentos pendentes": idempotente, e a ocorrência do 99 é 404 ........................... UC-DVOC-30
 *   cancelar desfaz OS e venda em rascunho; venda finalizada ou Nota de Crédito valendo recusam ...... UC-DVOC-31
 *
 * Decisões do Luiz (2026-12-08): Nota de Crédito sem ICMS, atrás de chave desligada; OS na Produção
 * + venda em rascunho na cobrável; venda sem nota abate só no financeiro; devolver depois de abater
 * pelo preço que sobrou; o segundo abatimento vale sobre o que sobrou.
 *
 * Tenants: 98 (dono) × 99 (vítima). Nunca biz=4.
 *
 * REGRA MESTRE — CONTA À MÃO (independente do código):
 *
 *   tenant 98 · venda V (sem nota, cliente C cadastrado) com 3 linhas:
 *     P placas 10 un × 100,00 = 1.000,00 · estoque P 20
 *     B banner  1 un × 500,00 =   500,00 · estoque B 5
 *     K adesivo 4 un ×  25,00 =   100,00 · estoque K 10
 *     total da venda 1.600,00
 *
 *   UC-DVREG-14 placas · abater 20%: base 10 × 100,00 = 1.000,00 · 20% = 200,00
 *       estoque P 20 (não volta) · devolvido P 0 · sell_return 200,00 · ocorrência total 200,00
 *     depois devolver 3: preço que sobrou 100,00 − 200,00 ÷ 10 = 80,00 · 3 × 80,00 = 240,00
 *       estoque P 20 + 3 = 23 · devolvido P 3 · sell_return 200,00 + 240,00 = 440,00
 *   UC-DVREG-14 banner · abater 40%: 1 × 500,00 = 500,00 · 40% = 200,00 · sell_return 200,00
 *     depois abater 10%: base 500,00 − 200,00 = 300,00 · 10% = 30,00 · sell_return 230,00
 *   percentual 0 ou 101 → recusado (422); nada muda: estoque P 20, devolvido 0, sem sell_return
 *
 *   UC-DVREG-15 refazer 2 adesivos K, garantia: OS de retrabalho com 2 un; NADA de valor nem
 *     estoque: estoque K 10 · devolvido K 0 · sem sell_return · ocorrência total 0,00
 *     cobrável: venda nova em RASCUNHO 2 × 25,00 = 50,00, cliente C, sem pagamento e sem título
 *
 *   UC-DVREG-16 (venda com NF-e 55 autorizada, chave ligada) numa ocorrência só:
 *     devolver 3 placas = 3 × 100,00 = 300,00 · abater 10% do banner = 50,00 · refazer 2 adesivos
 *     ocorrência total 300,00 + 50,00 = 350,00 · estoque P 23 · devolvido P 3 · estoque K 10
 *     NF-e de devolução: finNFe 4, só o item das placas, 3 un · Nota de Crédito: finNFe 5,
 *     tpNFCredito 04, banner vProd 50,00, CFOP 5102 → 1202, sem ICMS · OS 1, aberta DEPOIS das notas
 *
 * Depois de cada gravação o estoque segue a conta de cima. Não roda local (proibicoes.md: Pest só
 * no CI). Lane: domain-pest.yml (MySQL, descobre a pasta).
 */
uses(DatabaseTransactions::class);

const DRA_CHAVE = '42261211222333000181550010000009871000009870';

function draVersao(): string
{
    $manifest = public_path('build-inertia/manifest.json');

    return file_exists($manifest) ? md5_file($manifest) : '1';
}

function draJson(): array
{
    return ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];
}

function draUsuario(int $bizId, array $permissoes): User
{
    $id = DB::table('users')->insertGetId([
        'first_name' => 'DRA Devolucao',
        'username' => 'dra_' . uniqid(),
        'password' => bcrypt('ci'),
        'business_id' => $bizId,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $user = User::findOrFail($id);
    foreach ($permissoes as $p) {
        Permission::findOrCreate($p, 'web');
        $user->givePermissionTo($p);
    }
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    return $user;
}

function draComo(object $test, User $user): void
{
    $test->actingAs($user)->withSession([
        'user' => ['id' => $user->id, 'business_id' => (int) $user->business_id],
        'business' => [
            'id' => (int) $user->business_id,
            'date_format' => 'd/m/Y',
            'time_format' => 24,
            'currency_precision' => 2,
            'quantity_precision' => 2,
            'enabled_modules' => [],
        ],
        'currency' => ['thousand_separator' => '.', 'decimal_separator' => ',', 'symbol' => 'R$', 'code' => 'BRL'],
    ]);
    request()->setLaravelSession(app('session')->driver());
}

function draPagina(object $test, string $url, array $extra = []): array
{
    $res = $test->withHeaders(array_merge([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => draVersao(),
        'X-Requested-With' => 'XMLHttpRequest',
    ], $extra))->get($url);
    $res->assertStatus(200);

    return json_decode($res->getContent(), true);
}

function draDetalhe(object $t, int $id): ?array
{
    return draPagina($t, "/vendas/devolucoes?ver={$id}", [
        'X-Inertia-Partial-Data' => 'detalhe',
        'X-Inertia-Partial-Component' => 'SellReturn/Ocorrencias/Index',
    ])['props']['detalhe'];
}

/** Mais uma linha na venda do 98 (o fixture cria a venda com a primeira). */
function draLinha(object $t, \Tests\Support\EstoqueProduto $p, float $qtd, float $preco): int
{
    return (int) DB::table('transaction_sell_lines')->insertGetId([
        'transaction_id' => $t->venda['transaction_id'],
        'product_id' => $p->productId,
        'variation_id' => $p->variations[0]['variation_id'],
        'quantity' => $qtd,
        'quantity_returned' => 0,
        'unit_price' => $preco,
        'unit_price_inc_tax' => $preco,
        'item_tax' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function draConcluir(object $t, array $itens, array $extra = [], ?int $vendaId = null): \Illuminate\Testing\TestResponse
{
    $venda = $vendaId ?? $t->venda['transaction_id'];

    return $t->withHeaders(draJson())->post("/vendas/devolucoes/venda/{$venda}/concluir", array_merge(['itens' => $itens], $extra));
}

function draAbater(object $t, int $linha, float $percentual): array
{
    return ['sell_line_id' => $linha, 'resolucao' => 'abater', 'percentual' => $percentual];
}

function draDevolver(object $t, int $linha, float $qtd): array
{
    return ['sell_line_id' => $linha, 'resolucao' => 'devolver', 'quantidade' => $qtd, 'motivo' => 'desistencia'];
}

function draRefazer(object $t, int $linha, float $qtd): array
{
    return ['sell_line_id' => $linha, 'resolucao' => 'refazer', 'quantidade' => $qtd, 'motivo' => 'defeito'];
}

/** Estoque e devolvido de cada linha, e o sell_return da venda do 98. */
function draRetrato(object $t): array
{
    $sr = DB::table('transactions')->where('business_id', $t->bizId)->where('type', 'sell_return')
        ->where('return_parent_id', $t->venda['transaction_id'])->value('final_total');
    $devolvido = fn (int $linha) => round((float) DB::table('transaction_sell_lines')->where('id', $linha)->value('quantity_returned'), 4);

    return [
        'estoque' => [
            'P' => EstoqueFixture::currentStock($t->p, 0, $t->loc),
            'B' => EstoqueFixture::currentStock($t->b, 0, $t->loc),
            'K' => EstoqueFixture::currentStock($t->k, 0, $t->loc),
        ],
        'devolvido' => ['P' => $devolvido($t->linhaP), 'B' => $devolvido($t->linhaB), 'K' => $devolvido($t->linhaK)],
        'sell_return_total' => $sr === null ? null : round((float) $sr, 2),
    ];
}

function draRetratoCom(object $t, array $estoque = [], array $devolvido = [], ?float $sellReturn = null): array
{
    $r = $t->antes;
    $r['estoque'] = array_merge($r['estoque'], $estoque);
    $r['devolvido'] = array_merge($r['devolvido'], $devolvido);
    $r['sell_return_total'] = $sellReturn;

    return $r;
}

function draExigeRefacao(): void
{
    if (! Schema::hasTable('pcp_ordens') || ! Schema::hasColumn('pcp_ordens', 'devolucao_item_id')
        || ! class_exists(\Modules\Producao\Services\OsDeRetrabalho::class)) {
        test()->markTestSkipped('Produção com a OS de retrabalho ausente nesta lane (pcp_ordens.devolucao_item_id).');
    }
}

function draExigeFiscal(): void
{
    if (! class_exists(DevolucaoService::class) || ! Schema::hasTable('nfe_emissoes')) {
        test()->markTestSkipped('Módulo fiscal ausente nesta lane (nfe_emissoes).');
    }
}

function draOrdens(object $t): \Illuminate\Support\Collection
{
    return DB::table('pcp_ordens')->where('business_id', $t->bizId)->where('transaction_id', $t->venda['transaction_id'])
        ->where('origem', 'retrabalho')->orderBy('id')->get();
}

/** XML da NF-e da venda: os itens na ordem do emissor, com o preço de cada linha, ICMS00 18%. */
function draXml(array $linhas): string
{
    $dets = '';
    $vNf = 0.0;
    foreach ($linhas as $i => $l) {
        $n = $i + 1;
        $qtd = (float) $l['quantidade'];
        $preco = (float) $l['valor_unitario'];
        $q = number_format($qtd, 4, '.', '');
        $vUn = number_format($preco, 10, '.', '');
        $vProd = number_format($qtd * $preco, 2, '.', '');
        $vIcms = number_format($qtd * $preco * 0.18, 2, '.', '');
        $vNf += $qtd * $preco;
        $dets .= "<det nItem=\"{$n}\"><prod><cProd>{$l['cprod']}</cProd><cEAN>SEM GTIN</cEAN><xProd>PRODUTO {$n}</xProd><NCM>49111090</NCM>"
            . "<CFOP>5102</CFOP><uCom>UN</uCom><qCom>{$q}</qCom><vUnCom>{$vUn}</vUnCom><vProd>{$vProd}</vProd>"
            . "<cEANTrib>SEM GTIN</cEANTrib><uTrib>UN</uTrib><qTrib>{$q}</qTrib><vUnTrib>{$vUn}</vUnTrib><indTot>1</indTot></prod>"
            . "<imposto><ICMS><ICMS00><orig>0</orig><CST>00</CST><modBC>3</modBC><vBC>{$vProd}</vBC><pICMS>18.0000</pICMS>"
            . "<vICMS>{$vIcms}</vICMS></ICMS00></ICMS></imposto></det>";
    }

    return '<?xml version="1.0" encoding="UTF-8"?><NFe xmlns="http://www.portalfiscal.inf.br/nfe">'
        . '<infNFe Id="NFe' . DRA_CHAVE . '" versao="4.00">'
        . '<ide><mod>55</mod><serie>1</serie><nNF>987</nNF><dhEmi>2026-11-20T10:00:00-03:00</dhEmi></ide>'
        . '<emit><CNPJ>11222333000181</CNPJ><xNome>EMPRESA TESTE</xNome><enderEmit><UF>SC</UF></enderEmit></emit>' // pii-allowlist (CNPJ fictício de documentação)
        . '<dest><CNPJ>11222333000181</CNPJ><xNome>CLIENTE TESTE LTDA</xNome><indIEDest>9</indIEDest>' // pii-allowlist (CNPJ fictício)
        . '<enderDest><xLgr>RUA DO CLIENTE</xLgr><nro>1</nro><xBairro>CENTRO</xBairro><cMun>4218707</cMun><xMun>TUBARAO</xMun><UF>SC</UF></enderDest></dest>'
        . $dets . '<total><ICMSTot><vNF>' . number_format($vNf, 2, '.', '') . '</vNF></ICMSTot></total></infNFe></NFe>';
}

/** NF-e 55 autorizada da venda do 98, com o XML no storage. */
function draOrigem(object $t): NfeEmissao
{
    $linhas = app(NfeService::class)->linhasDaVenda($t->bizId, $t->venda['transaction_id']);
    $caminho = 'nfe-brasil/dra/' . uniqid() . '.xml';
    Storage::disk('nfe_fiscal')->put($caminho, draXml($linhas));

    return NfeEmissao::withoutGlobalScopes()->create([
        'business_id' => $t->bizId, 'transaction_id' => $t->venda['transaction_id'], 'modelo' => '55', 'serie' => '1',
        'numero' => random_int(994200, 994299), 'chave_44' => DRA_CHAVE,
        'status' => 'autorizada', 'xml_path' => $caminho, 'valor_total' => 1600, 'emitido_em' => now()->subDays(2),
    ]);
}

/**
 * NfeService que não vai à SEFAZ: guarda cada `dadosNfe` (o mesmo array que iria à SEFAZ) e quantas
 * OS de retrabalho a venda tinha no momento da chamada (para provar a ordem NF-e → Nota de Crédito → OS).
 */
function draEspiao(object $t, ArrayObject $chamadas): NfeService
{
    $espiao = new class($chamadas, $t->bizId, (int) $t->venda['transaction_id']) extends NfeService {
        public function __construct(private ArrayObject $chamadas, private int $biz, private int $venda)
        {
            parent::__construct(app(CertificadoService::class));
        }

        public function emitir(int $businessId, array $dadosNfe): NfeEmissao
        {
            $this->chamadas[] = [
                'biz' => $businessId,
                'fin_nfe' => (int) ($dadosNfe['fin_nfe'] ?? 1),
                'dados' => $dadosNfe,
                'os_antes' => DB::table('pcp_ordens')->where('business_id', $this->biz)
                    ->where('transaction_id', $this->venda)->where('origem', 'retrabalho')->count(),
            ];

            return (new NfeEmissao())->forceFill(['business_id' => $businessId, 'status' => 'enviando', 'numero' => 7 + count($this->chamadas)]);
        }
    };
    app()->instance(NfeService::class, $espiao);
    app()->forgetInstance(DevolucaoService::class);

    return $espiao;
}

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS ausente — roda na lane MySQL (domain-pest).');
    }
    foreach (['devolucao_ocorrencias', 'devolucao_ocorrencia_itens', 'users'] as $tabela) {
        if (! Schema::hasTable($tabela)) {
            $this->markTestSkipped("Tabela {$tabela} ausente — roda na lane MySQL com as migrations.");
        }
    }
    if (! Schema::hasColumn('devolucao_ocorrencia_itens', 'resolucao')) {
        $this->markTestSkipped('Migração da onda 4 ausente (devolucao_ocorrencia_itens.resolucao).');
    }

    Storage::fake();
    Storage::fake('nfe_fiscal');
    // Chaves fiscais desligadas por padrão: cada teste liga o que precisa.
    config(['nfebrasil.devolucao_pela_venda' => false, 'nfebrasil.devolucao_pela_venda_business_ids' => [],
        'fiscal.nota_credito' => false, 'fiscal.nota_credito_business_ids' => [],
        'fiscal.devolucao_nfce' => false, 'fiscal.devolucao_referencia' => 'item', 'fiscal.devolucao_pis_cofins' => 'credito']);

    $this->bizId = (int) $this->seededTenant()->id;
    $this->outroBizId = (int) $this->seededSupportClientTenant()->id;
    // PRÉ-CONDIÇÃO: duas empresas DISTINTAS (senão o Tier 0 é tautológico).
    expect($this->outroBizId)->not->toBe($this->bizId);
    DB::table('business')->where('id', $this->bizId)->update(['transaction_edit_days' => null]);

    // ── tenant 98: venda V com placas, banner e adesivo ──
    $this->loc = EstoqueFixture::locationId($this->bizId);
    $this->p = EstoqueFixture::singleProduct($this->bizId);
    $this->b = EstoqueFixture::singleProduct($this->bizId);
    $this->k = EstoqueFixture::singleProduct($this->bizId);
    EstoqueFixture::setStock($this->p, 0, $this->loc, 20.0);
    EstoqueFixture::setStock($this->b, 0, $this->loc, 5.0);
    EstoqueFixture::setStock($this->k, 0, $this->loc, 10.0);
    $this->venda = EstoqueFixture::saleWithLine($this->p, 0, $this->loc, 10.0, 100.00);
    $this->linhaP = (int) $this->venda['sell_line_id'];
    $this->linhaB = draLinha($this, $this->b, 1.0, 500.00);
    $this->linhaK = draLinha($this, $this->k, 4.0, 25.00);
    $this->usuario = draUsuario($this->bizId, ['access_sell_return', 'access_all_locations', 'fiscal.nfe.acoes']);
    $this->cliente = (int) DB::table('contacts')->insertGetId([
        'business_id' => $this->bizId, 'type' => 'customer', 'name' => 'DRA Cliente ' . uniqid(),
        'contact_id' => 'DRA-' . uniqid(), 'balance' => '0.0000', 'is_default' => 0,
        'created_by' => $this->usuario->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('transactions')->where('id', $this->venda['transaction_id'])->update([
        'invoice_no' => 'DRA-' . uniqid(), 'contact_id' => $this->cliente,
        'total_before_tax' => 1600.00, 'final_total' => 1600.00,
    ]);

    // ── tenant 99 (vítima) ──
    $this->locOutro = EstoqueFixture::locationId($this->outroBizId);
    $this->r = EstoqueFixture::singleProduct($this->outroBizId);
    EstoqueFixture::setStock($this->r, 0, $this->locOutro, 9.0);
    $this->vendaOutro = EstoqueFixture::saleWithLine($this->r, 0, $this->locOutro, 3.0, 40.00);
    $this->ocorrenciaOutro = app(OcorrenciaDevolucaoVenda::class)->criarRascunho(
        $this->outroBizId,
        $this->vendaOutro['transaction_id'],
        [['sell_line_id' => $this->vendaOutro['sell_line_id'], 'quantidade' => 1]],
        ['created_by' => EstoqueFixture::userId($this->outroBizId)]
    );

    draComo($this, $this->usuario);

    // ANTES — medido, não assumido.
    $this->antes = [
        'estoque' => ['P' => 20.0, 'B' => 5.0, 'K' => 10.0],
        'devolvido' => ['P' => 0.0, 'B' => 0.0, 'K' => 0.0],
        'sell_return_total' => null,
    ];
    expect(draRetrato($this))->toBe($this->antes);
});

// ── Tela de registro ────────────────────────────────────────────────────────────────────────

it('UC-DVREG-13 [E0] a tela traz abatimento e refação; partes acima do saldo e "nada escolhido" são recusados', function () {
    $props = draPagina($this, "/vendas/devolucoes/venda/{$this->venda['transaction_id']}")['props'];

    // Venda sem NF-e: abate só no financeiro.
    expect($props['abatimento']['modo'])->toBe('financeiro')
        ->and($props['refacao']['disponivel'])->toBe(
            Schema::hasTable('pcp_ordens') && Schema::hasColumn('pcp_ordens', 'devolucao_item_id')
                && class_exists(\Modules\Producao\Services\OsDeRetrabalho::class)
        )
        ->and($props['refacao']['motivos'])->toBe(DevolucaoOcorrencia::MOTIVOS_REFACAO)
        ->and(collect($props['venda']['linhas'])->map(fn ($l) => (float) $l['abatido_unitario'])->unique()->values()->all())->toBe([0.0]);

    // Pontos do Wagner (2026-12-09): a mesma linha pode entrar em partes (UC-DVREG-19), desde que
    // devolver + refazer caibam no saldo: 6 + 5 = 11 > 10 placas → recusado.
    $acima = draConcluir($this, [draDevolver($this, $this->linhaP, 6), draDevolver($this, $this->linhaP, 5)])->assertStatus(422);
    expect((string) $acima->json('mensagem'))->toContain('As partes deste item passam do saldo');
    // Tudo "Não entra".
    draConcluir($this, [['sell_line_id' => $this->linhaP, 'resolucao' => 'nao_entra']])
        ->assertStatus(422)->assertJsonFragment(['mensagem' => 'Escolha ao menos um item: devolver, refazer ou abater.']);
    // Resolução que não existe.
    draConcluir($this, [['sell_line_id' => $this->linhaP, 'resolucao' => 'trocar', 'quantidade' => 1]])->assertStatus(422);

    expect(draRetrato($this))->toBe($this->antes)
        ->and(DevolucaoOcorrencia::withoutGlobalScopes()->where('business_id', $this->bizId)
            ->where('origem_transaction_id', $this->venda['transaction_id'])->count())->toBe(0);
});

// ── Abater ──────────────────────────────────────────────────────────────────────────────────

it('UC-DVREG-14 [V0][E0] abater 20% das placas tira 200,00 sem mexer no estoque; devolver 3 depois = 3 × 80,00 = 240,00', function () {
    $oc = draConcluir($this, [draAbater($this, $this->linhaP, 20)])->assertOk()->json('ocorrencia');

    // Caminho (a) — a conta à mão · caminho (b) — o que o servidor gravou.
    $abatido = round(10 * 100.00 * 0.20, 2);
    expect($abatido)->toBe(200.0)
        ->and((float) $oc['abatimento'])->toBe($abatido)
        ->and((float) $oc['total'])->toBe($abatido)
        ->and($oc['estado'])->toBe(DevolucaoOcorrencia::ESTADO_CONCLUIDA);
    $item = DB::table('devolucao_ocorrencia_itens')->where('business_id', $this->bizId)->where('ocorrencia_id', $oc['id'])->first();
    expect($item->resolucao)->toBe('abater')
        ->and(round((float) $item->quantidade, 4))->toBe(10.0)
        ->and(round((float) $item->total, 2))->toBe(200.0)
        ->and(round((float) $item->base_abatimento, 2))->toBe(1000.0)
        ->and(round((float) $item->percentual_abatimento, 2))->toBe(20.0);
    expect(draRetrato($this))->toBe(draRetratoCom($this, [], [], 200.0));

    // Sem escolha financeira (regra do Luiz, 2026-12-10): nada é abatido da parcela da venda e
    // nasce a parcela a pagar de 200,00 ao cliente.
    if (Schema::hasTable('fin_titulos') && class_exists(\Modules\Financeiro\Services\DevolucaoSemEscolhaAPagar::class)) {
        $sr = (int) DB::table('transactions')->where('business_id', $this->bizId)->where('type', 'sell_return')
            ->where('return_parent_id', $this->venda['transaction_id'])->value('id');
        $aPagar = DB::table('fin_titulos')->where('business_id', $this->bizId)
            ->where('origem_chave', \Modules\Financeiro\Services\DevolucaoSemEscolhaAPagar::chave($sr))->first();
        expect($aPagar)->not->toBeNull()
            ->and($aPagar->tipo)->toBe('pagar')
            ->and(round((float) $aPagar->valor_aberto, 2))->toBe(200.0)
            ->and(DB::table('fin_titulo_baixas')->where('business_id', $this->bizId)->where('meio_pagamento', 'compensacao')
                ->where('idempotency_key', 'like', 'dv\\_' . $sr . '%')->count())->toBe(0);
    }

    // A tela já mostra o preço que sobrou: 200,00 ÷ 10 = 20,00 abatidos por placa.
    $linhas = collect(draPagina($this, "/vendas/devolucoes/venda/{$this->venda['transaction_id']}")['props']['venda']['linhas'])->keyBy('sell_line_id');
    expect((float) $linhas[$this->linhaP]['abatido_unitario'])->toBe(20.0);

    // A2: devolver 3 pelo preço que sobrou.
    $devolve = round(3 * (100.00 - $abatido / 10), 2);
    expect($devolve)->toBe(240.0);
    $oc2 = draConcluir($this, [draDevolver($this, $this->linhaP, 3)])->assertOk()->json('ocorrencia');
    expect((float) $oc2['total'])->toBe($devolve)
        ->and((float) $oc2['abatimento'])->toBe(0.0);
    expect(draRetrato($this))->toBe(draRetratoCom($this, ['P' => 23.0], ['P' => 3.0], round($abatido + $devolve, 2)));
});

it('UC-DVREG-14 [V0] o segundo abatimento vale sobre o que sobrou: banner 500,00, 40% = 200,00; depois 10% de 300,00 = 30,00', function () {
    $oc = draConcluir($this, [draAbater($this, $this->linhaB, 40)])->assertOk()->json('ocorrencia');
    expect((float) $oc['abatimento'])->toBe(round(500.00 * 0.40, 2));
    expect(draRetrato($this))->toBe(draRetratoCom($this, [], [], 200.0));

    $oc2 = draConcluir($this, [draAbater($this, $this->linhaB, 10)])->assertOk()->json('ocorrencia');
    $segundo = round((500.00 - 200.00) * 0.10, 2);
    expect($segundo)->toBe(30.0)
        ->and((float) $oc2['abatimento'])->toBe($segundo);
    $item = DB::table('devolucao_ocorrencia_itens')->where('business_id', $this->bizId)->where('ocorrencia_id', $oc2['id'])->first();
    expect(round((float) $item->base_abatimento, 2))->toBe(300.0);
    expect(draRetrato($this))->toBe(draRetratoCom($this, [], [], 230.0));
});

it('UC-DVREG-14 [E0] percentual 0 ou acima de 100 é recusado e nada muda', function () {
    draConcluir($this, [draAbater($this, $this->linhaP, 0)])
        ->assertStatus(422)->assertJsonFragment(['mensagem' => 'O percentual de abatimento vai de 0 a 100 e tem de ser maior que zero.']);
    draConcluir($this, [draAbater($this, $this->linhaP, 101)])->assertStatus(422);

    expect(draRetrato($this))->toBe($this->antes);
});

// ── Refazer ─────────────────────────────────────────────────────────────────────────────────

it('UC-DVREG-15 [E0] refazer em garantia abre a OS de retrabalho e não tira valor nem estoque', function () {
    draExigeRefacao();
    $motivo = DevolucaoOcorrencia::MOTIVOS_REFACAO[1];

    // Sem o tipo da refação: recusado, nada muda.
    draConcluir($this, [draRefazer($this, $this->linhaK, 2)], ['refacao_motivo' => $motivo])
        ->assertStatus(422)->assertJsonFragment(['mensagem' => 'Escolha o tipo da refação: garantia ou cobrável.']);
    expect(draOrdens($this))->toHaveCount(0);

    $res = draConcluir($this, [draRefazer($this, $this->linhaK, 2)], ['refacao_tipo' => 'garantia', 'refacao_motivo' => $motivo])->assertOk();
    $oc = $res->json('ocorrencia');
    expect($res->json('documentos.refacao.ok'))->toBeTrue()
        ->and($res->json('documentos.nota_credito'))->toBeNull()
        ->and((float) $oc['total'])->toBe(0.0)
        ->and($oc['estado'])->toBe(DevolucaoOcorrencia::ESTADO_CONCLUIDA);

    $item = DB::table('devolucao_ocorrencia_itens')->where('business_id', $this->bizId)->where('ocorrencia_id', $oc['id'])->first();
    $ordens = draOrdens($this);
    expect($ordens)->toHaveCount(1);
    $os = $ordens->first();
    expect((int) $os->devolucao_item_id)->toBe((int) $item->id)
        ->and((int) $os->retrabalho_de_linha_id)->toBe($this->linhaK)
        ->and($os->transaction_sell_line_id)->toBeNull()
        ->and($os->retrabalho_tipo)->toBe('garantia')
        ->and($os->retrabalho_motivo)->toBe($motivo)
        ->and(round((float) $os->quantidade, 4))->toBe(2.0)
        ->and((int) $item->ordem_id)->toBe((int) $os->id);

    $o = DevolucaoOcorrencia::withoutGlobalScopes()->findOrFail($oc['id']);
    expect($o->refacao_tipo)->toBe('garantia')->and($o->refacao_venda_id)->toBeNull();
    expect(draRetrato($this))->toBe($this->antes);
});

it('UC-DVREG-15 [V0] refazer cobrável cria também a venda nova em rascunho: 2 × 25,00 = 50,00, sem título', function () {
    draExigeRefacao();
    $res = draConcluir($this, [draRefazer($this, $this->linhaK, 2)], ['refacao_tipo' => 'cobravel', 'refacao_motivo' => 'Erro de arte'])->assertOk();
    expect($res->json('documentos.refacao.ok'))->toBeTrue()
        ->and($res->json('documentos.refacao.mensagem'))->toContain('venda nova em rascunho');

    $o = DevolucaoOcorrencia::withoutGlobalScopes()->findOrFail($res->json('ocorrencia.id'));
    $nova = DB::table('transactions')->where('business_id', $this->bizId)->where('id', $o->refacao_venda_id)->first();
    expect($nova)->not->toBeNull()
        ->and($nova->type)->toBe('sell')
        ->and($nova->status)->toBe('draft')
        ->and((int) $nova->contact_id)->toBe($this->cliente)
        ->and((int) $nova->location_id)->toBe($this->loc)
        ->and($nova->payment_status)->toBeNull()
        ->and(round((float) $nova->final_total, 2))->toBe(round(2 * 25.00, 2));
    $linhas = DB::table('transaction_sell_lines')->where('transaction_id', $nova->id)->get();
    expect($linhas)->toHaveCount(1)
        ->and((int) $linhas[0]->product_id)->toBe($this->k->productId)
        ->and(round((float) $linhas[0]->quantity, 4))->toBe(2.0)
        ->and(round((float) $linhas[0]->unit_price_inc_tax, 2))->toBe(25.0);
    if (Schema::hasTable('fin_titulos')) {
        expect(DB::table('fin_titulos')->where('business_id', $this->bizId)->where('origem_id', $nova->id)->count())->toBe(0);
    }
    expect(draOrdens($this))->toHaveCount(1)
        ->and(draOrdens($this)->first()->retrabalho_tipo)->toBe('cobravel');
    // A venda original não muda.
    expect(draRetrato($this))->toBe($this->antes);
});

// ── As três resoluções numa ocorrência só ──────────────────────────────────────────────────

it('UC-DVREG-16 [V0][E0] devolver, abater e refazer juntos emitem NF-e de devolução → Nota de Crédito → OS, nessa ordem', function () {
    draExigeFiscal();
    draExigeRefacao();
    config(['nfebrasil.devolucao_pela_venda' => true, 'fiscal.nota_credito' => true]);
    draOrigem($this);
    $chamadas = new ArrayObject();
    draEspiao($this, $chamadas);

    $props = draPagina($this, "/vendas/devolucoes/venda/{$this->venda['transaction_id']}")['props'];
    expect($props['abatimento']['modo'])->toBe('nota');

    $res = draConcluir($this, [
        draDevolver($this, $this->linhaP, 3),
        draAbater($this, $this->linhaB, 10),
        draRefazer($this, $this->linhaK, 2),
    ], ['emitir_nfe' => true, 'refacao_tipo' => 'garantia', 'refacao_motivo' => 'Defeito de impressão'])->assertOk();

    // Valor: 3 × 100,00 + 10% × 500,00 = 300,00 + 50,00 = 350,00.
    expect((float) $res->json('ocorrencia.total'))->toBe(round(3 * 100.00 + 500.00 * 0.10, 2))
        ->and((float) $res->json('ocorrencia.abatimento'))->toBe(50.0)
        ->and($res->json('nfe.ok'))->toBeTrue()
        ->and($res->json('documentos.nota_credito.ok'))->toBeTrue()
        ->and($res->json('documentos.refacao.ok'))->toBeTrue();

    // A ordem: a NF-e de devolução (finNFe 4) e a Nota de Crédito (finNFe 5) antes de qualquer OS.
    expect(array_column($chamadas->getArrayCopy(), 'fin_nfe'))->toBe([4, 5])
        ->and(array_column($chamadas->getArrayCopy(), 'os_antes'))->toBe([0, 0])
        ->and(array_unique(array_column($chamadas->getArrayCopy(), 'biz')))->toBe([$this->bizId])
        ->and(draOrdens($this))->toHaveCount(1);

    // NF-e de devolução: só as placas, 3 un.
    $nfe = $chamadas[0]['dados'];
    expect($nfe['dets'])->toHaveCount(1)
        ->and((float) $nfe['dets'][0]['qcom'])->toBe(3.0);

    // Nota de Crédito: banner, 50,00, CFOP espelho, sem ICMS/PIS/COFINS, referência à NF-e da venda.
    $nc = $chamadas[1]['dados'];
    expect($nc['tp_nf_credito'])->toBe('04')
        ->and((int) $nc['tp_nf'])->toBe(0)
        ->and($nc['ref_nfe'])->toBe(DRA_CHAVE)
        ->and($nc['dets'])->toHaveCount(1)
        ->and((float) $nc['dets'][0]['vprod'])->toBe(50.0)
        ->and($nc['dets'][0]['cfop'])->toBe('1202')
        ->and($nc['dets'][0]['sem_tributos_classicos'])->toBeTrue()
        ->and(array_key_exists('icms', $nc['dets'][0]))->toBeFalse()
        ->and((float) $nc['total']['v_nf'])->toBe(50.0)
        ->and((float) $nc['total']['v_icms'])->toBe(0.0)
        ->and((int) $nc['metadata']['nota_credito']['ocorrencia_id'])->toBe((int) $res->json('ocorrencia.id'))
        ->and(collect($nc['dets'])->contains(fn ($d) => ! empty($d['dfe_referenciado'])))->toBeFalse();

    // Estoque: só as placas voltam; banner e adesivo ficam com o cliente.
    expect(draRetrato($this))->toBe(draRetratoCom($this, ['P' => 23.0], ['P' => 3.0], 350.0));
});

it('UC-DVREG-16 [E0] a NF-e de devolução recusada segura a Nota de Crédito, mas a OS abre', function () {
    draExigeFiscal();
    draExigeRefacao();
    config(['nfebrasil.devolucao_pela_venda' => true, 'fiscal.nota_credito' => true]);
    // Sem o XML da origem no storage: a NF-e de devolução não monta.
    draOrigem($this);
    Storage::fake('nfe_fiscal');
    $chamadas = new ArrayObject();
    draEspiao($this, $chamadas);

    $res = draConcluir($this, [
        draDevolver($this, $this->linhaP, 3),
        draAbater($this, $this->linhaB, 10),
        draRefazer($this, $this->linhaK, 2),
    ], ['emitir_nfe' => true, 'refacao_tipo' => 'garantia', 'refacao_motivo' => 'Erro de arte'])->assertOk();

    expect($res->json('nfe.ok'))->toBeFalse()
        ->and($res->json('documentos.nota_credito.ok'))->toBeFalse()
        ->and($res->json('documentos.nota_credito.mensagem'))->toContain('depois da NF-e de devolução')
        ->and($res->json('documentos.refacao.ok'))->toBeTrue()
        ->and(count($chamadas))->toBe(0)
        ->and(draOrdens($this))->toHaveCount(1);
    expect(draRetrato($this))->toBe(draRetratoCom($this, ['P' => 23.0], ['P' => 3.0], 350.0));
});

it('UC-DVREG-17 [E0] com NF-e na venda e a chave da Nota de Crédito desligada, abater fica bloqueado', function () {
    draExigeFiscal();
    config(['nfebrasil.devolucao_pela_venda' => true, 'fiscal.nota_credito' => false]);
    draOrigem($this);

    $props = draPagina($this, "/vendas/devolucoes/venda/{$this->venda['transaction_id']}")['props'];
    expect($props['abatimento']['modo'])->toBe('bloqueado')
        ->and($props['abatimento']['motivo'])->toContain('validação do contador');

    draConcluir($this, [draAbater($this, $this->linhaB, 10)])
        ->assertStatus(422)->assertJsonFragment(['mensagem' => $props['abatimento']['motivo']]);
    expect(draRetrato($this))->toBe($this->antes);

    // Devolver segue normal na mesma venda (só o abatimento espera o contador).
    draConcluir($this, [draDevolver($this, $this->linhaP, 1)])->assertOk();
    expect(draRetrato($this))->toBe(draRetratoCom($this, ['P' => 21.0], ['P' => 1.0], 100.0));
});

it('UC-DVREG-18 [T0] abater e refazer na venda do 99 → 404, e nada do 99 muda', function () {
    $estoqueOutro = EstoqueFixture::currentStock($this->r, 0, $this->locOutro);
    $ocorrenciasOutro = DevolucaoOcorrencia::withoutGlobalScopes()->where('business_id', $this->outroBizId)->count();

    draConcluir($this, [draAbater($this, $this->vendaOutro['sell_line_id'], 50)], [], $this->vendaOutro['transaction_id'])->assertNotFound();
    draConcluir($this, [draRefazer($this, $this->vendaOutro['sell_line_id'], 1)], ['refacao_tipo' => 'garantia', 'refacao_motivo' => 'Erro de arte'], $this->vendaOutro['transaction_id'])->assertNotFound();
    // Linha do 99 dentro da venda do 98: não é desta venda.
    draConcluir($this, [draAbater($this, $this->vendaOutro['sell_line_id'], 50)])->assertStatus(422);

    expect(EstoqueFixture::currentStock($this->r, 0, $this->locOutro))->toBe($estoqueOutro)
        ->and(DevolucaoOcorrencia::withoutGlobalScopes()->where('business_id', $this->outroBizId)->count())->toBe($ocorrenciasOutro)
        ->and((float) DB::table('transaction_sell_lines')->where('id', $this->vendaOutro['sell_line_id'])->value('quantity_returned'))->toBe(0.0)
        ->and(DB::table('transactions')->where('business_id', $this->outroBizId)->where('type', 'sell_return')
            ->where('return_parent_id', $this->vendaOutro['transaction_id'])->exists())->toBeFalse();
    if (Schema::hasTable('pcp_ordens') && Schema::hasColumn('pcp_ordens', 'devolucao_item_id')) {
        expect(DB::table('pcp_ordens')->where('business_id', $this->outroBizId)->where('origem', 'retrabalho')
            ->where('transaction_id', $this->vendaOutro['transaction_id'])->count())->toBe(0);
    }
    expect(draRetrato($this))->toBe($this->antes);
});

// ── Gaveta ──────────────────────────────────────────────────────────────────────────────────

it('UC-DVOC-29 a gaveta mostra a resolução de cada item, a refação, a Nota de Crédito e o abatimento', function () {
    draExigeRefacao();
    $oc = draConcluir($this, [
        draDevolver($this, $this->linhaP, 3),
        draAbater($this, $this->linhaB, 10),
        draRefazer($this, $this->linhaK, 2),
    ], ['refacao_tipo' => 'garantia', 'refacao_motivo' => 'Medida errada'])->assertOk()->json('ocorrencia');

    $d = draDetalhe($this, (int) $oc['id']);
    $itens = collect($d['itens'])->keyBy('resolucao');
    expect($itens->keys()->sort()->values()->all())->toBe(['abater', 'devolver', 'refazer'])
        ->and((float) $itens['abater']['percentual'])->toBe(10.0)
        ->and((float) $itens['abater']['base_abatimento'])->toBe(500.0)
        ->and((float) $itens['abater']['total'])->toBe(50.0)
        ->and((float) $itens['devolver']['total'])->toBe(300.0)
        ->and((float) $itens['refazer']['total'])->toBe(0.0)
        ->and((float) $d['totais']['abatimento'])->toBe(50.0)
        ->and((float) $d['totais']['total'])->toBe(350.0)
        ->and($d['refacao']['tipo'])->toBe('garantia')
        ->and($d['refacao']['motivo'])->toBe('Medida errada')
        ->and($d['refacao']['ordens'])->toHaveCount(1)
        ->and($d['refacao']['ordens'][0]['ordem_id'])->toBe((int) draOrdens($this)->first()->id)
        ->and($d['refacao']['pendente'])->toBeFalse()
        // Venda sem NF-e: o abatimento ficou só no financeiro, nada pendente.
        ->and($d['nota_credito']['modo'])->toBe('financeiro')
        ->and($d['nota_credito']['pendente'])->toBeFalse()
        ->and($d['acoes']['documentos'])->toBeFalse();
});

it('UC-DVOC-30 [T0] "Gerar documentos pendentes" abre só o que falta e repetir não duplica; a ocorrência do 99 é 404', function () {
    draExigeRefacao();
    $oc = draConcluir($this, [draRefazer($this, $this->linhaK, 2)], ['refacao_tipo' => 'garantia', 'refacao_motivo' => 'Erro de arte'])
        ->assertOk()->json('ocorrencia');
    expect(draOrdens($this))->toHaveCount(1);

    // A OS some (falha simulada na conclusão): a gaveta acusa a pendência.
    DB::table('devolucao_ocorrencia_itens')->where('business_id', $this->bizId)->where('ocorrencia_id', $oc['id'])->update(['ordem_id' => null]);
    DB::table('pcp_ordens')->where('business_id', $this->bizId)->where('origem', 'retrabalho')->where('transaction_id', $this->venda['transaction_id'])->delete();
    $d = draDetalhe($this, (int) $oc['id']);
    expect($d['refacao']['pendente'])->toBeTrue()->and($d['acoes']['documentos'])->toBeTrue();

    $this->withHeaders(draJson())->post("/vendas/devolucoes/{$oc['id']}/documentos")->assertOk()
        ->assertJsonPath('documentos.refacao.ok', true);
    $this->withHeaders(draJson())->post("/vendas/devolucoes/{$oc['id']}/documentos")->assertOk();
    expect(draOrdens($this))->toHaveCount(1)
        ->and(draDetalhe($this, (int) $oc['id'])['acoes']['documentos'])->toBeFalse();

    // Tier 0: a ocorrência do 99 não existe para o 98.
    $this->withHeaders(draJson())->post("/vendas/devolucoes/{$this->ocorrenciaOutro->id}/documentos")->assertNotFound();
    expect(draRetrato($this))->toBe($this->antes);
});

it('UC-DVOC-31 [E0] cancelar desfaz a OS e a venda em rascunho; venda nova finalizada recusa e nada muda', function () {
    draExigeRefacao();
    $res = draConcluir($this, [draRefazer($this, $this->linhaK, 2)], ['refacao_tipo' => 'cobravel', 'refacao_motivo' => 'Erro de arte'])->assertOk();
    $ocId = (int) $res->json('ocorrencia.id');
    $novaId = (int) DevolucaoOcorrencia::withoutGlobalScopes()->findOrFail($ocId)->refacao_venda_id;
    $osId = (int) draOrdens($this)->first()->id;

    // A venda nova foi finalizada pelo vendedor: o cancelamento é recusado e tudo fica.
    DB::table('transactions')->where('id', $novaId)->update(['status' => 'final']);
    $this->withHeaders(draJson())->post("/vendas/devolucoes/{$ocId}/cancelar", ['motivo' => 'cliente desistiu'])
        ->assertStatus(422)->assertJsonFragment(['mensagem' => (function () use ($novaId, $ocId) {
            $nova = DB::table('transactions')->where('id', $novaId)->value('invoice_no');
            $numero = DevolucaoOcorrencia::withoutGlobalScopes()->findOrFail($ocId)->numero;

            return "A venda da refação {$nova} já foi finalizada: cancele-a em Vendas antes de cancelar a ocorrência {$numero}.";
        })()]);
    $o = DevolucaoOcorrencia::withoutGlobalScopes()->findOrFail($ocId);
    expect($o->estado)->toBe(DevolucaoOcorrencia::ESTADO_CONCLUIDA)
        ->and((int) $o->refacao_venda_id)->toBe($novaId);
    $etapa = DB::table('pcp_ordens as o')->join('sale_process_stages as s', 's.id', '=', 'o.current_stage_id')->where('o.id', $osId)->first(['s.key', 's.is_cancelled']);
    expect((bool) $etapa->is_cancelled)->toBeFalse();

    // Volta a rascunho: cancelar cancela a OS e exclui a venda nova.
    DB::table('transactions')->where('id', $novaId)->update(['status' => 'draft']);
    $this->withHeaders(draJson())->post("/vendas/devolucoes/{$ocId}/cancelar", ['motivo' => 'cliente desistiu'])->assertOk();
    $o = DevolucaoOcorrencia::withoutGlobalScopes()->findOrFail($ocId);
    expect($o->estado)->toBe(DevolucaoOcorrencia::ESTADO_CANCELADA)
        ->and($o->refacao_venda_id)->toBeNull()
        ->and(\App\Transaction::where('id', $novaId)->exists())->toBeFalse()
        ->and(DB::table('transaction_sell_lines')->where('transaction_id', $novaId)->count())->toBe(0);
    $etapa = DB::table('pcp_ordens as o')->join('sale_process_stages as s', 's.id', '=', 'o.current_stage_id')->where('o.id', $osId)->first(['s.is_cancelled']);
    expect((bool) $etapa->is_cancelled)->toBeTrue();
    expect(draRetrato($this))->toBe($this->antes);
});

it('UC-DVOC-31 [V0][E0] cancelar o abatimento devolve o valor à venda; com Nota de Crédito valendo, recusa', function () {
    $oc = draConcluir($this, [draAbater($this, $this->linhaB, 40)])->assertOk()->json('ocorrencia');
    expect(draRetrato($this))->toBe(draRetratoCom($this, [], [], 200.0));

    if (class_exists(DevolucaoService::class) && Schema::hasTable('nfe_emissoes')) {
        // Uma Nota de Crédito autorizada para a ocorrência trava o cancelamento.
        $nota = NfeEmissao::withoutGlobalScopes()->create([
            'business_id' => $this->bizId, 'modelo' => '55', 'serie' => '1', 'numero' => 994301,
            'chave_44' => str_repeat('5', 44), 'status' => 'autorizada', 'xml_path' => 'nfe-brasil/dra/nc.xml', 'valor_total' => 200,
            'metadata' => ['nota_credito' => ['ocorrencia_id' => (int) $oc['id'], 'venda_id' => (int) $this->venda['transaction_id'], 'linhas' => [$this->linhaB]]],
        ]);
        $this->withHeaders(draJson())->post("/vendas/devolucoes/{$oc['id']}/cancelar", ['motivo' => 'cliente desistiu'])
            ->assertStatus(422);
        expect(DevolucaoOcorrencia::withoutGlobalScopes()->findOrFail($oc['id'])->estado)->toBe(DevolucaoOcorrencia::ESTADO_CONCLUIDA)
            ->and(draRetrato($this))->toBe(draRetratoCom($this, [], [], 200.0));
        $nota->forceFill(['status' => 'cancelada'])->save();
    }

    $this->withHeaders(draJson())->post("/vendas/devolucoes/{$oc['id']}/cancelar", ['motivo' => 'cliente desistiu'])->assertOk();
    // Sem ocorrência efetivada, o sell_return sai: a venda volta a valer 1.600,00.
    expect(draRetrato($this))->toBe($this->antes);
});
