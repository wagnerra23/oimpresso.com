<?php

declare(strict_types=1);

// @covers-us US-NFE-010 — a IA propõe os impostos por NCM e só o aceite do contador os faz valer.
// Contrato: resources/js/Pages/NfeBrasil/Tributacao/Index.casos.md — UC-NFTR-111 a 119.

use App\Contracts\Ia\LimiteDeIa;
use App\Exceptions\LimiteDeIaAtingido;
use App\Support\Plataforma\PlanoDaJana;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Modules\Jana\Ai\Agents\ImpostosPorNcmAgent;
use Modules\NfeBrasil\Exceptions\TributacaoNaoConfiguradaException;
use Modules\NfeBrasil\Mail\RevisaoContadorMail;
use Modules\NfeBrasil\Models\NfeContadorLink;
use Modules\NfeBrasil\Models\NfeFiscalRule;
use Modules\NfeBrasil\Services\CertificadoService;
use Modules\NfeBrasil\Services\MotorTributarioService;
use Modules\NfeBrasil\Services\NfeService;
use Modules\NfeBrasil\Services\Operacoes\CatalogoDeOperacoes;
use Modules\NfeBrasil\Services\Tributacao\EnvioAoContador;
use Modules\NfeBrasil\Services\Tributacao\RevisaoContadorService;

uses(Tests\TestCase::class);

const PIA_ROTA = '/nfe-brasil/tributacao/proposta-ia';
const PIA_NCM = '77180001';

/** MySQL-only · tenant fictício 98 e vizinho 99 (ADR 0358). Tudo na transação do teste; a IA é o fake do laravel/ai. */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: produtos, regras e revisões vêm das migrações.');
    }
    DB::beginTransaction();
    $this->a = (int) $this->seededTenant()->id;
    $this->b = (int) $this->seededSupportClientTenant()->id;
    foreach (['nfe_revisoes_contador', 'nfe_contador_links', 'nfe_sugestoes_fiscais', 'nfe_naturezas_produto', 'nfe_fiscal_rules', 'nfe_icms_uf', 'nfe_operacoes_fiscais', 'nfe_business_configs'] as $t) {
        DB::table($t)->whereIn('business_id', [$this->a, $this->b])->delete();
    }
    DB::table('products')->whereIn('business_id', [$this->a, $this->b])->update(['is_inactive' => 1]);
    DB::table('nfe_dfe_itens')->whereIn('business_id', [$this->a, $this->b])->where('ncm', PIA_NCM)->delete();
    DB::table('nfe_ncm_oficial')->delete();
    DB::table('business_locations')->where('business_id', $this->a)->update(['state' => 'SC']);
    Mail::fake();
    $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
    NfeFiscalRule::esquecerVersionamento();
    RevisaoContadorService::esquecerTabela();
    $this->travelTo('2027-01-15 10:00:00');
    piaRegime('lucro_presumido', ['cst' => '00', 'aliquota_icms' => 0.17]);
    piaPro(true);
    piaLimite();
});

afterEach(function () {
    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
});

/** @param array<string,mixed> $padrao */
function piaRegime(string $regime, array $padrao): void
{
    DB::table('nfe_business_configs')->where('business_id', test()->a)->delete();
    DB::table('nfe_business_configs')->insert(['business_id' => test()->a, 'regime' => $regime, 'created_at' => now(), 'updated_at' => now(),
        'tributacao_default' => json_encode($padrao + ['ncm_default' => '49111090', 'cfop' => '5102'])]);
    DB::table('business')->where('id', test()->a)->update(['regime' => $regime === 'simples' ? 1 : 3]);
}

function piaPro(bool $pro): void
{
    test()->pro = $pro; // a rota guarda o controller entre pedidos do mesmo teste: o dublê lê o valor na hora
    $plano = Mockery::mock(PlanoDaJana::class);
    $plano->shouldReceive('ehPro')->andReturnUsing(fn () => test()->pro);
    app()->instance(PlanoDaJana::class, $plano);
}

function piaLimite(?Throwable $erro = null): void
{
    test()->erroDaIa = $erro;
    $limite = Mockery::mock(LimiteDeIa::class);
    $limite->shouldReceive('usar')->andReturnUsing(fn ($b, $o, $fn) => test()->erroDaIa === null ? $fn() : throw test()->erroDaIa);
    app()->instance(LimiteDeIa::class, $limite);
}

