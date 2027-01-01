<?php

namespace Modules\Fiscal\Http\Controllers;

use App\Scopes\NotasDaLoja;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Fiscal\Services\NotasUnifiedService;
use Modules\NfeBrasil\Models\NfeCertificado;
use Modules\NfeBrasil\Models\NfeDfeRecebido;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Models\NfeEvento;
use Modules\NfeBrasil\Models\NfeInutilizacao;
use Modules\NfeBrasil\Models\NfeSefazStatus;
use Modules\NfeBrasil\Models\NfseEmissao;
use Modules\NfeBrasil\Services\Concerns\ResolveUfEmitente;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;
use Modules\NfeBrasil\Services\Tributacao\MudancasDeRegra;

/**
 * Cockpit Fiscal (sub-página 1 do design KB-9.75).
 *
 * Agrega KPIs + alertas + quick links de todos os outros sub-módulos fiscais:
 *  - NF-e/NFC-e (NfeEmissao via HasBusinessScope ADR 0093)
 *  - NFS-e (NfseEmissao)
 *  - DF-e (NfeDfeRecebido — manifestação)
 *  - Certificado (NfeCertificado — vencimento)
 *
 * Sparklines: contagem por dia (últimos 14d) por status.
 * Alertas: 3 níveis (crit/warn/info) derivados deterministicamente do estado.
 *
 * Eager (não defer) — KPIs do cockpit precisam aparecer first paint.
 */
class CockpitController extends Controller
{
    use ResolveUfEmitente;

    /**
     * Cache key pra KPIs do cockpit por business — 60s TTL (GAP-FISCAL-002).
     * Invalidado via InvalidaCockpitCacheListener (autorização, cancelamento, inutilização,
     * DF-e e certificado — ver o docblock dele).
     */
    public const KPIS_CACHE_TTL_SECONDS = 60;

