<?php

declare(strict_types=1);

namespace Modules\Associacoes\Http\Controllers;

use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\Consentimentos;
use Modules\Associacoes\Services\MensalidadesDaAssociada;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Mensalidades da associação (ADR 0470 · canvas AssocMensalidades e CelularMensalidades).
 *
 * Cada linha é a associada com os títulos de mensalidade dela no Financeiro da empresa (cada
 * associação é uma empresa — D0). Nada de razão próprio: KPIs, situação e "marcar como pago" leem e
 * escrevem no Financeiro; "suspender" pausa a assinatura na Cobrança Recorrente.
 * Alcance: a empresa da sessão e, na empresa da plataforma (legado com várias fichas), só as
 * associações que o usuário representa (AssociacoesAcesso::restringir). Gravar exige `associacoes.editar`.
 */
class MensalidadesController extends Controller
{
    public const FILTROS = ['inadimplentes', 'em_dia', 'sem_mensalidade'];

    public const ACOES = ['segunda_via', 'pagar', 'suspender'];

    public function __construct(
        private readonly AssociacoesAcesso $acesso,
        private readonly MensalidadesDaAssociada $mensalidades,
        private readonly Consentimentos $consentimentos,
    ) {}

    public function index(Request $request): Response
    {
        $mes = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('mes', '')) ? (string) $request->query('mes') : now()->format('Y-m');
        $filtro = in_array($request->query('situacao'), self::FILTROS, true) ? (string) $request->query('situacao') : '';
        $q = trim((string) $request->query('q', ''));
        [$linhas, $kpis] = $this->montar($request, $mes);
        if ($filtro !== '') {
            $quer = $filtro === 'inadimplentes' ? 'atrasada' : $filtro;
            $linhas = array_values(array_filter($linhas, fn ($l) => $l['situacao'] === $quer));
        }
        if ($q !== '') {
            $linhas = array_values(array_filter($linhas, fn ($l) => mb_stripos($l['nome'], $q) !== false));
        }
        $ficha = $this->fichaDaEmpresa($request);

