<?php

declare(strict_types=1);

namespace Modules\Captacao\Http\Controllers;

use App\Contact;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Arquivos\Services\VaultEncryptionService;
use Modules\Captacao\Entities\Etapa;
use Modules\Captacao\Entities\Exigencia;
use Modules\Captacao\Entities\Projeto;
use Modules\Captacao\Services\CaptacaoAcesso;
use Modules\Captacao\Services\GestaoDoProjeto;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Gestão do projeto de captação (ADR 0470): a página do projeto, com cronograma de etapas,
 * checklist das exigências do edital e o caminho para a prestação de contas.
 *
 * Projeto, etapa ou exigência de outra empresa — ou etapa de outro projeto — responde 404 antes
 * de validar. O responsável da etapa é contato da MESMA empresa (a FK sozinha aceitaria o de
 * outra). Gravar exige `captacao.editar`. O documento sai só por esta rota, `nosniff` e `private`.
 */
class GestaoDoProjetoController extends Controller
{
    public const ABAS = ['etapas', 'exigencias', 'prestacao'];

    public function __construct(private GestaoDoProjeto $gestao) {}

    public function show(Request $request, int $id): Response
    {
        $p = $this->projeto($request, $id);
        $p->load('fonte:id,nome,tipo,inscricao_ate');
        $aba = in_array($request->query('aba'), self::ABAS, true) ? (string) $request->query('aba') : 'etapas';

        $etapas = Etapa::query()->where('business_id', (int) $p->business_id)->where('projeto_id', (int) $p->id)
            ->orderBy('ordem')->orderBy('id')->get();
        $exigencias = Exigencia::query()->where('business_id', (int) $p->business_id)->where('projeto_id', (int) $p->id)
            ->orderByDesc('obrigatoria')->orderBy('id')->get();
        $nomes = $this->nomesContatos(array_values(array_unique(array_filter([
            $p->lider_contact_id !== null ? (int) $p->lider_contact_id : null,
            ...$etapas->pluck('responsavel_contact_id')->filter()->map('intval')->all(),
        ]))));
        $resumo = $this->gestao->resumos((int) $p->business_id, [(int) $p->id])[(int) $p->id] ?? null;

        return Inertia::render('Captacao/Projeto', [
            'aba' => $aba,
            'pode_editar' => $this->podeEditar($request),
            'dias_urgente' => GestaoDoProjeto::DIAS_URGENTE,
            'projeto' => ProjetosController::gestao($p, $resumo) + [
                'id' => (int) $p->id,
                'titulo' => $p->titulo,
                'objetivo' => $p->objetivo,
                'proponente_nome' => $p->proponente_nome,
                'proponente_cnpj' => $p->proponente_cnpj,
                'lider' => $p->lider_contact_id !== null ? ($nomes[(int) $p->lider_contact_id] ?? null) : null,
                'fonte' => $p->fonte?->nome,
                'fonte_id' => $p->fonte_id !== null ? (int) $p->fonte_id : null,
                'tipo' => $p->tipo,
                'instrumento' => $p->instrumento,
                'numero_termo' => $p->numero_termo,
                'area' => $p->area,
                'situacao' => $p->situacao,
                'situacao_desde' => $p->situacao_desde?->toDateString(),
                'valor_solicitado' => $p->valor_solicitado !== null ? (float) $p->valor_solicitado : null,
                'valor_aprovado' => $p->valor_aprovado !== null ? (float) $p->valor_aprovado : null,
                'prazo_inscricao' => ($p->prazo_inscricao ?? $p->fonte?->inscricao_ate)?->toDateString(),
                'execucao_inicio' => $p->execucao_inicio?->toDateString(),
                'execucao_fim' => $p->execucao_fim?->toDateString(),
                'prestacao_contas_ate' => $p->prestacao_contas_ate?->toDateString(),
                'prestacao_entregue_em' => $p->prestacao_entregue_em?->toDateString(),
                'prestacao_url' => '/captacao/prestacao?projeto='.$p->id,
            ],
            'etapas' => $etapas->map(fn (Etapa $e) => [
                'id' => (int) $e->id,
                'titulo' => $e->titulo,
                'responsavel_contact_id' => $e->responsavel_contact_id !== null ? (int) $e->responsavel_contact_id : null,
                'responsavel' => $e->responsavel_contact_id !== null ? ($nomes[(int) $e->responsavel_contact_id] ?? null) : null,
                'prazo' => $e->prazo?->toDateString(),
                'concluida_em' => $e->concluida_em?->toDateString(),
                'ordem' => (int) $e->ordem,
            ])->values()->all(),
            'exigencias' => $exigencias->map(fn (Exigencia $x) => [
                'id' => (int) $x->id,
                'descricao' => $x->descricao,
                'obrigatoria' => (bool) $x->obrigatoria,
                'atendida_em' => $x->atendida_em?->toDateString(),
                'documento_url' => $x->arquivo_id !== null ? "/captacao/projetos/{$p->id}/exigencias/{$x->id}/documento" : null,
            ])->values()->all(),
            // Exigências "dos documentos da associação" (protótipo CaptExigencias): só leitura, com a
            // validade de lá. Cada associação é uma empresa (ADR 0470 D0): os documentos da empresa.
            'documentos_associacao' => $this->documentosDaAssociacao((int) $p->business_id),
        ]);
    }

