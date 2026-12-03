<?php

declare(strict_types=1);

namespace Modules\Associacoes\Http\Controllers;

use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Associacoes\Entities\Assembleia;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Services\AssembleiasDaAssociacao;
use Modules\Associacoes\Services\AssociacoesAcesso;

/**
 * Assembleias da associação (ADR 0470): a tela que sai da ficha da associação.
 *
 * Associação e assembleia fora do alcance do usuário (outra empresa ou, para o representante,
 * outra associação) → 404 antes de validar, como nos documentos. Gravar exige `associacoes.editar`.
 * A ata gerada fica nos documentos da associação e abre pela rota de documentos.
 */
class AssembleiasController extends Controller
{
    public function __construct(private AssociacoesAcesso $acesso, private AssembleiasDaAssociacao $assembleias) {}

    /**
     * Assembleias da empresa da sessão ([W] 2026-12-02: cada associação é uma empresa, sem nível de
     * rede — ADR 0470 D0). Sem escolher associação: a empresa É a associação. O alcance D4 segue
     * valendo para a empresa legada que ainda guarda várias fichas.
     */
    public function indexDaEmpresa(Request $request): Response
    {
        return $this->tela($request, null);
    }

    /** Mesma tela, filtrada por uma ficha (uso interno: a ficha da associação aponta para cá). */
    public function index(Request $request, int $id): Response
    {
        return $this->tela($request, $this->associacao($request, $id));
    }

    /** Convocar na associação da empresa. Com mais de uma ficha (empresa legada), exige qual. */
    public function storeDaEmpresa(Request $request): RedirectResponse
    {
        $this->exigirEdicao($request);
        /** @var \Illuminate\Database\Eloquent\Collection<int, Associacao> $fichas */
        $fichas = $this->acesso->restringir(Associacao::query(), $request->user(), 'id')
            ->where('business_id', $this->empresa($request))->orderBy('id')->get();
        if ($fichas->isEmpty()) {
            throw ValidationException::withMessages(['assembleia' => 'Cadastre a associação desta empresa antes de convocar uma assembleia.']);
        }
        if ($fichas->count() > 1) {
            $escolhida = (int) $request->input('associacao_id', 0);
            $associacao = $fichas->firstWhere('id', $escolhida);
            if ($associacao === null) {
                throw ValidationException::withMessages(['associacao_id' => 'Escolha a associação da assembleia.']);
            }
        } else {
            $associacao = $fichas->first();
        }

        return $this->convocarEm($request, $associacao);
    }

    public function store(Request $request, int $id): RedirectResponse
    {
        $associacao = $this->associacao($request, $id);
        $this->exigirEdicao($request);

        return $this->convocarEm($request, $associacao);
    }

    private function convocarEm(Request $request, Associacao $associacao): RedirectResponse
    {
        $dados = $request->validate(AssembleiasDaAssociacao::regras(), AssembleiasDaAssociacao::mensagens());
        $a = $this->assembleias->convocar($associacao, $dados, (int) $request->user()->id);

        return $this->voltar($a, 'Assembleia convocada.');
    }