function piaProduto(int $biz, string $ncm, string $nome = 'Produto de teste PIA'): int
{
    return (int) DB::table('products')->insertGetId(['name' => $nome, 'business_id' => $biz, 'type' => 'single', 'tax_type' => 'exclusive', 'sku' => 'PIA-' . uniqid(), 'is_inactive' => 0, 'ncm' => $ncm,
        'created_by' => DB::table('business')->where('id', $biz)->value('owner_id'), 'created_at' => now(), 'updated_at' => now()]);
}

/** @param array<string,mixed> $mudar */
function piaIa(array $mudar = [], string $ncm = PIA_NCM): void
{
    // Função, e não lista: a lista acaba no primeiro pedido, e a fila testes-que-avisam repete o pedido antes do teste.
    ImpostosPorNcmAgent::fake(fn (): array => ['itens' => [$mudar + ['ncm' => $ncm, 'produto' => 'ok', 'icms_st' => 'sem_st', 'pis_cofins' => 'normal', 'reforma' => 'integral', 'confianca' => 0.9,
        'motivo' => 'Revenda comum.', 'base_legal' => 'Norma de teste', 'pergunta' => '']]]);
}

/** @param list<string> $permissoes */
function piaEntrar(array $permissoes = ['nfe.tributacao.manage'], ?int $biz = null): \App\User
{
    $u = test()->usuarioComPermissoes($permissoes);
    $biz ??= test()->a;
    test()->actingAs($u)->withSession(['business.id' => $biz, 'user.business_id' => $biz]);

    return $u;
}

/** A empresa manda a lista, o contador abre com o código e fica na sessão dele. */
function piaContador(): NfeContadorLink
{
    $url = test()->postJson('/nfe-brasil/tributacao/revisoes/link', ['nome' => 'Contadora Teste', 'email' => 'cont@contador.test', 'crc' => null])->assertOk()->json('envios.0.url');
    auth()->guard('web')->forgetUser();
    test()->flushSession();
    test()->get($url)->assertOk();
    $codigo = Mail::sent(RevisaoContadorMail::class, fn ($m) => $m->codigo !== null)->last()->codigo;
    test()->post($url, ['codigo' => $codigo])->assertStatus(303);
    test()->pagina = $url;

    return NfeContadorLink::query()->withoutGlobalScopes()->where('business_id', test()->a)->latest('id')->first();
}

/** O item que a NF-e levaria, pelo código da emissão. @return array<string,mixed> */
function piaItem(string $ufDestino, ?bool $contribuinte, ?float $interna = null, int $origem = 0, int $crt = 3): array
{
    return (new NfeService(Mockery::mock(CertificadoService::class)))->montarItensNfe(
        linhas: [['sell_line_id' => null, 'product_id' => 1, 'cprod' => 'T1', 'xprod' => 'TESTE', 'ncm' => PIA_NCM, 'origem' => $origem, 'unidade' => 'UN', 'quantidade' => 1, 'valor_unitario' => 1000.0]],
        valorNota: 1000.0, frete: 0.0, ncmDefault: PIA_NCM, motor: new MotorTributarioService(), businessId: test()->a,
        ufOrigem: 'SC', ufDestino: $ufDestino, internaDestino: $interna, destinatarioContribuinte: $contribuinte, crtDaNota: $crt,
    )['dets'][0];
}

function piaRegras(): array
{
    return DB::table('nfe_fiscal_rules')->where('business_id', test()->a)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
}

it('UC-NFTR-111 · a proposta não muda regra nem nota até o contador aceitar', function () {
    piaProduto($this->a, PIA_NCM);
    piaProduto($this->b, '77189901');
    DB::table('nfe_fiscal_rules')->insert(['business_id' => $this->a, 'ncm' => PIA_NCM, 'uf_origem' => 'SC', 'cfop' => '5102', 'cst' => '00', 'aliquota_icms' => 0.12, 'aliquota_pis' => 0, 'aliquota_cofins' => 0,
        'aliquota_ipi' => 0, 'valida_de' => '2026-01-01', 'created_at' => now(), 'updated_at' => now()]);
    [$regras, $item] = [piaRegras(), piaItem('SC', true)];
    piaIa();
    piaEntrar();

    $r = $this->postJson(PIA_ROTA)->assertOk()->assertJsonPath('criadas', 1)->assertJsonCount(1, 'propostas');
    expect($r->json('propostas.0.ncm'))->toBe(PIA_NCM)
        ->and($r->json('propostas.0.mudancas.cst_pis'))->toBe([null, '01'])
        ->and($r->json('propostas.0.mudancas'))->not->toHaveKey('aliquota_icms') // a alíquota que já valia fica
        ->and(piaRegras())->toBe($regras)->and(piaItem('SC', true))->toEqual($item);
    ImpostosPorNcmAgent::assertPrompted(fn ($p) => str_contains((string) $p->prompt, PIA_NCM) && ! str_contains((string) $p->prompt, '77189901'));
});

