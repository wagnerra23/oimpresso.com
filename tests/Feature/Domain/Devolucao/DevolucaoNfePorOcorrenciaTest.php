<?php

// @covers-us US-SELL-066
// @covers-us US-NFE-064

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
 * Onda 2 do roteiro Devolução V3.2 · uma NF-e de devolução por ocorrência (ADR 0465 decisão 8).
 *
 *   DevolucaoService::planoDaOcorrencia / dadosDaOcorrencia / emitirDaOcorrencia
 *   GET  /vendas/devolucoes/{id}/nfe/previa   → prévia (itens, totais, texto complementar, XML)
 *   POST /vendas/devolucoes/{id}/nfe          → emite
 *   POST /vendas/devolucoes/venda/{venda}/concluir com emitir_nfe → emite no recebimento
 *
 * UCs: resources/js/Pages/SellReturn/Ocorrencias/Index.casos.md (UC-DVOC-19..23) e
 * Registrar.casos.md (UC-DVREG-11). O imposto da nota (ST, IPI, PIS/COFINS de entrada, DIFAL) está
 * provado em Modules/NfeBrasil/Tests/Feature/NfeDevolucaoTest.php (UC-NFE-DEV2-*).
 *
 * Tenants: 98 (dono) × 99 (vítima). Nunca biz=4. A SEFAZ nunca é chamada: o NfeService é trocado
 * por um espião que guarda o `dadosNfe` (o mesmo array que iria à SEFAZ).
 *
 * REGRA MESTRE — CONTA À MÃO (independente do código):
 *
 *   venda V: 5 un × 10,00 = 50,00; NF-e de origem 55 autorizada: vProd 50,00, ICMS 18% = 9,00
 *   ocorrência DV recebida de 2 un:
 *     a NF-e declara o item 1 com 2 un · vProd 50,00 × 2/5 = 20,00 · vBC 20,00 ·
 *     vICMS 9,00 × 2/5 = 3,60 · vNF 20,00 · CFOP 5102 → 1202 · referência por item (nItem 1)
 *   montar a prévia ou o plano NÃO grava nada: nenhuma linha em nfe_emissoes, estoque e
 *     quantity_returned iguais ao depois do recebimento (7 e 2)
 *   outra NF-e de devolução da mesma origem que já declarou as 2 un → a ocorrência recusa (passaria de 2)
 *
 * Não roda local (proibicoes.md: Pest só no CI). Lane: domain-pest.yml (MySQL, descobre a pasta).
 */
uses(DatabaseTransactions::class);

