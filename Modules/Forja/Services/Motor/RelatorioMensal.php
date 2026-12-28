<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\Relatorio;

/**
 * Relatório mensal do motor: casos tratados × grupo de controle (ADR 0496 item 5).
 *
 * Base: os resultados medidos no mês (`forja_motor_resultados.medido_em`), cada um no
 * fim da janela da própria fonte. Tratado = todo caso que o sorteio deu ao motor, aprovado ou
 * não; controle = caso sorteado que ficou sem a ação ({@see CasosComparaveis}).
 * Por tipo de ação: quantos casos, taxa de sucesso, valor por caso e o ganho por caso
 * (tratado − controle). Dinheiro recebido e valor estimado nunca entram na mesma soma
 * ({@see NaturezaDoValor}). Só afirma ganho e R$ atribuível quando os DOIS grupos
 * têm ao menos 10 casos medidos; abaixo disso a linha diz "amostra pequena".
 *
 * Tudo por regra, sem IA. `business_id` explícito em toda consulta (CLI não tem sessão).
 * Idempotente: rodar de novo para o mesmo mês reescreve o relatório daquele mês.
 */
final class RelatorioMensal
{
    public const AMOSTRA_MINIMA = 10;

    public const ROTULOS = [
        'cobrar_cliente'           => 'Cobrar cliente com título vencido',
        'orcamento_pela_conversa'  => 'Orçamento pedido na conversa (gráfica)', // etapa 7 da tela única
        'lembrar_titulo_grande'    => 'Lembrar título grande vencendo',
        'lembrar_antes_vencimento' => 'Lembrar antes do vencimento (cliente que costuma atrasar)',
        'revisar_furo_caixa'       => 'Revisar furo de caixa',
        'lembrar_orcamento'        => 'Lembrar orçamento parado',
        'cobrar_aprovacao_oficina' => 'Orçamento da oficina esperando o cliente',
        'reativar_cliente'         => 'Reativar cliente parado',
        'revisar_vendas_mes'       => 'Revisar vendas do mês',
        'avisar_atraso_os'         => 'Avisar atraso de OS',
        'repor_estoque'            => 'Repor estoque',
        'revisar_margem_orcamento' => 'Revisar margem do orçamento',
        'revisar_preco_produto'    => 'Revisar preço do produto',
        'renovar_certificado'      => 'Renovar certificado digital',
        'corrigir_nfe_rejeitada'   => 'Corrigir NF-e rejeitada',
        'resolver_boleto_mensalidade' => 'Resolver boleto de mensalidade que não saiu',
        'emitir_nfse_mensalidade'  => 'Emitir NFS-e de mensalidade paga',
        'responder_email'          => 'Responder e-mail de cliente ou fornecedor', // onda C
        'pagar_conta_vencendo'     => 'Conta a pagar sem saldo previsto', // onda D
        'conciliar_extrato'        => 'Conciliar o extrato bancário', // onda D
        'atender_cliente_insatisfeito' => 'Atender cliente insatisfeito com a entrega', // onda D
        'responder_whatsapp'       => 'Responder WhatsApp de cliente ou fornecedor', // onda D
        'retomar_negocio'          => 'Retomar negócio parado no funil', // onda D
        'cobrar_fornecedor_atraso' => 'Cobrar fornecedor de pedido atrasado', // onda D
        'cobrar_aprovacao_arte'    => 'Cobrar aprovação de arte',                  // onda D
        'confirmar_instalacao'     => 'Confirmar instalação',                      // onda D
        'revisar_refugo'           => 'Revisar refugo da produção',                // onda D
        'manifestar_nota_recebida' => 'Manifestar nota de fornecedor',             // onda D
        'ajustar_ponto'            => 'Ajustar ponto',                             // onda D
        'programar_ferias'         => 'Marcar férias',                             // onda D
        'decidir_intercorrencia'   => 'Decidir intercorrência do ponto',
        'decidir_marcacao_celular' => 'Decidir marcação feita fora do local',
        'decidir_licenca'          => 'Decidir licença',
        'aprovar_pagamento'        => 'Aprovar pagamento de título no Financeiro', // etapa 5 da tela única
    ];

