<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Fontes;

use App\Contracts\Motor\LeitorDeSinais;
use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Candidata;
use Modules\Forja\Services\Motor\ContextoDoCiclo;

/**
 * Caixa · conciliar o extrato bancário com lançamentos parados há `conciliar_dias` dias (onda D).
 *
 * O fato vem do Financeiro pelo sinal `extrato_sem_conciliar` ({@see LeitorDeSinais}): lançamentos
 * de `fin_extrato_lancamentos` em `pendente` ou `sugerido`, um fato por conta bancária. A Forja não
 * lê as tabelas do extrato.
 *
 * Uma candidata por conta. R$ em jogo = 0: lançamento sem conciliar não é dinheiro perdido; é o caixa
 * sem conferência (um recebimento que não deu baixa vira cobrança indevida, um débito estranho passa
 * sem ninguém ver). As somas de entradas e saídas vão no título e na explicação; a nota vem da
 * urgência (quanto mais antigo, mais urgente). Aprovar não concilia nada: o dono (ou quem cuida do
 * financeiro) concilia na tela de conciliação.
 *
 * Rendeu (janela 7 dias) = ao menos `conciliar_sucesso` (padrão 80%) dos lançamentos do cartão
 * saíram de pendente/sugerido.
 */
final class ExtratoSemConciliarFonte implements FonteDeTarefas
{
    public const ACAO = 'conciliar_extrato';

    public const SINAL = 'extrato_sem_conciliar';

    public function __construct(private readonly LeitorDeSinais $sinais) {}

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
        return 7;
    }

    public function candidatas(ContextoDoCiclo $ctx): array
    {
        $sinal = $this->sinais->porNome(self::SINAL);
        if ($sinal === null) {
            return [];
        }
        $dias = max(1, (int) $ctx->cfg('conciliar_dias', 5));
        $fatos = $sinal->fatos($ctx->businessId, $ctx->hoje, ['dias' => $dias]);
        $ctx->registrarSinal('caixa', 'extrato_sem_conciliar', 'empresa', (float) array_sum(array_map(static fn (array $f): int => (int) $f['dados']['quantidade'], $fatos)));

        $saida = [];
        foreach ($fatos as $f) {
            $d = $f['dados'];
            $contaId = (int) $d['conta_id'];
            $n = (int) $d['quantidade'];
            $velho = (int) $d['dias_mais_antigo'];
            $c = new Candidata(
                objetivo: 'caixa',
                acaoTipo: self::ACAO,
                acaoChave: self::ACAO,
                chave: 'conta_bancaria:'.$contaId,
                titulo: sprintf(
                    'Conciliar o extrato da conta %s: %d %s sem conciliar desde %s (entradas R$ %s, saídas R$ %s)',
                    (string) $d['conta'],
                    $n,
                    $n === 1 ? 'lançamento' : 'lançamentos',
                    CarbonImmutable::parse((string) $d['mais_antigo'])->format('d/m'),
                    number_format((float) $d['entradas'], 2, ',', '.'),
                    number_format((float) $d['saidas'], 2, ',', '.'),
                ),
                rsEmJogo: 0.0, // sem conferência não é dinheiro perdido: a nota vem da urgência
                urgencia: match (true) {
                    $velho > 30 => 1.6,
                    $velho > 10 => 1.3,
                    default     => 1.0,
                },
                minutosDono: (int) $ctx->cfg('minutos_'.self::ACAO, 15),
                risco: (float) $ctx->cfg('risco_'.self::ACAO, 0.0),
                explicacao: [
                    'origem'           => 'financeiro',
                    'sinal'            => self::SINAL,
                    'referencia'       => (string) $f['referencia'],
                    'conta_id'         => $contaId,
                    'conta'            => (string) $d['conta'],
                    'quantidade'       => $n,
                    'sugeridos'        => (int) $d['sugeridos'],
                    'entradas'         => round((float) $d['entradas'], 2),
                    'saidas'           => round((float) $d['saidas'], 2),
                    'mais_antigo'      => (string) $d['mais_antigo'],
                    'dias_mais_antigo' => $velho,
                    'dias_minimo'      => $dias,
                    'lancamentos'      => array_values(array_map('intval', (array) $d['lancamentos'])),
                    'onde'             => 'Concilie na tela de conciliação do Financeiro. O motor não concilia nada.',
                ],
            );
            $c->assunto = 'conta_bancaria:'.$contaId;
            $saida[] = $c;
        }

        return $saida;
    }

    public function medir(int $businessId, Tarefa $tarefa, CarbonImmutable $hoje): ?array
    {
        $referencia = (string) ($tarefa->explicacao['referencia'] ?? '');
        $listados = array_values(array_map('intval', (array) ($tarefa->explicacao['lancamentos'] ?? [])));
        $sinal = $this->sinais->porNome(self::SINAL);
        if ($referencia === '' || $listados === [] || $sinal === null) {
            return null;
        }
        $agora = $sinal->situacao($businessId, $referencia, $hoje);
        if ($agora === null) {
            return null;
        }
        $pendentes = array_flip(array_map('intval', (array) ($agora['pendentes'] ?? [])));
        $ainda = array_values(array_filter($listados, static fn (int $id): bool => isset($pendentes[$id])));
        $parcela = 1 - count($ainda) / count($listados);

        return [
            'sucesso'       => $parcela >= (float) config('projectmgmt.motor.conciliar_sucesso', 0.8),
            'rs_recuperado' => 0.0,
            'dados'         => [
                'listados'           => count($listados),
                'ainda_pendentes'    => count($ainda),
                'parcela_conciliada' => round($parcela, 4),
                'pendentes_na_conta' => (int) ($agora['quantidade_pendente'] ?? 0),
            ],
        ];
    }
}
