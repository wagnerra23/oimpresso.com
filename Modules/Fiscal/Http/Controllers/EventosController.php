<?php

namespace Modules\Fiscal\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\NfeBrasil\Models\NfeEvento;
use Modules\NfeBrasil\Models\NfeInutilizacao;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Eventos fiscais (sub-página 5 do design KB-9.75).
 *
 * Timeline append-only de eventos SEFAZ aplicados a NfeEmissao:
 *  - 110110 CC-e (Carta de Correção Eletrônica)
 *  - 110111 Cancelamento (cStat 135 = homologado)
 *  - 110140 EPEC (Contingência)
 *  - 210200/210210/210220/210240 Manifestação destinatário
 *
 * Sem mutação no PR — eventos são append-only por natureza (LGPD Art. 37
 * + CONFAZ SINIEF 07/2005 Art. 14). Mutações em sub-página NF-e (botão
 * "Cancelar" / "CC-e" em PR de ações).
 *
 * INUTILIZAÇÃO (UC-FEVT-12, decisão [W] 2026-12-03) — a faixa inutilizada não é um
 * NfeEvento: não tem nota (`emissao_id`), vive em `nfe_inutilizacoes` e o 102 é cStat,
 * não tpEvento. Por isso ela NÃO entra pelo filtro de `tipo`: a timeline é a união de
 * duas fontes (`linhasQuery`), cada uma com o próprio global scope de empresa. O chip
 * "Inutilização (102)" do protótipo passou a existir ao lado do EPEC, que é evento real
 * e fica. Até 2026-12-02 isto era fronteira declarada; a história está no casos.md.
 */
class EventosController extends Controller
{
    /** Mapa tipo (tpEvento NFe) → label PT-BR + classe CSS. */
    public const TIPOS = [
        '110110' => ['kind' => 'cce',      'label' => 'Carta de correção'],
        '110111' => ['kind' => 'cancel',   'label' => 'Cancelamento'],
        '110140' => ['kind' => 'epec',     'label' => 'EPEC (contingência)'],
        '210200' => ['kind' => 'manifest', 'label' => 'Manifesto · Confirmação'],
        '210210' => ['kind' => 'manifest', 'label' => 'Manifesto · Ciência'],
        '210220' => ['kind' => 'manifest', 'label' => 'Manifesto · Desconhecimento'],
        '210240' => ['kind' => 'manifest', 'label' => 'Manifesto · Não realizada'],
    ];

    /** Kind do chip das faixas inutilizadas — não é tpEvento, vem de `nfe_inutilizacoes`. */
    public const KIND_INUTILIZACAO = 'inutilizacao';

    /** Janelas que a UI oferece. O export clampa nelas — ver `parseDias()`. */
    public const DIAS_PERMITIDOS = [7, 30, 90];

    /**
     * Teto de linhas do CSV. A janela já limita a 90 dias, mas manifestação de
     * destinatário cresce com NF-e RECEBIDA, que não tem teto conhecido — sem
     * cap, um tenant movimentado transformaria o download numa varredura de
     * tabela. Atingido o teto, o arquivo sai truncado com uma linha avisando.
     */
    public const EXPORT_MAX_LINHAS = 10000;

    /** Tamanho do lote do streaming — 10k/500 = 20 queries no pior caso. */
    protected const EXPORT_CHUNK = 500;

    public function index(Request $request): Response
    {
        $this->autorizar();

        $filters = [
            'kind' => (string) $request->input('kind', 'todos'),
            'dias' => (int) $request->input('dias', 30),
        ];

        return Inertia::render('Fiscal/Eventos', [
            'filters' => $filters,
            'tipos'   => self::TIPOS,
            'counts'  => $this->computeCounts($filters),
            'rows'    => Inertia::defer(fn () => $this->buildRowsPayload($filters)),
        ]);
    }