    /**
     * GET /fiscal — entrypoint do módulo.
     *
     * Reuse: $cert + $dfeCount são computados uma vez em buildContexto() e
     * passados pra computeKpis() + computeAlerts() (audit sênior 2026-05-25
     * achou 2 queries redundantes; agora 8 queries → 6 em cache miss, 0 em hit).
     */
    public function index(NotasUnifiedService $notasService): Response
    {
        if (! auth()->user()->can('superadmin') && ! auth()->user()->can('fiscal.access')) {
            abort(403, 'Sem permissão fiscal.access');
        }

        // D15 (2026-11-05) — sem empresa na sessão o painel não abre. Antes a chave de
        // cache virava `biz:0` e o ScopeByBusiness, sem `user.business_id`, não filtra
        // nada: o número de TODAS as empresas ficaria guardado nessa chave.
        $businessId = $this->businessIdDaSessao();
        if ($businessId <= 0) {
            abort(403, 'Sem empresa na sessão — o cockpit fiscal é por empresa.');
        }

        $contexto = $this->buildContexto();

        // CU-FISC-16 — uma consulta, duas superfícies: a lista e os contadores das
        // visões salvas saem da MESMA fonte, pra não voltarem a divergir.
        $notas = $notasService->listar();

        // O número guardado é o da empresa: quem vê só a própria loja tem o dele contado na hora.
        $kpis = NotasDaLoja::lojas() !== null ? $this->computeKpis($contexto) : Cache::remember(
            $this->kpisCacheKey($businessId),
            self::KPIS_CACHE_TTL_SECONDS,
            fn () => $this->computeKpis($contexto),
        );

        return Inertia::render('Fiscal/Cockpit', [
            'kpis'       => $kpis,
            // Fora do número guardado, que só conta nfe_emissoes: a nota de serviço recusada também "requer ação" (UC-FCKP-32).
            'nfseEmAberto' => \Modules\NFSe\Models\NfseEmissao::query()->recusadaEmAberto()->count(),
            // As do mês já estão em kpis.rejeitadas; estas só aparecem nos alertas, que mostram no máximo duas.
            'rejeitadasDeAntes' => $this->daEmpresa(NfeEmissao::query())->whereIn('status', ['rejeitada', 'denegada'])
                ->where('emitido_em', '>=', now()->subDays(7))->where('emitido_em', '<', now()->startOfMonth())->count(),
            'sparklines' => $this->computeSparklines(),
            'alerts'     => $this->computeAlerts($contexto),
            // CU-FISC-16 (2026-09-02) — DADO REAL. O TODO[CL] daqui pedia exatamente
            // isto: NotasUnifiedService unificando NfeEmissao + NfseEmissao. Enquanto
            // era mock, a tela se contradizia — header "0 notas" (KPI real) × 10 linhas
            // "Autorizada" (mock) × chip "Todas 18" (outro mock). Os contadores agora
            // derivam da MESMA lista, então chip e tabela concordam por construção.
            // Sem emissão real, a lista vem vazia e o empty state da Page assume.
            'notas'       => $notas,
            // HOTFIX 2026-09-02 — produção ficou com TELA PRETA por ~1h depois do #6541.
            // Causa medida no ar: o backend subiu servindo `notas`, mas os assets do Vite
            // NÃO foram rebuildados — `Cockpit-CCw9ixg9.js` em prod ainda continha
            // `notasMock`. O bundle antigo lia `props.notasMock`, recebia undefined, e o
            // `useMemo` com `.find()` derrubava a Page inteira.
            //
            // Renomear prop que atravessa backend↔frontend só é seguro quando os dois
            // lados sobem juntos. Enquanto não houver garantia disso, servir os DOIS
            // nomes é o que torna o rename atômico do ponto de vista do cliente.
            //
            // Remover quando: (a) o build em prod não contiver mais `notasMock` — confira
            // com `curl -s <asset-url> | grep -c notasMock` — e (b) o deploy passar a
            // rebuildar assets no mesmo passo do PHP.
            'notasMock'   => $notas,
            'savedViewCounts' => $notasService->contadores($notas),
            'sefazStatus'    => $this->situacaoDaSefaz($businessId),
            // Onda 2 — drawer Eventos do header. O "Enviar p/ contabilidade" busca os próprios
            // dados ao abrir (GET /fiscal/contabilidade/resumo, UC-FNFE-94) e não passa por aqui.
            'eventosSemana'  => $this->eventosDaSemana($this->businessIdDaSessao()),
            'procedencia'     => $this->procedencia(),
            // Atalho "Naturezas de operação" no topo (RUNBOOK-tributacao §Naturezas): a seção
            // mora na Tributação; aqui é só o caminho até ela. null = botão não aparece.
            'naturezasUrl'    => $this->naturezasUrl($businessId),
        ]);
    }

