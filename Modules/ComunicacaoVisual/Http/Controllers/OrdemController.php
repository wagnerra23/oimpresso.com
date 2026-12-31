<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Http\Controllers;

use App\Scopes\NotasDaLoja;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\ComunicacaoVisual\Entities\Os;
use Modules\ComunicacaoVisual\Services\FichaDaOs;
use Modules\ComunicacaoVisual\Services\NumeroDaOs;

/**
 * OS da gráfica: lista por etapa e avanço da etapa até "entregue" (auditoria de uso 2026-12-06, lacuna B4).
 *
 *   GET  /comunicacao-visual/ordens?etapa=…      → tela ComunicacaoVisual/Ordens
 *   GET  /comunicacao-visual/ordens/{id}          → ficha da OS (ComunicacaoVisual/Ordem, UC-CVOSF)
 *   POST /comunicacao-visual/api/os/{os}/etapa   { etapa } → { os }
 *
 * A OS da CV (`comvis_os.status_etapa`) NÃO é FSM: não tem `current_stage_id` nem a trait
 * GuardsFsmTransitions (ADR 0143 vale para venda/OS de Reparo/Oficina). A etapa nascia `arte` e nada
 * a avançava; a OS ficava aberta para sempre. A regra de transição mora aqui, num lugar só:
 *
 *   arte → producao → finalizando → entrega → instalacao → concluida
 *   e entrega → concluida (trabalho sem instalação: o cliente retira ou é entregue)
 *
 * Só para a frente, uma etapa por vez (ou o atalho acima); `concluida` é "entregue" na tela e grava
 * `data_conclusao`. Cancelar não é desta tela. O valor da OS não muda.
 *
 * Ver: `comvis.os.view` ou `comvis.os.update_status`. Avançar: `comvis.os.update_status`. Superadmin passa.
 * Tier 0 (ADR 0093): `business_id` da sessão, explícito em toda consulta; OS de outra empresa é 404.
 */
class OrdemController extends Controller
{
    /** Ordem das etapas; a última é o fim. */
    public const FLUXO = ['arte', 'producao', 'finalizando', 'entrega', 'instalacao', 'concluida'];

    /** Atalhos além do "próxima etapa". */
    public const ATALHOS = ['entrega' => ['concluida']];

    public function index(Request $request): Response
    {
        $podeAvancar = $this->exigirVer();
        $biz = $this->biz();
        $etapa = $request->query('etapa');
        $etapa = is_string($etapa) && in_array($etapa, Os::ETAPAS, true) ? $etapa : null;
        // UC-CVPRZ-03: "Atrasadas" = em aberto com o prazo prometido já passado (as mais atrasadas primeiro).
        $atrasadas = $etapa === null && $request->query('atrasadas') === '1';
        $abertas = $etapa === null && ! $atrasadas && $request->query('todas') !== '1';
        // UC-CVPRZ-04: ordenar pelo prazo (o que vence antes em cima; sem prazo no fim). Padrão: mais nova em cima.
        $porPrazo = $atrasadas || $request->query('ordem') === 'prazo';

        return Inertia::render('ComunicacaoVisual/Ordens', [
            'bizName' => session('business.name', 'oimpresso'),
            'filtros' => [
                'etapa' => $etapa,
                'todas' => ! $abertas && ! $atrasadas && $etapa === null,
                'atrasadas' => $atrasadas,
                'ordem' => $porPrazo ? 'prazo' : 'recentes',
            ],
            'hoje' => Carbon::today()->toDateString(),
            'podeAvancar' => $podeAvancar,
            'contagem' => Inertia::defer(fn () => DB::table('comvis_os')->tap(fn ($q) => NotasDaLoja::limitar($q, 'comvis_os'))
                ->where('business_id', $biz)->whereNull('deleted_at')
                ->selectRaw('status_etapa, count(*) as n')->groupBy('status_etapa')->pluck('n', 'status_etapa')
                ->map(fn ($n) => (int) $n)
                ->put('atrasadas', $this->atrasadas(DB::table('comvis_os')->tap(fn ($q) => NotasDaLoja::limitar($q, 'comvis_os'))->where('business_id', $biz)->whereNull('deleted_at'))->count())),
            'ordens' => Inertia::defer(fn () => $this->lista($biz, $etapa, $abertas, $atrasadas, $porPrazo)),
        ]);
    }

