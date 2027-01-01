<?php

namespace Modules\Financeiro\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Transaction;
use App\Services\Loja\CarneImpresso;
use App\Services\Loja\Crediario;
use App\Services\Loja\RegrasDaLoja;
use App\Services\Sells\PagamentoDaVendaPeloFinanceiro;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Financeiro\Events\TituloCriado;
use Modules\Financeiro\Http\Requests\StoreTituloRequest;
use Modules\Financeiro\Http\Requests\UpdateTituloRequest;
use Modules\Financeiro\Http\Requests\ValorDigitado;
use Modules\Financeiro\Models\Categoria;
use Modules\Financeiro\Models\ContaBancaria;
use Modules\Financeiro\Models\PlanoConta;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Models\TituloBaixa;
use Modules\Financeiro\Models\TituloComment;
use Modules\Financeiro\Services\AprovacaoDePagamentoDoTitulo;
use App\Services\Jana\RascunhosAoLado;
use App\Support\EnvioUnico;
use Modules\Financeiro\Services\BaixaManual;
use Modules\Financeiro\Services\BoletoOcrService;
use Modules\Financeiro\Services\EmissaoDeBoletoDoTitulo;
use Modules\Financeiro\Services\Jana\ContaPagarDaNota;
use Modules\Financeiro\Services\LembretesCobrancaService;
use Modules\Financeiro\Services\NomesDaListaUnificada;
use Modules\Financeiro\Services\Recursos\AjudaNoLancamento;
use Modules\Financeiro\Services\Recursos\ContasReservadas;
use Modules\Financeiro\Services\Recursos\DividaPerdida;
use Modules\Financeiro\Services\Recursos\DesfazerBaixa;
use Modules\Financeiro\Services\Recursos\GavetaDaBaixa;
use Modules\Financeiro\Services\Recursos\MesFechado;
use Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro;
use Modules\Financeiro\Services\Recursos\ContasDaLoja;
use Modules\Financeiro\Services\Recursos\MesDoRecebido;
use Modules\Financeiro\Services\Recursos\SoDinheiro;
use Modules\Financeiro\Services\LinhaDigitavelValidator;
use Modules\Financeiro\Services\EstornoDeBaixa;
use Modules\Financeiro\Services\RecebimentoComAcrescimo;
use Modules\Financeiro\Services\RenegociacaoDeTitulos;
use Modules\Financeiro\Services\RetencaoNfseTituloService;
use Modules\Financeiro\Services\LancamentoDeTitulo;
use Modules\PaymentGateway\Contracts\PaymentGatewayContract;
use Modules\PaymentGateway\Exceptions\CredentialMisconfiguredException;
use Modules\Financeiro\Services\LinkDePagamentoDoTitulo;
use Spatie\Activitylog\Models\Activity;
use Throwable;

/**
 * Tela /financeiro/unificado — Visão Unificada (Cockpit V2).
 *
 * Origem: protótipo Cowork aprovado por [W] em 2026-05-09.
 * Persona-foco: Eliana [E] — financeiro de escritório, densidade alta, atalhos teclado.
 * Stories: US-FIN-013 (dashboard unificado) e US-FIN-020 (visão unificada cockpit V2).
 *
 * Decisões aplicadas (esquema real vs protótipo):
 *  - FinancialEntry  -> Titulo
 *  - BankAccount     -> ContaBancaria
 *  - kind            -> tipo (receber|pagar) mapeado pra receivable|payable no shape
 *  - status          -> derivado de Titulo.status + vencimento (recebido|pago|atrasado|vencendo|aberto)
 *  - BaixaService    -> lógica inline
 */
class UnificadoController extends Controller
{

    public function __construct()
    {
        $this->middleware('auth');
        // A lista, a baixa e a leitura do título também abrem para quem só pode ver
        // contas a receber ou contas a pagar (redirect das telas antigas, [W] 2026-12-10).
        // Nesses métodos a trava é por tipo: tiposVisiveis() + autorizarTitulo().
        $this->middleware('can:financeiro.dashboard.view')
            ->except(['index', 'baixar', 'estornar', 'comments', 'auditTrail', 'listarAnexos', 'baixarAnexo']);
    }

    /**
     * Os tipos de título que a pessoa pode ver ([W] 2026-12-10: a aba vem da permissão).
     * Ver contas a receber → 'receber'; ver contas a pagar → 'pagar'. Quem tem o painel
     * do Financeiro sem nenhuma das duas segue vendo tudo, como antes.
     *
     * @return list<'receber'|'pagar'>
     */
    private function tiposVisiveis(Request $request): array
    {
        return Titulo::tiposVisiveisPara($request->user());
    }

    /**
     * As contas em que a pessoa pode receber e pagar: com a função "por_conta" ligada, sem as reservadas a outras (US-FIN-105).
     *
     * @return \Illuminate\Database\Eloquent\Builder<ContaBancaria>
     */
    private function contasDaPessoa(int $businessId): \Illuminate\Database\Eloquent\Builder
    {
        return app(ContasReservadas::class)->semReservadas(ContaBancaria::where('business_id', $businessId), $businessId, auth()->user());
    }

    /**
     * Os títulos que a pessoa alcança: com a função "por_loja" ligada, só os das lojas dela (US-FIN-102).
     *
     * @return \Illuminate\Database\Eloquent\Builder<Titulo>
     */
    private function titulos(int $businessId): \Illuminate\Database\Eloquent\Builder
    {
        return app(ContasDaLoja::class)->limitar(Titulo::where('business_id', $businessId), $businessId, auth()->user());
    }

    /** 404 quando a conta não está na lista da pessoa e 403 quando é de um tipo que ela não pode ver. */
    private function autorizarTitulo(Request $request, ?Titulo $titulo): void
    {
        abort_if($titulo === null, 404);
        if (! in_array((string) $titulo->tipo, $this->tiposVisiveis($request), true)) {
            abort(403);
        }
    }

    public function index(Request $request): Response|\Illuminate\Http\Response
    {

        $businessId = (int) (session('user.business_id') ?: $request->user()?->business_id ?: 0);
        $hoje = now()->toDateString();
        $vencendoLimite = now()->addDays(7)->toDateString();

        $tipos = $this->tiposVisiveis($request);
        abort_if($tipos === [], 403);

        $filters = $this->parseFilters($request);
        // Quem só vê um tipo fica preso na aba dele; "Caixa" (tudo) é só de quem vê os dois.
        if (count($tipos) === 1) {
            $filters['lente'] = $tipos[0];
        }
        $this->ensureVisregFlowTitulo($request, $businessId);
        [$start, $end] = $this->parsePeriodo($filters['periodo']);
        // Paridade filtros WR (2026-06-03): intervalo explícito sobrepõe o período preset.
        if ($filters['data_inicio'] !== '' && $filters['data_fim'] !== '') {
            try {
                $start = Carbon::parse($filters['data_inicio'])->startOfDay();
                $end = Carbon::parse($filters['data_fim'])->endOfDay();
            } catch (\Throwable $e) { /* intervalo inválido — mantém período */ }
        }

        // ───────────────── Tabela ─────────────────
        $q = $this->titulos($businessId)
            ->whereIn('tipo', $tipos)
            ->whereNull('deleted_at')
            ->with([
                'categoria:id,nome',
                'planoConta:id,codigo,nome,tipo',
                // `nome` é ACCESSOR (getNomeAttribute → account->name), não coluna —
                // eager-load `:id,nome` gerava `select id, nome` e 500ava (Unknown column
                // 'nome') quando o título tinha conta_bancaria_id. Carrega a FK + account.
                'contaBancaria:id,account_id',
                'contaBancaria.account:id,name',
                'conferidoPor:id,first_name,last_name,username',
                'baixas' => fn ($q) => $q->orderByDesc('data_baixa'),
                'baixas.contaBancaria.account:id,name',
            ]);

        // Filtro "Arquivados" (Wagner 2026-06-03): por padrão a lista mostra só
        // lançamentos ATIVOS (aberto/parcial/quitado) — cancelados/inativos ficam
        // ESCONDIDOS (não somam, não confundem). Com arquivados=true, mostra SÓ os
        // cancelados (arquivados). Os filtros de ativos (lifecycle/overdue/aging/tab)
        // são conceitos de ativos → só aplicam quando NÃO arquivado ($arq abaixo).
        $arq = ! empty($filters['arquivados']);
        if ($arq) {
            $q->where('status', 'cancelado');
        } else {
            $q->whereIn('status', ['aberto', 'parcial', 'quitado']);
        }

        // Filtro por campo de data (default vencimento = comportamento anterior preservado).
        // "Quem me deve" (2026-12-11, UC-FUNI-17): o período default é o mês corrente, e o
        // título em aberto vencido em mês anterior sumia da lista justo quando a pessoa
        // procura devedor. Com "Só atrasados", faixa de atraso ou busca por texto, o período
        // passa a ser período OU (aberto/parcial vencido antes de hoje) — o atrasado em aberto
        // entra de qualquer período. Quitado/cancelado antigo continua fora. O OR fica dentro
        // de um grupo, então o business_id (where explícito + BusinessScope) segue em AND.
        $incluiAtrasadoForaDoPeriodo = ! $arq
            && (! empty($filters['overdue']) || ! empty($filters['aging']) || $filters['busca'] !== '');
        if ($incluiAtrasadoForaDoPeriodo) {
            $q->where(function ($qq) use ($filters, $start, $end, $hoje) {
                $qq->where(fn ($p) => $this->aplicarFiltroData($p, $filters['data_campo'], $start->toDateString(), $end->toDateString()))
                    ->orWhere(fn ($a) => $a->whereIn('status', ['aberto', 'parcial'])->where('vencimento', '<', $hoje));
            });
        } else {
            $this->aplicarFiltroData($q, $filters['data_campo'], $start->toDateString(), $end->toDateString());
        }

        // US-FIN-029 (2026-06-10) — lente (Caixa · A receber · A pagar) é a camada 1 do
        // filtro grosso; chips lifecycle refinam DENTRO da lente (charter v14, direção
        // [W] 2026-05-31). Interseção vazia = lente inteira (chip incompatível enviado
        // por bookmark/tampering não derruba a query — defense in depth, o frontend já
        // esconde chips incompatíveis).
        $lenteSets = [
            'caixa' => ['ar', 're', 'ap', 'pa'],
            'receber' => ['ar', 're'],
            'pagar' => ['ap', 'pa'],
        ];
        $lenteSet = $lenteSets[$filters['lente']] ?? $lenteSets['caixa'];

        // Onda Polish 2026-05-18 — lifecycle multi-select + toggle overdue independente.
        // Lifecycle items combinam via OR (union); overdue é AND multiplicativo.
        // Back-compat: se vazio + tab legacy presente, fallback pro mapping antigo
        // (só na lente default caixa — lente explícita tem precedência sobre tab).
        if (! $arq && (! empty($filters['lifecycle']) || $filters['lente'] !== 'caixa')) {
            $lifecycleEfetivo = array_values(array_intersect($filters['lifecycle'], $lenteSet)) ?: $lenteSet;
            $q->where(function ($qq) use ($lifecycleEfetivo) {
                foreach ($lifecycleEfetivo as $lc) {
                    $qq->orWhere(function ($qqq) use ($lc) {
                        match ($lc) {
                            'ar' => $qqq->where('tipo', 'receber')->whereIn('status', ['aberto', 'parcial']),
                            're' => $qqq->where('tipo', 'receber')->where('status', 'quitado'),
                            'ap' => $qqq->where('tipo', 'pagar')->whereIn('status', ['aberto', 'parcial']),
                            'pa' => $qqq->where('tipo', 'pagar')->where('status', 'quitado'),
                            default => null,
                        };
                    });
                }
            });
        } elseif (! $arq) {
            // Back-compat tab legacy (bookmarks/links antigos).
            match ($filters['tab']) {
                'open' => $q->whereIn('status', ['aberto', 'parcial']),
                'rec' => $q->where('tipo', 'receber')->whereIn('status', ['aberto', 'parcial']),
                'pay' => $q->where('tipo', 'pagar')->whereIn('status', ['aberto', 'parcial']),
                'received' => $q->where('tipo', 'receber')->where('status', 'quitado'),
                'paid' => $q->where('tipo', 'pagar')->where('status', 'quitado'),
                'late' => $q->whereIn('status', ['aberto', 'parcial'])->where('vencimento', '<', $hoje),
                default => null,
            };
        }

        // US-FIN-027 (Onda 22) — Filtro workflow aprovação multi-select. AND com lifecycle.
        // 'sem_workflow' = títulos SEM aprovacao_status (NULL); demais filtram pelo valor.
        if (! empty($filters['aprovacao_status'])) {
            $q->where(function ($qq) use ($filters) {
                foreach ($filters['aprovacao_status'] as $st) {
                    if ($st === 'sem_workflow') {
                        $qq->orWhereNull('aprovacao_status');
                    } else {
                        $qq->orWhere('aprovacao_status', $st);
                    }
                }
            });
        }

        // Toggle "Só atrasados" — AND multiplicativo (combina com lifecycle).
        if (! $arq && ! empty($filters['overdue'])) {
            $q->whereIn('status', ['aberto', 'parcial'])
              ->where('vencimento', '<', $hoje);
        }

        // PR E (2026-05-25) US-FIN-022 — Aging buckets multi-select. AND com lifecycle.
        // Buckets canon BR financeiro: lt30 / 30-60 / 60-90 / gt90 / gt180 dias vencidos.
        // Cada bucket vira range de vencimento absoluto (data hoje - N dias).
        if (! $arq && ! empty($filters['aging'])) {
            $today = now();
            $q->whereIn('status', ['aberto', 'parcial'])
              ->where('vencimento', '<', $hoje)
              ->where(function ($qq) use ($filters, $today) {
                  foreach ($filters['aging'] as $bucket) {
                      $qq->orWhere(function ($qqq) use ($bucket, $today) {
                          [$min, $max] = match ($bucket) {
                              'lt30' => [0, 29],
                              '30-60' => [30, 59],
                              '60-90' => [60, 89],
                              'gt90' => [90, 179],
                              'gt180' => [180, 99999],
                              default => [null, null],
                          };
                          if ($min === null) {
                              return;
                          }
                          $maxDate = (clone $today)->subDays($min)->toDateString();
                          $minDate = (clone $today)->subDays($max)->toDateString();
                          $qqq->whereBetween('vencimento', [$minDate, $maxDate]);
                      });
                  }
              });
        }

        // Onda 7 (2026-05-20): multi-conta — filters['conta'] agora aceita CSV
        // "1,3,5" (back-compat: 1 single vira "1"). Backend faz whereIn.
        if ($filters['conta']) {
            $contaIds = array_filter(array_map('intval', explode(',', $filters['conta'])));
            if (! empty($contaIds)) {
                $q->whereHas('baixas', fn ($qq) => $qq->whereIn('conta_bancaria_id', $contaIds));
            }
        }
        // Onda 12.7 (2026-05-19) — `filters['categoria']` agora vem da UI como
        // plano_conta_id (Wagner trocou select Categorias por Plano de Contas).
        // Filtra por plano_conta_id. Fallback categoria_id mantido pra back-compat
        // de bookmarks antigos (querystring `categoria=N` onde N é categoria_id).
        if ($filters['categoria']) {
            $q->where(function ($qq) use ($filters) {
                $qq->where('plano_conta_id', $filters['categoria'])
                   ->orWhere('categoria_id', $filters['categoria']);
            });
        }
        if ($filters['busca'] !== '') {
            $busca = '%'.$filters['busca'].'%';
            $q->where(function ($qq) use ($busca, $businessId) {
                $qq->where('cliente_descricao', 'like', $busca)
                    ->orWhere('numero', 'like', $busca)
                    ->orWhere('observacoes', 'like', $busca)
                    // O número que a pessoa conhece é o da venda ou o da compra, não o do título.
                    ->orWhere(fn ($v) => $v->where('origem', 'venda')->whereIn('origem_id',
                        Transaction::where('business_id', $businessId)->where('type', 'sell')->where('invoice_no', 'like', $busca)->select('id')))
                    ->orWhere(fn ($c) => $c->where('origem', 'compra')->whereIn('origem_id',
                        Transaction::where('business_id', $businessId)->where('type', 'purchase')->where('ref_no', 'like', $busca)->select('id')));
            });
        }

        // Onda 8 (2026-05-20): sort dinamico whitelist (anti SQL injection).
        // Default: vencimento ASC (canon). Override via filters.sort + filters.dir.
        $sortColMap = [
            'vencimento' => 'vencimento',
            'valor' => 'valor_total',
            'status' => 'status',
            'lancamento' => 'numero',
            'contraparte' => 'cliente_descricao',
        ];
        $sortCol = $sortColMap[$filters['sort']] ?? 'vencimento';
        $sortDir = $filters['dir'] === 'desc' ? 'desc' : 'asc';

        // Onda 13 (2026-05-20): pagination via per_page + page. Default 100 per_page
        // (cobre maioria dos mes pra Eliana sem scroll infinito). Antes era limit(500)
        // fixo — biz grande passaria desse limite e perderia dados visualmente.
        $perPage = max(20, min(500, (int) ($filters['per_page'] ?? 100)));
        $page = max(1, (int) ($filters['page'] ?? 1));
        // O total é o da lista inteira filtrada, não o da página (US-FIN-102).
        $soma = (clone $q)->toBase()->groupBy('tipo')->selectRaw('tipo, COUNT(*) n, SUM(valor_total) total')->get()->keyBy('tipo');
        $totalRows = (int) $soma->sum('n');
        $rows = $q->orderBy($sortCol, $sortDir)
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->get();
        // Devolução V3.2 onda 4: o número da ocorrência (DV-xxxx) de cada baixa de devolução, numa
        // consulta só, para o selo "DV-0012 · item" com link de volta.
        $devolucoes = $this->ocorrenciasDasBaixas($businessId, $rows);
        // 2026-12-09: o agrupamento ativo de cada título da página (origem ou parcela nova).
        $agrupamentos = app(\Modules\Financeiro\Services\AgrupamentoDeTitulos::class)
            ->dosTitulos($businessId, $rows->map(fn (Titulo $t) => (int) $t->id)->values()->all());
        // UC-FIN-BOLETO-PDF: quais boletos da página têm PDF para reimprimir, numa consulta só.
        $boletosComPdf = app(\Modules\Financeiro\Services\BoletoPdfDosTitulos::class)->comPdf($businessId, $rows->all());
        $boletosForaDeUso = app(\Modules\Financeiro\Services\BoletoPdfDosTitulos::class)->foraDeUso($businessId, $rows->all());
        // Decisão [W] 2026-12-14: valores novos à espera do dono, numa consulta só para a página.
        $valoresPendentes = app(\Modules\Financeiro\Services\ValorDoTituloPeloDono::class)
            ->pendentesPorTitulo($businessId, $rows->pluck('id')->map(fn ($id) => (int) $id)->all());
        $nomes = app(NomesDaListaUnificada::class);
        $referencias = $nomes->dosTitulos($businessId, $rows);
        $formas = $nomes->formasDaEmpresa($businessId, $rows);
        $pessoas = $nomes->pessoas($businessId, $rows);
        $rows = $rows->map(fn (Titulo $t) => (isset($boletosForaDeUso[(int) $t->id]) ? ['boleto' => null] : []) + $this->shapeTitulo($t, $hoje, $vencendoLimite, $devolucoes, $agrupamentos, $boletosComPdf) + ['valor_pendente' => $valoresPendentes[(int) $t->id] ?? null,
            'referencias' => $referencias[(int) $t->id] ?? null, 'forma_pagamento_nome' => $formas[(int) $t->id] ?? null, 'pessoa' => $pessoas[(int) $t->id] ?? null]);

        $pagination = [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $totalRows,
            'total_pages' => max(1, (int) ceil($totalRows / $perPage)),
            'entrada' => round((float) ($soma['receber']->total ?? 0), 2),
            'saida' => round((float) ($soma['pagar']->total ?? 0), 2),
        ];

        // ───────────────── KPIs ─────────────────
        // Paridade filtros WR (2026-06-03): cards usam o MESMO data_campo da tabela
        // (antes vencimento fixo) — RECEBIDO/A RECEBER/PAGO/A PAGAR ficam consistentes
        // com a lista filtrada.
        $kpis = $this->kpisSoDosTipos($this->kpis($businessId, $start, $end, $filters['data_campo']), $tipos);

        // ───────────────── Listas pra filtros (LAZY — D-14) ─────────────────
        // 2026-07-06 [W] "reload da página inteira é o antipadrão, não pode em tela
        // nenhuma": estas listas são POR BUSINESS (não mudam com filtro). Como CLOSURE,
        // o Inertia só as executa quando pedidas — no partial reload do `aplicar()`
        // (only: kpis/lancamentos/...) elas NEM RODAM a query, nem trafegam. No load
        // cheio (F5/primeira visita) rodam normal. Pattern: proibicoes "Inertia::defer
        // DEFAULT em props caras" (closure = subset seguro; não muda o 1º render).
        $contas = fn () => $this->contasDaPessoa($businessId)
            ->with('account:id,name')
            ->orderBy('id')
            ->get()
            ->map(fn (ContaBancaria $c) => [
                'id' => $c->id,
                'nome' => $c->nome,
            ]);

        $categorias = fn () => Categoria::where('business_id', $businessId)
            ->where('ativo', true)
            ->whereNull('deleted_at')
            ->orderBy('nome')
            ->get(['id', 'nome']);

        // Onda 12.7 (2026-05-19) — Plano de Contas hierárquico (Wagner pediu trocar
        // 'categorias livres' por estrutura contábil). Filtra só contas que aceitam
        // lançamento (folhas) + ativas. Ordenado por código pra hierarquia visual.
        $planosConta = fn () => PlanoConta::where('business_id', $businessId)
            ->where('ativo', true)
            ->where('aceita_lancamento', true)
            ->orderBy('codigo')
            ->get(['id', 'codigo', 'nome', 'tipo', 'nivel']);

        // Header: período em PT-BR (ex "Maio 2026") + nome do business logado.
        // Antes era hardcoded "Maio 2026 · ROTA LIVRE" no .tsx — bug crítico
        // ao logar com biz != ROTA LIVRE (ex: WR2 Sistemas via Wagner).
        $periodLabel = $nomes->periodo($start, $end);
        $businessName = (string) session('business.name', '');

        return Inertia::render('Financeiro/Unificado/Index', [
            'kpis' => $kpis,
            'lancamentos' => $rows,
            'pagination' => $pagination, // Onda 13 (2026-05-20)
            'filters' => $filters,
            'contas' => $contas,
            'categorias' => $categorias,
            'planosConta' => $planosConta,
            // PR E (2026-05-25) US-FIN-022 — aging breakdown pra chips de filtro
            // (closure D-14: agregado por business, não muda com filtro — pula no partial)
            'agingBreakdown' => fn () => $this->agingBreakdown($businessId, $tipos),
            'lentesPermitidas' => count($tipos) === 2 ? ['caixa', 'receber', 'pagar'] : $tipos,
            // US-FIN-071 — lembretes da régua de cobrança: só calcula quando o painel abre
            // (reload com only: ['lembretes']) e só pra quem vê contas a receber.
            'lembretes' => Inertia::optional(fn () => in_array('receber', $tipos, true)
                ? app(LembretesCobrancaService::class)->doBusiness((int) $businessId, $request->user())
                : null),
            // Multa e juros no recebimento (chave `juros_no_crediario`); null = desligada, gaveta de sempre.
            'acrescimoPorAtraso' => ($taxas = app(\App\Services\Loja\AcrescimoPorAtraso::class)->taxas((int) $businessId)) === null ? null
                : $taxas + ['pode_dispensar' => (bool) $request->user()?->can(RecebimentoComAcrescimo::PERMISSAO_DISPENSAR)],
            // Link para o cliente pagar por Pix ou boleto (chave `link_de_pagamento`, UC-VLOJ-376); falso = sem o botão.
            'linkDePagamento' => in_array('receber', $tipos, true) && LinkDePagamentoDoTitulo::ligado((int) $businessId),
            // Renegociar parcelas (chave `crediario`); null = desligada ou sem permissão, sem o botão.
            'renegociar' => $this->podeAgrupar($request) && app(RegrasDaLoja::class)->ligada((int) $businessId, Crediario::REGRA)
                ? ['pode_dar_desconto' => (bool) $request->user()?->can(RecebimentoComAcrescimo::PERMISSAO_DISPENSAR)] : null,
            // Desfazer recebimento ou pagamento (EstornoDeBaixa): só para quem dá a baixa.
            'podeEstornar' => ! app(RegrasDaLoja::class)->ligada((int) $businessId, Crediario::REGRA) ? null : ['receber' => EstornoDeBaixa::podeEstornar($request->user(), 'receber'), 'pagar' => EstornoDeBaixa::podeEstornar($request->user(), 'pagar')],
            'periodLabel' => $periodLabel,
            'businessName' => $businessName,
            'recursos' => fn () => app(RecursosDoFinanceiro::class)->daEmpresa($businessId), // US-FIN-099
            // UC-JUNICA-65: a conta a pagar que a Jana preencheu com a foto de uma nota (`?rascunho={id}`), só o
            // rascunho aberto desta pessoa nesta empresa e só de quem lança conta a pagar. Nada é gravado até o Salvar.
            'rascunhoJana' => $request->integer('rascunho') > 0 && in_array('pagar', $tipos, true)
                ? app(ContaPagarDaNota::class)->paraTela((int) $businessId, (int) auth()->id(), $request->integer('rascunho'))
                : null,
        ]);
    }