    /**
     * CU-FISC-16 — a procedência de cada superfície desta tela.
     *
     * DECLARADA AQUI, e não adivinhada na Page, por um motivo medido: quando o #6541
     * trocou a lista mockada pelo `NotasUnifiedService`, o protótipo e o SDD §5.4.1
     * continuaram dizendo "demonstração" para `notas` e `savedViewCounts` — dois
     * documentos afirmando algo que o código já tinha desmentido. Aqui a declaração
     * fica a poucas linhas do `Inertia::render`, então quem troca um mock por serviço
     * real troca a linha correspondente no MESMO diff.
     *
     * Medido em 2026-09-04 sobre o tip d23bc3df34: das 8 superfícies desta tela,
     * 4 servem dado inventado, e são exatamente os 4 métodos `mock*` deste arquivo.
     *
     * `sparklines` ficou de fora ATÉ 2026-09-04, e o motivo era DATADO, não permanente:
     * medido no tip `d23bc3df34`, a prop era servida e real (`computeSparklines` agrupa
     * por dia em `nfe_emissoes`) mas a Page a recebia sem consumir — selo sem superfície
     * visível não teria onde pousar.
     *
     * ✅ GATILHO CUMPRIDO no #6732, que desenhou as três séries: a chave `spark` está no
     * array abaixo E o selo correspondente está na Page (`chave="spark"`, no `<small>` de
     * "Emitidas", ao lado do `kpis`). Os dois JUNTOS de propósito — o `SeloProcedencia`
     * faz `return null` sem invocação, e o assert 3 do `ProcedenciaCockpitTest` é one-way
     * (tela → declaração), então chave sem selo ficaria muda e nenhum teste acusaria.
     *
     * O gatilho fica como fato datado, não como imperativo: mantê-lo em "acrescente aqui"
     * depois de acrescentado seria instrução obsoleta com cara de pendência (LC-15).
     *
     * @return array<string, array{origem: string, explica: string}>
     */
    protected function procedencia(): array
    {
        return [
            'kpis' => [
                'origem'  => 'real',
                'explica' => 'Contagem e soma em nfe_emissoes do mês corrente, com escopo do business e cache de 60s.',
            ],
            'spark' => [
                'origem'  => 'real',
                'explica' => 'Série de 14 dias agrupada por dia em nfe_emissoes numa consulta só, com escopo do business.',
            ],
            'alerts' => [
                'origem'  => 'real',
                'explica' => 'Receita determinística sobre o estado atual: rejeições, validade do certificado e DF-e pendente. Sem IA.',
            ],
            'notas' => [
                'origem'  => 'real',
                'explica' => 'Lista unificada NF-e/NFC-e/NFS-e servida pelo NotasUnifiedService desde 2026-09-02. Sem emissão no período, vem vazia.',
            ],
            'viewCounts' => [
                'origem'  => 'real',
                'explica' => 'Contadores derivados da mesma lista exibida — por construção, chip e tabela concordam.',
            ],
            'sefaz' => [
                'origem'  => 'real',
                'explica' => 'Última verificação da SEFAZ do estado da empresa, gravada pelo monitor da SEFAZ. Sem verificação em 24 horas, a tela diz isso.',
            ],
            'eventos' => [
                'origem'  => 'real',
                'explica' => 'Eventos em nfe_eventos e faixas em nfe_inutilizacoes dos últimos 7 dias, só da empresa. Autor não é gravado.',
            ],
            'contabil' => [
                'origem'  => 'real',
                'explica' => 'Pacote do mês contado em nfe_emissoes, contador de /fiscal/config e histórico de nfe_envios_contador. Baixa o ZIP e envia por e-mail de verdade.',
            ],
        ];
    }

    /**
     * Eventos das notas da empresa nos últimos 7 dias (cancelamento, carta de correção, EPEC) e faixas
     * inutilizadas, para a gaveta do topo. Autor não é gravado pela SEFAZ nem por nós: a coluna mostra "—".
     *
     * @return list<array<string, mixed>>
     */
    protected function eventosDaSemana(int $businessId): array
    {
        $desde = now()->subDays(7);
        $eventos = NfeEvento::query()->with(['emissao:id,numero,modelo'])->where('business_id', $businessId)->where('created_at', '>=', $desde)
            ->orderByDesc('id')->limit(50)->get()->map(function (NfeEvento $e): array {
                $tipo = EventosController::TIPOS[$e->tipo] ?? ['kind' => 'manifest', 'label' => "Evento {$e->tipo}"];
                /** @var NfeEmissao|null $nota */
                $nota = $e->emissao;

                return ['quando' => $e->created_at, 'id' => "evt-{$e->id}", 'tipo' => $tipo['label'], 'kind' => $tipo['kind'],
                    'nota' => $nota === null ? null : ((string) $nota->modelo === '65' ? 'NFC-e ' : 'NF-e ') . $nota->numero,
                    'sequencia' => data_get($e->payload_json, 'n_seq_evento'), 'descricao' => mb_substr((string) $e->justificativa, 0, 200), 'sefaz' => (int) $e->cstat_evento];
            });
        $faixas = NfeInutilizacao::query()->where('business_id', $businessId)->where('created_at', '>=', $desde)->orderByDesc('id')->limit(50)->get()
            ->map(fn (NfeInutilizacao $i): array => ['quando' => $i->created_at, 'id' => "inut-{$i->id}", 'tipo' => 'Inutilização', 'kind' => EventosController::KIND_INUTILIZACAO,
                'nota' => "Série {$i->serie}, {$i->numero_de} a {$i->numero_ate}", 'sequencia' => null, 'descricao' => mb_substr((string) $i->justificativa, 0, 200), 'sefaz' => (int) $i->cstat]);

        return collect([...$eventos, ...$faixas])->sortByDesc('quando')->values()
            ->map(fn (array $l): array => ['emit' => $l['quando']?->format('d/m H:i')] + array_diff_key($l, ['quando' => true]))->all();
    }

