<?php

declare(strict_types=1);

namespace Modules\Producao\Services;

use App\Scopes\NotasDaLoja;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\Os;
use Modules\ComunicacaoVisual\Http\Controllers\OrdemController as OrdemDaCv;
use Modules\Producao\Entities\Ordem;

/**
 * Lista geral de Ordens de Serviço: TODAS as OS da empresa numa tabela, para qualquer ramo (decisão [W]
 * 2026-12-21). Só lê; nenhum dado muda de lugar. Uma fonte por adaptador:
 *
 *   oficina     `service_orders`     (Modules/OficinaAuto)
 *   assistencia `repair_job_sheets`  (Modules/Repair)
 *   cv          `comvis_os`          (Modules/ComunicacaoVisual)
 *   producao    `pcp_ordens`         (Modules/Producao, OS por item, ADR 0436)
 *
 * `cv_ordens_producao` fica fora: não tem tela nem rota de ação, e não tem linha em produção (medido 2026-12-21).
 *
 * A etapa nunca é fixa aqui. `passos` são as etapas do processo DO DOCUMENTO, em ordem, e `atual` o índice:
 *  - documento com `current_stage_id` → as etapas do processo FSM dele (`sale_process_stages`), sem a de cancelamento;
 *  - OS por item → as etapas do roteiro em `pcp_programacoes` (nascem das etapas de produção do modelo de fluxo da
 *    empresa); a situação FSM (Na fila, Pausada…) vem em `situacao`;
 *  - sem FSM → o estado da própria fonte (`Os::ETAPAS` na CV, `repair_statuses` da empresa no Repair).
 *
 * Tier 0 (ADR 0093): `business_id` explícito em toda consulta e em todo join.
 */
class OrdensDeServico
{
    public const TIPOS = ['oficina' => 'Oficina', 'assistencia' => 'Assistência técnica', 'cv' => 'Comunicação Visual', 'producao' => 'Produção'];

    private const LIMITE = 300;

    /** Situação da OS da Oficina sem FSM que já não está aberta (`historico` = importada do legado). */
    private const OFICINA_FECHADA = ['concluida', 'entregue', 'cancelada', 'historico'];

    /**
     * @param  array{oficina: bool, assistencia: bool, assistencia_so_minhas: bool, cv: bool, producao: bool, valor: bool}  $pode
     * @return list<array<string, mixed>>
     */
    public function lista(int $biz, array $pode, int $userId, CarbonInterface $hoje): array
    {
        $linhas = array_merge(
            $pode['oficina'] ? $this->daOficina($biz, $pode['valor']) : [],
            $pode['assistencia'] ? $this->doRepair($biz, $pode['valor'], $pode['assistencia_so_minhas'] ? $userId : null) : [],
            $pode['cv'] ? $this->daCv($biz, $pode['valor']) : [],
            $pode['producao'] ? $this->daProducao($biz, $pode['valor']) : [],
        );
        $dia = $hoje->toDateString();
        foreach ($linhas as &$l) {
            $l['atrasada'] = $l['aberta'] && $l['prazo'] !== null && $l['prazo'] < $dia;
        }
        unset($l);
        // Prazo que vence antes em cima; sem prazo no fim; empate pela mais nova.
        usort($linhas, fn ($a, $b) => [$a['prazo'] === null, $a['prazo'], -$a['id']] <=> [$b['prazo'] === null, $b['prazo'], -$b['id']]);

        return $linhas;
    }

    /**
     * Uma OS pelo par origem + id, com as mesmas regras de `lista` (quem vê a fonte, empresa, loja) e sem o limite dela.
     *
     * @param  array{oficina: bool, assistencia: bool, assistencia_so_minhas: bool, cv: bool, producao: bool, valor: bool}  $pode
     * @return array<string, mixed>|null
     */
    public function uma(int $biz, array $pode, int $userId, string $tipo, int $id): ?array
    {
        if (! isset(self::TIPOS[$tipo]) || ! $pode[$tipo]) {
            return null;
        }

        return $this->daFonte($biz, $pode, $userId, $tipo, [$id])[0] ?? null;
    }

