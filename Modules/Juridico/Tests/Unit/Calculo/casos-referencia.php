<?php

/*
 * Casos de referência do cálculo previdenciário próprio (US-JURIDICO-009). Cada caso traz a FONTE externa e o
 * resultado esperado como ela publica; o mesmo arquivo é lido pelo Pest (CalculoCasosReferenciaTest) e pelo runner
 * PHP puro (scripts/juridico/calculo-casos.php).
 *
 * Quando a fonte erra, o esperado do teste é o valor provado por DOIS caminhos (REGRA MESTRE de valor) e o caso
 * registra 'fonte_diz' e 'divergencia'. Tolerância: inteiros e datas exatos; valores até 1 centavo.
 *
 * Contexto recebido por 'executar': ['tabelas' => Tabelas, 'renda' => RendaMensalInicial, 'calc' => CalculadoraPrevidenciaria,
 * 'lc142' => SimuladorLc142].
 */

use Modules\Juridico\Services\Calculo\FatorPrevidenciario;
use Modules\Juridico\Services\Calculo\SalarioDeBeneficio;
use Modules\Juridico\Services\Calculo\Tempo;

/** Períodos contínuos de $dias dias terminando em $fim (inclusive). */
$continuo = static function (int $dias, string $fim): array {
    $i = Tempo::data($fim)->modify('-'.($dias - 1).' days');

    return [['inicio' => $i->format('Y-m-d'), 'fim' => $fim]];
};

