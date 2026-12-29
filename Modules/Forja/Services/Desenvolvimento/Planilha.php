<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Desenvolvimento;

use App\User;
use Carbon\CarbonImmutable;
use DomainException;
use Generator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Jana\Entities\Mcp\McpTask;
use Modules\Jana\Entities\Mcp\McpTaskEvent;
use Modules\Jana\Services\TaskRegistry\ExtrasDaTarefa;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Levar as tarefas e as horas para planilha, e trazer tarefas de outro sistema sem repetir. */
final class Planilha
{
    private const MAX_LINHAS = 5000;

    /** Nomes que os outros sistemas dão às colunas, em português e em inglês. */
    private const COLUNAS = [
        'numero'     => ['issue key', 'key', 'chave', 'numero', 'codigo', 'id'],
        'titulo'     => ['titulo', 'resumo', 'summary', 'title', 'nome'],
        'detalhes'   => ['detalhes', 'descricao', 'description'],
        'tipo'       => ['tipo', 'type', 'issue type'],
        'prioridade' => ['prioridade', 'priority'],
        'quem'       => ['quem faz', 'quem', 'responsavel', 'assignee'],
        'prazo'      => ['prazo', 'vencimento', 'due date', 'due'],
        'situacao'   => ['situacao', 'status', 'estado', 'state'],
        'terminada'  => ['terminada em', 'concluida em', 'resolved', 'completed', 'closed at'],
    ];

    private const TIPOS = ['defeito' => 'bug', 'bug' => 'bug', 'erro' => 'bug', 'interna' => 'chore', 'chore' => 'chore', 'manutencao por dentro' => 'chore'];

    /** As palavras da tela, na planilha que sai. A que volta é entendida pelas mesmas palavras. */
    private const NOMES = [
        'tipo'       => ['bug' => 'Defeito', 'task' => 'Função nova', 'story' => 'Função nova', 'chore' => 'Manutenção por dentro'],
        'situacao'   => ['backlog' => 'Na fila', 'todo' => 'A fazer', 'doing' => 'Fazendo', 'review' => 'Em conferência', 'blocked' => 'Parada', 'done' => 'Pronta', 'cancelled' => 'Cancelada', 'pending_approval' => 'Espera decisão'],
        'prioridade' => ['p0' => 'Urgente', 'p1' => 'Alta', 'p2' => 'Normal', 'p3' => 'Baixa'],
    ];

    private const PRIORIDADES = ['p0' => 'p0', 'urgente' => 'p0', 'highest' => 'p0', 'critica' => 'p0', 'p1' => 'p1', 'alta' => 'p1', 'high' => 'p1',
        'p3' => 'p3', 'baixa' => 'p3', 'low' => 'p3', 'lowest' => 'p3'];

    /** Situação de outro sistema => a daqui. A que não está na lista volta como recusada, para ninguém refazer o que já foi feito. */
    private const SITUACOES = [
        '' => 'todo', 'todo' => 'todo', 'to do' => 'todo', 'a fazer' => 'todo', 'backlog' => 'todo', 'open' => 'todo', 'aberto' => 'todo', 'aberta' => 'todo', 'new' => 'todo', 'novo' => 'todo', 'nova' => 'todo', 'selected for development' => 'todo', 'reopened' => 'todo', 'triage' => 'todo', 'na fila' => 'todo',
        'doing' => 'doing', 'in progress' => 'doing', 'em andamento' => 'doing', 'fazendo' => 'doing', 'active' => 'doing', 'started' => 'doing',
        'review' => 'review', 'in review' => 'review', 'em revisao' => 'review', 'code review' => 'review', 'em conferencia' => 'review', 'testing' => 'review', 'qa' => 'review',
        'blocked' => 'blocked', 'bloqueada' => 'blocked', 'bloqueado' => 'blocked', 'impedida' => 'blocked', 'parada' => 'blocked', 'espera decisao' => 'pending_approval', 'pending_approval' => 'pending_approval',
        'done' => 'done', 'closed' => 'done', 'resolved' => 'done', 'completed' => 'done', 'concluido' => 'done', 'concluida' => 'done', 'feito' => 'done', 'feita' => 'done', 'pronto' => 'done', 'pronta' => 'done', 'fechado' => 'done', 'fechada' => 'done', 'terminada' => 'done', 'finalizado' => 'done', 'finalizada' => 'done', 'resolvido' => 'done', 'itens concluidos' => 'done',
        'cancelled' => 'cancelled', 'canceled' => 'cancelled', 'cancelada' => 'cancelled', 'cancelado' => 'cancelled', "won't do" => 'cancelled', 'duplicate' => 'cancelled', 'rejected' => 'cancelled',
    ];

