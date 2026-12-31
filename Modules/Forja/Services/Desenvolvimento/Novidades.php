<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Desenvolvimento;

use App\Contracts\Tarefas\AvisoDoSistema;
use App\Contracts\Tarefas\PedidosDoCliente;
use App\Support\Desenvolvimento\RecursosDoDesenvolvimento as Recursos;
use App\Support\Privacy\PiiRedactor;
use App\User;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Jana\Entities\Mcp\McpTask;
use Modules\Jana\Services\TaskRegistry\CorrecaoNoAr;

/**
 * O que o cliente lê: a novidade da versão, a manutenção marcada e o aviso de que o sistema está com
 * problema. Nasce rascunho; só o dono publica; aparece dentro do sistema, nunca por mensagem.
 */
final class Novidades implements AvisoDoSistema
{
    public const TIPOS = ['novidade' => 'Novidade', 'manutencao' => 'Manutenção', 'problema' => 'Problema no sistema'];

    /** Por quanto tempo a novidade publicada segue na lista do cliente. */
    private const DIAS_NA_LISTA = 90;

    public function __construct(private readonly PessoasDaEquipe $pessoas, private readonly PedidosDoCliente $pedidos) {}

    /** @param  array{tipo?: string, titulo: string, texto: string, modulos?: ?array<string>, empresas?: ?array<int>, inicio?: ?string, fim?: ?string, versao_id?: ?int}  $d */
    public function salvar(?int $id, array $d, User $quem): int
    {
        $this->pessoas->exigir($quem, 'fazer');
        $tipo = $d['tipo'] ?? 'novidade';
        if ($tipo === 'manutencao' && (empty($d['inicio']) || empty($d['fim']))) {
            throw new DomainException('Diga quando a manutenção começa e termina.');
        }
        if (! empty($d['inicio']) && ! empty($d['fim']) && $d['fim'] <= $d['inicio']) {
            throw new DomainException('O fim precisa ser depois do começo.');
        }
        $linha = [
            'tipo'      => $tipo,
            'titulo'    => $d['titulo'],
            'texto'     => $d['texto'],
            'modulos'   => empty($d['modulos']) ? null : json_encode(array_values($d['modulos'])),
            'empresas'  => empty($d['empresas']) ? null : json_encode(array_values(array_map(intval(...), $d['empresas']))),
            'inicio'    => $d['inicio'] ?? null,
            'fim'       => $d['fim'] ?? null,
            'updated_at' => now(),
        ];
        if ($id === null) {
            return (int) DB::table('forja_dev_novidades')->insertGetId($linha + [
                'versao_id' => $d['versao_id'] ?? null, 'autor_id' => $quem->id, 'created_at' => now(),
            ]);
        }
        // O texto que o cliente já leu não muda por baixo: retirar e publicar de novo.
        if (! DB::table('forja_dev_novidades')->where('id', $id)->where('situacao', 'rascunho')->update($linha)) {
            throw new DomainException('Só dá para mudar o rascunho.');
        }

        return $id;
    }

    /** Rascunho tirado das tarefas da versão. O título da tarefa é da equipe: a pessoa reescreve antes de publicar. */
    public function rascunharDaVersao(int $versaoId, User $quem): int
    {
        return DB::transaction(fn (): int => $this->rascunhar($versaoId, $quem));
    }

