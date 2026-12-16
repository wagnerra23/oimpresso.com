<?php

namespace Modules\Associacoes\Http\Controllers;

use DateTimeImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Associacoes\Services\AtivarEntidade;
use Modules\Associacoes\Services\BibliotecaDeLeis;
use Modules\Associacoes\Services\EmpresaDaAssociacao;
use Modules\Associacoes\Services\EntidadesDaPlataforma;
use Modules\Associacoes\Services\ImportarGerente;
use Modules\Associacoes\Services\PesquisaDeNivel;
use Modules\Associacoes\Services\PrioridadeDaEntidade;

/**
 * Área privada do administrador do sistema ([W] 2026-12-02: "seria só para administração do
 * sistema, eu"): biblioteca de leis, Plataforma · Entidades (mapeamento nacional com prioridade,
 * ficha, pesquisa de nível e ativação como cliente — ADR 0477) e tarefas. Só superadmin entra e
 * edita. `business_id` sempre explícito (ADR 0093), sempre o da sessão.
 */
class RedePrivadaController extends Controller
{
    public function __construct(
        private readonly BibliotecaDeLeis $biblioteca,
        private readonly ImportarGerente $importador,
        private readonly EntidadesDaPlataforma $entidades,
        private readonly AtivarEntidade $ativador,
    ) {}

    public function leis(Request $request): Response
    {
        $this->exigirRede($request);
        $biz = $this->empresa($request);

        return Inertia::render('Associacoes/Leis', [
            'leis' => $this->biblioteca->listar($biz),
            'cidadesDaRede' => DB::table('assoc_associacoes')->where('business_id', $biz)
                ->where('situacao', '!=', 'desligada')->orderBy('cidade')->distinct()->pluck('cidade')->values()->all(),
            'podeEditar' => $this->podeEditar($request),
        ]);
    }

    public function salvarLei(Request $request, ?int $id = null): RedirectResponse
    {
        $this->exigirEdicao($request);
        $dados = $request->validate([
            'nivel' => ['required', Rule::in(BibliotecaDeLeis::NIVEIS)],
            'uf' => ['nullable', 'string', 'size:2'],
            'cidade' => ['nullable', 'required_if:nivel,municipal', 'string', 'max:120'],
            'numero' => ['required', 'string', 'max:191'],
            'data' => ['nullable', 'string', 'max:40'],
            'titulo' => ['required', 'string', 'max:191'],
            'resumo' => ['nullable', 'string', 'max:5000'],
            'como_usar' => ['nullable', 'string', 'max:5000'],
            'situacao' => ['required', Rule::in(BibliotecaDeLeis::SITUACOES)],
            'confianca' => ['nullable', Rule::in(BibliotecaDeLeis::CONFIANCAS)],
            'oficial' => ['nullable', 'url', 'max:500'],
            'nota' => ['nullable', 'string', 'max:255'],
            'publicar_site' => ['boolean'],
        ], [
            'cidade.required_if' => 'Lei municipal precisa da cidade.',
            'oficial.url' => 'Informe o link completo, começando com https://',
        ]);
        $this->biblioteca->salvar($this->empresa($request), $dados, $id, $request->user()?->id);

        return back()->with('success', $id ? 'Lei atualizada.' : 'Lei cadastrada.');
    }

    public function apagarLei(Request $request, int $id): RedirectResponse
    {
        $this->exigirEdicao($request);
        $this->biblioteca->apagar($this->empresa($request), $id);

        return back()->with('success', 'Lei tirada da biblioteca.');
    }

    public function importarLeisDoSite(Request $request): RedirectResponse
    {
        $this->exigirEdicao($request);
        $biz = $this->empresa($request);
        $n = $this->biblioteca->importarDoSite($biz) + $this->biblioteca->importarDaVivaFibro($biz);

        return back()->with('success', $n === 0 ? 'As leis já estavam na biblioteca.' : "{$n} lei(s) trazidas para a biblioteca.");
    }