it('UC-NFTR-112 · o aceite do contador grava a regra uma vez, e a nota passa a sair com ela', function () {
    piaProduto($this->a, PIA_NCM);
    piaIa();
    $dono = piaEntrar();
    $this->postJson(PIA_ROTA)->assertOk();
    // Sugestão da fila antiga não foi enviada ao contador: a página dele não a mostra.
    DB::table('nfe_sugestoes_fiscais')->insert(['business_id' => $this->a, 'tipo' => 'regra', 'alvo_tipo' => 'regra', 'alvo_id' => 77180002, 'confianca' => 0.5, 'motivo' => 'Motivo da fila antiga',
        'risco' => 'alto', 'status' => 'pendente', 'valor_sugerido' => '{}', 'created_at' => now(), 'updated_at' => now()]);
    $link = piaContador();
    $this->get(test()->pagina)->assertOk()->assertDontSee('Motivo da fila antiga')->assertSee('Proposta da IA. Ainda não vale')->assertSee('NCM ' . PIA_NCM)->assertSee('Devolução de venda')->assertSee('17%');
    $aceitar = "/nfe-brasil/contador/link/{$link->id}/revisoes/{$link->revisao_ids[0]}/aceitar";
    $this->postJson($aceitar)->assertOk();
    $this->postJson($aceitar)->assertStatus(422);

    $regras = piaRegras();
    $revisoes = DB::table('nfe_revisoes_contador')->where('business_id', $this->a)->get();
    expect($regras)->toHaveCount(1)->and($revisoes)->toHaveCount(1)
        ->and((int) $revisoes[0]->regra_id)->toBe((int) $regras[0]['id'])->and($revisoes[0]->status)->toBe('aceita')->and($revisoes[0]->aceito_por_nome)->toBe('Contadora Teste')
        ->and(DB::table('nfe_sugestoes_fiscais')->where('business_id', $this->a)->where('tipo', 'proposta')->value('status'))->toBe('aceita');

    // Duas contas: a da emissão e a feita à mão. 1.000,00 × 17% = 170,00; PIS 0,65% = 6,50; Cofins 3% = 30,00.
    $item = piaItem('SC', true);
    expect($item['cfop'])->toBe('5102')->and($item['icms']['vicms'])->toBe(170.0)->and($item['pis']['vpis'])->toBe(6.5)->and($item['cofins']['vcofins'])->toBe(30.0)
        // Base da reforma: 1.000 − 170 − 6,50 − 30 = 793,50. IBS 0,1% = 0,40 + 0,40 (duas partes de 0,05%); CBS 10,4% = 82,52.
        ->and($item['ibscbs']['vbc'])->toBe(793.5)->and($item['ibscbs']['valor_ibs'])->toBe(0.8)->and($item['ibscbs']['valor_cbs'])->toBe(82.52);

    $this->actingAs($dono)->withSession(['business.id' => $this->a, 'user.business_id' => $this->a]);
    expect($this->getJson('/nfe-brasil/tributacao/revisoes/envios')->json('envios.0.situacao'))->toBe('aprovado');
});

it('UC-NFTR-112 · a regra que mudou depois da proposta não é atropelada', function () {
    piaProduto($this->a, PIA_NCM);
    piaIa();
    piaEntrar();
    $this->postJson(PIA_ROTA)->assertOk();
    $link = piaContador();
    DB::table('nfe_fiscal_rules')->insert(['business_id' => $this->a, 'ncm' => PIA_NCM, 'uf_origem' => 'SC', 'cfop' => '5102', 'cst' => '00', 'aliquota_icms' => 0.07, 'valida_de' => '2027-01-10', 'created_at' => now(), 'updated_at' => now()]);
    $antes = piaRegras();

    $this->postJson("/nfe-brasil/contador/link/{$link->id}/revisoes/{$link->revisao_ids[0]}/aceitar")->assertStatus(422)->assertJsonValidationErrors(['status' => 'mudou depois da proposta']);
    expect(piaRegras())->toBe($antes)->and(DB::table('nfe_revisoes_contador')->where('business_id', $this->a)->value('status'))->toBe('pendente');
});

