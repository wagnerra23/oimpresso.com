<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Fontes;

use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Candidata;
use Modules\Forja\Services\Motor\Coletores\FuroDeCaixaColetor;
use Modules\Forja\Services\Motor\ContextoDoCiclo;

/**
 * Caixa · revisar um furo de caixa previsto para os próximos 30 dias.
 *
 * Sinal: projeção dia a dia (saldo bancário + a receber − a pagar, mesma regra da tela de
 * fluxo de caixa). Uma candidata por empresa (chave `empresa`), só quando algum dia da
 * projeção fica negativo; R$ em jogo = tamanho do furo no pior dia.
 * Rendeu = no fim da janela (14 dias) o furo da nova projeção caiu pelo menos à metade.
 */
final class FuroDeCaixaFonte implements FonteDeTarefas
{
    public const ACAO = 'revisar_furo_caixa';

    private const HORIZONTE_DIAS = 30;

    public function __construct(private readonly FuroDeCaixaColetor $projecao) {}

    public function objetivo(): string
    {
        return 'caixa';
    }

    public function acaoTipo(): string
    {
        return self::ACAO;
    }

    public function janelaDias(): int
    {
        return 14;
    }

    public function candidatas(ContextoDoCiclo $ctx): array
    {
        $p = $this->projecao->projetar($ctx->businessId, $ctx->hoje, self::HORIZONTE_DIAS);
        if ($p === null) {
            return [];
        }

        $furo = round(abs(min(0.0, $p['pior_saldo'])), 2);
        $ctx->registrarSinal('caixa', 'furo_caixa_30d', 'empresa', $furo, [
            'saldo_inicial' => $p['saldo_inicial'],
            'saldo_fonte'   => $p['saldo_fonte'],
            'pior_dia'      => $p['pior_dia'],
            'pior_saldo'    => $p['pior_saldo'],
        ]);
        if ($furo <= 0) {
            return [];
        }

        $diasAteFuro = $p['primeiro_dia_negativo'] !== null
            ? (int) $ctx->hoje->startOfDay()->diffInDays(CarbonImmutable::parse($p['primeiro_dia_negativo'])->startOfDay())
            : self::HORIZONTE_DIAS;
        $quando = CarbonImmutable::parse((string) ($p['primeiro_dia_negativo'] ?? $p['pior_dia']))->format('d/m');
        $semSaldo = $p['saldo_fonte'] !== 'contas_bancarias';

        $c = new Candidata(
            objetivo: 'caixa',
            acaoTipo: self::ACAO,
            acaoChave: self::ACAO.':'.($semSaldo ? 'sem_saldo' : 'com_saldo'),
            chave: 'empresa',
            titulo: sprintf('Revisar caixa: furo de R$ %s previsto a partir de %s', number_format($furo, 2, ',', '.'), $quando),
            rsEmJogo: $furo,
            urgencia: match (true) {
                $diasAteFuro <= 7  => 2.0,
                $diasAteFuro <= 14 => 1.5,
                default            => 1.0,
            },
            minutosDono: (int) $ctx->cfg('minutos_'.self::ACAO, 10),
            risco: (float) $ctx->cfg('risco_'.self::ACAO, 0.0),
            prazoCurto: $diasAteFuro <= 1,
            explicacao: [
                'horizonte_dias'        => self::HORIZONTE_DIAS,
                'saldo_inicial'         => $p['saldo_inicial'],
                'saldo_fonte'           => $p['saldo_fonte'],
                'saldo_nota'            => $semSaldo
                    ? 'sem saldo bancário cadastrado: projeção só com a diferença a receber − a pagar'
                    : 'saldo de hoje = soma do saldo das contas bancárias',
                'contas'                => $p['contas'],
                'entradas_previstas'    => $p['entradas'],
                'saidas_previstas'      => $p['saidas'],
                'saldo_no_fim'          => $p['saldo_final'],
                'pior_dia'              => $p['pior_dia'],
                'pior_saldo'            => $p['pior_saldo'],
                'primeiro_dia_negativo' => $p['primeiro_dia_negativo'],
                'dias_ate_furo'         => $diasAteFuro,
                'furo'                  => $furo,
                'maiores_pagar'         => $p['maiores_pagar'],
                'maiores_receber'       => $p['maiores_receber'],
            ],
            semControle: true,
        );
        $c->assunto = 'empresa:caixa';

        return [$c];
    }

    public function medir(int $businessId, Tarefa $tarefa, CarbonImmutable $hoje): ?array
    {
        $original = round((float) ($tarefa->explicacao['furo'] ?? 0), 2);
        if ($original <= 0) {
            return null;
        }
        $p = $this->projecao->projetar($businessId, $hoje, self::HORIZONTE_DIAS);
        if ($p === null) {
            return null;
        }
        $furoHoje = round(abs(min(0.0, $p['pior_saldo'])), 2);
        $reduzido = max(0.0, round($original - $furoHoje, 2));

        return [
            'sucesso'       => $furoHoje <= 0.5 * $original,
            'rs_recuperado' => $reduzido,
            'dados'         => ['furo_na_proposta' => $original, 'furo_hoje' => $furoHoje, 'pior_dia_hoje' => $p['pior_dia']],
        ];
    }
}
