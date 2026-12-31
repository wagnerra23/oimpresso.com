<?php

namespace Modules\ComunicacaoVisual\Http\Controllers;

use App\Scopes\NotasDaLoja;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Modules\ComunicacaoVisual\Entities\Orcamento;
use Modules\ComunicacaoVisual\Entities\OrcamentoItem;
use Modules\ComunicacaoVisual\Entities\Os;
use Modules\ComunicacaoVisual\Http\Requests\AprovarOrcamentoRequest;
use Modules\ComunicacaoVisual\Http\Support\DepoisDe;
use Modules\ComunicacaoVisual\Services\AceiteDoOrcamento;
use Modules\ComunicacaoVisual\Services\MargemDoOrcamento;
use Modules\ComunicacaoVisual\Services\OrcamentoCalculator;
use Modules\ComunicacaoVisual\Services\OrcamentoGravador;
use Modules\ComunicacaoVisual\Services\OrcamentoParaCliente;
use Modules\ComunicacaoVisual\Services\OrcamentoViraOs;

/**
 * OrcamentoController — API JSON de orçamentos de comunicação visual.
 *
 * Sprint 1 — US-COMVIS-001: cálculo m² authoritative server-side.
 *
 * Endpoints:
 *   POST /comunicacao-visual/api/calcular       → preview sem persistência
 *   GET  /comunicacao-visual/api/orcamentos     → últimos orçamentos da empresa (reabrir)
 *   POST /comunicacao-visual/api/orcamentos     → persiste + retorna 201
 *   GET  /comunicacao-visual/api/orcamentos/{id} → retorna com itens
 *   PUT  /comunicacao-visual/api/orcamentos/{id} → regrava o orçamento reaberto (sem OS)
 *   POST /comunicacao-visual/api/orcamentos/{id}/aprovar → aprova e cria a OS (UC-FLX-01)
 *   GET  /comunicacao-visual/orcamentos/{id}/pdf → o orçamento em PDF para o cliente (UC-CVPDF-01)
 *
 * Princípio server-side authoritative: valores area_m2 / subtotal / total vindos
 * do frontend são DESCARTADOS. O Service recalcula tudo antes de persistir.
 *
 * Multi-tenant Tier 0 ([ADR 0093](memory/decisions/0093-multi-tenant-isolation-tier-0.md)):
 * business_id resolvido via session('user.business_id') — nunca do input.
 *
 * @see Modules\ComunicacaoVisual\Services\OrcamentoCalculator
 * @see memory/requisitos/ComunicacaoVisual/SPEC.md US-COMVIS-001
 */
class OrcamentoController extends Controller
{
    /** Status em que o orçamento reaberto ainda pode ser regravado. */
    public const EDITAVEIS = ['rascunho', 'enviado'];

    public function __construct(
        private readonly OrcamentoCalculator $calculator,
        private readonly OrcamentoGravador $gravador,
    ) {}

    // ------------------------------------------------------------------
    // POST /comunicacao-visual/api/calcular
    // Preview server-side — NÃO persiste, apenas retorna cálculo authoritative
    // ------------------------------------------------------------------