    /**
     * Várias OS de uma vez, pelas mesmas regras de `uma`: a lista de tarefas pergunta por todas numa consulta por origem.
     *
     * @param  array{oficina: bool, assistencia: bool, assistencia_so_minhas: bool, cv: bool, producao: bool, valor: bool}  $pode
     * @param  array<string, list<int>>  $porTipo  origem => ids
     * @return list<array<string, mixed>>
     */
    public function varias(int $biz, array $pode, int $userId, array $porTipo): array
    {
        $linhas = [];
        foreach ($porTipo as $tipo => $ids) {
            if (! isset(self::TIPOS[$tipo]) || ! $pode[$tipo]) {
                continue;
            }
            foreach (array_chunk(array_values(array_unique($ids)), self::LIMITE) as $parte) {
                $linhas = array_merge($linhas, $this->daFonte($biz, $pode, $userId, $tipo, $parte));
            }
        }

        return $linhas;
    }

    /**
     * @param  array{oficina: bool, assistencia: bool, assistencia_so_minhas: bool, cv: bool, producao: bool, valor: bool}  $pode
     * @param  list<int>  $ids
     * @return list<array<string, mixed>>
     */
    private function daFonte(int $biz, array $pode, int $userId, string $tipo, array $ids): array
    {
        return match ($tipo) {
            'oficina' => $this->daOficina($biz, $pode['valor'], $ids),
            'assistencia' => $this->doRepair($biz, $pode['valor'], $pode['assistencia_so_minhas'] ? $userId : null, $ids),
            'cv' => $this->daCv($biz, $pode['valor'], $ids),
            'producao' => $this->daProducao($biz, $pode['valor'], $ids),
            default => [],
        };
    }

    /**
     * @param  list<int>|null  $so
     * @return list<array<string, mixed>>
     */
    private function daOficina(int $biz, bool $valor, ?array $so = null): array
    {
        $os = DB::table('service_orders as so')
            ->leftJoin('vehicles as v', fn ($j) => $j->on('v.id', '=', 'so.vehicle_id')->where('v.business_id', $biz))
            ->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', DB::raw('COALESCE(so.contact_id, v.contact_id)'))->where('c.business_id', $biz))
            ->leftJoin('users as u', fn ($j) => $j->on('u.id', '=', 'so.assigned_user_id')->where('u.business_id', $biz))
            ->where('so.business_id', $biz)->whereNull('so.deleted_at')
            ->when(NotasDaLoja::lojas() !== null, fn ($q) => $q->whereNotExists(fn ($f) => $f->from('oficina_os_fichas as da_loja')->whereColumn('da_loja.service_order_id', 'so.id')
                ->where('da_loja.business_id', $biz)->whereNotNull('da_loja.location_id')->whereNotIn('da_loja.location_id', NotasDaLoja::lojas())))
            ->when($so !== null, fn ($q) => $q->whereIn('so.id', $so))
            ->orderByDesc('so.id')->limit(self::LIMITE)
            ->get(['so.id', 'so.status', 'so.current_stage_id', 'so.expected_completion', 'so.assigned_user_id', 'v.plate',
                'c.name as cliente', 'c.mobile', 'u.first_name', 'u.last_name']);
        $etapas = $this->etapasFsm($biz, $os->pluck('current_stage_id'));
        $total = $valor ? DB::table('oficina_service_order_items')->where('business_id', $biz)->whereNull('deleted_at')
            ->whereIn('service_order_id', $os->pluck('id')->all())->groupBy('service_order_id')
            ->selectRaw('service_order_id, SUM(valor_total) as t')->pluck('t', 'service_order_id') : collect();

        return $os->map(function ($o) use ($etapas, $total, $valor) {
            $fsm = $o->current_stage_id !== null ? ($etapas[(int) $o->current_stage_id] ?? null) : null;

            return $this->linha('oficina', (int) $o->id, 'OS '.$o->id, '/oficina-auto/ordens-servico/'.$o->id, $o, $o->plate,
                $fsm ?? ['etapa' => $this->rotuloLivre((string) $o->status), 'passos' => [], 'atual' => null,
                    'aberta' => ! in_array($o->status, self::OFICINA_FECHADA, true), 'cancelada' => $o->status === 'cancelada'],
                $o->assigned_user_id, $o->expected_completion, $valor ? round((float) ($total[$o->id] ?? 0), 2) : null);
        })->all();
    }

