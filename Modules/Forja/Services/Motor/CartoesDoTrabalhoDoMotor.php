<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

use App\Contracts\Motor\CartoesDoTrabalho;
use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Fontes\CompraAtrasadaFonte;
use Modules\Forja\Services\Motor\Fontes\EstoqueMinimoFonte;
use Modules\Forja\Services\Motor\Fontes\OrcamentoParadoFonte;
use Modules\Forja\Services\Motor\Fontes\OsAtrasadaFonte;

/**
 * Os cartões abertos do gerente sobre um trabalho, para a tela dele: a venda (ou orçamento) e as OS do
 * PCP que nasceram dela, na gaveta da venda (US-SELL-083 · UC-MOTOR-280..283); a OS na ficha da
 * Produção; o orçamento da gráfica e as OS dele (onda D · UC-MOTOR-300..310). Só leitura: a tela pede o
 * cartão completo ao motor (`MotorController::cartoesDoTrabalho`) e decide pelo POST de sempre.
 *
 * Como o cartão diz de que trabalho fala: pela coluna `chave` da tarefa, que as fontes gravam
 * sempre do mesmo jeito e é a mesma que o ciclo usa para não repetir cartão aberto:
 *  - venda/orçamento: `orcamento_venda:<transaction_id>` (`OrcamentoParadoFonte`, origem `venda`),
 *    com `explicacao.orcamento_id` = id;
 *  - orçamento da gráfica (origem `orcamento_grafica`): `orcamento:<id>`, com `explicacao.origem` =
 *    `grafica` (outra tabela, outra sequência: nunca casa com a venda de mesmo número);
 *  - OS do PCP: `op:<id>` (`OsAtrasadaFonte::chave('pcp_ordem', id)`), com `explicacao.os_tipo` =
 *    `pcp_ordem` e `explicacao.os_id` = id;
 *  - OS da gráfica (origem `os_grafica`): `os:<id>`, com `explicacao.os_tipo` = `comvis_os`;
 *  - pedido de compra atrasado (origem `pedido_compra`, onda E parte 3): `pedido_compra:<id>`
 *    (`CompraAtrasadaFonte`), com `explicacao.origem` = `pedido_compra` e `explicacao.pedido_id` = id;
 *  - estoque mínimo (origem `estoque_minimo`): a chave `empresa` com a ação `repor_estoque`
 *    (`EstoqueMinimoFonte`, um cartão por empresa); o id pedido tem de ser a própria empresa.
 * A chave corta no banco; a `explicacao` confere de novo antes de mostrar.
 *
 * Aberto = proposta esperando o dono, ou aprovada que ainda não foi executada (decidida há até
 * {@see self::DIAS_APROVADA} dias). Grupo de controle nunca aparece, como na tela do motor.
 *
 * Quem vê: o dono (papel `Admin#<empresa>` ou superadmin) vê todos; quem responde por uma área
 * (ADR 0506, {@see ResponsaveisDoMotor}) vê só os cartões da área dele. Tier 0 (ADR 0093): `businessId` vem de quem chama e entra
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
        CompraAtrasadaFonte::ACAO  => 'Cobrar o fornecedor da entrega',
        EstoqueMinimoFonte::ACAO   => 'Fazer o rascunho de compra dos itens que faltam',
    ];

    public function cartoes(int $businessId, Authenticatable $user, string $origem, int $id): array
    {
        if ($businessId <= 0 || $id <= 0 || ! in_array($origem, self::ORIGENS, true) || ! $this->veOMotor($businessId, $user)) {
            return [];
        }
        // O estoque mínimo é um trabalho só por empresa: o id é a própria empresa da sessão.
        if ($origem === 'estoque_minimo' && $id !== $businessId) {
            return [];
        }

        $chave = match ($origem) {
            'op'                => OsAtrasadaFonte::chave('pcp_ordem', $id),
            'os_grafica'        => OsAtrasadaFonte::chave('comvis_os', $id),
            'orcamento_grafica' => 'orcamento:'.$id,
            'pedido_compra'     => 'pedido_compra:'.$id,
            'estoque_minimo'    => 'empresa',
            default             => 'orcamento_venda:'.$id,
        };

        $tarefas = Tarefa::query()
            ->where('business_id', $businessId)
            ->where('grupo', Tarefa::GRUPO_TRATADO)
            ->where('chave', $chave)
            ->when($origem === 'pedido_compra', static fn ($q) => $q->where('acao_tipo', CompraAtrasadaFonte::ACAO))
            ->when($origem === 'estoque_minimo', static fn ($q) => $q->where('acao_tipo', EstoqueMinimoFonte::ACAO))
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
            ->filter(fn (Tarefa $t): bool => (int) $t->business_id === $businessId && $this->eDoTrabalho($t, $origem, $id)
                && app(ResponsaveisDoMotor::class)->podeDecidir($businessId, $user, $t))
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

    /** O dono, ou quem responde por alguma área (ADR 0506). O cartão de cada um é filtrado depois. */
    private function veOMotor(int $businessId, Authenticatable $user): bool
    {
        return app(ResponsaveisDoMotor::class)->veCartoes($businessId, $user);
    }

    /** A chave já casou; a explicação confirma que o cartão é deste trabalho. */
    private function eDoTrabalho(Tarefa $t, string $origem, int $id): bool
    {
        $e = (array) $t->explicacao;

        return match ($origem) {
            'op'                => ($e['os_tipo'] ?? null) === 'pcp_ordem' && (int) ($e['os_id'] ?? 0) === $id,
            'os_grafica'        => ($e['os_tipo'] ?? null) === 'comvis_os' && (int) ($e['os_id'] ?? 0) === $id,
            'orcamento_grafica' => ($e['origem'] ?? null) === 'grafica' && (int) ($e['orcamento_id'] ?? 0) === $id,
            'pedido_compra'     => $t->acao_tipo === CompraAtrasadaFonte::ACAO
                && ($e['origem'] ?? null) === 'pedido_compra' && (int) ($e['pedido_id'] ?? 0) === $id,
            'estoque_minimo'    => $t->acao_tipo === EstoqueMinimoFonte::ACAO && (int) $t->business_id === $id,
            default             => ($e['origem'] ?? null) === 'venda' && (int) ($e['orcamento_id'] ?? 0) === $id,
        };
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
            CompraAtrasadaFonte::ACAO => self::motivoDoPedido($e),
            EstoqueMinimoFonte::ACAO  => self::motivoDoEstoque($e),
            default => null,
        };
    }

    /**
     * "Atrasado há 3 dias, prometido para 10/12, 2 itens por entregar" — o que o comprador precisa para
     * ligar ao fornecedor. Valor em reais fica no cartão do motor, não no motivo curto.
     *
     * @param  array<string, mixed>  $e
     */
    private static function motivoDoPedido(array $e): string
    {
        $dias = (int) ($e['dias_atraso'] ?? 0);
        $itens = (int) ($e['itens_total'] ?? 0);
        $prometido = (string) ($e['prometido_para'] ?? '');
        $data = preg_match('/^\d{4}-\d{2}-\d{2}$/', $prometido) === 1
            ? ', prometido para '.substr($prometido, 8, 2).'/'.substr($prometido, 5, 2)
            : '';

        return sprintf('Atrasado há %d %s', $dias, $dias === 1 ? 'dia' : 'dias').$data
            .($itens > 0 ? sprintf(', %d %s por entregar', $itens, $itens === 1 ? 'item' : 'itens') : '');
    }

    /**
     * "5 itens abaixo do mínimo, 2 zerados".
     *
     * @param  array<string, mixed>  $e
     */
    private static function motivoDoEstoque(array $e): string
    {
        $n = (int) ($e['abaixo_total'] ?? $e['listados'] ?? 0);
        $zerados = (int) ($e['zerados'] ?? 0);

        return sprintf('%d %s abaixo do mínimo', $n, $n === 1 ? 'item' : 'itens')
            .($zerados > 0 ? sprintf(', %d %s', $zerados, $zerados === 1 ? 'zerado' : 'zerados') : '');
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