return [
    [
        'id' => 'CALC-01', 'titulo' => 'Art. 15 (pontos), homem: 64 anos + 38 de contribuição = 102 pontos em 2025; 96% da média',
        'fonte' => 'https://goliveira.adv.br/regras-de-transicao/ (exemplo do Mário)',
        'esperado' => ['cumpre_art15' => true, 'coeficiente' => 0.96, 'rmi' => 2400.00],
        'executar' => static function (array $c) use ($continuo): array {
            $r = $c['calc']->calcular(['sexo' => 'M', 'nascimento' => '1961-01-01', 'referencia' => '2025-06-30', 'periodos' => $continuo(38 * 365, '2025-06-30')]);
            $coef = $c['renda']->coeficienteEc103('M', 38 * 365)['coeficiente'];

            return ['cumpre_art15' => $r['regras']['art15']['cumpre'], 'coeficiente' => $coef, 'rmi' => $c['renda']->rmi(2500.00, $coef, '2025-06-30')['rmi']];
        },
    ],
    [
        'id' => 'CALC-02', 'titulo' => 'Art. 18 (idade, transição da mulher): 62 anos em 03/2025, 21 anos de contribuição; 72% da média',
        'fonte' => 'https://goliveira.adv.br/regras-de-transicao/ (exemplo da Judite)',
        'esperado' => ['cumpre_art18' => true, 'coeficiente' => 0.72, 'rmi' => 1926.00],
        'executar' => static function (array $c) use ($continuo): array {
            $r = $c['calc']->calcular(['sexo' => 'F', 'nascimento' => '1963-03-01', 'referencia' => '2025-03-31', 'periodos' => $continuo(21 * 365, '2025-03-31')]);
            $coef = $c['renda']->coeficienteEc103('F', 21 * 365)['coeficiente'];

            return ['cumpre_art18' => $r['regras']['art18']['cumpre'], 'coeficiente' => $coef, 'rmi' => $c['renda']->rmi(2675.00, $coef, '2025-03-31')['rmi']];
        },
    ],
    [
        'id' => 'CALC-03', 'titulo' => 'Art. 17 (pedágio 50%), mulher com 29 anos em 13/11/2019: faltavam 12 meses, cumpre mais 18',
        'fonte' => 'https://goliveira.adv.br/regras-de-transicao/ (exemplo da Vera)',
        'esperado' => ['faltavam_meses' => 12, 'total_a_cumprir_meses' => 18, 'elegivel' => true],
        'executar' => static function (array $c) use ($continuo): array {
            $r = $c['calc']->calcular(['sexo' => 'F', 'nascimento' => '1970-01-01', 'referencia' => '2019-11-13', 'periodos' => $continuo(29 * 365, '2019-11-13')]);
            $a = $r['regras']['art17'];

            return ['faltavam_meses' => (int) round($a['faltavam_dias_ec'] / 365 * 12), 'total_a_cumprir_meses' => (int) round(($a['faltavam_dias_ec'] + $a['pedagio_dias']) / 365 * 12), 'elegivel' => $a['pedagio_dias'] !== null];
        },
    ],
    [
        'id' => 'CALC-04', 'titulo' => 'Art. 20 (pedágio 100%), homem com 33 anos e 6 meses em 13/11/2019: faltavam 18 meses, cumpre mais 36',
        'fonte' => 'https://goliveira.adv.br/regras-de-transicao/ (exemplo do Antenor)',
        'esperado' => ['faltavam_meses' => 18, 'total_a_cumprir_meses' => 36],
        'executar' => static function (array $c) use ($continuo): array {
            $r = $c['calc']->calcular(['sexo' => 'M', 'nascimento' => '1962-01-01', 'referencia' => '2019-11-13', 'periodos' => $continuo(33 * 365 + 180, '2019-11-13')]);
            $a = $r['regras']['art20'];

            return ['faltavam_meses' => (int) round($a['faltavam_dias_ec'] / 365 * 12), 'total_a_cumprir_meses' => (int) round(($a['faltavam_dias_ec'] + $a['pedagio_dias']) / 365 * 12)];
        },
    ],
    [
        'id' => 'CALC-05', 'titulo' => 'Art. 17: média × fator previdenciário (média 3.500,00, fator 0,8539)',
        'fonte' => 'https://goliveira.adv.br/regras-de-transicao/ (exemplo do Marcos, pedágio 50%)',
        'esperado' => ['rmi' => 2988.65],
        'executar' => static fn (array $c): array => ['rmi' => $c['renda']->rmi(3500.00, 1.0, '2025-03-01', 0.8539)['rmi']],
    ],
    [
        'id' => 'CALC-06', 'titulo' => 'Art. 20: 100% da média, sem fator (média 3.500,00)',
        'fonte' => 'https://goliveira.adv.br/regras-de-transicao/ (exemplo do Marcos, pedágio 100%)',
        'esperado' => ['rmi' => 3500.00],
        'executar' => static fn (array $c): array => ['rmi' => $c['renda']->rmi(3500.00, 1.0, '2025-03-01')['rmi']],
    ],
    [
        'id' => 'CALC-07', 'titulo' => 'Incapacidade temporária limitada à média dos 12 últimos (média 5.000,00 → 91% 4.550,00; 12 últimos 4.000,00)',
        'fonte' => 'https://www.migalhas.com.br/depeso/432734/qual-o-valor-maximo-que-o-inss-paga-de-auxilio-doenca-em-2025',
        'esperado' => ['noventa_e_um' => 4550.00, 'rmi' => 4000.00],
        'executar' => static function (array $c): array {
            $r = $c['renda']->incapacidadeTemporaria(5000.00, 4000.00, '2025-06-01');

            return ['noventa_e_um' => $r['noventa_e_um'], 'rmi' => $r['rmi']];
        },
    ],
    [
        'id' => 'CALC-08', 'titulo' => 'Incapacidade temporária sem limitação (SB 2.000,00; 12 últimos 2.200,00)',
        'fonte' => 'https://www.jornalcontabil.com.br/noticia/inss-entenda-forma-de-calculo-auxilio-doenca/ (exemplo 1)',
        'esperado' => ['rmi' => 1820.00],
        'executar' => static fn (array $c): array => ['rmi' => $c['renda']->incapacidadeTemporaria(2000.00, 2200.00, '2015-08-01')['rmi']],
    ],
    [
        'id' => 'CALC-09', 'titulo' => 'Incapacidade temporária limitada (SB 2.500,00; 12 últimos 2.000,00)',
        'fonte' => 'https://www.jornalcontabil.com.br/noticia/inss-entenda-forma-de-calculo-auxilio-doenca/ (exemplo 2)',
        'esperado' => ['rmi' => 2000.00],
        'executar' => static fn (array $c): array => ['rmi' => $c['renda']->incapacidadeTemporaria(2500.00, 2000.00, '2015-08-01')['rmi']],
    ],
    [
        'id' => 'CALC-10', 'titulo' => 'Regra antiga dos 80% maiores: 36 salários de 3.000,00 e 9 de 2.000,00 (auxílio, 91%)',
        'fonte' => 'https://ambitojuridico.com.br/?p=9064006 (exemplo numérico pelo cálculo antigo)',
        'fonte_diz' => ['media' => 2833.33, 'rmi' => 2578.33],
        'divergencia' => 'A fonte erra: 80% de 45 salários = 36; os 36 maiores são todos 3.000,00 → média 3.000,00. Caminho 1: ordenar e somar os 36 maiores (108.000 ÷ 36). Caminho 2: total 126.000 − 20% menores (9 × 2.000 = 18.000) = 108.000 ÷ 36. Os dois dão 3.000,00 e RMI 91% = 2.730,00; o 2.833,33 da fonte não sai de nenhuma combinação dos dados dela.',
        'esperado' => ['media' => 3000.00, 'rmi' => 2730.00],
        'executar' => static function (array $c): array {
            $m = SalarioDeBeneficio::media80(array_merge(array_fill(0, 36, 3000.00), array_fill(0, 9, 2000.00)))['media'];

            return ['media' => $m, 'rmi' => $c['renda']->incapacidadeTemporaria($m, 3000.00, '2019-06-01')['rmi']];
        },
    ],
    [
        'id' => 'CALC-11', 'titulo' => 'Teto 2026: SB limitado a 8.475,55 e auxílio máximo = 91% do teto',
        'fonte' => 'https://hacecuentas.com/pt/auxilio-doenca-inss-91-porcento-beneficio + Portaria Interministerial MPS/MF 13/2026',
        'esperado' => ['sb' => 8475.55, 'rmi_maxima' => 7712.75],
        'executar' => static fn (array $c): array => ['sb' => $c['renda']->limitarSb(12000.00, '2026-06-01')['sb'], 'rmi_maxima' => $c['renda']->incapacidadeTemporaria(8475.55, 8475.55, '2026-06-01')['rmi']],
    ],
    [
        'id' => 'CALC-12', 'titulo' => 'Incapacidade permanente comum, mulher com 18 anos: 66% de 2.587,00',
        'fonte' => 'https://ingracio.adv.br/?p=15199 (exemplo da Fernanda)',
        'esperado' => ['coeficiente' => 0.66, 'rmi' => 1707.42],
        'executar' => static function (array $c): array {
            $r = $c['renda']->incapacidadePermanente(2587.00, 'F', 18 * 365, false, '2025-06-01');

            return ['coeficiente' => $r['coeficiente'], 'rmi' => $r['rmi']];
        },
    ],
    [
        'id' => 'CALC-13', 'titulo' => 'Incapacidade permanente: homem com 28 anos = 76%; acidentária = 100% (média 3.200,00)',
        'fonte' => 'https://jornalcontabil.com.br/noticia/reforma-da-previdencia-como-vai-ficar-a-aposentadoria-por-invalidez/ (João) + https://ingracio.adv.br/?p=15199 (100%)',
        'esperado' => ['coeficiente_comum' => 0.76, 'rmi_acidentaria' => 3200.00],
        'executar' => static fn (array $c): array => [
            'coeficiente_comum' => $c['renda']->incapacidadePermanente(3200.00, 'M', 28 * 365, false, '2025-06-01')['coeficiente'],
            'rmi_acidentaria' => $c['renda']->incapacidadePermanente(3200.00, 'M', 5 * 365, true, '2025-06-01')['rmi'],
        ],
    ],
    [
        'id' => 'CALC-14', 'titulo' => 'LC 142: por idade 70% + 1% × 20 grupos = 90% de 3.000,00; por tempo 100% de 4.000,00; requisitos pelo simulador do Direitos',
        'fonte' => 'https://ingracio.adv.br/?p=25328 (exemplos da LC 142) + LC 142/2013 art. 8º',
        'esperado' => ['rmi_idade' => 2700.00, 'rmi_tempo' => 4000.00, 'idade_atingida' => true, 'grave_atingido' => true],
        'executar' => static function (array $c): array {
            $coef = $c['renda']->coeficientePorGrupos(240, 0.70, 0.01, 1.00, 'LC 142')['coeficiente'];
            $sim = $c['lc142']->simular('M', [['meses' => 300, 'deficiencia' => true]], 60);

            return ['rmi_idade' => $c['renda']->rmi(3000.00, $coef, '2025-06-01')['rmi'], 'rmi_tempo' => $c['renda']->rmi(4000.00, 1.0, '2025-06-01')['rmi'],
                'idade_atingida' => $sim['idade']['atingido'], 'grave_atingido' => $sim['graus'][0]['atingido']];
        },
    ],
    [
        'id' => 'CALC-15', 'titulo' => 'Descarte (art. 26 §6º), homem art. 18: 15 anos no teto + 5 no mínimo; descartar os 5 anos sobe a RMI',
        'fonte' => 'https://previdenciarista.com/blog/como-melhorar-o-calculo-da-aposentadoria-do-inss-com-exclusao-das-menores-contribuicoes/ (exemplo prático)',
        'divergencia' => 'A fonte publica só as RMIs (3.433,57 sem e 4.314,31 com descarte); os salários corrigidos (180 × 7.190,52 e 60 × 1.318,91) foram reconstruídos a partir delas — o caso prova a escolha do descarte e as duas RMIs, não a correção monetária.',
        'esperado' => ['rmi_sem_descarte' => 3433.57, 'rmi_com_descarte' => 4314.31, 'descartados' => 60],
        'executar' => static function (array $c): array {
            $linhas = [];
            foreach (array_merge(array_fill(0, 180, 7190.52), array_fill(0, 60, 1318.91)) as $i => $v) {
                $linhas[] = ['competencia' => sprintf('X%03d', $i), 'corrigido' => $v];
            }
            $com = $c['renda']->comDescarte($linhas, 'M', 20 * 365, 15 * 365, '2024-06-01');
            $sem = $c['renda']->rmi(SalarioDeBeneficio::media100(array_column($linhas, 'corrigido')), 0.60, '2024-06-01');

            return ['rmi_sem_descarte' => $sem['rmi'], 'rmi_com_descarte' => $com['rmi'], 'descartados' => $com['descartados']];
        },
    ],
    [
        'id' => 'CALC-16', 'titulo' => 'Fator previdenciário: idade 60, 35 anos, Es 22,5',
        'fonte' => 'https://bocchiadvogados.com.br/fator-previdenciario/ (exemplo resolvido)',
        'fonte_diz' => ['fator' => 0.8238, 'rmi' => 3295.20],
        'divergencia' => 'A fonte arredonda etapa intermediária (0,4822). Caminho 1: (10,85 ÷ 22,5) × 1,7085 = 0,823877. Caminho 2: 10,85 × 1,7085 = 18,537225 ÷ 22,5 = 0,823877. Os dois dão 0,8239 com 4 casas; RMI 4.000 × 0,8239 = 3.295,60.',
        'esperado' => ['fator' => 0.8239, 'rmi' => 3295.60],
        'executar' => static function (array $c): array {
            $f = FatorPrevidenciario::calcular(60.0, 35.0, 22.5, 'M')['fator'];

            return ['fator' => $f, 'rmi' => $c['renda']->rmi(4000.00, 1.0, '2025-06-01', $f)['rmi']];
        },
    ],
    [
        'id' => 'CALC-17', 'titulo' => 'Direito adquirido 86/96, mulher: 56 anos + 30 de contribuição = 86 pontos → integral; com 55 anos, fator 0,6825',
        'fonte' => 'https://jornalcontabil.com.br/noticia/reforma-da-previdencia-o-que-mudou-na-aposentadoria-para-a-mulher/ (06/11/2019)',
        'esperado' => ['cumpre_8696_aos_56' => true, 'cumpre_8696_aos_55' => false, 'cumpre_tempo_aos_55' => true, 'rmi_integral' => 1500.00, 'rmi_com_fator' => 1023.75],
        'executar' => static function (array $c) use ($continuo): array {
            $p = $continuo(30 * 365, '2019-11-13');
            $r56 = $c['calc']->calcular(['sexo' => 'F', 'nascimento' => '1963-11-13', 'referencia' => '2019-11-13', 'periodos' => $p]);
            $r55 = $c['calc']->calcular(['sexo' => 'F', 'nascimento' => '1964-11-13', 'referencia' => '2019-11-13', 'periodos' => $p]);

            return ['cumpre_8696_aos_56' => $r56['regras']['da_8696']['cumpre'], 'cumpre_8696_aos_55' => $r55['regras']['da_8696']['cumpre'], 'cumpre_tempo_aos_55' => $r55['regras']['da_tempo']['cumpre'],
                'rmi_integral' => $c['renda']->rmi(1500.00, 1.0, '2019-11-13')['rmi'], 'rmi_com_fator' => $c['renda']->rmi(1500.00, 1.0, '2019-11-13', 0.6825)['rmi']];
        },
    ],
    [
        'id' => 'CALC-18', 'titulo' => 'Aposentadoria por idade antes da EC: 70% + 1% × 20 grupos = 90% de 1.500,00',
        'fonte' => 'https://jornalcontabil.com.br/noticia/reforma-da-previdencia-o-que-mudou-na-aposentadoria-para-a-mulher/',
        'esperado' => ['coeficiente' => 0.90, 'rmi' => 1350.00],
        'executar' => static function (array $c): array {
            $coef = $c['renda']->coeficientePorGrupos(240, 0.70, 0.01, 1.00, 'Idade')['coeficiente'];

            return ['coeficiente' => $coef, 'rmi' => $c['renda']->rmi(1500.00, $coef, '2019-11-13')['rmi']];
        },
    ],
    [
        'id' => 'CALC-19', 'titulo' => 'Coeficiente da mulher pós-EC: 20 anos = 60% + 2% × 5 = 70% de 1.500,00',
        'fonte' => 'https://jornalcontabil.com.br/noticia/reforma-da-previdencia-o-que-mudou-na-aposentadoria-para-a-mulher/ (regra da reforma)',
        'esperado' => ['coeficiente' => 0.70, 'rmi' => 1050.00],
        'executar' => static function (array $c): array {
            $coef = $c['renda']->coeficienteEc103('F', 20 * 365)['coeficiente'];

            return ['coeficiente' => $coef, 'rmi' => $c['renda']->rmi(1500.00, $coef, '2019-12-01')['rmi']];
        },
    ],
    [
        'id' => 'CALC-20', 'titulo' => 'Piso 2026: 60% de 2.000,00 = 1.200,00 sobe para o salário mínimo 1.621,00',
        'fonte' => 'https://ingracio.adv.br/?p=15199 (piso 2026) + Portaria Interministerial MPS/MF 13/2026',
        'esperado' => ['bruta' => 1200.00, 'rmi' => 1621.00],
        'executar' => static function (array $c): array {
            $r = $c['renda']->rmi(2000.00, 0.60, '2026-06-01');

            return ['bruta' => $r['bruta'], 'rmi' => $r['rmi']];
        },
    ],
    [
        'id' => 'CALC-21', 'titulo' => 'BPC 2026: valor = 1 salário mínimo; limite per capita = 1/4 do mínimo (405,25)',
        'fonte' => 'Lei 8.742/93 art. 20 §3º + Portaria Interministerial MPS/MF 13/2026 (salário mínimo 1.621,00)',
        'esperado' => ['valor' => 1621.00, 'limite' => 405.25, 'cumpre_renda_1600_4_pessoas' => true, 'cumpre_renda_1700_4_pessoas' => false],
        'executar' => static function (array $c): array {
            $a = $c['renda']->bpc(66, false, 1600.00, 4, '2026-06-01');
            $b = $c['renda']->bpc(66, false, 1700.00, 4, '2026-06-01');

            return ['valor' => $a['valor'], 'limite' => $a['limite_per_capita'], 'cumpre_renda_1600_4_pessoas' => $a['cumpre'], 'cumpre_renda_1700_4_pessoas' => $b['cumpre']];
        },
    ],
    [
        'id' => 'CALC-22', 'titulo' => 'Art. 16 em 2025: homem precisa de 64 anos e 35 de contribuição; com 63 cumpre no aniversário de 64',
        'fonte' => 'https://goliveira.adv.br/regras-de-transicao/ (idade mínima + tempo, 2025) + EC 103 art. 16',
        'esperado' => ['cumpre_com_64' => true, 'cumpre_com_63' => false, 'data_cumprimento_63' => '2025-07-01'],
        'executar' => static function (array $c) use ($continuo): array {
            $p = $continuo(36 * 365, '2025-06-30');
            $a = $c['calc']->calcular(['sexo' => 'M', 'nascimento' => '1961-01-01', 'referencia' => '2025-06-30', 'periodos' => $p]);
            $b = $c['calc']->calcular(['sexo' => 'M', 'nascimento' => '1961-07-01', 'referencia' => '2025-06-30', 'periodos' => $p]);

            return ['cumpre_com_64' => $a['regras']['art16']['cumpre'], 'cumpre_com_63' => $b['regras']['art16']['cumpre'], 'data_cumprimento_63' => $b['regras']['art16']['data_cumprimento']];
        },
    ],
    [
        'id' => 'CALC-23', 'titulo' => 'Art. 17, mulher com 28 anos e 6 meses em 13/11/2019: pedágio de 0,75 ano → 30 anos e 9 meses',
        'fonte' => 'https://saulmartins.adv.br/regras-transicao-aposentadoria-ec-103/',
        'esperado' => ['anos' => 30, 'meses' => 9],
        'executar' => static function (array $c) use ($continuo): array {
            $r = $c['calc']->calcular(['sexo' => 'F', 'nascimento' => '1966-01-01', 'referencia' => '2019-11-13', 'periodos' => $continuo(28 * 365 + 180, '2019-11-13')]);
            $total = Tempo::amd(30 * 365 + $r['regras']['art17']['pedagio_dias']);

            return ['anos' => $total['anos'], 'meses' => $total['meses']];
        },
    ],
    [
        'id' => 'CALC-24', 'titulo' => 'Tempo sem concomitância do CNIS fictício: 11.748 dias (32 anos, 2 meses, 8 dias); 214 de concomitância',
        'fonte' => 'Modules/Juridico/Tests/Support/CnisFixture.php (contado pelo LeitorCnis, US-JURIDICO-004 — 2º caminho independente)',
        'esperado' => ['dias' => 11748, 'anos' => 32, 'meses' => 2, 'dias_resto' => 8, 'bruto_menos_uniao' => 214],
        'executar' => static function (array $c): array {
            $p = [['inicio' => '1990-02-01', 'fim' => '1995-12-31'], ['inicio' => '1996-01-01', 'fim' => '1998-12-31'], ['inicio' => '1998-06-01', 'fim' => '2000-06-30'], ['inicio' => '2005-03-01', 'fim' => null]];
            $ate = Tempo::data('2026-11-30');
            $dias = Tempo::diasDeContribuicao($p, $ate);
            $bruto = 0;
            foreach ($p as $x) {
                $bruto += Tempo::diasDeContribuicao([$x], $ate);
            }
            $amd = Tempo::amd($dias);

            return ['dias' => $dias, 'anos' => $amd['anos'], 'meses' => $amd['meses'], 'dias_resto' => $amd['dias'], 'bruto_menos_uniao' => $bruto - $dias];
        },
    ],
    [
        'id' => 'CALC-25', 'titulo' => 'Coeficiente acima de 100%: homem com 41 anos e mulher com 36 anos = 102% (a EC 103 não limita a 100%)',
        'fonte' => 'https://previdenciarista.com/blog/reforma-da-previdencia-voce-sabia-que-o-valor-do-beneficio-nao-esta-limitado-a-100-da-media-de-contribuicoes/ + https://jornalcontabil.com.br/noticia/inss-saiba-como-ganhar-mais-de-100-na-aposentadoria/',
        'esperado' => ['homem_41' => 1.02, 'mulher_36' => 1.02, 'rmi_homem_41_media_3000' => 3060.00],
        'executar' => static function (array $c): array {
            $h = $c['renda']->coeficienteEc103('M', 41 * 365)['coeficiente'];

            return ['homem_41' => $h, 'mulher_36' => $c['renda']->coeficienteEc103('F', 36 * 365)['coeficiente'], 'rmi_homem_41_media_3000' => $c['renda']->rmi(3000.00, $h, '2026-06-01')['rmi']];
        },
    ],
];