it('UC-NFTR-112 · o aceite sobre uma regra que já existe cria a versão nova, e a mudança no lugar também é percebida', function () {
    piaProduto($this->a, PIA_NCM);
    $velha = (int) DB::table('nfe_fiscal_rules')->insertGetId(['business_id' => $this->a, 'ncm' => PIA_NCM, 'uf_origem' => 'SC', 'cfop' => '5102', 'cst' => '00', 'aliquota_icms' => 0.12, 'valida_de' => '2026-01-01', 'created_at' => now(), 'updated_at' => now()]);
    piaIa();
    piaEntrar();
    $this->postJson(PIA_ROTA)->assertOk()->assertJsonPath('propostas.0.mudancas.cst_pis', [null, '01']);
    $link = piaContador();
    // O envio também põe na lista a regra de hoje, que ainda não tinha revisão.
    $revisao = (int) DB::table('nfe_revisoes_contador')->where('business_id', $this->a)->whereNotNull('sugestao_id')->value('id');
    expect($link->revisao_ids)->toHaveCount(2)->toContain($revisao);
    $aceitar = "/nfe-brasil/contador/link/{$link->id}/revisoes/{$revisao}/aceitar";

    DB::table('nfe_fiscal_rules')->where('id', $velha)->update(['aliquota_icms' => 0.07]);
    $this->postJson($aceitar)->assertStatus(422);
    DB::table('nfe_fiscal_rules')->where('id', $velha)->update(['aliquota_icms' => 0.12]);
    $this->postJson($aceitar)->assertOk();

    $item = piaItem('SC', true);
    expect(piaRegras())->toHaveCount(2)->and($item['icms']['vicms'])->toBe(120.0)->and($item['pis']['cst'])->toBe('01')
        // O aceite não abre revisão nova, e a da regra antiga sai da lista junto com ela.
        ->and(DB::table('nfe_revisoes_contador')->where('business_id', $this->a)->count())->toBe(2)
        ->and(EnvioAoContador::aConferir($this->a)->count())->toBe(0);
});

it('UC-NFTR-112 · pedir ajuste não grava regra e vira chamado', function () {
    piaProduto($this->a, PIA_NCM);
    piaIa();
    piaEntrar();
    $this->postJson(PIA_ROTA)->assertOk();
    $link = piaContador();
    $this->postJson("/nfe-brasil/contador/link/{$link->id}/revisoes/{$link->revisao_ids[0]}/ajuste", ['comentario' => 'Aqui é 12%.'])->assertOk();

    expect(piaRegras())->toBe([])
        ->and(DB::table('voz_sinais')->where('business_id', $this->a)->orderByDesc('id')->value('texto'))->toContain('NCM ' . PIA_NCM)->toContain('proposta da IA');
});

it('UC-NFTR-113 · a venda para outro estado troca o CFOP e o ICMS, e a prévia diz o mesmo que a nota', function () {
    piaProduto($this->a, PIA_NCM);
    foreach (['SP' => 0.18, 'BA' => 0.205] as $uf => $interna) {
        DB::table('nfe_icms_uf')->insert(['business_id' => $this->a, 'uf_origem' => 'SC', 'uf_destino' => $uf, 'aliquota_interna' => $interna, 'aliquota_interestadual' => $uf === 'SP' ? 0.12 : 0.07, 'created_at' => now(), 'updated_at' => now()]);
    }
    piaIa();
    piaEntrar();
    $previa = collect($this->postJson(PIA_ROTA)->assertOk()->json('propostas.0.situacoes'))->keyBy('caso');
    $link = piaContador();
    $this->postJson("/nfe-brasil/contador/link/{$link->id}/revisoes/{$link->revisao_ids[0]}/aceitar")->assertOk();

    // SC→SP 12% e SC→BA 7% (Resolução do Senado 22/1989); DIFAL = interna do destino − interestadual.
    foreach ([['SP', true, '6102', 120.0, null], ['SP', false, '6108', 120.0, 60.0], ['BA', true, '6102', 70.0, null], ['BA', false, '6108', 70.0, 135.0]] as [$uf, $contribuinte, $cfop, $icms, $difal]) {
        $item = piaItem($uf, $contribuinte, $uf === 'SP' ? 0.18 : 0.205);
        $linha = $previa[($contribuinte ? 'Empresa com inscrição estadual' : 'Pessoa física ou empresa sem inscrição estadual') . ", {$uf}"];
        expect($item['cfop'])->toBe($cfop)->and($item['icms']['vicms'])->toBe($icms)->and($item['difal']['v_difal'] ?? null)->toBe($difal)
            ->and($linha['cfop'])->toBe($cfop)->and(round($linha['icms'] * 1000, 2))->toBe($icms)->and($linha['difal'] === null ? null : round($linha['difal'] * 1000, 2))->toBe($difal);
    }
    // Importado: 4% em qualquer destino (Resolução do Senado 13/2012).
    expect(piaItem('BA', true, 0.205, origem: 1)['icms']['vicms'])->toBe(40.0);
});

