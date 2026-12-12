<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Acoes\ChaveDeEnvio;
use Modules\Forja\Services\Motor\Acoes\ExecutorDeAcoes;

/**
 * Em que pé está uma tarefa já decidida, em palavras simples, com o próximo passo.
 *
 * - Mandada e o cliente ainda não pagou: "Esperando o cliente".
 * - Mandada e entrou pagamento de um título da mensagem depois do envio: "Resolvido: entrou R$ X"
 *   (baixas em `fin_titulo_baixas` da própria empresa, sem estorno, a partir do dia do envio).
 * - Não saiu por horário, 48 h, opt-out, envio desligado ou mensagem que mudou: "Parado", com o
 *   motivo.
 * Lido na hora de abrir a tela; nada é gravado aqui.
 */
class EstadoDoCartao
{
    public function __construct(
        private readonly ExecutorDeAcoes $executor,
        private readonly ChaveDeEnvio $chave,
    ) {}

    /**
     * @param  iterable<Tarefa>  $tarefas  da mesma empresa
     * @return array<int, array{chave: string, rotulo: string, detalhe: ?string, proximo: ?string, valor: ?float}>
     */
    public function estados(int $businessId, iterable $tarefas): array
    {
        $lista = [];
        foreach ($tarefas as $t) {
            if ((int) $t->business_id === $businessId) {
                $lista[] = $t;
            }
        }
        $pagos = $this->recebidoDepoisDoEnvio($businessId, $lista);
        $envioLigado = $this->chave->ligado($businessId);

        $saida = [];
        foreach ($lista as $t) {
            $saida[(int) $t->id] = $this->estado($t, $envioLigado, $pagos[(int) $t->id] ?? 0.0);
        }

        return $saida;
    }

    /** @return array{chave: string, rotulo: string, detalhe: ?string, proximo: ?string, valor: ?float} */
    private function estado(Tarefa $t, bool $envioLigado, float $pago): array
    {
        $e = fn (string $chave, string $rotulo, ?string $detalhe = null, ?string $proximo = null, ?float $valor = null): array => compact('chave', 'rotulo', 'detalhe', 'proximo', 'valor');
        $explicacao = (array) $t->explicacao;

        if ($t->status === Tarefa::PARQUEADA) {
            return $e('parqueada', 'Parqueada', null, 'Volta a aparecer daqui a uma semana se ainda fizer sentido.');
        }
        if ($t->status === Tarefa::RECUSADA) {
            $ate = $explicacao['recusa']['silencia_ate'] ?? null;

            return $e('recusada', 'Recusada', $t->motivo, $ate !== null
                ? 'Este cliente fica sem esta ação até '.CarbonImmutable::parse((string) $ate)->format('d/m/Y').'.'
                : 'O motivo fica guardado para o motor aprender.');
        }
        if ($t->status !== Tarefa::APROVADA) {
            return $e((string) $t->status, ucfirst((string) $t->status));
        }

        $exec = ExecutorDeAcoes::json($t->getAttribute('execucao'));
        $status = (string) ($exec['status'] ?? '');
        $motivo = isset($exec['motivo']) ? (string) $exec['motivo'] : null;
        $acao = $this->executor->acao((string) $t->acao_tipo);
        $aoCliente = $acao !== null && $acao->chegaAoCliente();
        $porRegra = isset($explicacao['aprovada_por_regra']) ? ' Aprovada pela sua regra de envio.' : '';

        if ($t->getAttribute('executada_em') === null) {
            if ($status === 'aguardando_horario') {
                return $e('parado', 'Parado', 'Fora do horário comercial.', 'Sai sozinha no próximo horário comercial (seg a sex, 8h às 18h).');
            }
            if ($acao === null) {
                return $e('feito', 'Aprovada', null, 'É com você: esta ação não manda nada sozinha.');
            }
            if (! $aoCliente) {
                return $e('na_fila', 'Aprovada', null, 'O rascunho é criado na próxima rodada (a cada 15 minutos).');
            }
            if (! $envioLigado) {
                return $e('parado', 'Parado', 'O envio ao cliente está desligado na sua empresa.', 'Ligue o envio ao cliente no topo da tela para a mensagem sair. Enquanto isso, nada vai para o cliente.');
            }
            if (! $this->chave->acaoNaLista((string) $t->acao_tipo)) {
                return $e('parado', 'Parado', 'Esta ação ainda não manda mensagem ao cliente.', 'Nada vai para o cliente. Faça o contato como sempre.');
            }

            return $e('na_fila', 'Aprovada, na fila', trim('A mensagem sai na próxima rodada (a cada 15 minutos, em horário comercial).'.$porRegra), null);
        }

        return match ($status) {
            'enviada' => $pago > 0
                ? $e('resolvido', 'Resolvido: entrou '.self::rs($pago), 'O cliente pagou depois da mensagem.'.$porRegra, 'Nada a fazer.', round($pago, 2))
                : $e('esperando', 'Esperando o cliente', 'Mensagem enviada'.self::quando($exec).'.'.$porRegra, 'Se entrar pagamento, o cartão mostra aqui. Se o cliente responder, a resposta é lida e vira tarefa se precisar de você.'),
            'rascunho_criado' => $e('feito', 'Feito', 'Rascunho de compra criado.', 'Confira o rascunho em Compras antes de mandar ao fornecedor.'),
            'bloqueada_limite' => $e('parado', 'Parado', $motivo ?? 'O cliente já recebeu mensagem do motor há pouco.', 'Nada saiu. O motor propõe de novo depois, se ainda fizer sentido.'),
            'dispensada', 'sem_destinatario' => $e('parado', 'Parado', $motivo ?? 'Não havia o que mandar.', 'Nada saiu.'),
            'preparada_sem_envio' => $e('parado', 'Parado', $motivo ?? 'O envio estava desligado.', 'Nada saiu. A mensagem ficou guardada na tarefa.'),
            ExecutorDeAcoes::AGUARDA_APROVACAO => $e('parado', 'Parado', $motivo ?? 'A mensagem mudou depois da aprovação.', 'Nada saiu. O motor propõe de novo se ainda fizer sentido.'),
            'parada_regra_desligada' => $e('parado', 'Parado', $motivo, 'Nada saiu.'),
            'nao_enviada', 'sem_canal' => $e('parado', 'Parado', 'Não saiu: '.($motivo ?? 'falha no envio').'.', 'Faça o contato como sempre.'),
            default => $e('feito', 'Feito', $motivo, null),
        };
    }

