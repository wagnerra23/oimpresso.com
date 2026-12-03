<?php

declare(strict_types=1);
// @covers-us US-ASSOC-027

use Modules\Associacoes\Services\AlcanceMrosc;
use Modules\Associacoes\Services\PesquisaDeNivel;
use Modules\Associacoes\Services\PrioridadeDaEntidade;

/**
 * Serviços puros de Plataforma · Entidades (ADR 0472 D2–D4) — contrato em
 * Modules/Associacoes/Resources/js/Pages/Associacoes/Mapa.casos.md (UC-MAPA-02..03) e
 * Entidade.casos.md (UC-ENT-04). Sem banco: roda em qualquer lane.
 */
function entPrioHoje(): DateTimeImmutable
{
    return new DateTimeImmutable('2026-12-03');
}

/** A entidade do canvas (PlatEntidadeFicha): MG, CNPJ de 04/01/2024, respondeu, homens, verificada. */
function entPrioCanvas(array $muda = []): array
{
    return $muda + [
        'uf' => 'MG', 'cnpj' => '11.222.333/0002-62', 'abertura' => '2024-01-04', // pii-allowlist (CNPJ sintético)
        'lider' => 'Maria Aparecida de Lana (presidente)', 'contato' => 'respondeu', 'homens' => true,
        'verificacao' => 'Receita Federal · confirmada', 'tipo' => 'Associação formal', 'status' => 'ativa',
    ];
}

it('UC-MAPA-02 · a conta do canvas: 10 pontos, item por item', function () {
    $r = PrioridadeDaEntidade::calcular(entPrioCanvas(), entPrioHoje());

    expect($r['pontos'])->toBe(10)
        ->and($r['na_fila'])->toBeTrue()
        ->and(array_column($r['itens'], 'v', 't'))->toBe([
            'Região (fora do Sul)' => 0,
            'Já respondeu ao contato' => 4,
            'Tem CNPJ' => 2,
            'CNPJ com 1 ano ou mais' => 1,
            'Liderança conhecida' => 1,
            'Tem homens no grupo' => 1,
            'Dados verificados' => 1,
        ]);
});

it('UC-MAPA-02 · pesos: SC +4, PR/RS +2, CNPJ +2, 1 ano +1, 3 anos +1, liderança +1, respondeu +4 ou enviada +1, homens +1, verificação +1', function () {
    $vazio = ['uf' => null, 'cnpj' => null, 'abertura' => null, 'lider' => null, 'contato' => null, 'homens' => false, 'verificacao' => null, 'tipo' => null, 'status' => null];
    $p = fn (array $m) => PrioridadeDaEntidade::calcular($m + $vazio, entPrioHoje())['pontos'];

    expect($p([]))->toBe(0)
        ->and($p(['uf' => 'SC']))->toBe(4)
        ->and($p(['uf' => 'PR']))->toBe(2)
        ->and($p(['uf' => 'RS']))->toBe(2)
        ->and($p(['uf' => 'SP']))->toBe(0)
        ->and($p(['cnpj' => '11.222.333/0004-24']))->toBe(2) // pii-allowlist (CNPJ sintético)
        ->and($p(['cnpj' => '123']))->toBe(0) // CNPJ incompleto não conta
        ->and($p(['cnpj' => '11222333000424', 'abertura' => '2025-12-03']))->toBe(3) // pii-allowlist (CNPJ sintético)
        ->and($p(['cnpj' => '11222333000424', 'abertura' => '2023-12-03']))->toBe(4) // pii-allowlist (CNPJ sintético)
        ->and($p(['cnpj' => '11222333000424', 'abertura' => '2025-12-04']))->toBe(2) // falta 1 dia para 1 ano // pii-allowlist (CNPJ sintético)
        ->and($p(['lider' => 'Ana (presidente)']))->toBe(1)
        ->and($p(['lider' => 'Liderança a descobrir']))->toBe(0)
        ->and($p(['lider' => '(não informada)']))->toBe(0)
        ->and($p(['contato' => 'respondeu por áudio']))->toBe(4)
        ->and($p(['contato' => 'mensagem enviada']))->toBe(1)
        ->and($p(['contato' => 'não respondeu']))->toBe(1)
        ->and($p(['contato' => 'a contatar']))->toBe(0)
        ->and($p(['homens' => true]))->toBe(1)
        ->and($p(['verificacao' => 'Receita Federal · confirmada']))->toBe(1)
        ->and($p(['verificacao' => 'não verificada']))->toBe(0);
});

