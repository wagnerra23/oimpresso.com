<?php

namespace Modules\Financeiro\Http\Controllers;

use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Financeiro\Models\BankStatementLine;
use Modules\Financeiro\Models\ContaBancaria;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Services\Conciliacao\ConciliacaoComBaixa;
use Modules\Financeiro\Services\Conciliacao\RegrasConciliacaoService;
use Modules\Financeiro\Services\FinanceiroAuditLogger;
use Modules\Financeiro\Services\Recursos\ContasReservadas;
use Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro;
use Modules\RecurringBilling\Services\Banking\Drivers\OfxStatementDriver;

/**
 * Conciliação OFX — Onda 19 (2026-05-19) #49.
 *
 * Workflow:
 *  1. GET  /financeiro/conciliacao — lista linhas pendentes (?incluir_resolvidos=1 inclui resolvidas)
 *  2. POST /financeiro/conciliacao/upload — recebe arquivo OFX, parseia, persiste
 *  3. POST /financeiro/conciliacao/{lineId}/match — confirma match com Titulo
 *  4. POST /financeiro/conciliacao/{lineId}/ignorar — marca como ignorado
 *  5. POST /financeiro/conciliacao/{lineId}/reabrir — desfaz conciliação/ignore (volta a pendente)
 *
 * Parser OFX simples (regex). NÃO usa biblioteca externa (mantém deps enxutas).
 * Para CNAB / formatos complexos: Onda 22 com `OfxImporter` dedicated service.
 *
 * Tier 0 (re-impl #2045): a origem OFX (`fin_bank_statement_lines`) é acessada pela
 * Model BankStatementLine (BusinessScope global scope + SoftDeletes) — defesa em
 * profundidade multi-tenant. O `where('business_id', …)` explícito é mantido como
 * segunda camada. A origem API (`fin_extrato_lancamentos`) segue via `DB::table`
 * (tabela/schema distintos — fora do escopo da Model OFX); lá o filtro business_id
 * continua 100% explícito. O bulk upload (insert/dedupe) também fica em `DB::table`
 * de propósito (caminho de ingestão, não é a superfície de query Tier 0 crítica).
 *
 * Fase 1 da ADR 0236 (2026-05-31): a conciliação passou a enxergar TAMBÉM o
 * extrato sincronizado via API do banco (`fin_extrato_lancamentos`, origem
 * `api`), além do upload OFX (`fin_bank_statement_lines`, origem `ofx`). A
 * leitura é normalizada pra um shape único e cada linha carrega `origem` +
 * `uid` ("ofx:123" / "api:456"); match/ignorar resolvem a tabela certa pela
 * `origem`. NÃO há migração de dado — só leitura unificada + status na linha API.
 * @see memory/decisions/0236-extrato-conciliacao-modelo-unificado.md
 *
 * Auditoria (append-only): match/ignorar/reabrir registram quem+o quê+quando via
 * FinanceiroAuditLogger (PII redacted, business_id preservado — ADR 0093 + Wave 14 D7.a).
 */
class ConciliacaoController extends Controller
{
    private const POR_PAGINA = 200;

    /** Distância máxima entre o dia no banco e o vencimento para sugerir o título. */
    private const JANELA_SUGESTAO_DIAS = 3;

    /**
     * Gate de permissão (Camada 3 Spatie). Até 2026-09-23 este controller não
     * verificava permissão nenhuma — rota e FormRequest só exigiam login.
     * O escopo por business_id segue no corpo dos métodos; isto fecha o acesso
     * DENTRO da empresa. Admin#{biz} passa pelo Gate::before (AuthServiceProvider).
     */
    public function __construct()
    {
        $this->middleware('can:financeiro.conciliacao.manage');
        // US-FIN-105: a linha de uma conta reservada a outras pessoas não se confirma, lança, ignora nem reabre pelo id.
        $this->middleware(function (Request $request, \Closure $next) {
            $fora = app(ContasReservadas::class)->idsBloqueados((int) session('user.business_id'), $request->user());
            abort_if($fora !== [] && $request->route('lineId') !== null && $this->conciliacaoTable($request->input('origem') === 'api' ? 'api' : 'ofx')
                ->where('id', (int) $request->route('lineId'))->whereIn('conta_bancaria_id', $fora)->exists(), 404);

            return $next($request);
        });
    }

