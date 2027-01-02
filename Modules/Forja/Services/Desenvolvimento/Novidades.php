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

    /** O tamanho do texto que a tela de publicar aceita. */
    private const LETRAS = 5000;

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
     * O rascunho da semana (US-FORJA-030): o que já está no ar e ainda não saiu em novidade nenhuma. A linha
     * vem no próprio envio ou na entrega da tarefa; havendo as duas, vale a do envio. Um rascunho aberto por
     * vez; o que não couber ou chegar depois espera o próximo.
     *
     * @throws \RuntimeException  não deu para saber o que está no ar
     */
    public function rascunharDaSemana(CorrecaoNoAr $correcao): ?int
    {
        if ($this->daSemanaAberta()->exists()) {
            return null;
        }
        $contado = DB::table('forja_dev_novidade_tarefas')->pluck('task_id')->flip()->all();
        $envios = $correcao->novidades(now()->subDays(self::DIAS_NA_LISTA));
        $tarefas = McpTask::where('status', 'done')->where('completed_at', '>=', now()->subDays(self::DIAS_NA_LISTA))
            ->whereNotNull('custom_fields->entrega->novidade')->whereNotIn('task_id', DB::table('forja_dev_novidade_tarefas')->select('task_id'))
            ->orderBy('completed_at')->limit(300)->get()
            ->filter(fn (McpTask $t): bool => self::linhaDa($t) !== null && CorrecaoNoAr::prDe($t) !== null);
        if ($envios === [] && $tarefas->isEmpty()) {
            return null;
        }
        $noAr = $correcao->prs();
        [$dosEnvios, $jaFalaram] = $this->prontosDosEnvios($envios, $noAr, $contado);
        $tarefas = $tarefas->filter(fn (McpTask $t): bool => isset($noAr[CorrecaoNoAr::prDe($t)]) && ! isset($jaFalaram[CorrecaoNoAr::prDe($t)]));
        // Quem pediu disse que ainda não resolveu: não é notícia.
        $voltaram = array_flip($this->pedidos->abertas($tarefas->pluck('task_id')->all()));
        $prontos = $tarefas->toBase()->reject(fn (McpTask $t): bool => isset($voltaram[$t->task_id]))->map(fn (McpTask $t): array => [
            'chaves' => [$t->task_id], 'modulo' => $t->module,
            'novo' => $t->type === 'bug' ? [] : [self::linhaDa($t)], 'corrigido' => $t->type === 'bug' ? [self::linhaDa($t)] : [],
        ])->values()->concat($dosEnvios);

        $texto = '';
        $cabem = collect();
        foreach ($prontos as $p) {
            $com = $this->textoDe($cabem->concat([$p]));
            if (mb_strlen($com) > self::LETRAS) {
                break;
            }
            [$texto, $cabem] = [$com, $cabem->push($p)];
        }
        if ($cabem->isEmpty()) {
            return null;
        }

        return DB::transaction(function () use ($cabem, $texto): int {
            $modulos = $this->modulosDe($cabem->pluck('modulo')->all());
            $id = (int) DB::table('forja_dev_novidades')->insertGetId([
                'tipo' => 'novidade', 'titulo' => 'O que mudou até ' . now()->format('d/m'), 'texto' => $texto,
                'modulos' => $modulos === [] ? null : json_encode($modulos), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->ligar($id, $cabem->pluck('chaves')->flatten()->all());

            return $id;
        });
    }

    /**
     * Os envios com linha própria que podem entrar no rascunho, e os PRs cuja tarefa não fala mais por si.
     *
     * @param  list<array{pr: int, por: int, novo: list<string>, corrigido: list<string>}>  $envios  do mais antigo ao mais novo
     * @param  array<int, true>  $noAr
     * @param  array<string, int>  $contado
     * @return array{0: list<array{chaves: list<string>, modulo: null, novo: list<string>, corrigido: list<string>}>, 1: array<int, true>}
     */
    private function prontosDosEnvios(array $envios, array $noAr, array $contado): array
    {
        $ligadas = $envios === [] ? collect() : McpTask::where('status', '!=', 'cancelled')->whereNotNull('custom_fields->entrega->link')
            ->get(['task_id', 'custom_fields'])->groupBy(fn (McpTask $t): int => CorrecaoNoAr::prDe($t) ?? 0);
        $tarefasDe = static fn (int $pr): array => ($ligadas[$pr] ?? collect())->pluck('task_id')->all();
        $voltaram = array_flip($this->pedidos->abertas(array_merge([], ...array_map(static fn (array $e): array => $tarefasDe($e['pr']), $envios))));

        $falouEnvio = self::prsDasChaves(array_keys($contado));

        $prontos = $jaFalaram = $ditas = [];
        foreach ($envios as $e) {
            if (! isset($noAr[$e['pr']], $noAr[$e['por']])) {
                continue;
            }
            $tarefas = $tarefasDe($e['pr']);
            $chave = self::chaveDo($e);
            // Já saiu pela tarefa, numa versão ou antes de o envio ter linha: não se conta de novo, nem por outro envio.
            if (! isset($falouEnvio[$e['pr']]) && array_intersect_key(array_flip($tarefas), $contado) !== []) {
                continue;
            }
            $jaFalaram[$e['pr']] = true;
            // O ramo que nasceu de outro repete a linha dele: fica a do primeiro.
            foreach (['novo', 'corrigido'] as $parte) {
                $e[$parte] = array_values(array_filter(array_map(self::semDocumento(...), $e[$parte]), static function (string $l) use (&$ditas): bool {
                    $nova = $l !== '' && ! isset($ditas[mb_strtolower($l)]);
                    $ditas[mb_strtolower($l)] = true;

                    return $nova;
                }));
            }
            // Com o pedido ainda aberto, o envio espera: não é notícia para quem disse que não resolveu.
            if (isset($contado[$chave]) || ($e['novo'] === [] && $e['corrigido'] === []) || array_intersect_key(array_flip($tarefas), $voltaram) !== []) {
                continue;
            }
            $prontos[] = ['chaves' => [$chave, ...$tarefas], 'modulo' => null, 'novo' => $e['novo'], 'corrigido' => $e['corrigido']];
        }

        return [$prontos, $jaFalaram];
    }

    /** @param  Collection<int, covariant array{novo: list<string>, corrigido: list<string>}>  $prontos */
    private function textoDe(Collection $prontos): string
    {
        $partes = array_filter(array_map(
            static fn (string $parte): string => $prontos->pluck($parte)->flatten()->unique()->map(static fn (string $l): string => "- {$l}")->implode("\n"),
            ['Novo' => 'novo', 'Corrigido' => 'corrigido'],
        ));

        return implode("\n\n", array_map(static fn (string $t, string $l): string => "{$t}:\n{$l}", array_keys($partes), $partes));
    }

    /**
     * O envio que entrou no rascunho aberto e depois foi desfeito: as linhas dele saem do texto e o dono é avisado
     * uma vez. Roda com o rascunho aberto, em qualquer dia.
     *
     * @return array{id: int, prs: list<int>, vazio: bool}|null  nulo quando nada saiu do ar
     *
     * @throws \RuntimeException  não deu para saber o que está no ar
     */
    public function tirarODesfeito(CorrecaoNoAr $correcao): ?array
    {
        $aberto = $this->daSemanaAberta()->orderByDesc('n.id')->value('n.id');
        if ($aberto === null) {
            return null;
        }
        $noAr = $correcao->prs();
        $chaves = DB::table('forja_dev_novidade_tarefas')->where('novidade_id', $aberto)->pluck('task_id');
        $caiu = static fn (int ...$prs): bool => array_diff_key(array_flip($prs), $noAr) !== [];
        $tarefas = McpTask::whereIn('task_id', $chaves)->get()->filter(fn (McpTask $t): bool => CorrecaoNoAr::prDe($t) !== null);

        $sai = $prs = $tirar = $ficar = [];
        foreach ($tarefas as $t) {
            $pr = (int) CorrecaoNoAr::prDe($t);
            $caiu($pr) ? [$sai[], $prs[], $tirar[]] = [$t->task_id, $pr, self::linhaDa($t)] : $ficar[] = self::linhaDa($t);
        }
        foreach ($chaves->filter(fn (string $c): bool => $c[0] === '#') as $c) {
            preg_match_all('/#(\d+)/', $c, $m);
            if ($caiu(...array_map(static fn (string $n): int => (int) $n, $m[1]))) {
                [$sai[], $prs[]] = [$c, (int) $m[1][0]];
            }
        }
        if ($sai === []) {
            return null;
        }
        foreach ($correcao->novidades(now()->subDays(self::DIAS_NA_LISTA)) as $e) {
            $linhas = array_map(self::semDocumento(...), [...$e['novo'], ...$e['corrigido']]);
            in_array($c = self::chaveDo($e), $sai, true) ? array_push($tirar, ...$linhas) : ($chaves->contains($c) ? array_push($ficar, ...$linhas) : null);
        }
        $tirar = array_diff(array_map(mb_strtolower(...), array_filter($tirar)), array_map(mb_strtolower(...), array_filter($ficar)));

        return DB::transaction(function () use ($aberto, $sai, $prs, $tirar): ?array {
            $texto = DB::table('forja_dev_novidades')->where('id', $aberto)->where('situacao', 'rascunho')->lockForUpdate()->value('texto');
            if ($texto === null) {
                return null; // publicado neste instante
            }
            $linhas = array_filter(explode("\n", $texto), static fn (string $l): bool => ! in_array(mb_strtolower(trim((string) preg_replace('/^\s*-\s*/', '', $l))), $tirar, true));
            // O título que ficou sem nenhuma linha embaixo sai junto.
            $novo = trim((string) preg_replace(['/^(Novo|Corrigido):\n?+(?=\n|\z)/m', '/\n{3,}/'], ['', "\n\n"], implode("\n", $linhas)));
            DB::table('forja_dev_novidade_tarefas')->where('novidade_id', $aberto)->whereIn('task_id', $sai)->delete();
            DB::table('forja_dev_novidades')->where('id', $aberto)->update(($novo === '' ? ['situacao' => 'retirada'] : ['texto' => $novo]) + ['updated_at' => now()]);

            return ['id' => (int) $aberto, 'prs' => array_values(array_unique($prs)), 'vazio' => $novo === ''];
        });
    }

    /** Como o envio fica anotado no que já foi contado: "#123", ou "#123 no #456" quando outro falou por ele. */
    private static function chaveDo(array $envio): string
    {
        return $envio['por'] === $envio['pr'] ? "#{$envio['pr']}" : "#{$envio['pr']} no #{$envio['por']}";
    }

    /**
     * Os PRs que já saíram pela linha de um envio.
     *
     * @param  list<int|string>  $chaves
     * @return array<int, true>
     */
    private static function prsDasChaves(array $chaves): array
    {
        $prs = [];
        foreach ($chaves as $c) {
            if (preg_match('/^#(\d+)/', (string) $c, $m)) {
                $prs[(int) $m[1]] = true;
            }
        }

        return $prs;
    }

    /** O rascunho da semana é o que saiu de tarefas e envios sem passar por uma versão. */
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

        return is_string($linha) && trim($linha) !== '' ? self::semDocumento(trim((string) preg_replace('/\s+/u', ' ', $linha))) : null;
    }

    private static function semDocumento(string $linha): string
    {
        return trim(app(PiiRedactor::class)->redact($linha, 'remove'));
    }

    /** @param  list<string>  $tarefas  o número da tarefa, ou "#123" para o envio que trouxe a linha */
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

    /**
     * @param  array{titulo?: string, texto?: string}  $ajuste  o que o dono mudou no texto ao publicar
     * @param  ?string  $visto  o rascunho como estava na tela dele
     */
    public function publicar(int $id, User $quem, array $ajuste = [], ?string $visto = null): void
    {
        $this->pessoas->exigirDono($quem, 'publicar para os clientes');
        $versao = DB::table('forja_dev_novidades as n')->leftJoin('forja_dev_versoes as v', 'v.id', '=', 'n.versao_id')
            ->where('n.id', $id)->first(['n.situacao', 'n.texto', 'v.id as versao', 'v.situacao as v_situacao', 'v.empresas']);
        if ($versao === null || $versao->situacao !== 'rascunho') {
            throw new DomainException('Só dá para publicar um rascunho.');
        }
        if ($versao->versao !== null && $versao->v_situacao !== 'publicada') {
            throw new DomainException('A versão desta novidade ainda não está no ar.');
        }
        // Um envio pode ter saído do ar com a tela aberta: o texto dela ainda traria a linha dele.
        $mudou = 'O rascunho mudou enquanto estava aberto. Atualize a página e confira o texto.';
        if (isset($ajuste['texto']) && trim((string) $visto) !== trim($versao->texto)) {
            throw new DomainException($mudou);
        }
        if (! DB::table('forja_dev_novidades')->where('id', $id)->where('situacao', 'rascunho')->where('texto', $versao->texto)
            ->update($ajuste + ['situacao' => 'publicada', 'publicada_em' => now(), 'publicada_por' => $quem->id, 'updated_at' => now()])) {
            throw new DomainException($mudou);
        }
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