it('UC-MAPA-03 · fora da fila: não-associação, núcleo, federação, já na plataforma, cliente, descartada e "não contatar"', function () {
    $motivo = fn (array $m) => PrioridadeDaEntidade::calcular(entPrioCanvas($m), entPrioHoje())['motivo'];

    expect($motivo([]))->toBeNull()
        ->and($motivo(['tipo' => 'Grupo informal']))->toBe('nao_associacao')
        ->and($motivo(['tipo' => 'Núcleo regional']))->toBe('nucleo')
        ->and($motivo(['tipo' => 'Federação estadual']))->toBe('federacao')
        ->and($motivo(['na_rede' => true]))->toBe('na_rede')
        ->and($motivo(['cliente' => true]))->toBe('cliente')
        ->and($motivo(['decisao' => 'descartada']))->toBe('descartada')
        ->and($motivo(['decisao' => 'nao_contatar']))->toBe('nao_contatar')
        ->and($motivo(['status' => 'BAIXADA']))->toBe('inativa')
        ->and($motivo(['tipo' => null]))->toBeNull(); // tipo vazio = associação até prova em contrário
});

it('UC-MAPA-03 · ordenar: maior pontuação primeiro, posição só para quem está na fila', function () {
    $linhas = [
        ['nome' => 'B', 'prioridade' => ['pontos' => 7, 'na_fila' => true]],
        ['nome' => 'Núcleo', 'prioridade' => ['pontos' => 12, 'na_fila' => false]],
        ['nome' => 'A', 'prioridade' => ['pontos' => 7, 'na_fila' => true]],
        ['nome' => 'C', 'prioridade' => ['pontos' => 10, 'na_fila' => true]],
    ];
    $r = PrioridadeDaEntidade::ordenar($linhas);

    expect(array_column($r, 'nome'))->toBe(['C', 'A', 'B', 'Núcleo'])
        ->and(array_column($r, 'posicao'))->toBe([1, 2, 3, null]);
});

it('UC-ENT-04 · MROSC art. 33 V a: 1 ano Município, 2 DF, 3 Estados e União; "pode pedir a partir de"', function () {
    $r = AlcanceMrosc::calcular('2024-01-04', 'MG', entPrioHoje());
    $amb = array_column($r['ambitos'], null, 'chave');

    expect(array_keys($amb))->toBe(['municipio', 'estado_uniao']) // DF só para quem está no DF
        ->and($amb['municipio']['pode'])->toBeTrue()
        ->and($amb['estado_uniao']['pode'])->toBeFalse()
        ->and($amb['estado_uniao']['a_partir_de'])->toBe('2027-01-04')
        ->and($r['resumo'])->toBe('Município. Estado e União a partir de 04/01/2027 (3 anos de CNPJ, art. 33 da Lei 13.019).');

    $df = array_column(AlcanceMrosc::calcular('2024-12-03', 'DF', entPrioHoje())['ambitos'], null, 'chave');
    expect($df['df']['anos'])->toBe(2)->and($df['df']['pode'])->toBeTrue()->and($df['estado_uniao']['pode'])->toBeFalse();

    // Só o mês conhecido: conta do último dia do mês (não adianta o pedido) e marca aproximada.
    $mes = AlcanceMrosc::calcular('2024-02', 'SC', entPrioHoje());
    expect($mes['aproximada'])->toBeTrue()->and($mes['ambitos'][0]['a_partir_de'])->toBe('2025-03-01'); // 29/02/2024 + 1 ano

    expect(AlcanceMrosc::calcular(null, 'SC', entPrioHoje())['ambitos'][0]['pode'])->toBeFalse();
});

it('UC-ENT-04 · pesquisa de nível: 9 itens no nível 1; nível só sobe com o anterior completo', function () {
    expect(PesquisaDeNivel::NIVEIS[1]['itens'])->toHaveCount(9);

    $cinco = PesquisaDeNivel::avaliar(['estatuto' => true, 'ata' => true, 'cnpj_ativo' => true, 'experiencia' => true, 'conta_bancaria' => true, 'constituicao_12m' => true]);
    expect($cinco['nivel'])->toBe(0)->and($cinco['feitos_nivel1'])->toBe(5)->and($cinco['faltam_para_proximo'])->toBe(4);

    $nove = PesquisaDeNivel::avaliar(array_fill_keys(array_keys(PesquisaDeNivel::NIVEIS[1]['itens']), true));
    expect($nove['nivel'])->toBe(1)->and($nove['proximo'])->toBe(2)->and($nove['faltam_para_proximo'])->toBe(5);

    // Nível 3 marcado sem o 2 não vale.
    $pulo = PesquisaDeNivel::avaliar(array_fill_keys([...array_keys(PesquisaDeNivel::NIVEIS[1]['itens']), 'constituicao_12m', 'sus_12m'], true));
    expect($pulo['nivel'])->toBe(1);
});
