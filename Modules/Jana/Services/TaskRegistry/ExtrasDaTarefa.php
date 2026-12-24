<?php

declare(strict_types=1);

namespace Modules\Jana\Services\TaskRegistry;

use App\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Jana\Entities\Mcp\McpTask;
use Modules\Jana\Entities\Mcp\McpTaskEvent;

/**
 * O que a tarefa guarda além de `mcp_tasks`: como foi testada, quem conferiu, o prazo dito ao
 * cliente, gravidade, resultado. Toda mudança entra no histórico da tarefa.
 */
final class ExtrasDaTarefa
{
    /** Campos que a tela muda, com o nome que aparece no histórico. */
    public const CAMPOS = [
        'como_testado' => 'Como foi testado', 'prazo_cliente' => 'Prazo ao cliente', 'gravidade' => 'Gravidade',
        'impacto' => 'Quanto ajuda', 'manutencao' => 'Manutenção', 'sensivel' => 'Mudança sensível',
        'titulo_publico' => 'Nome no plano do cliente', 'resultado_esperado' => 'Resultado esperado',
        'resultado_obtido' => 'Resultado obtido', 'externo_id' => 'Número de origem',
    ];

    public function __construct(private readonly RegrasDaTarefa $regras) {}

    /** @return array<string, mixed> */
    public function de(string $tarefa): array
    {
        return $this->varias([$tarefa])[$tarefa] ?? [];
    }

    /**
     * @param  list<string>  $tarefas
     * @return array<string, array<string, mixed>>
     */
    public function varias(array $tarefas): array
    {
        return DB::table('mcp_task_extras')->whereIn('task_id', $tarefas)->get()
            ->mapWithKeys(fn (object $l): array => [$l->task_id => (array) $l])->all();
    }

    /** @param  array<string, mixed>  $campos */
    public function gravar(string $tarefa, array $campos, User $quem): void
    {
        if ($fora = array_diff_key($campos, self::CAMPOS)) {
            throw new InvalidArgumentException('Campo desconhecido: ' . implode(', ', array_keys($fora)));
        }
        $this->regras->conferirTexto(...array_values(array_map(
            static fn ($v): ?string => is_string($v) ? $v : null, $campos
        )));
        DB::transaction(function () use ($tarefa, $campos, $quem): void {
            McpTask::where('task_id', $tarefa)->lockForUpdate()->firstOrFail();
            $antes = $this->de($tarefa);
            if (array_key_exists('sensivel', $campos) && ! $campos['sensivel'] && ! empty($antes['sensivel'])) {
                $this->regras->conferirDesmarcar($tarefa);
            }
            foreach ($campos as $campo => $novo) {
                $novo = is_bool($novo) ? (int) $novo : ($novo === '' ? null : $novo);
                if ((string) ($antes[$campo] ?? '') === (string) $novo) {
                    unset($campos[$campo]);

                    continue;
                }
                $campos[$campo] = $novo;
                McpTaskEvent::log(
                    taskId: $tarefa, eventType: 'field_updated', author: PessoaDaTarefa::nome($quem),
                    from: self::curto($antes[$campo] ?? null), to: self::curto($novo), note: self::CAMPOS[$campo],
                    textoAntes: isset($antes[$campo]) ? (string) $antes[$campo] : null,
                );
            }
            if (array_key_exists('resultado_obtido', $campos)) {
                $campos['resultado_em'] = $campos['resultado_obtido'] === null ? null : now();
            }
            if ($campos !== []) {
                $this->escrever($tarefa, $campos);
            }
        });
    }

    /** A conferência fica no nome de quem conferiu, e reabrir a tarefa a apaga. */
    public function conferida(string $tarefa, User $quem): void
    {
        $this->escrever($tarefa, ['conferida_por' => $quem->id, 'conferida_em' => now(), 'devolvida_motivo' => null]);
    }

    public function devolvida(string $tarefa, string $motivo): void
    {
        $this->escrever($tarefa, ['conferida_por' => null, 'conferida_em' => null, 'devolvida_motivo' => mb_substr($motivo, 0, 500)]);
        DB::table('mcp_task_aprovacoes')->where('task_id', $tarefa)->delete();
    }

    /** @param  array<string, mixed>  $campos */
    private function escrever(string $tarefa, array $campos): void
    {
        DB::table('mcp_task_extras')->insertOrIgnore(['task_id' => $tarefa, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('mcp_task_extras')->where('task_id', $tarefa)->update($campos + ['updated_at' => now()]);
    }

    private static function curto(mixed $valor): ?string
    {
        return $valor === null ? null : mb_substr((string) $valor, 0, 250);
    }
}
