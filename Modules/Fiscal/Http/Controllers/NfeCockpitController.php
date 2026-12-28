<?php

namespace Modules\Fiscal\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Fiscal\Services\GuiaDeOutroEstado;
use Modules\Fiscal\Services\NotaDetalheService;
use Modules\Fiscal\Services\SefazCstatService;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Models\NfeEvento;
use Modules\NfeBrasil\Models\NfeInutilizacao;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;
use Modules\NfeBrasil\Services\Operacoes\CatalogoDeOperacoes;

/**
 * Cockpit NF-e · NFC-e (sub-página 2 do design Fiscal).
 *
 * Thin agregador: lê `Modules\NfeBrasil\Models\NfeEmissao` (HasBusinessScope
 * global scope — ADR 0093) e entrega lista + counts + KPIs pra Pages/Fiscal/Nfe.tsx.
 *
 * Multi-tenant Tier 0 IRREVOGÁVEL — toda query passa por business scope automático.
 * `Inertia::defer` em props caras (skill `inertia-defer-default` Tier B).
 *
 * Sem mutations no PR #1 — somente leitura. Ações (cancelar, retransmitir, CC-e)
 * em PRs subsequentes; design já reserva os botões no NotaDrawer.
 */
class NfeCockpitController extends Controller
{
    /**
     * GET /fiscal/nfe — cockpit NF-e + NFC-e (modelos 55 + 65).
     *
     * Props:
     *  - filters (search, status, tab) — para reidratar UI
     *  - counts (eager) — barra de chips
     *  - rows (deferred) — lista paginada
     *  - sefazCodes (eager) — tradução dos cStat que ESTE business tem, derivada da tabela
     *    oficial da SEFAZ (SefazCstatService). Não é lista fixa: business novo com código
     *    novo passa a ser traduzido sem deploy.
     */
    public function index(Request $request): Response
    {
        if (! auth()->user()->can('superadmin') && ! auth()->user()->can('fiscal.nfe.view')) {
            abort(403, 'Sem permissão fiscal.nfe.view');
        }

        $filters = [
            'search' => (string) $request->input('search', ''),
            'cliente' => mb_substr(trim((string) $request->input('cliente', '')), 0, 191),
            'status' => (string) $request->input('status', 'todas'),
            'tab'    => (string) $request->input('tab', 'todos'), // 'todos' = sem filtro de modelo (protótipo: "Todos os tipos")
            'focus'  => (string) $request->input('focus', ''),
            // Tamanho da página, como no protótipo (8, 25 ou 50 por página). Qualquer outro valor
            // vira 50, o tamanho de antes. A página em si vem de `?page=` (paginate() lê sozinho).
            'por_pagina' => (string) $this->porPagina($request->input('por_pagina')),
        ];

        // Onda E · destino do cartão do gerente ("nota rejeitada"): `?nota={id}` abre a gaveta
        // daquela nota mesmo que ela não esteja na 1ª página da lista. A busca passa pelo escopo
        // da empresa (HasBusinessScope) e pelo `where` explícito: id de outra empresa = null.
        $notaFoco = $this->notaFoco((int) $request->query('nota', 0));

        // Counts são baratos (SUM/COUNT scoped per business via HasBusinessScope).
        // Eager pra UI mostrar chips imediatamente.
        $counts = $this->computeCounts();

        // Rows são caras (paginate + soft join potencial em PR futura).
        // Deferred — Inertia chama via partial reload quando UI precisa.
        return Inertia::render('Fiscal/Nfe', [
            'filters'    => $filters,
            'counts'     => $counts,
            'sefazCodes' => $this->sefazCodes($this->cstatsDoBusiness()),
            'rows'       => Inertia::defer(fn () => $this->buildRowsPayload($filters)),
            'notaFoco'   => $notaFoco,
            // Botão "Eventos" do topo (UC-FNFE-94): o total que a tela de Eventos mostra ao abrir.
            'eventos30d' => Inertia::defer(fn () => $this->eventos30d()),
            // Nota que não é venda (UC-FNFE-120): nulo quando a função está desligada nesta empresa.
            'operacoes'  => $this->operacoes(),
        ]);
    }