    private function rascunhar(int $versaoId, User $quem): int
    {
        // Com a linha da versão presa, dois cliques juntos levam ao mesmo rascunho.
        $versao = DB::table('forja_dev_versoes')->where('id', $versaoId)->lockForUpdate()->first() ?? throw new DomainException('Esta versão não existe.');
        $jaTem = DB::table('forja_dev_novidades')->where('versao_id', $versaoId)->where('situacao', 'rascunho')->value('id');
        if ($jaTem !== null) {
            return (int) $jaTem;
        }
        $tarefas = DB::table('forja_dev_versao_tarefas as vt')->join('mcp_tasks as t', 't.task_id', '=', 'vt.task_id')
            ->leftJoin('mcp_task_extras as x', 'x.task_id', '=', 't.task_id')
            // O que muda só por dentro não é novidade para o cliente.
            ->where('vt.versao_id', $versaoId)->whereNotIn('t.type', ['chore', 'spike'])->where('t.status', '!=', 'cancelled')
            // O que já foi contado no rascunho da semana não é contado de novo.
            ->whereNotExists(fn (Builder $q) => $q->from('forja_dev_novidade_tarefas as nt')->join('forja_dev_novidades as n', 'n.id', '=', 'nt.novidade_id')
                ->whereColumn('nt.task_id', 't.task_id')->whereNull('n.versao_id'))
            ->orderBy('t.type')->get(['t.task_id', 't.title', 't.type', 't.module', 'x.titulo_publico']);
        if ($tarefas->isEmpty()) {
            throw new DomainException('Nesta versão não há nada que o cliente perceba.');
        }
        $linhas = fn (bool $defeito): string => $tarefas->filter(fn (object $t): bool => ($t->type === 'bug') === $defeito)
            ->map(fn (object $t): string => '- ' . ($t->titulo_publico ?: $t->title))->implode("\n");
        $partes = array_filter(['Novo' => $linhas(false), 'Corrigido' => $linhas(true)]);

        $id = $this->salvar(null, [
            'titulo'    => "O que mudou na versão {$versao->numero}",
            'texto'     => implode("\n\n", array_map(static fn (string $t, string $l): string => "{$t}:\n{$l}", array_keys($partes), $partes)),
            'modulos'   => $this->modulosDe($tarefas->pluck('module')->all()),
            'versao_id' => $versaoId,
        ], $quem);
        $this->ligar($id, $tarefas->pluck('task_id')->all());

        return $id;
    }