    public function index(Request $request): Response
    {
        $businessId = (int) session('user.business_id');

        // Toggle "ver conciliados/ignorados" — quando ligado, inclui linhas
        // resolvidas pra permitir reabrir (undo). Default (não setado) mantém o
        // fluxo original: só pendente/sugerido. Vale pras 2 origens (OFX + API).
        $incluirResolvidos = $request->boolean('incluir_resolvidos');
        $statusFiltro = $incluirResolvidos
            ? ['pendente', 'sugerido', 'conciliado', 'ignorado']
            : ['pendente', 'sugerido'];

        // US-FIN-102: extrato grande vem em páginas de 200, e a busca procura em todas as linhas, não só nas da tela.
        $busca = mb_substr(trim((string) $request->query('busca', '')), 0, 100);
        $pagina = max(1, min(500, (int) $request->query('pagina', '1')));
        $ate = $pagina * self::POR_PAGINA + 1; // uma a mais diz se há outra página
        $parecido = '%'.addcslashes($busca, '%_\\').'%';

        // OFX (upload manual): pendentes/sugeridas (+ resolvidas se o toggle ligado).
        // Tier 0 (re-impl #2045): roteado pela Model BankStatementLine — BusinessScope
        // (business_id) + SoftDeletes (deleted_at) são aplicados pelos global scopes;
        // mantemos o where('business_id', …) EXPLÍCITO como defesa em profundidade.
        // `->toBase()->get()` devolve stdClass: payload Inertia byte-for-byte idêntico
        // ao DB::table anterior (casts da Model NÃO reformatam datas/decimais no wire);
        // os scopes são aplicados antes do toBase() (Eloquent\Builder::toBase() chama applyScopes()).
        $linhas = $this->linhasDaPessoa(BankStatementLine::where('business_id', $businessId), $businessId)
            ->whereIn('status', $statusFiltro)
            ->when($busca !== '', fn ($q) => $q->where('descricao', 'like', $parecido))
            ->orderBy('data_movimento', 'desc')->orderBy('id', 'desc')
            ->limit($ate)
            ->toBase()
            ->get()
            ->map(fn ($l) => $this->normalizeOfx($l));

        // API (sync banco): linhas nunca avaliadas (status NULL) + sugeridas.
        // Guard hasColumn: degrada pra OFX-only enquanto a migration Fase 1 não rodou.
        if ($this->apiConciliavel()) {
            $api = $this->linhasDaPessoa(DB::table('fin_extrato_lancamentos')->where('business_id', $businessId), $businessId)
                ->where(function ($q) use ($incluirResolvidos) {
                    $q->whereNull('status')->orWhere('status', 'sugerido');
                    if ($incluirResolvidos) {
                        $q->orWhereIn('status', ['conciliado', 'ignorado']);
                    }
                })
                ->when($busca !== '', fn ($q) => $q->where('descricao', 'like', $parecido))
                ->orderBy('data', 'desc')->orderBy('id', 'desc')
                ->limit($ate)
                ->get()
                ->map(fn ($l) => $this->normalizeApi($l));

            $linhas = $linhas->concat($api)->sortByDesc('data_movimento')->values();
        }

        $temMais = $linhas->count() >= $ate;
        $linhas = $linhas->slice(($pagina - 1) * self::POR_PAGINA, self::POR_PAGINA)->values();

        // FIN-4b (2026-09-23): a coluna "Sistema" do protótipo mostra o título
        // vinculado/sugerido. Leitura só de exibição — nada é criado nem editado
        // (Automation Anti-hook do charter: "Não cria/edita Titulo").
        $linhas = $this->anexarTitulos($businessId, $linhas);

        $stats = $this->statsConsolidados($businessId);

        // ContaBancaria.nome é accessor que lê de Account.name (eager load needed)
        $contas = app(ContasReservadas::class)->semReservadas(ContaBancaria::where('business_id', $businessId), $businessId, $request->user())
            ->with('account:id,name')
            ->get(['id', 'account_id'])
            ->map(fn ($c) => ['id' => $c->id, 'nome' => $c->nome]);

        return Inertia::render('Financeiro/Conciliacao/Index', [
            'linhas' => $linhas,
            'stats' => $stats,
            // FIN-4b: "Período" + "Total no extrato" do protótipo. Agregado das DUAS
            // origens, todas as situações — mesmo universo dos 4 contadores de `stats`,
            // não a fila filtrada/limitada a 200. Deferido (RUNBOOK-inertia-defer-pattern).
            'resumo' => Inertia::defer(fn () => $this->resumoExtrato($businessId)),
            'contas' => $contas,
            'filters' => [
                'incluir_resolvidos' => $incluirResolvidos,
                'busca' => $busca,
                'pagina' => $pagina,
                'tem_mais' => $temMais,
            ],
            // US-FIN-099: funções ligadas na empresa, e as contas em aberto para dividir uma linha (só quando a gaveta abre).
            'recursos' => app(RecursosDoFinanceiro::class)->daEmpresa($businessId),
            'planosConta' => Inertia::optional(fn () => \Modules\Financeiro\Models\PlanoConta::where('business_id', $businessId)->where('ativo', true)
                ->where('aceita_lancamento', true)->orderBy('codigo')->get(['id', 'codigo', 'nome', 'tipo', 'nivel'])),
            'abertos' => Inertia::optional(fn () => $this->titulos($businessId)->whereIn('status', ['aberto', 'parcial'])
                ->where('tipo', $request->input('lado') === 'pagar' ? 'pagar' : 'receber')->orderBy('vencimento')->limit(300)
                ->get(['id', 'numero', 'cliente_descricao', 'valor_aberto', 'vencimento'])
                ->map(fn (Titulo $t) => ['id' => (int) $t->id, 'numero' => $t->numero, 'descricao' => $t->getAttribute('cliente_descricao'),
                    'aberto' => round((float) $t->valor_aberto, 2), 'vencimento' => $t->vencimento?->toDateString()])),
        ]);
    }

    /** @return \Illuminate\Database\Eloquent\Builder<Titulo> as contas que esta pessoa vê */
    private function titulos(int $businessId): \Illuminate\Database\Eloquent\Builder
    {
        return app(\Modules\Financeiro\Services\Recursos\ContasDaLoja::class)->limitar(Titulo::query()->where('fin_titulos.business_id', $businessId), $businessId, auth()->user());
    }

    private function linhasDaPessoa(mixed $q, int $businessId): mixed
    {
        return app(ContasReservadas::class)->semLinhasReservadas($q, $businessId, auth()->user());
    }

    /** Fase 1 ADR 0236: extrato API só é conciliável após a migration que adiciona `status`. */
    private function apiConciliavel(): bool
    {
        return Schema::hasTable('fin_extrato_lancamentos')
            && Schema::hasColumn('fin_extrato_lancamentos', 'status');
    }

    /** Normaliza linha OFX (`fin_bank_statement_lines`) pro shape único da tela. */
    private function normalizeOfx(object $l): array
    {
        return [
            'uid'            => 'ofx:' . $l->id,
            'origem'         => 'ofx',
            'id'             => (int) $l->id,
            'data_movimento' => $l->data_movimento,
            'descricao'      => $l->descricao,
            'valor'          => (float) $l->valor, // OFX já guarda valor com sinal.
            'tipo'           => $l->tipo,
            'status'         => $l->status,
            'titulo_id'      => $l->titulo_id !== null ? (int) $l->titulo_id : null,
            'match_score'    => $l->match_score !== null ? (float) $l->match_score : null,
            'source_file'    => $l->source_file,
        ];
    }

