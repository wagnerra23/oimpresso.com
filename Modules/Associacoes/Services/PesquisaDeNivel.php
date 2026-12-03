<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

/**
 * Pesquisa de nível de uma entidade mapeada (ADR 0477 D3 · canvas PlatEntidadePesquisa).
 *
 * Três níveis, cada um com a sua lista. O nível 1 (apoio pelo MROSC) tem os 9 itens que decidem se
 * a associação já pode receber parceria ou emenda; os níveis 2 (atendimento SUS) e 3 (CEBAS) só
 * contam depois do anterior completo. Serviço puro: recebe as marcações e devolve o resultado.
 */
final class PesquisaDeNivel
{
    /** @var array<int, array{titulo: string, permite: string, itens: array<string, string>}> */
    public const NIVEIS = [
        1 => [
            'titulo' => 'Nível 1 · apoio (MROSC)',
            'permite' => 'Parcerias e emendas para acolhimento, grupos de apoio, eventos e capacitação',
            'itens' => [
                'estatuto' => 'Estatuto registrado',
                'ata' => 'Ata de eleição atual',
                'cnpj_ativo' => 'CNPJ ativo',
                'certidoes' => 'Certidões negativas em dia',
                'balanco' => 'Balanço do último ano',
                'experiencia' => 'Experiência comprovada',
                'cadastro_estadual' => 'Cadastro estadual',
                'conselho_saude' => 'Conselho Municipal de Saúde',
                'conta_bancaria' => 'Conta bancária própria',
            ],
        ],
        2 => [
            'titulo' => 'Nível 2 · atendimento SUS (CNES)',
            'permite' => 'Prestar atendimento de saúde e ser contratada ou paga pelo SUS',
            'itens' => [
                'cnes' => 'CNES',
                'alvara_sanitario' => 'Alvará sanitário',
                'alvara_funcionamento' => 'Alvará de funcionamento',
                'espaco_fisico' => 'Espaço físico',
                'responsavel_tecnico' => 'Responsável técnico com registro',
            ],
        ],
        3 => [
            'titulo' => 'Nível 3 · CEBAS',
            'permite' => 'Isenção de impostos e contribuições como entidade beneficente de saúde',
            'itens' => [
                'constituicao_12m' => '12 meses de constituição',
                'sus_12m' => '12 meses atendendo pelo SUS',
            ],
        ],
    ];

    public const UTILIDADE_PUBLICA = ['nao' => 'Não tem', 'mun' => 'Municipal', 'est' => 'Estadual', 'ambas' => 'Municipal e estadual'];

    public const CADASTRO_ESTADUAL = ['nao' => 'Não iniciado', 'pre' => 'Pré-cadastro', 'em' => 'Em cadastro', 'ok' => 'Cadastrado'];

    /** @return list<string> todas as chaves de item, na ordem. */
    public static function chaves(): array
    {
        $c = [];
        foreach (self::NIVEIS as $n) {
            $c = [...$c, ...array_keys($n['itens'])];
        }

        return $c;
    }

    /**
     * @param  array<string, mixed>  $marcados  chave => bool
     * @return array{
     *   nivel: int, feitos_nivel1: int, total_nivel1: int, faltam_para_proximo: int, proximo: ?int,
     *   niveis: list<array{nivel: int, titulo: string, permite: string, feitos: int, total: int, completo: bool,
     *     itens: list<array{chave: string, rotulo: string, ok: bool}>}>
     * }
     */
    public static function avaliar(array $marcados): array
    {
        $niveis = [];
        $nivel = 0;
        $continua = true;
        foreach (self::NIVEIS as $n => $def) {
            $itens = [];
            foreach ($def['itens'] as $chave => $rotulo) {
                $itens[] = ['chave' => $chave, 'rotulo' => $rotulo, 'ok' => (bool) ($marcados[$chave] ?? false)];
            }
            $feitos = count(array_filter($itens, fn ($i) => $i['ok']));
            $completo = $feitos === count($itens);
            if ($continua && $completo) {
                $nivel = $n;
            } else {
                $continua = false;
            }
            $niveis[] = ['nivel' => $n, 'titulo' => $def['titulo'], 'permite' => $def['permite'], 'feitos' => $feitos, 'total' => count($itens), 'completo' => $completo, 'itens' => $itens];
        }
        $proximo = $nivel < 3 ? $nivel + 1 : null;
        $alvo = $proximo !== null ? $niveis[$proximo - 1] : null;

        return [
            'nivel' => $nivel,
            'feitos_nivel1' => $niveis[0]['feitos'],
            'total_nivel1' => $niveis[0]['total'],
            'faltam_para_proximo' => $alvo ? $alvo['total'] - $alvo['feitos'] : 0,
            'proximo' => $proximo,
            'niveis' => $niveis,
        ];
    }
}