    /** @return array{lista:list<array<string,mixed>>,filiais:list<array{id:int,nome:string}>}|null */
    private function operacoes(): ?array
    {
        $biz = (int) session('user.business_id');
        if (! FuncoesDoFiscal::ligada($biz, 'operacoes') || (! auth()->user()->can('superadmin') && ! auth()->user()->can('fiscal.nfe.acoes'))) {
            return null;
        }

        return [
            'lista' => array_map(fn (string $c) => ['chave' => $c] + array_intersect_key(CatalogoDeOperacoes::de($c), array_flip(['nome', 'origem', 'filial', 'fabrica', 'campos', 'campos_item'])),
                array_keys(CatalogoDeOperacoes::OPERACOES)),
            'filiais' => DB::table('nfe_locais_emissores as e')->join('business_locations as l', 'l.id', '=', 'e.location_id')
                ->where('e.business_id', $biz)->where('l.business_id', $biz)->orderBy('l.name')->get(['l.id', 'l.name'])
                ->map(fn ($l) => ['id' => (int) $l->id, 'nome' => (string) $l->name])->all(),
        ];
    }

    /**
     * Eventos fiscais e faixas inutilizadas dos últimos 30 dias — a mesma soma e a mesma janela
     * padrão do `total` da tela de Eventos (`EventosController::computeCounts`, `dias=30`), para
     * o número do botão ser o que a pessoa vê ao clicar. Empresa da sessão explícita nas duas.
     */
    protected function eventos30d(): int
    {
        $businessId = (int) session('user.business_id');
        $desde = now()->subDays(30);

        return NfeEvento::query()->where('business_id', $businessId)->where('created_at', '>=', $desde)->count()
            + NfeInutilizacao::query()->where('business_id', $businessId)->where('created_at', '>=', $desde)->count();
    }

    /**
     * GET /fiscal/nfe/{nota}/detalhe — Itens, Eventos SEFAZ e Auditoria da gaveta (UC-FNFE-88).
     *
     * JSON pedido quando a gaveta abre, não na lista: são três consultas por nota (e a leitura
     * do XML), caras demais para cada linha. Nota de outra empresa = 404, pelo escopo global
     * e pelo `where` explícito com a empresa da sessão.
     */
    public function detalhe(int $nota, NotaDetalheService $detalhe): JsonResponse
    {
        if (! auth()->user()->can('superadmin') && ! auth()->user()->can('fiscal.nfe.view')) {
            abort(403, 'Sem permissão fiscal.nfe.view');
        }

        $emissao = NfeEmissao::query()
            ->where('business_id', (int) session('user.business_id'))
            ->whereKey($nota)
            ->firstOrFail();

        return response()->json($detalhe->detalhe($emissao));
    }

