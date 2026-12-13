<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

use App\Contracts\Motor\CartoesDoTrabalho;
use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Fontes\OrcamentoParadoFonte;
use Modules\Forja\Services\Motor\Fontes\OsAtrasadaFonte;

/**
 * Os cartões abertos do gerente sobre uma venda (ou orçamento) e as OS do PCP que nasceram dela,
 * para a gaveta da venda (US-SELL-083 · UC-MOTOR-280..283). Só leitura: aprovar é na tela do motor.
 *
 * Como o cartão diz de que trabalho fala: pela coluna `chave` da tarefa, que as fontes gravam
 * sempre do mesmo jeito e é a mesma que o ciclo usa para não repetir cartão aberto:
 *  - venda/orçamento: `orcamento_venda:<transaction_id>` (`OrcamentoParadoFonte`, origem `venda`),
 *    com `explicacao.orcamento_id` = id. O orçamento da gráfica antiga usa `orcamento:<id>` (outra
 *    tabela, outra sequência) e por isso nunca casa aqui;
 *  - OS do PCP: `op:<id>` (`OsAtrasadaFonte::chave('pcp_ordem', id)`), com `explicacao.os_tipo` =
 *    `pcp_ordem` e `explicacao.os_id` = id. A OS da gráfica antiga (`os:<id>`) nunca casa.
 * A chave corta no banco; a `explicacao` confere de novo antes de mostrar.
 *
 * Aberto = proposta esperando o dono, ou aprovada que ainda não foi executada (decidida há até
 * {@see self::DIAS_APROVADA} dias). Grupo de controle nunca aparece, como na tela do motor.
 *
 * Quem vê: a mesma regra da tela do motor (`MotorController::empresaDoDono`): papel
 * `Admin#<empresa>` ou superadmin. Tier 0 (ADR 0093): `businessId` vem de quem chama e entra
 * na consulta, além do escopo global do model.
 */
final class CartoesDoTrabalhoDoMotor implements CartoesDoTrabalho
{
    public const CAMINHO_DO_MOTOR = '/forja/motor';

    /** Aprovada há mais que isto e ainda sem execução sai da tela do trabalho (não fica pendurada). */
    public const DIAS_APROVADA = 7;

    /** Quantos cartões a tela do trabalho mostra, no máximo, por trabalho. */
    public const LIMITE = 3;

    /** O que o gerente propõe, na língua do balcão. Ação sem frase aqui cai no nome da ação. */
    private const PROPOSTAS = [
        OsAtrasadaFonte::ACAO      => 'Avisar o cliente do atraso',
        OrcamentoParadoFonte::ACAO => 'Lembrar o cliente do orçamento',
    ];

    public function cartoes(int $businessId, Authenticatable $user, string $origem, int $id): array
    {
        if ($businessId <= 0 || $id <= 0 || ! in_array($origem, self::ORIGENS, true) || ! $this->veOMotor($businessId, $user)) {
            return [];
        }

        $chave = $origem === 'op' ? OsAtrasadaFonte::chave('pcp_ordem', $id) : 'orcamento_venda:'.$id;

        $tarefas = Tarefa::query()
            ->where('business_id', $businessId)
            ->where('grupo', Tarefa::GRUPO_TRATADO)
            ->where('chave', $chave)
            ->where(static function ($q): void {
                $q->where('status', Tarefa::PROPOSTA)
                    ->orWhere(static function ($a): void {
                        $a->where('status', Tarefa::APROVADA)
                            ->whereNull('executada_em')
                            ->where('decidida_em', '>=', now()->subDays(self::DIAS_APROVADA));
                    });
            })
            ->orderByDesc('pontuacao')
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->filter(fn (Tarefa $t): bool => (int) $t->business_id === $businessId && $this->eDoTrabalho($t, $origem, $id))
            ->sortBy(static fn (Tarefa $t): int => $t->status === Tarefa::PROPOSTA ? 0 : 1)
            ->take(self::LIMITE);

        return $tarefas->map(fn (Tarefa $t): array => [
            'id'            => (int) $t->id,
            'origem'        => $origem,
            'ref_id'        => $id,
            'titulo'        => (string) $t->titulo,
            'motivo'        => $this->motivo($t),
            'proposta'      => self::PROPOSTAS[$t->acao_tipo] ?? ucfirst(str_replace('_', ' ', (string) $t->acao_tipo)),
            'estado'        => $t->status === Tarefa::PROPOSTA ? 'proposta' : 'aprovada',
            'estado_rotulo' => $t->status === Tarefa::PROPOSTA ? 'Esperando a decisão do dono' : 'Aprovado, o gerente ainda vai fazer',
            'url'           => self::CAMINHO_DO_MOTOR.'?'.http_build_query(['ver' => 'tudo', 'cartao' => (int) $t->id]),
        ])->values()->all();
    }

    /** A mesma conferência de dono da tela do motor. */
    private function veOMotor(int $businessId, Authenticatable $user): bool
    {
        if (method_exists($user, 'hasRole') && $user->hasRole('Admin#'.$businessId)) {
            return true;
        }

        return method_exists($user, 'can') && $user->can('superadmin');
    }

    /** A chave já casou; a explicação confirma que o cartão é deste trabalho. */
    private function eDoTrabalho(Tarefa $t, string $origem, int $id): bool
    {
        $e = (array) $t->explicacao;
        if ($origem === 'op') {
            return ($e['os_tipo'] ?? null) === 'pcp_ordem' && (int) ($e['os_id'] ?? 0) === $id;
        }

        return ($e['origem'] ?? null) === 'venda' && (int) ($e['orcamento_id'] ?? 0) === $id;
    }

    /** A razão curta do cartão, tirada do que a fonte guardou. */
    private function motivo(Tarefa $t): ?string
    {
        $e = (array) $t->explicacao;

        return match ($t->acao_tipo) {
            OsAtrasadaFonte::ACAO => ($e['atraso'] ?? null) === 'vence hoje'
                ? 'Vence hoje'
                : sprintf('Atrasada há %d %s', (int) ($e['dias_atraso'] ?? 0), (int) ($e['dias_atraso'] ?? 0) === 1 ? 'dia' : 'dias')
                    .(! empty($e['etapa']) ? ', parada em '.$e['etapa'] : ''),
            OrcamentoParadoFonte::ACAO => sprintf('Sem resposta do cliente há %d dias', (int) ($e['dias_parado'] ?? 0))
                .self::validadePerto($e['expira_em_dias'] ?? null),
            default => null,
        };
    }

    /** Validade do orçamento a até 2 dias entra no motivo; mais longe, não ajuda o vendedor. */
    private static function validadePerto(mixed $dias): string
    {
        if ($dias === null || (int) $dias > 2 || (int) $dias < 0) {
            return '';
        }

        return match ((int) $dias) {
            0       => ', a validade acaba hoje',
            1       => ', a validade acaba amanhã',
            default => ', a validade acaba em 2 dias',
        };
    }
}
