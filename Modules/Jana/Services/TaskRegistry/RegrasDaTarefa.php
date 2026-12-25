<?php

declare(strict_types=1);

namespace Modules\Jana\Services\TaskRegistry;

use App\Contracts\Tarefas\PapeisDaEquipe;
use App\Support\Desenvolvimento\RecursosDoDesenvolvimento as Recursos;
use App\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Jana\Entities\Mcp\McpTask;
use Modules\Jana\Entities\Mcp\McpTaskEvent;
use RuntimeException;

/**
 * As regras de trabalho que a equipe liga em Ajustes, cobradas no único ponto por onde a tarefa
 * muda: a tela, o quadro, o Claude e o GitHub passam todos por {@see TaskCrudService}.
 *
 * Cada recusa é uma frase que a pessoa lê e resolve.
 */
final class RegrasDaTarefa
{
    /** O que não é segredo depois de "senha=": exemplo, variável, vazio. */
    private const NAO_E_VALOR = '(?!["\']?(?:null|true|false|env\b|x{3,}|\*{3,}|\.{3}|[$<{(%\[]))';

    /**
     * Cartão, chave de serviço, "senha: xyz", token. O que vem depois da palavra "senha" só conta quando
     * tem número, sinal ou parece gerado: "senha: incorreta" é texto comum.
     */
    private const SEGREDOS = [
        '/-----BEGIN [A-Z ]*PRIVATE KEY-----/',
        '/\b(?:sk|pk|rk)[-_](?:live|test|ant|proj)[-_A-Za-z0-9]{12,}/',
        '/\bgh[pousr]_[A-Za-z0-9]{30,}\b/',
        '/\b(?:AKIA|ASIA)[0-9A-Z]{16}\b/',
        '#(?<![\w/+=.-])(?=[A-Za-z0-9/+]*[/+])(?=[A-Za-z0-9/+]*\d)(?=[A-Za-z0-9/+]*[A-Z])(?=[A-Za-z0-9/+]*[a-z])(?!(?:[^/\s]*/){4})[A-Za-z0-9/+]{40}(?![\w/+=.-])#',
        '/\bAIza[0-9A-Za-z_-]{30,}/', '/\bGOCSPX-[0-9A-Za-z_-]{20,}/', '/\bya29\.[0-9A-Za-z_-]{20,}/',
        '/\bxox[a-z]-[0-9A-Za-z-]{10,}/', '#hooks\.slack\.com/services/[A-Z0-9]+/[A-Z0-9]+/\w+#',
        '/\bglpat-[0-9A-Za-z_-]{16,}/', '/\bgithub_pat_\w{20,}/', '/\bnpm_[0-9A-Za-z]{30,}/', '/\bSG\.[\w-]{16,}\.[\w-]{16,}/',
        '/\bAPP_USR-[\w-]{20,}/', '/\bEAA[0-9A-Za-z]{40,}/', '/\bmcp_[0-9a-f]{24,}\b/', '#\bbase64:[A-Za-z0-9+/]{40,}={0,2}#',
        '#\bBearer\s+(?=[\w.~+/=-]*\d)[\w.~+/=-]{20,}#i',
        '#\b[a-z][a-z0-9+.-]*://[^\s:/@]+:' . self::NAO_E_VALOR . '[^\s@/]{3,}@#i',
        '/\b\w*(?:PASSWORD|PASSWD|SENHA|SECRET|TOKEN|API_?KEY|ACCESS_KEY|PRIVATE_KEY)\w*=' . self::NAO_E_VALOR . '["\']?[^\s"\']{4,}/',
        '/\b(?i:senha|password|passwd)\b(?:[ \t]+[^\s:=]+){0,4}?[ \t]*(?:[:=]|\b(?:é|eh)\b)\s*' . self::NAO_E_VALOR . '["\']?(?=[^\s"\',;]*(?:\d|[!@#$%&*]|[a-z][A-Z]))[^\s"\',;]{6,}/u',
        '/\b(?i:senha|password|passwd)[ \t]+["\']?(?=[\w!@#$%&*]*\d)(?=[\w!@#$%&*]*[A-Za-z])[\w!@#$%&*]{7,}/u',
        // Com outras palavras no meio e nenhum sinal: "senha do banco Xx00". Depois de "do", "no", "em" vem nome de programa.
        '/\b(?i:senha|password|passwd)(?:[ \t]+[^\s:=,;.]+){0,5}[ \t]+(?!(?i:d[eoa]s?|n[oa]s?|em|para|pr[oa]|com|pel[oa]|[oa]s?)[ \t])[^\s:=,;.]+[ \t]+["\']?(?=[\w!@#$%&*]*\d)(?=[\w!@#$%&*]*[A-Z])(?=[\w!@#$%&*]*[a-z])[\w!@#$%&*]{8,}/u',
        // Campo de configuração em qualquer caixa, com o nome entre aspas ou não.
        '/(?<![A-Za-z])(?:[\w-]*[_-])?(?:pass(?:word|wd)?|pwd|senha|secret|api_?key|access_?key|private_?key|token)["\']?[ \t]*[:=][ \t]*' . self::NAO_E_VALOR . '["\']?(?=[^\s"\',;&]*\d)(?=[^\s"\',;&]*[A-Za-z])[^\s"\',;&]{6,}/i',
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

    /** Quantos passos do sistema estão em curso: regra pronta, defeito que voltou, triagem do chamado. */
    private static int $doSistema = 0;

    /**
     * O que o sistema faz sozinho por causa do ato de alguém não cobra o papel nem o limite dessa pessoa:
     * quem termina a tarefa dispara a regra que muda a prioridade, mesmo sem decidir prioridade.
     *
     * @template T
     *
     * @param  Closure(): T  $passo
     * @return T
     */
    public static function comoSistema(Closure $passo): mixed
    {
        self::$doSistema++;
        try {
            return $passo();
        } finally {
            self::$doSistema--;
        }
    }

    /**
     * O papel de quem está logado, em qualquer tela e pelo Claude. Quem não é da equipe chega aqui só
     * por telas com permissão própria (a Caixa de chamados), que já decidiram se pode.
     *
     * @param  list<string>  $campos  os que mudam de verdade
     */
    public function conferirPapel(array $campos, ?string $situacaoAtual = null): void
    {
        $quem = auth()->user();
        if (self::$doSistema > 0 || ! $quem instanceof User || ! Recursos::ligado('papeis') || ! $quem->can('jana.mcp.usage.all')) {
            return;
        }
        $papeis = app(PapeisDaEquipe::class);
        if (! $papeis->pode($quem, 'fazer')) {
            throw new RuntimeException('Seu papel na equipe é só ver.');
        }
        $decide = array_intersect($campos, ['priority', 'due_date', 'cycle_id', 'epic_id']) !== []
            || ($situacaoAtual === McpTask::AWAITING_HUMAN && in_array('status', $campos, true));
        if ($decide && ! $papeis->pode($quem, 'decidir')) {
            throw new RuntimeException('Só quem decide pode fazer isso.');
        }
    }

    /** Passar uma tarefa que já está em andamento também conta no limite de quem recebe. */
    public function conferirQuemRecebe(McpTask $tarefa, ?string $novo): void
    {
        if ($tarefa->status === 'doing') {
            $this->limite($novo, $tarefa);
        }
    }

    /** O que muda no texto da tarefa derruba os sins dados ao texto antigo. */
    public function textoMudou(McpTask $tarefa, string $autor): void
    {
        if (! Schema::hasTable('mcp_task_aprovacoes') || DB::table('mcp_task_aprovacoes')->where('task_id', $tarefa->task_id)->delete() === 0) {
            return;
        }
        EventoDaTarefa::log(taskId: $tarefa->task_id, eventType: 'field_updated', author: $autor, note: 'A tarefa mudou depois de aprovada: as aprovações recomeçam');
    }

    /** Só as duas aprovações tiram a marca de sensível; senão uma pessoa sozinha desmarca e termina. */
    public function conferirDesmarcar(string $tarefa): void
    {
        if (Recursos::ligado('duas_aprovacoes') && DB::table('mcp_task_aprovacoes')->where('task_id', $tarefa)->count() < 2) {
            throw new RuntimeException('Mudança sensível: só dá para desmarcar com as duas aprovações.');
        }
    }

    /**
     * O que falta para o código juntado terminar a tarefa, ou nulo quando nada falta. O merge não passa
     * por cima de subtarefa aberta nem de aprovação.
     */
    public function faltaParaTerminar(McpTask $tarefa, string $autor): ?string
    {
        try {
            $this->conferirSituacao($tarefa, 'done', [], $autor);

            return null;
        } catch (RuntimeException $e) {
            return $e->getMessage();
        }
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

    /** Quem fez não confere a própria tarefa; o dono da plataforma pode. */
    private function outraPessoaConferiu(McpTask $tarefa, ?object $extras, string $autor): bool
    {
        $quem = $extras?->conferida_por ?? $this->pessoas->id($autor);
        if ($quem === null) {
            return false;
        }
        if (User::find($quem)?->can('superadmin')) {
            return true;
        }
        $fizeram = $this->quemFez($tarefa);
        if ($fizeram === []) {
            throw new RuntimeException('Diga quem fez a tarefa antes de conferir.');
        }

        return ! in_array((int) $quem, $fizeram, true);
    }

    /**
     * Quem fez, pelo histórico e não só pelo campo: tirar o próprio nome não apaga o trabalho. Conta quem
     * está ou esteve como responsável, quem começou, quem mandou conferir e quem escreveu o teste. A
     * volta da conferência (`review` → `doing`) é de quem conferiu, não de quem fez.
     *
     * @return list<int>
     */
    private function quemFez(McpTask $tarefa): array
    {
        $nomes = [$tarefa->owner];
        $atos = McpTaskEvent::where('task_id', $tarefa->task_id)->whereIn('event_type', ['assigned', 'status_changed', 'field_updated'])
            ->orderBy('id')->get(['event_type', 'from_value', 'to_value', 'author', 'note']);
        foreach ($atos as $a) {
            if ($a->event_type === 'assigned') {
                array_push($nomes, $a->from_value, $a->to_value);
            } elseif ($a->event_type === 'status_changed' && (($a->to_value === 'doing' && $a->from_value !== 'review') || ($a->to_value === 'review' && $a->from_value !== 'done'))) {
                $nomes[] = $a->author;
            } elseif ($a->note === ExtrasDaTarefa::CAMPOS['como_testado']) {
                $nomes[] = $a->author;
            }
        }

        return array_values(array_unique(array_filter(array_map(fn (?string $n): ?int => $this->pessoas->id($n), array_unique($nomes)))));
    }

    private function limite(?string $dono, McpTask $tarefa): void
    {
        if (! $dono || self::$doSistema > 0 || ! Recursos::ligado('limite_andamento')) {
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
