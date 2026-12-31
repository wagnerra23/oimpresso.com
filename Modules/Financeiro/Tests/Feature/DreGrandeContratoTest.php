<?php

declare(strict_types=1);

require_once __DIR__.'/../Support/resultado_por_porte.php';

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Services\Recursos\MesFechado;
use Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro;
use Modules\Financeiro\Services\Rotinas\AceitarConvite;
use Tests\Support\CenarioDoDinheiro;
use Tests\Support\EstoqueFixture;

/**
 * DRE por porte de empresa: grande (casos 11 a 14). Valores do documento "DRE: casos de uso por porte de empresa".
 *
 * @covers-us US-FIN-101
 * @covers-us US-FIN-105
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDoDinheiro::class);

beforeEach(fn () => rpPreparar($this));
afterEach(fn () => $this->travelBack());

it('UC-FROT-15 · caso 11 · a Norte vende menos que a Centro e dá mais resultado; o digitado à mão cai em "Sem loja"', function () {
    foreach (['Centro RP' => [80000, 70000, 4000], 'Norte RP' => [50000, 30000, 8000]] as $nome => [$venda, $compra, $despesa]) {
        $loja = EstoqueFixture::locationId($this->biz, '-RP-'.uniqid());
        DB::table('business_locations')->where('id', $loja)->update(['name' => $nome]);
        foreach (['sell' => $venda, 'purchase' => $compra, 'expense' => $despesa] as $tipo => $valor) {
            $this->transacao($tipo, $valor, ['location_id' => $loja]);
        }
    }
    rpNoMes($this, 'pagar', 9000, rfPlano($this, 'despesa', 'Honorários RP'));
    rpNoMes($this, 'pagar', 7777, rfPlano($this, 'despesa', 'Da vizinha', $this->viz), '2031-04', ['business_id' => $this->viz]);

    $dados = ['mes' => '2031-04', 'por' => 'loja'];
    rfPrevia($this, 'resultado-por-centro', $dados)->assertNotFound();
    rfLigar($this, 'resultado_por_centro');
    [$linhas, $resumo] = rpQuadro($this, 'resultado-por-centro', $dados);
    // Limite: compra e despesa ficam juntas em "Gastos" (70.000 + 4.000 e 30.000 + 8.000).
    expect($linhas)->toEqual(['Centro RP' => ['R$ 80.000,00', 'R$ 74.000,00', 'R$ 6.000,00'], 'Norte RP' => ['R$ 50.000,00', 'R$ 38.000,00', 'R$ 12.000,00'], 'Sem loja' => ['R$ 0,00', 'R$ 9.000,00', '-R$ 9.000,00']])
        ->and($resumo)->toBe(['Receitas' => 'R$ 130.000,00', 'Gastos' => 'R$ 121.000,00', 'Resultado' => 'R$ 9.000,00'])
        ->and(rfPrevia($this, 'resultado-por-centro', $dados)->json('colunas'))->toBe(['Loja', 'Receitas', 'Gastos', 'Resultado']);
});

it('UC-FROT-16 · caso 12 · o grupo tira os 5.000,00 que uma cobra da outra, avisa quando não bate, e o código vale 7 dias', function () {
    $dados = ['mes' => '2031-04'];
    rfPrevia($this, 'resultado-do-grupo', $dados)->assertNotFound();
    rfLigar($this, 'grupo');
    app(RecursosDoFinanceiro::class)->definir($this->viz, 'grupo', true, $this->eu->id);
    $cnpj = [$this->biz => '11111111000111', $this->viz => '22222222000122']; // pii-allowlist — fictícios
    $irma = [];
    foreach ([$this->biz => $this->viz, $this->viz => $this->biz] as $de => $para) {
        DB::table('business')->where('id', $de)->update(['cnpj' => $cnpj[$de]]);
        $irma[$de] = (int) DB::table('contacts')->insertGetId(['business_id' => $de, 'type' => 'both', 'name' => 'Irmã RP', 'cpf_cnpj' => $cnpj[$para], 'created_by' => $this->eu->id, 'created_at' => now(), 'updated_at' => now()]);
    }
    $lancar = fn (int $b, string $lado, float $v, array $x = []) => rpNoMes($this, $lado, $v, rfPlano($this, $lado === 'receber' ? 'receita' : 'despesa', 'Plano RP', $b), '2031-04', $x + ['business_id' => $b]);
    $lancar($this->biz, 'receber', 45000);
    $lancar($this->biz, 'receber', 5000, ['cliente_id' => $irma[$this->biz]]);
    $lancar($this->biz, 'pagar', 35000);
    $lancar($this->viz, 'receber', 30000);
    $lancar($this->viz, 'pagar', 17000, ['numero' => 'SEGREDO-RP', 'cliente_descricao' => 'Fornecedor secreto RP']);
    $devida = $lancar($this->viz, 'pagar', 5000, ['cliente_id' => $irma[$this->viz]]);

    rfFazer($this, 'convidar-empresa', ['nome' => 'Grupo RP'])->assertSessionHas('success');
    $codigo = ['codigo' => (string) session('segredo')];
    $dono = User::query()->where('business_id', $this->viz)->orderBy('id')->firstOrFail();
    $aceite = app(AceitarConvite::class);
    // O aceite, como a outra empresa o faz. Passados 7 dias o código não serve; antes, sim.
    $this->travelTo('2031-04-22 10:00:01');
    expect(fn () => $aceite->previa($this->viz, $codigo, $dono))->toThrow(DomainException::class, 'vencido');
    $this->travelTo('2031-04-22 09:59:00');
    $aceite->fazer($this->viz, $codigo, $dono);

    $nome = fn (int $b) => (string) DB::table('business')->where('id', $b)->value('name');
    $p = rfPrevia($this, 'resultado-do-grupo', $dados)->assertOk();
    expect($p->json('linhas'))->toBe([
        [$nome($this->biz), 'R$ 50.000,00', 'R$ 35.000,00', 'R$ 15.000,00'], [$nome($this->viz), 'R$ 30.000,00', 'R$ 22.000,00', 'R$ 8.000,00'],
        ['Tirado: o que uma cobra da outra', '-R$ 5.000,00', '-R$ 5.000,00', 'R$ 0,00']])
        ->and($p->json('resumo'))->toBe([['Grupo', 'Grupo RP'], ['Receitas', 'R$ 75.000,00'], ['Gastos', 'R$ 52.000,00'], ['Resultado', 'R$ 23.000,00']])
        ->and($p->json('avisos'))->toBe([])
        // Só o total da outra: nenhum lançamento dela.
        ->and($p->getContent())->not->toContain('SEGREDO-RP')->not->toContain('secreto');

    DB::table('fin_titulos')->where('id', $devida)->update(['valor_total' => 4000, 'valor_aberto' => 4000]);
    $avisos = rpQuadro($this, 'resultado-do-grupo', $dados)[2];
    expect($avisos)->toHaveCount(1)->and($avisos[0])->toContain('não bate')->toContain('R$ 5.000,00')->toContain('R$ 4.000,00');
});

it('UC-FROT-17 · caso 13 · conferir com o contador: receita líquida igual, frete com 20,00 de diferença, e nada é gravado', function () {
    rpNoMes($this, 'receber', 42000, rpPlano($this, 'receita', 'Vendas RP', 'receita_bruta'));
    $frete = rpPlano($this, 'despesa', 'Frete RP', 'despesas');
    rpNoMes($this, 'pagar', 120, $frete);
    $daVizinha = rpPlano($this, 'despesa', 'Da vizinha', 'despesas', $this->viz);
    rfLigar($this, 'conferir_com_contador');
    $antes = DB::table('fin_titulos')->where('business_id', $this->biz)->count();

    [$linhas, $resumo] = rpQuadro($this, 'conferir-com-contador', ['mes' => '2031-04', 'contador' => ['linha:receita_liquida' => '42.000,00', "plano:{$frete}" => '100,00']]);
    expect($linhas)->toEqual(['Receita líquida' => ['R$ 42.000,00', 'R$ 42.000,00', 'Igual'], 'Frete RP' => ['R$ 120,00', 'R$ 100,00', 'R$ 20,00']])
        ->and($resumo)->toBe(['Linhas conferidas' => '2', 'Com diferença' => '1'])
        ->and(DB::table('fin_titulos')->where('business_id', $this->biz)->count())->toBe($antes);
    // Conta do plano da vizinha não é conferida: sobra nada, e a tela pede um número.
    rfPrevia($this, 'conferir-com-contador', ['mes' => '2031-04', 'contador' => ["plano:{$daVizinha}" => '1,00']])->assertStatus(422);
});

it('UC-FROT-18 · caso 14 · guardado 5.000,00, agora 5.300,00: a diferença vem com o lançamento e a data', function () {
    $r = rpPlano($this, 'receita', 'Vendas RP', 'receita_bruta');
    rpNoMes($this, 'receber', 5000, $r, '2031-03');
    rfPrevia($this, 'mes-fechado-contra-agora', ['mes' => '2031-03'])->assertNotFound();
    rfLigar($this, 'fechar_mes');
    // Limite: mês fechado sem números guardados não tem o que comparar.
    app(MesFechado::class)->fechar($this->biz, '2031-02', (int) $this->eu->id);
    expect(rfPrevia($this, 'mes-fechado-contra-agora', ['mes' => '2031-02'])->assertStatus(422)->json('message'))->toContain('não tem números guardados');
    rfFazer($this, 'fechar-mes', ['mes' => '2031-03'])->assertSessionHas('success');

    $this->travelTo('2031-04-16 09:00:00');
    rpNoMes($this, 'receber', 300, $r, '2031-03', ['numero' => 'RP-TARDE', 'cliente_descricao' => 'Chegou depois']);
    $p = rfPrevia($this, 'mes-fechado-contra-agora', ['mes' => '2031-03'])->assertOk();
    expect($p->json('linhas'))->toContain(['Resultado operacional', 'R$ 5.000,00', 'R$ 5.300,00', 'R$ 300,00'])
        ->toContain(['Entrou depois de fechado: RP-TARDE Chegou depois', '', 'R$ 300,00', 'em 16/04/2031'])
        ->and($p->json('resumo'))->toBe([['Fechado em', '15/04/2031'], ['Lançamentos depois de fechado', '1']]);
});