function dnfUsuario(int $bizId, array $permissoes): User
{
    $id = DB::table('users')->insertGetId([
        'first_name' => 'DNF Devolucao',
        'username' => 'dnf_' . uniqid(),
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

function dnfComo(object $test, User $user): void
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
    // O serviço chamado fora de uma requisição HTTP (registrar/receber no beforeEach) lê a sessão
    // pela request (Util::generateReferenceNumber): liga a mesma sessão a ela.
    request()->setLaravelSession(app('session')->driver());
}

function dnfJson(): array
{
    return ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];
}

/** XML de venda autorizada com os itens na ordem do emissor (`linhasDaVenda`), ICMS00 a 18%. */
function dnfXml(array $linhas, string $mod = '55'): string
{
    $dets = '';
    foreach ($linhas as $i => $l) {
        $n = $i + 1;
        $q = number_format((float) $l['quantidade'], 4, '.', '');
        $vProd = number_format((float) $l['quantidade'] * 10, 2, '.', '');
        $vIcms = number_format((float) $l['quantidade'] * 10 * 0.18, 2, '.', '');
        $dets .= "<det nItem=\"{$n}\"><prod><cProd>{$l['cprod']}</cProd><cEAN>SEM GTIN</cEAN><xProd>PRODUTO {$n}</xProd><NCM>61091000</NCM>"
            . "<CFOP>5102</CFOP><uCom>UN</uCom><qCom>{$q}</qCom><vUnCom>10.0000000000</vUnCom><vProd>{$vProd}</vProd>"
            . "<cEANTrib>SEM GTIN</cEANTrib><uTrib>UN</uTrib><qTrib>{$q}</qTrib><vUnTrib>10.0000000000</vUnTrib><indTot>1</indTot></prod>"
            . "<imposto><ICMS><ICMS00><orig>0</orig><CST>00</CST><modBC>3</modBC><vBC>{$vProd}</vBC><pICMS>18.0000</pICMS>"
            . "<vICMS>{$vIcms}</vICMS></ICMS00></ICMS></imposto></det>";
    }

    return '<?xml version="1.0" encoding="UTF-8"?><NFe xmlns="http://www.portalfiscal.inf.br/nfe">'
        . '<infNFe Id="NFe42261211222333000181' . $mod . '0010000009871000009870" versao="4.00">'
        . "<ide><mod>{$mod}</mod><serie>1</serie><nNF>987</nNF><dhEmi>2026-11-20T10:00:00-03:00</dhEmi></ide>"
        . '<emit><CNPJ>11222333000181</CNPJ><xNome>EMPRESA TESTE</xNome><enderEmit><UF>SC</UF></enderEmit></emit>' // pii-allowlist (CNPJ fictício de documentação)
        . '<dest><CNPJ>11222333000181</CNPJ><xNome>CLIENTE TESTE LTDA</xNome><indIEDest>9</indIEDest>' // pii-allowlist (CNPJ fictício)
        . '<enderDest><xLgr>RUA DO CLIENTE</xLgr><nro>1</nro><xBairro>CENTRO</xBairro><cMun>4218707</cMun><xMun>TUBARAO</xMun><UF>SC</UF></enderDest></dest>'
        . $dets . '<total><ICMSTot><vNF>50.00</vNF></ICMSTot></total></infNFe></NFe>';
}

/** Nota de origem da venda do 98, autorizada, com o XML no storage. */
function dnfOrigem(object $t, string $mod = '55', string $status = 'autorizada'): NfeEmissao
{
    $linhas = app(NfeService::class)->linhasDaVenda($t->bizId, $t->venda['transaction_id']);
    $caminho = 'nfe-brasil/dnf/' . uniqid() . '.xml';
    Storage::disk('nfe_fiscal')->put($caminho, dnfXml($linhas, $mod));

    // Faixa sorteada termina em 993899: UC-DVOC-20 e UC-DVOC-22 gravam 993999 e 993998 fixos
    // na mesma chave (business, modelo 55, série 1) e colidiam quando o sorteio caía neles.
    return NfeEmissao::create([
        'business_id' => $t->bizId, 'transaction_id' => $t->venda['transaction_id'], 'modelo' => $mod, 'serie' => '1',
        'numero' => random_int(993000, 993899), 'chave_44' => '42261211222333000181' . $mod . '0010000009871000009870',
        'status' => $status, 'xml_path' => $caminho, 'valor_total' => 50, 'emitido_em' => now()->subDays(2),
    ]);
}

/** NfeService que não vai à SEFAZ: guarda o `dadosNfe` e devolve uma emissão não salva. */
function dnfEspiao(ArrayObject $cap): NfeService
{
    $espiao = new class($cap) extends NfeService {
        public function __construct(private ArrayObject $cap)
        {
            parent::__construct(app(CertificadoService::class));
        }

        public function emitir(int $businessId, array $dadosNfe): NfeEmissao
        {
            $this->cap['biz'] = $businessId;
            $this->cap['dados'] = $dadosNfe;
            $this->cap['n'] = ($this->cap['n'] ?? 0) + 1;

            return (new NfeEmissao())->forceFill(['business_id' => $businessId, 'status' => 'enviando', 'numero' => 7]);
        }
    };
    app()->instance(NfeService::class, $espiao);
    app()->forgetInstance(DevolucaoService::class);

    return $espiao;
}

function dnfRetrato(object $t): array
{
    return [
        'estoque' => EstoqueFixture::currentStock($t->p, 0, $t->loc),
        'devolvido' => round((float) DB::table('transaction_sell_lines')->where('id', $t->venda['sell_line_id'])->value('quantity_returned'), 4),
        'nfe_emissoes' => NfeEmissao::where('business_id', $t->bizId)->count(),
    ];
}

function dnfErro(callable $fn): ?string
{
    try {
        $fn();

        return null;
    } catch (RuntimeException $e) {
        return $e->getMessage();
    }
}

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS ausente — roda na lane MySQL (domain-pest).');
    }
    foreach (['devolucao_ocorrencias', 'devolucao_ocorrencia_itens', 'nfe_emissoes', 'users'] as $tabela) {
        if (! Schema::hasTable($tabela)) {
            $this->markTestSkipped("Tabela {$tabela} ausente — roda na lane MySQL com as migrations.");
        }
    }
    Storage::fake();
    Storage::fake('nfe_fiscal');
    config(['nfebrasil.devolucao_pela_venda' => true, 'nfebrasil.devolucao_pela_venda_business_ids' => [],
        'fiscal.devolucao_nfce' => false, 'fiscal.devolucao_referencia' => 'item', 'fiscal.devolucao_pis_cofins' => 'credito']);

    $this->bizId = (int) $this->seededTenant()->id;
    $this->outroBizId = (int) $this->seededSupportClientTenant()->id;
    expect($this->outroBizId)->not->toBe($this->bizId);

    $this->loc = EstoqueFixture::locationId($this->bizId);
    $this->p = EstoqueFixture::singleProduct($this->bizId);
    EstoqueFixture::setStock($this->p, 0, $this->loc, 5.0);
    $this->venda = EstoqueFixture::saleWithLine($this->p, 0, $this->loc, 5.0, 10.00);

    $this->usuario = dnfUsuario($this->bizId, ['access_sell_return', 'access_all_locations', 'fiscal.nfe.acoes']);
    dnfComo($this, $this->usuario);

    // Ocorrência recebida de 2 un (efetiva: estoque 5 → 7, devolvido 0 → 2).
    $this->ocorrencia = app(OcorrenciaDevolucaoVenda::class)->registrar(
        $this->bizId,
        $this->venda['transaction_id'],
        [['sell_line_id' => $this->venda['sell_line_id'], 'quantidade' => 2, 'motivo' => 'desistencia']],
        ['created_by' => $this->usuario->id]
    );
    expect(dnfRetrato($this))->toBe(['estoque' => 7.0, 'devolvido' => 2.0, 'nfe_emissoes' => NfeEmissao::where('business_id', $this->bizId)->count()]);
});