    /**
     * Quanto entrou de pagamento nos títulos de cada mensagem enviada, do dia do envio em diante.
     *
     * @param  list<Tarefa>  $tarefas
     * @return array<int, float> tarefa_id => R$
     */
    private function recebidoDepoisDoEnvio(int $businessId, array $tarefas): array
    {
        $porTitulo = [];
        foreach ($tarefas as $t) {
            if ($t->status !== Tarefa::APROVADA || $t->getAttribute('executada_em') === null) {
                continue;
            }
            if ((ExecutorDeAcoes::json($t->getAttribute('execucao'))['status'] ?? null) !== 'enviada') {
                continue;
            }
            $desde = CarbonImmutable::parse((string) $t->getAttribute('executada_em'))->toDateString();
            foreach ((array) (ExecutorDeAcoes::json($t->getAttribute('preparado'))['campos']['titulos'] ?? []) as $x) {
                $id = (int) ($x['id'] ?? 0);
                if ($id > 0) {
                    $porTitulo[$id][] = ['tarefa' => (int) $t->id, 'desde' => $desde, 'valor' => (float) ($x['valor_aberto'] ?? 0)];
                }
            }
        }
        if ($porTitulo === [] || ! Schema::hasTable('fin_titulo_baixas')) {
            return [];
        }

        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito abaixo
        $q = DB::table('fin_titulo_baixas as b')
            ->where('b.business_id', $businessId)
            ->whereIn('b.titulo_id', array_keys($porTitulo));
        if (Schema::hasColumn('fin_titulo_baixas', 'estorno_de_id')) {
            $q->leftJoin('fin_titulo_baixas as e', static function (JoinClause $j): void {
                $j->on('e.estorno_de_id', '=', 'b.id')->on('e.business_id', '=', 'b.business_id');
            })
                ->whereNull('b.estorno_de_id')
                ->whereNull('e.id');
        }
        $baixas = $q->get(['b.titulo_id', 'b.valor_baixa', 'b.data_baixa']);

        $saida = [];
        foreach ($porTitulo as $tituloId => $usos) {
            foreach ($usos as $u) {
                $soma = 0.0;
                foreach ($baixas as $b) {
                    if ((int) $b->titulo_id === $tituloId && CarbonImmutable::parse((string) $b->data_baixa)->toDateString() >= $u['desde']) {
                        $soma += (float) $b->valor_baixa;
                    }
                }
                $entrou = $u['valor'] > 0 ? min($u['valor'], $soma) : $soma;
                if ($entrou > 0) {
                    $saida[$u['tarefa']] = round(($saida[$u['tarefa']] ?? 0.0) + $entrou, 2);
                }
            }
        }

        return $saida;
    }

    /** @param  array<string, mixed>  $exec */
    private static function quando(array $exec): string
    {
        $em = (string) ($exec['em'] ?? '');

        return $em !== '' ? ' em '.CarbonImmutable::parse($em)->setTimezone('America/Sao_Paulo')->format('d/m \à\s H\hi') : '';
    }

    private static function rs(float $v): string
    {
        return 'R$ '.number_format($v, 2, ',', '.');
    }
}