    public function __construct(private readonly TarefasDaEquipe $tarefas, private readonly ExtrasDaTarefa $extras, private readonly PessoasDaEquipe $pessoas) {}

    /** Todas as tarefas, lidas aos poucos: dez mil não estouram a memória. */
    public function tarefas(): StreamedResponse
    {
        return $this->baixar('tarefas', ['Número', 'Título', 'Tipo', 'Situação', 'Prioridade', 'Módulo', 'Quem faz', 'Prazo', 'Horas previstas', 'Criada em', 'Terminada em'], (function (): Generator {
            foreach (McpTask::orderBy('id')->lazyById(1000) as $t) {
                yield [$t->getDisplayIdAttribute(), $t->title, self::nome('tipo', $t->type), self::nome('situacao', $t->status), self::nome('prioridade', $t->priority), $t->module, $t->owner, $t->due_date?->format('d/m/Y'),
                    self::numero($t->estimate_h), $t->created_at?->format('d/m/Y'), $t->completed_at?->format('d/m/Y')];
            }
        })());
    }

    public function horas(Horas $horas, string $mes, ?int $cliente): StreamedResponse
    {
        return $this->baixar("horas-{$mes}", ['Dia', 'Cliente', 'Tarefa', 'O que foi feito', 'Pessoa', 'Horas', 'Cobra', 'Situação'], (function () use ($horas, $mes, $cliente): Generator {
            foreach ($horas->lancamentos($mes, $cliente) as $h) {
                yield [CarbonImmutable::parse($h['dia'])->format('d/m/Y'), $h['cliente'], $h['tarefa'], $h['nota'] ?? $h['tarefa_titulo'], $h['pessoa'],
                    self::numero(round($h['minutos'] / 60, 2)), $h['cobra'] ? 'Sim' : 'Não', ['lancada' => 'Falta aprovar', 'aprovada' => 'Aprovada', 'devolvida' => 'Devolvida'][$h['situacao']]];
            }
        })());
    }

    /**
     * Traz tarefas de um arquivo CSV. A que já veio antes, pelo número de origem, não entra de novo.
     *
     * @return array{criadas: int, repetidas: int, recusadas: array<int, string>}
     */
    public function trazer(string $caminho, User $quem): array
    {
        $this->pessoas->exigir($quem, 'decidir');
        $linhas = $this->ler($caminho);
        $r = ['criadas' => 0, 'repetidas' => 0, 'recusadas' => []];
        $gente = $this->pessoas->todas();
        foreach ($linhas as $n => $l) {
            $l = array_map(self::comoEra(...), $l);
            $numero = mb_substr(trim($l['numero'] ?? ''), 0, 80);
            if (trim($l['titulo'] ?? '') === '') {
                $r['recusadas'][$n] = 'sem título';

                continue;
            }
            $titulo = mb_substr(trim($l['titulo']), 0, 250);
            // Sem número de origem, o que identifica a linha é o texto dela.
            $origem = $numero !== '' ? $numero : 'texto:' . sha1(self::chave($titulo) . '|' . self::chave($l['detalhes'] ?? '') . '|' . self::chave($l['tipo'] ?? ''));
            // A planilha baixada daqui traz o número daqui: a tarefa já existe, com este nome ou renomeada depois.
            $daqui = $numero !== '' && McpTask::where(fn ($q) => $q->where('identifier', $numero)->orWhere('task_id', $numero))
                ->where(fn ($q) => $q->where('title', $titulo)->orWhereIn('task_id', McpTaskEvent::where('event_type', 'field_updated')->where('from_value', $titulo)->select('task_id')))->exists();
            if ($daqui || DB::table('mcp_task_extras')->where('externo_id', $origem)->exists()) {
                $r['repetidas']++;

                continue;
            }
            $situacao = self::SITUACOES[self::chave($l['situacao'] ?? '')] ?? null;
            if ($situacao === null) {
                $r['recusadas'][$n] = 'não conheço a situação "' . mb_substr(trim($l['situacao']), 0, 40) . '"';

                continue;
            }
            $nome = Str::lower(Str::ascii(trim($l['quem'] ?? '')));
            $pessoa = $nome === '' ? null : $gente->first(fn (array $p): bool => $p['usuario'] === $nome || Str::lower(Str::ascii($p['nome'])) === $nome);
            try {
                DB::transaction(function () use ($l, $quem, $titulo, $origem, $situacao, $pessoa): void {
                    $id = $this->tarefas->criar([
                        'titulo' => $titulo, 'detalhes' => $l['detalhes'] ?? null,
                        'tipo' => self::TIPOS[self::chave($l['tipo'] ?? '')] ?? 'task', 'prioridade' => self::PRIORIDADES[self::chave($l['prioridade'] ?? '')] ?? 'p2',
                        'quem' => $pessoa['usuario'] ?? null, 'prazo' => self::data($l['prazo'] ?? ''),
                    ], $quem);
                    $this->extras->gravar($id, ['externo_id' => $origem], $quem);
                    if ($situacao !== 'todo') {
                        // Já aconteceu no outro sistema: entra como está lá, sem passar pelas regras do caminho
                        // daqui. Sem a data do término, ela não conta nas medidas de entrega.
                        McpTask::withoutEvents(fn () => McpTask::where('task_id', $id)->firstOrFail()->forceFill([
                            'status' => $situacao, 'completed_at' => in_array($situacao, McpTask::CLOSED_STATUSES, true) ? self::data($l['terminada'] ?? '') : null,
                        ])->save());
                    }
                });
                $r['criadas']++;
            } catch (\RuntimeException|DomainException $e) {
                $r['recusadas'][$n] = $e->getMessage();
            }
        }

        return $r;
    }