    private const MESES = [1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

    public function gerar(int $businessId, CarbonImmutable $mes): Relatorio
    {
        if ($businessId <= 0) {
            throw new \InvalidArgumentException('business_id obrigatório no relatório do motor.');
        }

        $inicio = $mes->startOfMonth()->startOfDay();
        $fim = $mes->endOfMonth()->startOfDay();

        $grupos = CasosComparaveis::porAcao(CasosComparaveis::ler($businessId, $inicio, $fim));

        $linhas = [];
        foreach ($grupos as $acao => $g) {
            $linhas[] = self::linha($acao, $g['tratado'], $g['controle']);
        }
        $totais = self::totais($linhas);

        $dados = [
            'linhas'           => $linhas,
            'total_atribuivel' => $totais[NaturezaDoValor::RECEBIDO],
            'total_estimado'   => $totais[NaturezaDoValor::ESTIMADO],
            'tratados'         => array_sum(array_column($linhas, 'tratados')),
            'controle'         => array_sum(array_column($linhas, 'controle')),
        ];
        $texto = self::texto($inicio, $linhas, $totais[NaturezaDoValor::RECEBIDO], $totais[NaturezaDoValor::ESTIMADO]);

        $existente = Relatorio::query()->where('business_id', $businessId)->whereDate('mes', $inicio->toDateString())->first();
        if ($existente !== null) {
            $existente->update(['dados' => $dados, 'texto' => $texto]);

            return $existente;
        }

        return Relatorio::query()->create(['business_id' => $businessId, 'mes' => $inicio->toDateString(), 'dados' => $dados, 'texto' => $texto]);
    }

    /**
     * Soma o atribuível de cada natureza em separado; null = nenhuma ação dela tem amostra.
     *
     * @param  list<array<string, mixed>>  $linhas
     * @return array{recebido: float|null, estimado: float|null}
     */
    public static function totais(array $linhas): array
    {
        $totais = [NaturezaDoValor::RECEBIDO => null, NaturezaDoValor::ESTIMADO => null];
        foreach ($linhas as $l) {
            if ($l['atribuivel'] !== null) {
                $n = NaturezaDoValor::de((string) $l['acao']);
                $totais[$n] = round(($totais[$n] ?? 0.0) + (float) $l['atribuivel'], 2);
            }
        }

        return $totais;
    }

    /**
     * Uma linha do relatório, em números puros (testável sem banco).
     *
     * @param  array{n: int, ok: int, rs: float}  $tratado
     * @param  array{n: int, ok: int, rs: float}  $controle
     * @return array{acao: string, rotulo: string, natureza: string, tratados: int, controle: int, taxa_tratado: float|null, taxa_controle: float|null, rs_por_caso_tratado: float|null, rs_por_caso_controle: float|null, uplift_por_caso: float|null, atribuivel: float|null, amostra_pequena: bool, confianca: string}
     */
    public static function linha(string $acao, array $tratado, array $controle): array
    {
        $nt = $tratado['n'];
        $nc = $controle['n'];
        $taxaT = $nt > 0 ? round($tratado['ok'] / $nt, 4) : null;
        $taxaC = $nc > 0 ? round($controle['ok'] / $nc, 4) : null;
        $rsT = $nt > 0 ? round($tratado['rs'] / $nt, 2) : null;
        $rsC = $nc > 0 ? round($controle['rs'] / $nc, 2) : null;
        $uplift = ($rsT !== null && $rsC !== null) ? round($rsT - $rsC, 2) : null;
        $pequena = $nt < self::AMOSTRA_MINIMA || $nc < self::AMOSTRA_MINIMA;

        return [
            'acao'                 => $acao,
            'rotulo'               => self::ROTULOS[$acao] ?? ucfirst(str_replace('_', ' ', $acao)),
            'natureza'             => NaturezaDoValor::de($acao),
            'tratados'             => $nt,
            'controle'             => $nc,
            'taxa_tratado'         => $taxaT,
            'taxa_controle'        => $taxaC,
            'rs_por_caso_tratado'  => $rsT,
            'rs_por_caso_controle' => $rsC,
            'uplift_por_caso'      => $uplift,
            'atribuivel'           => (! $pequena && $uplift !== null) ? round($uplift * $nt, 2) : null,
            'amostra_pequena'      => $pequena,
            'confianca'            => self::confianca($pequena, $tratado, $controle),
        ];
    }

    /**
     * Nota simples de confiança: teste z de duas proporções sobre a taxa de sucesso
     * (|z| ≥ 1,96 ≈ 95%). Não é um estudo; é o mínimo para não chamar acaso de ganho.
     *
     * @param  array{n: int, ok: int, rs: float}  $tratado
     * @param  array{n: int, ok: int, rs: float}  $controle
     */
    public static function confianca(bool $pequena, array $tratado, array $controle): string
    {
        if ($pequena) {
            return 'amostra pequena';
        }
        $nt = $tratado['n'];
        $nc = $controle['n'];
        $p = ($tratado['ok'] + $controle['ok']) / ($nt + $nc);
        $erro = sqrt($p * (1 - $p) * (1 / $nt + 1 / $nc));
        if ($erro <= 0.0) {
            return 'diferença pode ser acaso';
        }
        $z = ($tratado['ok'] / $nt - $controle['ok'] / $nc) / $erro;

        return match (true) {
            $z >= 1.96  => 'ganho provável',
            $z <= -1.96 => 'controle foi melhor',
            default     => 'diferença pode ser acaso',
        };
    }

    /**
     * Texto do relatório, montado por regra.
     *
     * @param  list<array<string, mixed>>  $linhas
     */
    public static function texto(CarbonImmutable $mes, array $linhas, ?float $total, ?float $estimado = null): string
    {
        $nomeMes = self::MESES[(int) $mes->month].' de '.$mes->year;
        if ($linhas === []) {
            return "Relatório de {$nomeMes}: ainda não há caso medido para comparar com o grupo de controle.";
        }

        $partes = ["Relatório de {$nomeMes}: o que o motor rendeu contra o grupo de controle (casos que ficaram sem a ação). Contam todos os casos sorteados para o motor, aprovados ou não."];
        foreach ($linhas as $l) {
            if ($l['amostra_pequena']) {
                $partes[] = sprintf('%s: %d caso(s) do motor e %d no controle — amostra pequena, ainda não dá para afirmar efeito.', $l['rotulo'], $l['tratados'], $l['controle']);

                continue;
            }
            $ganho = (float) $l['uplift_por_caso'];
            $unidade = $l['natureza'] === NaturezaDoValor::RECEBIDO ? 'recebidos por caso' : 'em valor estimado por caso';
            $partes[] = sprintf(
                '%s: %d casos do motor (%s deram certo, %s %s) contra %d no controle (%s, %s por caso). %s de %s por caso, %s no mês (%s).',
                $l['rotulo'],
                $l['tratados'], self::pct($l['taxa_tratado']), self::brl($l['rs_por_caso_tratado']), $unidade,
                $l['controle'], self::pct($l['taxa_controle']), self::brl($l['rs_por_caso_controle']),
                $ganho >= 0 ? 'Ganho' : 'Perda',
                self::brl(abs($ganho)),
                self::brl($l['atribuivel']),
                $l['confianca'],
            );
        }
        $partes[] = $total === null
            ? 'Dinheiro recebido atribuível ao motor no mês: ainda sem amostra suficiente (precisa de ao menos '.self::AMOSTRA_MINIMA.' casos em cada grupo).'
            : 'Dinheiro recebido atribuível ao motor no mês: '.self::brl($total).' (só ações com ao menos '.self::AMOSTRA_MINIMA.' casos em cada grupo).';
        if ($estimado !== null) {
            $partes[] = 'Valor estimado atribuível no mês: '.self::brl($estimado).'. Não é dinheiro em caixa: é negócio que andou, orçamento aprovado, venda lançada ou perda evitada.';
        }

        return implode("\n", $partes);
    }

    /**
     * Formato da tela (prop `relatorio` do componente RelatorioMensal.tsx).
     *
     * @return array{mes: string, texto: string, linhas: list<array<string, mixed>>, total_atribuivel: float|null, total_estimado: float|null}|null
     */
    public static function paraTela(?Relatorio $r): ?array
    {
        if ($r === null) {
            return null;
        }
        $dados = (array) $r->dados;
        $totais = self::totais($dados['linhas']); // relatório antigo somava as duas naturezas

        return [
            'mes'              => $r->mes->format('Y-m'),
            'texto'            => $r->texto,
            'linhas'           => array_map(fn (array $l) => [
                'acao'            => $l['acao'],
                'rotulo'          => $l['rotulo'],
                'natureza'        => NaturezaDoValor::de((string) $l['acao']),
                'tratados'        => (int) $l['tratados'],
                'controle'        => (int) $l['controle'],
                'taxa_tratado'    => $l['taxa_tratado'],
                'taxa_controle'   => $l['taxa_controle'],
                'uplift_por_caso' => $l['uplift_por_caso'],
                'atribuivel'      => $l['atribuivel'],
                'amostra_pequena' => (bool) $l['amostra_pequena'],
            ], $dados['linhas']),
            'total_atribuivel' => $totais[NaturezaDoValor::RECEBIDO],
            'total_estimado'   => $totais[NaturezaDoValor::ESTIMADO],
        ];
    }

    /** O relatório mais recente da empresa, ou null. */
    public static function ultimo(int $businessId): ?Relatorio
    {
        return Relatorio::query()->where('business_id', $businessId)->orderByDesc('mes')->first();
    }

    private static function brl(mixed $v): string
    {
        return 'R$ '.number_format((float) $v, 2, ',', '.');
    }

    private static function pct(mixed $v): string
    {
        return $v === null ? '—' : ((int) round((float) $v * 100)).'%';
    }
}