    /**
     * Situação da SEFAZ do estado da empresa, pela última verificação gravada pelo
     * `nfe:health` e pela retransmissão da contingência (SefazStatusRecorder). Sem verificação nas últimas 24 horas, diz isso: nunca inventa verde.
     *
     * @return array{uf:string,operacional:bool,tom:string,label:string}
     */
    protected function situacaoDaSefaz(int $businessId): array
    {
        $uf = strtoupper($this->resolverUfEmitente($businessId));
        $s = Schema::hasTable('nfe_sefaz_status') ? NfeSefazStatus::find($uf) : null;
        if ($s === null || $s->last_check_at === null || $s->last_check_at->lt(now()->subDay())) {
            return ['uf' => $uf, 'operacional' => false, 'tom' => 'warn', 'label' => "SEFAZ-{$uf} sem verificação recente"];
        }
        [$tom, $texto] = match ($s->status) {
            NfeSefazStatus::VERDE => ['ok', 'operacional'],
            NfeSefazStatus::AMARELO => ['warn', 'instável'],
            default => ['bad', 'fora do ar'],
        };

        return ['uf' => $uf, 'operacional' => $tom === 'ok', 'tom' => $tom, 'label' => "SEFAZ-{$uf} {$texto}"];
    }

    /** Empresa ativa — a mesma chave de sessão que o ScopeByBusiness lê. 0 = sem empresa. */
    /**
     * URL da seção Naturezas de operação, ou null quando o atalho não deve aparecer: flag
     * `useV2NfeNaturezas` desligada para a empresa, usuário sem `nfe.tributacao.manage`
     * (a mesma permissão que a rota da Tributação exige) ou rota ausente.
     */
    protected function naturezasUrl(int $businessId): ?string
    {
        $user = auth()->user();
        $podeTributacao = $user->can('superadmin') || $user->can('nfe.tributacao.manage');
        $liberado = app(\App\Services\FeatureFlagService::class)
            ->isOn('useV2NfeNaturezas', ['business_id' => $businessId]);

        return $podeTributacao && $liberado && Route::has('nfe-brasil.tributacao.index')
            ? route('nfe-brasil.tributacao.index').'#naturezas'
            : null;
    }

    protected function businessIdDaSessao(): int
    {
        return (int) (session('user.business_id') ?? 0);
    }

    /**
     * Prende a consulta (notas, certificado, DF-e) à empresa da sessão, explicitamente.
     *
     * Para usuário comum isto repete o predicado que o ScopeByBusiness já põe — o resultado é
     * o mesmo. Para quem tem `jana.superadmin`, o scope acrescenta `OR business_id IS NULL`;
     * aqui esse OR deixa de valer. Medido em produção em 2026-11-05: `nfe_emissoes`,
     * `nfe_certificados` e `nfe_dfe_recebidos` têm `business_id NOT NULL` e 0 linhas nulas,
     * então nenhum total muda — o filtro é defesa, não correção de número.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    protected function daEmpresa(Builder $query): Builder
    {
        return $query->where($query->getModel()->getTable() . '.business_id', $this->businessIdDaSessao());
    }

    /**
     * Cache key — DEVE bater com InvalidaCockpitCacheListener::KEY_PREFIX.
     */
    public function kpisCacheKey(int $businessId): string
    {
        return 'fiscal:cockpit:kpis:biz:' . $businessId;
    }

