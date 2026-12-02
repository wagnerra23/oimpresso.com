<?php

declare(strict_types=1);
// @covers-us US-JURIDICO-003
// @covers-us US-JURIDICO-004
// @covers-us US-JURIDICO-005

use App\User;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Modules\Juridico\Entities\Advogado;
use Modules\Juridico\Services\CalculadoraDePrazo;
use Modules\Juridico\Services\Cnis\LeitorCnis;
use Modules\Juridico\Services\ExportacaoParaCalculo;
use Modules\Juridico\Services\ModelosJuridicos;
use Modules\Juridico\Tests\Support\CnisFixture;

uses(Tests\TestCase::class);

/**
 * Contrato PURO do Juridico (roda em qualquer driver, sem banco): leitor do CNIS contra um extrato FICTÍCIO,
 * conta de prazo processual e administrativo, planilha da exportação e modelos de procuração e contrato.
 * Nenhum valor de benefício é calculado: o teste prova que a saída não tem valor monetário.
 */
it('US-JURIDICO-004 · lê os vínculos do CNIS fictício: origem, tipo, datas, pendência, benefício e linha não lida', function () {
    $lido = (new LeitorCnis())->ler(CnisFixture::texto(), CarbonImmutable::parse('2026-11-30'));
    $v = $lido['vinculos'];

    expect($v)->toHaveCount(5)
        ->and(array_column($v, 'seq'))->toBe([1, 2, 3, 4, 5])
        ->and($v[0]['codigo_emp'])->toBe(CnisFixture::empregador(1))
        ->and($v[0]['origem'])->toBe('EMPRESA FICTICIA ALFA LTDA')
        ->and($v[0]['tipo'])->toBe('Empregado ou Agente Público')
        ->and($v[0]['inicio'])->toBe('1990-02-01')
        ->and($v[0]['fim'])->toBe('1995-12-31')
        ->and($v[0]['ultima_remuneracao'])->toBe('12/1995')
        ->and($v[0]['dias'])->toBe(2160)
        ->and($v[1]['codigo_emp'])->toBeNull()
        ->and($v[1]['tipo'])->toBe('Contribuinte Individual')
        ->and($v[1]['indicadores'])->toBe(['PREC-MENOR-MIN'])
        ->and($v[1]['pendente'])->toBeTrue()
        ->and($v[2]['tipo'])->toBe('Empregado')
        ->and($v[2]['pendente'])->toBeFalse()
        ->and($v[3]['fim'])->toBeNull()
        ->and($v[3]['sem_data_fim'])->toBeTrue()
        ->and($v[3]['ultima_remuneracao'])->toBe('11/2026')
        ->and($v[3]['origem'])->toBe('COMERCIO FICTICIO GAMA ME')
        ->and($v[4]['beneficio'])->toBeTrue()
        ->and($v[4]['origem'])->toBe('31 - AUXILIO DOENCA PREVIDENCIARIO')
        ->and($lido['nao_lidas'])->toHaveCount(1);
});

it('US-JURIDICO-004 · tempo sem concomitância, sem benefício, aproximado em 365/30', function () {
    $r = (new LeitorCnis())->ler(CnisFixture::texto(), CarbonImmutable::parse('2026-11-30'))['resumo'];

    expect($r['dias'])->toBe(11748)
        ->and($r['concomitancia_dias'])->toBe(214)
        ->and([$r['anos'], $r['meses'], $r['dias_resto']])->toBe([32, 2, 8])
        ->and($r['vinculos'])->toBe(4)
        ->and($r['beneficios'])->toBe(1)
        ->and($r['pendencias'])->toBe(1)
        ->and($r['sem_data_fim'])->toBe(1)
        ->and($r['nao_lidas'])->toBe(1)
        ->and($r['periodos'])->toBe([
            ['inicio' => '1990-02-01', 'fim' => '2000-06-30'],
            ['inicio' => '2005-03-01', 'fim' => '2026-11-30'],
        ]);
    // Nada de valor: o resumo não tem chave de salário, RMI ou valor.
    expect(array_keys($r))->not->toContain('rmi')->not->toContain('valor')->not->toContain('salario_beneficio');
});

it('US-JURIDICO-004 · texto vazio ou sem relação previdenciária é recusado', function () {
    expect(fn () => (new LeitorCnis())->ler('   '))->toThrow(InvalidArgumentException::class);
    expect(fn () => (new LeitorCnis())->ler("Um texto qualquer\nsem vínculo"))->toThrow(InvalidArgumentException::class);
});