    private function tela(Request $request, ?Associacao $filtro): Response
    {
        $verId = ctype_digit((string) $request->query('ver', '')) ? (int) $request->query('ver') : null;
        /** @var \Illuminate\Database\Eloquent\Collection<int, Assembleia> $lista */
        $lista = $this->acesso->restringir(Assembleia::query(), $request->user(), 'associacao_id')
            ->where('business_id', $this->empresa($request))
            ->when($filtro !== null, fn ($q) => $q->where('associacao_id', (int) $filtro->id))
            ->with('associacao:id,nome,sigla')
            ->withCount('presencas')
            ->orderByDesc('data')->limit(200)->get();
        $aberta = $verId !== null ? $lista->firstWhere('id', $verId) : null;
        /** @var \Illuminate\Database\Eloquent\Collection<int, Associacao> $fichas */
        $fichas = $this->acesso->restringir(Associacao::query(), $request->user(), 'id')
            ->where('business_id', $this->empresa($request))->orderBy('nome')->get(['id', 'nome', 'sigla']);
        $associacao = $filtro ?? ($fichas->count() === 1 ? $fichas->first() : null);

        return Inertia::render('Associacoes/Assembleias', [
            'associacao' => $associacao === null ? null : ['id' => (int) $associacao->id, 'nome' => $associacao->nome, 'sigla' => $associacao->sigla],
            // Só a empresa legada com várias fichas precisa escolher; a da associação tem uma.
            'associacoes' => $fichas->count() > 1 ? $fichas->map(fn (Associacao $f) => ['id' => (int) $f->id, 'nome' => $f->nome])->values()->all() : [],
            'pode_editar' => $this->podeEditar($request),
            'tipos' => Assembleia::TIPOS,
            'situacoes' => Assembleia::SITUACOES,
            'assembleias' => $lista->map(fn (Assembleia $a) => $this->linha($a) + [
                'presentes' => (int) $a->getAttribute('presencas_count'),
                'associacao' => $a->associacao?->nome,
            ])->values()->all(),
            'aberta' => $aberta === null ? null : $this->linha($aberta) + [
                // US-ASSOC-029: aviso de WhatsApp pronto para copiar/abrir (o sistema não envia).
                'aviso_whatsapp' => $this->avisoWhatsApp($aberta),
                'quorum' => $this->assembleias->quorum($aberta),
                'associadas' => $this->assembleias->listaDePresenca($aberta, $request->user()),
                'confirmacoes' => $this->assembleias->confirmacoes($aberta),
                'deliberacoes' => $aberta->deliberacoes ?: array_map(
                    static fn ($i) => ['item' => $i, 'favor' => null, 'contra' => null, 'abstencao' => null, 'resultado' => 'pendente'],
                    AssembleiasDaAssociacao::itensDaPauta((string) $aberta->pauta)
                ),
            ],
            'resultados' => Assembleia::RESULTADOS,
            // Associadas ativas no alcance: base do quórum sugerido do edital (metade + 1).
            'ativas' => $this->acesso->restringir(\Modules\Associacoes\Entities\Associada::query(), $request->user())
                ->where('assoc_associadas.business_id', $this->empresa($request))
                ->when($filtro !== null, fn ($q) => $q->where('associacao_id', (int) $filtro->id))
                ->where('situacao', 'ativa')->count(),
            // US-ASSOC-029: quantas ativas autorizaram WhatsApp (o aviso da convocação é só para elas).
            'com_whatsapp' => $this->comWhatsApp($request, $filtro),
            'resumo' => [
                'convocadas' => $lista->where('situacao', 'convocada')->count(),
                'realizadas_no_ano' => $lista->where('situacao', 'realizada')->filter(fn (Assembleia $a) => $a->data->year === now()->year)->count(),
                'sem_ata' => $lista->where('situacao', 'realizada')->whereNull('ata_documento_id')->count(),
            ],
        ]);
    }
    public function presencas(Request $request, int $assembleia): RedirectResponse
    {
        $a = $this->assembleia($request, $assembleia);
        $this->exigirEdicao($request);
        $dados = $request->validate(['contact_ids' => ['present', 'array', 'max:5000'], 'contact_ids.*' => ['integer']]);
        $n = $this->tentar(fn () => $this->assembleias->marcarPresencas($a, array_map('intval', $dados['contact_ids'] ?? [])));

        return $this->voltar($a, $n === 1 ? '1 presença registrada.' : "{$n} presenças registradas.");
    }

    /** Deliberações (votos por item da pauta) — entram na ata. */
    public function deliberacoes(Request $request, int $assembleia): RedirectResponse
    {
        $a = $this->assembleia($request, $assembleia);
        $this->exigirEdicao($request);
        $dados = $request->validate([
            'itens' => ['present', 'array', 'max:50'],
            'itens.*.item' => ['required', 'string', 'max:255'],
            'itens.*.favor' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'itens.*.contra' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'itens.*.abstencao' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'itens.*.resultado' => ['nullable', \Illuminate\Validation\Rule::in(Assembleia::RESULTADOS)],
        ], ['itens.*.favor.min' => 'Voto não pode ser negativo.', 'itens.*.contra.min' => 'Voto não pode ser negativo.', 'itens.*.abstencao.min' => 'Voto não pode ser negativo.']);
        $this->tentar(fn () => $this->assembleias->salvarDeliberacoes($a, $dados['itens']));

        return $this->voltar($a, 'Deliberações salvas. Elas entram na ata.');
    }

    public function realizada(Request $request, int $assembleia): RedirectResponse
    {
        $a = $this->assembleia($request, $assembleia);
        $this->exigirEdicao($request);
        $this->tentar(fn () => $this->assembleias->realizar($a));

        return $this->voltar($a, 'Assembleia registrada como realizada. Agora dá para gerar a ata.');
    }