    /**
     * Ficha da OS (UC-CVOSF-01..07): peças com medidas e acabamentos, arquivos, instalações, apontamentos e a
     * venda gerada. Só lê; as ações são as rotas da API (etapa, apontamento, agenda), que conferem de novo.
     * Mesma permissão da lista. OS de outra empresa (ou apagada) é 404.
     */
    public function show(int $id, FichaDaOs $ficha): Response
    {
        $podeAvancar = $this->exigirVer();
        $user = auth()->user();
        $super = $user->can('superadmin');
        $dados = $ficha->montar($this->biz(), $id, (int) $user->id) ?? abort(404, 'OS não encontrada.');

        return Inertia::render('ComunicacaoVisual/Ordem', $dados + [
            'hoje' => Carbon::today()->toDateString(),
            'podeAvancar' => $podeAvancar,
            // Agendar instalação é o POST da agenda, com a mesma permissão de mudar a etapa.
            'podeAgendar' => $podeAvancar,
            'podeApontar' => $super || $user->can('comvis.apontamento.create'),
            // O link do orçamento (onde está o valor) só para quem vê orçamento.
            'podeVerOrcamento' => $super || $user->can('comvis.orcamento.view') || $user->can('comvis.orcamento.create'),
            // US-COMVIS-024..030: o que a empresa ligou para quando o combinado muda, e o histórico.
            'mudancas' => app(\Modules\ComunicacaoVisual\Services\MudancasDaFicha::class)->montar($this->biz(), $id,
                $super || $user->can('comvis.orcamento.view') || $user->can('comvis.orcamento.create'), OrcamentoController::podeVerCusto()),
            // Por que cada próxima etapa seria recusada agora: o botão fica travado com o motivo.
            'travas' => $podeAvancar ? $this->travas($this->biz(), $id) : [],
            'podeAnexar' => $super || collect(OsArquivoController::PERMISSOES)->contains(fn (string $p) => $user->can($p)),
            // Máquinas do cadastro da produção: a pessoa escolhe em vez de digitar "plotter1" e "Plotter 1".
            'maquinas' => self::maquinas($this->biz()),
            'podeMudarPedido' => $super || $user->can('comvis.orcamento.create'),
            // Com o faturamento da OS desligado, ou a OS entregue antes de ele ligar, a ficha manda lançar a venda em vez de prometer uma que não vem.
            'viraVenda' => app(\Modules\ComunicacaoVisual\Services\OsViraVenda::class)->prometeVenda($this->biz(), $id),
            // UC-CVOSF-10: da OS entregue à prévia da NFS-e da venda dela (quem emite é a tela do NFSe).
            'podeEmitirNfse' => Route::has('nfse.create') && ($super || $user->can('nfse.emit')),
            // Etapa 2 da tela única (UC-JUNICA-34): a etapa que a Jana preencheu para esta pessoa, à espera
            // do Salvar. Só de quem pode mudar a etapa; se a OS já mudou de etapa, vem marcado `vencido`.
            'rascunho' => $podeAvancar ? $this->rascunho($this->biz(), (int) $user->id, $id, (string) $dados['os']['etapa']) : null,
        ]);
    }

