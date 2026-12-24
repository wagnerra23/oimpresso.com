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
use Modules\Jana\Services\TaskRegistry\ExtrasDaTarefa;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Levar as tarefas e as horas para planilha, e trazer tarefas de outro sistema sem repetir. */
final class Planilha
{
    private const MAX_LINHAS = 5000;

    /** Nomes que os outros sistemas dão às colunas, em português e em inglês. */
    private const COLUNAS = [
        'numero'     => ['numero', 'id', 'chave', 'key', 'issue key', 'codigo'],
        'titulo'     => ['titulo', 'resumo', 'summary', 'title', 'nome'],
        'detalhes'   => ['detalhes', 'descricao', 'description'],
        'tipo'       => ['tipo', 'type', 'issue type'],
        'prioridade' => ['prioridade', 'priority'],
        'quem'       => ['quem faz', 'quem', 'responsavel', 'assignee'],
        'prazo'      => ['prazo', 'vencimento', 'due date', 'due'],
    ];

    private const TIPOS = ['defeito' => 'bug', 'bug' => 'bug', 'erro' => 'bug', 'interna' => 'chore', 'chore' => 'chore'];

    private const PRIORIDADES = ['p0' => 'p0', 'urgente' => 'p0', 'highest' => 'p0', 'critica' => 'p0', 'p1' => 'p1', 'alta' => 'p1', 'high' => 'p1',
        'p3' => 'p3', 'baixa' => 'p3', 'low' => 'p3', 'lowest' => 'p3'];

    public function __construct(private readonly TarefasDaEquipe $tarefas, private readonly ExtrasDaTarefa $extras, private readonly PessoasDaEquipe $pessoas) {}

    /** Todas as tarefas, lidas aos poucos: dez mil não estouram a memória. */
    public function tarefas(): StreamedResponse
    {
        return $this->baixar('tarefas', ['Número', 'Título', 'Tipo', 'Situação', 'Prioridade', 'Módulo', 'Quem faz', 'Prazo', 'Horas previstas', 'Criada em', 'Terminada em'], (function (): Generator {
            foreach (McpTask::orderBy('id')->lazyById(1000) as $t) {
                yield [$t->getDisplayIdAttribute(), $t->title, $t->type, $t->status, $t->priority, $t->module, $t->owner, $t->due_date?->format('d/m/Y'),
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
            $numero = mb_substr(trim($l['numero'] ?? ''), 0, 80);
            if (trim($l['titulo'] ?? '') === '') {
                $r['recusadas'][$n] = 'sem título';

                continue;
            }
            if ($numero !== '' && DB::table('mcp_task_extras')->where('externo_id', $numero)->exists()) {
                $r['repetidas']++;

                continue;
            }
            $nome = Str::lower(Str::ascii(trim($l['quem'] ?? '')));
            $pessoa = $nome === '' ? null : $gente->first(fn (array $p): bool => $p['usuario'] === $nome || Str::lower(Str::ascii($p['nome'])) === $nome);
            try {
                DB::transaction(function () use ($l, $quem, $numero, $pessoa): void {
                    $id = $this->tarefas->criar([
                        'titulo' => mb_substr(trim($l['titulo']), 0, 250), 'detalhes' => $l['detalhes'] ?? null,
                        'tipo' => self::TIPOS[self::chave($l['tipo'] ?? '')] ?? 'task', 'prioridade' => self::PRIORIDADES[self::chave($l['prioridade'] ?? '')] ?? 'p2',
                        'quem' => $pessoa['usuario'] ?? null, 'prazo' => self::data($l['prazo'] ?? ''),
                    ], $quem);
                    if ($numero !== '') {
                        $this->extras->gravar($id, ['externo_id' => $numero], $quem);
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

    /** Texto que começa com = + - @ vira conta quando a planilha abre. */
    private static function semFormula(mixed $v): string
    {
        $v = (string) $v;

        return preg_match('/^[=+\-@\t\r]/', $v) && ! is_numeric(str_replace(',', '.', $v)) ? "'{$v}" : $v;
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