    /**
     * Reusa queries caras (cert + dfeCount) entre computeKpis e computeAlerts.
     * Antes: cada query rodava 2× (uma em KPIs, outra em alerts). Agora 1×.
     */
    protected function buildContexto(): array
    {
        $cert = $this->daEmpresa(NfeCertificado::query())
            ->where('ativo', true)->orderByDesc('valido_ate')->first();
        $dfeCount = $this->daEmpresa(NfeDfeRecebido::query())
            ->whereIn('status_manifestacao', ['pendente', 'ciencia'])
            ->count();

        return [
            'cert' => $cert,
            'dfeCount' => $dfeCount,
        ];
    }

    /**
     * KPIs do mês corrente (eager — query rápida count/sum).
     *
     * @param  array{cert: ?NfeCertificado, dfeCount: int}  $contexto
     */
    protected function computeKpis(array $contexto): array
    {
        $inicioMes = now()->startOfMonth();
        $doMes = fn () => $this->daEmpresa(NfeEmissao::query())->where('emitido_em', '>=', $inicioMes);

        $emitidas    = $doMes()->count();
        $autorizadas = $doMes()->where('status', 'autorizada')->count();
        $rejeitadas  = $doMes()->whereIn('status', ['rejeitada', 'denegada'])->count();
        $faturado    = (float) $doMes()->where('status', 'autorizada')->sum('valor_total');

        // Reuse contexto (vinha de 2 queries idênticas no computeAlerts)
        $dfeAguardando = $contexto['dfeCount'];
        $cert = $contexto['cert'];
        $certDias = $cert?->valido_ate
            ? (int) now()->startOfDay()->diffInDays($cert->valido_ate, false)
            : null;

        return [
            'mes'                     => $inicioMes->format('Y-m'),
            'emitidas'                => $emitidas,
            'autorizadas'             => $autorizadas,
            'autorizadasPct'          => $emitidas > 0 ? round($autorizadas * 100 / $emitidas, 1) : 0.0,
            'rejeitadas'              => $rejeitadas,
            'faturamentoFiscal'       => $faturado,
            'dfeAguardando'           => $dfeAguardando,
            'certificadoValidadeDias' => $certDias,
        ];
    }

    /**
     * Sparklines (últimos 14 dias) — array por status com 14 ints (uma contagem por dia).
     * Querya 1× e agrupa em PHP pra evitar 14 round-trips.
     */
    protected function computeSparklines(): array
    {
        $inicio = now()->startOfDay()->subDays(13); // hoje + 13 dias atrás = 14 dias

        $rows = $this->daEmpresa(NfeEmissao::query())
            ->where('emitido_em', '>=', $inicio)
            ->selectRaw('DATE(emitido_em) as dia, status, COUNT(*) as n, SUM(valor_total) as v')
            ->groupBy('dia', 'status')
            ->get()
            ->groupBy('dia');

        $emitidas = [];
        $autorizadas = [];
        $rejeitadas = [];
        $faturamento = [];

        for ($i = 0; $i < 14; $i++) {
            $dia = $inicio->copy()->addDays($i)->format('Y-m-d');
            $diaRows = $rows->get($dia, collect());

            $emitidas[]    = (int) $diaRows->sum('n');
            $autorizadas[] = (int) $diaRows->where('status', 'autorizada')->sum('n');
            $rejeitadas[]  = (int) $diaRows->whereIn('status', ['rejeitada', 'denegada'])->sum('n');
            $faturamento[] = (float) round(
                $diaRows->where('status', 'autorizada')->sum('v') / 1000, // em milhares
                2
            );
        }

        return compact('emitidas', 'autorizadas', 'rejeitadas', 'faturamento');
    }