    /**
     * Documentos da associação da empresa, na lista (não retirados), sem caminho de disco.
     * O Associacoes é opcional para a Captação: sem a tabela, a lista vem vazia.
     *
     * @return list<array<string, mixed>>
     */
    private function documentosDaAssociacao(int $biz): array
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('assoc_documentos')) {
            return [];
        }
        $hoje = now()->toDateString();

        // Dono é o Associacoes: lido pelo Model dele (D5 · ADR 0485). `toBase()` mantém as linhas
        // cruas de antes (validade como texto) e a empresa vai explícita, sem depender da sessão.
        return \Modules\Associacoes\Entities\DocumentoAssociacao::withoutGlobalScopes() // SUPERADMIN: empresa explícita logo abaixo (Tier 0).
            ->where('business_id', $biz)->whereNull('removido_em')
            ->orderBy('tipo')->orderByDesc('enviado_em')->limit(100)
            ->toBase()
            ->get(['id', 'tipo', 'descricao', 'validade'])
            ->map(fn ($d) => [
                'id' => (int) $d->id,
                'tipo' => (string) $d->tipo,
                'descricao' => $d->descricao,
                'validade' => $d->validade,
                'vencido' => $d->validade !== null && (string) $d->validade < $hoje,
                'url' => "/associacoes/documentos/{$d->id}/arquivo",
            ])->values()->all();
    }
    // ── etapas ─────────────────────────────────────────────────────────────

    public function etapaStore(Request $request, int $id): RedirectResponse
    {
        $p = $this->projeto($request, $id);
        $this->exigirEdicao($request);
        $dados = $request->validate($this->regrasEtapa($request), $this->mensagensEtapa());
        $this->gestao->novaEtapa($p, $dados, (int) $request->user()->id);

        return $this->voltar($p, 'etapas', 'Etapa incluída no cronograma.');
    }

    public function etapaUpdate(Request $request, int $id, int $etapa): RedirectResponse
    {
        $p = $this->projeto($request, $id);
        $e = $this->etapa($p, $etapa);
        $this->exigirEdicao($request);
        $dados = $request->validate($this->regrasEtapa($request), $this->mensagensEtapa());
        $e->fill([
            'titulo' => trim((string) $dados['titulo']),
            'responsavel_contact_id' => $dados['responsavel_contact_id'] ?? null,
            'prazo' => $dados['prazo'] ?? null,
        ])->save();

        return $this->voltar($p, 'etapas', 'Etapa atualizada.');
    }

    public function etapaConcluir(Request $request, int $id, int $etapa): RedirectResponse
    {
        $p = $this->projeto($request, $id);
        $e = $this->etapa($p, $etapa);
        $this->exigirEdicao($request);
        $dados = $request->validate(['concluida' => ['required', 'boolean']]);
        $this->gestao->concluir($e, (bool) $dados['concluida']);

        return $this->voltar($p, 'etapas', (bool) $dados['concluida'] ? 'Etapa concluída.' : 'Etapa reaberta.');
    }

    public function etapaOrdem(Request $request, int $id): RedirectResponse
    {
        $p = $this->projeto($request, $id);
        $this->exigirEdicao($request);
        $dados = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:200'], 'ids.*' => ['integer']]);
        if (! $this->gestao->reordenar($p, $dados['ids'])) {
            return back()->withErrors(['ids' => 'A nova ordem precisa ter todas as etapas deste projeto, uma vez cada.']);
        }

        return $this->voltar($p, 'etapas', 'Ordem das etapas salva.');
    }

    // ── exigências do edital ────────────────────────────────────────────────

    public function exigenciaStore(Request $request, int $id): RedirectResponse
    {
        $p = $this->projeto($request, $id);
        $this->exigirEdicao($request);
        $dados = $request->validate($this->regrasExigencia(), $this->mensagensExigencia());
        $this->gestao->novaExigencia($p, $dados, (int) $request->user()->id);

        return $this->voltar($p, 'exigencias', 'Exigência incluída no checklist.');
    }

    public function exigenciaUpdate(Request $request, int $id, int $exigencia): RedirectResponse
    {
        $p = $this->projeto($request, $id);
        $x = $this->exigencia($p, $exigencia);
        $this->exigirEdicao($request);
        $dados = $request->validate($this->regrasExigencia(), $this->mensagensExigencia());
        $x->fill(['descricao' => trim((string) $dados['descricao']), 'obrigatoria' => (bool) ($dados['obrigatoria'] ?? true)])->save();

        return $this->voltar($p, 'exigencias', 'Exigência atualizada.');
    }

    public function exigenciaAtender(Request $request, int $id, int $exigencia): RedirectResponse
    {
        $p = $this->projeto($request, $id);
        $x = $this->exigencia($p, $exigencia);
        $this->exigirEdicao($request);
        $dados = $request->validate(['atendida' => ['required', 'boolean']]);
        $this->gestao->atender($x, (bool) $dados['atendida']);

        return $this->voltar($p, 'exigencias', (bool) $dados['atendida'] ? 'Exigência marcada como atendida.' : 'Exigência voltou a pendente.');
    }

    public function exigenciaDocumento(Request $request, int $id, int $exigencia): RedirectResponse
    {
        $p = $this->projeto($request, $id);
        $x = $this->exigencia($p, $exigencia);
        $this->exigirEdicao($request);
        $request->validate([
            'arquivo' => ['bail', 'required', 'file', 'mimes:jpg,jpeg,png,webp,pdf',
                'mimetypes:'.implode(',', array_keys(GestaoDoProjeto::MIMES)), 'max:'.GestaoDoProjeto::MAX_KB],
        ], [
            'arquivo.required' => 'Escolha o documento: PDF ou foto.',
            'arquivo.mimes' => 'Use PDF, ou foto JPG, PNG ou WebP.',
            'arquivo.mimetypes' => 'Use PDF, ou foto JPG, PNG ou WebP.',
            'arquivo.max' => 'O arquivo passa de 10 MB.',
        ]);
        $this->gestao->anexar($x, $request->file('arquivo'));

        return $this->voltar($p, 'exigencias', 'Documento anexado. A exigência está atendida.');
    }

    public function exigenciaArquivo(Request $request, int $id, int $exigencia, VaultEncryptionService $vault): HttpResponse
    {
        $p = $this->projeto($request, $id);
        $x = $this->exigencia($p, $exigencia);
        $arquivo = $this->gestao->arquivo($x);
        abort_if($arquivo === null, 404);

        $discoNome = (string) ($arquivo->disk ?: config('arquivos.disk_default', 'local'));
        $disco = Storage::disk($discoNome);
        abort_unless($disco->exists((string) $arquivo->storage_path), 404);
        $conteudo = $arquivo->encrypted
            ? $vault->getDecrypted($discoNome, (string) $arquivo->storage_path)
            : $disco->get((string) $arquivo->storage_path);
        abort_if($conteudo === null, 404);
        $ext = GestaoDoProjeto::MIMES[(string) $arquivo->mime_type] === 'pdf' ? 'pdf' : (pathinfo((string) $arquivo->storage_path, PATHINFO_EXTENSION) ?: 'bin');

        return response($conteudo, 200, [
            'Content-Type' => (string) $arquivo->mime_type,
            'Content-Disposition' => 'inline; filename="exigencia-'.$x->id.'.'.$ext.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
    /** A declaração do art. 39 (MROSC) em PDF, preenchida com os dados da associação, para conferir. */
    public function declaracaoArt39(Request $request, int $id, \Modules\Captacao\Services\DeclaracaoArt39 $declaracao): HttpResponse
    {
        $p = $this->projeto($request, $id);

        return response($declaracao->pdf($p), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="declaracao-art39-projeto-'.$p->id.'.pdf"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** "Gerar pelo modelo" (canvas CaptAnexar): gera a declaração do art. 39 e anexa à exigência. */
    public function exigenciaArt39(Request $request, int $id, int $exigencia, \Modules\Captacao\Services\DeclaracaoArt39 $declaracao): RedirectResponse
    {
        $p = $this->projeto($request, $id);
        $x = $this->exigencia($p, $exigencia);
        $this->exigirEdicao($request);
        $declaracao->anexar($p, $x);

        return $this->voltar($p, 'exigencias', 'Declaração do art. 39 gerada e anexada. Confira e assine.');
    }

    // ── apoio ──────────────────────────────────────────────────────────────

    /** Projeto da empresa da sessão; de outra empresa → 404. */
    private function projeto(Request $request, int $id): Projeto
    {
        /** @var Projeto $p */
        $p = Projeto::query()->where('business_id', $this->empresa($request))->findOrFail($id);

        return $p;
    }

    /** Etapa do projeto (e da empresa dele); de outro projeto → 404. */
    private function etapa(Projeto $p, int $id): Etapa
    {
        /** @var Etapa $e */
        $e = Etapa::query()->where('business_id', (int) $p->business_id)->where('projeto_id', (int) $p->id)->findOrFail($id);

        return $e;
    }

    /** Exigência do projeto (e da empresa dele); de outro projeto → 404. */
    private function exigencia(Projeto $p, int $id): Exigencia
    {
        /** @var Exigencia $x */
        $x = Exigencia::query()->where('business_id', (int) $p->business_id)->where('projeto_id', (int) $p->id)->findOrFail($id);

        return $x;
    }

    /** @return array<string, mixed> */
    private function regrasEtapa(Request $request): array
    {
        return [
            'titulo' => ['required', 'string', 'min:2', 'max:191'],
            // O responsável é contato da empresa da sessão: a FK sozinha aceitaria o de outra (ADR 0093).
            'responsavel_contact_id' => ['nullable', 'integer',
                Rule::exists('contacts', 'id')->where('business_id', $this->empresa($request))->whereNull('deleted_at')],
            'prazo' => ['nullable', 'date'],
        ];
    }

    /** @return array<string, string> */
    private function mensagensEtapa(): array
    {
        return [
            'titulo.required' => 'Diga o que é a etapa.',
            'titulo.min' => 'Diga o que é a etapa.',
            'responsavel_contact_id.exists' => 'O responsável precisa ser um contato desta empresa.',
            'prazo.date' => 'Prazo inválido.',
        ];
    }

    /** @return array<string, mixed> */
    private function regrasExigencia(): array
    {
        return [
            'descricao' => ['required', 'string', 'min:3', 'max:255'],
            'obrigatoria' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    private function mensagensExigencia(): array
    {
        return [
            'descricao.required' => 'Diga qual documento o edital pede.',
            'descricao.min' => 'Diga qual documento o edital pede.',
        ];
    }

    /** @param list<int> $ids @return array<int, string> */
    private function nomesContatos(array $ids): array
    {
        return $ids === [] ? [] : Contact::query()->whereIn('id', $ids)->pluck('name', 'id')->map(fn ($n) => (string) $n)->all();
    }

    private function voltar(Projeto $p, string $aba, string $msg): RedirectResponse
    {
        return redirect()->to("/captacao/projetos/{$p->id}?aba={$aba}")->with('success', $msg);
    }

    private function empresa(Request $request): int
    {
        return (int) $request->session()->get('user.business_id');
    }

    private function podeEditar(Request $request): bool
    {
        $u = $request->user();

        return (bool) ($u?->can(CaptacaoAcesso::PERMISSAO_EDITAR) || $u?->can('superadmin'));
    }

    private function exigirEdicao(Request $request): void
    {
        abort_unless($this->podeEditar($request), 403);
    }
}