    /**
     * OS em aberto com o prazo prometido antes de hoje (mesma regra do `Os::scopeAtrasadas`).
     * Recebe a query já filtrada pela empresa; o alias da tabela vem em `$t`.
     */
    private function atrasadas(\Illuminate\Database\Query\Builder $q, string $t = 'comvis_os'): \Illuminate\Database\Query\Builder
    {
        return $q->whereNotNull("{$t}.data_prazo")
            ->where("{$t}.data_prazo", '<', Carbon::today()->toDateString())
            ->whereNotIn("{$t}.status_etapa", ['concluida', 'cancelada']);
    }

    /**
     * O rascunho aberto da Jana para esta OS e esta pessoa (UC-JUNICA-34), com `vencido` quando a etapa
     * de antes já não é a de agora: alguém mudou a OS depois que a Jana preencheu.
     *
     * @return array{id: int, campos: list<array<string, mixed>>, motivo: string|null, vencido: bool}|null
     */
    private function rascunho(int $biz, int $userId, int $os, string $etapaAtual): ?array
    {
        $r = app(\App\Services\Jana\RascunhosAoLado::class)->aberto($biz, $userId, 'os_grafica', $os);
        if ($r === null) {
            return null;
        }
        $etapa = collect($r['campos'])->firstWhere('campo', 'etapa');

        return $r + ['vencido' => ($etapa['de'] ?? null) !== $etapaAtual];
    }

    public function avancar(Request $request, int $os): JsonResponse
    {
        $user = auth()->user();
        if (! $user->can('superadmin') && ! $user->can('comvis.os.update_status')) {
            abort(403, 'Sem permissão para mudar a etapa da OS (comvis.os.update_status).');
        }
        $biz = $this->biz();
        $dados = $request->validate(['etapa' => ['required', Rule::in(self::FLUXO)], 'rascunho' => ['nullable', 'integer', 'min:1'], 'mesmo_assim' => ['nullable', 'boolean']], [
            'etapa.required' => 'Diga para qual etapa a OS vai.',
            'etapa.in' => 'Etapa desconhecida.',
        ]);

        $avisar = null;
        $resposta = DB::transaction(function () use ($biz, $os, $dados, &$avisar) {
            $ordem = Os::query()->where('comvis_os.business_id', $biz)->whereKey($os)->lockForUpdate()->first()
                ?? abort(404, 'OS não encontrada.');
            // Antes da regra de etapa: o colega pode ter levado a OS adiante, e a resposta certa é "mudou".
            if (! empty($dados['rascunho']) && ($conflito = $this->conflitoDoRascunho($biz, $ordem, (int) $dados['rascunho'], $dados['etapa'])) !== null) {
                return $conflito;
            }
            $permitidas = self::proximas((string) $ordem->status_etapa);
            if (! in_array($dados['etapa'], $permitidas, true)) {
                $msg = $permitidas === []
                    ? "A ".NumeroDaOs::com($ordem->numero)." está {$this->rotulo($ordem->status_etapa)} e não muda mais de etapa."
                    : "A ".NumeroDaOs::com($ordem->numero)." está em {$this->rotulo($ordem->status_etapa)}: o próximo passo é "
                        .implode(' ou ', array_map(fn ($e) => $this->rotulo($e), $permitidas)).'.';

                return response()->json(['message' => $msg], 422);
            }

            if ($dados['etapa'] === 'producao') { // chegou o que faltava enquanto a função estava desligada: ela volta a andar aqui
                $ordem = app(\Modules\ComunicacaoVisual\Services\LiberacaoDaOs::class)->acompanhar($biz, $os, (int) auth()->id());
                app(\Modules\ComunicacaoVisual\Services\ReservaDeMaterialDaOs::class)->acertar($biz, $os); // a OS de antes da função entra na fila
            }
            if (($trava = $this->oQueSegura($biz, $ordem, $dados['etapa'])) !== null) {
                return response()->json(['message' => $trava], 422);
            }

            // UC-CVFIC-04 e 05: não barra, pergunta. A escolha de seguir fica no histórico da OS.
            $avisos = app(\Modules\ComunicacaoVisual\Services\AvisosAntesDeSeguir::class)->para($biz, $ordem, $dados['etapa'], $this->veValor());
            if ($avisos !== [] && ! ($dados['mesmo_assim'] ?? false)) {
                return response()->json(['message' => implode(' ', $avisos).' '.($dados['etapa'] === 'concluida' ? 'Entregar' : 'Seguir').' assim mesmo?', 'confirmar' => true], 422);
            }

            $ordem->status_etapa = $dados['etapa'];
            if ($dados['etapa'] === 'entrega' && $ordem->pronta_em === null) {
                $ordem->pronta_em = now();
                $avisar = (int) $ordem->id;
            }
            if ($dados['etapa'] === 'concluida') {
                $ordem->data_conclusao = Carbon::today()->toDateString();
            }
            if ($avisos !== []) {
                app(\Modules\ComunicacaoVisual\Services\AvisosAntesDeSeguir::class)->anotar($biz, $ordem, $dados['etapa'], (int) auth()->id());
            }
            $ordem->save();
            if ($dados['etapa'] === 'concluida') { // US-COMVIS-069: o prazo de cada parte vale o do dia da entrega
                app(\Modules\ComunicacaoVisual\Services\GarantiaPorParte::class)->fixar($biz, (int) $ordem->id);
            }
            // Salvou o rascunho que a Jana preencheu (UC-JUNICA-34): fecha só o desta pessoa, desta OS.
            if (! empty($dados['rascunho'])) {
                app(\App\Services\Jana\RascunhosAoLado::class)->fechar($biz, (int) auth()->id(), (int) $dados['rascunho'], 'salvo', 'os_grafica', (int) $ordem->id);
            }

            return response()->json(['os' => $this->formato($ordem->refresh())]);
        });
        // Depois do commit, uma vez só: o aviso ao cliente (US-COMVIS-031) nunca sai de uma etapa que não gravou.
        // A etapa já está gravada: falha no aviso vira log, nunca erro para quem avançou a OS (como na instalação concluída).
        if ($avisar !== null && app(\Modules\ComunicacaoVisual\Services\RecursosDaGrafica::class)->ligado($biz, 'aviso_pronto')) {
            try {
                \Modules\ComunicacaoVisual\Events\OsPronta::dispatch($biz, $avisar);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('[comvis.os_pronta] aviso ao cliente não saiu', ['business_id' => $biz, 'os_id' => $avisar, 'erro' => $e::class]);
            }
        }

        return $resposta;
    }