    /** Normaliza linha API (`fin_extrato_lancamentos`) pro mesmo shape. */
    private function normalizeApi(object $l): array
    {
        // API guarda valor positivo + tipo C/D separado → converte pra valor com sinal.
        $signed = $l->tipo === 'D' ? -abs((float) $l->valor) : abs((float) $l->valor);

        return [
            'uid'            => 'api:' . $l->id,
            'origem'         => 'api',
            'id'             => (int) $l->id,
            'data_movimento' => $l->data,
            'descricao'      => $l->descricao,
            'valor'          => $signed,
            'tipo'           => $l->tipo === 'C' ? 'credit' : 'debit',
            'status'         => $l->status ?? 'pendente', // NULL = nunca avaliada → exibe "pendente".
            'titulo_id'      => isset($l->titulo_id) ? (int) $l->titulo_id : null,
            'match_score'    => isset($l->match_score) ? (float) $l->match_score : null,
            'source_file'    => null, // API não tem arquivo; front mostra chip "Banco".
        ];
    }

    /** Stats consolidados das duas origens (API status NULL conta como pendente). */
    private function statsConsolidados(int $businessId): array
    {
        // OFX via Model (BusinessScope + SoftDeletes aplicam business_id/deleted_at);
        // where('business_id', …) explícito mantido como defesa em profundidade.
        $ofxBase = fn () => $this->linhasDaPessoa(BankStatementLine::where('business_id', $businessId), $businessId);

        $stats = [
            'pendentes'   => (clone $ofxBase())->where('status', 'pendente')->count(),
            'sugeridos'   => (clone $ofxBase())->where('status', 'sugerido')->count(),
            'conciliados' => (clone $ofxBase())->where('status', 'conciliado')->count(),
            'ignorados'   => (clone $ofxBase())->where('status', 'ignorado')->count(),
        ];

        if ($this->apiConciliavel()) {
            $apiBase = fn () => $this->linhasDaPessoa(DB::table('fin_extrato_lancamentos')->where('business_id', $businessId), $businessId);
            $stats['pendentes']   += (clone $apiBase())->where(fn ($q) => $q->whereNull('status')->orWhere('status', 'pendente'))->count();
            $stats['sugeridos']   += (clone $apiBase())->where('status', 'sugerido')->count();
            $stats['conciliados'] += (clone $apiBase())->where('status', 'conciliado')->count();
            $stats['ignorados']   += (clone $apiBase())->where('status', 'ignorado')->count();
        }

        return $stats;
    }

    /**
     * FIN-4b: anexa a cada linha o resumo do título vinculado (sugerido ou conciliado),
     * pra coluna "Sistema" do protótipo. Uma query só (whereIn), business-scoped.
     * Linha sem título, ou com título de outro business/excluído, recebe `titulo => null`.
     */
    private function anexarTitulos(int $businessId, \Illuminate\Support\Collection $linhas): \Illuminate\Support\Collection
    {
        $ids = $linhas->pluck('titulo_id')->filter()->unique()->values();

        $titulos = $ids->isEmpty()
            ? collect()
            // Titulo aplica BusinessScope + SoftDeletes; where explícito = defesa em profundidade.
            : $this->titulos($businessId)
                ->whereIn('id', $ids)
                ->get(['id', 'numero', 'tipo', 'cliente_descricao', 'valor_total', 'vencimento'])
                ->keyBy('id');

        return $linhas->map(function (array $l) use ($titulos) {
            $t = $l['titulo_id'] !== null ? $titulos->get($l['titulo_id']) : null;
            $l['titulo'] = $t === null ? null : [
                'id'          => (int) $t->id,
                'numero'      => $t->numero,
                'tipo'        => $t->tipo,
                'descricao'   => $t->cliente_descricao,
                'valor_total' => round((float) $t->getAttribute('valor_total'), 2),
                'vencimento'  => $t->vencimento?->toDateString(),
            ];

            return $l;
        })->values();
    }

    /**
     * FIN-4b: período e totais do extrato — as DUAS origens, todas as situações
     * (mesmo universo de `statsConsolidados`). Sinal igual ao que a tela mostra:
     * OFX já guarda valor com sinal; API guarda positivo + tipo, e `D` vira negativo
     * (mesma regra de `normalizeApi`). Arredondado a 2 casas.
     *
     * @return array{periodo_inicio: ?string, periodo_fim: ?string, entradas: float, saidas: float, linhas: int}
     */
    private function resumoExtrato(int $businessId): array
    {
        $ofx = $this->linhasDaPessoa(BankStatementLine::where('business_id', $businessId), $businessId)
            ->toBase()
            ->selectRaw('MIN(data_movimento) AS ini, MAX(data_movimento) AS fim, COUNT(*) AS n')
            ->selectRaw('COALESCE(SUM(CASE WHEN valor > 0 THEN valor ELSE 0 END), 0) AS entradas')
            ->selectRaw('COALESCE(SUM(CASE WHEN valor < 0 THEN valor ELSE 0 END), 0) AS saidas')
            ->first();

        $ini = $ofx->ini;
        $fim = $ofx->fim;
        $entradas = (float) $ofx->entradas;
        $saidas = (float) $ofx->saidas;
        $n = (int) $ofx->n;

        if ($this->apiConciliavel()) {
            $api = $this->linhasDaPessoa(DB::table('fin_extrato_lancamentos')->where('business_id', $businessId), $businessId)
                ->selectRaw('MIN(data) AS ini, MAX(data) AS fim, COUNT(*) AS n')
                ->selectRaw("COALESCE(SUM(CASE WHEN tipo = 'D' THEN 0 ELSE ABS(valor) END), 0) AS entradas")
                ->selectRaw("COALESCE(SUM(CASE WHEN tipo = 'D' THEN -ABS(valor) ELSE 0 END), 0) AS saidas")
                ->first();

            if ((int) $api->n > 0) {
                $ini = $ini === null ? $api->ini : min($ini, $api->ini);
                $fim = $fim === null ? $api->fim : max($fim, $api->fim);
            }
            $entradas += (float) $api->entradas;
            $saidas += (float) $api->saidas;
            $n += (int) $api->n;
        }

        return [
            'periodo_inicio' => $ini !== null ? substr((string) $ini, 0, 10) : null,
            'periodo_fim'    => $fim !== null ? substr((string) $fim, 0, 10) : null,
            'entradas'       => round($entradas, 2),
            'saidas'         => round($saidas, 2),
            'linhas'         => $n,
        ];
    }