    /**
     * GET /financeiro/unificado/novo
     * Stub — formulário unificado de novo lançamento ainda não foi implementado.
     * Por enquanto oferece picker entre receber/pagar e redireciona pra rotas
     * existentes. Substituir por modal/sheet inline quando US-FIN-XXX entrar.
     */
    public function novo(): Response
    {
        return Inertia::render('Financeiro/Unificado/Novo', [
            'breadcrumbs' => [
                ['label' => 'Financeiro', 'href' => '/financeiro'],
                ['label' => 'Visão unificada', 'href' => '/financeiro/unificado'],
                ['label' => 'Novo lançamento', 'href' => null],
            ],
        ]);
    }

    /**
     * POST /financeiro/unificado
     * Onda 25 (2026-05-25) US-FIN-021 — Insert manual de título via TituloCreateSheet.
     * Substitui stub `/unificado/novo` (Non-Goal #1 do charter v6).
     *
     * Multi-tenant Tier 0 (ADR 0093 IRREVOGÁVEL): business_id da session, nunca
     * do payload (anti tampering). Numero sequencial business-isolado via
     * `lockForUpdate` (R-FIN-002 idempotência).
     */
    public function store(StoreTituloRequest $request): RedirectResponse
    {
        $businessId = (int) session('user.business_id');
        $userId = $request->user()->id;
        $request->assertPlanoCoerente();
        // US-FIN-099: a conta igual que já existe aparece antes de gravar; quem quer lançar mesmo assim confirma.
        if (! $request->boolean('repetido_ok') && app(RecursosDoFinanceiro::class)->ligado($businessId, 'avisar_repetido')
            && ($igual = app(AjudaNoLancamento::class)->repetido($businessId, (string) $request->input('tipo'), (string) $request->input('cliente_descricao'),
                (float) $request->input('valor_total'), (string) $request->input('vencimento'), $request->user())) !== null) {
            throw ValidationException::withMessages(['repetido' => "Já existe a conta {$igual['numero']} desta pessoa, com o mesmo valor e vencimento em "
                .implode('/', array_reverse(explode('-', $igual['vencimento']))).'.']);
        }
        // US-FIN-096: a gaveta gera a chave ao abrir; o mesmo lançamento enviado duas vezes cria um título só.
        $chave = $request->input('idempotency_key');
        if (! EnvioUnico::ocupar('titulo_novo', $businessId, $chave)) {
            return back()->with('success', 'Este lançamento já foi enviado. Confira na lista.');
        }

        try {
            $titulo = $this->criarTituloDaGaveta($request, $businessId, (int) $userId);
        } catch (Throwable $e) {
            EnvioUnico::devolver('titulo_novo', $businessId, $chave);
            throw $e;
        }

        $label = $titulo->tipo === 'receber' ? 'a receber' : 'a pagar';

        // PR F (2026-05-25) G9 — Event TituloCriado abre caminho de extensão
        // (notify fornecedor, recalcular cache KPIs, sincronizar accounting).
        // Listener canônico inicial: OnTituloCriadoLog (audit log INFO).
        TituloCriado::dispatch($titulo);

        // UC-JUNICA-65: salvou a conta que a Jana preencheu com a foto da nota; fecha só o rascunho aberto desta pessoa.
        if ($request->integer('rascunho') > 0) {
            app(RascunhosAoLado::class)->fechar($businessId, (int) $userId, $request->integer('rascunho'), 'salvo', ContaPagarDaNota::TIPO, 0);
        }

        return back()->with('success', "Lançamento {$titulo->numero} ({$label}) criado.");
    }

    private function criarTituloDaGaveta(StoreTituloRequest $request, int $businessId, int $userId): Titulo
    {
        return DB::transaction(function () use ($request, $businessId, $userId) {
            // US-FIN-085: número R-/P- com lock e padrões do título vêm do LancamentoDeTitulo (mesma receita de antes).
            $valor = (float) $request->input('valor_total');

            return app(LancamentoDeTitulo::class)->criar([
                'business_id'       => $businessId,
                'tipo'              => $request->input('tipo'),
                'status'            => 'aberto',
                'cliente_descricao' => $request->input('cliente_descricao'),
                'valor_total'       => $valor,
                'valor_aberto'      => $valor,
                'moeda'             => 'BRL',
                'emissao'           => now()->toDateString(),
                'vencimento'        => $request->date('vencimento')->toDateString(),
                // UC-FUNI-44: a trava do mês fechado olha este mês ao gravar.
                'competencia_mes'   => $request->input('competencia_mes') ?: now()->format('Y-m'),
                'origem'            => 'manual',
                'origem_id'         => null,
                'categoria_id'      => $request->input('categoria_id') ?: null,
                'plano_conta_id'    => $request->input('plano_conta_id') ?: null,
                'forma_pagamento'   => $request->input('forma_pagamento') ?: null,
                'observacoes'       => $request->input('observacoes'),
                'created_by'        => $userId,
                'updated_by'        => $userId,
            ]);
        });
    }

    /**
     * PUT /financeiro/unificado/{id}
     * Edit Sheet inline (Onda Edit 2026-05-18). Campos seguros: descricao,
     * observacoes, categoria_id, vencimento. valor_total mutável só se status
     * aberto/parcial (ADR fin-tech/0002 imutabilidade pós-baixa).
     */
    public function update(UpdateTituloRequest $request, int $id): RedirectResponse
    {
        $businessId = (int) session('user.business_id');

        $titulo = $this->titulos($businessId)->findOrFail($id);
        $this->autorizarTitulo($request, $titulo);
        $request->assertValorMutavel($titulo);
        $request->assertPrazoEContaMutaveis($titulo);
        $request->assertPlanoCoerente($titulo);
        $prazo = app(RecebimentoComAcrescimo::class)->recusaDeNovoPrazo([$titulo], $request->date('vencimento')->toDateString(), $request->user(), 'Mudar o vencimento'); // UC-VLOJ-782
        if ($prazo !== null) {
            throw ValidationException::withMessages(['vencimento' => $prazo]);
        }

        $payload = [
            'cliente_descricao' => $request->input('cliente_descricao'),
            'observacoes' => $request->input('observacoes'),
            'categoria_id' => $request->input('categoria_id') ?: null,
            'plano_conta_id' => $request->input('plano_conta_id') ?: null,
            'vencimento' => $request->date('vencimento')->toDateString(),
            'updated_by' => $request->user()->id,
        ];
        // Conta paga e sem o campo: fica a conta que está. Em aberto, campo ausente segue limpando, como sempre.
        if (! in_array($titulo->status, ['quitado', 'cancelado'], true)) {
            $payload['conta_bancaria_id'] = $request->input('conta_bancaria_id') ?: null;
        }
        // Conta com baixa não manda a forma (vem do pagamento): a prevista fica como estava.
        if ($request->has('forma_pagamento')) {
            $payload['forma_pagamento'] = $request->input('forma_pagamento') ?: null;
        }

        // Decisão [W] 2026-12-14: valor mudado por quem não é o dono espera o dono confirmar no
        // celular. O título fica com o valor antigo (e o motor cobra o antigo) até a confirmação.
        $valorDono = app(\Modules\Financeiro\Services\ValorDoTituloPeloDono::class);
        $pendencia = null;
        if ($request->has('valor_total')) {
            $valorTotal = (float) $request->input('valor_total');
            // US-FIN-096: a venda, a compra e a despesa são donas do valor; mudado só aqui, ele voltava na próxima
            // mudança da origem. A mesma recusa do app.
            $origem = ['venda' => 'uma venda', 'compra' => 'uma compra', 'despesa' => 'uma despesa'][(string) $titulo->getAttribute('origem')] ?? null;
            if ($origem !== null && round($valorTotal, 2) !== round((float) $titulo->valor_total, 2)) {
                throw ValidationException::withMessages(['valor_total' => "O valor de lançamento gerado por {$origem} se altera na origem."]);
            }
            if ($valorDono->precisaDoDono($request->user(), $businessId, $titulo, $valorTotal)) {
                $pendencia = $valorDono->pedir($titulo, $valorTotal, $request->user());
            } else {
                if (round($valorTotal, 2) !== round((float) $titulo->valor_total, 2)) {
                    $titulo->derrubarAprovacao();
                }
                $payload['valor_total'] = $valorTotal;
            }
        }

        $titulo->fill($payload)->save();
        if (isset($payload['valor_total'])) {
            // US-FIN-096: aberto e situação saem da mesma conta de sempre; valor igual ao já pago fecha a conta.
            app(\Modules\Financeiro\Services\TituloAutoService::class)->recalcularTitulo($titulo);
        }

        if ($pendencia !== null) {
            return back()->with('success', "Lançamento {$titulo->numero} atualizado. O valor novo espera o dono confirmar no celular; até lá vale o valor atual.");
        }

        return back()->with('success', "Lançamento {$titulo->numero} atualizado.");
    }

    /**
     * POST /financeiro/unificado/{id}/conferir
     * Onda 15 (2026-05-20) — Bulk update categoria em lote.
     * POST /financeiro/unificado/bulk-update-categoria
     * Body: { ids: number[], categoria_id: number }
     *
     * Tier 0 multi-tenant: business_id scope explicito (R-FIN-001).
     * Whitelist categoria pertence ao business (anti cross-tenant via ID guess).
     */
    public function bulkUpdateCategoria(Request $request): RedirectResponse
    {
        $businessId = (int) session('user.business_id');

        $validated = $request->validate([
            'ids' => 'required|array|min:1|max:500',
            'ids.*' => 'integer|min:1',
            'categoria_id' => 'required|integer|min:1',
        ]);

        // Whitelist: categoria precisa pertencer ao business (anti SQL injection
        // via ID arbitrario que vaze pra outro tenant).
        $catExists = Categoria::where('business_id', $businessId)
            ->where('id', $validated['categoria_id'])
            ->whereNull('deleted_at')
            ->exists();
        if (! $catExists) {
            return back()->withErrors(['categoria_id' => 'Categoria inválida pra este business.']);
        }

        $count = $this->titulos($businessId)
            ->whereIn('id', $validated['ids'])
            ->whereIn('tipo', $this->tiposVisiveis($request))
            ->whereNull('deleted_at')
            ->update(['categoria_id' => $validated['categoria_id']]);

        return back()->with('flash', "$count lançamentos categorizados em lote.");
    }