    /** @return array<int, array<string, string>>  pelo número da linha no arquivo */
    private function ler(string $caminho): array
    {
        $texto = (string) file_get_contents($caminho);
        $texto = preg_replace('/^\xEF\xBB\xBF/', '', $texto);
        if (! mb_check_encoding($texto, 'UTF-8')) {
            $texto = mb_convert_encoding($texto, 'UTF-8', 'Windows-1252'); // o Excel brasileiro salva assim
        }
        $f = fopen('php://temp', 'r+');
        fwrite($f, $texto);
        rewind($f);
        $primeira = (string) fgets($f);
        rewind($f);
        $sep = substr_count($primeira, ';') >= substr_count($primeira, ',') ? ';' : ',';
        $cabeca = array_map(self::chave(...), fgetcsv($f, null, $sep, '"', '') ?: []);
        $onde = [];
        foreach (self::COLUNAS as $campo => $nomes) {
            foreach ($nomes as $nome) {
                if (($i = array_search($nome, $cabeca, true)) !== false) {
                    $onde[$campo] ??= $i;
                }
            }
        }
        if (! isset($onde['titulo'])) {
            throw new DomainException('A primeira linha precisa ter o nome das colunas, com uma chamada Título.');
        }
        $linhas = [];
        for ($n = 2; ($l = fgetcsv($f, null, $sep, '"', '')) !== false; $n++) {
            if ($l === [null]) {
                continue;
            }
            if (count($linhas) >= self::MAX_LINHAS) {
                throw new DomainException('Traga até ' . self::MAX_LINHAS . ' linhas por vez.');
            }
            $linhas[$n] = array_map(static fn (int $i): string => (string) ($l[$i] ?? ''), $onde);
        }
        fclose($f);

        return $linhas;
    }

    /** @param  list<string>  $cabeca */
    private function baixar(string $nome, array $cabeca, Generator $linhas): StreamedResponse
    {
        return response()->streamDownload(function () use ($cabeca, $linhas): void {
            $f = fopen('php://output', 'w');
            fwrite($f, "\xEF\xBB\xBF");
            fputcsv($f, $cabeca, ';', '"', '');
            foreach ($linhas as $l) {
                fputcsv($f, array_map(self::semFormula(...), $l), ';', '"', '');
            }
            fclose($f);
        }, "{$nome}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @param  key-of<self::NOMES>  $campo */
    private static function nome(string $campo, ?string $v): string
    {
        return self::NOMES[$campo][$v ?? ''] ?? (string) $v;
    }

    /** Texto que começa com = + - @ vira conta quando a planilha abre. */
    private static function semFormula(mixed $v): string
    {
        $v = (string) $v;

        return preg_match('/^[=+\-@\t\r]/', $v) && ! is_numeric(str_replace(',', '.', $v)) ? "'{$v}" : $v;
    }

    /** Desfaz o apóstrofo que a nossa planilha põe na frente do que viraria fórmula. */
    private static function comoEra(string $v): string
    {
        return preg_match("/^'[=+\\-@\t\r]/", $v) ? substr($v, 1) : $v;
    }

    private static function numero(mixed $n): string
    {
        return $n === null ? '' : str_replace('.', ',', (string) (float) $n);
    }

    private static function chave(string $s): string
    {
        return trim(Str::lower(Str::ascii($s)));
    }

    private static function data(string $s): ?string
    {
        foreach (['d/m/Y', 'Y-m-d'] as $formato) {
            $d = \DateTimeImmutable::createFromFormat('!' . $formato, trim($s));
            if ($d && $d->format($formato) === trim($s)) {
                return $d->format('Y-m-d');
            }
        }

        return null;
    }
}