    /**
     * Upload arquivo OFX + parser básico.
     * Aceita multipart com campo `arquivo` (.ofx text-based).
     * Detecta transações via OFX tags <STMTTRN>...</STMTTRN>.
     */
    public function upload(Request $request): RedirectResponse
    {
        $request->validate([
            'arquivo' => 'required|file|max:10240', // 10 MB max
            'conta_bancaria_id' => [
                'nullable', 'integer',
                \Illuminate\Validation\Rule::exists('fin_contas_bancarias', 'id')->where('business_id', (int) session('user.business_id')),
                \Illuminate\Validation\Rule::notIn(app(ContasReservadas::class)->idsBloqueados((int) session('user.business_id'), $request->user())),
            ],
        ]);

        $businessId = (int) session('user.business_id');
        $userId = $request->user()?->id;
        $file = $request->file('arquivo');
        $content = (string) file_get_contents($file->getPathname());
        $sourceFile = $file->getClientOriginalName();

        // Parser OFX simples — regex pra STMTTRN blocks.
        // Formato OFX: <STMTTRN><TRNTYPE>...</TRNTYPE><DTPOSTED>20260520</DTPOSTED>
        //              <TRNAMT>-30000.00</TRNAMT><FITID>...</FITID><MEMO>...</MEMO></STMTTRN>
        // Banco brasileiro costuma exportar em Windows-1252: gravar os bytes crus corta a descrição no 1º acento.
        $utf8 = mb_check_encoding($content, 'UTF-8');
        $contaId = $request->integer('conta_bancaria_id') ?: null;
        $transacoes = [];
        $semFitid = [];
        if (preg_match_all('#<STMTTRN>(.+?)</STMTTRN>#s', $content, $matches)) {
            foreach ($matches[1] as $block) {
                $get = function (string $tag) use ($block, $utf8): ?string {
                    if (! preg_match('#<' . $tag . '>([^<\r\n]+)#', $block, $m)) {
                        return null;
                    }

                    return trim($utf8 ? $m[1] : mb_convert_encoding($m[1], 'UTF-8', 'Windows-1252'));
                };
                // Mesma leitura do extrato por conta: vírgula é decimal ("-1.234,56"), texto que não é número é pulado.
                $valor = OfxStatementDriver::valor($get('TRNAMT'));
                $data = (string) $get('DTPOSTED');
                if ($valor === null || ! preg_match('/^\d{8}/', $data)) {
                    continue;
                }
                $fitid = $get('FITID');
                if (! $fitid) {
                    // Sem FITID a chave sai do conteúdo, e dois Pix iguais no dia têm o mesmo conteúdo: a repetição
                    // leva a ordem dela no arquivo. A 1ª mantém a chave de sempre, e reimportar não duplica.
                    $hash = 'auto-' . md5($block);
                    $semFitid[$hash] = ($semFitid[$hash] ?? 0) + 1;
                    $fitid = $semFitid[$hash] === 1 ? $hash : $hash . '-' . $semFitid[$hash];
                }
                $transacoes[] = [
                    'business_id' => $businessId,
                    'conta_bancaria_id' => $contaId,
                    'fitid' => $fitid,
                    'data_movimento' => CarbonImmutable::createFromFormat('Ymd', substr($data, 0, 8))->toDateString(),
                    'descricao' => mb_substr($get('MEMO') ?: $get('NAME') ?: 'Transação importada', 0, 255),
                    'valor' => $valor,
                    'tipo' => $this->detectarTipo($get('TRNTYPE'), $valor),
                    'memo' => $get('MEMO') !== null ? mb_substr($get('MEMO'), 0, 500) : null,
                    'status' => 'pendente',
                    'source_file' => $sourceFile,
                    'uploaded_by' => $userId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
        }

        if (empty($transacoes)) {
            return back()->with('error', 'Nenhuma transação encontrada no arquivo OFX. Verifique formato.');
        }

        [$transacoes, $recusadas] = $this->separarJaImportadas($businessId, $contaId, $transacoes);

        // Insert idempotente — insertOrIgnore é atômico no banco: pula linhas que
        // violam o unique (business_id, conta, fitid). Dois uploads concorrentes do mesmo
        // arquivo (double-click / retry) NÃO causam mais QueryException/500 — antes,
        // o check-then-insert (exists() + insert()) tinha uma janela de corrida onde
        // ambos passavam no exists() e o segundo insert estourava o constraint.
        // É insertOrIgnore (e não upsert) de propósito: a semântica é PULAR
        // duplicados, nunca sobrescrever — uma linha já conciliada/sugerida não pode
        // ser revertida por um reimport do mesmo extrato.
        // Em lotes: evita estourar bind vars / max_allowed_packet em arquivo grande.
        $count = 0;
        foreach (array_chunk($transacoes, 500) as $lote) {
            $count += DB::table('fin_bank_statement_lines')->insertOrIgnore($lote);
        }

        // Sugestão automática de match (fuzzy: valor + data ±3 dias).
        $this->sugerirMatches($businessId);

        $aviso = $recusadas === 0 ? '' : " {$recusadas} ficaram de fora: o identificador delas já existe com outra data ou outro valor. "
            . ($contaId === null ? 'Se o arquivo é de outra conta, escolha a conta e importe de novo.' : 'Confira se a conta escolhida é a do arquivo.');

        return back()->with('success', "OFX processado: {$count} novas transações importadas.{$aviso}");
    }

    /**
     * Tira do lote o que já está gravado e conta o que o banco recusaria sem ser repetição.
     *
     * O FITID só é único dentro da conta, e a conta é opcional no envio. Por isso a mesma transação
     * (FITID, data e valor) já importada SEM conta não entra de novo quando o arquivo volta com a conta
     * escolhida, nem o contrário. Com o mesmo FITID e outra data ou outro valor, na mesma conta, é outra
     * transação que a chave não deixa entrar: sai no aviso, nunca em silêncio.
     *
     * Sem filtro de deleted_at de propósito: o índice único não distingue linha apagada.
     *
     * @param  list<array<string, mixed>>  $transacoes
     * @return array{0: list<array<string, mixed>>, 1: int}
     */
    private function separarJaImportadas(int $businessId, ?int $contaId, array $transacoes): array
    {
        $assinatura = fn (string $data, $valor): string => substr($data, 0, 10) . '|' . number_format((float) $valor, 2, '.', '');

        $gravadas = [];
        foreach (array_chunk(array_values(array_unique(array_column($transacoes, 'fitid'))), 1000) as $fitids) {
            $linhas = DB::table('fin_bank_statement_lines')
                ->where('business_id', $businessId)
                ->whereIn('fitid', $fitids)
                ->get(['fitid', 'conta_bancaria_id', 'data_movimento', 'valor']);
            foreach ($linhas as $l) {
                $gravadas[mb_strtolower($l->fitid)][(int) $l->conta_bancaria_id] = $assinatura((string) $l->data_movimento, $l->valor);
            }
        }

        $novas = [];
        $recusadas = 0;
        foreach ($transacoes as $t) {
            $chave = mb_strtolower($t['fitid']); // o índice do MySQL não distingue maiúscula
            $minha = $assinatura($t['data_movimento'], $t['valor']);
            $porConta = $gravadas[$chave] ?? [];
            if (isset($porConta[(int) $contaId])) {
                $recusadas += $porConta[(int) $contaId] === $minha ? 0 : 1;

                continue;
            }
            $semConta = $contaId === null ? $porConta : array_intersect_key($porConta, [0 => true]);
            if (in_array($minha, $semConta, true)) {
                continue;
            }
            $gravadas[$chave][(int) $contaId] = $minha;
            $novas[] = $t;
        }

        return [$novas, $recusadas];
    }

    /**
     * Confirma match com Titulo.
     * POST /financeiro/conciliacao/{lineId}/match com {titulo_id, origem?}.
     *
     * Fase 1 ADR 0236: `origem` (ofx|api) decide a tabela. Default `ofx` —
     * retrocompat com chamadas antigas que só mandavam {titulo_id}.
     */
    public function match(Request $request, int $lineId): RedirectResponse
    {
        $request->validate([
            'titulo_id' => 'required_without:titulos|integer',
            'origem'    => 'nullable|in:ofx,api',
            'titulos'   => 'sometimes|array|min:1|max:50',
            'titulos.*.titulo_id' => 'required|integer|distinct',
            'titulos.*.valor'     => 'nullable|numeric|min:0.01|decimal:0,2',
        ]);
        $businessId = (int) session('user.business_id');
        $userId = $request->user()?->id;
        if (($resposta = $this->conciliarBaixando($request, $businessId, $lineId)) !== null) {
            return $resposta;
        }
        $tituloId = $request->integer('titulo_id');

        // Tier 0 (ADR 0093): o título tem de ser da empresa da sessão. O `where` explícito
        // não depende do BusinessScope global (que superadmin ignora). Título de outra
        // empresa = 404, sem gravar nada na linha (UC-FCC-23).
        abort_unless(
            $this->titulos($businessId)->whereKey($tituloId)->exists(),
            404
        );

        // Fase 1 ADR 0236: conciliacaoTable() resolve a tabela certa pela origem
        // (OFX/API). $afetadas alimenta a auditoria (quantas linhas o UPDATE tocou).
        $origem = (string) $request->input('origem', 'ofx');
        $origem = $origem === 'api' && $this->apiConciliavel() ? 'api' : 'ofx';
        [$motivo, $afetadas] = DB::transaction(function () use ($businessId, $origem, $lineId, $tituloId, $userId): array {
            // A trava no título faz duas confirmações do mesmo título entrarem uma de cada vez.
            $titulo = Titulo::query()->where('business_id', $businessId)->whereKey($tituloId)->lockForUpdate()->firstOrFail();
            $linha = $this->conciliacaoTable($origem)->where('id', $lineId)->where('business_id', $businessId)->first();
            abort_if($linha === null, 404);

            $motivo = $this->motivoParaNaoConciliar($businessId, $origem, $linha, $titulo);
            if ($motivo !== null) {
                return [$motivo, 0];
            }

            return [null, $this->conciliacaoTable($origem)
                ->where('id', $lineId)
                ->where('business_id', $businessId)
                ->update([
                    'status'        => 'conciliado',
                    'titulo_id'     => $tituloId,
                    'conciliado_by' => $userId,
                    'conciliado_at' => now(),
                    'updated_at'    => now(),
                ])];
        });
        if ($motivo !== null) {
            return back()->with('error', $motivo);
        }

        // Auditoria append-only (ADR 0093 + Wave 14 D7.a) — quem/o quê/quando.
        // business_id/titulo_id são chaves operacionais (não redacionadas).
        app(FinanceiroAuditLogger::class)->info(
            'conciliacao.match: linha conciliada com título',
            [
                'business_id' => $businessId,
                'line_id' => $lineId,
                'titulo_id' => $tituloId,
                'status' => 'conciliado',
                'user_id' => $userId,
                'afetadas' => $afetadas,
            ]
        );

        return back()->with('success', 'Conciliação confirmada.');
    }

    /**
     * US-FIN-099: na empresa que ligou, confirmar dá baixa, e uma linha pode pagar várias contas. null = segue o vínculo
     * de sempre (função desligada, ou conta já paga que a pessoa só está conferindo).
     */
    private function conciliarBaixando(Request $request, int $businessId, int $lineId): ?RedirectResponse
    {
        $ligado = app(RecursosDoFinanceiro::class)->ligado($businessId, 'conciliar_baixando');
        $partes = $request->input('titulos');
        if (! $ligado) {
            abort_if($partes !== null, 404);

            return null;
        }
        $partes = array_values(array_map(fn (array $p) => ['titulo_id' => (int) $p['titulo_id'], 'valor' => isset($p['valor']) ? (float) $p['valor'] : null],
            $partes ?? [['titulo_id' => $request->integer('titulo_id')]]));
        if (count($partes) === 1 && Titulo::query()->where('business_id', $businessId)->whereKey($partes[0]['titulo_id'])->where('status', 'quitado')->exists()) {
            return null;
        }
        // Conta de outra loja não existe para quem só vê a própria (US-FIN-102).
        $ids = array_unique(array_column($partes, 'titulo_id'));
        abort_unless($this->titulos($businessId)->whereIn('id', $ids)->count() === count($ids), 404);
        $this->exigirBaixa($request);
        $origem = $this->origem($request);
        try {
            $titulos = app(ConciliacaoComBaixa::class)->confirmar($businessId, $origem, $lineId, $partes, (int) $request->user()->id);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }
        $this->auditar('conciliacao.baixar: linha conciliada com baixa', $businessId, $lineId, ['titulos' => $titulos, 'origem' => $origem]);

        return back()->with('success', count($titulos) === 1 ? 'Conciliação confirmada e baixa feita.' : 'Conciliação confirmada: '.count($titulos).' contas baixadas.');
    }

    /** US-FIN-099: a linha do extrato vira um lançamento já pago (tarifa, juros do banco, rendimento). */
    public function lancar(Request $request, int $lineId): RedirectResponse
    {
        $businessId = (int) session('user.business_id');
        app(RecursosDoFinanceiro::class)->exigir($businessId, 'lancar_do_extrato');
        $this->exigirBaixa($request);
        $daEmpresa = fn (string $tabela) => \Illuminate\Validation\Rule::exists($tabela, 'id')->where('business_id', $businessId);
        $dados = $request->validate([
            'origem' => 'nullable|in:ofx,api',
            'descricao' => 'required|string|max:255',
            'plano_conta_id' => ['nullable', 'integer', $daEmpresa('fin_planos_conta')],
            'categoria_id' => ['nullable', 'integer', $daEmpresa('fin_categorias')],
        ]);
        $origem = $this->origem($request);
        try {
            $titulo = app(ConciliacaoComBaixa::class)->lancar($businessId, $origem, $lineId, $dados['descricao'],
                $dados['plano_conta_id'] ?? null, $dados['categoria_id'] ?? null, (int) $request->user()->id);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }
        $this->auditar('conciliacao.lancar: lançamento criado pela linha', $businessId, $lineId, ['titulos' => [(int) $titulo->id], 'origem' => $origem]);

        return back()->with('success', "Lançamento {$titulo->numero} criado e já pago.");
    }

    /** Quem só confere o extrato não movimenta dinheiro: a baixa pede a permissão dela. */
    private function exigirBaixa(Request $request): void
    {
        abort_unless($request->user()->can('financeiro.dashboard.view') || $request->user()->can('financeiro.contas_receber.baixar')
            || $request->user()->can('financeiro.contas_pagar.pagar'), 403);
    }

    private function origem(Request $request): string
    {
        return $request->input('origem') === 'api' && $this->apiConciliavel() ? 'api' : 'ofx';
    }

    /** @param array<string, mixed> $extra */
    private function auditar(string $texto, int $businessId, int $lineId, array $extra): void
    {
        app(FinanceiroAuditLogger::class)->info($texto, ['business_id' => $businessId, 'line_id' => $lineId, 'user_id' => auth()->id()] + $extra);
    }

    /**
     * Por que esta linha não pode ser ligada a este título, ou null. Valor diferente passa (tarifa, juros
     * e desconto fazem o banco divergir do título, e a pessoa está confirmando); título já quitado também:
     * conferir o que foi pago é o uso normal da tela.
     */
    private function motivoParaNaoConciliar(int $businessId, string $origem, object $linha, Titulo $titulo): ?string
    {
        if ($titulo->status === 'cancelado') {
            return "O título {$titulo->numero} está cancelado. Escolha outro.";
        }

        $saida = $origem === 'api' ? $linha->tipo === 'D' : (float) $linha->valor < 0;
        if ($titulo->tipo !== ($saida ? 'pagar' : 'receber')) {
            return $saida
                ? 'Esta linha é uma saída do banco e o título é a receber. Escolha uma conta a pagar.'
                : 'Esta linha é uma entrada no banco e o título é a pagar. Escolha uma conta a receber.';
        }

        foreach ($this->apiConciliavel() ? ['ofx', 'api'] : ['ofx'] as $tabela) {
            $outra = $this->conciliacaoTable($tabela)
                ->where('business_id', $businessId)
                ->where('titulo_id', (int) $titulo->id)
                ->where('status', 'conciliado')
                ->when($tabela === $origem, fn ($q) => $q->where('id', '!=', (int) $linha->id))
                ->exists();
            if ($outra) {
                return "O título {$titulo->numero} já está conciliado com outra linha do extrato.";
            }
        }

        return null;
    }

    public function ignorar(Request $request, int $lineId): RedirectResponse
    {
        $request->validate(['origem' => 'nullable|in:ofx,api']);
        $businessId = (int) session('user.business_id');
        $userId = $request->user()?->id;

        $afetadas = $this->conciliacaoTable($request->input('origem', 'ofx'))
            ->where('id', $lineId)
            ->where('business_id', $businessId)
            ->update([
                'status'     => 'ignorado',
                'updated_at' => now(),
            ]);

        // Auditoria append-only (ADR 0093 + Wave 14 D7.a) — quem/o quê/quando.
        app(FinanceiroAuditLogger::class)->info(
            'conciliacao.ignorar: linha marcada como ignorada',
            [
                'business_id' => $businessId,
                'line_id' => $lineId,
                'status' => 'ignorado',
                'user_id' => $userId,
                'afetadas' => $afetadas,
            ]
        );

        return back()->with('success', 'Linha marcada como ignorada.');
    }

    /**
     * Query builder da tabela certa por origem. `api` exige a migration Fase 1;
     * cai pra OFX se ainda não rodou (degradação segura).
     *
     * Tier 0 (re-impl #2045): a origem OFX retorna `BankStatementLine::query()->toBase()`
     * — o `toBase()` já aplicou o BusinessScope (where business_id = sessão) e o
     * SoftDeletes (whereNull deleted_at), então o filtro de tenant fica EMBUTIDO no
     * builder (NET de defesa em profundidade) mesmo que um caller futuro esqueça o
     * where('business_id', …). Continua sendo um Query\Builder — mesmo contrato e
     * stdClass dos callers (match/ignorar/reabrir/sugerirParaLinha). A origem API
     * segue via `DB::table` (`fin_extrato_lancamentos`, fora do escopo da Model OFX);
     * lá o filtro business_id continua 100% explícito no caller.
     */
    private function conciliacaoTable(string $origem): \Illuminate\Database\Query\Builder
    {
        if ($origem === 'api' && $this->apiConciliavel()) {
            return DB::table('fin_extrato_lancamentos');
        }

        return BankStatementLine::query()->toBase();
    }

    /**
     * Reabre (undo) uma conciliação/ignore: volta a linha pra "pendente",
     * limpa titulo_id + match_score, e registra a reabertura na auditoria.
     * POST /financeiro/conciliacao/{lineId}/reabrir com {origem?}.
     *
     * Tier 0: scoped por business_id. Linha inexistente neste tenant → 404
     * (não-silencioso). Fase 1 ADR 0236: `origem` (ofx|api) decide a tabela.
     * Na origem API o estado "pendente" é representado por status NULL
     * (nunca avaliada), pra reentrar no fluxo de sugestão.
     */
    public function reabrir(Request $request, int $lineId): RedirectResponse
    {
        $request->validate(['origem' => 'nullable|in:ofx,api']);
        $origem = (string) $request->input('origem', 'ofx');
        $businessId = (int) session('user.business_id');
        $userId = $request->user()?->id;

        // Carrega estado anterior pra auditoria + valida existência no tenant.
        $linha = $this->conciliacaoTable($origem)
            ->where('id', $lineId)
            ->where('business_id', $businessId)
            ->first();

        if (! $linha) {
            // Não-silencioso: linha não existe pra este business (Tier 0).
            abort(404);
        }

        $statusAnterior = $linha->status;
        // US-FIN-099: a baixa que a conciliação fez sai junto, mesmo que a função já tenha sido desligada.
        $desfeitas = app(ConciliacaoComBaixa::class)->desfazer($businessId, $origem, $lineId, (int) $userId);

        // Campos comuns às 2 origens; conciliado_by/at só existem no OFX.
        $update = [
            'status'      => $origem === 'api' ? null : 'pendente',
            'titulo_id'   => null,
            'match_score' => null,
            'updated_at'  => now(),
        ];
        // US-FIN-080: reabrir desfaz também o vínculo com a regra que casou a linha.
        if (Schema::hasColumn($origem === 'api' ? 'fin_extrato_lancamentos' : 'fin_bank_statement_lines', 'regra_id')) {
            $update['regra_id'] = null;
        }
        if ($origem === 'ofx') {
            $update['conciliado_by'] = null;
            $update['conciliado_at'] = null;
        }

        $this->conciliacaoTable($origem)
            ->where('id', $lineId)
            ->where('business_id', $businessId)
            ->update($update);

        // Auditoria append-only (ADR 0093 + Wave 14 D7.a) — status de onde veio.
        app(FinanceiroAuditLogger::class)->info(
            'conciliacao.reabrir: linha reaberta (volta a pendente)',
            [
                'business_id' => $businessId,
                'line_id' => $lineId,
                'origem' => $origem,
                'status' => 'pendente',
                'status_anterior' => $statusAnterior,
                'titulo_id' => $linha->titulo_id ?? null,
                'user_id' => $userId,
            ]
        );

        return back()->with('success', $desfeitas > 0 ? 'Linha reaberta. A baixa que ela tinha feito foi estornada.' : 'Linha reaberta — voltou para pendente.');
    }

    /**
     * US-FIN-080: roda regras + casamento por valor e data sobre o que está pendente, sem
     * precisar de upload (o extrato da API chega pelo sync, não pela tela).
     * POST /financeiro/conciliacao/aplicar-regras.
     */
    public function aplicarRegras(Request $request): RedirectResponse
    {
        $businessId = (int) session('user.business_id');
        $antes = $this->statsConsolidados($businessId)['pendentes'];
        $this->sugerirMatches($businessId);
        $depois = $this->statsConsolidados($businessId)['pendentes'];

        return back()->with('success', 'Regras aplicadas: ' . max(0, $antes - $depois) . ' linha(s) casada(s).');
    }

    /** OFX TRNTYPE → enum interno */
    private function detectarTipo(?string $trnType, float $valor): string
    {
        if ($trnType === 'CREDIT') return 'credit';
        if ($trnType === 'DEBIT') return 'debit';
        if ($trnType === 'FEE') return 'fee';
        if ($trnType === 'XFER') return 'transfer';
        return $valor >= 0 ? 'credit' : 'debit';
    }

    /**
     * Fuzzy match: pra cada linha pendente, busca Titulo aberto com valor ≈ e data ±3d.
     * Score = (valor_match * 0.7) + (data_proximity * 0.3).
     *
     * Fase 1 ADR 0236: roda nas DUAS origens — OFX (`fin_bank_statement_lines`,
     * status='pendente') e API (`fin_extrato_lancamentos`, status NULL = nunca
     * avaliada). Mesmo algoritmo MVP; grava `status=sugerido` na tabela de origem.
     */
    private function sugerirMatches(int $businessId): void
    {
        // US-FIN-080: as regras do usuário decidem primeiro (desligado por padrão — flag
        // financeiro.conciliacao.regras_enabled). O que elas casam sai de `pendente`; o resto
        // cai no casamento por valor e data abaixo, como sempre.
        if (app(RecursosDoFinanceiro::class)->ligado($businessId, 'baixa_automatica')) {
            app(ConciliacaoComBaixa::class)->automatica($businessId);
        }
        $regras = app(RegrasConciliacaoService::class);
        $regras->aplicar($businessId);
        // Um título só serve a uma linha: o que já está preso (sugerido ou conciliado) sai da busca.
        $usados = $regras->titulosJaVinculados($businessId);

        // OFX — data em `data_movimento`, valor já com sinal. Tier 0 (re-impl #2045):
        // candidatas roteadas pela Model (BusinessScope + SoftDeletes); `->toBase()->get()`
        // devolve stdClass com os valores crus (data/decimais idênticos ao DB::table).
        $ofx = BankStatementLine::where('business_id', $businessId)
            ->where('status', 'pendente')
            ->toBase()
            ->get();
        foreach ($ofx as $linha) {
            $this->sugerirParaLinha($businessId, 'ofx', (int) $linha->id, (float) $linha->valor, $linha->data_movimento, $usados);
        }

        // API — data em `data`, valor positivo + tipo C/D: vira valor com sinal.
        if ($this->apiConciliavel()) {
            $api = DB::table('fin_extrato_lancamentos')
                ->where('business_id', $businessId)
                ->whereNull('status')
                ->get();
            foreach ($api as $linha) {
                $valor = abs((float) $linha->valor);
                $this->sugerirParaLinha($businessId, 'api', (int) $linha->id, $linha->tipo === 'D' ? -$valor : $valor, $linha->data, $usados);
            }
        }
    }

    /**
     * Casa UMA linha de extrato (qualquer origem) com um Titulo aberto e marca sugerido.
     * `$origem` (ofx|api) resolve a tabela via conciliacaoTable() — na origem OFX o
     * UPDATE passa pela Model (BusinessScope embutido); na API segue via DB::table.
     *
     * Quem pode ser candidato é a mesma regra da conciliação por regras (lado, valor em aberto do
     * parcial): RegrasConciliacaoService::titulosPossiveis.
     *
     * @param  float  $valor  com sinal: entrada positiva, saída negativa
     * @param  array<int,bool>  $usados  títulos já presos a uma linha; o escolhido aqui entra
     */
    private function sugerirParaLinha(int $businessId, string $origem, int $id, float $valor, string $data, array &$usados): void
    {
        $candidato = app(RegrasConciliacaoService::class)
            ->titulosPossiveis($businessId, $valor, CarbonImmutable::parse($data), self::JANELA_SUGESTAO_DIAS)
            ->orderByRaw('ABS(DATEDIFF(vencimento, ?))', [$data])
            ->orderBy('id')
            ->get(['id', 'status', 'valor_total', 'valor_aberto', 'vencimento'])
            ->first(fn (Titulo $t) => ! isset($usados[(int) $t->id]));

        if ($candidato) {
            $usados[(int) $candidato->id] = true;
            $this->conciliacaoTable($origem)
                ->where('id', $id)
                ->where('business_id', $businessId) // Tier 0 reforçado no UPDATE.
                ->update([
                    'status'      => 'sugerido',
                    'titulo_id'   => $candidato->id,
                    'match_score' => $this->calcularMatchScore(
                        abs($valor),
                        (float) $candidato->getAttribute($candidato->status === 'parcial' ? 'valor_aberto' : 'valor_total'),
                        $data,
                        CarbonImmutable::parse((string) $candidato->getAttribute('vencimento'))->toDateString(),
                    ),
                    'updated_at'  => now(),
                ]);
        }
    }

    /**
     * Score real do match — substitui o constante 0.85 fake (bug B1, ADR 0236).
     * Peso 0.7 valor + 0.3 proximidade-de-data; arredondado a 2 casas, clamp [0,1].
     *  - valor_score: 1.0 quando os valores batem; decai com a diferença relativa
     *    ao valor da linha (a janela de candidatos já garante diff ≤ R$ [redacted Tier 0] ≈ 1.0).
     *  - data_score: 1.0 no mesmo dia; decai linear até ~0 na borda da janela ±3 dias.
     */
    private function calcularMatchScore(
        float $valorLinha,
        float $valorTitulo,
        string $dataLinha,
        string $vencimentoTitulo,
    ): float {
        // valor_score — decaimento proporcional à diferença relativa.
        $escalaValor = max(abs($valorLinha), 0.01);
        $valorScore = 1.0 - (abs($valorLinha - abs($valorTitulo)) / $escalaValor);
        $valorScore = max(0.0, min(1.0, $valorScore));

        // data_score — decaimento linear na janela ±3 dias.
        $diasDiff = abs(
            CarbonImmutable::parse($dataLinha)
                ->diffInDays(CarbonImmutable::parse($vencimentoTitulo))
        );
        $dataScore = 1.0 - ($diasDiff / 4.0);
        $dataScore = max(0.0, min(1.0, $dataScore));

        $score = (0.7 * $valorScore) + (0.3 * $dataScore);

        return round(max(0.0, min(1.0, $score)), 2);
    }
}
