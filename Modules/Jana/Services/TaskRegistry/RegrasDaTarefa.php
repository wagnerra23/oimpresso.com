<?php

declare(strict_types=1);

namespace Modules\Jana\Services\TaskRegistry;

use App\Support\Desenvolvimento\RecursosDoDesenvolvimento as Recursos;
use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Jana\Entities\Mcp\McpTask;
use RuntimeException;

/**
 * As regras de trabalho que a equipe liga em Ajustes, cobradas no único ponto por onde a tarefa
 * muda: a tela, o quadro, o Claude e o GitHub passam todos por {@see TaskCrudService}.
 *
 * Cada recusa é uma frase que a pessoa lê e resolve.
 */
final class RegrasDaTarefa
{
    /** Cartão, chave de serviço, "senha: xyz", token. Prefere errar para menos: o texto comum passa. */
    private const SEGREDOS = [
        '/-----BEGIN [A-Z ]*PRIVATE KEY-----/',
        '/\b(?:sk|pk|rk)[-_](?:live|test|ant|proj)[-_A-Za-z0-9]{12,}/',
        '/\bgh[pousr]_[A-Za-z0-9]{30,}\b/',
        '/\bAKIA[0-9A-Z]{16}\b/',
        '/\beyJ[A-Za-z0-9_-]{10,}\.eyJ[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]{10,}/',
        '/\b(?:senha|password|passwd|secret|api[_ -]?key|token)\s*(?:é|eh|:|=)\s*["\']?(?=\S*\d)[^\s"\',;]{6,}/iu',
    ];

    public function __construct(private readonly PessoaDaTarefa $pessoas) {}

    public function conferirTexto(?string ...$textos): void
    {
        if (! Recursos::ligado('senha_recusada')) {
            return;
        }
        foreach (array_filter($textos) as $texto) {
            if (self::temSegredo($texto)) {
                throw new RuntimeException('Parece ter uma senha, chave ou cartão no texto. Tire e guarde no cofre de senhas.');
            }
        }
    }

    public static function temSegredo(string $texto): bool
    {
        foreach (self::SEGREDOS as $padrao) {
            if (preg_match($padrao, $texto) === 1) {
                return true;
            }
        }
        preg_match_all('/(?<!\d)\d(?:[ -]?\d){12,18}(?!\d)/', $texto, $numeros);

        return array_filter($numeros[0], static fn (string $n): bool => self::luhn(preg_replace('/\D/', '', $n))) !== [];
    }

    /** @param  array<string, mixed>  $campos  o pedido inteiro, que pode trazer a prova junto */
    public function conferirSituacao(McpTask $tarefa, string $nova, array $campos, string $autor): void
    {
        if ($nova === 'doing') {
            // Voltou para as mãos de quem faz: a conferência e as aprovações antigas não valem mais.
            if ($this->extras($tarefa->task_id) !== null) {
                DB::table('mcp_task_extras')->where('task_id', $tarefa->task_id)->update(['conferida_por' => null, 'conferida_em' => null]);
                DB::table('mcp_task_aprovacoes')->where('task_id', $tarefa->task_id)->delete();
            }
            $this->limite($campos['owner'] ?? $tarefa->owner, $tarefa);
        }
        if ($nova !== 'done') {
            return;
        }
        if (Recursos::ligado('subtarefas_primeiro')) {
            $abertas = McpTask::where('parent_task_id', $tarefa->id)->whereNotIn('status', McpTask::CLOSED_STATUSES)->count();
            if ($abertas > 0) {
                throw new RuntimeException($abertas === 1
                    ? 'Falta 1 subtarefa para terminar esta tarefa.'
                    : "Faltam {$abertas} subtarefas para terminar esta tarefa.");
            }
        }
        $extras = $this->extras($tarefa->task_id);
        if (Recursos::ligado('conferencia')) {
            if (empty($extras?->como_testado) && empty($campos['acceptance_ref']) && empty($tarefa->acceptance_ref)) {
                throw new RuntimeException('Escreva como foi testado antes de terminar.');
            }
            if (! $this->outraPessoaConferiu($tarefa, $extras, $autor)) {
                throw new RuntimeException('Outra pessoa precisa conferir antes de terminar.');
            }
        }
        if (Recursos::ligado('duas_aprovacoes') && $extras?->sensivel) {
            $falta = 2 - DB::table('mcp_task_aprovacoes')->where('task_id', $tarefa->task_id)->count();
            if ($falta > 0) {
                throw new RuntimeException($falta === 1 ? 'Mudança sensível: falta 1 aprovação.' : "Mudança sensível: faltam {$falta} aprovações.");
            }
        }
    }

    /** O código que chegou pronto para em conferência quando a regra pede outra pessoa. */
    public static function situacaoDoCodigoPronto(): string
    {
        return Recursos::ligado('conferencia') ? 'review' : 'done';
    }

    /** Quem está fazendo não confere a própria tarefa; o dono da plataforma pode. */
    private function outraPessoaConferiu(McpTask $tarefa, ?object $extras, string $autor): bool
    {
        $quemFaz = $this->pessoas->id((string) $tarefa->owner);
        $quem = $extras?->conferida_por ?? $this->pessoas->id($autor);

        return $quem !== null && ((int) $quem !== $quemFaz || (bool) User::find($quem)?->can('superadmin'));
    }

    private function limite(?string $dono, McpTask $tarefa): void
    {
        if (! $dono || ! Recursos::ligado('limite_andamento')) {
            return;
        }
        $limite = Recursos::ajuste('limite_por_pessoa');
        $agora = McpTask::where('owner', $dono)->where('status', 'doing')->where('id', '!=', $tarefa->id)->lockForUpdate()->count();
        if ($limite > 0 && $agora >= $limite) {
            throw new RuntimeException("{$dono} já está com {$agora} tarefas em andamento, e o limite é {$limite}. Termine uma antes de começar outra.");
        }
    }

    private function extras(string $tarefa): ?object
    {
        return Schema::hasTable('mcp_task_extras') ? DB::table('mcp_task_extras')->where('task_id', $tarefa)->first() : null;
    }

    private static function luhn(string $n): bool
    {
        $soma = 0;
        foreach (str_split(strrev($n)) as $i => $d) {
            $v = (int) $d * ($i % 2 ? 2 : 1);
            $soma += $v > 9 ? $v - 9 : $v;
        }

        return $soma % 10 === 0 && count(array_unique(str_split($n))) > 1;
    }
}