    /**
     * GET /fiscal/eventos/export — CSV da timeline, respeitando os filtros ATIVOS.
     *
     * Exporta o CONJUNTO FILTRADO (tipo + período), não a página de 50 que a tela
     * mostra: a contadora que filtrou 90 dias espera levar os 90 dias. Não é a
     * tabela inteira — a janela é clampada em `DIAS_PERMITIDOS` e o volume em
     * `EXPORT_MAX_LINHAS`.
     *
     * Multi-tenant: `NfeEvento` usa `HasBusinessScope` (ADR 0093), então o filtro
     * por business é aplicado pelo global scope — nunca por `where` manual aqui.
     *
     * Formato: BOM UTF-8 + separador `;` — é o que o Excel pt-BR abre sem wizard.
     * Mesmo padrão de `Modules/Financeiro/.../UnificadoController` (dono do tema).
     */
    public function exportarCsv(Request $request): StreamedResponse
    {
        $this->autorizar();

        $filters = [
            'kind' => (string) $request->input('kind', 'todos'),
            'dias' => $this->parseDias($request->input('dias')),
        ];

        $nome = 'eventos-fiscais-' . $filters['dias'] . 'd-' . now()->format('Y-m-d-His') . '.csv';

        return response()->streamDownload(function () use ($filters) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM — Excel pt-BR abre UTF-8 correto

            fputcsv($out, [
                'Quando', 'Tipo', 'Sequência', 'Documento', 'Justificativa', 'Autor', 'cstat',
            ], ';', '"', '\\');

            $escritas = 0;
            $truncou  = false;

            $this->linhasQuery($filters)
                ->chunk(self::EXPORT_CHUNK, function ($lote) use ($out, &$escritas, &$truncou) {
                    foreach ($this->hidratar($lote) as $item) {
                        if ($escritas >= self::EXPORT_MAX_LINHAS) {
                            $truncou = true;

                            return false; // interrompe o streaming
                        }
                        $linha = $item instanceof NfeInutilizacao
                            ? $this->mapLinhaCsvInutilizacao($item)
                            : $this->mapLinhaCsv($item);
                        fputcsv($out, $linha, ';', '"', '\\');
                        $escritas++;
                    }

                    return true;
                });

            if ($truncou) {
                fputcsv($out, [
                    'Exportação truncada em ' . self::EXPORT_MAX_LINHAS
                        . ' linhas — reduza o período ou filtre por tipo.',
                    '', '', '', '', '', '',
                ], ';', '"', '\\');
            }

            fclose($out);
        }, $nome, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            // Espelha o outro download do módulo (`SpedController::gerar`, headers
            // em :106-112): arquivo com dado fiscal de um tenant não entra em
            // índice de buscador. O `Content-Disposition: attachment` já vem do
            // `streamDownload`.
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    /**
     * Gate de acesso — mesmo contrato de `index` e do export (R-FISCAL-003).
     *
     * `fiscal.nfe.view`, a permissão da tela dona do dado: todo evento desta timeline é
     * de uma `NfeEmissao` (FK `emissao_id` NOT NULL) e carrega justificativa de
     * cancelamento e texto de CC-e. Até 2026-11-05 o gate era só `fiscal.access`, e quem
     * a tela de notas recusava lia as mesmas notas por aqui e baixava em CSV
     * (auditoria Fiscal 2026-11-05, lote 1.3).
     */
    protected function autorizar(): void
    {
        if (! auth()->user()->can('superadmin') && ! auth()->user()->can('fiscal.nfe.view')) {
            abort(403, 'Sem permissão fiscal.nfe.view');
        }
    }

    /**
     * Clampa a janela nas opções que a UI oferece.
     *
     * `index()` faz `max(1, dias)` sem teto, e ali o `paginate(50)` segura o
     * estrago. No export não há paginação, então `?dias=99999` viraria varredura
     * de tabela inteira. Fora da lista → 30 (o default da tela).
     */
    protected function parseDias(mixed $bruto): int
    {
        $dias = (int) $bruto;

        return in_array($dias, self::DIAS_PERMITIDOS, true) ? $dias : 30;
    }

    /**
     * Query base da timeline — cutoff + filtro por kind.
     *
     * Dono único do mapeamento `kind → tipos`: `buildRowsPayload` e o export
     * consomem daqui. Sem isso, o CSV e a tela poderiam divergir no filtro sem
     * ninguém perceber (é o defeito de manter N cópias da mesma regra).
     *
     * O generic no `@return` não é enfeite: sem ele o `Builder` fica cru e tanto
     * o `chunk()` quanto o `map()` passam a entregar `Model` em vez de
     * `NfeEvento` — o que quebrou o ratchet do PHPStan na primeira corrida.
     *
     * @return Builder<NfeEvento>
     */
    protected function eventosQuery(array $filters): Builder
    {
        $cutoff = now()->subDays(max(1, $filters['dias']));

        $query = NfeEvento::query()
            ->where('created_at', '>=', $cutoff)
            ->orderByDesc('created_at')
            ->orderByDesc('id'); // desempate determinístico — `chunk` exige ordem total

        if (($filters['kind'] ?? 'todos') !== 'todos') {
            $tiposPraKind = collect(self::TIPOS)
                ->filter(fn ($meta) => $meta['kind'] === $filters['kind'])
                ->keys()
                ->all();
            if (! empty($tiposPraKind)) {
                $query->whereIn('tipo', $tiposPraKind);
            }
        }

        return $query;
    }

    /**
     * Linhas da timeline como (fonte, id, created_at), já ordenadas — a união de
     * `nfe_eventos` (filtrado por `eventosQuery`) com `nfe_inutilizacoes`.
     *
     * Só três colunas sobem na união: o resto vem de `hidratar()`, com o Model de cada
     * fonte. Cada lado passa pelo `toBase()` do próprio Model, que aplica o global scope
     * de empresa (ADR 0093) — sem isso a união viraria uma varredura das duas tabelas.
     *
     * Filtro: `todos` traz as duas; `inutilizacao` só as faixas; qualquer outro kind,
     * só os eventos (como antes).
     */
    protected function linhasQuery(array $filters): QueryBuilder
    {
        $kind  = $filters['kind'] ?? 'todos';
        $lados = [];

        if ($kind !== self::KIND_INUTILIZACAO) {
            $lados[] = $this->eventosQuery($filters)
                ->reorder()
                ->select([DB::raw("'evento' as fonte"), 'nfe_eventos.id', 'nfe_eventos.created_at'])
                ->toBase();
        }

        if ($kind === 'todos' || $kind === self::KIND_INUTILIZACAO) {
            $lados[] = $this->inutilizacoesQuery($filters)
                ->select([DB::raw("'inutilizacao' as fonte"), 'nfe_inutilizacoes.id', 'nfe_inutilizacoes.created_at'])
                ->toBase();
        }

        $uniao = array_shift($lados);
        foreach ($lados as $lado) {
            $uniao->unionAll($lado);
        }

        return DB::query()
            ->fromSub($uniao, 'linhas')
            ->orderByDesc('created_at')
            ->orderBy('fonte')
            ->orderByDesc('id'); // ordem total — `chunk` e `paginate` dependem dela
    }

    /** @return Builder<NfeInutilizacao> */
    protected function inutilizacoesQuery(array $filters): Builder
    {
        return NfeInutilizacao::query()
            ->where('created_at', '>=', now()->subDays(max(1, $filters['dias'])));
    }

    /**
     * Troca as linhas (fonte, id) pelos Models, mantendo a ordem da união.
     * Duas consultas por lote, mais uma para as notas dos eventos (eager).
     *
     * @param  iterable<object>  $linhas
     * @return list<NfeEvento|NfeInutilizacao>
     */
    protected function hidratar(iterable $linhas): array
    {
        $linhas = collect($linhas);
        $ids    = fn (string $fonte) => $linhas->where('fonte', $fonte)->pluck('id')->all();

        $eventos = NfeEvento::query()
            ->with(['emissao:id,numero,modelo,chave_44'])
            ->whereIn('id', $ids('evento') ?: [0])
            ->get()
            ->keyBy('id');
        $faixas = NfeInutilizacao::query()
            ->whereIn('id', $ids('inutilizacao') ?: [0])
            ->get()
            ->keyBy('id');

        return $linhas
            ->map(fn ($l) => $l->fonte === 'evento' ? $eventos->get($l->id) : $faixas->get($l->id))
            ->filter()
            ->values()
            ->all();
    }

    protected function computeCounts(array $filters): array
    {
        $cutoff = now()->subDays(max(1, $filters['dias']));

        $base = NfeEvento::query()->where('created_at', '>=', $cutoff);

        $cceTipos      = ['110110'];
        $cancelTipos   = ['110111'];
        $epecTipos     = ['110140'];
        $manifestTipos = ['210200', '210210', '210220', '210240'];

        // Faixas inutilizadas vêm de outra tabela (UC-FEVT-12) e entram no total.
        $faixas = $this->inutilizacoesQuery($filters);
        $inut   = (clone $faixas)->count();

        return [
            'total'        => (clone $base)->count() + $inut,
            'cce'          => (clone $base)->whereIn('tipo', $cceTipos)->count(),
            'cancel'       => (clone $base)->whereIn('tipo', $cancelTipos)->count(),
            'epec'         => (clone $base)->whereIn('tipo', $epecTipos)->count(),
            'manifest'     => (clone $base)->whereIn('tipo', $manifestTipos)->count(),
            'inutilizacao' => $inut,
            'autorizados'  => (clone $base)->where('status', 'autorizado')->count()
                + (clone $faixas)->where('status', 'autorizado')->count(),
        ];
    }

    protected function buildRowsPayload(array $filters): array
    {
        $paginator = $this->linhasQuery($filters)->paginate(50);

        $data = collect($this->hidratar($paginator->getCollection()))
            ->map(fn ($item) => $item instanceof NfeInutilizacao
                ? $this->mapRowInutilizacao($item)
                : $this->mapRow($item))
            ->all();

        return [
            'data' => $data,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page'    => $paginator->lastPage(),
                'total'        => $paginator->total(),
                'per_page'     => $paginator->perPage(),
            ],
        ];
    }