    public function calcular(Request $request): JsonResponse
    {
        $this->exigirCalcular();
        $validated = $this->validarPayload($request);

        try {
            $resultado = $this->calculator->calcular($validated, $this->businessId());
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        // UC-FLX-03: custo e margem por item só para quem cuida do custo (o cadastro de materiais).
        // Só acrescenta campos — preço, subtotal e total são os mesmos para todos.
        if (self::podeVerCusto()) {
            $resultado = app(MargemDoOrcamento::class)->aplicar($this->businessId(), $resultado);
        }
        $resultado['itens'] = array_map(fn (array $i) => array_diff_key($i, ['custo_da_peca' => 1]), $resultado['itens']);

        return response()->json($resultado, 200);
    }

    // ------------------------------------------------------------------
    // POST /comunicacao-visual/api/orcamentos
    // Persiste orçamento + itens, retorna 201 com relações
    // ------------------------------------------------------------------

    public function store(Request $request): JsonResponse
    {
        $this->exigirCriar();
        $validated = $this->validarPayload($request);

        try {
            $calculado = $this->calculator->calcular($validated, $this->businessId());
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        if (($baixo = $this->abaixoDaMargem($calculado)) !== null) {
            return $baixo;
        }

        // UC-JUNICA-36: o orçamento que a Jana preencheu grava exatamente o total que a tela mostrou.
        $rascunho = $request->integer('rascunho');
        if (($mudou = $this->valorMudou($request, $rascunho, $calculado)) !== null) {
            return $mudou;
        }

        // US-COMVIS-050: sem vendedor escolhido, é de quem fez. Antes ficava vazio e nada somava por vendedor.
        $calculado['vendedor_id'] ??= (int) auth()->id();
        $orcamento = $this->gravador->gravar($this->businessId(), $calculado);
        // UC-JUNICA-39: salvou o orçamento que a Jana preencheu; fecha só o rascunho aberto desta pessoa.
        if ($rascunho > 0) {
            app(\App\Services\Jana\RascunhosAoLado::class)->fechar(
                $this->businessId(), (int) auth()->id(), $rascunho, 'salvo', \Modules\ComunicacaoVisual\Services\Jana\OrcamentoNovoDaJana::TIPO, 0,
            );
        }

        return response()->json($orcamento, 201);
    }

    /**
     * UC-CVREG-05: abaixo da margem mínima da empresa, só quem cuida do custo salva. A resposta não diz o custo nem a
     * margem. Sem custo cadastrado em todas as peças não há margem para conferir, e o orçamento passa.
     */
    private function abaixoDaMargem(array $calculado): ?JsonResponse
    {
        $minima = $calculado['margem_minima'] ?? null;
        if ($minima === null || self::podeVerCusto()) {
            return null;
        }
        $margem = app(MargemDoOrcamento::class)->aplicar($this->businessId(), $calculado)['margem']['margem_pct'];

        return $margem === null || $margem >= $minima ? null
            : response()->json(['message' => 'O valor está abaixo do mínimo da gráfica. Diminua o desconto ou peça a quem cuida dos preços para salvar.'], 422);
    }

    /**
     * UC-JUNICA-36: com rascunho da Jana, grava exatamente o total que a tela mostrou. Se o cadastro mudou
     * entre mostrar e salvar (acabamento, mínimo, emenda), nada é gravado: 409 com o novo cálculo, e a pessoa
     * salva de novo vendo o antes → depois. Sem rascunho (ou sem `total_mostrado`), null.
     */
    private function valorMudou(Request $request, int $rascunho, array $calculado): ?JsonResponse
    {
        if ($rascunho <= 0 || ! $request->filled('total_mostrado')) {
            return null;
        }
        $mostrado = round((float) $request->validate(['total_mostrado' => ['numeric']])['total_mostrado'], 2);
        $agora = round((float) $calculado['total'], 2);
        if (abs($agora - $mostrado) < 0.005) {
            return null;
        }
        $reais = fn (float $v) => 'R$ '.number_format($v, 2, ',', '.');
        if (self::podeVerCusto()) {
            $calculado = app(MargemDoOrcamento::class)->aplicar($this->businessId(), $calculado);
        }

        return response()->json([
            'message' => "O valor mudou desde que a tela mostrou: era {$reais($mostrado)} e agora é {$reais($agora)}. "
                .'Nada foi gravado. Confira o novo total e salve de novo.',
            'era' => $mostrado,
            'agora' => $agora,
            'recalculado' => $calculado,
        ], 409);
    }

    // ------------------------------------------------------------------
    // GET /comunicacao-visual/api/orcamentos
    // Os 20 mais recentes da empresa, pra reabrir na calculadora.
    // ------------------------------------------------------------------

    public function index(Request $request): JsonResponse
    {
        $this->exigirVer();
        $busca = trim((string) ($request->validate(['busca' => ['nullable', 'string', 'max:100']])['busca'] ?? ''));

        return response()->json(self::recentes($this->businessId(), 20, $busca), 200);
    }

    /**
     * Lista curta pra tela (a rota do hub usa o mesmo formato). `business_id` explícito (Tier 0). `$busca` acha em todos os
     * orçamentos da empresa: número, cliente, nome da opção ou quem pediu pela internet (UC-CVSAL-11).
     */
    public static function recentes(int $businessId, int $limite = 20, string $busca = ''): array
    {
        $como = '%'.addcslashes($busca, '%_\\').'%';
        $lista = Orcamento::query()->tap(fn ($q) => NotasDaLoja::limitarOrcamentos($q, 'comvis_orcamentos.id', $businessId))
            ->where('comvis_orcamentos.business_id', $businessId)
            ->when($busca !== '', fn ($q) => $q->where(fn ($w) => $w->where('numero', 'like', $como)->orWhere('opcao_nome', 'like', $como)
                ->orWhere(fn ($i) => $i->where('pela_internet', true)->where('observacoes', 'like', 'Pedido pela internet de '.$como))
                ->orWhereIn('contato_id', DB::table('contacts')->where('business_id', $businessId)->where('name', 'like', $como)->select('id'))))
            ->withCount('itens')
            ->orderByDesc('id')
            ->limit($limite)
            ->get(['id', 'numero', 'status', 'total', 'data_emissao', 'entregar_a', 'entregar_endereco', 'pedido_cliente', 'parcelas_dias', 'pela_internet', 'empenho_id', 'contato_id', 'motivo_perda', 'opcao_grupo', 'opcao_nome', 'observacoes']);
        $clientes = DB::table('contacts')->where('business_id', $businessId)->whereIn('id', $lista->pluck('contato_id')->filter()->unique()->all())->pluck('name', 'id');
        $duas = app(\Modules\ComunicacaoVisual\Services\DuasAprovacoes::class);
        $combina = app(\Modules\ComunicacaoVisual\Services\RecursosDaGrafica::class)->ligado($businessId, 'combinado_cliente');

        // UC-FLX-01: número da OS de cada orçamento aprovado, numa consulta só.
        $osPorOrcamento = DB::table('comvis_os')->where('business_id', $businessId)->whereNull('deleted_at')
            ->whereIn('orcamento_id', $lista->pluck('id')->all())->get(['id', 'numero', 'orcamento_id'])->keyBy('orcamento_id');

        return $lista
            ->map(fn (Orcamento $o) => [
                'id'           => $o->id,
                'os'           => $osPorOrcamento[$o->id]->numero ?? null,
                'os_id'        => isset($osPorOrcamento[$o->id]) ? (int) $osPorOrcamento[$o->id]->id : null,
                'cliente'      => $clientes[$o->contato_id] ?? ($o->getAttribute('pela_internet') ? \Modules\ComunicacaoVisual\Services\PedidoPelaInternet::lerAnotado($o->observacoes)['nome'] ?? null : null),
                'opcao'        => $o->opcao_grupo === null ? null : (string) $o->opcao_nome,
                'numero'       => $o->numero,
                'status'       => $o->status,
                'total'        => (float) $o->total,
                // cast 'date' (Carbon), mas o @property da entity diz string: normaliza pelos dois.
                'data_emissao' => $o->data_emissao ? Carbon::parse($o->data_emissao)->toDateString() : null,
                'itens'        => (int) $o->getAttribute('itens_count'),
                'motivo_perda' => \Modules\ComunicacaoVisual\Services\VersoesDoOrcamento::motivoDaPerda($o->motivo_perda),
                'pela_internet' => (bool) $o->getAttribute('pela_internet'),
                'empenho_id'   => $o->getAttribute('empenho_id') === null ? null : (int) $o->getAttribute('empenho_id'),
                'contato_id'   => $o->contato_id,
                // US-COMVIS-044: aprovações que faltam (vazio com a função desligada ou abaixo do valor).
                'faltam_aprovar' => ($aprovacoes = $duas->paraTela($businessId, $o, auth()->id() === null ? null : (int) auth()->id()))['faltam'],
                'aprovaram'    => $aprovacoes['feitas'],
                'combinado'    => $combina ? ['entregar_a' => $o->getAttribute('entregar_a'), 'entregar_endereco' => $o->getAttribute('entregar_endereco'), 'pedido_cliente' => $o->getAttribute('pedido_cliente'),
                    'parcelas_dias' => $o->getAttribute('parcelas_dias')] : null,
            ])
            ->values()
            ->all();
    }

    /**
     * Orçamento no formato que a calculadora reabre (`?orcamento={id}` no hub). Null se não for da
     * empresa (o `business_id` explícito vale mesmo sem sessão, ADR 0093).
     */
    public static function paraTela(int $businessId, int $id): ?array
    {
        $o = Orcamento::query()->where('comvis_orcamentos.business_id', $businessId)->find($id);
        if ($o === null) {
            return null;
        }
        $itens = OrcamentoItem::query()->where('business_id', $businessId)->where('orcamento_id', $o->id)
            ->orderBy('ordem')->orderBy('id')->get();
        $os = Os::query()->where('business_id', $businessId)->where('orcamento_id', $o->id)->first(['id', 'numero']);
        // UC-CVCLI-01: cliente do orçamento, para reabrir e mandar o link no WhatsApp dele (Tier 0: mesma empresa).
        $cliente = $o->contato_id ? DB::table('contacts')->where('business_id', $businessId)
            ->where('id', $o->contato_id)->whereNull('deleted_at')->first(['id', 'name', 'mobile']) : null;

        return [
            'id'               => $o->id,
            'numero'           => $o->numero,
            'status'           => $o->status,
            'desconto'         => (float) $o->desconto,
            'extras'           => (float) $o->extras,
            'custo_instalacao' => (float) $o->custo_instalacao,
            'custo_entrega'    => (float) $o->custo_entrega,
            'total'            => (float) $o->total,
            // UC-CVSAL-10: o que está gravado é o que a tela mostra ao reabrir, sem refazer a conta.
            'subtotal'         => (float) $o->subtotal,
            'total_acabamentos' => (float) $o->acabamentos,
            // UC-CVPRZ-01: o prazo prometido volta ao reabrir (null = sem prazo).
            'data_prazo'       => $o->data_prazo ? Carbon::parse($o->data_prazo)->toDateString() : null,
            // UC-FLX-01: a OS que o orçamento gerou ao ser aprovado (null antes disso).
            // US-COMVIS-030: versão nova de um pedido aceito; a OS só muda quando esta for aprovada.
            'altera_os'        => $o->os_alterada_id !== null && $os === null
                ? ['numero' => (string) Os::query()->where('comvis_os.business_id', $businessId)->whereKey($o->os_alterada_id)->value('numero'), 'versao' => (int) $o->versao] : null,
            'os'               => $os ? ['id' => $os->id, 'numero' => $os->numero] : null,
            'versao'           => (int) $o->versao,
            // US-COMVIS-044 e UC-CVACEP-12: o que falta aprovar, e quem aceitou pelo link.
            'aprovacoes'       => app(\Modules\ComunicacaoVisual\Services\DuasAprovacoes::class)->paraTela($businessId, $o, auth()->id() === null ? null : (int) auth()->id()),
            'aceite'           => self::aceite($businessId, $id),
            // US-COMVIS-053: nome, telefone e recado de quem pediu pela internet.
            'quem_pediu'       => $o->getAttribute('pela_internet') ? \Modules\ComunicacaoVisual\Services\PedidoPelaInternet::quemPediu($businessId, $o->observacoes) : null,
            'cliente'          => $cliente ? ['id' => (int) $cliente->id, 'nome' => (string) $cliente->name, 'celular' => $cliente->mobile] : null,
            // US-COMVIS-032: urgência e componentes da instalação escolhidos.
            'regra_urgencia_id' => $o->regra_urgencia_id,
            'instalacao'       => $o->instalacao_json['entrada'] ?? null,
            // US-COMVIS-067: o que o cliente providencia e a opção que este orçamento é na proposta.
            'por_conta_cliente' => $o->por_conta_cliente,
            'opcao'            => $o->opcao_grupo === null ? null : (string) $o->opcao_nome,
            'arquivos'         => OrcamentoArquivoController::doOrcamento($businessId, $o->id),
            'itens'            => $itens->map(fn (OrcamentoItem $i) => [
                'material_id'       => $i->material_id,
                'descricao'         => $i->descricao,
                'largura_m'         => (float) $i->largura_m,
                'altura_m'          => (float) $i->altura_m,
                'quantidade'        => (int) $i->quantidade,
                'preco_unitario_m2' => (float) $i->preco_unitario_m2,
                'subtotal'          => (float) $i->subtotal,
                'preco_automatico'  => $i->preco_origem !== null && $i->preco_origem !== 'manual',
                'material_do_cliente' => (bool) $i->material_do_cliente,
                'regra_peca_id'     => $i->regra_peca_id,
                'medida_estimada'   => (bool) $i->medida_estimada,
                'regras'            => \Modules\ComunicacaoVisual\Services\VersoesDoOrcamento::regrasEscolhidas($i),
                // US-COMVIS-001: reabrir devolve os acabamentos escolhidos (o preço é recalculado).
                'acabamentos'       => \Modules\ComunicacaoVisual\Services\VersoesDoOrcamento::acabamentosEscolhidos($i),
            ])->values()->all(),
        ];
    }

    /** @return array{por: string|null, em: string}|null o aceite pelo link */
    private static function aceite(int $businessId, int $id): ?array
    {
        $a = DB::table('comvis_orcamento_aceites')->where('business_id', $businessId)->where('orcamento_id', $id)->where('decisao', 'aceito')->orderByDesc('id')->first(['decidido_em', 'retrato_json']);

        return $a === null ? null : ['por' => json_decode((string) $a->retrato_json, true)['aprovado_por'] ?? null, 'em' => Carbon::parse($a->decidido_em)->toDateString()];
    }

    // ------------------------------------------------------------------
    // PUT /comunicacao-visual/api/orcamentos/{id}
    // Regrava o orçamento reaberto com os valores recalculados no servidor. Mesmo número.
    // 422 se já virou OS ou foi recusado/expirado: aí o orçamento é registro, não rascunho.
    // ------------------------------------------------------------------

    public function update(Request $request, int $id): JsonResponse
    {
        $this->exigirCriar();
        $businessId = $this->businessId();
        $validated = $this->validarPayload($request);

        try {
            $calculado = $this->calculator->calcular($validated, $this->businessId());
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        if (($baixo = $this->abaixoDaMargem($calculado)) !== null) {
            return $baixo;
        }

        // UC-JUNICA-34/36: o prazo que a Jana preencheu salva aqui, com o total que a tela mostrou.
        $rascunho = $request->integer('rascunho');
        if (($mudou = $this->valorMudou($request, $rascunho, $calculado)) !== null) {
            return $mudou;
        }

        // Trava a linha: aprovar ao mesmo tempo (OrcamentoViraOs também trava) espera esta gravação.
        return DB::transaction(function () use ($businessId, $id, $calculado, $rascunho) {
            $orcamento = Orcamento::query()->where('comvis_orcamentos.business_id', $businessId)
                ->whereKey($id)->lockForUpdate()->firstOrFail();

            if (! in_array($orcamento->status, self::EDITAVEIS, true)
                || $orcamento->os()->where('business_id', $businessId)->exists()) {
                return response()->json(['message' => "O orçamento {$orcamento->numero} está {$orcamento->status} e não pode mais ser alterado."], 422);
            }

            // UC-JUNICA-37: com rascunho da Jana, não sobrescreve o que um colega salvou depois que ela preencheu.
            if ($rascunho > 0 && ($conflito = $this->conflitoDoRascunho($businessId, $orcamento, $rascunho)) !== null) {
                return $conflito;
            }

            // UC-JUNICA-38: o que havia antes, para saber se só o prazo mudou (aí o Salvar tem volta).
            $antes = self::retrato($orcamento);
            $calculado['vendedor_id'] ??= $orcamento->vendedor_id;
            $calculado['observacoes'] ??= $orcamento->observacoes; // a calculadora não manda: quem pediu pela internet não some ao salvar
            $gravado = $this->gravador->regravar($businessId, $orcamento, $calculado);
            // UC-CVACE-04: o link aberto mostra a versão antiga; o cliente não pode aceitá-la.
            $linksFechados = app(AceiteDoOrcamento::class)->fecharLinksAbertos($businessId, (int) $orcamento->id);
            // UC-JUNICA-34: salvou o que a Jana preencheu; fecha só o rascunho desta pessoa, deste orçamento.
            $desfazer = null;
            if ($rascunho > 0) {
                $depois = self::retrato($gravado);
                // Desfazer só quando o Salvar mudou o prazo e nada mais: mesmo valor e nenhum link do cliente fechado.
                // Voltar o prazo então não mexe em valor; o resto (link fechado, outro total) não tem volta.
                $volta = $linksFechados === 0 && $antes['valores'] === $depois['valores'] && $antes['prazo'] !== $depois['prazo']
                    ? ['campo' => 'prazo', 'de' => $antes['prazo'], 'para' => $depois['prazo']]
                    : null;
                $fechou = app(\App\Services\Jana\RascunhosAoLado::class)->fechar(
                    $businessId, (int) auth()->id(), $rascunho, 'salvo', \Modules\ComunicacaoVisual\Services\Jana\PrazoDoOrcamentoAoLado::TIPO, (int) $orcamento->id, $volta,
                );
                if ($fechou && $volta !== null) {
                    $desfazer = [
                        'rascunho' => $rascunho,
                        'ate' => now()->addMinutes(\App\Services\Jana\RascunhosAoLado::MINUTOS_PARA_DESFAZER)->toIso8601String(),
                        'rotulo' => 'Desfazer: o prazo volta para '.self::dataRotulo($volta['de']),
                    ];
                }
            }

            return response()->json($desfazer === null ? $gravado : [...$gravado->toArray(), 'desfazer' => $desfazer], 200);
        });
    }

    // ------------------------------------------------------------------
    // POST /comunicacao-visual/api/orcamentos/{id}/desfazer-jana
    /**
     * UC-JUNICA-37: salvar o rascunho da Jana não sobrescreve a mudança de um colega. Dentro da trava do orçamento,
     * se o prazo, o desconto ou uma peça gravada já não é o que a Jana viu, nada é gravado e a resposta diz o que
     * mudou; o rascunho fica aberto (a calculadora o mostra vencido) para descartar e pedir de novo. Rascunho que
     * não está aberto para esta pessoa, neste orçamento, também não grava.
     */
    private function conflitoDoRascunho(int $businessId, Orcamento $orcamento, int $rascunhoId): ?JsonResponse
    {
        $tipo = \Modules\ComunicacaoVisual\Services\Jana\PrazoDoOrcamentoAoLado::TIPO;
        $r = app(\App\Services\Jana\RascunhosAoLado::class)->abertoPorId($businessId, (int) auth()->id(), $rascunhoId, $tipo, (int) $orcamento->id);
        if ($r === null) {
            return response()->json(['message' => 'Esse rascunho da Jana não está mais aberto. Nada foi gravado; peça de novo na conversa.'], 409);
        }
        $mudou = \Modules\ComunicacaoVisual\Services\Jana\PrazoDoOrcamentoAoLado::mudouDesde($businessId, (int) $orcamento->id, $r['campos']);
        if ($mudou === []) {
            return null;
        }
        $frases = implode('; ', array_map(fn (array $m) => "{$m['rotulo']} era {$m['era_rotulo']} e agora é {$m['agora_rotulo']}", $mudou));

        return response()->json([
            'message' => "O orçamento {$orcamento->numero} mudou depois que a Jana preencheu: {$frases}. Nada foi gravado. "
                .'Descarte o rascunho e peça de novo na conversa, sobre o orçamento como está agora.',
            'mudou' => $mudou,
        ], 409);
    }

    // UC-JUNICA-38: até 5 min depois de salvar o prazo que a Jana preencheu, a mesma pessoa volta o prazo de
    // antes. Só o prazo: o Salvar que mudou valor ou fechou link do cliente não oferece desfazer. Não mexe em valor.
    // ------------------------------------------------------------------

    public function desfazerDaJana(Request $request, int $id): JsonResponse
    {
        $this->exigirCriar();
        // O mesmo caminho do "Desfazer" da conversa da Jana (DesfazAoLado).
        $r = app(\Modules\ComunicacaoVisual\Services\Jana\DesfazPrazoDoOrcamentoAoLado::class)
            ->desfazer(auth()->user(), $this->businessId(), $request->integer('rascunho'), $id);
        abort_if(! $r['ok'] && $r['status'] === 404, 404);

        if (! $r['ok']) {
            return response()->json(['message' => $r['erro']], $r['status']);
        }
        $prazo = Orcamento::query()->where('comvis_orcamentos.business_id', $this->businessId())->whereKey($id)->value('data_prazo');

        return response()->json([
            'data_prazo' => $prazo === null ? null : \Illuminate\Support\Carbon::parse($prazo)->toDateString(),
            'message' => $r['mensagem'],
        ], 200);
    }

    /**
     * Prazo e valores gravados, para comparar antes e depois do Salvar (UC-JUNICA-38).
     *
     * @return array{prazo: string|null, valores: string}
     */
    private static function retrato(Orcamento $o): array
    {
        $prazo = $o->data_prazo === null ? null : \Illuminate\Support\Carbon::parse($o->data_prazo)->toDateString();
        $valores = [];
        foreach (['subtotal', 'desconto', 'extras', 'acabamentos', 'custo_instalacao', 'custo_entrega', 'total'] as $c) {
            $valores[] = number_format((float) $o->getAttribute($c), 2, '.', '');
        }

        return ['prazo' => $prazo, 'valores' => implode('|', $valores)];
    }

    private static function dataRotulo(?string $data): string
    {
        return $data === null ? 'sem prazo' : \Illuminate\Support\Carbon::parse($data)->format('d/m/Y');
    }

    // ------------------------------------------------------------------
    // GET /comunicacao-visual/api/orcamentos/{id}
    // Retorna orçamento com itens (multi-tenant: global scope filtra automaticamente)
    // ------------------------------------------------------------------

    public function show(int $id): JsonResponse
    {
        $this->exigirVer();
        $orcamento = Orcamento::with('itens')
            ->where('comvis_orcamentos.business_id', $this->businessId())
            ->findOrFail($id);

        return response()->json($orcamento, 200);
    }

    // ------------------------------------------------------------------
    // GET /comunicacao-visual/orcamentos/{id}/pdf
    // UC-CVPDF-01 (I3 do BRIEFING): o orçamento salvo em PDF para mandar ao cliente. Mesmo conteúdo da
    // página do aceite (OrcamentoParaCliente): valores gravados, nunca custo ou margem.
    // 404 = orçamento de outra empresa ou apagado (não 403: não confirma que o id existe — UC-CV-05).
    // ------------------------------------------------------------------

    public function pdf(int $id): \Illuminate\Http\Response
    {
        $this->exigirVer();
        $businessId = $this->businessId();
        $orcamento = Orcamento::query()->where('comvis_orcamentos.business_id', $businessId)->find($id);
        abort_if($orcamento === null || $businessId <= 0, 404);

        return OrcamentoParaCliente::pdf($businessId, (int) $orcamento->id)
            ->stream(OrcamentoParaCliente::nomeDoArquivo((string) $orcamento->numero));
    }

    // ------------------------------------------------------------------
    // POST /comunicacao-visual/api/orcamentos/{id}/aprovar
    // UC-FLX-01 · US-COMVIS-020: aprova e cria a OS com itens, medidas e arquivos.
    // 201 = OS criada agora · 200 = a OS já existia (reenvio não duplica) · 422 = recusado/expirado
    // 404 = orçamento de outra empresa (não 403: não confirma que o id existe — UC-CV-05).
    // ------------------------------------------------------------------

    public function aprovar(AprovarOrcamentoRequest $request, int $id, OrcamentoViraOs $viraOs): JsonResponse
    {
        $user = auth()->user();
        if (! $user->can('superadmin') && ! $user->can('comvis.orcamento.create')) {
            abort(403, 'Sem permissão para aprovar orçamento (comvis.orcamento.create).');
        }

        $businessId = (int) (session('user.business_id') ?? session('business.id'));

        try {
            [$os, $criada] = $viraOs->aprovar($businessId, $id, (int) $user->id);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($os, $criada ? 201 : 200);
    }

    // ------------------------------------------------------------------
    // Helpers privados
    // ------------------------------------------------------------------

    /** Quem vê custo e margem: superadmin ou quem gerencia o catálogo (onde o custo é cadastrado). */
    public static function podeVerCusto(): bool
    {
        $user = auth()->user();

        return $user !== null && ($user->can('superadmin') || $user->can('comvis.material.manage'));
    }

    private function businessId(): int
    {
        return (int) (session('user.business_id') ?? session('business.id'));
    }

    private function exigirCriar(): void
    {
        $user = auth()->user();
        if (! $user->can('superadmin') && ! $user->can('comvis.orcamento.create')) {
            abort(403, 'Sem permissão para salvar orçamento (comvis.orcamento.create).');
        }
    }

    private function exigirVer(): void
    {
        $user = auth()->user();
        if (! $user->can('superadmin') && ! $user->can('comvis.orcamento.view') && ! $user->can('comvis.orcamento.create')) {
            abort(403, 'Sem permissão para ver orçamento (comvis.orcamento.view).');
        }
    }

    /**
     * Calcular é a calculadora do hub: vale quem abre o hub (`orcamento.view` ou `os.view`, o catálogo
     * com o preço por m² já vem na tela dele) e quem cria orçamento.
     */
    private function exigirCalcular(): void
    {
        $user = auth()->user();
        if (! $user->can('superadmin') && ! $user->can('comvis.orcamento.view')
            && ! $user->can('comvis.orcamento.create') && ! $user->can('comvis.os.view')) {
            abort(403, 'Sem permissão para calcular orçamento.');
        }
    }

    /**
     * Validação centralizada usada por calcular() e store().
     * Retorna array validado pronto para o Service.
     *
     * É o ÚNICO contrato de payload destes endpoints (largura_m, altura_m, preco_unitario_m2,
     * desconto, extras). Existia uma CalcularOrcamentoRequest com outro contrato (largura_mm,
     * preco_m2 obrigatório, desconto_tipo/valor) que ninguém usava; plugá-la aqui dava 422 em
     * todo cálculo da tela. Removida em 2026-09-23 (refino R5) — se um dia virar FormRequest,
     * ela nasce destas regras, não daquelas.
     */
    private function validarPayload(Request $request): array
    {
        $validado = $request->validate([
            // Cabeçalho
            'data_emissao'   => ['required', 'date'],
            'data_validade'  => ['nullable', 'date', DepoisDe::regra($request, 'data_emissao')],
            // CR-EXT-08: prazo de entrega prometido ao cliente; vira o prazo da OS.
            'data_prazo'     => ['nullable', 'date', DepoisDe::regra($request, 'data_emissao')],
            'contato_id'     => $this->regraCliente(),
            'vendedor_id'    => $this->regraVendedor(),
            'desconto'       => ['nullable', 'numeric', 'min:0'],
            'extras'         => ['nullable', 'numeric', 'min:0'],
            'custo_instalacao' => ['nullable', 'numeric', 'min:0'],
            'custo_entrega'  => ['nullable', 'numeric', 'min:0'],
            'observacoes'    => ['nullable', 'string', 'max:2000'],

            // US-COMVIS-032: só têm efeito com a função "regras_preco" ligada na empresa.
            'regra_urgencia_id'       => ['nullable', 'integer', 'min:1'],
            'instalacao'              => ['nullable', 'array'],
            'instalacao.km'           => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'instalacao.pessoas'      => ['nullable', 'numeric', 'min:0', 'max:999'],
            'instalacao.horas'        => ['nullable', 'numeric', 'min:0', 'max:9999'],
            'instalacao.altura_m'     => ['nullable', 'numeric', 'min:0', 'max:999'],
            'instalacao.equipamentos' => ['nullable', 'array', 'max:20'],
            'instalacao.equipamentos.*' => ['integer', 'min:1'],
            'instalacao.dias_equipamento' => ['nullable', 'integer', 'min:0', 'max:365'], // US-COMVIS-066
            'instalacao.horarios'     => ['nullable', 'array', 'max:5'],
            'instalacao.horarios.*'   => ['integer', 'min:1'],
            'instalacao.diarias'      => ['nullable', 'numeric', 'min:0', 'max:365'],
            'instalacao.noites'       => ['nullable', 'numeric', 'min:0', 'max:365'],
            'por_conta_cliente'       => ['nullable', 'string', 'max:1000'], // US-COMVIS-067

            // Itens (mínimo 1)
            'itens'          => ['required', 'array', 'min:1'],
            'itens.*.material_id'       => $this->regraMaterial(),
            'itens.*.descricao'         => ['required', 'string', 'max:500'],
            'itens.*.largura_m'         => ['required', 'numeric', 'gt:0'],
            'itens.*.altura_m'          => ['required', 'numeric', 'gt:0'],
            'itens.*.quantidade'        => ['required', 'integer', 'min:1'],
            'itens.*.preco_unitario_m2' => ['nullable', 'numeric', 'gt:0'],
            'itens.*.observacoes'       => ['nullable', 'string', 'max:500'],
            'itens.*.preco_automatico'    => ['nullable', 'boolean'],
            'itens.*.material_do_cliente' => ['nullable', 'boolean'],
            'itens.*.regra_peca_id'       => ['nullable', 'integer', 'min:1'],
            'itens.*.medida_estimada'     => ['nullable', 'boolean'],
            'itens.*.regras'              => ['nullable', 'array', 'max:10'],
            'itens.*.regras.*'            => ['integer', 'min:1'],
            // UC-FLX-33: posto e horas de máquina só alimentam o custo previsto, não o preço.
            'itens.*.posto_id'          => $this->regraPosto(),
            'itens.*.horas_maquina'     => ['nullable', 'numeric', 'min:0', 'max:999999'],
            // US-COMVIS-001: acabamentos do catálogo da empresa; metros/quantidade substituem a base padrão.
            'itens.*.acabamentos'                 => ['nullable', 'array', 'max:20'],
            'itens.*.acabamentos.*.acabamento_id' => ['required', 'integer', 'min:1'],
            'itens.*.acabamentos.*.metros'        => ['nullable', 'numeric', 'gt:0', 'max:99999'],
            'itens.*.acabamentos.*.quantidade'    => ['nullable', 'numeric', 'gt:0', 'max:99999'],
        ], [
            // Mensagens de validação em PT-BR
            'data_emissao.required'    => 'A data de emissão é obrigatória.',
            'data_emissao.date'        => 'A data de emissão deve ser uma data válida.',
            'data_validade.after_or_equal' => 'A data de validade deve ser igual ou posterior à data de emissão.',
            'data_prazo.date'          => 'O prazo de entrega deve ser uma data válida.',
            'data_prazo.after_or_equal' => 'O prazo de entrega não pode ser antes da data do orçamento.',
            'contato_id.exists'        => 'O cliente informado não existe nesta empresa.',
            'vendedor_id.exists'       => 'O vendedor informado não existe nesta empresa.',
            'desconto.min'             => 'O desconto não pode ser negativo.',
            'extras.min'               => 'O valor de extras não pode ser negativo.',
            'custo_instalacao.min'     => 'O custo de instalação não pode ser negativo.',
            'custo_entrega.min'        => 'O custo de entrega não pode ser negativo.',
            'itens.required'           => 'O orçamento deve ter pelo menos 1 item.',
            'itens.min'                => 'O orçamento deve ter pelo menos 1 item.',
            'itens.*.descricao.required' => 'A descrição do item é obrigatória.',
            'itens.*.largura_m.required' => 'A largura do item é obrigatória.',
            'itens.*.largura_m.gt'     => 'A largura do item deve ser maior que zero.',
            'itens.*.altura_m.required' => 'A altura do item é obrigatória.',
            'itens.*.altura_m.gt'      => 'A altura do item deve ser maior que zero.',
            'itens.*.quantidade.required' => 'A quantidade do item é obrigatória.',
            'itens.*.quantidade.min'   => 'A quantidade do item deve ser pelo menos 1.',
            'itens.*.preco_unitario_m2.gt' => 'O preço por m² deve ser maior que zero.',
            'itens.*.material_id.exists' => 'O material informado não existe nesta empresa.',
            'itens.*.posto_id.exists'  => 'O posto informado não existe nesta empresa.',
            'itens.*.horas_maquina.min' => 'As horas de máquina não podem ser negativas.',
        ]);
        ksort($validado['itens']); // a validação junta as peças pela primeira regra que cada uma traz; a ordem é a da tela

        return $validado;
    }

    /** Cliente do orçamento: contato ativo da empresa da sessão (Tier 0, ADR 0093), o mesmo critério do app. */
    private function regraCliente(): array
    {
        return ['nullable', 'integer', 'min:1', Rule::exists('contacts', 'id')
            ->where('business_id', $this->businessId())
            ->whereIn('type', ['customer', 'both'])
            ->whereNull('deleted_at')];
    }

    /** Vendedor do orçamento: usuário da empresa da sessão (Tier 0, ADR 0093). */
    private function regraVendedor(): array
    {
        return ['nullable', 'integer', 'min:1', Rule::exists('users', 'id')
            ->where('business_id', $this->businessId())
            ->whereNull('deleted_at')];
    }

    /**
     * Material do item: do cadastro da empresa da sessão (Tier 0, ADR 0093), mesmo quando o vendedor
     * digita o preço e o servidor não precisa buscá-lo. O material apagado do cadastro continua
     * valendo: o orçamento antigo que o usa tem de seguir salvando.
     */
    private function regraMaterial(): array
    {
        return ['nullable', 'integer', 'min:1', Rule::exists('comvis_materiais', 'id')
            ->where('business_id', $this->businessId())];
    }

    /**
     * Posto do PCP do item: precisa ser da empresa da sessão (Tier 0, ADR 0093). Sem o módulo
     * Producao instalado não há tabela; aí só se exige inteiro e o gravador segue sem custo de
     * máquina (a interface CustoHoraDoPosto não está ligada).
     */
    private function regraPosto(): array
    {
        $regra = ['nullable', 'integer', 'min:1'];
        if (Schema::hasTable('pcp_postos')) {
            $businessId = (int) (session('user.business_id') ?? session('business.id'));
            $regra[] = Rule::exists('pcp_postos', 'id')->where('business_id', $businessId);
        }

        return $regra;
    }
}