// ── Plano e dados da nota ─────────────────────────────────────────────────────────────────────

it('UC-DVOC-19 · [V0] a NF-e da ocorrência declara os itens DELA, pela fração da origem, e montar não grava nada', function () {
    $origem = dnfOrigem($this);
    $antes = dnfRetrato($this);

    $svc = app(DevolucaoService::class);
    $plano = $svc->planoDaOcorrencia($this->bizId, (int) $this->ocorrencia->id);
    $dados = $svc->dadosDaOcorrencia($this->bizId, (int) $this->ocorrencia->id);
    $det = $dados['dets'][0];

    expect($plano['itens'])->toBe([1 => 2.0])
        ->and($plano['origem']->id)->toBe($origem->id)
        ->and($dados['fin_nfe'])->toBe(4)
        ->and($dados['tp_nf'])->toBe(0)
        ->and(isset($dados['ref_nfe']))->toBeFalse()
        ->and($det['dfe_referenciado'])->toBe(['chave' => (string) $origem->chave_44, 'n_item' => 1])
        ->and($det['cfop'])->toBe('1202')
        ->and($det['qcom'])->toBe(2.0)
        ->and($det['vprod'])->toBe(20.0)          // 50,00 × 2/5
        ->and($det['icms']['vbc'])->toBe(20.0)
        ->and($det['icms']['vicms'])->toBe(3.6)   // 9,00 × 2/5
        ->and($dados['total']['v_nf'])->toBe(20.0)
        ->and($dados['metadata']['devolucao']['ocorrencia_id'])->toBe((int) $this->ocorrencia->id)
        ->and($dados['metadata']['devolucao']['origem_id'])->toBe((int) $origem->id)
        ->and($dados['inf_cpl'])->toContain("ocorrencia {$this->ocorrencia->numero}")
        ->and($dados['inf_cpl'])->toContain('NF-e 987 serie 1 de 20/11/2026, valor 50,00');

    // Montar o plano e os dados não grava nada.
    expect(dnfRetrato($this))->toBe($antes);
});