    /**
     * Plataforma · Entidades (ADR 0477 · US-ASSOC-030): as entidades mapeadas com a prioridade de
     * contato, mais as tarefas da plataforma. A conta da prioridade é do {@see PrioridadeDaEntidade}.
     */
    public function mapa(Request $request): Response
    {
        $this->exigirRede($request);
        $biz = $this->empresa($request);
        $entidades = $this->entidades->listar($biz, self::hoje());

        $tarefas = Schema::hasTable('assoc_tarefas') ? DB::table('assoc_tarefas')->where('business_id', $biz)
            ->orderBy('feito')->orderBy('destino')->orderBy('ordem')->get()
            ->map(fn ($t) => [
                'id' => (int) $t->id,
                'destino' => $t->destino,
                'titulo' => (string) $t->titulo,
                'detalhe' => $t->detalhe,
                'feito' => (bool) $t->feito,
            ])->values()->all() : [];

        return Inertia::render('Associacoes/Mapa', [
            'entidades' => array_map(fn ($e) => array_diff_key($e, ['mrosc' => true]), $entidades),
            'tarefas' => $tarefas,
            'pesos' => PrioridadeDaEntidade::PESOS,
            'motivos' => PrioridadeDaEntidade::MOTIVOS,
            'aba' => $request->query('aba') === 'tarefas' ? 'tarefas' : 'entidades',
            'podeEditar' => $this->podeEditar($request),
        ]);
    }

    /** Ficha da entidade: Dados, Pesquisa de nível, Documentos, Contatos e Ativação (canvas PlatEntidade*). */
    public function entidade(Request $request, int $id, string $aba = 'dados'): Response
    {
        $this->exigirRede($request);
        $e = $this->entidades->ficha($this->empresa($request), $id, self::hoje());
        abort_if($e === null, 404);

        return Inertia::render('Associacoes/Entidade', [
            'entidade' => $e,
            'aba' => $aba,
            'niveis' => PesquisaDeNivel::NIVEIS,
            'utilidadePublica' => PesquisaDeNivel::UTILIDADE_PUBLICA,
            'cadastroEstadual' => PesquisaDeNivel::CADASTRO_ESTADUAL,
            'canais' => EntidadesDaPlataforma::CANAIS,
            'resultados' => EntidadesDaPlataforma::RESULTADOS,
            'decisoes' => PrioridadeDaEntidade::DECISOES,
            'motivos' => PrioridadeDaEntidade::MOTIVOS,
            'situacoesOportunidade' => EntidadesDaPlataforma::SITUACOES_OPORTUNIDADE,
            'oQueVai' => AtivarEntidade::oQueVai($e),
            // O Dossiê da entidade é tela própria (ADR 0477 D7); sem a rota, a aba não aparece.
            'dossieUrl' => Route::has('associacoes.mapa.dossie') ? route('associacoes.mapa.dossie', ['id' => $id]) : null,
            'temPacote' => $aba === 'ativar' ? EmpresaDaAssociacao::pacoteAssociacoes() !== null : null,
            'podeEditar' => $this->podeEditar($request),
        ]);
    }

    public function novaEntidade(Request $request): RedirectResponse
    {
        $this->exigirEdicao($request);
        $dados = $request->validate(self::regrasDados(true), self::MENSAGENS);
        $id = $this->entidades->criar($this->empresa($request), $dados);

        return redirect("/associacoes/mapa/{$id}")->with('success', 'Entidade cadastrada.');
    }

    public function salvarEntidade(Request $request, int $id): RedirectResponse
    {
        $this->exigirEdicao($request);
        $dados = $request->validate(self::regrasDados(false), self::MENSAGENS);

        return $this->naEntidade($request, $id, fn (int $biz) => $this->entidades->salvarDados($biz, $id, $dados), 'Dados salvos.');
    }

    public function proximoPasso(Request $request, int $id): RedirectResponse
    {
        $this->exigirEdicao($request);
        $dados = $request->validate(['proximo_passo' => ['nullable', 'string', 'max:1000']]);

        return $this->naEntidade($request, $id, fn (int $biz) => $this->entidades->salvarProximoPasso($biz, $id, $dados['proximo_passo'] ?? null), 'Próximo passo salvo.');
    }

    public function oportunidade(Request $request, int $id): RedirectResponse
    {
        $this->exigirEdicao($request);
        $dados = $request->validate([
            'titulo' => ['required', 'string', 'max:191'],
            'detalhe' => ['nullable', 'string', 'max:2000'],
            'situacao' => ['required', Rule::in(array_keys(EntidadesDaPlataforma::SITUACOES_OPORTUNIDADE))],
        ]);

        return $this->naEntidade($request, $id, fn (int $biz) => $this->entidades->adicionarOportunidade($biz, $id, $dados), 'Oportunidade anotada.');
    }