    /**
     * Uma linha do CSV — as 7 colunas do alvo (`fiscal-subpages.jsx:37-40`).
     *
     * Duas saem `—` por AUSÊNCIA DE FONTE, não por esquecimento:
     *  - **Sequência**: não há coluna. O `n_seq_evento` só existe dentro de
     *    `payload_json`, e só a CC-e o grava (`NfeCartaCorrecaoService`). Lemos
     *    essa chave única — escalar, não PII — o que não fere o anti-hook do
     *    charter, que proíbe expor o `payload_json` COMPLETO. Senão, `—`.
     *  - **Autor**: não existe `user_id` em `nfe_eventos` e nenhum produtor grava
     *    causer. Preencher via `activity_log` mentiria a autoria numa trilha de
     *    auditoria — evento de job/webhook SEFAZ não tem usuário. Sempre `—`.
     *
     * Justificativa truncada em 200 chars, igual à tela — o anti-hook do charter
     * vale para o CSV (o motivo da SEFAZ pode conter PII do XML).
     */
    protected function mapLinhaCsv(NfeEvento $e): array
    {
        $tipoMeta = self::TIPOS[$e->tipo] ?? ['kind' => 'manifest', 'label' => "Tipo {$e->tipo}"];

        $sequencia = data_get($e->payload_json, 'n_seq_evento');

        // Tipado localmente de propósito: a relação `emissao()` devolve um
        // `BelongsTo` sem generic, então sem esta anotação o PHPStan vê `Model` e
        // `->modelo`/`->numero` viram acesso a propriedade indefinida. O baseline
        // já carrega uma ocorrência dessas (vinda do `mapRow`); duplicá-las aqui
        // estouraria o ratchet. Anotar é mais barato — e mais honesto — que
        // regravar o baseline.
        /** @var \Modules\NfeBrasil\Models\NfeEmissao|null $emissao */
        $emissao = $e->emissao;

        $documento = $emissao !== null
            ? ((int) $emissao->modelo === 65 ? 'NFC-e ' : 'NF-e ') . $emissao->numero
            : '—';

        return [
            (string) $e->created_at?->format('d/m/Y H:i'),
            $tipoMeta['label'],
            $sequencia !== null ? (string) $sequencia : '—',
            $documento,
            mb_substr((string) ($e->justificativa ?? ''), 0, 200),
            '—',
            (string) ($e->cstat_evento ?? '—'),
        ];
    }