    /**
     * Alertas determinísticos (sem LLM) — 3 níveis (crit/warn/info).
     *
     * Reusa $cert + $dfeCount do contexto (antes: query duplicada do computeKpis).
     *
     * @param  array{cert: ?NfeCertificado, dfeCount: int}  $contexto
     */
    protected function computeAlerts(array $contexto): array
    {
        $alerts = [];

        // Crit: rejeições recentes (últimos 7d)
        $rejs = $this->daEmpresa(NfeEmissao::query())
            ->whereIn('status', ['rejeitada', 'denegada'])
            ->where('emitido_em', '>=', now()->subDays(7))
            ->orderByDesc('emitido_em')
            ->limit(2)
            ->get(['id', 'numero', 'modelo', 'cstat', 'motivo', 'valor_total', 'emitido_em']);

        foreach ($rejs as $rej) {
            $alerts[] = [
                'level'  => 'crit',
                'icon'   => 'audit',
                'title'  => "NF{$this->modeloLabel($rej->modelo)} {$rej->numero} rejeitada (cstat {$rej->cstat})",
                'sub'    => $rej->motivo ?? 'Sem motivo registrado',
                'action' => 'Abrir nota',
                'goto'   => 'nfe',
                'focus'  => (string) $rej->id,
                'contada' => true, // já está em kpis.rejeitadas ou em rejeitadasDeAntes: o topo não soma de novo (UC-FCKP-33)
            ];
        }

        // Cert VENCIDO, vencendo hoje, ou vencendo em <=60d (reusa $cert do contexto).
        //
        // `$dias` é NEGATIVO quando o certificado já venceu. Até 2026-09-04 a guarda
        // era `$dias <= 60 && $dias > 0`, que descartava justamente esse caso: no pior
        // estado possível a fila do cockpit ficava MUDA, enquanto o badge da sidebar
        // (GUARD US-NFE-001) já acusava "vencido há N dias" na MESMA tela.
        //
        // Medido em 2026-09-04: os 5 consumidores de `diasAteVencimento()` classificam
        // por `$dias < 0` (vencido) e põem o `0` na banda de aviso, nunca num vão
        // — CertHealthCheckCommand:187, ConfigController:61, NfeHealthCommand:213,
        // HandleInertiaRequests:384 e PaymentGatewaysController:97 (`$dias >= 0`).
        // O cockpit era o único fora do padrão, e era outlier nas DUAS pontas.
        $cert = $contexto['cert'];
        if ($cert?->valido_ate) {
            $dias = (int) now()->startOfDay()->diffInDays($cert->valido_ate, false);

            if ($dias < 0) {
                $ha = abs($dias);
                $alerts[] = [
                    'level'  => 'crit',
                    'icon'   => 'shield',
                    'title'  => "Certificado A1 vencido há {$ha} " . ($ha === 1 ? 'dia' : 'dias'),
                    'sub'    => 'Renovar com o contador imediatamente',
                    'action' => 'Abrir configuração',
                    'goto'   => 'fiscal_config',
                ];
            } elseif ($dias === 0) {
                $alerts[] = [
                    'level'  => 'crit',
                    'icon'   => 'shield',
                    'title'  => 'Certificado A1 vence hoje',
                    'sub'    => 'Renovar com o contador imediatamente',
                    'action' => 'Abrir configuração',
                    'goto'   => 'fiscal_config',
                ];
            } elseif ($dias <= 60) {
                $alerts[] = [
                    'level'  => $dias <= 7 ? 'crit' : 'warn',
                    'icon'   => 'shield',
                    'title'  => "Certificado A1 vence em {$dias} dias",
                    'sub'    => 'Agendar renovação com contador',
                    'action' => 'Abrir configuração',
                    'goto'   => 'fiscal_config',
                ];
            }
        }

        // R-NFE-042 · Crit: a busca das notas recebidas falhou (BuscarDfesRecebidosJob::failed) nos
        // últimos 3 dias e ninguém arquivou o alerta. Sem isso, a falha só existia no failed_jobs.
        $falhaDfe = $this->ultimaFalhaBuscaDfe($this->businessIdDaSessao());
        if ($falhaDfe !== null) {
            $alerts[] = [
                'level'  => 'crit',
                'icon'   => 'receipt',
                'title'  => 'A busca das notas recebidas na SEFAZ falhou',
                'sub'    => mb_strimwidth(\Modules\NfeBrasil\Jobs\BuscarDfesRecebidosJob::mensagemParaTela((string) $falhaDfe->descricao), 0, 140, '…'),
                'action' => 'Abrir configuração',
                'goto'   => 'fiscal_config',
            ];
        }

        // Crit: a venda cancelou e a NF-e não (CancelarNfeJob::failed). O prazo legal maior é de
        // 7 dias: depois disso cancelar já não é opção e o alerta para de aparecer.
        $falhaCancelamento = $this->ultimaFalhaCancelamentoNfe($this->businessIdDaSessao());
        if ($falhaCancelamento !== null) {
            $alerts[] = [
                'level'  => 'crit',
                'icon'   => 'receipt',
                'title'  => 'Venda cancelada com NF-e ainda autorizada',
                'sub'    => mb_strimwidth((string) $falhaCancelamento->descricao, 0, 140, '…'),
                'action' => 'Abrir notas',
                'goto'   => 'nfe',
            ];
        }

        // Regra oficial que muda nos próximos 60 dias e pega produto da empresa (função ligada).
        $biz = $this->businessIdDaSessao();
        foreach ($biz > 0 && FuncoesDoFiscal::ligada($biz, 'mudancas_de_regra') ? MudancasDeRegra::daEmpresa($biz) : [] as $m) {
            $alerts[] = [
                'level'  => \Carbon\CarbonImmutable::parse($m['dia'])->diffInDays(now(), true) <= 15 ? 'warn' : 'info',
                'icon'   => 'receipt',
                'title'  => \Carbon\CarbonImmutable::parse($m['dia'])->format('d/m/Y') . ": {$m['titulo']}",
                'sub'    => ($m['quantos'] === 1 ? '1 produto' : "{$m['quantos']} produtos") . ". Fonte: {$m['fonte']}",
                'action' => 'Abrir configuração',
                'goto'   => 'fiscal_config',
            ];
        }

        // Info: DF-e pendente manifestação (reusa $dfeCount do contexto)
        $dfeCount = $contexto['dfeCount'];
        if ($dfeCount > 0) {
            $alerts[] = [
                'level'  => $dfeCount > 10 ? 'warn' : 'info',
                'icon'   => 'receipt',
                'title'  => "{$dfeCount} DF-e aguardando manifestação",
                'sub'    => 'Prazo legal: 90 dias da emissão',
                'action' => 'Manifestar',
                'goto'   => 'dfe',
            ];
        }

        return $alerts;
    }