it('UC-NFTR-113 · regra sem a marca da proposta sai para outro estado como sempre saiu', function () {
    DB::table('nfe_fiscal_rules')->insert(['business_id' => $this->a, 'ncm' => PIA_NCM, 'uf_origem' => 'SC', 'cfop' => '5102', 'cst' => '00', 'aliquota_icms' => 0.17, 'valida_de' => '2026-01-01', 'created_at' => now(), 'updated_at' => now()]);
    $item = piaItem('SP', true, 0.18);
    expect($item['cfop'])->toBe('5102')->and($item['icms']['vicms'])->toBe(170.0);
});

it('UC-NFTR-113 · com ICMS-ST já retido, a venda para fora para antes da nota e diz o que falta', function () {
    piaProduto($this->a, PIA_NCM);
    piaIa(['icms_st' => 'ja_retido']);
    piaEntrar();
    $this->postJson(PIA_ROTA)->assertOk()->assertJsonPath('propostas.0.mudancas.cfop', [null, '5405'])->assertJsonPath('propostas.0.mudancas.cst', [null, '60']);
    $link = piaContador();
    $this->postJson("/nfe-brasil/contador/link/{$link->id}/revisoes/{$link->revisao_ids[0]}/aceitar")->assertOk();

    expect(piaItem('SC', false)['icms']['vicms'])->toBe(0.0)
        ->and(fn () => piaItem('SP', true, 0.18))->toThrow(TributacaoNaoConfiguradaException::class, 'com destino SP');
});

it('UC-NFTR-113 · o Simples segue no DAS, dentro e fora do estado', function () {
    piaRegime('simples', ['csosn' => '102']);
    piaProduto($this->a, PIA_NCM);
    piaIa(['pis_cofins' => 'monofasico']);
    piaEntrar();
    $this->postJson(PIA_ROTA)->assertOk()->assertJsonPath('propostas.0.mudancas.cst_pis', [null, '04']);
    $link = piaContador();
    $this->postJson("/nfe-brasil/contador/link/{$link->id}/revisoes/{$link->revisao_ids[0]}/aceitar")->assertOk();

    foreach ([['SC', true, '5102'], ['SP', true, '6102'], ['SP', false, '6108']] as [$uf, $contribuinte, $cfop]) {
        $item = piaItem($uf, $contribuinte, $uf === 'SP' ? 0.18 : null, crt: 1);
        expect($item['cfop'])->toBe($cfop)->and($item['icms']['cst_csosn'])->toBe('102')->and($item['icms']['vicms'])->toBe(0.0)->and($item['difal'])->toBeNull()->and($item['pis']['cst'])->toBe('04');
    }
});

it('UC-NFTR-113 · toda nota que o sistema tira aparece, com a origem do imposto', function () {
    piaEntrar();
    $notas = collect($this->getJson(PIA_ROTA)->assertOk()->json('outras_notas'))->keyBy('nota');
    foreach (CatalogoDeOperacoes::OPERACOES as $o) {
        expect($notas)->toHaveKey($o['nome'])->and($notas[$o['nome']]['imposto'])->not->toBe('');
    }
    expect($notas['Devolução de venda (o cliente devolve)']['imposto'])->toContain('Copiado da nota de venda')
        ->and($notas)->toHaveKeys(['Bonificação ou brinde', 'Devolução de compra (ao fornecedor)', 'Compra do fornecedor'])
        ->and($notas['Mandar para conserto']['cfop'])->toBe('5915 ou 6915')->and($notas['Receber de volta do conserto']['sentido'])->toBe('entrada');
});