        return Inertia::render('Associacoes/Mensalidades', [
            'filtros' => ['mes' => $mes, 'situacao' => $filtro, 'q' => $q],
            'meses' => collect(range(0, 11))->map(fn ($i) => now()->startOfMonth()->subMonths($i)->format('Y-m'))->all(),
            'pode_editar' => $this->podeEditar($request),
            'regra' => $ficha === null ? null : [
                'associacao_id' => (int) $ficha->id,
                'valor' => $ficha->mensalidade_valor !== null ? (float) $ficha->mensalidade_valor : null,
                'dia' => $ficha->mensalidade_dia !== null ? (int) $ficha->mensalidade_dia : null,
                'conta_id' => $ficha->mensalidade_conta_id !== null ? (int) $ficha->mensalidade_conta_id : null,
                'auto' => (bool) $ficha->mensalidade_auto,
            ],
            // US-ASSOC-029 (canvas AssocVazios): sem conta no Financeiro, a tela avisa antes do "Marcar como pago".
            'tem_conta' => $this->mensalidades->contasDoFinanceiro($this->empresa($request)) !== [],
            'kpis' => $kpis,
            'linhas' => $linhas,
        ]);
    }

    /** "Gerar mensalidades do mês": gera para toda associada ativa que ainda não tem (idempotente). */
    public function gerarMes(Request $request): RedirectResponse
    {
        $this->exigirEdicao($request);
        $gerou = 0;
        $falhas = [];
        foreach ($this->associadasAtivas($request) as $a) {
            try {
                $r = $this->mensalidades->gerar($a);
                $gerou += $r['titulos'] > 0 ? 1 : 0;
            } catch (DomainException $e) {
                $falhas[$e->getMessage()] = true;
            }
        }
        if ($gerou === 0 && $falhas !== []) {
            throw ValidationException::withMessages(['mensalidade' => (string) array_key_first($falhas)]);
        }

        return back()->with('success', $gerou === 1 ? 'Mensalidade gerada para 1 associada.' : "Mensalidades geradas para {$gerou} associadas.");
    }
    /**
     * Ações em lote da BulkBar: 2ª via, marcar como pago (baixa no Financeiro) e suspender.
     *
     * TODO(2ª via): o envio ainda não está ligado. Não há canal pronto para mandar a cobrança da
     * associada (o WhatsApp do sistema não tem modelo de cobrança da Associação, e o título não tem
     * boleto/PIX próprio sem conta do Inter). Hoje a ação só registra o pedido no log e avisa na
     * tela; ligar o canal é lote próprio.
     */
    public function lote(Request $request): RedirectResponse
    {
        $this->exigirEdicao($request);
        $dados = $request->validate([
            'acao' => ['required', Rule::in(self::ACOES)],
            'associadas' => ['required', 'array', 'min:1', 'max:1000'],
            'associadas.*' => ['integer'],
            'meio' => ['nullable', 'string', 'max:30'],
        ], ['associadas.required' => 'Selecione ao menos uma associada.']);
        $alvo = $this->associadasAtivas($request)->whereIn('id', array_map('intval', $dados['associadas']));
        if ($alvo->isEmpty()) {
            abort(404);
        }

        if ($dados['acao'] === 'pagar') {
            $titulos = 0;
            $valor = 0.0;
            try {
                foreach ($alvo as $a) {
                    $r = $this->mensalidades->pagar($a, (int) $request->user()->id, (string) ($dados['meio'] ?? 'pix'));
                    $titulos += $r['titulos'];
                    $valor += $r['valor'];
                }
            } catch (DomainException $e) {
                throw ValidationException::withMessages(['mensalidade' => $e->getMessage()]);
            }

            return back()->with('success', $titulos === 0
                ? 'Nenhuma mensalidade em aberto nas associadas selecionadas.'
                : sprintf('Recebimento registrado no Financeiro: %d %s, R$ %s.', $titulos, $titulos === 1 ? 'título' : 'títulos', number_format($valor, 2, ',', '.')));
        }
        if ($dados['acao'] === 'suspender') {
            $n = $alvo->sum(fn (Associada $a) => $this->mensalidades->suspender($a));

            return back()->with('success', $n === 1 ? '1 mensalidade suspensa.' : "{$n} mensalidades suspensas.");
        }

        // TODO(2ª via): ver o docblock — só registra, não envia.
        Log::info('associacoes.mensalidades.segunda_via_pedida', ['business_id' => $this->empresa($request), 'associadas' => $alvo->pluck('id')->all()]);

        return back()->with('warning', 'A 2ª via ainda não é enviada pelo sistema: o canal de cobrança não está ligado. Use a lista para avisar por telefone.');
    }

    /** Exportar (CSV) a lista do mês, com o mesmo filtro da tela. */
    public function exportar(Request $request): StreamedResponse
    {
        $mes = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('mes', '')) ? (string) $request->query('mes') : now()->format('Y-m');
        $ids = array_filter(array_map('intval', explode(',', (string) $request->query('ids', ''))));
        [$linhas] = $this->montar($request, $mes);
        if ($ids !== []) {
            $linhas = array_values(array_filter($linhas, fn ($l) => in_array($l['id'], $ids, true)));
        }

        return response()->streamDownload(function () use ($linhas) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Associada', 'Situação', 'Meses em aberto', 'Valor em aberto', 'Canal'], ';');
            foreach ($linhas as $l) {
                fputcsv($out, [$l['nome'], $l['situacao'], $l['meses'], number_format($l['valor_aberto'], 2, ',', '.'), $l['canal']], ';');
            }
            fclose($out);
        }, "mensalidades-{$mes}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Linhas por associada ativa + KPIs do mês, lidos do Financeiro.
     *
     * @return array{0: list<array<string, mixed>>, 1: array<string, mixed>}
     */
    private function montar(Request $request, string $mes): array
    {
        $biz = $this->empresa($request);
        $ativas = $this->associadasAtivas($request)->load('contato:id,name');
        $contatos = $ativas->pluck('contact_id')->map('intval')->values()->all();
        $situacoes = $this->mensalidades->situacoes($biz, $contatos);
        $titulos = $this->mensalidades->titulosDeMensalidade($biz, $contatos);
        $comWhats = $this->consentimentos->comVigente($biz, $ativas->pluck('id')->map('intval')->values()->all(), Consentimentos::WHATSAPP);
        $hoje = Carbon::today()->toDateString();
        $doMes = $titulos->filter(fn ($t) => (string) $t->competencia_mes === $mes || substr((string) $t->vencimento, 0, 7) === $mes);

        $linhas = $ativas->map(function (Associada $a) use ($situacoes, $titulos, $comWhats, $hoje) {
            $dela = $titulos->where('cliente_id', (int) $a->contact_id);
            $vencidos = $dela->filter(fn ($t) => in_array($t->status, ['aberto', 'parcial'], true) && (string) $t->vencimento < $hoje);
            $sit = $situacoes[(int) $a->contact_id] ?? ['situacao' => 'sem_mensalidade', 'meses' => 0];

            return [
                'id' => (int) $a->id,
                'nome' => (string) $a->contato?->getAttribute('name'),
                'situacao' => $sit['situacao'],
                'meses' => $sit['meses'],
                'valor_aberto' => round((float) $vencidos->sum('valor_aberto'), 2),
                'canal' => in_array((int) $a->id, $comWhats, true) ? 'WhatsApp' : 'Ligar',
            ];
        })->sortBy([['meses', 'desc'], ['nome', 'asc']])->values()->all();

        $kpis = [
            'previsto' => round((float) $doMes->sum('valor_total'), 2),
            'previsto_qtd' => $doMes->count(),
            'recebido' => round((float) $doMes->where('status', 'quitado')->sum('valor_total'), 2),
            'recebido_qtd' => $doMes->where('status', 'quitado')->count(),
            'em_aberto' => round((float) collect($linhas)->sum('valor_aberto'), 2),
            'inadimplentes' => count(array_filter($linhas, fn ($l) => $l['situacao'] === 'atrasada')),
            'sem_mensalidade' => count(array_filter($linhas, fn ($l) => $l['situacao'] === 'sem_mensalidade')),
        ];

        return [$linhas, $kpis];
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, Associada> */
    private function associadasAtivas(Request $request)
    {
        $query = Associada::query()->where('assoc_associadas.business_id', $this->empresa($request))->where('situacao', 'ativa');
        $this->acesso->restringir($query, $request->user());

        return $query->orderBy('id')->limit(2000)->get();
    }

    /** A ficha da associação desta empresa (a primeira no alcance; empresa da associação tem uma). */
    private function fichaDaEmpresa(Request $request): ?Associacao
    {
        /** @var Associacao|null $a */
        $a = $this->acesso->restringir(Associacao::query(), $request->user(), 'id')
            ->where('business_id', $this->empresa($request))->orderBy('id')->first();

        return $a;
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