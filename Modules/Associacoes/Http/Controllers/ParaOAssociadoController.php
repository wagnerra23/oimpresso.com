<?php

declare(strict_types=1);

namespace Modules\Associacoes\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Entities\ParceiroExame;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\AulasEmGrupo;
use Modules\Associacoes\Services\DescontosDaAssociacao;
use Modules\Associacoes\Services\TabelaDoParceiro;
use Modules\Associacoes\Entities\Voucher;
use Modules\Associacoes\Services\VouchersDosParceiros;

/**
 * "Para o associado" — o que a associação oferece no app: exames com desconto dos parceiros
 * (US-ASSOC-044) e aulas em grupo do Premium (US-ASSOC-046), com a avaliação que libera a primeira aula,
 * e os pedidos de voucher dos parceiros que exigem aprovação (US-ASSOC-048).
 *
 * Empresa da sessão (ADR 0093) e alcance D4 (`AssociacoesAcesso::restringir`) em toda consulta;
 * registro fora do alcance → 404 antes de validar; gravar exige `associacoes.editar`. A associação vê
 * aulas só em número (inscritos), nunca quem se inscreveu (ADR 0483 D3.3).
 */
class ParaOAssociadoController extends Controller
{
    public function __construct(
        private readonly AssociacoesAcesso $acesso,
        private readonly DescontosDaAssociacao $descontos,
        private readonly AulasEmGrupo $aulas,
        private readonly VouchersDosParceiros $vouchers,
        private readonly TabelaDoParceiro $tabela,
    ) {}

    public function index(Request $request): Response
    {
        $fichas = $this->fichas($request);
        $biz = $this->empresa($request);
        $ids = $fichas->pluck('id')->map(fn ($v) => (int) $v)->all();
        $premium = $fichas->contains(fn (Associacao $f) => $f->getAttribute('plano') === 'premium');

        return Inertia::render('Associacoes/ParaOAssociado', [
            'associacoes' => $fichas->map(fn (Associacao $f) => ['id' => (int) $f->id, 'nome' => $f->nome, 'premium' => $f->getAttribute('plano') === 'premium'])->values()->all(),
            'pode_editar' => $this->podeEditar($request),
            'premium' => $premium,
            'max_vagas' => AulasEmGrupo::MAX_VAGAS,
            'aviso_descontos' => DescontosDaAssociacao::AVISO,
            // Duas consultas com lista: deferidas (Inertia::defer padrão).
            'parceiros' => Inertia::defer(fn () => $this->comVouchers($biz, $this->descontos->daAssociacao($biz, $ids))),
            'vouchers_pendentes' => Inertia::defer(fn () => $this->vouchers->pendentes($biz, $ids)),
            'aulas' => Inertia::defer(fn () => $premium ? $this->aulas->daAssociacao($biz, $ids) : []),
            // Para registrar a avaliação que libera a 1ª aula: os associados ativos da própria associação.
            'para_avaliar' => Inertia::defer(fn () => $premium ? $this->paraAvaliar($request, $biz) : []),
        ]);
    }

    public function salvarParceiro(Request $request, ?int $parceiro = null): RedirectResponse
    {
        $atual = $parceiro !== null ? $this->parceiro($request, $parceiro) : null;
        $this->exigirEdicao($request);
        $associacao = $atual !== null
            ? $this->associacaoPorId($request, (int) $atual->associacao_id)
            : $this->associacaoDoPedido($request);
        $dados = $request->validate(DescontosDaAssociacao::regras(), DescontosDaAssociacao::mensagens());
        $this->descontos->salvar($associacao, $dados, (int) $request->user()->id, $atual);

        return back()->with('success', $atual ? 'Parceiro atualizado.' : 'Parceiro cadastrado. Ele aparece em "Descontos com parceiros" no app.');
    }