    /**
     * @param  list<int>|null  $so
     * @return list<array<string, mixed>>
     */
    private function doRepair(int $biz, bool $valor, ?int $soDoUsuario, ?array $so = null): array
    {
        $js = DB::table('repair_job_sheets as js')
            ->leftJoin('repair_statuses as rs', fn ($j) => $j->on('rs.id', '=', 'js.status_id')->where('rs.business_id', $biz))
            ->leftJoin('repair_device_models as dm', fn ($j) => $j->on('dm.id', '=', 'js.device_model_id')->where('dm.business_id', $biz))
            ->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 'js.contact_id')->where('c.business_id', $biz))
            ->leftJoin('users as u', fn ($j) => $j->on('u.id', '=', 'js.service_staff')->where('u.business_id', $biz))
            ->where('js.business_id', $biz)
            ->when(NotasDaLoja::lojas() !== null, fn ($q) => $q->where(fn ($l) => $l->whereNull('js.location_id')->orWhereIn('js.location_id', NotasDaLoja::lojas())))
            ->when($soDoUsuario !== null, fn ($q) => $q->where('js.service_staff', $soDoUsuario))
            ->when($so !== null, fn ($q) => $q->whereIn('js.id', $so))
            ->orderByDesc('js.id')->limit(self::LIMITE)
            ->get(['js.id', 'js.job_sheet_no', 'js.current_stage_id', 'js.status_id', 'js.service_staff', 'js.delivery_date',
                'js.estimated_cost', 'js.serial_no', 'dm.name as modelo', 'rs.name as status', 'rs.is_completed_status',
                'c.name as cliente', 'c.mobile', 'u.first_name', 'u.last_name']);
        $etapas = $this->etapasFsm($biz, $js->pluck('current_stage_id'));
        $status = DB::table('repair_statuses')->where('business_id', $biz)->orderBy('sort_order')->orderBy('id')->get(['id', 'name']);

        return $js->map(function ($o) use ($etapas, $status, $valor) {
            $fsm = $o->current_stage_id !== null ? ($etapas[(int) $o->current_stage_id] ?? null) : null;
            $idx = $status->search(fn ($s) => (int) $s->id === (int) $o->status_id);

            return $this->linha('assistencia', (int) $o->id, (string) $o->job_sheet_no, '/repair/job-sheet/'.$o->id, $o,
                trim(($o->modelo ?? '').' '.($o->serial_no ?? '')) ?: null,
                $fsm ?? ['etapa' => $o->status, 'passos' => $status->pluck('name')->all(), 'atual' => $idx === false ? null : $idx,
                    'aberta' => ! (bool) $o->is_completed_status, 'cancelada' => false],
                $o->service_staff, $o->delivery_date, $valor && $o->estimated_cost !== null ? round((float) $o->estimated_cost, 2) : null);
        })->all();
    }

    /**
     * @param  list<int>|null  $so
     * @return list<array<string, mixed>>
     */
    private function daCv(int $biz, bool $valor, ?array $so = null): array
    {
        $os = DB::table('comvis_os as os')->tap(fn ($q) => NotasDaLoja::limitar($q, 'comvis_os', 'os'))
            ->leftJoin('comvis_orcamentos as orc', fn ($j) => $j->on('orc.id', '=', 'os.orcamento_id')->where('orc.business_id', $biz))
            ->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 'orc.contato_id')->where('c.business_id', $biz))
            ->leftJoin('users as u', fn ($j) => $j->on('u.id', '=', 'os.responsavel_producao_id')->where('u.business_id', $biz))
            ->where('os.business_id', $biz)->whereNull('os.deleted_at')
            ->when($so !== null, fn ($q) => $q->whereIn('os.id', $so))
            ->orderByDesc('os.id')->limit(self::LIMITE)
            ->get(['os.id', 'os.numero', 'os.orcamento_id', 'os.status_etapa', 'os.data_prazo', 'os.valor_total',
                'os.responsavel_producao_id', 'c.name as cliente', 'c.mobile', 'u.first_name', 'u.last_name']);
        $itens = DB::table('comvis_orcamento_itens')->where('business_id', $biz)
            ->whereIn('orcamento_id', $os->pluck('orcamento_id')->filter()->unique()->all())
            ->orderBy('ordem')->orderBy('id')->get(['orcamento_id', 'descricao'])->groupBy('orcamento_id');
        $fluxo = array_values(array_diff(Os::ETAPAS, ['cancelada']));

        return $os->map(function ($o) use ($itens, $fluxo, $valor) {
            $e = (string) $o->status_etapa;
            $idx = array_search($e, $fluxo, true);

            return $this->linha('cv', (int) $o->id, (string) $o->numero, '/comunicacao-visual/ordens/'.$o->id, $o,
                $o->orcamento_id !== null ? (($itens[$o->orcamento_id] ?? collect())->pluck('descricao')->filter()->take(2)->implode(' + ') ?: null) : null,
                ['etapa' => OrdemDaCv::rotulo($e), 'passos' => array_map([OrdemDaCv::class, 'rotulo'], $fluxo),
                    'atual' => $idx === false ? null : $idx, 'aberta' => ! in_array($e, ['concluida', 'cancelada'], true), 'cancelada' => $e === 'cancelada'],
                $o->responsavel_producao_id, $o->data_prazo, $valor ? round((float) $o->valor_total, 2) : null);
        })->all();
    }

    /**
     * @param  list<int>|null  $so
     * @return list<array<string, mixed>>
     */
    private function daProducao(int $biz, bool $valor, ?array $so = null): array
    {
        $os = DB::table('pcp_ordens as po')->tap(fn ($q) => NotasDaLoja::limitar($q, 'pcp_ordens', 'po'))
            ->leftJoin('products as p', fn ($j) => $j->on('p.id', '=', 'po.product_id')->where('p.business_id', $biz))
            ->leftJoin('transactions as t', fn ($j) => $j->on('t.id', '=', 'po.transaction_id')->where('t.business_id', $biz))
            ->leftJoin('transaction_sell_lines as tsl', fn ($j) => $j->on('tsl.id', '=', 'po.transaction_sell_line_id')->on('tsl.transaction_id', '=', 't.id'))
            ->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 't.contact_id')->where('c.business_id', $biz))
            ->leftJoin('users as u', fn ($j) => $j->on('u.id', '=', 'po.funcionario_id')->where('u.business_id', $biz))
            ->where('po.business_id', $biz)
            ->when($so !== null, fn ($q) => $q->whereIn('po.id', $so))
            ->orderByDesc('po.id')->limit(self::LIMITE)
            ->get(['po.id', 'po.current_stage_id', 'po.prazo_prometido', 'po.funcionario_id', 'p.name as produto',
                'tsl.unit_price_inc_tax', 'tsl.quantity as qtd_venda', 'c.name as cliente', 'c.mobile', 'u.first_name', 'u.last_name']);
        $situacao = $this->etapasFsm($biz, $os->pluck('current_stage_id'));
        $roteiro = DB::table('pcp_programacoes')->where('business_id', $biz)->where('os_tipo', Ordem::OS_TIPO)
            ->whereIn('os_id', $os->pluck('id')->all())->where('status', '!=', 'cancelada')
            ->orderBy('inicio_previsto')->orderBy('id')->get(['os_id', 'nome', 'status'])->groupBy('os_id');

        return $os->map(function ($o) use ($situacao, $roteiro, $valor) {
            $fsm = $o->current_stage_id !== null ? ($situacao[(int) $o->current_stage_id] ?? null) : null;
            $etapas = ($roteiro[$o->id] ?? collect())->values();
            $idx = $etapas->search(fn ($e) => $e->status === 'iniciada');
            $idx = $idx === false ? $etapas->search(fn ($e) => $e->status === 'pendente') : $idx;
            $linha = $this->linha('producao', (int) $o->id, 'OP '.$o->id, '/producao/ordens/'.$o->id, $o, $o->produto, [
                'etapa' => $idx !== false ? (string) $etapas[$idx]->nome : ($fsm['etapa'] ?? 'Aguardando liberação'),
                'passos' => $etapas->pluck('nome')->all(), 'atual' => $idx === false ? null : $idx,
                'aberta' => $fsm['aberta'] ?? true, 'cancelada' => $fsm['cancelada'] ?? false,
            ], $o->funcionario_id, $o->prazo_prometido, $valor && $o->unit_price_inc_tax !== null
                ? round((float) $o->unit_price_inc_tax * (float) $o->qtd_venda, 2) : null);
            $linha['situacao'] = $fsm['etapa'] ?? null;

            return $linha;
        })->all();
    }

    /**
     * Etapa FSM de cada `current_stage_id`, com as etapas do processo dela em ordem. Só processos desta empresa.
     *
     * @return array<int, array{etapa: string, passos: list<string>, atual: ?int, aberta: bool, cancelada: bool}>
     */
    private function etapasFsm(int $biz, Collection $stageIds): array
    {
        $ids = $stageIds->filter()->map(fn ($i) => (int) $i)->unique()->values()->all();
        if ($ids === []) {
            return [];
        }
        $atuais = DB::table('sale_process_stages as st')
            ->join('sale_processes as sp', fn ($j) => $j->on('sp.id', '=', 'st.process_id')->where('sp.business_id', $biz))
            ->whereIn('st.id', $ids)->get(['st.id', 'st.process_id', 'st.name', 'st.is_terminal', 'st.is_cancelled']);
        $trilhas = DB::table('sale_process_stages')->whereIn('process_id', $atuais->pluck('process_id')->unique()->all())
            ->where('is_cancelled', false)->orderBy('sort_order')->orderBy('id')->get(['id', 'process_id', 'name'])->groupBy('process_id');

        return $atuais->mapWithKeys(function ($s) use ($trilhas) {
            $trilha = ($trilhas[$s->process_id] ?? collect())->values();
            $idx = $trilha->search(fn ($t) => (int) $t->id === (int) $s->id);

            return [(int) $s->id => ['etapa' => (string) $s->name, 'passos' => $trilha->pluck('name')->all(),
                'atual' => $idx === false ? null : $idx, 'aberta' => ! (bool) $s->is_terminal, 'cancelada' => (bool) $s->is_cancelled]];
        })->all();
    }

    /** @param array{etapa: ?string, passos: list<string>, atual: ?int, aberta: bool, cancelada: bool} $etapa */
    private function linha(string $tipo, int $id, string $numero, string $href, object $o, ?string $descricao, array $etapa,
        $responsavelId, $prazo, ?float $valor): array
    {
        $nome = trim(($o->first_name ?? '').' '.($o->last_name ?? ''));

        return ['tipo' => $tipo, 'id' => $id, 'numero' => $numero, 'href' => $href,
            'cliente' => $o->cliente, 'contato' => $o->mobile, 'descricao' => $descricao,
            'etapa' => $etapa['etapa'], 'passos' => $etapa['passos'], 'atual' => $etapa['atual'], 'situacao' => null,
            'aberta' => $etapa['aberta'], 'cancelada' => $etapa['cancelada'],
            'responsavel_id' => $responsavelId !== null ? (int) $responsavelId : null, 'responsavel' => $nome !== '' ? $nome : null,
            'prazo' => $prazo !== null ? substr((string) $prazo, 0, 10) : null, 'valor' => $valor];
    }

    private function rotuloLivre(string $status): string
    {
        return ucfirst(str_replace('_', ' ', $status));
    }
}