    /**
     * US-FIN-031 (Onda 25) — Ações em lote genéricas na Visão Unificada.
     * POST /financeiro/unificado/bulk
     * Body: { action: baixar|categoria|plano_conta|cancelar|exportar_csv, ids: number[], payload: {} }
     *
     * Tier 0 multi-tenant (ADR 0093): ownership de TODOS os ids é validada ANTES
     * de qualquer escrita — 1 id de outro business no lote = 422 e NADA aplica
     * (fail-closed; ≠ do bulkUpdateCategoria legacy, que filtra silencioso).
     *
     * Dinheiro (REGRA MESTRE valor — memory/proibicoes.md):
     *  - baixar   = quitação TOTAL instantânea (charter: "espaço/bulk seguem
     *    instantâneos") — mesmos efeitos da baixar() legacy sem body (TituloBaixa
     *    + valor_aberto=0 + status=quitado), pulando quitados/cancelados.
     *  - cancelar = status='cancelado' append-only (Non-Goal do charter: NUNCA
     *    delete) só em título aberto/parcial SEM baixa ativa; quitado é pulado (estorno
     *    é outro fluxo) e título com pagamento também (decisão [W] 2026-12-10: estorna
     *    antes). Lote só com títulos pagos = 422 com a explicação.
     *  - Audit trail: 1 Activity por lote com {action, ids, count, total} (AC US-FIN-031).
     */
    public function bulk(Request $request): RedirectResponse|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        $businessId = (int) session('user.business_id');

        $validated = $request->validate([
            'action'  => 'required|string|in:baixar,categoria,plano_conta,cancelar,exportar_csv,agrupar',
            'ids'     => 'required|array|min:1|max:500',
            'ids.*'   => 'integer|min:1|distinct',
            'payload' => 'sometimes|array',
        ]);

        $action = $validated['action'];
        $ids = array_values(array_unique(array_map('intval', $validated['ids'])));
        $payload = $validated['payload'] ?? [];

        // Tier 0 — ownership de TODOS os ids. Count mismatch = há id de outro
        // tenant (ou deletado/inexistente) no lote → rejeita o lote INTEIRO.
        $titulos = $this->titulos($businessId)->whereIn('id', $ids)->get();
        if ($titulos->count() !== count($ids)) {
            throw ValidationException::withMessages([
                'ids' => 'Lote contém lançamentos que não pertencem a este negócio.',
            ]);
        }

        // Lote com um tipo que a pessoa não vê: 403 e nada aplica (UC-FUNI-27).
        $titulos->each(fn (Titulo $t) => $this->autorizarTitulo($request, $t));

        $auditar = function (int $count, float $total) use ($request, $businessId, $action, $ids): void {
            activity('financeiro.titulo')
                ->causedBy($request->user())
                ->withProperties([
                    'action' => $action,
                    'ids'    => $ids,
                    'count'  => $count,
                    'total'  => round($total, 2),
                ])
                ->tap(function (Activity $a) use ($businessId) {
                    // setAttribute (não property dinâmica) — coluna existe no schema
                    // mas o model Spatie não a declara; evita property.notFound no PHPStan.
                    $a->setAttribute('business_id', $businessId);
                })
                ->log('bulk_'.$action);
        };