    /** @return list<array{id: int, nome: string}> */
    private static function maquinas(int $biz): array
    {
        return app()->bound(\App\Contracts\Producao\ParadaDeMaquina::class) ? app(\App\Contracts\Producao\ParadaDeMaquina::class)->maquinas($biz) : [];
    }

    /** Valor é de quem vê orçamento (UC-CVMUD-15). */
    private function veValor(): bool
    {
        $user = auth()->user();

        return $user->can('superadmin') || $user->can('comvis.orcamento.view') || $user->can('comvis.orcamento.create');
    }

    /** @return array<string, string> etapa que seria recusada agora => motivo */
    private function travas(int $biz, int $id): array
    {
        $os = Os::query()->where('comvis_os.business_id', $biz)->whereKey($id)->firstOrFail();

        return array_filter(collect(self::proximas((string) $os->status_etapa))->mapWithKeys(fn (string $e) => [$e => $this->oQueSegura($biz, $os, $e)])->all());
    }

    /**
     * Por que a OS não pode ir para `$etapa` agora; null = pode. Arte e sinal (US-COMVIS-082), material guardado para outra OS (085), parada pelo cliente
     * (UC-CVDIA-09), impressão em andamento (UC-CVBXA-09), instalação sem comprovante (UC-CVJOR-05), serviço no terceiro (US-COMVIS-027), peça do
     * cliente (037) e entrega em partes (028). Trava que é de uma função só vale com a função ligada na empresa: desligada, a OS não fica presa.
     */
    private function oQueSegura(int $biz, Os $ordem, string $etapa): ?string
    {
        $os = (int) $ordem->id;
        if ($etapa === 'producao' && ($segura = app(\Modules\ComunicacaoVisual\Services\LiberacaoDaOs::class)->oQueSegura($biz, $ordem)) !== null) {
            return $segura;
        }
        if ($etapa === 'producao' && ($segura = app(\Modules\ComunicacaoVisual\Services\ReservaDeMaterialDaOs::class)->segura($biz, $os)) !== null) {
            return $segura;
        }
        if ($ordem->parada_desde !== null && app(\Modules\ComunicacaoVisual\Services\RecursosDaGrafica::class)->ligado($biz, 'espera_cliente')) {
            $motivo = \Modules\ComunicacaoVisual\Services\EsperaDoCliente::MOTIVOS[(string) $ordem->parada_motivo] ?? 'esperando o cliente';

            return 'A '.NumeroDaOs::com($ordem->numero).' está parada: '.mb_strtolower($motivo).'. Toque em "Voltar a produzir" antes de mudar a etapa.';
        }
        if ($etapa === 'concluida' && app(\Modules\ComunicacaoVisual\Services\RecursosDaGrafica::class)->ligado($biz, 'baixa_estoque')) {
            $aberto = DB::table('comvis_apontamentos as a')->leftJoin('users as u', fn ($j) => $j->on('u.id', '=', 'a.operador_id')->where('u.business_id', $biz))
                ->where('a.business_id', $biz)->where('a.os_id', $os)->whereNull('a.finalizado_em')->orderBy('a.id')->first(['a.maquina', 'u.first_name']);
            if ($aberto !== null) { // o material sai pelo que foi medido: entregar antes tiraria o previsto e depois o medido
                $quem = implode(', ', array_filter([$aberto->first_name, $aberto->maquina]));

                return 'A '.NumeroDaOs::com($ordem->numero).' tem impressão em andamento'.($quem === '' ? '' : " ({$quem})").'. Quem começou precisa terminar ou cancelar o trabalho antes de entregar.';
            }
        }
        if ($etapa === 'concluida' && \Modules\ComunicacaoVisual\Entities\Instalacao::query()
            ->where('cv_instalacoes.business_id', $biz)->where('os_id', $os)->whereNotIn('status', ['concluida', 'cancelada'])->exists()) {
            return 'A '.NumeroDaOs::com($ordem->numero).' tem instalação em aberto: conclua a instalação, com as fotos e a assinatura, antes de entregar.';
        }
        if (in_array($etapa, ['instalacao', 'concluida'], true)) { // US-COMVIS-068: aplicar no veículo só com a vistoria assinada
            try {
                app(\Modules\ComunicacaoVisual\Services\Envelopamento::class)->exigirVistoria($biz, $os);
            } catch (\DomainException $e) {
                return $e->getMessage();
            }
        }
        // As três travas abaixo são de uma função cada (UC-CVMUD-24..26). Com a função desligada a rota que daria baixa
        // responde 404, então a pendência que ficou no banco não segura mais nada; o registro fica e volta a valer ao ligar.
        $ligada = fn (string $funcao): bool => app(\Modules\ComunicacaoVisual\Services\RecursosDaGrafica::class)->ligado($biz, $funcao);
        if (in_array($etapa, ['entrega', 'instalacao', 'concluida'], true)
            && ($fora = app(\Modules\ComunicacaoVisual\Services\ServicoDeTerceiro::class)->pendentes($biz, $os)) !== [] && $ligada('terceiros')) {
            return 'Ainda está com o terceiro: '.implode(', ', $fora).'. Registre a volta antes de seguir.';
        }
        if ($etapa === 'concluida' && ($aqui = app(\Modules\ComunicacaoVisual\Services\PecasDoCliente::class)->naGrafica($biz, $os)) !== [] && $ligada('pecas_do_cliente')) {
            return 'O cliente deixou aqui: '.implode(', ', $aqui).'. Registre a devolução antes de entregar.';
        }
        if ($etapa === 'concluida' && ($falta = app(\Modules\ComunicacaoVisual\Services\EntregasDaOs::class)->faltaParaConcluir($biz, $os)) !== [] && $ligada('entregas')) {
            return 'Falta entregar '.implode(', ', $falta).'.';
        }

        return null;
    }