it('UC-NFTR-114 · na dúvida a IA pergunta, e pergunta não se aceita', function () {
    piaProduto($this->a, PIA_NCM);
    piaIa(['icms_st' => 'duvida', 'pergunta' => 'O produto é autopeça?']);
    piaEntrar();
    $this->postJson(PIA_ROTA)->assertOk()->assertJsonPath('propostas.0.so_pergunta', true)->assertJsonPath('propostas.0.mudancas', []);
    $link = piaContador();
    $this->get(test()->pagina)->assertOk()->assertSee('O produto é autopeça?')->assertSee('Responder')->assertDontSee('>Aceitar<', false);
    $this->postJson("/nfe-brasil/contador/link/{$link->id}/revisoes/{$link->revisao_ids[0]}/aceitar")->assertStatus(422);
    expect(piaRegras())->toBe([]);
});

it('UC-NFTR-114 · resposta fora do combinado, alíquota inventada e NCM alheio não entram', function () {
    piaProduto($this->a, PIA_NCM);
    piaEntrar();
    piaIa(['icms_st' => 'inventado']);
    $this->postJson(PIA_ROTA)->assertStatus(422)->assertJsonValidationErrors(['ia' => 'não respondeu agora']);
    piaIa([], '77189999');
    $this->postJson(PIA_ROTA)->assertStatus(422);
    expect(DB::table('nfe_sugestoes_fiscais')->where('business_id', $this->a)->count())->toBe(0);

    piaIa(['aliquota_icms' => 0.99, 'cfop' => '5949']);
    $this->postJson(PIA_ROTA)->assertOk()->assertJsonPath('propostas.0.mudancas.aliquota_icms', [null, 0.17])->assertJsonPath('propostas.0.mudancas.cfop', [null, '5102']);
});

it('UC-NFTR-115 · sem Jana Pro, sem permissão ou no limite de IA, a rota recusa e a IA não é chamada', function () {
    piaProduto($this->a, PIA_NCM);
    ImpostosPorNcmAgent::fake();
    piaEntrar([]);
    $this->getJson(PIA_ROTA)->assertForbidden();
    $this->postJson(PIA_ROTA)->assertForbidden();

    piaEntrar();
    piaPro(false);
    $this->getJson(PIA_ROTA)->assertOk()->assertJsonPath('pro', false);
    $this->postJson(PIA_ROTA)->assertForbidden()->assertJsonPath('message', 'Configurar os impostos com a IA faz parte do Jana Pro.');

    piaPro(true);
    piaLimite(new LimiteDeIaAtingido(['respostas' => 1, 'franquia' => 1, 'parada' => true, 'conversa_parada' => false, 'volta_em' => '2027-02-01']));
    $this->postJson(PIA_ROTA)->assertStatus(429);
    ImpostosPorNcmAgent::assertNeverPrompted();
});

it('UC-NFTR-116 · a empresa tira uma linha, e a vizinha não alcança a proposta', function () {
    piaProduto($this->a, PIA_NCM);
    piaIa();
    $dono = piaEntrar();
    $id = $this->postJson(PIA_ROTA)->assertOk()->json('propostas.0.id');
    // O NCM com proposta aberta não é proposto de novo.
    $this->postJson(PIA_ROTA)->assertStatus(422)->assertJsonValidationErrors(['ia' => 'Não há produto novo']);

    piaEntrar(biz: $this->b);
    $this->postJson(PIA_ROTA . "/{$id}/tirar")->assertNotFound();
    $this->actingAs($dono)->withSession(['business.id' => $this->a, 'user.business_id' => $this->a]);
    $this->postJson("/nfe-brasil/tributacao/sugestoes/{$id}/aceitar", ['confirmou_leitura' => true])->assertStatus(422);
    $this->postJson(PIA_ROTA . "/{$id}/tirar")->assertOk()->assertJsonCount(0, 'propostas');
    $this->postJson(PIA_ROTA . "/{$id}/tirar")->assertStatus(422);
    expect(DB::table('nfe_revisoes_contador')->where('business_id', $this->a)->value('status'))->toBe('substituida')->and(piaRegras())->toBe([]);
});