it('US-JURIDICO-004 · a planilha da exportação traz os vínculos, separador ; e nenhum valor monetário', function () {
    $lido = (new LeitorCnis())->ler(CnisFixture::texto(), CarbonImmutable::parse('2026-11-30'));
    $csv = (new ExportacaoParaCalculo())->csv($lido['vinculos']);
    $linhas = array_values(array_filter(explode("\r\n", ltrim($csv, "\u{FEFF}"))));

    expect($linhas[0])->toBe(implode(';', ExportacaoParaCalculo::CABECALHO))
        ->and($linhas)->toHaveCount(6)
        ->and($linhas[2])->toContain('Contribuinte Individual')->toContain('PREC-MENOR-MIN')->toContain(';sim;nao;1096')
        ->and($csv)->not->toContain('R$');
});

it('US-JURIDICO-005 · prazo processual em dias úteis pula fim de semana e o recesso de 20/12 a 20/01', function () {
    $calc = new CalculadoraDePrazo();
    // Intimação na sexta 04/12/2026, 15 dias úteis: 10 até 18/12, recesso, e 5 a partir de 21/01/2027.
    expect($calc->vencimento(CarbonImmutable::parse('2026-12-04'), 15, 'uteis')->toDateString())->toBe('2027-01-27');
    // Sem recesso no caminho: quarta 04/03/2026 + 5 úteis = quarta 11/03/2026.
    expect($calc->vencimento(CarbonImmutable::parse('2026-03-04'), 5, 'uteis')->toDateString())->toBe('2026-03-11');
});

it('US-JURIDICO-005 · prazo administrativo em dias corridos passa para o próximo dia útil (feriado e Sexta-feira Santa)', function () {
    $calc = new CalculadoraDePrazo();
    // Recurso ao CRPS: 30 dias corridos de 02/12/2026 caem em 01/01/2027 (feriado, sexta) → segunda 04/01/2027.
    expect($calc->vencimento(CarbonImmutable::parse('2026-12-02'), 30, 'corridos')->toDateString())->toBe('2027-01-04');
    // 24/02/2027 + 30 = 26/03/2027, Sexta-feira Santa → segunda 29/03/2027.
    expect($calc->vencimento(CarbonImmutable::parse('2027-02-24'), 30, 'corridos')->toDateString())->toBe('2027-03-29');
    expect(fn () => $calc->vencimento(CarbonImmutable::parse('2027-02-24'), 0, 'corridos'))->toThrow(InvalidArgumentException::class);
    expect(fn () => $calc->vencimento(CarbonImmutable::parse('2027-02-24'), 5, 'outra'))->toThrow(InvalidArgumentException::class);
});

it('US-JURIDICO-003 · procuração e contrato saem do modelo com a OAB, sem prometer resultado e sem preço sugerido', function () {
    $adv = (new Advogado())->forceFill(['oab_numero' => '12345', 'oab_uf' => 'SC', 'situacao' => 'ativo']);
    $adv->setRelation('usuario', (new User())->forceFill(['first_name' => 'Advogada', 'last_name' => 'Fictícia']));
    $modelos = new ModelosJuridicos();

    $proc = $modelos->gerar('procuracao', ['outorgante_nome' => 'Associada Fictícia', 'outorgante_qualificacao' => 'brasileira, residente em Cidade Fictícia', 'poderes' => '', 'cidade' => 'Cidade Fictícia'], $adv, '2 de dezembro de 2026');
    expect($proc['texto'])->toContain('PROCURAÇÃO')
        ->toContain('Advogada Fictícia, inscrito(a) na OAB/SC 12345')
        ->toContain(ModelosJuridicos::PODERES_PADRAO)
        ->and($proc['campos']['poderes'])->toBe(ModelosJuridicos::PODERES_PADRAO);

    $contrato = $modelos->gerar('contrato_honorarios', [
        'outorgante_nome' => 'Associada Fictícia', 'outorgante_qualificacao' => 'brasileira', 'objeto' => 'Pedido de aposentadoria da pessoa com deficiência',
        'honorarios' => 'conforme combinado entre as partes', 'cidade' => 'Cidade Fictícia',
    ], $adv, '2 de dezembro de 2026');
    expect($contrato['texto'])->toContain('obrigação do(a) contratado(a) é de meio')
        ->toContain('sem garantir o resultado')
        ->toContain('não indica o(a) contratado(a) e não recebe parte dos honorários')
        ->toContain('conforme combinado entre as partes')
        ->not->toContain('R$');

    // Campo obrigatório vazio → erro do campo.
    expect(fn () => $modelos->gerar('contrato_honorarios', ['outorgante_nome' => 'X'], $adv, 'hoje'))->toThrow(ValidationException::class);
});