    /**
     * O rascunho da semana (US-FORJA-030): a linha que veio na entrega de cada correção que já está no ar e
     * ainda não saiu em novidade nenhuma. Um rascunho aberto por vez; o que chegar depois espera o próximo.
     *
     * @throws \RuntimeException  não deu para saber o que está no ar
     */
    public function rascunharDaSemana(CorrecaoNoAr $correcao): ?int
    {
        $prontas = McpTask::where('status', 'done')->where('completed_at', '>=', now()->subDays(self::DIAS_NA_LISTA))
            ->whereNotNull('custom_fields')->whereNotIn('task_id', DB::table('forja_dev_novidade_tarefas')->select('task_id'))
            ->orderBy('completed_at')->limit(300)->get()
            ->filter(fn (McpTask $t): bool => self::linhaDa($t) !== null && CorrecaoNoAr::prDe($t) !== null);
        if ($prontas->isEmpty() || $this->daSemanaAberta()->exists()) {
            return null;
        }
        $noAr = $correcao->prs();
        // Quem pediu disse que ainda não resolveu: não é notícia.
        $voltaram = array_flip($this->pedidos->abertas($prontas->pluck('task_id')->all()));
        $prontas = $prontas->filter(fn (McpTask $t): bool => isset($noAr[CorrecaoNoAr::prDe($t)]) && ! isset($voltaram[$t->task_id]));
        if ($prontas->isEmpty()) {
            return null;
        }

        return DB::transaction(function () use ($prontas): int {
            $linhas = static fn (bool $defeito): string => $prontas->filter(fn (McpTask $t): bool => ($t->type === 'bug') === $defeito)
                ->map(fn (McpTask $t): string => '- ' . self::linhaDa($t))->unique()->implode("\n");
            $partes = array_filter(['Novo' => $linhas(false), 'Corrigido' => $linhas(true)]);
            $modulos = $this->modulosDe($prontas->pluck('module')->all());
            $id = (int) DB::table('forja_dev_novidades')->insertGetId([
                'tipo' => 'novidade', 'titulo' => 'O que mudou até ' . now()->format('d/m'),
                'texto' => implode("\n\n", array_map(static fn (string $t, string $l): string => "{$t}:\n{$l}", array_keys($partes), $partes)),
                'modulos' => $modulos === [] ? null : json_encode($modulos), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->ligar($id, $prontas->pluck('task_id')->all());

            return $id;
        });
    }

    /** O rascunho da semana é o que saiu de tarefas sem passar por uma versão. */
    private function daSemanaAberta(): Builder
    {
        return DB::table('forja_dev_novidades as n')->where('n.situacao', 'rascunho')->whereNull('n.versao_id')
            ->whereExists(fn (Builder $q) => $q->from('forja_dev_novidade_tarefas as nt')->whereColumn('nt.novidade_id', 'n.id'));
    }

    /** A linha para o cliente, escrita na entrega; sem ela, a mudança não é novidade. */
    private static function linhaDa(McpTask $t): ?string
    {
        $campos = $t->custom_fields;
        $linha = is_array($campos) && is_array($campos['entrega'] ?? null) ? ($campos['entrega']['novidade'] ?? null) : null;

        return is_string($linha) && trim($linha) !== '' ? app(PiiRedactor::class)->redact(trim((string) preg_replace('/\s+/u', ' ', $linha)), 'remove') : null;
    }

    /** @param  list<string>  $tarefas */
    private function ligar(int $novidade, array $tarefas): void
    {
        DB::table('forja_dev_novidade_tarefas')->insertOrIgnore(array_map(static fn (string $t): array => [
            'novidade_id' => $novidade, 'task_id' => $t, 'created_at' => now(), 'updated_at' => now(),
        ], array_values(array_unique($tarefas))));
    }

    public function esperandoODono(): ?array
    {
        $n = Recursos::ligado('novidades') ? $this->daSemanaAberta()->orderByDesc('n.id')->first(['n.id', 'n.titulo', 'n.texto']) : null;

        return $n === null ? null : [
            'id' => (int) $n->id, 'titulo' => $n->titulo, 'texto' => $n->texto, 'no_cliente' => Recursos::ligadoEmAlgum('cliente_novidades'),
        ];
    }

    public function publicadas(array $tarefas, User $pessoa): array
    {
        return $tarefas === [] ? [] : DB::table('forja_dev_novidade_tarefas')->whereIn('task_id', $tarefas)
            ->whereIn('novidade_id', $this->doCliente($pessoa, [])->pluck('id'))->distinct()->pluck('task_id')->all();
    }

    /**
     * Para quem a novidade interessa. A tarefa sem módulo leva a sigla do projeto, que nenhum cliente usa:
     * havendo uma, a novidade vai para todos.
     *
     * @param  list<?string>  $modulos
     * @return list<string>
     */
    private function modulosDe(array $modulos): array
    {
        $siglas = DB::table('mcp_jira_projects')->pluck('key')->map(fn (string $k): string => mb_strtolower($k))->all();
        $deVerdade = array_filter($modulos, static fn (?string $m): bool => $m !== null && $m !== '' && ! in_array(mb_strtolower($m), $siglas, true));

        return count($deVerdade) < count($modulos) ? [] : array_values(array_unique($deVerdade));
    }

    /** @param  array{titulo?: string, texto?: string}  $ajuste  o que o dono mudou no texto ao publicar */
    public function publicar(int $id, User $quem, array $ajuste = []): void
    {
        $this->pessoas->exigirDono($quem, 'publicar para os clientes');
        $versao = DB::table('forja_dev_novidades as n')->leftJoin('forja_dev_versoes as v', 'v.id', '=', 'n.versao_id')
            ->where('n.id', $id)->first(['n.situacao', 'v.id as versao', 'v.situacao as v_situacao', 'v.empresas']);
        if ($versao === null || $versao->situacao !== 'rascunho') {
            throw new DomainException('Só dá para publicar um rascunho.');
        }
        if ($versao->versao !== null && $versao->v_situacao !== 'publicada') {
            throw new DomainException('A versão desta novidade ainda não está no ar.');
        }
        DB::table('forja_dev_novidades')->where('id', $id)->where('situacao', 'rascunho')
            ->update($ajuste + ['situacao' => 'publicada', 'publicada_em' => now(), 'publicada_por' => $quem->id, 'updated_at' => now()]);
    }

    /** O dono não quer contar isto aos clientes: o rascunho sai da frente e não volta. */
    public function dispensar(int $id, User $quem): void
    {
        $this->pessoas->exigirDono($quem, 'dispensar a novidade');
        if (! DB::table('forja_dev_novidades')->where('id', $id)->where('situacao', 'rascunho')->update(['situacao' => 'retirada', 'updated_at' => now()])) {
            throw new DomainException('Só dá para dispensar um rascunho.');
        }
    }

    public function retirar(int $id, User $quem): void
    {
        $this->pessoas->exigirDono($quem, 'retirar do cliente');
        DB::table('forja_dev_novidades')->where('id', $id)->where('situacao', 'publicada')->update(['situacao' => 'retirada', 'updated_at' => now()]);
    }

    public function atualizar(int $id, string $texto, bool $resolvido, User $quem): void
    {
        $this->pessoas->exigirDono($quem, 'avisar os clientes');
        $n = DB::table('forja_dev_novidades')->where('id', $id)->first();
        if ($n?->situacao !== 'publicada' || $n->tipo === 'novidade') {
            throw new DomainException('Só aviso no ar recebe atualização.');
        }
        DB::transaction(function () use ($id, $texto, $resolvido, $quem): void {
            DB::table('forja_dev_novidade_atualizacoes')->insert(['novidade_id' => $id, 'texto' => $texto, 'user_id' => $quem->id, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('forja_dev_novidades')->where('id', $id)->update(($resolvido ? ['resolvida_em' => now()] : []) + ['updated_at' => now()]);
            // Quem já tinha lido precisa saber da mudança.
            DB::table('forja_dev_novidade_leituras')->where('novidade_id', $id)->delete();
        });
    }

    /** @return Collection<int, covariant array<string, mixed>>  para a equipe */
    public function daEquipe(): Collection
    {
        $lista = DB::table('forja_dev_novidades')->orderByRaw("CASE WHEN situacao = 'rascunho' THEN 0 ELSE 1 END")->orderByDesc('id')->limit(60)->get();
        $lidas = DB::table('forja_dev_novidade_leituras')->whereIn('novidade_id', $lista->pluck('id'))
            ->selectRaw('novidade_id, count(distinct business_id) as empresas, count(*) as pessoas')->groupBy('novidade_id')->get()->keyBy('novidade_id');

        return $lista->map(fn (object $n): array => $this->linha($n) + [
            'situacao' => $n->situacao,
            'para'     => $n->empresas === null ? null : count(json_decode($n->empresas, true)),
            'empresas' => json_decode((string) $n->empresas, true) ?: [],
            'empresas_leram' => (int) ($lidas->get($n->id)?->empresas ?? 0),
            'pessoas_leram'  => (int) ($lidas->get($n->id)?->pessoas ?? 0),
        ]);
    }

    /**
     * O que esta pessoa pode ler agora.
     *
     * A novidade que saiu de um pedido dela aparece mesmo que o módulo não esteja no menu.
     *
     * @param  list<string>  $partes  os módulos que ela enxerga no menu
     * @param  bool  $soAvisos  só manutenção e problema, sem olhar os pedidos: roda em toda tela
     * @return Collection<int, covariant array<string, mixed>>
     */
    public function doCliente(User $pessoa, array $partes, bool $soAvisos = false): Collection
    {
        $tudo = DB::table('forja_dev_novidades as n')->leftJoin('forja_dev_versoes as v', 'v.id', '=', 'n.versao_id')
            ->where('n.situacao', 'publicada')->where('n.publicada_em', '>=', now()->subDays(self::DIAS_NA_LISTA))
            ->when($soAvisos, fn (Builder $q) => $q->where('n.tipo', '!=', 'novidade'))
            ->orderByDesc('n.publicada_em')->limit(100)->get(['n.*', 'v.empresas as so_nestas', 'v.situacao as v_situacao']);
        $lidas = DB::table('forja_dev_novidade_leituras')->where('user_id', $pessoa->id)->pluck('novidade_id')->flip();
        $dosMeusPedidos = $soAvisos || $tudo->isEmpty() ? collect() : DB::table('forja_dev_novidade_tarefas')
            ->whereIn('task_id', $this->pedidos->tarefasDe($pessoa))->pluck('novidade_id')->flip();
        $partes = array_map(self::chave(...), $partes);
        $empresa = (int) $pessoa->business_id;

        return $tudo->filter(function (object $n) use ($partes, $empresa, $dosMeusPedidos): bool {
            foreach ([$n->empresas, $n->so_nestas] as $so) {
                if ($so !== null && ! in_array($empresa, json_decode($so, true), true)) {
                    return false;
                }
            }
            if ($n->v_situacao === 'desfeita') {
                return false; // a novidade da versão que saiu do ar não existe para o cliente
            }
            $modulos = json_decode((string) $n->modulos, true) ?: [];

            return $n->tipo !== 'novidade' || $modulos === [] || $dosMeusPedidos->has($n->id) || array_intersect(array_map(self::chave(...), $modulos), $partes) !== [];
        })->map(fn (object $n): array => $this->linha($n) + ['lida' => $lidas->has($n->id)])->values();
    }

    /** O aviso que fica no alto da tela: problema em aberto, ou manutenção que começa em até 3 dias. */
    public function noAlto(User $pessoa): ?array
    {
        return $this->doCliente($pessoa, [], soAvisos: true)->first(function (array $n): bool {
            if ($n['tipo'] === 'problema') {
                return $n['resolvida_em'] === null;
            }

            return $n['tipo'] === 'manutencao' && $n['resolvida_em'] === null
                && CarbonImmutable::parse($n['inicio'])->subDays(3)->isPast() && CarbonImmutable::parse($n['fim'])->isFuture();
        });
    }

    public function lidas(User $pessoa, array $partes): void
    {
        $agora = now();
        DB::table('forja_dev_novidade_leituras')->insertOrIgnore($this->doCliente($pessoa, $partes)->where('lida', false)->map(fn (array $n): array => [
            'novidade_id' => $n['id'], 'business_id' => (int) $pessoa->business_id, 'user_id' => $pessoa->id, 'created_at' => $agora, 'updated_at' => $agora,
        ])->values()->all());
    }

    /** @return array<string, mixed> */
    private function linha(object $n): array
    {
        return [
            'id'      => (int) $n->id,
            'tipo'    => $n->tipo,
            'titulo'  => $n->titulo,
            'texto'   => $n->texto,
            'modulos' => json_decode((string) $n->modulos, true) ?: [],
            'inicio'  => $n->inicio,
            'fim'     => $n->fim,
            'publicada_em' => $n->publicada_em,
            'resolvida_em' => $n->resolvida_em,
            'atualizacoes' => $n->tipo === 'novidade' ? [] : DB::table('forja_dev_novidade_atualizacoes')->where('novidade_id', $n->id)
                ->orderBy('id')->get(['texto', 'created_at'])->map(fn (object $a): array => (array) $a)->all(),
        ];
    }

    private static function chave(string $modulo): string
    {
        return preg_replace('/[^a-z0-9]/', '', mb_strtolower(\Illuminate\Support\Str::ascii($modulo)));
    }
}