    /**
     * Salvar o rascunho da Jana não sobrescreve a mudança de um colega (UC-JUNICA-37): se a OS já não está na
     * etapa de onde a Jana partiu, nada é gravado e a resposta diz o que mudou. O rascunho fica aberto (a ficha o
     * mostra vencido) para a pessoa descartar e pedir de novo sobre a OS como está agora.
     */
    private function conflitoDoRascunho(int $biz, Os $ordem, int $rascunhoId, string $para): ?JsonResponse
    {
        $r = app(\App\Services\Jana\RascunhosAoLado::class)->abertoPorId($biz, (int) auth()->id(), $rascunhoId, 'os_grafica', (int) $ordem->id);
        if ($r === null) {
            return response()->json(['message' => 'Esse rascunho da Jana não está mais aberto. Nada foi gravado; peça de novo na conversa.'], 409);
        }
        $etapa = collect($r['campos'])->firstWhere('campo', 'etapa');
        $agora = (string) $ordem->status_etapa;
        if (($etapa['para'] ?? null) !== $para) {
            return response()->json(['message' => 'Essa não é a etapa que a Jana preencheu. Nada foi gravado.'], 422);
        }
        if (($etapa['de'] ?? null) === $agora) {
            return null;
        }
        $era = (string) ($etapa['de'] ?? '');

        return response()->json([
            'message' => "A ".NumeroDaOs::com($ordem->numero)." mudou depois que a Jana preencheu: estava em {$this->rotulo($era)} e agora está em "
                ."{$this->rotulo($agora)}. Nada foi gravado. Descarte o rascunho e peça de novo na conversa, sobre a OS como está agora.",
            'mudou' => [[
                'campo' => 'etapa',
                'rotulo' => 'Etapa',
                'era' => $era,
                'agora' => $agora,
                'era_rotulo' => $this->rotulo($era),
                'agora_rotulo' => $this->rotulo($agora),
            ]],
        ], 409);
    }