    /** R-NFE-042 · alerta aberto mais recente da falha da busca de DF-e, só da empresa. */
    protected function ultimaFalhaBuscaDfe(int $businessId): ?object
    {
        if ($businessId <= 0 || ! \Illuminate\Support\Facades\Schema::hasTable('mcp_alertas_eventos')) {
            return null;
        }

        return \Illuminate\Support\Facades\DB::table('mcp_alertas_eventos')
            ->where('business_id', $businessId)
            ->where('tipo', \Modules\NfeBrasil\Jobs\BuscarDfesRecebidosJob::TIPO_ALERTA)
            ->whereIn('status', ['aberto', 'notificado'])
            ->where('criado_em', '>=', now()->subDays(3))
            ->orderByDesc('criado_em')
            ->first(['descricao', 'criado_em']);
    }

    /** Alerta aberto mais recente de NF-e que não cancelou depois da venda cancelada, só da empresa. */
    protected function ultimaFalhaCancelamentoNfe(int $businessId): ?object
    {
        if ($businessId <= 0 || ! \Illuminate\Support\Facades\Schema::hasTable('mcp_alertas_eventos')) {
            return null;
        }

        return \Illuminate\Support\Facades\DB::table('mcp_alertas_eventos')
            ->where('business_id', $businessId)
            ->where('tipo', \Modules\NfeBrasil\Jobs\CancelarNfeJob::TIPO_ALERTA)
            ->whereIn('status', ['aberto', 'notificado'])
            ->where('criado_em', '>=', now()->subDays(7))
            ->orderByDesc('criado_em')
            ->first(['descricao', 'criado_em']);
    }

    protected function modeloLabel(string $modelo): string
    {
        return $modelo === '65' ? 'C-e' : 'e';
    }
}