it('UC-DVOC-20 · emitir manda o dadosNfe ao emissor uma vez, marca a ocorrência "com NF-e" e a segunda tentativa recusa', function () {
    dnfOrigem($this);
    $cap = new ArrayObject();
    dnfEspiao($cap);

    $r = $this->withHeaders(dnfJson())->post("/vendas/devolucoes/{$this->ocorrencia->id}/nfe");
    $r->assertOk();
    expect($r->json('nfe.ok'))->toBeTrue()
        ->and($cap['n'])->toBe(1)
        ->and($cap['biz'])->toBe($this->bizId)
        ->and($cap['dados']['metadata']['devolucao']['ocorrencia_id'])->toBe((int) $this->ocorrencia->id)
        ->and(DB::table('devolucao_ocorrencias')->where('id', $this->ocorrencia->id)->value('modo'))->toBe(DevolucaoOcorrencia::MODO_COM_NFE);

    // A nota "a caminho" passa a valer para a ocorrência: a segunda tentativa recusa.
    NfeEmissao::create([
        'business_id' => $this->bizId, 'modelo' => '55', 'serie' => '1', 'numero' => 993999, 'status' => 'enviando', 'valor_total' => 20,
        'metadata' => ['devolucao' => ['origem_id' => 1, 'chave_origem' => '', 'itens' => [1 => 2.0], 'ocorrencia_id' => (int) $this->ocorrencia->id]],
    ]);
    $r2 = $this->withHeaders(dnfJson())->post("/vendas/devolucoes/{$this->ocorrencia->id}/nfe");
    $r2->assertStatus(422);
    expect($r2->json('mensagem'))->toContain('já tem a NF-e de devolução 993999')
        ->and($cap['n'])->toBe(1);
});

it('UC-DVOC-21 · recusas: sem recebimento, sem nota, nota cancelada, NFC-e desligada ou em contingência', function () {
    $svc = app(DevolucaoService::class);
    $id = (int) $this->ocorrencia->id;

    // Sem nota na venda.
    expect(dnfErro(fn () => $svc->planoDaOcorrencia($this->bizId, $id)))->toContain('não tem NF-e (modelo 55) autorizada');

    // NFC-e com a devolução de NFC-e desligada.
    $nfce = dnfOrigem($this, '65');
    expect(dnfErro(fn () => $svc->planoDaOcorrencia($this->bizId, $id)))->toContain('NFC-e');
    // NFC-e em contingência (mesmo com a devolução de NFC-e ligada): espera a autorização.
    config(['fiscal.devolucao_nfce' => true]);
    $nfce->update(['status' => 'contingencia']);
    expect(dnfErro(fn () => $svc->planoDaOcorrencia($this->bizId, $id)))->toContain('contingência');
    // Nota cancelada.
    $nfce->update(['status' => 'cancelada']);
    expect(dnfErro(fn () => $svc->planoDaOcorrencia($this->bizId, $id)))->toContain('cancelada');

    // Ocorrência ainda aguardando o recebimento: recusa antes de procurar a nota da venda (e a
    // venda só tem uma linha em nfe_emissoes — índice único business_id + transaction_id).
    $aguardando = app(OcorrenciaDevolucaoVenda::class)->criarRascunho(
        $this->bizId, $this->venda['transaction_id'],
        [['sell_line_id' => $this->venda['sell_line_id'], 'quantidade' => 1]],
        ['created_by' => $this->usuario->id]
    );
    app(OcorrenciaDevolucaoVenda::class)->confirmar($this->bizId, (int) $aguardando->id);
    expect(dnfErro(fn () => $svc->planoDaOcorrencia($this->bizId, (int) $aguardando->id)))->toContain('ainda não recebeu a mercadoria');
});