    /** GET /fiscal/nfe/{nota}/gnre: o arquivo da guia do ICMS de outro estado, para enviar no portal da GNRE. */
    public function gnre(int $nota, GuiaDeOutroEstado $guias): \Symfony\Component\HttpFoundation\Response
    {
        abort_unless(auth()->user()->can('superadmin') || auth()->user()->can('fiscal.nfe.view'), 403, 'Sem permissão fiscal.nfe.view');
        $biz = (int) session('user.business_id');
        abort_unless(FuncoesDoFiscal::ligada($biz, 'gnre'), 404);
        $emissao = NfeEmissao::query()->where('business_id', $biz)->whereKey($nota)->firstOrFail();
        try {
            $xml = $guias->arquivo($emissao);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'Content-Disposition' => "attachment; filename=\"gnre-nfe-{$emissao->numero}.xml\""]);
    }

    /**
     * Status que "requerem ação" (chip Rejeitadas): a SEFAZ recusou (`rejeitada`), negou o uso
     * (`denegada`) ou a nota nem chegou lá (`erro_envio`). Os três se resolvem na gaveta da nota
     * (Retransmitir aceita os três) e são os mesmos que o gerente chama de "nota que não saiu"
     * (Forja NfeRejeitadaFonte). Até a onda E o `erro_envio` não entrava em chip nenhum.
     */
    public const STATUS_REQUER_ACAO = ['rejeitada', 'denegada', 'erro_envio'];

    /** Em andamento: gravada e ainda sem resposta da SEFAZ. */
    public const STATUS_PROCESSANDO = ['pendente', 'enviando'];

    /**
     * A linha da nota pedida por `?nota=`, no mesmo formato da lista, ou null quando não existe
     * nesta empresa. Dois filtros de empresa (escopo global + `where` explícito com a sessão).
     *
     * @return array<string, mixed>|null
     */
    protected function notaFoco(int $id): ?array
    {
        $businessId = (int) session('user.business_id');
        if ($id <= 0 || $businessId <= 0) {
            return null;
        }

        $nota = NfeEmissao::query()
            ->where('business_id', $businessId)
            ->whereKey($id)
            ->first();

        if (! $nota instanceof NfeEmissao) {
            return null;
        }

        return $this->mapRows(collect([$nota]))[0];
    }

    /**
     * Counts por modelo + status — barra de filtros.
     * Query única com CASE WHEN pra evitar N round-trips ao DB.
     */
    protected function computeCounts(): array
    {
        $base = NfeEmissao::query();

        $total       = (clone $base)->count();
        $nfe         = (clone $base)->where('modelo', '55')->count();
        $nfce        = (clone $base)->where('modelo', '65')->count();
        $autorizadas = (clone $base)->where('status', 'autorizada')->count();
        $rejeitadas  = (clone $base)->whereIn('status', self::STATUS_REQUER_ACAO)->count();
        $processando = (clone $base)->whereIn('status', self::STATUS_PROCESSANDO)->count();
        $canceladas  = (clone $base)->where('status', 'cancelada')->count();

        // Cancelaveis = autorizadas dentro do prazo do estado e do modelo. A lista usa a mesma
        // regra (NfeEmissao::scopeNoPrazoDeCancelar), então o número do chip é o tamanho da lista.
        $cancelaveis = (clone $base)->noPrazoDeCancelar()->count();

        return [
            'total'        => $total,
            'nfe'          => $nfe,
            'nfce'         => $nfce,
            'autorizadas'  => $autorizadas,
            'rejeitadas'   => $rejeitadas,
            'processando'  => $processando,
            'canceladas'   => $canceladas,
            'cancelaveis'  => $cancelaveis,
        ];
    }

    /**
     * Lista paginada de notas — DEFERRED (Inertia partial reload).
     * Filtrado por tab (modelo) + status + search.
     */
    protected function buildRowsPayload(array $filters): array
    {
        $query = NfeEmissao::query()->orderByDesc('emitido_em');

        // Tab → modelo
        if ($filters['tab'] === 'saida_nfe')  $query->where('modelo', '55');
        if ($filters['tab'] === 'saida_nfce') $query->where('modelo', '65');

        // Status chip
        if ($filters['status'] === 'autorizadas')  $query->where('status', 'autorizada');
        if ($filters['status'] === 'rejeitadas')   $query->whereIn('status', self::STATUS_REQUER_ACAO);
        if ($filters['status'] === 'processando')  $query->whereIn('status', self::STATUS_PROCESSANDO);
        if ($filters['status'] === 'canceladas')   $query->where('status', 'cancelada');
        // Antes de 2026-12-17 este filtro não existia: o chip "Janela 24h" contava, mas a lista vinha inteira.
        if ($filters['status'] === 'cancelaveis')  $query->noPrazoDeCancelar();

        // Cliente clicado na linha (UC-FNFE-93): só as notas cujo cliente, como a coluna mostra,
        // é exatamente este. Da venda ligada à nota (razão social, senão nome) ou do metadata.
        if (($filters['cliente'] ?? '') !== '') {
            $cliente = $filters['cliente'];
            $businessId = (int) session('user.business_id');
            $query->where(function ($q) use ($cliente, $businessId) {
                $q->whereIn('transaction_id', $this->vendasDoClienteExato($businessId, $cliente))
                  ->orWhere('metadata->dest_name', $cliente);
            });
        }

        // Busca: número, chave (44 dígitos ou parte), motivo da SEFAZ e, desde 2026-12-17
        // (UC-FNFE-92), o cliente — nome ou CPF/CNPJ do cadastro da venda ligada à nota, ou o que a
        // nota tiver em metadata. Como no protótipo: "Buscar nº, cliente, CNPJ, chave…".
        if ($filters['search'] !== '') {
            $s = preg_replace('/\D/', '', $filters['search']);
            $raw = $filters['search'];
            $businessId = (int) session('user.business_id');
            $query->where(function ($q) use ($s, $raw, $businessId) {
                if (strlen($s) >= 1) {
                    $q->where('numero', 'like', "%{$s}%")
                      ->orWhere('chave_44', 'like', "%{$s}%");
                }
                $q->orWhere('motivo', 'like', "%{$raw}%")
                  ->orWhere('metadata->dest_name', 'like', "%{$raw}%")
                  ->orWhereIn('transaction_id', $this->vendasDoCliente($businessId, $raw, $s));
                if (strlen($s) >= 3) {
                    $q->orWhere('metadata->dest_cnpj', 'like', "%{$s}%")
                      ->orWhere('metadata->dest_cpf', 'like', "%{$s}%");
                }
            });
        }

        $paginator = $query->paginate($this->porPagina($filters['por_pagina'] ?? null));

        return [
            'data' => $this->mapRows($paginator->getCollection()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page'    => $paginator->lastPage(),
                'total'        => $paginator->total(),
                'per_page'     => $paginator->perPage(),
            ],
        ];
    }

    /** Notas por página aceitas pela lista (as opções do protótipo); fora delas, 50. */
    public const POR_PAGINA = [8, 25, 50];

    protected function porPagina($valor): int
    {
        $n = (int) $valor;

        return in_array($n, self::POR_PAGINA, true) ? $n : 50;
    }

    /**
     * Vendas da empresa cujo cliente casa com a busca: nome, razão social ou CPF/CNPJ (só dígitos,
     * a partir de 3). A empresa vai explícita nas duas tabelas, porque o subselect não passa pelo
     * escopo do model (ADR 0093).
     */
    protected function vendasDoCliente(int $businessId, string $raw, string $digitos)
    {
        return DB::table('transactions as t')
            ->join('contacts as c', function ($j) use ($businessId) {
                $j->on('c.id', '=', 't.contact_id')->where('c.business_id', '=', $businessId);
            })
            ->where('t.business_id', $businessId)
            ->where(function ($w) use ($raw, $digitos) {
                $w->where('c.name', 'like', "%{$raw}%")
                  ->orWhere('c.supplier_business_name', 'like', "%{$raw}%");
                if (strlen($digitos) >= 3) {
                    $w->orWhereRaw(
                        "REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(c.tax_number, ''), c.cpf_cnpj, ''), '.', ''), '/', ''), '-', ''), ' ', '') LIKE ?",
                        ["%{$digitos}%"],
                    );
                }
            })
            ->select('t.id');
    }

    /**
     * Vendas da empresa cujo cliente se chama exatamente assim, com o nome que a coluna mostra:
     * razão social quando houver, senão o nome. Empresa explícita nas duas tabelas (ADR 0093).
     */
    protected function vendasDoClienteExato(int $businessId, string $cliente)
    {
        return DB::table('transactions as t')
            ->join('contacts as c', function ($j) use ($businessId) {
                $j->on('c.id', '=', 't.contact_id')->where('c.business_id', '=', $businessId);
            })
            ->where('t.business_id', $businessId)
            ->whereRaw("COALESCE(NULLIF(TRIM(c.supplier_business_name), ''), TRIM(c.name)) = ?", [$cliente])
            ->select('t.id');
    }

    /**
     * Cliente da venda de cada nota, numa consulta só: nome (razão social antes, como o emissor),
     * documento e UF do cadastro. Chave = transaction_id. Só da empresa.
     *
     * @param  array<int, int|null>  $transactionIds
     * @return array<int, object>
     */
    protected function clientesDasVendas(int $businessId, array $transactionIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $transactionIds))));
        if ($businessId <= 0 || $ids === []) {
            return [];
        }

        return DB::table('transactions as t')
            ->join('contacts as c', function ($j) use ($businessId) {
                $j->on('c.id', '=', 't.contact_id')->where('c.business_id', '=', $businessId);
            })
            ->where('t.business_id', $businessId)
            ->whereIn('t.id', $ids)
            ->get(['t.id', 'c.name', 'c.supplier_business_name', 'c.tax_number', 'c.cpf_cnpj', 'c.state'])
            ->keyBy('id')
            ->all();
    }

    /** @param  \Illuminate\Support\Collection<int, NfeEmissao>  $notas */
    protected function mapRows($notas): array
    {
        $businessId = (int) session('user.business_id');
        $clientes = $this->clientesDasVendas($businessId, $notas->pluck('transaction_id')->all());
        $naSefaz = $this->inutilizadasNaSefaz($businessId, $notas);

        return $notas->map(fn (NfeEmissao $e) => $this->mapRow(
            $e,
            $clientes[$e->transaction_id] ?? null,
            in_array($e->id, $naSefaz, true),
        ))->all();
    }

    /**
     * Das notas `inutilizada`, os ids cujo número está numa faixa que a SEFAZ autorizou inutilizar.
     * As outras só foram trocadas por uma nota nova na retransmissão: o `status` é o mesmo, mas o
     * número continua em aberto na SEFAZ (`NfeService::retransmitir`). Só da empresa.
     *
     * @param  \Illuminate\Support\Collection<int, NfeEmissao>  $notas
     * @return array<int, int>
     */
    protected function inutilizadasNaSefaz(int $businessId, $notas): array
    {
        $inutilizadas = $notas->where('status', 'inutilizada');
        if ($businessId <= 0 || $inutilizadas->isEmpty()) {
            return [];
        }

        $faixas = NfeInutilizacao::query()
            ->where('business_id', $businessId)
            ->where('status', 'autorizado')
            ->get(['modelo', 'serie', 'numero_de', 'numero_ate']);

        return $inutilizadas
            ->filter(fn (NfeEmissao $e) => $faixas->contains(
                fn (NfeInutilizacao $f) => (int) $f->modelo === (int) $e->modelo
                    && (int) $f->serie === (int) $e->serie
                    && (int) $e->numero >= $f->numero_de
                    && (int) $e->numero <= $f->numero_ate,
            ))
            ->pluck('id')
            ->all();
    }

    /**
     * Shape de cada linha da tabela.
     * Sem PII direto (nome cliente) no PR #1 — design exibe `dest` mas vamos
     * popular via metadata->dest_name quando emissor preencher; fallback "—".
     * Próximo PR junta com transactions/contacts pra nome+CNPJ corretos.
     */
    protected function mapRow(NfeEmissao $e, ?object $cliente = null, bool $inutilizadaNaSefaz = false): array
    {
        $metadata = $e->metadata ?? [];

        // O que a nota trouxer em metadata vale primeiro; sem isso, o cadastro do cliente da venda.
        // Em 2026-12-17 nenhuma emissão gravava dest_name, e a coluna saía "—" em toda nota.
        $docCliente = $cliente ? (string) preg_replace('/\D/', '', (string) ($cliente->tax_number ?: $cliente->cpf_cnpj)) : '';
        $nomeCliente = $cliente ? trim((string) ($cliente->supplier_business_name ?: $cliente->name)) : '';
        $ufCliente = $cliente ? strtoupper(trim((string) $cliente->state)) : '';

        return [
            'id'             => $e->id,
            'num'            => $e->numero,
            'serie'          => (int) $e->serie,
            'modelo'         => (int) $e->modelo,
            'key'            => $e->chave_44,
            'status'         => $e->status,             // pendente|autorizada|rejeitada|denegada|cancelada|inutilizada
            'cstat'          => (int) ($e->cstat ?? 0), // 100, 110, 220, 539, etc — usado pra SefazPill
            'motivo'         => $e->motivo,
            'value'          => (float) $e->valor_total,
            'emittedAtIso'   => $e->emitido_em?->toIso8601String(),
            'when'           => $e->emitido_em?->format('d/m H:i'),
            'transactionId'  => $e->transaction_id,
            'dest'           => $metadata['dest_name'] ?? ($nomeCliente !== '' ? $nomeCliente : '—'),
            'cnpj'           => $metadata['dest_cnpj'] ?? (strlen($docCliente) === 14 ? $docCliente : null),
            'cpf'            => $metadata['dest_cpf'] ?? (strlen($docCliente) === 11 ? $docCliente : null),
            'uf'             => $metadata['dest_uf'] ?? (preg_match('/^[A-Z]{2}$/', $ufCliente) ? $ufCliente : null),
            'items'          => $metadata['items_count'] ?? null,
            'cancelavel'     => $e->isCancelavel(),
            'prazoMinutos'   => NfeEmissao::prazoDeCancelamento((string) $e->modelo, $e->chave_44),
            // Só vale para a `inutilizada`: false = trocada por outra nota, número em aberto na SEFAZ.
            'inutilizadaNaSefaz' => $e->status === 'inutilizada' ? $inutilizadaNaSefaz : null,
        ];
    }

    /**
     * Códigos cStat DISTINTOS que este business realmente tem (scope multi-tenant automático).
     *
     * Serve para não despejar as 528 linhas da tabela oficial em toda request: traduz-se o que a
     * tela vai mostrar. Uma linha por código distinto — em produção biz=1 tem 4, biz=164 tem 2.
     * `cstat` nulo (falha de transmissão, antes de a SEFAZ responder) fica de fora: nesses casos a
     * tela mostra o status de domínio, não um código que não existe.
     *
     * @return array<int, int>
     */
    protected function cstatsDoBusiness(): array
    {
        return NfeEmissao::query()
            ->whereNotNull('cstat')
            ->distinct()
            ->pluck('cstat')
            ->map(fn ($c) => (int) $c)
            ->filter(fn (int $c) => $c > 0)
            ->values()
            ->all();
    }

    /**
     * Mapa {cstat => tom/rótulo} dos códigos pedidos, traduzido pela tabela oficial da SEFAZ.
     *
     * Puro e sem query de propósito — quem consulta o banco é `cstatsDoBusiness()`. Isso mantém o
     * método testável sem `nfe_emissoes` (a lane de CI não tem as migrations do NfeBrasil) e deixa
     * a fronteira explícita: aqui é tradução, lá é dado.
     *
     * @param  array<int, int|string|null>  $codigos
     * @return array<int, array{tone: string, label: string, hint: string}>
     */
    protected function sefazCodes(array $codigos): array
    {
        return app(SefazCstatService::class)->mapaPara($codigos);
    }
}