    /** Etapas para onde a OS pode ir a partir de `$atual` (vazio = fim do caminho). @return list<string> */
    public static function proximas(string $atual): array
    {
        $i = array_search($atual, self::FLUXO, true);
        if ($i === false || $i === count(self::FLUXO) - 1) {
            return [];
        }

        return array_values(array_unique(array_merge([self::FLUXO[$i + 1]], self::ATALHOS[$atual] ?? [])));
    }

    /** @return list<array<string, mixed>> */
    private function lista(int $biz, ?string $etapa, bool $abertas, bool $atrasadas = false, bool $porPrazo = false): array
    {
        $q = DB::table('comvis_os as os')->tap(fn ($q) => NotasDaLoja::limitar($q, 'comvis_os', 'os'))
            ->leftJoin('comvis_orcamentos as orc', fn ($j) => $j->on('orc.id', '=', 'os.orcamento_id')
                ->where('orc.business_id', $biz))
            ->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 'orc.contato_id')
                ->where('c.business_id', $biz))
            ->where('os.business_id', $biz)
            ->whereNull('os.deleted_at')
            ->when($etapa !== null, fn ($q) => $q->where('os.status_etapa', $etapa))
            ->when($abertas, fn ($q) => $q->whereNotIn('os.status_etapa', ['concluida', 'cancelada']));
        if ($atrasadas) {
            $this->atrasadas($q, 'os');
        }
        if ($porPrazo) {
            // Sem prazo vai para o fim; entre as com prazo, a que vence antes vem primeiro.
            $q->orderByRaw('os.data_prazo IS NULL')->orderBy('os.data_prazo');
        }

        // UC-CVMUD-14: na etapa Entrega, quem espera há mais tempo pela retirada vem primeiro (função "entregas").
        $ligado = app(\Modules\ComunicacaoVisual\Services\RecursosDaGrafica::class)->daEmpresa($biz);
        $mostraEspera = $ligado['entregas'];
        if ($mostraEspera && $etapa === 'entrega' && ! $porPrazo) {
            $q->orderByRaw('os.pronta_em IS NULL')->orderBy('os.pronta_em');
        }

        // US-COMVIS-073: a OS da rede diz de qual loja é.
        if ($ligado['rede_de_lojas']) {
            $q->leftJoin('comvis_campanha_lojas as cl', fn ($j) => $j->on('cl.os_id', '=', 'os.id')->where('cl.business_id', $biz))
                ->leftJoin('comvis_locais as lj', fn ($j) => $j->on('lj.id', '=', 'cl.local_id')->where('lj.business_id', $biz));
        }

        $linhas = $q->orderByDesc('os.id')
            ->limit(300)
            ->get([...($ligado['rede_de_lojas'] ? ['lj.nome as loja', 'lj.codigo as loja_codigo'] : []), 'os.id', 'os.numero', 'os.status_etapa', 'os.data_prazo', 'os.data_conclusao', 'os.pronta_em', 'os.prateleira', 'os.parada_desde',
                'os.parada_motivo', 'orc.numero as orcamento', 'c.name as cliente', 'orc.custo_instalacao']);
        $ida = $this->idas($biz, $linhas);
        $falta = $this->faltaParaProduzir($biz, $linhas);
        $repetidas = $linhas->pluck('loja', 'loja_codigo')->countBy(fn ($nome) => mb_strtolower((string) $nome));
        $loja = fn (object $o): ?string => ($o->loja ?? null) === null ? null
            : $o->loja.($o->loja_codigo && ($repetidas[mb_strtolower((string) $o->loja)] ?? 0) > 1 ? " ({$o->loja_codigo})" : '');

        return $linhas->map(fn ($o) => [
                'id' => (int) $o->id,
                'numero' => (string) $o->numero,
                'etapa' => (string) $o->status_etapa,
                'proximas' => self::proximas((string) $o->status_etapa),
                'prazo' => $o->data_prazo ? Carbon::parse($o->data_prazo)->toDateString() : null,
                'concluida_em' => $o->data_conclusao ? Carbon::parse($o->data_conclusao)->toDateString() : null,
                'orcamento' => $o->orcamento,
                'cliente' => implode(' · ', array_filter([$o->cliente, $loja($o)])) ?: null,
                'pronta_ha_dias' => $mostraEspera && $o->status_etapa === 'entrega' && $o->pronta_em !== null
                    ? (int) Carbon::parse($o->pronta_em)->startOfDay()->diffInDays(Carbon::today()) : null,
                'prateleira' => $mostraEspera ? $o->prateleira : null,
                // Só tem data quando alguém parou a OS pela função "espera_cliente" (UC-CVDIA-01).
                'parada_ha_dias' => $o->parada_desde === null ? null : (int) Carbon::parse($o->parada_desde)->diffInDays(Carbon::today()),
                // A etapa seria recusada: a lista diz o motivo e leva à ficha, em vez de oferecer o botão.
                'segura' => $o->parada_desde !== null && ($ligado['espera_cliente'] || ($ligado['liberar_producao'] && $o->status_etapa === 'arte'))
                    ? \Modules\ComunicacaoVisual\Services\EsperaDoCliente::MOTIVOS[(string) $o->parada_motivo] ?? 'Esperando o cliente' : ($falta[(int) $o->id] ?? null),
                'instalacao' => $ida[(int) $o->id] ?? null,
                'vai_instalar' => (float) $o->custo_instalacao > 0,
            ])->values()->all();
    }

    /**
     * O que a instalação de cada OS pede agora: 'agendar' = está em Instalação e ninguém foi marcado; 'aberta' = há ida por
     * concluir, e a entrega seria recusada (UC-CVJOR-05).
     *
     * @param  \Illuminate\Support\Collection<int, \stdClass>  $linhas
     * @return array<int, string>
     */
    private function idas(int $biz, \Illuminate\Support\Collection $linhas): array
    {
        $idas = DB::table('cv_instalacoes')->where('business_id', $biz)->whereIn('os_id', $linhas->pluck('id'))->whereNull('deleted_at')
            ->where('status', '!=', 'cancelada')->get(['os_id', 'status'])->groupBy('os_id');

        return $linhas->mapWithKeys(fn ($o) => [(int) $o->id => match (true) {
            $idas->get($o->id)?->contains(fn ($i) => $i->status !== 'concluida') === true => 'aberta',
            $o->status_etapa === 'instalacao' && ! $idas->has($o->id) => 'agendar',
            default => '',
        }])->filter()->all();
    }

    /**
     * A OS que já estava na Arte quando "Só produzir com arte e sinal" foi ligada não foi parada, mas a produção também a recusa.
     *
     * @param  \Illuminate\Support\Collection<int, \stdClass>  $linhas
     * @return array<int, string>
     */
    private function faltaParaProduzir(int $biz, \Illuminate\Support\Collection $linhas): array
    {
        $liberacao = app(\Modules\ComunicacaoVisual\Services\LiberacaoDaOs::class);
        $naArte = $linhas->filter(fn ($o) => $o->status_etapa === 'arte' && $o->parada_desde === null)->pluck('id');
        if ($naArte->isEmpty() || ! app(\Modules\ComunicacaoVisual\Services\RecursosDaGrafica::class)->ligado($biz, $liberacao::RECURSO)) {
            return [];
        }

        return Os::query()->where('comvis_os.business_id', $biz)->whereKey($naArte)->get()
            ->mapWithKeys(fn (Os $os) => [(int) $os->id => ucfirst(implode(' e ', array_map(
                fn (string $f) => mb_strtolower(\Modules\ComunicacaoVisual\Services\EsperaDoCliente::MOTIVOS[$f]), $liberacao->falta($biz, $os))))])->filter()->all();
    }

    /** @return array<string, mixed> */
    private function formato(Os $o): array
    {
        return [
            'id' => (int) $o->id,
            'numero' => (string) $o->numero,
            'etapa' => (string) $o->status_etapa,
            'proximas' => self::proximas((string) $o->status_etapa),
            'concluida_em' => $o->data_conclusao ? Carbon::parse($o->data_conclusao)->toDateString() : null,
        ];
    }

    /** Nome da etapa para a pessoa ler. */
    public static function rotulo(string $etapa): string
    {
        return [
            'arte' => 'Arte', 'producao' => 'Produção', 'finalizando' => 'Acabamento',
            'entrega' => 'Pronta para entrega', 'instalacao' => 'Instalação',
            'concluida' => 'Entregue', 'cancelada' => 'Cancelada',
        ][$etapa] ?? $etapa;
    }

    /** @return bool se pode avançar */
    private function exigirVer(): bool
    {
        $user = auth()->user();
        $super = $user->can('superadmin');
        $avanca = $super || $user->can('comvis.os.update_status');
        if (! $avanca && ! $user->can('comvis.os.view')) {
            abort(403, 'Sem permissão nas OS da Comunicação Visual (comvis.os.view).');
        }

        return $avanca;
    }

    private function biz(): int
    {
        return (int) (session('user.business_id') ?? session('business.id'));
    }
}