    protected function mapRow(NfeEvento $e): array
    {
        $tipoMeta = self::TIPOS[$e->tipo] ?? ['kind' => 'manifest', 'label' => "Tipo {$e->tipo}"];

        return [
            'id'             => $e->id,
            'tipo'           => $e->tipo,
            'kind'           => $tipoMeta['kind'],
            'label'          => $tipoMeta['label'],
            'status'         => $e->status,
            'cstatEvento'    => (int) ($e->cstat_evento ?? 0),
            'justificativa'  => mb_substr((string) ($e->justificativa ?? ''), 0, 200),
            'createdAtIso'   => $e->created_at?->toIso8601String(),
            'when'           => $e->created_at?->format('d/m H:i'),
            'emissao'        => $e->emissao ? [
                'id'     => $e->emissao->id,
                'numero' => $e->emissao->numero,
                'modelo' => (int) $e->emissao->modelo,
                'chave'  => $e->emissao->chave_44,
            ] : null,
        ];
    }

    /**
     * Linha da faixa inutilizada (UC-FEVT-12). O `id` leva prefixo para não colidir
     * com o id de um NfeEvento na mesma lista. `emissao` é null: não há nota.
     */
    protected function mapRowInutilizacao(NfeInutilizacao $i): array
    {
        return [
            'id'            => 'inut-' . $i->id,
            'tipo'          => self::KIND_INUTILIZACAO,
            'kind'          => self::KIND_INUTILIZACAO,
            'label'         => 'Inutilização',
            'status'        => $i->status,
            'cstatEvento'   => (int) ($i->cstat ?? 0),
            'justificativa' => mb_substr((string) ($i->justificativa ?? ''), 0, 200),
            'createdAtIso'  => $i->created_at?->toIso8601String(),
            'when'          => $i->created_at?->format('d/m H:i'),
            'emissao'       => null,
            'faixa'         => [
                'modelo' => (int) $i->modelo,
                'serie'  => (string) $i->serie,
                'de'     => (int) $i->numero_de,
                'ate'    => (int) $i->numero_ate,
            ],
        ];
    }

    /** A mesma faixa no CSV — mesmas 7 colunas; o Documento descreve a faixa. */
    protected function mapLinhaCsvInutilizacao(NfeInutilizacao $i): array
    {
        $doc = ((int) $i->modelo === 65 ? 'NFC-e' : 'NF-e')
            . ' série ' . $i->serie . ' · ' . $i->numero_de . ' a ' . $i->numero_ate;

        return [
            (string) $i->created_at?->format('d/m/Y H:i'),
            'Inutilização',
            '—',
            $doc,
            mb_substr((string) ($i->justificativa ?? ''), 0, 200),
            '—',
            (string) ($i->cstat ?? '—'),
        ];
    }
}