        switch ($action) {
            case 'agrupar': {
                // 2026-12-09 (PR #12132, decisão do Luiz): junta a receber + a pagar do mesmo
                // cliente numa parcela nova pelo saldo; as originais não mudam de valor.
                abort_unless($this->podeAgrupar($request), 403, 'Sem permissão para agrupar parcelas.');
                $vencimento = isset($payload['vencimento']) && is_string($payload['vencimento']) && $payload['vencimento'] !== ''
                    ? $payload['vencimento'] : null;
                $prazo = $vencimento === null ? null : app(RecebimentoComAcrescimo::class)->recusaDeNovoPrazo($titulos, $vencimento, $request->user(), 'Agrupar com esse vencimento'); // UC-VLOJ-782
                if ($prazo !== null) {
                    throw ValidationException::withMessages(['ids' => $prazo]);
                }
                try {
                    $grupo = app(\Modules\Financeiro\Services\AgrupamentoDeTitulos::class)
                        ->agrupar($businessId, $ids, (int) $request->user()->id, $vencimento);
                } catch (\InvalidArgumentException|\DomainException $e) {
                    throw ValidationException::withMessages(['ids' => $e->getMessage()]);
                }
                $auditar(count($ids), abs($grupo['saldo']));
                $msg = $grupo['titulo_numero'] === null
                    ? "Agrupamento {$grupo['numero']}: as parcelas se compensaram, saldo zero."
                    : "Agrupamento {$grupo['numero']}: parcela {$grupo['titulo_numero']} de ".number_format(abs($grupo['saldo']), 2, ',', '.')
                        .($grupo['saldo'] > 0 ? ' a receber.' : ' a pagar.');

                return back()->with('success', $msg);
            }

            case 'categoria': {
                $categoriaId = (int) ($payload['categoria_id'] ?? 0);
                $ok = $categoriaId > 0 && Categoria::where('business_id', $businessId)
                    ->where('id', $categoriaId)->whereNull('deleted_at')->exists();
                if (! $ok) {
                    throw ValidationException::withMessages(['payload.categoria_id' => 'Categoria inválida pra este business.']);
                }
                $count = $this->titulos($businessId)->whereIn('id', $ids)
                    ->update(['categoria_id' => $categoriaId, 'updated_by' => $request->user()->id]);
                $auditar($count, 0.0);

                return back()->with('success', "$count lançamentos categorizados em lote.");
            }

            case 'plano_conta': {
                $planoId = (int) ($payload['plano_conta_id'] ?? 0);
                $plano = $planoId > 0 ? PlanoConta::where('business_id', $businessId)->find($planoId) : null;
                if ($plano === null) {
                    throw ValidationException::withMessages(['payload.plano_conta_id' => 'Plano de contas inválido pra este business.']);
                }
                // UC-FUNI-43: a mesma conferência de editar uma conta. Uma que não combine recusa o lote inteiro.
                $recusas = $titulos->map(fn (Titulo $t) => $plano->recusaPara($t))->filter();
                if ($recusas->isNotEmpty()) {
                    throw ValidationException::withMessages(['payload.plano_conta_id' => $recusas->first()
                        ." Vale para {$recusas->count()} de {$titulos->count()} escolhidos. Nada foi alterado."]);
                }
                // Conta a conta, e não num UPDATE só: a trava do mês fechado e a trilha olham cada uma.
                $count = DB::transaction(function () use ($businessId, $ids, $planoId, $request): int {
                    $titulos = $this->titulos($businessId)->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
                    $titulos->each(fn (Titulo $t) => $t->fill(['plano_conta_id' => $planoId, 'updated_by' => $request->user()->id])->save());

                    return $titulos->count();
                });
                $auditar($count, 0.0);

                return back()->with('success', "$count lançamentos movidos de plano de contas em lote.");
            }

            case 'cancelar': {
                // Append-only: status='cancelado', NUNCA delete (Non-Goal charter +
                // Titulo::delete() lança DomainException). Quitado/cancelado é pulado.
                // Decisão [W] 2026-12-10: título com pagamento (baixa ativa) também é
                // pulado — estorna o pagamento antes de cancelar. Sem isso o dinheiro
                // que entrou ficava num título cancelado e recebido/pago divergia.
                $comBaixa = Titulo::idsComBaixaAtiva($businessId, $titulos->pluck('id')->map(fn ($id) => (int) $id)->all());
                $livres = $titulos->filter(fn (Titulo $t) => ! in_array($t->status, ['quitado', 'cancelado'], true));
                $elegiveis = $livres->filter(fn (Titulo $t) => ! in_array((int) $t->id, $comBaixa, true));
                $puladosPagamento = $livres->count() - $elegiveis->count();
                if ($elegiveis->isEmpty() && $puladosPagamento > 0) {
                    throw ValidationException::withMessages([
                        'ids' => $puladosPagamento === 1
                            ? Titulo::MSG_CANCELAR_COM_BAIXA
                            : "Os $puladosPagamento títulos têm pagamento registrado. Estorne os pagamentos antes de cancelar.",
                    ]);
                }
                $total = (float) $elegiveis->sum(fn (Titulo $t) => (float) $t->valor_aberto);
                $count = 0;
                if ($elegiveis->isNotEmpty()) {
                    // A trava se repete no UPDATE: baixa gravada entre a leitura e a escrita
                    // não deixa o título ser cancelado com pagamento.
                    $count = DB::transaction(fn () => $this->titulos($businessId)
                        ->whereIn('id', $elegiveis->pluck('id')->all())
                        ->whereNotIn('status', ['quitado', 'cancelado'])
                        ->whereNotExists(fn ($q) => $q->from('fin_titulo_baixas as b')
                            ->where('b.business_id', $businessId)
                            ->whereColumn('b.titulo_id', 'fin_titulos.id')
                            ->whereNull('b.estorno_de_id')
                            ->whereNotExists(fn ($e) => $e->from('fin_titulo_baixas as e')
                                ->where('e.business_id', $businessId)
                                ->whereColumn('e.estorno_de_id', 'b.id')))
                        ->orderBy('id')->lockForUpdate()->get()
                        ->each(function (Titulo $t) use ($businessId, $request): void {
                            app(MesFechado::class)->exigirAberto($businessId, [$t->getAttribute('competencia_mes')]);
                            $t->fill(['status' => 'cancelado', 'updated_by' => $request->user()->id])->save();
                        })->count());
                }
                $auditar($count, $total);
                $puladosStatus = count($ids) - $livres->count();
                $msg = "$count títulos cancelados em lote (R$ ".number_format($total, 2, ',', '.').').';
                if ($puladosPagamento > 0) {
                    $msg .= " $puladosPagamento pulado".($puladosPagamento === 1 ? '' : 's')
                        .' por ter pagamento registrado (estorne o pagamento antes de cancelar).';
                }
                if ($puladosStatus > 0) {
                    $msg .= " $puladosStatus pulados (já quitados/cancelados).";
                }

                return back()->with('success', $msg);
            }

            case 'baixar': {
                // Quitação total instantânea — espelha a baixa rápida legacy da
                // baixar() (body vazio): conta auto-pick, meio 'transferencia',
                // data hoje, valor = valor_aberto CHEIO (bulk nunca faz parcial).
                $conta = $this->contasDaPessoa($businessId)
                    ->where('ativo_para_boleto', true)->orderBy('id')->first()
                    ?: $this->contasDaPessoa($businessId)->orderBy('id')->first();
                if (! $conta) {
                    return back()->with('error', 'Sem conta bancária cadastrada. Cadastre em /financeiro/contas-bancarias.');
                }

                $elegiveis = $titulos->take(0);
                $semAprovacao = 0;
                $comAtraso = 0;
                $total = 0.0;
                $dataBaixa = now()->toDateString();
                $trava = app(PagamentoDaVendaPeloFinanceiro::class);
                $origens = $trava->origensDosTitulos($businessId, $titulos->map(fn (Titulo $t) => (int) $t->id)->values()->all());
                DB::transaction(function () use ($trava, $origens, &$elegiveis, &$semAprovacao, &$comAtraso, $ids, $businessId, $conta, $dataBaixa, $request, &$total) {
                    array_map(fn (int $venda) => $trava->travarConta($businessId, $venda), $origens); // a venda primeiro: ver o motivo lá
                    // Relê com trava: o mesmo lote enviado duas vezes acha tudo quitado na segunda.
                    $livres = $this->titulos($businessId)->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()
                        ->filter(fn (Titulo $t) => ! in_array($t->status, ['quitado', 'cancelado'], true) && (float) $t->valor_aberto > 0);
                    $elegiveis = $livres->filter(fn (Titulo $t) => $t->bloqueioDePagamento() === null);
                    $semAprovacao = $livres->count() - $elegiveis->count();
                    // Vencida com multa e juros a cobrar (chave `juros_no_crediario`): o lote não pergunta o valor, então ela fica de fora.
                    $regra = app(RecebimentoComAcrescimo::class);
                    $taxas = $livres->where('tipo', 'receber')->isEmpty() ? null : $regra->taxas($livres->firstWhere('tipo', 'receber'));
                    if ($taxas !== null) {
                        $semAcrescimo = $elegiveis->filter(function (Titulo $t) use ($regra, $taxas, $dataBaixa): bool {
                            $d = $t->tipo === 'receber' ? $regra->devido($t, $dataBaixa, $taxas) : ['multa' => 0, 'juros' => 0];

                            return $d['multa'] + $d['juros'] === 0;
                        });
                        $comAtraso = $elegiveis->count() - $semAcrescimo->count();
                        $elegiveis = $semAcrescimo;
                    }
                    foreach ($elegiveis as $titulo) {
                        $valor = (float) $titulo->valor_aberto;
                        TituloBaixa::create([
                            'business_id'       => $businessId,
                            'titulo_id'         => $titulo->id,
                            'conta_bancaria_id' => $conta->id,
                            'valor_baixa'       => $valor,
                            'data_baixa'        => $dataBaixa,
                            'meio_pagamento'    => 'transferencia',
                            'idempotency_key'   => (string) Str::uuid(),
                            'observacoes'       => 'Baixa em lote via Visão Unificada',
                            'created_by'        => $request->user()->id,
                        ]);
                        $titulo->valor_aberto = 0;
                        $titulo->status = 'quitado';
                        $titulo->save();
                        $total += $valor;
                    }
                });
                $this->situacaoDaVendaDepoisDaBaixa($businessId, $elegiveis->map(fn (Titulo $t) => (int) $t->id)->values()->all());
                $count = $elegiveis->count();
                $auditar($count, $total);
                $pulados = count($ids) - $count - $semAprovacao - $comAtraso;
                $avisoAtraso = $comAtraso > 0 ? " $comAtraso ".($comAtraso === 1 ? 'vencido tem' : 'vencidos têm').' multa e juros: receba um a um.' : '';
                if ($count === 0 && $comAtraso > 0) {
                    return back()->with('error', 'Nenhuma baixa feita:'.$avisoAtraso);
                }
                if ($count === 0 && $semAprovacao > 0) {
                    return back()->with('error', 'Nenhuma baixa feita: '.($semAprovacao === 1 ? 'o pagamento selecionado não está aprovado.' : "os $semAprovacao pagamentos selecionados não estão aprovados."));
                }
                $msg = "$count baixas em lote confirmadas (R$ ".number_format($total, 2, ',', '.').').';
                if ($semAprovacao > 0) {
                    $msg .= " $semAprovacao sem aprovação ".($semAprovacao === 1 ? 'ficou' : 'ficaram').' de fora.';
                }
                $msg .= $avisoAtraso;
                if ($pulados > 0) {
                    $msg .= " $pulados pulados (já quitados/cancelados).";
                }

                return back()->with('success', $msg);
            }

            case 'exportar_csv':
            default: {
                $auditar($titulos->count(), (float) $titulos->sum(fn (Titulo $t) => (float) $t->valor_total));
                $titulos->loadMissing(['categoria:id,nome', 'contaBancaria:id,account_id', 'contaBancaria.account:id,name', 'planoConta:id,nome']);

                $nomes = app(NomesDaListaUnificada::class)->dosTitulos($businessId, $titulos);

                return response()->streamDownload(function () use ($titulos, $nomes) {
                    $out = fopen('php://output', 'w');
                    fwrite($out, "\xEF\xBB\xBF"); // BOM — Excel pt-BR abre UTF-8 correto
                    fputcsv($out, ['Numero', 'Tipo', 'Status', 'Contraparte', 'Categoria', 'Plano de contas', 'Conta', 'Emissao', 'Vencimento', 'Valor total', 'Valor aberto', 'Forma de pagamento'], ';', '"', '\\');
                    foreach ($titulos as $t) {
                        fputcsv($out, [
                            $t->numero,
                            $t->tipo,
                            $t->status,
                            strtr((string) $t->cliente_descricao, $nomes[(int) $t->id] ?? []), // "Venda 1001", nunca "#V-5"
                            $t->categoria?->getAttribute('nome'),
                            $t->planoConta?->getAttribute('nome'),
                            $t->contaBancaria?->getAttribute('nome'),
                            $t->emissao instanceof \Illuminate\Support\Carbon ? $t->emissao->format('d/m/Y') : (string) $t->emissao,
                            (string) $t->vencimento,
                            number_format((float) $t->valor_total, 2, ',', ''),
                            number_format((float) $t->valor_aberto, 2, ',', ''),
                            (string) $t->forma_pagamento,
                        ], ';', '"', '\\');
                    }
                    fclose($out);
                }, 'lancamentos-selecionados-'.now()->format('Y-m-d-His').'.csv', [
                    'Content-Type' => 'text/csv; charset=UTF-8',
                ]);
            }
        }
    }

    /**
     * Marca título como conferido pelo user atual (Eliana/Wagner — audit per-user).
     * Idempotente: re-marcar não altera timestamp original.
     */
    public function conferir(Request $request, int $id): RedirectResponse
    {
        $businessId = (int) session('user.business_id');

        $titulo = $this->titulos($businessId)->findOrFail($id);
        $this->autorizarTitulo($request, $titulo);

        if ($titulo->conferido_by !== null) {
            return back()->with('info', 'Lançamento já conferido.');
        }

        $titulo->conferido_by = $request->user()->id;
        $titulo->conferido_at = now();
        $titulo->save();

        return back()->with('success', 'Lançamento conferido.');
    }

    /**
     * DELETE /financeiro/unificado/{id}/conferir
     * Desmarca conferido (caso usuário detecte que conferiu por engano).
     */
    public function unconferir(Request $request, int $id): RedirectResponse
    {
        $businessId = (int) session('user.business_id');

        $titulo = $this->titulos($businessId)->findOrFail($id);
        $this->autorizarTitulo($request, $titulo);

        $titulo->conferido_by = null;
        $titulo->conferido_at = null;
        $titulo->save();

        return back()->with('success', 'Conferência removida.');
    }

    /**
     * POST /financeiro/unificado/{id}/baixar
     * 1-clique: marca como recebido/pago com data=hoje, conta=a combinada no título ou, sem ela, a primeira ativa do tenant.
     * Lógica inline.
     */
    public function baixar(Request $request, int $id): RedirectResponse
    {
        $businessId = (int) session('user.business_id');

        $titulo = app(ContasDaLoja::class)->limitarAoReceber(Titulo::where('business_id', $businessId), $businessId, $request->user())->findOrFail($id);
        $this->autorizarTitulo($request, $titulo);
        // Quem não tem o painel precisa da permissão de baixa do tipo (a mesma que as
        // telas antigas de Contas a Receber/Pagar pediam).
        $user = $request->user();
        abort_unless(
            $user->can('financeiro.dashboard.view')
            || $user->can($titulo->tipo === 'receber' ? 'financeiro.contas_receber.baixar' : 'financeiro.contas_pagar.pagar'),
            403
        );

        // Financeiro ADR tech/0001: a tela gera a chave ao abrir a baixa; o mesmo envio repetido
        // (rede ruim, duas abas) grava uma vez só. Sem chave = chamada antiga, segue como antes.
        $chave = (string) ($request->validate(
            ['idempotency_key' => 'nullable|uuid'],
            ['idempotency_key.uuid' => 'Recarregue a página e tente de novo.'],
        )['idempotency_key'] ?? '');
        if ($chave !== '' && ($repetida = $this->respostaDeBaixaRepetida($businessId, $titulo, $chave)) !== null) {
            return $repetida;
        }

        // Um campo com lista no lugar de um valor é pedido adulterado: recusa, em vez de erro da tela.
        $request->validate(array_fill_keys(['valor_baixa', 'meio_pagamento', 'conta_bancaria_id', 'data_baixa'], [
            'nullable', fn (string $campo, mixed $v, \Closure $falha) => is_array($v) ? $falha('Recarregue a página e tente de novo.') : null,
        ]));

        if ($titulo->status === 'quitado' || $titulo->status === 'cancelado') {
            return back()->with('error', 'Titulo ja '.$titulo->status.'. Nao pode receber baixa.');
        }
        if (($bloqueio = $titulo->bloqueioDePagamento()) !== null) {
            return back()->with('error', $bloqueio);
        }

        // Conta de destino: escolhida pelo usuário (validada no business — anti cross-tenant); sem escolha (gaveta da
        // venda), a combinada no título (UC-V436); sem ela, a primeira da empresa.
        $combinada = (int) $titulo->conta_bancaria_id;
        if ($request->filled('conta_bancaria_id')) {
            $conta = $this->contasDaPessoa($businessId)
                ->find((int) $request->input('conta_bancaria_id'));
            if (! $conta) {
                return back()->with('error', 'Conta bancária inválida (não pertence a este negócio).');
            }
        } elseif ($combinada > 0 && ContaBancaria::where('business_id', $businessId)->whereKey($combinada)->exists()) {
            $conta = $this->contasDaPessoa($businessId)->find($combinada);
            if (! $conta) {
                return back()->with('error', 'A conta combinada neste título é reservada a outras pessoas. Peça a quem usa essa conta para receber ou pagar.');
            }
        } else {
            $conta = $this->contasDaPessoa($businessId)
                ->where('ativo_para_boleto', true)
                ->orderBy('id')
                ->first()
                ?: $this->contasDaPessoa($businessId)->orderBy('id')->first();
        }

        if (! $conta) {
            return back()->with('error', 'Sem conta bancária cadastrada. Cadastre em /financeiro/contas-bancarias.');
        }

        // Valor: escolhido (suporta baixa PARCIAL) OU valor aberto cheio (default). Zero, negativo
        // e texto são recusados, nunca ajustados (UC-FUNI-24); acima do aberto fica no aberto.
        $informado = $request->filled('valor_baixa') ? ValorDigitado::ler($request->input('valor_baixa')) : null;
        if (is_string($informado) && preg_match('/^\d+\.\d{3,}$/', $informado) === 1) {
            throw ValidationException::withMessages(['valor_baixa' => ValorDigitado::MENSAGEM]);
        }
        if ($informado !== null && (! is_numeric($informado) || round((float) $informado, 2) < 0.01)) {
            throw ValidationException::withMessages(['valor_baixa' => 'Informe um valor maior que zero.']);
        }

        // Forma de pagamento: escolhida (valida enum canônico) OU 'transferencia' (default legacy, baixa rápida sem o campo).
        // "Não informar" no painel manda o campo vazio: grava 'outro', não uma transferência que ninguém disse que houve.
        $meio = $request->exists('meio_pagamento') && ! $request->filled('meio_pagamento')
            ? 'outro'
            : (string) $request->input('meio_pagamento', 'transferencia');
        if (! in_array($meio, Titulo::FORMAS_PAGAMENTO, true)) {
            $meio = 'transferencia';
        }

        $request->validate(['data_baixa' => ['nullable', 'date', 'after_or_equal:2000-01-01', 'before_or_equal:'.now()->addYear()->toDateString()]],
            ['data_baixa.date' => 'Informe uma data válida.', 'data_baixa.after_or_equal' => 'Confira o ano da data.', 'data_baixa.before_or_equal' => 'Confira o ano da data.']);
        $dataBaixa = $request->filled('data_baixa')
            ? $request->date('data_baixa')->toDateString()
            : now()->toDateString();

        // Plano de contas escolhido na hora de receber (opcional) — valida business + grava no título.
        $plano = $request->filled('plano_conta_id')
            ? PlanoConta::where('business_id', $businessId)->find((int) $request->input('plano_conta_id'))
            : null;
        // UC-FUNI-43: receber ou pagar não muda o lado da conta na DRE.
        if (($recusa = $plano?->recusaPara($titulo)) !== null) {
            throw ValidationException::withMessages(['plano_conta_id' => $recusa]);
        }

        // Multa e juros da parcela vencida (chave `juros_no_crediario`); null = desligada, tudo como antes.
        $comAcrescimo = app(RecebimentoComAcrescimo::class);
        $taxas = $comAcrescimo->taxas($titulo);
        $dispensar = $taxas !== null && $request->boolean('dispensar_acrescimo');
        abort_if($dispensar && ! $user->can(RecebimentoComAcrescimo::PERMISSAO_DISPENSAR), 403, 'Seu usuário não pode dispensar multa e juros.');
        $extra = ['multa' => 0, 'juros' => 0, 'dispensado' => 0]; // centavos

        // US-FIN-099: juros, multa e desconto digitados, na empresa que ligou a função. Com a regra da loja, vale a conta dela.
        $acrescimos = [];
        if ($taxas === null && app(RecursosDoFinanceiro::class)->ligado($businessId, 'acrescimos_na_baixa')) {
            $acrescimos = array_map(fn ($v) => (float) $v, array_filter($request->validate([
                'juros' => ['nullable', 'numeric', 'min:0', 'max:99999999', 'decimal:0,2'],
                'multa' => ['nullable', 'numeric', 'min:0', 'max:99999999', 'decimal:0,2'],
                'desconto' => ['nullable', 'numeric', 'min:0', 'max:99999999', 'decimal:0,2'],
            ], ['min' => 'Informe zero ou mais.', 'numeric' => 'Informe um valor.', 'decimal' => 'Use no máximo duas casas.'])));
        }

        $trava = app(PagamentoDaVendaPeloFinanceiro::class);
        $origens = $trava->origensDoTitulo($businessId, (int) $titulo->id); // antes da transação: é leitura comum
        /** @var RedirectResponse|array{valor: float, restante: float, parcial: bool} $feito */
        $feito = DB::transaction(function () use ($trava, $origens, $businessId, &$titulo, $conta, $informado, $plano, $chave, $meio, $dataBaixa, $request, $acrescimos, $comAcrescimo, $taxas, $dispensar, &$extra): RedirectResponse|array {
            array_map(fn (int $venda) => $trava->travarConta($businessId, $venda), $origens); // a venda primeiro: ver o motivo lá
            // Relê com trava: dois envios ao mesmo tempo entram em fila, e o segundo vê o que o
            // primeiro gravou (chave, situação, aprovação e valor em aberto).
            $titulo = Titulo::where('business_id', $businessId)->lockForUpdate()->findOrFail($titulo->id); // o alcance da pessoa foi conferido acima
            if ($chave !== '' && ($repetida = $this->respostaDeBaixaRepetida($businessId, $titulo, $chave)) !== null) {
                return $repetida;
            }
            $pelaData = null;
            if ($taxas !== null && ! in_array($titulo->status, ['quitado', 'cancelado'], true) && (float) $titulo->valor_aberto >= 0.005) {
                // Primeiro multa e juros, depois o principal; o que não cabe é recusado, nunca cortado.
                try {
                    $extra = $comAcrescimo->repartir($titulo, $informado === null ? null : (float) $informado, $dataBaixa, $taxas, $dispensar);
                    $pelaData = $comAcrescimo->pelaData($titulo, $extra['principal'], $dataBaixa, $taxas);
                } catch (\DomainException $e) {
                    throw ValidationException::withMessages(['valor_baixa' => $e->getMessage()]);
                }
                $informado = $extra['principal'] / 100;
                $acrescimos = ['juros' => $extra['juros'] / 100, 'multa' => $extra['multa'] / 100];
            }
            $nota = $extra['dispensado'] > 0 ? ' · multa e juros dispensados: R$ '.number_format($extra['dispensado'] / 100, 2, ',', '.') : '';
            $nota .= $pelaData === null ? '' : ' · '.$pelaData;
            if ($plano) {
                $titulo->plano_conta_id = $plano->id;
            }
            try {
                return app(BaixaManual::class)->gravar($titulo, (int) $conta->id, $informado === null ? null : (float) $informado,
                    $meio, $dataBaixa, (int) $request->user()->id, $chave, $acrescimos, nota: $nota, pagoAte: array_sum($extra) - ($extra['principal'] ?? 0) > 0 ? $dataBaixa : null);
            } catch (\DomainException $e) {
                return back()->with('error', $e->getMessage());
            }
        });
        if ($feito instanceof RedirectResponse) {
            return $feito;
        }
        ['valor' => $valor, 'restante' => $restante, 'parcial' => $parcial] = $feito;

        $this->situacaoDaVendaDepoisDaBaixa($businessId, [(int) $titulo->id]);

        $base = $titulo->tipo === 'receber' ? 'Recebimento' : 'Pagamento';
        $paiNum = (string) $titulo->getAttribute('numero');
        $msg = $parcial
            ? "{$base} parcial de R$ ".number_format($valor, 2, ',', '.')." — {$paiNum} segue com R$ ".number_format($restante, 2, ',', '.')
            : "{$base} confirmado";
        if (! $parcial && $informado !== null && $taxas === null && (float) $informado > $valor + 0.005) { // UC-FUNI-24: acima do aberto fica no aberto, e a pessoa fica sabendo
            $msg .= ' em R$ '.number_format($valor, 2, ',', '.').', o que estava em aberto. Os R$ '.number_format((float) $informado - $valor, 2, ',', '.').' a mais não foram lançados';
        }
        if ($extra['multa'] + $extra['juros'] > 0) {
            $msg .= '. Multa e juros: R$ '.number_format(($extra['multa'] + $extra['juros']) / 100, 2, ',', '.');
        }
        if ($parcial && ($antiga = app(\Modules\Financeiro\Services\CobrancaAbertaDoTitulo::class)->comValorAntigo($businessId, (int) $titulo->id)) !== null) {
            $msg .= '. '.\Modules\Financeiro\Services\CobrancaAbertaDoTitulo::aviso($antiga);
        }

        return back()->with('success', $msg.app(GavetaDaBaixa::class)->aviso($businessId));
    }

    /** POST /financeiro/unificado/{id}/perda — US-FIN-099: dá a dívida como perda, com motivo. Função desligada: 404. */
    public function perda(Request $request, int $id): RedirectResponse
    {
        $businessId = (int) session('user.business_id');
        app(RecursosDoFinanceiro::class)->exigir($businessId, 'perda');
        $this->autorizarTitulo($request, $this->titulos($businessId)->findOrFail($id));
        abort_unless($request->user()->can('financeiro.dashboard.view') || $request->user()->can('financeiro.contas_receber.baixar'), 403);
        $motivo = $request->validate(['motivo' => 'required|string|max:255'], ['motivo.required' => 'Escreva o motivo.'])['motivo'];
        try {
            $titulo = app(DividaPerdida::class)->registrar($businessId, $id, $motivo, (int) $request->user()->id);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Conta {$titulo->numero} dada como perda. Ela não conta como recebida.");
    }

    /**
     * POST /financeiro/unificado/{id}/estornar — desfaz o recebimento ou pagamento, com motivo. A regra é a do app
     * (EstornoDeBaixa) e a permissão é a mesma de dar a baixa. Repetir o envio não estorna duas vezes: o segundo acha
     * o título já em aberto.
     */
    public function estornar(Request $request, int $id, EstornoDeBaixa $estorno): RedirectResponse
    {
        $businessId = (int) session('user.business_id');
        if (app(RecursosDoFinanceiro::class)->ligado($businessId, 'estornar_na_tela')) {
            return $this->desfazerNaTela($request, $businessId, $id);
        }
        abort_unless(app(RegrasDaLoja::class)->ligada($businessId, Crediario::REGRA), 404);
        $titulo = $this->titulos($businessId)->findOrFail($id);
        $this->autorizarTitulo($request, $titulo);
        abort_unless(EstornoDeBaixa::podeEstornar($request->user(), (string) $titulo->tipo), 403);
        $motivo = trim((string) $request->validate(
            ['motivo' => 'required|string|min:3|max:200'],
            ['motivo.*' => 'Escreva o motivo (de 3 a 200 letras).'],
        )['motivo']);

        $trava = app(PagamentoDaVendaPeloFinanceiro::class);
        $origens = $trava->origensDoTitulo($businessId, $id);
        PagamentoDaVendaPeloFinanceiro::temTitulos(); // antes da transação: ver o motivo lá
        try {
            DB::transaction(function () use ($businessId, $id, $estorno, $request, $motivo, $trava, $origens): void {
                array_map(fn (int $venda) => $trava->travar($businessId, $venda), $origens); // a mesma ordem de quem recebe na venda
                $t = Titulo::where('business_id', $businessId)->lockForUpdate()->findOrFail($id);
                MesFechado::pagando(fn () => $estorno->estornar($t, $request->user(), 'via Visão Unificada', $motivo));
                // O pedaço de um recebimento em partes volta para a conta de onde saiu; solto, seria cobrado de novo.
                app(BaixaManual::class)->juntarAoOriginal($t->refresh(), (int) $request->user()->id, $motivo);
            });
        } catch (\DomainException $e) {
            throw ValidationException::withMessages(['motivo' => $e->getMessage()]);
        }
        $this->situacaoDaVendaDepoisDaBaixa($businessId, [$id]);

        return back()->with('success', $titulo->tipo === 'receber' ? 'Recebimento desfeito: o lançamento voltou a receber.' : 'Pagamento desfeito: o lançamento voltou a pagar.');
    }

    /** US-FIN-104: com `estornar_na_tela` ligada, desfaz também o recebimento em parte e recusa o que veio do banco, do extrato ou de cheque. */
    private function desfazerNaTela(Request $request, int $businessId, int $id): RedirectResponse
    {
        $titulo = $this->titulos($businessId)->findOrFail($id);
        $this->autorizarTitulo($request, $titulo);
        abort_unless($request->user()->can('financeiro.dashboard.view')
            || $request->user()->can($titulo->tipo === 'receber' ? 'financeiro.contas_receber.baixar' : 'financeiro.contas_pagar.pagar'), 403);
        $motivo = $request->validate(['motivo' => 'required|string|max:200'], ['motivo.required' => 'Escreva o motivo.'])['motivo'];
        try {
            $titulo = app(DesfazerBaixa::class)->desfazer($businessId, $id, $motivo, (int) $request->user()->id);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', ($titulo->tipo === 'receber' ? 'Recebimento desfeito: ' : 'Pagamento desfeito: ')
            .($titulo->status === 'cancelado' ? 'o valor voltou para a conta de onde saiu.' : $titulo->numero.' voltou a ficar em aberto.'));
    }

    /**
     * Baixa que já foi gravada com esta chave. Mesma chave no mesmo título (ou no filho que a baixa
     * parcial cria) é o envio repetido: responde que já está registrado. Em outro título, recusa.
     */
    private function respostaDeBaixaRepetida(int $businessId, Titulo $titulo, string $chave): ?RedirectResponse
    {
        $baixa = TituloBaixa::where('business_id', $businessId)->where('idempotency_key', $chave)->first();
        if (! $baixa) {
            return null;
        }
        $mesma = $this->titulos($businessId)->whereKey($baixa->titulo_id)
            ->where(fn ($q) => $q->where('id', $titulo->id)->orWhere('titulo_pai_id', $titulo->id))->exists();

        return $mesma
            ? back()->with('success', ($titulo->tipo === 'receber' ? 'Recebimento' : 'Pagamento').' já registrado.')
            : back()->with('error', 'Recarregue a página e tente de novo.');
    }

    /**
     * UC-SH-19 — depois da baixa já gravada, a venda do título passa a `paid`/`partial` no núcleo
     * (só a situação; nenhum pagamento nem valor). Título que não é de venda: nada. A baixa está
     * gravada e não depende disto: falha vai para o report() e o recebimento segue confirmado.
     *
     * @param  list<int>  $tituloIds
     */
    private function situacaoDaVendaDepoisDaBaixa(int $businessId, array $tituloIds): void
    {
        $situacao = app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class);
        foreach ($tituloIds as $id) {
            try {
                $situacao->sincronizarDoTitulo($businessId, $id);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    /**
     * POST /financeiro/unificado/{tituloId}/boleto
     *
     * Gera boleto registrado PRA UM TÍTULO QUE JÁ EXISTE — direto
     * do drawer da Visão Unificada, sem ir pra /financeiro/cobranca. Reaproveita
     * o MESMO motor real do PaymentGateway que o CobrancaController::store usa
     * ($gateway->for($coreAccount)->emitirBoleto()), que está LIVE em prod biz=1.
     *
     * Anti-duplo-recebível (Tier 0 dinheiro): a cobrança nasce com
     * origem_type='fin_titulo' + origem_id=titulo.id. No pagamento, o listener
     * OnCobrancaPagaCreateFinanceiroTitulo dá BAIXA neste título — em vez de
     * criar um título novo (PG-xxx), o que contaria o recebível em dobro.
     *
     * Pré-condição: conta ativa para boleto, em qualquer banco, com credencial
     * PaymentGateway ligada (/settings/payment-gateways). A conta sai de
     * ContaBancaria::paraBoleto() e o driver (inter, bb_api, bb_cnab…) da
     * credencial dela — até 2026-12-09 era só Banco Inter (077) fixo. Sem
     * credencial, o gateway lança CredentialMisconfiguredException (tratada abaixo).
     */
    public function emitirBoletoTitulo(Request $request, int $tituloId, PaymentGatewayContract $gateway): RedirectResponse
    {
        $businessId = (int) session('user.business_id');

        $titulo = $this->titulos($businessId)->findOrFail($tituloId);
        $this->autorizarTitulo($request, $titulo);

        $r = app(EmissaoDeBoletoDoTitulo::class)->emitir($titulo, $gateway);

        return back()->with($r['ok'] ? 'success' : 'error', $r['mensagem']);
    }

    /**
     * POST /financeiro/unificado/{tituloId}/link-pagamento — US-FIN-081.
     *
     * Gera o link público para o cliente pagar este título (Pix ou boleto). O token sai uma vez, na
     * resposta; no banco fica só o hash. Flag desligada = 404.
     */
    public function gerarLinkPagamento(Request $request, int $tituloId, LinkDePagamentoDoTitulo $links): JsonResponse
    {
        abort_unless(LinkDePagamentoDoTitulo::ligado((int) session('user.business_id')), 404);
        $businessId = (int) session('user.business_id');
        $this->autorizarTitulo($request, $this->titulos($businessId)->find($tituloId));

        try {
            $link = $links->gerar($businessId, $tituloId, $request->user()?->id);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $url = url('/pagar/'.$link['token']);

        return response()->json([
            'url'       => $url,
            'expira_em' => $link['expira_em']->toIso8601String(),
        ] + $links->mensagem($businessId, $tituloId, $url));
    }

    // ─────────── Comments + Audit (Onda DB 2026-05-18) ───────────

    /**
     * GET /financeiro/unificado/{tituloId}/comments
     *
     * Lista comments paginated do título — Tier 0 multi-tenant via session
     * (TituloComment usa BusinessScope trait + filtra titulo via business_id explícito
     * pra evitar IDOR cross-tenant). Eager load user (first_name, last_name, username)
     * pra renderizar autor sem N+1.
     *
     * Response shape (espelha contrato JSX FinCommentsThread):
     *   { comments: [{ id, body, author, when, user_id }], total }
     */
    public function comments(Request $request, int $tituloId): JsonResponse
    {
        $businessId = (int) session('user.business_id');

        // Confirma que título pertence ao business antes de listar comments
        // (defesa-em-profundidade contra IDOR — BusinessScope já filtra, mas
        // sem o título a UI nem deveria estar mostrando o drawer).
        $titulo = $this->titulos($businessId)->find($tituloId);
        if (! $titulo) {
            return response()->json(['comments' => [], 'total' => 0], 404);
        }
        $this->autorizarTitulo($request, $titulo);

        $rows = TituloComment::query()
            ->where('business_id', $businessId)
            ->where('titulo_id', $tituloId)
            ->with('user:id,first_name,last_name,username')
            ->orderBy('created_at', 'desc')
            ->limit(50)
            ->get();

        $comments = $rows->map(function (TituloComment $c) {
            $u = $c->user;
            $author = $u
                ? (trim(($u->first_name ?? '').' '.($u->last_name ?? '')) ?: ($u->username ?? 'Usuário'))
                : 'Usuário removido';

            return [
                'id' => $c->id,
                'body' => $c->body,
                'author' => $author,
                'user_id' => $c->user_id,
                'when' => $c->created_at?->locale('pt_BR')->isoFormat('DD/MM HH:mm'),
                'when_iso' => $c->created_at?->toIso8601String(),
            ];
        });

        return response()->json([
            'comments' => $comments,
            'total' => $comments->count(),
        ]);
    }

    /**
     * POST /financeiro/unificado/{tituloId}/comments
     *
     * Cria comment. Body validado: 1-2000 chars. business_id derivado da session,
     * user_id do auth user. Idempotência: NÃO aplica — comments append-only,
     * dupla submissão = 2 rows (Eliana enxerga e remove manualmente se quiser).
     *
     * Response shape igual ao GET (1 elemento), pra bridge JS já renderizar
     * sem refetch.
     */
    public function addComment(Request $request, int $tituloId): JsonResponse
    {
        $businessId = (int) session('user.business_id');

        $titulo = $this->titulos($businessId)->find($tituloId);
        if (! $titulo) {
            return response()->json(['error' => 'Título não pertence ao business.'], 404);
        }
        $this->autorizarTitulo($request, $titulo);

        $validated = $request->validate([
            'body' => ['required', 'string', 'min:1', 'max:2000'],
        ]);

        $comment = TituloComment::create([
            'business_id' => $businessId,
            'titulo_id' => $tituloId,
            'user_id' => $request->user()->id,
            'body' => $validated['body'],
        ]);

        $u = $request->user();
        $author = trim(($u->first_name ?? '').' '.($u->last_name ?? '')) ?: ($u->username ?? 'Usuário');

        return response()->json([
            'comment' => [
                'id' => $comment->id,
                'body' => $comment->body,
                'author' => $author,
                'user_id' => $comment->user_id,
                'when' => $comment->created_at?->locale('pt_BR')->isoFormat('DD/MM HH:mm'),
                'when_iso' => $comment->created_at?->toIso8601String(),
            ],
        ], 201);
    }

    /**
     * GET /financeiro/unificado/{tituloId}/audit
     *
     * Trilha de auditoria read-only — agrega rows da `activity_log` (Spatie
     * ActivityLog) com subject_type=Titulo + subject_id=$tituloId, filtrado por
     * business_id pra Tier 0 safety.
     *
     * Shape espelha contrato JSX FinAuditTrail (financeiro-curation.jsx):
     *   [{ when, who, action, diff?: { field, from, to } }]
     *
     * Action é derivada do `event` (created|updated|deleted) + `description`.
     * Diff inferido das properties.old / properties.attributes (Spatie LogsActivity
     * com logOnly + logOnlyDirty popula essas chaves).
     */
    public function auditTrail(Request $request, int $tituloId): JsonResponse
    {
        $businessId = (int) session('user.business_id');

        $titulo = $this->titulos($businessId)->find($tituloId);
        if (! $titulo) {
            return response()->json(['entries' => [], 'total' => 0], 404);
        }
        $this->autorizarTitulo($request, $titulo);

        $rows = Activity::query()
            ->where('subject_type', Titulo::class)
            ->where('subject_id', $tituloId)
            ->where('business_id', $businessId)
            ->with('causer:id,first_name,last_name,username')
            ->orderBy('created_at', 'desc')->orderBy('id', 'desc') // dois no mesmo segundo: o último gravado em cima
            ->limit(50)
            ->get();

        $entries = $rows->map(function (Activity $a) {
            $causer = $a->causer;
            $who = $causer
                ? (trim(($causer->first_name ?? '').' '.($causer->last_name ?? '')) ?: ($causer->username ?? 'Sistema'))
                : 'Sistema';

            $action = match ($a->event) {
                'created' => 'criou',
                'updated' => 'editou',
                'deleted' => 'deletou',
                default => $a->description ?: ($a->event ?? 'alterou'),
            };

            $entry = [
                'id' => $a->id,
                'when' => $a->created_at?->locale('pt_BR')->isoFormat('DD/MM HH:mm'),
                'when_iso' => $a->created_at?->toIso8601String(),
                'who' => $who,
                'action' => $action,
                'event' => $a->event,
                // Escrito para pessoas: receber, desfazer com o motivo, mudar o valor (o mesmo histórico do aplicativo).
                'texto' => $a->event === null && $a->log_name === EstornoDeBaixa::LOG ? (string) $a->description : null,
            ];

            // Diff: Spatie ActivityLog grava ['old' => [...], 'attributes' => [...]]
            // quando logOnly + logOnlyDirty + auto-tracking ativo no model.
            // Pegamos primeiro campo alterado (mostra os mais relevantes na UI).
            $props = is_array($a->properties) ? $a->properties : ($a->properties?->toArray() ?? []);
            $old = $props['old'] ?? null;
            $new = $props['attributes'] ?? null;

            if (is_array($old) && is_array($new)) {
                foreach ($new as $field => $to) {
                    $from = $old[$field] ?? null;
                    if ($from !== $to) {
                        $entry['diff'] = [
                            'field' => $field,
                            'from' => $from,
                            'to' => $to,
                        ];
                        break; // primeiro campo alterado representa o evento na UI
                    }
                }
            }

            return $entry;
        });

        return response()->json([
            'entries' => $entries,
            'total' => $entries->count(),
        ]);
    }

    /**
     * GET /financeiro/unificado/sugerir-valor
     *
     * PR I (2026-05-25) G5 auditoria — sugere valor pra novo Titulo manual
     * baseado em histórico do par (contraparte + tipo). Retorna último valor +
     * média + count pra UI mostrar "geralmente cobra R$ X (N lançamentos)".
     *
     * Query params:
     *   - contraparte: string (cliente_descricao, like %)
     *   - tipo: 'receber' | 'pagar'
     *
     * Multi-tenant Tier 0 (ADR 0093): scope business_id obrigatório.
     */
    public function sugerirValor(Request $request): JsonResponse
    {
        $businessId = (int) session('user.business_id');
        $texto = fn (string $campo): string => is_scalar($request->input($campo)) ? trim((string) $request->input($campo)) : '';
        $contraparte = $texto('contraparte');
        $tipo = $texto('tipo');

        if ($contraparte === '' || ! in_array($tipo, ['receber', 'pagar'], true)) {
            return response()->json(['count' => 0, 'ultimo_valor' => null, 'media_valor' => null]);
        }
        // US-FIN-099: a categoria do histórico, na empresa que ligou a função.
        $categoria = app(RecursosDoFinanceiro::class)->ligado($businessId, 'sugerir_categoria')
            ? ['categoria' => app(AjudaNoLancamento::class)->categoria($businessId, $tipo, $contraparte, $request->user())] : [];

        // Match permissivo: like %contraparte% (case insensitive via collation default)
        $base = $this->titulos($businessId)
            ->where('tipo', $tipo)
            ->where('cliente_descricao', 'like', "%{$contraparte}%")
            ->whereNotIn('status', ['cancelado']);

        $count = (clone $base)->count();
        if ($count === 0) {
            return response()->json(['count' => 0, 'ultimo_valor' => null, 'media_valor' => null]);
        }

        $ultimo = (clone $base)->orderByDesc('id')->first(['valor_total']);
        $media = (float) (clone $base)->avg('valor_total');

        return response()->json([
            'count'        => $count,
            'ultimo_valor' => (float) $ultimo->valor_total,
            'media_valor'  => round($media, 2),
        ] + $categoria);
    }

    /**
     * GET /financeiro/unificado/buscar-cliente
     *
     * PR J (2026-05-25) US-FIN-024 — Combobox cliente autocomplete.
     * Busca contacts (clientes + fornecedores) por nome, supplier_business_name,
     * mobile, email ou contact_id (CPF/CNPJ).
     *
     * Multi-tenant Tier 0: scope business_id obrigatório.
     */
    public function buscarCliente(Request $request): JsonResponse
    {
        $businessId = (int) session('user.business_id');
        $q = is_scalar($request->input('q')) ? trim((string) $request->input('q')) : '';

        if (mb_strlen($q) < 2) {
            return response()->json(['contacts' => []]);
        }

        // Seguimento U2 r1: nome/empresa por trecho; celular só os 4 finais exatos ou completo; CPF/CNPJ
        // (tax_number) só completo; código do contato e e-mail só iguais. Busca por número conta no limite
        // por minuto. Celular e código com cara de documento voltam inteiros só para quem vê os clientes.
        $usuario = $request->user() ?? auth()->user();
        \App\Support\Busca\LimiteDeBusca::exigir($usuario, $q);
        $veInteiro = (bool) $usuario?->can('customer.view');
        $nomeLike = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q).'%';
        $contacts = \App\Contact::where('contacts.business_id', $businessId)
            ->where(function ($w) use ($q, $nomeLike) {
                \App\Support\Busca\FiltroDePessoa::aplicar($w, $q);
                $w->orWhere('contacts.supplier_business_name', 'like', $nomeLike)
                  ->orWhere('contacts.email', $q)
                  ->orWhere('contacts.contact_id', $q);
            })
            ->whereNull('contacts.deleted_at')
            ->orderBy('contacts.name')
            ->limit(10)
            ->get(['contacts.id', 'contacts.name', 'contacts.supplier_business_name', 'contacts.mobile', 'contacts.type', 'contacts.contact_id', 'contacts.tax_number', 'contacts.email'])
            ->map(fn ($c) => [
                'id'    => $c->id,
                // Achado pelo CPF/CNPJ, pelo código com o mesmo número ou pelo e-mail: sem customer.view, só a
                // confirmação de que existe (sem nome).
                'name'  => $veInteiro || ! \App\Support\Busca\FiltroDePessoa::achouPorDocumentoOuEmail($q, [$c->tax_number, $c->contact_id], $c->email) ? $c->name : null,
                'biz'   => $veInteiro || ! \App\Support\Busca\FiltroDePessoa::achouPorDocumentoOuEmail($q, [$c->tax_number, $c->contact_id], $c->email) ? $c->supplier_business_name : null,
                'mobile' => $veInteiro ? $c->mobile : \App\Support\Busca\FiltroDePessoa::mascarar($c->mobile),
                'type'  => $c->type,
                // contact_id às vezes guarda CPF/CNPJ (11+ dígitos): para quem não vê clientes, só o final.
                'doc'   => $veInteiro || strlen((string) preg_replace('/\D/', '', (string) $c->contact_id)) < 11
                    ? $c->contact_id
                    : \App\Support\Busca\FiltroDePessoa::mascarar($c->contact_id, 2),
            ]);

        return response()->json(['contacts' => $contacts]);
    }

    // ─────────── Helpers privados ───────────

    /**
     * Onda 8c 2026-05-18 — Endpoint JSON saldo sparkline 30d.
     *
     * Retorna array de 30 pontos com saldo cumulativo dia-a-dia (D-29 ... hoje).
     * Algoritmo:
     *  1. saldo_atual = SUM(ContaBancaria.saldo_cached)
     *  2. delta_dia = SUM(receber baixas) - SUM(pagar baixas) por data_baixa
     *  3. saldo[D-29] = saldo_atual - SUM(delta_dia[D-28..hoje]) + delta_dia[D-29]
     *     (running sum a partir da baseline 30d atrás)
     *
     * Tier 0 Multi-tenant: filtra business_id explícito (não dependo do global scope
     * via Auth — query é DB direto pra ser barata o suficiente pra request inline).
     *
     * Response: { points: [{date: "2026-04-19", saldo: 1234.56, in: 100, out: 50}, ...], saldo_atual: N }
     */
    public function saldoSparkline(Request $request): JsonResponse
    {
        $businessId = (int) session('user.business_id');
        if ($businessId <= 0) {
            return response()->json(['points' => [], 'saldo_atual' => 0.0], 400);
        }

        if (app(\App\Contracts\Financeiro\TitulosDaPessoa::class)->limitada($businessId, $request->user())) {
            return response()->json(['points' => [], 'saldo_atual' => 0.0]); // soma todas as lojas: não é de quem só vê a própria (US-FIN-107)
        }

        $hoje = now()->startOfDay();
        $inicio = (clone $hoje)->subDays(29); // 30 pontos inclusivo
        $inicioStr = $inicio->toDateString();
        $hojeStr = $hoje->toDateString();

        // 1) Saldo atual (snapshot agregado das contas ativas)
        $saldoAtual = (float) ContaBancaria::where('business_id', $businessId)
            ->whereNull('deleted_at')
            ->sum('saldo_cached');

        // 2) Deltas diários: agrega TituloBaixa por data_baixa + tipo Titulo
        $rows = DB::table('fin_titulo_baixas as tb')
            ->join('fin_titulos as t', 't.id', '=', 'tb.titulo_id')
            ->where('tb.business_id', $businessId)
            ->where('t.status', '!=', 'cancelado') // não conta baixas de títulos cancelados (Wagner 2026-06-03)
            // US-FIN-096: recebimento desfeito sai junto com o estorno dele, como no cartão Recebido (UC-FUNI-25).
            ->whereNull('tb.estorno_de_id')
            ->whereNotExists(fn ($q) => $q->from('fin_titulo_baixas as e')->where('e.business_id', $businessId)->whereColumn('e.estorno_de_id', 'tb.id'))
            ->where(fn ($q) => SoDinheiro::recebidas($q, $businessId, 'tb.meio_pagamento')) // a perda não mexe no saldo
            ->whereBetween('tb.data_baixa', [$inicioStr, $hojeStr])
            ->groupBy('tb.data_baixa', 't.tipo')
            ->selectRaw('tb.data_baixa as d, t.tipo as tipo, SUM(tb.valor_baixa) as total')
            ->get();

        // Mapeia date => ['in' => x, 'out' => y]
        $byDate = [];
        foreach ($rows as $r) {
            $date = (string) $r->d;
            if (! isset($byDate[$date])) {
                $byDate[$date] = ['in' => 0.0, 'out' => 0.0];
            }
            if ($r->tipo === 'receber') {
                $byDate[$date]['in'] += (float) $r->total;
            } else {
                $byDate[$date]['out'] += (float) $r->total;
            }
        }

        // 3) Constrói série 30 pontos forward — começamos da baseline (saldo virtual há 30d)
        // saldoBaseline = saldoAtual - sumNetDelta30d
        $sumNetDelta = 0.0;
        foreach ($byDate as $v) {
            $sumNetDelta += ($v['in'] - $v['out']);
        }
        $saldoBaseline = $saldoAtual - $sumNetDelta;

        $points = [];
        $running = $saldoBaseline;
        for ($i = 0; $i < 30; $i++) {
            $date = (clone $inicio)->addDays($i)->toDateString();
            $in = $byDate[$date]['in'] ?? 0.0;
            $out = $byDate[$date]['out'] ?? 0.0;
            $running += ($in - $out);
            $points[] = [
                'date' => $date,
                'saldo' => round($running, 2),
                'in' => round($in, 2),
                'out' => round($out, 2),
            ];
        }

        return response()->json([
            'points' => $points,
            'saldo_atual' => round($saldoAtual, 2),
            'saldo_baseline_30d' => round($saldoBaseline, 2),
            'periodo' => ['inicio' => $inicioStr, 'fim' => $hojeStr],
        ]);
    }

    private function parseFilters(Request $request): array
    {
        $tabsValidas = ['all', 'open', 'rec', 'pay', 'received', 'paid', 'late'];
        $lifecycleValidos = ['ar', 're', 'ap', 'pa'];
        // US-FIN-027 (Onda 22) — workflow aprovação. Default vazio = sem filtro (mostra todos).
        $aprovacaoValidos = ['pendente', 'aprovado', 'rejeitado', 'sem_workflow'];
        // Onda 12.6 (2026-05-19) — Wagner: default compact + remove spacious.
        // Financeiro persona Eliana = densidade alta. "Espaçoso" não tinha uso.
        $densidadesValidas = ['compact', 'comfortable'];
        $periodosValidos = ['mes_atual', 'mes_anterior', '30d', '90d'];

        // Onda Polish 2026-05-18 — lifecycle aceita array OR string CSV ("ar,re").
        // Onda 12.5 (2026-05-19) — default canon REAL: TODOS lifecycle ATIVOS (canon
        // prototipo-ui/cowork/Wagner/oimpresso.com.html mostra 4 pills `fin-filter-cb on`
        // por default). Antes era array vazio (todos OFF) — não-paridade visual.
        // Se request explicit `?lifecycle=` (vazio) — respeitar intenção do user.
        $lifecycleRaw = $request->has('lifecycle')
            ? $request->input('lifecycle', [])
            : ['ar', 're', 'ap', 'pa'];
        if (is_string($lifecycleRaw)) {
            $lifecycleRaw = $lifecycleRaw === '' ? [] : explode(',', $lifecycleRaw);
        }
        if (! is_array($lifecycleRaw)) {
            $lifecycleRaw = [];
        }
        $lifecycle = array_values(array_unique(array_filter(
            array_map('strval', array_filter($lifecycleRaw, 'is_scalar')),
            fn ($x) => in_array($x, $lifecycleValidos, true)
        )));

        // US-FIN-027 (Onda 22) — parse aprovacao_status[] (CSV ou array).
        $aprovacaoRaw = $request->input('aprovacao_status', []);
        if (is_string($aprovacaoRaw)) {
            $aprovacaoRaw = $aprovacaoRaw === '' ? [] : explode(',', $aprovacaoRaw);
        }
        if (! is_array($aprovacaoRaw)) {
            $aprovacaoRaw = [];
        }
        $aprovacao = array_values(array_unique(array_filter(
            array_map('strval', $aprovacaoRaw),
            fn ($x) => in_array($x, $aprovacaoValidos, true)
        )));

        // PR E (2026-05-25) US-FIN-022 — parse aging[] (CSV ou array). 5 buckets canon BR.
        $agingValidos = ['lt30', '30-60', '60-90', 'gt90', 'gt180'];
        $agingRaw = $request->input('aging', []);
        if (is_string($agingRaw)) {
            $agingRaw = $agingRaw === '' ? [] : explode(',', $agingRaw);
        }
        if (! is_array($agingRaw)) {
            $agingRaw = [];
        }
        $aging = array_values(array_unique(array_filter(
            array_map('strval', $agingRaw),
            fn ($x) => in_array($x, $agingValidos, true)
        )));

        return [
            'tab' => in_array($request->string('tab')->toString(), $tabsValidas, true)
                ? $request->string('tab')->toString() : 'all',
            // US-FIN-029 (2026-06-10) — lente do header (segmented Caixa · A receber ·
            // A pagar). Camada 1 do filtro; chips lifecycle refinam DENTRO da lente.
            // Clamp default 'caixa' (mesmo padrão ?tab= do Fluxo) — deep-link funciona.
            'lente' => in_array($request->string('lente')->toString(), ['receber', 'pagar'], true)
                ? $request->string('lente')->toString() : 'caixa',
            'lifecycle' => $lifecycle,
            'aprovacao_status' => $aprovacao,
            'aging' => $aging,
            'overdue' => $request->boolean('overdue'),
            // Filtro "Arquivados" (Wagner 2026-06-03): mostra só cancelados/inativos.
            'arquivados' => $request->boolean('arquivados'),
            'busca' => trim($request->string('busca', '')->toString()),
            'conta' => $request->string('conta', '')->toString(),
            'categoria' => $request->string('categoria', '')->toString(),
            'periodo' => in_array($request->string('periodo')->toString(), $periodosValidos, true)
                ? $request->string('periodo')->toString() : 'mes_atual',
            // Paridade filtros WR (2026-06-03): campo de data (4 dos 6 do WR).
            // emissao | vencimento(default) | pagamento(via baixa) | competencia.
            // NF/Vendas do WR exigem link titulo->transaction (origem_id) — pendente.
            'data_campo' => in_array($request->string('data_campo')->toString(), ['vencimento', 'emissao', 'pagamento', 'competencia'], true)
                ? $request->string('data_campo')->toString() : 'vencimento',
            'data_inicio' => $request->string('data_inicio', '')->toString(),
            'data_fim' => $request->string('data_fim', '')->toString(),
            'densidade' => in_array($request->string('densidade')->toString(), $densidadesValidas, true)
                ? $request->string('densidade')->toString() : 'compact',
            // Onda 8 (2026-05-20): sort + dir. Whitelist forçada na query (não confia
            // no input). 'sort' default vazio → orderBy vencimento; 'dir' default asc.
            'sort' => $request->string('sort', '')->toString(),
            'dir' => $request->string('dir', 'asc')->toString() === 'desc' ? 'desc' : 'asc',
            // Onda 13 (2026-05-20): pagination. Defaults page 1, per_page 100.
            // Backend clampa per_page entre 20-500. Frontend mostra controls
            // se total > per_page.
            'page' => max(1, (int) $request->integer('page', 1)),
            'per_page' => max(20, min(500, (int) $request->integer('per_page', 100))),
        ];
    }

    /**
     * Seed estritamente visual/test-only para o baseline de fluxos L2.5.
     *
     * O Pest Browser renderiza a tela em outro processo HTTP; semear no processo do
     * teste nem sempre chega antes da query que monta KPIs/tabela. Este gancho roda no
     * mesmo request do controller, mas somente em APP_ENV=testing e com marcador
     * explícito do manifesto visual. Produção/local comum seguem sem side effect.
     */
    private function ensureVisregFlowTitulo(Request $request, int $businessId): void
    {
        if (! app()->environment('testing') || ! $request->boolean('_visreg_flow')) {
            return;
        }

        $userId = (int) ($request->user()?->id ?? session('user.id') ?? 1);
        // NUNCA derivar de now() nem do filtro do request: a mesma linha e escrita por
        // outros tres pontos (seeder, closure /_visreg-login, semearTituloVisualFinanceiro).
        // Fonte unica = config('visreg.fixture_date'), recorte do relogio congelado.
        $dia = (string) config('visreg.fixture_date');

        DB::table('fin_titulos')->updateOrInsert(
            ['business_id' => $businessId, 'origem' => 'manual', 'origem_id' => 987654, 'parcela_numero' => 1],
            [
                'numero' => 'VISREG-FIN-001',
                'tipo' => 'receber',
                'status' => 'aberto',
                'cliente_descricao' => 'Cliente de prova visual',
                'valor_total' => 1500.00,
                'valor_aberto' => 1500.00,
                'moeda' => 'BRL',
                'emissao' => $dia,
                'vencimento' => $dia,
                'competencia_mes' => substr($dia, 0, 7),
                'parcela_total' => 1,
                'created_by' => $userId,
                'updated_by' => $userId,
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );
    }

    private function parsePeriodo(string $periodo): array
    {
        return match ($periodo) {
            'mes_anterior' => [now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfMonth()],
            '30d' => [now()->subDays(30)->startOfDay(), now()->endOfDay()],
            '90d' => [now()->subDays(90)->startOfDay(), now()->endOfDay()],
            default => [now()->startOfMonth(), now()->endOfMonth()],
        };
    }

    /**
     * Filtro por campo de data — paridade com os filtros do WR Comercial (2026-06-03).
     * vencimento (default, back-compat) | emissao | pagamento (via baixa) | competencia (YYYY-MM).
     * NF/Vendas do WR exigem link título→transaction (origem_id), ainda pendente.
     */
    private function aplicarFiltroData($q, string $campo, string $sd, string $ed): void
    {
        match ($campo) {
            'emissao' => $q->whereBetween('emissao', [$sd, $ed]),
            'competencia' => $q->whereBetween('competencia_mes', [substr($sd, 0, 7), substr($ed, 0, 7)]),
            'pagamento' => $q->whereHas('baixas', fn ($b) => $b->whereBetween('data_baixa', [$sd, $ed])),
            default => $q->whereBetween('vencimento', [$sd, $ed]),
        };
    }

    /**
     * PR E (2026-05-25) US-FIN-022 — Aging breakdown.
     * Conta títulos vencidos (status aberto/parcial + vencimento < hoje) por
     * bucket BR canon. Usado pra chips de filtro mostrarem contagem visível
     * — "lt30 (5) · 30-60 (3) · 60-90 (1) · gt90 (0) · gt180 (0)".
     *
     * Multi-tenant Tier 0: scope business_id obrigatório.
     */
    /** @param list<'receber'|'pagar'> $tipos */
    private function agingBreakdown(int $businessId, array $tipos = ['receber', 'pagar']): array
    {
        $hoje = now()->toDateString();
        $base = $this->titulos($businessId)
            ->whereIn('tipo', $tipos)
            ->whereIn('status', ['aberto', 'parcial'])
            ->where('vencimento', '<', $hoje);

        $today = now();
        $bucketRange = function (int $minDays, int $maxDays) use ($today) {
            $maxDate = (clone $today)->subDays($minDays)->toDateString();
            $minDate = (clone $today)->subDays($maxDays)->toDateString(); // as faixas não se sobrepõem: 30 dias é só 30-60
            return [$minDate, $maxDate];
        };

        return [
            'lt30'  => (clone $base)->whereBetween('vencimento', $bucketRange(0, 29))->count(),
            '30-60' => (clone $base)->whereBetween('vencimento', $bucketRange(30, 59))->count(),
            '60-90' => (clone $base)->whereBetween('vencimento', $bucketRange(60, 89))->count(),
            'gt90'  => (clone $base)->whereBetween('vencimento', $bucketRange(90, 179))->count(),
            'gt180' => (clone $base)->whereBetween('vencimento', $bucketRange(180, 99999))->count(),
        ];
    }

    /**
     * Zera os indicadores do tipo que a pessoa não vê, e o saldo previsto (que soma os
     * dois lados e o saldo das contas). A tela também esconde esses cartões.
     *
     * @param list<'receber'|'pagar'> $tipos
     */
    private function kpisSoDosTipos(array $kpis, array $tipos): array
    {
        if (count($tipos) === 2) {
            return $kpis;
        }
        $esconder = in_array('receber', $tipos, true) ? ['pago', 'a_pagar'] : ['recebido', 'a_receber'];
        foreach ($esconder as $k) {
            $kpis[$k] = ['valor' => 0.0, 'qtd' => 0];
            $kpis['delta_pct'][$k] = null;
        }
        // O atrasado a receber de todos os períodos não tem delta; só zera pra quem não vê a receber.
        if (! in_array('receber', $tipos, true)) {
            $kpis['receber_em_atraso'] = ['valor' => 0.0, 'qtd' => 0];
        }
        $kpis['saldo_previsto'] = 0.0;
        $kpis['delta_pct']['saldo_previsto'] = null;

        return $kpis;
    }

    private function kpis(int $businessId, Carbon $start, Carbon $end, string $campo = 'vencimento'): array
    {
        // UC-FUNI-46: a parte recebida antes de o vencimento mudar conta no vencimento que valia.
        $mudaram = $campo === 'vencimento' ? MesDoRecebido::mudaram($businessId) : [];
        $atual = $this->kpisCore($businessId, $start, $end, $campo, $mudaram);
        foreach (['recebido' => 'receber', 'pago' => 'pagar'] as $cartao => $tipo) {
            $deFora = MesDoRecebido::deFora($businessId, $this->titulos($businessId), $tipo, $mudaram, $start->toDateString(), $end->toDateString());
            if ($deFora !== null) {
                $atual[$cartao]['de_fora'] = $deFora;
            }
        }

        // PR H (2026-05-25) US-FIN-023 — delta_pct vs mês anterior.
        // Calcula KPIs do período equivalente do mês anterior pra comparativo
        // visual ("Recebido R$ [redacted Tier 0] ↑+12%" — Eliana vê tendência).
        // Sem "transbordar": 31/03 menos um mês é 28/02, não 03/03. Período que fecha no fim do
        // mês compara com o mês anterior até o último dia dele.
        $startPrior = (clone $start)->subMonthNoOverflow();
        $endPrior = (clone $end)->subMonthNoOverflow();
        if ($end->isSameDay((clone $end)->endOfMonth())) {
            $endPrior = $endPrior->endOfMonth();
        }
        $anterior = $this->kpisCore($businessId, $startPrior, $endPrior, $campo, $mudaram);

        // "Quem me deve" (2026-12-11, UC-FUNI-17): o cartão A receber segue o período (bate
        // com a lista sem filtro e com o delta vs mês anterior). O atrasado de meses
        // anteriores, que não cabe no período, vem num número à parte, de todos os períodos:
        // a receber, aberto/parcial, vencido antes de hoje. Sem delta (não é do período).
        $emAtraso = $this->titulos($businessId)
            ->where('tipo', 'receber')
            ->whereIn('status', ['aberto', 'parcial'])
            ->where('vencimento', '<', now()->toDateString());
        $atual['receber_em_atraso'] = [
            'valor' => (float) (clone $emAtraso)->sum('valor_aberto'),
            'qtd' => (clone $emAtraso)->count(),
        ];

        $atual['delta_pct'] = [
            'saldo_previsto' => $this->deltaPct($anterior['saldo_previsto'], $atual['saldo_previsto']),
            'recebido'       => $this->deltaPct($anterior['recebido']['valor'], $atual['recebido']['valor']),
            'a_receber'      => $this->deltaPct($anterior['a_receber']['valor'], $atual['a_receber']['valor']),
            'pago'           => $this->deltaPct($anterior['pago']['valor'], $atual['pago']['valor']),
            'a_pagar'        => $this->deltaPct($anterior['a_pagar']['valor'], $atual['a_pagar']['valor']),
        ];

        return $atual;
    }

    /**
     * PR H (2026-05-25) — core dos KPIs (sem delta_pct).
     * Extraído pra reuso: `kpis()` chama 2x (atual + anterior) pra delta_pct.
     *
     * @param  array<int, string>  $mudaram  baixas que contam num vencimento que não é o de hoje da conta
     */
    private function kpisCore(int $businessId, Carbon $start, Carbon $end, string $campo = 'vencimento', array $mudaram = []): array
    {
        $sd = $start->toDateString();
        $ed = $end->toDateString();

        // Paridade filtros WR (2026-06-03): A receber / A pagar filtram pelo mesmo
        // campo de data escolhido (default vencimento = comportamento anterior).
        $base = $this->titulos($businessId);
        $this->aplicarFiltroData($base, $campo, $sd, $ed);

        $rec = (clone $base)->where('tipo', 'receber');
        $pay = (clone $base)->where('tipo', 'pagar');

        $aReceber = (clone $rec)->whereIn('status', ['aberto', 'parcial']);
        $aPagar = (clone $pay)->whereIn('status', ['aberto', 'parcial']);

        // Recebido / Pago = baixas (dinheiro que entrou/saiu).
        //  - campo 'pagamento': data_baixa É a data relevante → filtra direto (exato).
        //  - demais campos: filtra as baixas cujos TÍTULOS casam o campo escolhido,
        //    mantendo os cards consistentes com a lista filtrada.
        // Wagner 2026-06-03: baixas de títulos CANCELADOS (status='cancelado')
        // NÃO podem somar em RECEBIDO/PAGO — um título cancelado não é um
        // recebimento/pagamento válido (pareia com a lista, que esconde cancelado).
        // 2026-12-18: a perda quita sem dinheiro — fora (a compensação segue como antes).
        $aplicarBaixa = function ($q, string $tipo) use ($campo, $sd, $ed, $businessId, $mudaram) {
            // As situações vão por extenso, e não "diferente de cancelado": é o que deixa o banco usar o índice de
            // empresa, situação e vencimento. A US-FIN-102 limita às contas que a pessoa alcança.
            $conta = fn ($t) => app(ContasDaLoja::class)->limitar($t, $businessId, auth()->user())
                ->where('tipo', $tipo)->whereIn('status', ['aberto', 'parcial', 'quitado']);
            TituloBaixa::semEstornadas($q); // UC-FUNI-25: recebimento desfeito não é recebido
            SoDinheiro::recebidas($q, $businessId); // US-FIN-104: com a função ligada, a compensação também sai
            if ($campo === 'pagamento') {
                $q->whereBetween('data_baixa', [$sd, $ed])->whereHas('titulo', $conta);
            } else {
                MesDoRecebido::filtrar($q, $mudaram, $sd, $ed, fn ($t) => $this->aplicarFiltroData($t, $campo, $sd, $ed), $conta);
            }

            return $q;
        };

        $recebido = $aplicarBaixa(TituloBaixa::where('business_id', $businessId), 'receber');
        $pago = $aplicarBaixa(TituloBaixa::where('business_id', $businessId), 'pagar');

        // O saldo das contas é da empresa inteira: entra só para quem vê a empresa inteira (US-FIN-102).
        $limitada = app(ContasDaLoja::class)->limitada($businessId, auth()->user());
        $saldoAtual = $limitada ? 0.0 : (float) ContaBancaria::where('business_id', $businessId)->sum('saldo_cached');
        $saldoPrevisto = $saldoAtual
            + (float) (clone $aReceber)->sum('valor_aberto')
            - (float) (clone $aPagar)->sum('valor_aberto');

        // Eliana [E] 2026-06-07: KPIs RECEBIDO/PAGO mostram valor REAL pago,
        // incluindo juros + multa - desconto (paridade WR Comercial legacy
        // DÉBITO/CRÉDITO). Antes era só valor_baixa, gerando diff em
        // conferências (jan/2026: PAGO R$ [redacted Tier 0] + juros R$ [redacted Tier 0] =
        // R$ [redacted Tier 0] real vs WR2 R$ [redacted Tier 0] — diff < 1ct arredondamento).
        $totalRealExpr = 'COALESCE(SUM(valor_baixa + juros + multa - desconto), 0)';
        $recebidoAgg = (clone $recebido)->selectRaw("{$totalRealExpr} as total, COUNT(*) as qtd")->first();
        $pagoAgg = (clone $pago)->selectRaw("{$totalRealExpr} as total, COUNT(*) as qtd")->first();
        // US-FIN-104: a despesa paga em Despesas não vira baixa. No filtro por data de pagamento vale o dia em que foi paga.
        $emDespesas = $campo === 'pagamento'
            ? SoDinheiro::despesasPagas($businessId, $sd, $ed, $this->titulos($businessId))
            : SoDinheiro::despesasPagas($businessId, null, null, $base);

        // Nenhuma conta com saldo informado: o previsto é o que andou no período mais o que falta andar. Sem isso,
        // receber derruba o cartão a zero. Só na empresa que ligou a função.
        if (app(RecursosDoFinanceiro::class)->ligado($businessId, 'saldo_previsto_do_periodo')
            && ($limitada || ! ContaBancaria::where('business_id', $businessId)->whereNotNull('saldo_cached')->exists())) {
            $saldoPrevisto += (float) ($recebidoAgg->total ?? 0) - (float) ($pagoAgg->total ?? 0) - $emDespesas['valor'];
        }

        return [
            'saldo_previsto' => (float) $saldoPrevisto,
            'recebido' => [
                'valor' => (float) ($recebidoAgg->total ?? 0),
                'qtd' => (int) ($recebidoAgg->qtd ?? 0),
            ],
            'a_receber' => [
                'valor' => (float) (clone $aReceber)->sum('valor_aberto'),
                'qtd' => (clone $aReceber)->count(),
            ],
            'pago' => [
                'valor' => (float) ($pagoAgg->total ?? 0) + $emDespesas['valor'],
                'qtd' => (int) ($pagoAgg->qtd ?? 0) + $emDespesas['qtd'],
            ],
            'a_pagar' => [
                'valor' => (float) (clone $aPagar)->sum('valor_aberto'),
                'qtd' => (clone $aPagar)->count(),
            ],
        ];
    }

    /**
     * PR H (2026-05-25) US-FIN-023 — calcula delta percentual seguro.
     * Retorna null se denominador zero/negativo (evita divisão por zero e
     * +infinito visual quando KPI nasce do zero).
     */
    private function deltaPct(float $anterior, float $atual): ?float
    {
        if ($anterior <= 0) {
            return null;
        }
        return round((($atual - $anterior) / $anterior) * 100, 1);
    }

    /**
     * Mapeia Titulo (schema real) pro shape esperado pelo Index.tsx (schema do protótipo).
     */
    /**
     * Quem pode agrupar (e desfazer) parcelas. Decisão 6 do Luiz (2026-12-10): vale para quem já
     * dá baixa em contas a receber — mesmo nível de risco — além de quem tem a permissão própria.
     * Feito na checagem, não por migration, para não mexer nos papéis que as empresas já têm.
     */
    private function podeAgrupar(Request $request): bool
    {
        $user = $request->user();

        return (bool) ($user?->can('financeiro.titulo.agrupar')
            || $user?->can('financeiro.contas_receber.baixar')
            || $user?->can('superadmin'));
    }

    /**
     * POST /financeiro/unificado/renegociar — troca parcelas em aberto de uma cliente por parcelas novas, com entrada,
     * juros ou desconto (chave `crediario`). Mesma permissão de agrupar; dar desconto pede a de dispensar juros.
     */
    public function renegociar(Request $request, RenegociacaoDeTitulos $renegociacao): RedirectResponse
    {
        abort_unless($this->podeAgrupar($request), 403, 'Sem permissão para renegociar parcelas.');
        $businessId = (int) session('user.business_id');
        abort_unless(app(RegrasDaLoja::class)->ligada($businessId, Crediario::REGRA), 404);
        $valor = ['nullable', 'numeric', 'min:0', 'max:99999999', 'decimal:0,2'];
        $d = $request->validate([
            'ids' => 'required|array|min:1|max:48', 'ids.*' => 'integer|min:1|distinct',
            'acrescimo' => $valor, 'desconto' => $valor, 'entrada' => $valor,
            'parcelas' => 'required|integer|min:1|max:'.RenegociacaoDeTitulos::MAX_PARCELAS, 'primeiro' => 'required|date_format:Y-m-d',
            'conta_bancaria_id' => 'nullable|integer', 'meio_pagamento' => 'nullable|string|max:20',
        ], ['parcelas.*' => 'Escolha de 1 a 48 parcelas.', 'primeiro.*' => 'Escolha o primeiro vencimento.', '*.numeric' => 'Valor inválido.', '*.decimal' => 'Use no máximo 2 casas depois da vírgula.']);
        $desconto = RecebimentoComAcrescimo::centavos($d['desconto'] ?? 0);
        abort_if($desconto > 0 && ! $request->user()->can(RecebimentoComAcrescimo::PERMISSAO_DISPENSAR), 403, 'Seu usuário não pode dar desconto na renegociação.');
        $titulos = $this->titulos($businessId)->whereIn('id', $d['ids'])->get();
        // Só na loja da pessoa: conta de outra loja não entra no acordo (US-FIN-102).
        $this->soDaPessoa($businessId, $d['ids']);
        $titulos->each(fn (Titulo $t) => $this->autorizarTitulo($request, $t));
        // UC-VLOJ-782: o acordo sem a multa e os juros devidos também é dispensar.
        $prazo = app(RecebimentoComAcrescimo::class)->recusaDeNovoPrazo($titulos, $d['primeiro'], $request->user(), 'Este acordo', RecebimentoComAcrescimo::centavos($d['acrescimo'] ?? 0));
        if ($prazo !== null) {
            throw ValidationException::withMessages(['acrescimo' => $prazo]);
        }

        try {
            $acordo = $renegociacao->renegociar($businessId, $d['ids'], (int) $request->user()->id, [
                'acrescimo' => RecebimentoComAcrescimo::centavos($d['acrescimo'] ?? 0), 'desconto' => $desconto,
                'entrada' => RecebimentoComAcrescimo::centavos($d['entrada'] ?? 0), 'parcelas' => (int) $d['parcelas'], 'primeiro' => $d['primeiro'],
                'conta_bancaria_id' => isset($d['conta_bancaria_id']) ? (int) $d['conta_bancaria_id'] : null, 'meio' => (string) ($d['meio_pagamento'] ?? 'dinheiro'),
            ]);
        } catch (\DomainException $e) {
            throw ValidationException::withMessages(['ids' => $e->getMessage()]);
        }
        $this->situacaoDaVendaDepoisDaBaixa($businessId, $titulos->map(fn (Titulo $t) => (int) $t->id)->values()->all());

        return back()->with('success', "Acordo {$acordo['numero']} feito: {$d['parcelas']} ".((int) $d['parcelas'] === 1 ? 'parcela' : 'parcelas').' somando R$ '.number_format($acordo['total'] / 100, 2, ',', '.').'.');
    }

    /** GET /financeiro/unificado/acordos/{id}/carne e /promissoria — papel do acordo, o mesmo da venda. */
    public function papelDoAcordo(Request $request, int $id, string $papel, RenegociacaoDeTitulos $renegociacao): \Illuminate\Contracts\View\View
    {
        $businessId = (int) session('user.business_id');
        abort_unless(in_array('receber', $this->tiposVisiveis($request), true), 403);
        $this->soDaPessoa($businessId, $this->titulosDoAgrupamento($businessId, $id));
        $acordo = app(RegrasDaLoja::class)->ligada($businessId, Crediario::REGRA) ? $renegociacao->paraImprimir($businessId, $id) : null;
        abort_if($acordo === null, 404);
        $dados = app(CarneImpresso::class)->montar($businessId, $acordo['cliente_id'], 'Acordo '.$acordo['numero'], $acordo['emissao'], $acordo['parcelas']);

        return view("crediario.{$papel}", $dados + ['bobina' => $request->query('papel') === '80']);
    }

    /** @return list<int> as contas que o agrupamento ou acordo trocou */
    private function titulosDoAgrupamento(int $businessId, int $id): array
    {
        return DB::table('fin_titulo_agrupamento_itens')->where('business_id', $businessId)->where('agrupamento_id', $id)->distinct()->pluck('titulo_id')->map(fn ($v) => (int) $v)->values()->all();
    }

    /** 404 se alguma destas contas da empresa não aparece na lista da pessoa (US-FIN-102). @param list<int|string> $ids */
    private function soDaPessoa(int $businessId, array $ids): void
    {
        abort_if($this->titulos($businessId)->whereIn('id', $ids)->count() < Titulo::where('business_id', $businessId)->whereIn('id', $ids)->count(), 404);
    }

    /**
     * POST /financeiro/unificado/agrupamentos/{id}/desfazer — desfaz o agrupamento de parcelas:
     * estorna as baixas de compensação das originais e cancela a parcela nova (recusado se ela já
     * teve recebimento). Mesma permissão de agrupar. Tier 0: o grupo é procurado na empresa.
     */
    public function desfazerAgrupamento(Request $request, int $id): RedirectResponse
    {
        abort_unless($this->podeAgrupar($request), 403, 'Sem permissão para desfazer agrupamento.');
        $businessId = (int) session('user.business_id');
        $validated = $request->validate(['motivo' => 'required|string|min:3|max:255']);
        $trocadas = $this->titulosDoAgrupamento($businessId, $id);
        $this->soDaPessoa($businessId, $trocadas);
        try {
            app(\Modules\Financeiro\Services\AgrupamentoDeTitulos::class)
                ->desfazer($businessId, $id, (int) $request->user()->id, (string) $validated['motivo']);
        } catch (\InvalidArgumentException $e) {
            abort(404, $e->getMessage());
        } catch (\DomainException $e) {
            throw ValidationException::withMessages(['motivo' => $e->getMessage()]);
        }

        $this->situacaoDaVendaDepoisDaBaixa($businessId, $trocadas); // o desconto do acordo deixa de contar na venda

        return back()->with('success', 'Agrupamento desfeito: as parcelas voltaram ao aberto de antes.');
    }

    /**
     * Devolução V3.2 onda 4 · id → número (DV-xxxx) das ocorrências de devolução que deram baixa
     * nos títulos da página. Vazio sem a coluna de origem (migração do Financeiro) ou sem baixa de
     * devolução. Tier 0: só ocorrências da empresa.
     *
     * @param  \Illuminate\Support\Collection<int, Titulo>  $titulos
     * @return array<int, string>
     */
    private function ocorrenciasDasBaixas(int $businessId, \Illuminate\Support\Collection $titulos): array
    {
        $ids = $titulos
            ->flatMap(fn (Titulo $t) => $t->relationLoaded('baixas') ? $t->baixas->map(fn ($b) => $b->getAttribute('devolucao_ocorrencia_id')) : [])
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
        if ($ids === [] || ! \Illuminate\Support\Facades\Schema::hasTable('devolucao_ocorrencias')) {
            return [];
        }

        return DB::table('devolucao_ocorrencias')
            ->where('business_id', $businessId)
            ->whereIn('id', $ids)
            ->pluck('numero', 'id')
            ->mapWithKeys(fn ($numero, $id) => [(int) $id => (string) $numero])
            ->all();
    }

    /**
     * Selos "DV-0012 · item" das baixas de devolução do título: uma por ocorrência, com o valor que
     * vale (baixas − estornos), o resumo (a observação da baixa) e o link para a gaveta da
     * ocorrência. Baixas antigas (sem origem) não têm selo.
     *
     * @param  array<int, string>  $devolucoes
     * @return list<array{ocorrencia_id:int, numero:string, valor:float, resumo:string, link:string}>
     */
    private function selosDeDevolucao(Titulo $t, array $devolucoes): array
    {
        if ($devolucoes === [] || ! $t->relationLoaded('baixas')) {
            return [];
        }
        $selos = [];
        foreach ($t->baixas->sortBy('id') as $b) {
            $id = (int) $b->getAttribute('devolucao_ocorrencia_id');
            if ($id === 0 || ! isset($devolucoes[$id])) {
                continue;
            }
            $selos[$id] ??= [
                'ocorrencia_id' => $id,
                'numero' => $devolucoes[$id],
                'valor' => 0.0,
                'resumo' => '',
                'link' => '/vendas/devolucoes?ver='.$id,
            ];
            $selos[$id]['valor'] = round($selos[$id]['valor'] + (float) $b->getAttribute('valor_baixa'), 2);
            if ($selos[$id]['resumo'] === '' && $b->getAttribute('estorno_de_id') === null) {
                $selos[$id]['resumo'] = (string) $b->getAttribute('observacoes');
            }
        }

        return array_values($selos);
    }

    /**
     * @param  array<int, string>  $devolucoes  ocorrência de devolução → número (selo da baixa)
     * @param  array<int, array<string, mixed>>  $agrupamentos  título → agrupamento ativo (AgrupamentoDeTitulos::dosTitulos)
     */
    private function shapeTitulo(Titulo $t, string $hoje, string $vencendoLimite, array $devolucoes = [], array $agrupamentos = [], array $boletosComPdf = []): array
    {
        $kind = $t->tipo === 'receber' ? 'receivable' : 'payable';
        $status = $this->deriveStatus($t, $hoje, $vencendoLimite);

        // Só a baixa que vale: depois de desfeita, o lançamento em aberto não mostra data nem conta de pagamento.
        $ultimaBaixa = $this->temBaixaAtiva($t) ? $this->baixasQueValem($t)->first() : null;
        $dataBaixa = $ultimaBaixa?->data_baixa; // acesso único (Larastan ratchet: 1× data_baixa)
        // Conta exibida: a REALIZADA (baixa) tem prioridade; senão a PREVISTA (título); senão "—".
        $contaBancariaNome = data_get($ultimaBaixa, 'contaBancaria.nome')
            ?? data_get($ultimaBaixa, 'contaBancaria.account.name')
            ?? $t->contaBancaria?->nome
            ?? '—';

        $metadata = $t->metadata ?? [];
        $nfeNumero = $metadata['nfe_numero'] ?? $metadata['nfe_chave'] ?? null;
        $canal = $metadata['canal'] ?? $t->origem;

        // PR 3 (2026-05-20): metadata['descricao'] tem prioridade sobre cliente_descricao.
        // Razao: 'descricao' = descricao do ITEM/SERVICO (ex.: "Banner lona 4x1m #V-7831"),
        // enquanto 'cliente_descricao' = nome do CLIENTE quando nao ha FK contacts.id (vira
        // 'contraparte' na linha 758). Antes ?:  usava cliente_descricao como descricao →
        // FinCrossLinkify nao encontrava refs #V-/#OS-/#BL- pq descs viravam nome cliente.
        $descricao = ($metadata['descricao'] ?? null)
            ?: ($t->cliente_descricao ?: "Titulo {$t->numero}");

        $conferidoUser = $t->relationLoaded('conferidoPor') ? $t->conferidoPor : null;
        $conferidoNome = $conferidoUser
            ? trim(($conferidoUser->first_name ?? '').' '.($conferidoUser->last_name ?? '')) ?: ($conferidoUser->username ?? null)
            : null;

        return [
            'id' => $t->id,
            'kind' => $kind,
            'status' => $status,
            'descricao' => $descricao,
            'contraparte' => $t->cliente_descricao ?? '—',
            // O nome vem com a venda junto ("Fulana · #V-12"): quem diz se é a mesma cliente é o cadastro.
            'cliente_id' => $t->cliente_id === null ? null : (int) $t->cliente_id,
            'contraparte_doc' => $metadata['cliente_documento'] ?? null,
            'categoria' => $t->categoria?->nome ?? 'Sem categoria',
            'categoria_id' => $t->categoria_id,
            'plano_conta_id' => $t->plano_conta_id,
            'plano_conta_codigo' => $t->planoConta?->codigo,
            'plano_conta_nome' => $t->planoConta?->nome,
            'conta_bancaria' => $contaBancariaNome,
            'conta_bancaria_id' => $t->getAttribute('conta_bancaria_id'),
            // US-FIN-038 — pago SEM vinculação bancária: há baixa realizada mas a
            // última tem conta_bancaria_id NULL (ADR 0175 permite baixa sem conta).
            // Alimenta o pill "Conta indefinida" na linha/drawer. Não mexe em valor.
            'conta_indefinida' => $ultimaBaixa !== null
                && $ultimaBaixa->getAttribute('conta_bancaria_id') === null,
            // Forma de pagamento: a REALIZADA (última baixa) manda quando existe
            // e é read-only; senão a PREVISTA (titulo.forma_pagamento), editável.
            // Fallback `delphi_tipopagto` (metadata) pros títulos migrados do WR.
            'forma_pagamento' => $ultimaBaixa?->meio_pagamento ?? $t->forma_pagamento ?? ($metadata['delphi_tipopagto'] ?? null),
            'forma_pagamento_realizada' => $ultimaBaixa?->meio_pagamento !== null,
            // Paridade campos lançamento WR (Fase 1 — 2026-06-03): dado já disponível
            // (coluna ou metadata.delphi_* dos migrados). Fase 2 (doc/NF real, conta,
            // plano de contas, usuário WR, cheque, dt NF) exige re-import.
            'emissao' => $t->emissao?->toDateString(),
            'competencia_mes' => $t->competencia_mes,
            'condicao_pagamento' => $metadata['delphi_condicaopagto'] ?? null,
            'desconto' => (float) ($metadata['delphi_desconto'] ?? 0),
            'juros' => (float) ($metadata['delphi_juros'] ?? 0),
            // Documento = campo DOCUMENTO real do WR (NÃO o codpedido — Wagner 2026-06-03).
            // O DOCUMENTO foi redactado na migração → valor real só vem na Fase 2 (re-import
            // sem redact), junto com a Nota Fiscal. Por ora exibe nfe_numero quando houver
            // (nativos) ou "—" (migrados, pendente Fase 2).
            'documento' => $nfeNumero ?? null,
            // Paridade campos WR Fase 2 (2026-06-04, sobre base Felipe) — dado disponível.
            'numero' => $t->getAttribute('numero'),
            'parcela' => (function () use ($t) {
                $pn = $t->getAttribute('parcela_numero');
                $pt = $t->getAttribute('parcela_total');

                return $pn ? ($pt ? "{$pn}/{$pt}" : (string) $pn) : null;
            })(),
            'pedido' => $metadata['delphi_codpedido'] ?? null,
            'vencimento' => $t->vencimento?->toDateString(),
            'vencimento_label' => $t->vencimento?->locale('pt_BR')->isoFormat('ddd, DD MMM'),
            'liquidacao' => $dataBaixa?->locale('pt_BR')->isoFormat('DD MMM'),
            // Data de pagamento (data cheia da baixa). Hora completa virá no re-import (Fase 2).
            'data_pagamento' => $dataBaixa?->toDateString(),
            'valor' => (float) $t->valor_total,
            'valor_aberto' => (float) $t->valor_aberto,
            // Até que dia multa e juros já foram pagos (baixa em partes com a chave `juros_no_crediario`).
            'acrescimo_pago_ate' => $metadata[\App\Services\Loja\AcrescimoPorAtraso::PAGO_ATE] ?? null,
            'nfe_numero' => $nfeNumero,
            'canal' => $canal,
            // Onda 3 (2026-05-20): strip prefix de tag interno (SEEDER_DEMO :: , etc)
            // antes de exibir pro usuario. Tag usado pra idempotencia do seeder
            // mas nao deve vazar pra UI (Wagner viu no drawer 'SEEDER_DEMO :: ...').
            'observacao' => $t->observacoes
                ? preg_replace('/^SEEDER_DEMO\s*::\s*/', '', $t->observacoes)
                : null,
            'conferido_by' => $t->conferido_by,
            'conferido_at' => $t->conferido_at?->toIso8601String(),
            'conferido_user_nome' => $conferidoNome,
            'valor_mutavel' => ! in_array($t->status, ['quitado', 'cancelado'], true),
            // Decisão [W] 2026-12-10: título com pagamento ativo não se cancela (estorna antes).
            // Só exibição — a trava real é no servidor (`bulk` action=cancelar).
            'tem_baixa_ativa' => $this->temBaixaAtiva($t),
            // Multa e juros recebidos com o título (chave `juros_no_crediario` ou boleto pago em atraso).
            'acrescimo_recebido' => $t->relationLoaded('baixas') ? round((float) $t->baixas->sum(fn ($b) => (float) $b->getAttribute('juros') + (float) $b->getAttribute('multa')), 2) : 0.0,
            // Onda 21 #55 — Workflow aprovação (nullable: títulos sem fluxo)
            'aprovacao_status' => $t->aprovacao_status ?? null,
            // Gerar Boleto no drawer (2026-06-08) — linha digitável persistida em
            // metadata.boleto após emissão via PaymentGateway (InterDriver). Null
            // até o título ter um boleto emitido.
            'boleto' => \Modules\Financeiro\Services\BoletoPdfDosTitulos::boletoDoTitulo($metadata, $boletosComPdf),
            // US-FIN-072 — bruto / retido (NFS-e) / líquido do título a receber com retenção.
            // Só exibição: os valores vêm de RetencaoNfseTituloService::valoresDoTitulo (a mesma
            // conta da Contas a Receber), em centavos → reais. Null quando não há retenção.
            'retencao' => $this->retencaoDoTitulo($t, $metadata),
            // Devolução V3.2 onda 4: de qual ocorrência (DV-xxxx) veio cada baixa de devolução.
            'devolucoes' => $this->selosDeDevolucao($t, $devolucoes),
            // 2026-12-09: parcela a pagar gerada por uma devolução (a nota de entrada) e o
            // agrupamento ativo em que o título está.
            'devolucao_parcela' => $this->parcelaDeDevolucao($t, $metadata),
            'agrupamento' => $agrupamentos[(int) $t->id] ?? null,
        ];
    }

    /**
     * Baixa ativa pelas baixas já carregadas: não é estorno e nenhum estorno aponta para ela
     * (mesma noção de `Titulo::idsComBaixaAtiva`, sem query a mais por linha).
     */
    private function temBaixaAtiva(Titulo $t): bool
    {
        return $t->relationLoaded('baixas') && $this->baixasQueValem($t)->isNotEmpty();
    }

    /** @return \Illuminate\Support\Collection<int, TituloBaixa> na ordem em que vieram, sem estornos nem estornadas */
    private function baixasQueValem(Titulo $t): \Illuminate\Support\Collection
    {
        $estornadas = $t->baixas
            ->map(fn ($b) => $b->getAttribute('estorno_de_id'))
            ->filter(fn ($id) => $id !== null)
            ->map(fn ($id) => (int) $id)
            ->all();

        /** @var \Illuminate\Support\Collection<int, TituloBaixa> $baixas */
        $baixas = $t->baixas;

        return $baixas->filter(fn (TituloBaixa $b) => $b->getAttribute('estorno_de_id') === null
            && ! in_array((int) $b->getKey(), $estornadas, true));
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array{bruto: float, retido: float, liquido: float}|null
     */
    private function retencaoDoTitulo(Titulo $t, array $metadata): ?array
    {
        if ($t->tipo !== 'receber' || ! is_array($metadata['retencao_nfse'] ?? null)) {
            return null;
        }
        $v = app(RetencaoNfseTituloService::class)->valoresDoTitulo($t->valor_total, $metadata);
        if ($v['retido'] <= 0) {
            return null;
        }

        return ['bruto' => $v['bruto'] / 100, 'retido' => $v['retido'] / 100, 'liquido' => $v['liquido'] / 100];
    }

    /**
     * A parcela a pagar que uma ocorrência de devolução gerou (`metadata.devolucao_ocorrencia_id`,
     * gravado por ParcelaDeDevolucaoAPagar): número da ocorrência e link para a gaveta.
     *
     * @param  array<string, mixed>  $metadata
     * @return array{ocorrencia_id:int, numero:string, link:string}|null
     */
    private function parcelaDeDevolucao(Titulo $t, array $metadata): ?array
    {
        $id = (int) ($metadata['devolucao_ocorrencia_id'] ?? 0);
        if ($id <= 0 || $t->tipo !== 'pagar') {
            return null;
        }
        $numero = preg_match('/^Devolução (\S+)/u', (string) ($metadata['descricao'] ?? ''), $m) ? $m[1] : ('#'.$id);

        return ['ocorrencia_id' => $id, 'numero' => $numero, 'link' => '/vendas/devolucoes?ver='.$id];
    }

    private function deriveStatus(Titulo $t, string $hoje, string $vencendoLimite): string
    {
        if ($t->status === 'quitado') {
            return $t->tipo === 'receber' ? 'recebido' : 'pago';
        }

        $venc = $t->vencimento->toDateString();
        if ($venc < $hoje) {
            return 'atrasado';
        }
        if ($venc <= $vencendoLimite) {
            return 'vencendo';
        }

        return 'aberto';
    }

    // ════════════════════════════════════════════════════════════════════════
    // Onda 23 (2026-05-20) US-FIN-029 — OCR boleto upload OpenAI Vision.
    // KILLER feature vs Conta Azul: Eliana cola foto/PDF → sistema extrai
    // linha digitável + valor + vencimento + beneficiário automaticamente.
    // ════════════════════════════════════════════════════════════════════════

    /**
     * POST /financeiro/unificado/ocr-boleto
     * Recebe upload imagem boleto → OCR → retorna campos extraídos editáveis pra UI.
     * NÃO cria Titulo ainda — UI mostra preview + user confirma + chama POST /unificado (store).
     */
    public function ocrBoleto(Request $request, BoletoOcrService $ocr): JsonResponse
    {
        $request->validate([
            'arquivo' => 'required|file|max:5120|mimes:jpg,jpeg,png,pdf',
        ]);

        $businessId = (int) session('user.business_id');
        $userId = $request->user()?->id;
        $file = $request->file('arquivo');

        $result = $ocr->extract($file, $businessId, $userId);

        if (! ($result['success'] ?? false)) {
            return response()->json([
                'success' => false,
                'error' => $result['error'] ?? 'Falha no OCR.',
            ], 422);
        }

        $data = $result['data'];

        // Normaliza pra shape esperado pelo frontend TituloEditSheet/Novo.
        // CNPJ beneficiário NÃO retornado pro client em raw — só visualização parcial pra confirmar.
        $cnpjBenef = preg_replace('/[^0-9]/', '', $data['beneficiario_cnpj'] ?? '');
        $cnpjMasked = strlen($cnpjBenef) === 14
            ? substr($cnpjBenef, 0, 2) . '.' . substr($cnpjBenef, 2, 3) . '.xxx-' . substr($cnpjBenef, 8, 4) . '-xx'
            : null;

        return response()->json([
            'success' => true,
            'from_cache' => $result['from_cache'] ?? false,
            'cost_usd' => $result['cost_usd'] ?? 0.0,
            'extracted' => [
                'linha_digitavel' => $data['linha_digitavel'],
                'codigo_barras' => LinhaDigitavelValidator::toCodigoBarras($data['linha_digitavel']),
                'valor' => $data['valor'] ?? null,
                'vencimento' => $data['vencimento'] ?? null,
                'beneficiario_nome' => $data['beneficiario_nome'] ?? null,
                'beneficiario_cnpj_masked' => $cnpjMasked,
                'beneficiario_cnpj' => $cnpjBenef ?: null, // raw vai pro form mas tela mostra masked
                'pagador_nome' => $data['pagador_nome'] ?? null,
                'confidence' => $data['confidence'] ?? null,
                'avisos' => array_values((array) ($data['avisos'] ?? [])),
            ],
        ]);
    }

    // ════════════════════════════════════════════════════════════════════════
    // Onda 20 (2026-05-19) #50 — Anexos NF / comprovante por título.
    // ════════════════════════════════════════════════════════════════════════

    /**
     * Listar anexos de um título.
     * GET /financeiro/unificado/{id}/anexos
     */
    public function listarAnexos(Request $request, int $id): JsonResponse
    {
        $businessId = (int) session('user.business_id');
        $this->autorizarTitulo($request, $this->titulos($businessId)->find($id));

        $anexos = \Modules\Financeiro\Models\TituloAnexo::query()
            ->where('business_id', $businessId)
            ->where('titulo_id', $id)
            ->orderByDesc('created_at')
            ->get(['id', 'nome', 'mime', 'tamanho_bytes', 'uploaded_by', 'created_at']);

        return response()->json(['anexos' => $anexos]);
    }

    /**
     * Anexar arquivo a um título.
     * POST /financeiro/unificado/{id}/anexos (multipart com `arquivo`).
     */
    public function anexar(Request $request, int $id): RedirectResponse
    {
        $request->validate([
            'arquivo' => 'required|file|max:10240', // 10 MB
        ]);

        $businessId = (int) session('user.business_id');
        $userId = $request->user()?->id;

        // Validar título existe + scope multi-tenant.
        $titulo = $this->titulos($businessId)->findOrFail($id);
        $this->autorizarTitulo($request, $titulo);

        $file = $request->file('arquivo');
        $hash = hash_file('sha256', $file->getPathname());

        // Idempotência: se já existe anexo com mesmo hash, não duplica.
        $existente = \Modules\Financeiro\Models\TituloAnexo::query()
            ->where('business_id', $businessId)
            ->where('hash_sha256', $hash)
            ->first();
        if ($existente) {
            return back()->with('warning', 'Arquivo já anexado previamente.');
        }

        // Storage local privado.
        $relativePath = "financeiro/anexos/{$businessId}/{$id}/" . uniqid() . '_' . $file->getClientOriginalName();
        \Illuminate\Support\Facades\Storage::disk('local')->put($relativePath, file_get_contents($file->getPathname()));

        \Modules\Financeiro\Models\TituloAnexo::create([
            'business_id' => $businessId,
            'titulo_id' => $titulo->id,
            'nome' => $file->getClientOriginalName(),
            'path' => $relativePath,
            'mime' => $file->getMimeType(),
            'tamanho_bytes' => $file->getSize(),
            'hash_sha256' => $hash,
            'uploaded_by' => $userId,
        ]);

        return back()->with('success', 'Anexo adicionado.');
    }

    /**
     * Download anexo (stream binário via Storage::disk(local), business_id scope).
     * GET /financeiro/unificado/{id}/anexos/{anexoId}/download
     *
     * US-FIN-026 (Onda 22) — antes da Onda 22 anexos só upload+remove; agora
     * lista + baixa também. Stream direto evita signed URL extra (S3-style)
     * porque disco é local privado — controller scope + auth resolvem segurança.
     */
    public function baixarAnexo(Request $request, int $id, int $anexoId)
    {
        $businessId = (int) session('user.business_id');
        $this->autorizarTitulo($request, $this->titulos($businessId)->find($id));

        $anexo = \Modules\Financeiro\Models\TituloAnexo::query()
            ->where('business_id', $businessId)
            ->where('titulo_id', $id)
            ->findOrFail($anexoId);

        $disk = \Illuminate\Support\Facades\Storage::disk('local');
        abort_unless($disk->exists($anexo->path), 404, 'Arquivo não encontrado no storage.');

        return $disk->download($anexo->path, $anexo->nome, [
            'Content-Type' => $anexo->mime ?: 'application/octet-stream',
        ]);
    }

    /**
     * Remover anexo.
     * DELETE /financeiro/unificado/{id}/anexos/{anexoId}
     */
    public function removerAnexo(Request $request, int $id, int $anexoId): RedirectResponse
    {
        $businessId = (int) session('user.business_id');
        $this->autorizarTitulo($request, $this->titulos($businessId)->find($id));

        $anexo = \Modules\Financeiro\Models\TituloAnexo::query()
            ->where('business_id', $businessId)
            ->where('titulo_id', $id)
            ->findOrFail($anexoId);

        // Soft-delete (preserva audit trail).
        $anexo->delete();

        return back()->with('success', 'Anexo removido.');
    }

    // ════════════════════════════════════════════════════════════════════════
    // Onda 21 (2026-05-19) #55 — Workflow aprovação pagamento.
    // ════════════════════════════════════════════════════════════════════════

    /**
     * Marcar título pra aprovação (Eliana cria → status pendente).
     * POST /financeiro/unificado/{id}/solicitar-aprovacao
     */
    public function solicitarAprovacao(Request $request, int $id): RedirectResponse
    {
        $businessId = (int) session('user.business_id');
        $titulo = $this->titulos($businessId)->findOrFail($id);
        $this->autorizarTitulo($request, $titulo);

        // Apenas títulos a PAGAR em aberto/parcial podem requerer aprovação.
        if ($titulo->tipo !== 'pagar' || ! in_array($titulo->status, ['aberto', 'parcial'])) {
            return back()->with('error', 'Aprovação só pra títulos a pagar abertos.');
        }

        // forceFill: aprovacao_status não está no $fillable do Titulo; update() a descartava.
        $titulo->pedirAprovacao((int) $request->user()->id)->save();

        return back()->with('success', 'Título marcado pra aprovação.');
    }

    /**
     * Aprovar título (Wagner ou owner de permissão `financeiro.titulo.aprovar`).
     * POST /financeiro/unificado/{id}/aprovar
     */
    public function aprovar(Request $request, int $id, AprovacaoDePagamentoDoTitulo $aprovacao): RedirectResponse
    {
        // US-FIN-028 (Onda 22) — gate Spatie. Solicitar continua aberto (qualquer
        // user do biz solicita), aprovar/rejeitar precisa permissão dedicada.
        // A regra mora no serviço (dono único: esta tela e o cartão da Jana).
        $user = $request->user();
        abort_unless($user instanceof \App\User && $aprovacao->podeAprovar($user), 403, AprovacaoDePagamentoDoTitulo::SEM_PERMISSAO);

        $businessId = (int) session('user.business_id');
        $r = $aprovacao->aprovarComo($businessId, $id, $user);
        abort_unless($r['encontrado'], 404);

        return $r['aprovado']
            ? back()->with('success', 'Título aprovado.')
            : back()->with('error', (string) $r['motivo']);
    }

    /**
     * Rejeitar título com motivo obrigatório.
     * POST /financeiro/unificado/{id}/rejeitar com {motivo}.
     */
    public function rejeitar(Request $request, int $id): RedirectResponse
    {
        // US-FIN-028 (Onda 22) — mesma gate Spatie que aprovar.
        abort_unless(
            $request->user()?->can('financeiro.titulo.aprovar') || $request->user()?->can('superadmin'),
            403,
            'Sem permissão pra rejeitar títulos financeiros.'
        );

        $request->validate(['motivo' => 'required|string|max:500']);

        $businessId = (int) session('user.business_id');
        $userId = $request->user()?->id;
        $titulo = $this->titulos($businessId)->findOrFail($id);

        if ($titulo->aprovacao_status !== 'pendente') {
            return back()->with('error', 'Só títulos pendentes podem ser rejeitados.');
        }

        // forceFill: as colunas de aprovação não estão no $fillable do Titulo (de propósito —
        // nenhum form deve gravá-las), então update() as descartava EM SILÊNCIO e o fluxo de
        // aprovação nunca persistia (medido 2026-11-05, Onda22AnexosPillPermissionTest).
        $titulo->forceFill([
            'aprovacao_status' => 'rejeitado',
            'aprovado_by' => $userId,
            'aprovado_at' => now(),
            'aprovacao_motivo' => (string) $request->string('motivo'),
        ])->save();

        return back()->with('success', 'Título rejeitado.');
    }
}