/** Nota do fornecedor com um item do NCM do teste. */
function piaCompra(int $biz, string $cst, string $cfop = '5102', string $cUf = '42', ?float $icms = null, string $data = '2026-11-10', string $status = 'pendente'): int
{
    $dfe = (int) DB::table('nfe_dfe_recebidos')->insertGetId(['business_id' => $biz, 'chave_44' => $cUf . str_pad((string) random_int(1, PHP_INT_MAX), 42, '7', STR_PAD_LEFT), 'cnpj_emitente' => '00000000000191', // pii-allowlist (CNPJ fictício)
        'nome_emitente' => 'FORNECEDOR DE TESTE', 'valor_total' => 1, 'data_emissao' => $data, 'origem' => 'upload', 'status_manifestacao' => $status, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('nfe_dfe_itens')->insert(['business_id' => $biz, 'dfe_recebido_id' => $dfe, 'descricao' => 'x', 'ncm' => PIA_NCM, 'cfop' => $cfop, 'cst_csosn' => $cst, 'icms_valor' => $icms, 'created_at' => now(), 'updated_at' => now()]);

    return $dfe;
}

it('UC-NFTR-117 · o NCM que a IA diz estar errado espera o cadastro, e não o contador', function () {
    $produto = piaProduto($this->a, PIA_NCM, 'Martelo PIA');
    piaIa(['produto' => 'ncm_errado', 'icms_st' => 'duvida', 'motivo' => 'O código não serve para martelo.']);
    piaEntrar();
    $r = $this->postJson(PIA_ROTA)->assertOk()->assertJsonPath('criadas', 0)->assertJsonPath('cadastro', 1)->assertJsonCount(0, 'propostas')
        ->assertJsonPath('corrigir.0.ncm', PIA_NCM)->assertJsonPath('corrigir.0.produtos', [['id' => $produto, 'nome' => 'Martelo PIA']]);
    expect(DB::table('nfe_revisoes_contador')->where('business_id', $this->a)->count())->toBe(0);
    $this->postJson(PIA_ROTA)->assertStatus(422); // não gasta IA de novo com ele

    // "O NCM está certo": no pedido seguinte a dúvida vai ao contador, sem pergunta de imposto.
    $this->postJson(PIA_ROTA . '/' . $r->json('corrigir.0.id') . '/tirar')->assertOk()->assertJsonCount(0, 'corrigir');
    $this->postJson(PIA_ROTA)->assertOk()->assertJsonCount(0, 'corrigir')->assertJsonPath('propostas.0.so_pergunta', true)
        ->assertJsonPath('propostas.0.perguntas', ['Este NCM está certo para estes produtos?']);
});

it('UC-NFTR-117 · NCM fora da tabela oficial nem vai para a IA, e a proposta dele sai da lista ao trocar', function () {
    $produto = piaProduto($this->a, PIA_NCM);
    ImpostosPorNcmAgent::fake();
    DB::table('nfe_ncm_oficial')->insert(['codigo' => '77180002', 'descricao' => 'Teste', 'inicio' => '2022-04-01', 'fim' => null, 'conferido_em' => now()]);
    piaEntrar();
    $this->getJson(PIA_ROTA)->assertOk()->assertJsonPath('faltam', 0)->assertJsonPath('corrigir.0.ncm', PIA_NCM)->assertJsonPath('corrigir.0.id', null);
    $this->postJson(PIA_ROTA)->assertStatus(422);
    ImpostosPorNcmAgent::assertNeverPrompted();

    DB::table('nfe_ncm_oficial')->insert(['codigo' => PIA_NCM, 'descricao' => 'Teste', 'inicio' => '2022-04-01', 'fim' => null, 'conferido_em' => now()]);
    piaIa();
    $this->postJson(PIA_ROTA)->assertOk()->assertJsonCount(1, 'propostas');
    DB::table('products')->where('id', $produto)->update(['ncm' => '77180002']);
    $this->getJson(PIA_ROTA)->assertJsonCount(0, 'propostas')->assertJsonPath('faltam', 1);
    piaIa([], '77180002');
    $this->postJson(PIA_ROTA)->assertOk()->assertJsonPath('propostas.0.ncm', '77180002');
    expect(DB::table('nfe_sugestoes_fiscais')->where('business_id', $this->a)->where('alvo_id', (int) PIA_NCM)->value('status'))->toBe('vencida')
        ->and(EnvioAoContador::aConferir($this->a)->count())->toBe(1);
});

it('UC-NFTR-118 · sem saber o que é o produto só há uma pergunta, e a de ICMS-ST não se repete', function () {
    piaProduto($this->a, PIA_NCM);
    piaEntrar();
    piaIa(['produto' => 'nao_identificado', 'pergunta' => 'Qual é o produto exato?']);
    $id = $this->postJson(PIA_ROTA)->assertOk()->assertJsonPath('propostas.0.so_pergunta', true)->assertJsonPath('propostas.0.mudancas', [])
        ->assertJsonPath('propostas.0.perguntas', ['Qual é o produto exato?'])->json('propostas.0.id');
    $this->postJson(PIA_ROTA . "/{$id}/tirar")->assertOk();

    piaIa(['icms_st' => 'duvida', 'pergunta' => 'O fornecedor já reteve o ICMS-ST?']);
    $this->postJson(PIA_ROTA)->assertOk()->assertJsonPath('propostas.0.perguntas', ['O fornecedor já reteve o ICMS-ST?']);
});

it('UC-NFTR-119 · a nota de compra responde se o ICMS-ST já veio retido, e a venda sai sem ICMS', function () {
    piaProduto($this->a, PIA_NCM);
    piaCompra($this->a, '060', '5405');
    piaCompra($this->a, '010', '6401', '35', 12.0);
    piaIa(['icms_st' => 'duvida', 'pergunta' => 'O fornecedor já reteve o ICMS-ST?']);
    piaEntrar();
    $r = $this->postJson(PIA_ROTA)->assertOk()->assertJsonPath('propostas.0.mudancas.cfop', [null, '5405'])->assertJsonPath('propostas.0.mudancas.cst', [null, '60']);
    expect($r->json('propostas.0.motivo'))->toContain('já veio retido em 2 notas de compra')->and($r->json('propostas.0.perguntas'))->not->toContain('O fornecedor já reteve o ICMS-ST?');
    $link = piaContador();
    $this->postJson("/nfe-brasil/contador/link/{$link->id}/revisoes/{$link->revisao_ids[0]}/aceitar")->assertOk();
    $item = piaItem('SC', false);
    expect($item['cfop'])->toBe('5405')->and($item['icms']['vicms'])->toBe(0.0);
});

it('UC-NFTR-119 · só conta a nota que prova', function (string $cst, string $cfop, string $cUf, ?float $icms, string $data, string $status, ?string $resposta) {
    piaCompra($this->a, $cst, $cfop, $cUf, $icms, $data, $status);
    piaCompra($this->b, '060', '5405'); // a compra da vizinha não responde por esta empresa
    $r = \Modules\NfeBrasil\Services\Tributacao\IcmsStDaCompra::de($this->a, [PIA_NCM], 'SC');
    expect($r[PIA_NCM]['resposta'] ?? null)->toBe($resposta);
})->with([
    'sem ST, do estado' => ['000', '5102', '42', 17.0, '2026-11-10', 'pendente', 'sem'],
    'Simples, do estado' => ['102', '5102', '42', null, '2026-11-10', 'pendente', 'sem'],
    'CSOSN 500' => ['500', '5405', '42', null, '2026-11-10', 'pendente', 'retido'],
    'origem 5 com CST 00' => ['500', '5102', '42', 17.0, '2026-11-10', 'pendente', 'sem'],
    'de fora, sem ST' => ['000', '6102', '35', 12.0, '2026-11-10', 'pendente', null],
    'de fora, retido lá' => ['060', '6102', '35', null, '2026-11-10', 'pendente', null],
    'remessa' => ['000', '5915', '42', null, '2026-11-10', 'pendente', null],
    'antiga' => ['060', '5405', '42', null, '2025-12-10', 'pendente', null],
    'operação desconhecida' => ['060', '5405', '42', null, '2026-11-10', 'desconhecida', null],
]);

it('UC-NFTR-119 · nota cancelada não conta, e em desacordo o contador decide', function () {
    $cancelada = piaCompra($this->a, '060', '5405');
    DB::table('nfe_dfe_eventos')->insert(['business_id' => $this->a, 'dfe_recebido_id' => $cancelada, 'tipo' => '110111', 'nseq_evento' => 1, 'created_at' => now()]);
    $ler = fn () => \Modules\NfeBrasil\Services\Tributacao\IcmsStDaCompra::de($this->a, [PIA_NCM], 'SC');
    expect($ler())->toBe([]);

    piaCompra($this->a, '000', '5102', icms: 17.0);
    piaProduto($this->a, PIA_NCM);
    piaIa(['icms_st' => 'ja_retido']);
    piaEntrar();
    $r = $this->postJson(PIA_ROTA)->assertOk()->assertJsonPath('propostas.0.so_pergunta', true);
    expect($r->json('propostas.0.perguntas'))->toHaveCount(1)->and($r->json('propostas.0.perguntas.0'))->toContain('sem ICMS-ST');

    piaCompra($this->a, '060', '5405');
    expect($ler()[PIA_NCM])->toBe(['resposta' => 'misto', 'notas' => 2]);
});