    /** Prévia da tabela colada (US-ASSOC-050): o que cria, o que atualiza (preço antes → depois) e os erros. Não grava. */
    public function previaTabela(Request $request): JsonResponse
    {
        $this->exigirEdicao($request);
        $associacao = $this->associacaoDoPedido($request);
        $d = $request->validate(self::regrasTabela(), self::mensagensTabela());

        return response()->json($this->tabela->previa($associacao, (string) $d['parceiro'], (string) $d['tabela']));
    }

    /** Grava a tabela colada. Relê o texto no servidor; com qualquer linha errada, não grava nada. */
    public function gravarTabela(Request $request): RedirectResponse
    {
        $this->exigirEdicao($request);
        $associacao = $this->associacaoDoPedido($request);
        $d = $request->validate(self::regrasTabela(), self::mensagensTabela());
        $r = $this->tabela->gravar($associacao, trim((string) $d['parceiro']), (string) ($d['tipo'] ?? 'consulta'), (bool) ($d['exige_aprovacao'] ?? false), (string) $d['tabela'], (int) $request->user()->id);
        if ($r['erros'] !== []) {
            throw ValidationException::withMessages(['tabela' => $r['erros'][0]]);
        }

        return back()->with('success', "Tabela gravada: {$r['criados']} novos, {$r['atualizados']} atualizados.");
    }

    /** @return array<string, mixed> */
    private static function regrasTabela(): array
    {
        return [
            'parceiro' => ['required', 'string', 'max:191'],
            'tipo' => ['sometimes', 'in:exame,consulta'],
            'exige_aprovacao' => ['sometimes', 'boolean'],
            'tabela' => ['required', 'string', 'max:60000'],
        ];
    }

    /** @return array<string, string> */
    private static function mensagensTabela(): array
    {
        return [
            'parceiro.required' => 'Informe o parceiro (laboratório, clínica).',
            'tipo.in' => 'Escolha exame ou consulta.',
            'tabela.required' => 'Cole a tabela: procedimento, preço da associação e, se quiser, preço particular.',
        ];
    }

    /** Aprova o voucher pendente: ele fica liberado e vale por {@see VouchersDosParceiros::VALIDADE_DIAS} dias. */
    public function aprovarVoucher(Request $request, int $voucher): RedirectResponse
    {
        $v = $this->voucher($request, $voucher);
        $this->exigirEdicao($request);
        try {
            $this->vouchers->aprovar($v, (int) $request->user()->id);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['voucher' => $e->getMessage()]);
        }

