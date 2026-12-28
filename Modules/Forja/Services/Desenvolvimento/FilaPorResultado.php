<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Desenvolvimento;

use App\Contracts\Tarefas\PedidosDoCliente;
use App\Support\Desenvolvimento\RecursosDoDesenvolvimento as Recursos;
use App\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Jana\Entities\Mcp\McpTask;
use Modules\Jana\Services\TaskRegistry\ExtrasDaTarefa;

/**
 * O que fazer primeiro: quantos clientes ganham e quanto dói, pelo trabalho que dá. A conta de cada
 * tarefa aparece ao lado dela, parcela por parcela, para o dono discordar de um número e não de um
 * palpite.
 *
 * O defeito que impede o cliente de trabalhar vem antes de tudo, sem conta.
 */
final class FilaPorResultado
{
    /** Horas até aqui => quanto os pontos valem. */
    private const TRABALHO = [2 => 1.0, 8 => 0.8, 24 => 0.6, 80 => 0.4];

    public function __construct(private readonly PedidosDoCliente $pedidos, private readonly ExtrasDaTarefa $extras, private readonly Medidas $medidas) {}

    /**
     * @param  Collection<int, McpTask>  $tarefas
     * @return Collection<int, covariant array{id: string, pontos: float, na_frente: bool, clientes: int, conta: list<array{nome: string, pontos: float}>, divide: string}>
     */
    public function ordenar(Collection $tarefas, ?User $quemVe = null): Collection
    {
        $ids = $tarefas->pluck('task_id')->all();
        $pedidos = $this->pedidos->porTarefa($ids);
        $extras = $this->extras->varias($ids);
        $apoios = DB::table('forja_dev_apoios')->whereIn('task_id', $ids)->get(['task_id', 'business_id'])->groupBy('task_id');
        $valores = Recursos::ajuste('peso_contrato') > 0 ? DB::table('forja_dev_contratos')->pluck('valor_mes', 'business_id')->map(floatval(...)) : collect();
        $maior = (float) ($valores->max() ?: 0);

        return $tarefas->map(function (McpTask $t) use ($pedidos, $extras, $apoios, $valores, $maior, $quemVe): array {
            $p = $pedidos[$t->task_id] ?? ['empresas' => [], 'gravidade' => 0];
            $x = $extras[$t->task_id] ?? [];
            $empresas = array_values(array_unique([...$p['empresas'], ...$apoios->get($t->task_id, collect())->pluck('business_id')->map(intval(...))->all()]));
            $gravidade = (int) ($x['gravidade'] ?? $p['gravidade']);

            $conta = [
                ['nome' => count($empresas) === 1 ? '1 cliente espera' : count($empresas) . ' clientes esperam', 'pontos' => 10.0 * min(count($empresas), 6)],
                ['nome' => 'Gravidade ' . $gravidade, 'pontos' => 10.0 * $gravidade],
                ['nome' => 'Quanto ajuda', 'pontos' => 8.0 * (int) ($x['impacto'] ?? 0)],
                ['nome' => 'Prioridade escolhida', 'pontos' => ['p0' => 30.0, 'p1' => 15.0, 'p2' => 5.0][$t->priority] ?? 0.0],
            ];
            if ($maior > 0) {
                // Só o dono vê que o valor do contrato entrou na conta; os outros veem o total.
                $peso = round(Recursos::ajuste('peso_contrato') * $valores->only($empresas)->sum() / $maior, 1);
                $conta[] = ['nome' => $quemVe?->can('superadmin') ? 'Valor do contrato' : 'Outros', 'pontos' => $peso];
            }
            $conta = array_values(array_filter($conta, static fn (array $c): bool => $c['pontos'] > 0));

            $horas = $t->estimate_h === null ? null : (float) $t->estimate_h;
            [$fator, $divide] = $this->trabalho($horas);

            return [
                'id'        => $t->task_id,
                'pontos'    => round(array_sum(array_column($conta, 'pontos')) * $fator, 1),
                'na_frente' => $t->type === 'bug' && $gravidade >= 4,
                'clientes'  => count($empresas),
                'conta'     => $conta,
                'divide'    => $divide,
            ];
        })->sort(fn (array $a, array $b): int => [$b['na_frente'], $b['pontos'], $a['id']] <=> [$a['na_frente'], $a['pontos'], $b['id']])->values();
    }

    /**
     * A fila do que está aberto, com quem faz e quando deve sair.
     *
     * @return array{fila: list<array<string, mixed>>, previsao: array{por_semana: float, datas: array<string, array{cedo: string, tarde: string}>}}
     */
    public function daEquipe(User $quemVe, ?int $equipe = null): array
    {
        $tarefas = McpTask::whereIn('status', ['todo', 'backlog', 'doing', 'review', 'blocked', McpTask::AWAITING_HUMAN])
            // Equipe sem projeto tem fila vazia, não a de todo mundo.
            ->when($equipe !== null, fn ($q) => $q->whereIn('project_id', PessoasDaEquipe::projetosDe($equipe) ?? []))->orderBy('id')->limit(3000)->get();
        $porId = $tarefas->keyBy('task_id');
        $ordem = $this->ordenar($tarefas, $quemVe)->take(200);

        return [
            'fila' => array_values($ordem->map(fn (array $f): array => $f + ['titulo' => $porId[$f['id']]->title, 'situacao' => $porId[$f['id']]->status, 'quem' => $porId[$f['id']]->owner])->all()),
            'previsao' => $this->medidas->previsao(array_values($ordem->pluck('id')->all()), $equipe),
        ];
    }

    /** @return array{0: float, 1: string} */
    private function trabalho(?float $horas): array
    {
        if ($horas === null) {
            return [0.7, 'sem horas previstas, vale 70%'];
        }
        foreach (self::TRABALHO as $ate => $fator) {
            if ($horas <= $ate) {
                return [$fator, "até {$ate} h de trabalho, vale " . (int) ($fator * 100) . '%'];
            }
        }

        return [0.25, 'mais de 80 h de trabalho, vale 25%'];
    }
}