it('UC-DVOC-22 · não declara duas vezes: outra NF-e de devolução já declarou as 2 un da linha', function () {
    $origem = dnfOrigem($this);
    // NF-e de devolução antiga (pela venda inteira), autorizada, com o vínculo guardado.
    NfeEmissao::create([
        'business_id' => $this->bizId, 'modelo' => '55', 'serie' => '1', 'numero' => 993998, 'status' => 'autorizada', 'valor_total' => 20,
        'metadata' => ['devolucao' => ['origem_id' => (int) $origem->id, 'chave_origem' => (string) $origem->chave_44, 'itens' => [1 => 2.0]]],
    ]);

    // Já declaradas 2 + agora 2 = 4 > 2 que voltaram.
    expect(dnfErro(fn () => app(DevolucaoService::class)->planoDaOcorrencia($this->bizId, (int) $this->ocorrencia->id)))
        ->toContain('declararia mais do que voltou');
});

it('UC-DVOC-23 · [T0] a ocorrência e a nota de outra empresa não são achadas, nem pela rota', function () {
    dnfOrigem($this);
    // Tenant 99: venda, ocorrência recebida e nota de origem próprias.
    $locOutro = EstoqueFixture::locationId($this->outroBizId);
    $r = EstoqueFixture::singleProduct($this->outroBizId);
    EstoqueFixture::setStock($r, 0, $locOutro, 9.0);
    $vendaOutro = EstoqueFixture::saleWithLine($r, 0, $locOutro, 3.0, 40.00);
    $ocOutro = app(OcorrenciaDevolucaoVenda::class)->registrar(
        $this->outroBizId, $vendaOutro['transaction_id'],
        [['sell_line_id' => $vendaOutro['sell_line_id'], 'quantidade' => 1]],
        ['created_by' => EstoqueFixture::userId($this->outroBizId)]
    );
    $notasOutroAntes = NfeEmissao::where('business_id', $this->outroBizId)->count();

    expect(dnfErro(fn () => app(DevolucaoService::class)->planoDaOcorrencia($this->bizId, (int) $ocOutro->id)))
        ->toContain('não encontrada nesta empresa');
    $this->withHeaders(dnfJson())->post("/vendas/devolucoes/{$ocOutro->id}/nfe")->assertNotFound();
    $this->withHeaders(dnfJson())->get("/vendas/devolucoes/{$ocOutro->id}/nfe/previa")->assertNotFound();
    expect(NfeEmissao::where('business_id', $this->outroBizId)->count())->toBe($notasOutroAntes);
});

it('UC-DVOC-24 · rotas: flag desligada responde 404; sem a permissão fiscal, 403', function () {
    dnfOrigem($this);
    config(['nfebrasil.devolucao_pela_venda' => false]);
    $this->withHeaders(dnfJson())->post("/vendas/devolucoes/{$this->ocorrencia->id}/nfe")->assertNotFound();
    $this->withHeaders(dnfJson())->get("/vendas/devolucoes/{$this->ocorrencia->id}/nfe/previa")->assertNotFound();

    config(['nfebrasil.devolucao_pela_venda' => true]);
    $semFiscal = dnfUsuario($this->bizId, ['access_sell_return', 'access_all_locations']);
    dnfComo($this, $semFiscal);
    $this->withHeaders(dnfJson())->post("/vendas/devolucoes/{$this->ocorrencia->id}/nfe")->assertForbidden();
});

it('UC-DVOC-25 · a prévia mostra itens, totais, texto complementar e avisos, sem gravar nada', function () {
    dnfOrigem($this);
    $antes = dnfRetrato($this);

    $r = $this->withHeaders(dnfJson())->get("/vendas/devolucoes/{$this->ocorrencia->id}/nfe/previa");
    $r->assertOk();
    expect($r->json('itens'))->toHaveCount(1)
        ->and($r->json('itens.0.cfop'))->toBe('1202')
        ->and((float) $r->json('totais.nota'))->toBe(20.0)
        ->and($r->json('referencia'))->toBe('item')
        ->and($r->json('inf_cpl'))->toContain($this->ocorrencia->numero)
        ->and(array_key_exists('xml', $r->json()))->toBeTrue()
        ->and(dnfRetrato($this))->toBe($antes);
});