        return back()->with('success', 'Voucher aprovado. O associado já pode imprimir.');
    }

    /** Recusa o voucher pendente, com o motivo que o associado vê no app. */
    public function recusarVoucher(Request $request, int $voucher): RedirectResponse
    {
        $v = $this->voucher($request, $voucher);
        $this->exigirEdicao($request);
        $d = $request->validate(['motivo' => ['required', 'string', 'max:255']], ['motivo.required' => 'Escreva o motivo: o associado vê no app.']);
        try {
            $this->vouchers->recusar($v, (string) $d['motivo'], (int) $request->user()->id);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['voucher' => $e->getMessage()]);
        }

        return back()->with('success', 'Pedido recusado.');
    }

    public function criarAula(Request $request): RedirectResponse
    {
        $this->exigirEdicao($request);
        $associacao = $this->associacaoDoPedido($request);
        $dados = $request->validate(AulasEmGrupo::regras(), AulasEmGrupo::mensagens());
        try {
            $this->aulas->criar($associacao, $dados, (int) $request->user()->id);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['inicio' => $e->getMessage()]);
        }

        return back()->with('success', 'Aula marcada.');
    }

    /** A fisioterapeuta avaliou o associado: libera a primeira aula (ADR 0486 D1.3). Só a data. */
    public function avaliacao(Request $request, int $id): RedirectResponse
    {
        $query = Associada::query()->where('assoc_associadas.business_id', $this->empresa($request));
        $this->acesso->restringir($query, $request->user());
        /** @var Associada $associada */
        $associada = $query->findOrFail($id);
        $this->exigirEdicao($request);
        $d = $request->validate(['avaliada_em' => ['required', 'date', 'before_or_equal:today']], [
            'avaliada_em.required' => 'Informe a data da avaliação.',
            'avaliada_em.before_or_equal' => 'A avaliação não pode ser no futuro.',
        ]);
        $this->aulas->registrarAvaliacao($associada, (string) $d['avaliada_em'], (int) $request->user()->id);

        return back()->with('success', 'Avaliação registrada. A pessoa já pode entrar nas aulas.');
    }

    /** @return list<array{id: int, nome: string, avaliada: bool}> */
    private function paraAvaliar(Request $request, int $biz): array
    {
        // Na empresa da plataforma o nome de associado não aparece (ADR 0469): a lista fica vazia.
        if ($this->acesso->ehEmpresaDaPlataforma($biz)) {
            return [];
        }
        $q = Associada::query()->where('assoc_associadas.business_id', $biz)->where('situacao', 'ativa')->with('contato:id,name');
        $this->acesso->restringir($q, $request->user());
        $lista = $q->limit(500)->get();
        $avaliadas = \Modules\Associacoes\Entities\AulaAvaliacao::query()->where('business_id', $biz)
            ->whereIn('associada_id', $lista->pluck('id'))->pluck('associada_id')->map(fn ($v) => (int) $v)->all();

        return $lista->map(fn (Associada $a) => [
            'id' => (int) $a->id,
            'nome' => (string) $a->contato?->getAttribute('name'),
            'avaliada' => in_array((int) $a->id, $avaliadas, true),
        ])->sortBy('nome')->values()->all();
    }

    /**
     * @param list<array<string, mixed>> $parceiros
     * @return list<array<string, mixed>>
     */
    private function comVouchers(int $biz, array $parceiros): array
    {
        $ids = array_map(fn ($p) => (int) $p['id'], $parceiros);
        $n = $this->vouchers->liberadosPorParceiro($biz, $ids);
        $u = $this->vouchers->usadosPorParceiro($biz, $ids);

        return array_map(fn ($p) => $p + ['vouchers_liberados' => $n[(int) $p['id']] ?? 0, 'vouchers_usados' => $u[(int) $p['id']] ?? 0], $parceiros);
    }

    /** Voucher da empresa da sessão e no alcance do usuário; fora disso, 404 antes de validar. */
    private function voucher(Request $request, int $id): Voucher
    {
        /** @var Voucher $v */
        $v = $this->acesso->restringir(Voucher::query(), $request->user())
            ->where('business_id', $this->empresa($request))->findOrFail($id);

        return $v;
    }

    private function parceiro(Request $request, int $id): ParceiroExame
    {
        /** @var ParceiroExame $p */
        $p = $this->acesso->restringir(ParceiroExame::query(), $request->user())
            ->where('business_id', $this->empresa($request))->findOrFail($id);

        return $p;
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, Associacao> */
    private function fichas(Request $request): \Illuminate\Database\Eloquent\Collection
    {
        /** @var \Illuminate\Database\Eloquent\Collection<int, Associacao> $f */
        $f = $this->acesso->restringir(Associacao::query(), $request->user(), 'id')
            ->where('business_id', $this->empresa($request))->orderBy('nome')->get(['id', 'nome', 'plano', 'business_id']);

        return $f;
    }

    private function associacaoDoPedido(Request $request): Associacao
    {
        $fichas = $this->fichas($request);
        if ($fichas->isEmpty()) {
            throw ValidationException::withMessages(['associacao_id' => 'Cadastre a associação desta empresa antes.']);
        }
        $id = $fichas->count() === 1 ? (int) $fichas->first()->id : (int) $request->input('associacao_id', 0);
        if ($fichas->firstWhere('id', $id) === null) {
            throw ValidationException::withMessages(['associacao_id' => 'Escolha a associação.']);
        }

        return $this->associacaoPorId($request, $id);
    }

    private function associacaoPorId(Request $request, int $id): Associacao
    {
        /** @var Associacao */
        return Associacao::query()->where('business_id', $this->empresa($request))->findOrFail($id);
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