    public function tirarOportunidade(Request $request, int $id, string $op): RedirectResponse
    {
        $this->exigirEdicao($request);

        return $this->naEntidade($request, $id, fn (int $biz) => $this->entidades->tirarOportunidade($biz, $id, $op), 'Oportunidade tirada da lista.');
    }

    public function contato(Request $request, int $id): RedirectResponse
    {
        $this->exigirEdicao($request);
        $dados = $request->validate([
            'data' => ['required', 'date', 'before_or_equal:today'],
            'canal' => ['required', Rule::in(array_keys(EntidadesDaPlataforma::CANAIS))],
            'resultado' => ['required', Rule::in(array_keys(EntidadesDaPlataforma::RESULTADOS))],
            'texto' => ['nullable', 'string', 'max:2000'],
            'proximo_passo' => ['nullable', 'string', 'max:1000'],
        ], ['data.before_or_equal' => 'O contato não pode ter data no futuro.']);

        return $this->naEntidade($request, $id, fn (int $biz) => $this->entidades->registrarContato($biz, $id, $dados, $this->autor($request)), 'Contato registrado.');
    }

    public function documento(Request $request, int $id): RedirectResponse
    {
        $this->exigirEdicao($request);
        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:191'],
            'url' => ['required', 'url', 'max:500'],
            'tipo' => ['nullable', 'string', 'max:40'],
            'validade' => ['nullable', 'date'],
        ], ['url.url' => 'Informe o link completo, começando com https://']);

        return $this->naEntidade($request, $id, fn (int $biz) => $this->entidades->adicionarDocumento($biz, $id, $dados, $this->autor($request)), 'Documento anexado.');
    }

    public function tirarDocumento(Request $request, int $id, string $doc): RedirectResponse
    {
        $this->exigirEdicao($request);

        return $this->naEntidade($request, $id, fn (int $biz) => $this->entidades->tirarDocumento($biz, $id, $doc), 'Documento tirado da lista.');
    }

    public function pesquisa(Request $request, int $id): RedirectResponse
    {
        $this->exigirEdicao($request);
        $dados = $request->validate([
            'itens' => ['array'],
            'itens.*' => ['boolean'],
            'utilidade_publica' => ['required', Rule::in(array_keys(PesquisaDeNivel::UTILIDADE_PUBLICA))],
            'cadastro_estadual' => ['required', Rule::in(array_keys(PesquisaDeNivel::CADASTRO_ESTADUAL))],
            'recursos' => ['nullable', 'string', 'max:2000'],
            'quem_respondeu' => ['nullable', 'string', 'max:191'],
            'data' => ['required', 'date', 'before_or_equal:today'],
        ]);

        return $this->naEntidade($request, $id, fn (int $biz) => $this->entidades->salvarPesquisa($biz, $id, $dados, $this->autor($request)), 'Pesquisa salva.');
    }

    public function decisao(Request $request, int $id): RedirectResponse
    {
        $this->exigirEdicao($request);
        $dados = $request->validate(['decisao' => ['nullable', Rule::in(array_keys(PrioridadeDaEntidade::DECISOES))]]);

        return $this->naEntidade($request, $id, fn (int $biz) => $this->entidades->decidir($biz, $id, $dados['decisao'] ?? null),
            ($dados['decisao'] ?? null) === null ? 'De volta à fila.' : 'Tirada da fila.');
    }

    public function tarefaDaEntidade(Request $request, int $id): RedirectResponse
    {
        $this->exigirEdicao($request);
        $dados = $request->validate(['titulo' => ['required', 'string', 'max:255'], 'detalhe' => ['nullable', 'string', 'max:2000']]);

        return $this->naEntidade($request, $id, fn (int $biz) => $this->entidades->criarTarefa($biz, $id, $dados['titulo'], $dados['detalhe'] ?? null), 'Tarefa criada.');
    }

    /** "Ativar como cliente" (ADR 0477 D5): confirmação na tela; idempotente no serviço. */
    public function ativar(Request $request, int $id): RedirectResponse
    {
        $this->exigirEdicao($request);
        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:191'],
            'plano' => ['required', Rule::in(['associacao', 'premium'])],
            'compartilhar_diagnostico' => ['boolean'],
            'confirmado' => ['accepted'],
        ], ['confirmado.accepted' => 'Confirme antes de criar a empresa.']);
        $biz = $this->empresa($request);
        $m = $this->entidades->linha($biz, $id);
        abort_if($m === null, 404);
        if (empty($m->ativada_em) && DB::table('users')->where('email', $dados['email'])->exists()) {
            return back()->withErrors(['email' => 'Este e-mail já tem usuário no sistema.']);
        }
        try {
            $r = $this->ativador->ativar($biz, $id, $dados, (int) $request->user()->id, $this->autor($request));
        } catch (\RuntimeException $e) {
            return back()->withErrors(['ativar' => $e->getMessage()]);
        }

        return redirect("/associacoes/mapa/{$id}")->with('success', $r['novo']
            ? "Empresa da associação criada (#{$r['empresa']}). Usuário {$r['usuario']}: a senha é criada pelo \"Esqueci minha senha\" com o e-mail informado."
            : 'Esta entidade já é cliente. Nada foi criado de novo.');
    }

    /** Recebe o export (JSON) do Gerente de Associações. */
    public function importar(Request $request): RedirectResponse
    {
        $this->exigirEdicao($request);
        $request->validate(['arquivo' => ['required', 'file', 'max:5120']], ['arquivo.required' => 'Escolha o arquivo exportado do Gerente.']);
        $json = json_decode((string) file_get_contents($request->file('arquivo')->getRealPath()), true);
        if (! is_array($json) || ! isset($json['assoc'])) {
            return back()->withErrors(['arquivo' => 'Arquivo não reconhecido: esperado o export do Gerente de Associações (JSON com "assoc").']);
        }
        $r = $this->importador->importar($this->empresa($request), $json);

        return back()->with('success', "Importado: {$r['entidades']} entidades, {$r['leis']} lei(s) nova(s), {$r['tarefas']} tarefas, {$r['fichas']} ficha(s) completada(s).");
    }

    public function tarefa(Request $request, int $id): RedirectResponse
    {
        $this->exigirEdicao($request);
        $dados = $request->validate(['feito' => ['required', 'boolean']]);
        DB::table('assoc_tarefas')->where('business_id', $this->empresa($request))->where('id', $id)
            ->update(['feito' => $dados['feito'], 'updated_at' => now()]);

        return back();
    }

    /** @param callable(int): void $fazer */
    private function naEntidade(Request $request, int $id, callable $fazer, string $ok): RedirectResponse
    {
        $biz = $this->empresa($request);
        abort_if($this->entidades->linha($biz, $id) === null, 404);
        $fazer($biz);

        return back()->with('success', $ok);
    }

    /** @return array<string, mixed> */
    private static function regrasDados(bool $nova): array
    {
        return [
            'nome' => [$nova ? 'required' : 'sometimes', 'string', 'max:191'],
            'sigla' => ['nullable', 'string', 'max:40'],
            'uf' => ['nullable', 'string', 'size:2'],
            'cidade' => ['nullable', 'string', 'max:120'],
            'regiao' => ['nullable', 'string', 'max:40'],
            'cnpj' => ['nullable', 'string', 'max:18', 'regex:/^[\d.\/-]{14,18}$/'],
            'abertura' => ['nullable', 'string', 'max:10', 'regex:/^\d{4}(-\d{2}(-\d{2})?)?$/'],
            'tipo' => ['nullable', 'string', 'max:60'],
            'status' => ['nullable', 'string', 'max:40'],
            'verificacao' => ['nullable', 'string', 'max:191'],
            'lider' => ['nullable', 'string', 'max:191'],
            'telefone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:191'],
            'homens' => ['sometimes', 'boolean'],
        ];
    }

    private const MENSAGENS = [
        'cnpj.regex' => 'CNPJ com 14 números (com ou sem pontuação).',
        'abertura.regex' => 'Abertura no formato AAAA-MM-DD (ou AAAA-MM quando só se sabe o mês).',
    ];

    private function autor(Request $request): string
    {
        $u = $request->user();

        return trim((string) ($u?->first_name ?? '').' '.(string) ($u?->last_name ?? '')) ?: (string) ($u?->username ?? 'administrador');
    }

    private static function hoje(): DateTimeImmutable
    {
        return new DateTimeImmutable(now()->toDateString());
    }

    private function exigirRede(Request $request): void
    {
        abort_unless((bool) $request->user()?->can('superadmin'), 403);
    }

    private function exigirEdicao(Request $request): void
    {
        $this->exigirRede($request);
        abort_unless($this->podeEditar($request), 403);
    }

    private function empresa(Request $request): int
    {
        return (int) $request->session()->get('user.business_id');
    }

    private function podeEditar(Request $request): bool
    {
        return (bool) $request->user()?->can('superadmin');
    }
}