it('UC-DVOC-26 · NFC-e ligada: o destinatário é o cliente da venda, com CPF e endereço, e o texto traz a assinatura', function () {
    config(['fiscal.devolucao_nfce' => true]);
    dnfOrigem($this, '65');
    $contato = (int) DB::table('contacts')->insertGetId([
        'business_id' => $this->bizId, 'type' => 'customer', 'name' => 'DNF Consumidor', 'contact_id' => 'DNF-' . uniqid(),
        'tax_number' => '12345678909', 'created_by' => $this->usuario->id, 'created_at' => now(), 'updated_at' => now(), // pii-allowlist (CPF fictício de documentação)
    ]);
    DB::table('transactions')->where('id', $this->venda['transaction_id'])->update(['contact_id' => $contato]);
    $svc = app(DevolucaoService::class);

    // Sem endereço: recusa com a frase que a tela mostra.
    expect(dnfErro(fn () => $svc->dadosDaOcorrencia($this->bizId, (int) $this->ocorrencia->id)))->toContain('Cadastre o endereço do cliente');

    DB::table('contacts')->where('id', $contato)->update(['address_line_1' => 'RUA DO CONSUMIDOR', 'city' => 'TUBARAO', 'state' => 'SC']);
    $dados = $svc->dadosDaOcorrencia($this->bizId, (int) $this->ocorrencia->id);
    expect($dados['modelo'])->toBe('55')
        ->and($dados['dest']['cpf'])->toBe('12345678909') // pii-allowlist (CPF fictício)
        ->and(isset($dados['dest']['cnpj']))->toBeFalse()   // o documento da nota de origem não vaza
        ->and($dados['dest']['ind_ie_dest'])->toBe('9')
        ->and($dados['id_dest'])->toBe(1)
        ->and($dados['inf_cpl'])->toContain('referente a NFC-e 987')
        ->and($dados['inf_cpl'])->toContain('Assinatura de quem devolve');
});

// ── Registro: a nota sai no recebimento, dentro do fluxo ─────────────────────────────────────

it('UC-DVREG-11 · concluir com emitir_nfe emite a NF-e da ocorrência nova; a devolução fica salva mesmo se a nota for recusada', function () {
    dnfOrigem($this);
    $cap = new ArrayObject();
    dnfEspiao($cap);

    $r = $this->withHeaders(dnfJson())->post("/vendas/devolucoes/venda/{$this->venda['transaction_id']}/concluir", [
        'itens' => [['sell_line_id' => $this->venda['sell_line_id'], 'quantidade' => 1, 'motivo' => 'desistencia']],
        'receber_agora' => true,
        'emitir_nfe' => true,
    ]);
    $r->assertOk();
    $nova = (int) $r->json('ocorrencia.id');
    expect($r->json('nfe.ok'))->toBeTrue()
        ->and($cap['dados']['metadata']['devolucao']['ocorrencia_id'])->toBe($nova)
        ->and($cap['dados']['dets'][0]['qcom'])->toBe(1.0)
        ->and(dnfRetrato($this)['devolvido'])->toBe(3.0);

    // Sem nota de origem para a venda, a devolução é registrada e a resposta diz por que a nota não saiu.
    NfeEmissao::where('business_id', $this->bizId)->where('transaction_id', $this->venda['transaction_id'])->update(['status' => 'cancelada']);
    $r2 = $this->withHeaders(dnfJson())->post("/vendas/devolucoes/venda/{$this->venda['transaction_id']}/concluir", [
        'itens' => [['sell_line_id' => $this->venda['sell_line_id'], 'quantidade' => 1, 'motivo' => 'desistencia']],
        'receber_agora' => true,
        'emitir_nfe' => true,
    ]);
    $r2->assertOk();
    expect($r2->json('nfe.ok'))->toBeFalse()
        ->and($r2->json('nfe.mensagem'))->toContain('cancelada')
        ->and(dnfRetrato($this)['devolvido'])->toBe(4.0);
});