    public function cancelar(Request $request, int $assembleia): RedirectResponse
    {
        $a = $this->assembleia($request, $assembleia);
        $this->exigirEdicao($request);
        $this->tentar(fn () => $this->assembleias->cancelar($a));

        return $this->voltar($a, 'Assembleia cancelada.');
    }

    public function ata(Request $request, int $assembleia): RedirectResponse
    {
        $a = $this->assembleia($request, $assembleia);
        $this->exigirEdicao($request);
        $this->tentar(fn () => $this->assembleias->gerarAta($a, $request->user()));

        return $this->voltar($a, 'Ata gerada e guardada nos documentos da associação.');
    }

    /** @return array<string, mixed> */
    private function linha(Assembleia $a): array
    {
        return [
            'id' => (int) $a->id,
            'tipo' => $a->tipo,
            'data' => $a->data->format('Y-m-d\TH:i'),
            'local' => $a->local,
            'pauta' => $a->pauta,
            'edital_publicado_em' => $a->edital_publicado_em?->toDateString(),
            'avisar_whatsapp' => (bool) $a->avisar_whatsapp,
            'mostrar_no_portal' => (bool) $a->mostrar_no_portal,
            'situacao' => $a->situacao,
            'ata_url' => $a->ata_documento_id !== null ? "/associacoes/documentos/{$a->ata_documento_id}/arquivo" : null,
        ];
    }

    /**
     * Mensagem e link wa.me da convocação, quando a chave "Avisar por WhatsApp" está ligada e a
     * assembleia ainda está convocada. Envio automático não existe: a tela diz isso.
     *
     * @return array{mensagem: string, link: string}|null
     */
    private function avisoWhatsApp(Assembleia $a): ?array
    {
        if (! $a->avisar_whatsapp || $a->situacao !== 'convocada') {
            return null;
        }
        $nome = (string) (Associacao::query()->where('business_id', (int) $a->business_id)->whereKey((int) $a->associacao_id)->value('nome') ?? '');
        $mensagem = AssembleiasDaAssociacao::mensagemWhatsApp($a, $nome);

        return ['mensagem' => $mensagem, 'link' => 'https://wa.me/?text='.rawurlencode($mensagem)];
    }

    /** Associadas ativas no alcance que autorizaram WhatsApp (consentimento vigente). */
    private function comWhatsApp(Request $request, ?Associacao $filtro): int
    {
        $ids = $this->acesso->restringir(\Modules\Associacoes\Entities\Associada::query(), $request->user())
            ->where('assoc_associadas.business_id', $this->empresa($request))
            ->when($filtro !== null, fn ($q) => $q->where('associacao_id', (int) $filtro->id))
            ->where('situacao', 'ativa')->pluck('assoc_associadas.id')->map('intval')->values()->all();

        return $ids === [] ? 0 : count(app(\Modules\Associacoes\Services\Consentimentos::class)
            ->comVigente($this->empresa($request), $ids, \Modules\Associacoes\Services\Consentimentos::WHATSAPP));
    }

    /** Associação no alcance do usuário (empresa + D4); fora → 404. */
    private function associacao(Request $request, int $id): Associacao
    {
        /** @var Associacao $a */
        $a = $this->acesso->restringir(Associacao::query(), $request->user(), 'id')
            ->where('business_id', $this->empresa($request))->findOrFail($id);

        return $a;
    }

    /** Assembleia no alcance do usuário (empresa + associação, D4); fora → 404. */
    private function assembleia(Request $request, int $id): Assembleia
    {
        /** @var Assembleia $a */
        $a = $this->acesso->restringir(Assembleia::query(), $request->user(), 'associacao_id')
            ->where('business_id', $this->empresa($request))->findOrFail($id);

        return $a;
    }

    /**
     * Regra de negócio recusada vira erro de formulário (422), não 500.
     *
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    private function tentar(callable $fn): mixed
    {
        try {
            return $fn();
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['assembleia' => $e->getMessage()]);
        }
    }

    private function voltar(Assembleia $a, string $msg): RedirectResponse
    {
        return redirect()->to("/associacoes/assembleias?ver={$a->id}")->with('success', $msg);
    }

    private function empresa(Request $request): int
    {
        return (int) $request->session()->get('user.business_id');
    }

    private function podeEditar(Request $request): bool
    {
        $u = $request->user();

        return (bool) ($u?->can(AssociacoesAcesso::PERMISSAO_EDITAR) || $u?->can('superadmin'));
    }

    private function exigirEdicao(Request $request): void
    {
        abort_unless($this->podeEditar($request), 403);
    }
}