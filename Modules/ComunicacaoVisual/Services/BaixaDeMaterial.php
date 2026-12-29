<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use App\Services\Estoque\SaidaParaProducao;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\Apontamento;
use Modules\ComunicacaoVisual\Entities\Os;

/**
 * A OS da gráfica tira do estoque o material que usou (US-COMVIS-083), com a função "baixa_estoque" ligada.
 *
 *   ao terminar a impressão   sai o impresso + o perdido, do material da peça
 *   ao entregar a OS          sai o que ninguém apontou, peça por peça, pelo consumo que o orçamento contou
 *
 * Consumo do orçamento = as chapas inteiras cobradas, ou a área com a perda (`OrcamentoCalculator::consumoDaPeca`); o
 * mínimo por peça é só preço. Peça sem apontamento sai por ele inteiro. Peça apontada: o que foi medido é a verdade e
 * não ganha perda por cima; só a parte da área que ficou sem apontar sai, na mesma proporção do consumo:
 *   falta = consumo × (área − produzido) ÷ área, nunca menos que zero
 * O perdido já saiu, mas não é peça pronta: não abate da área que falta fazer. OS entregue já tirou tudo: o apontamento
 * que termina depois fica registrado e não tira mais nada.
 *
 * Retalho marcado na OS: a peça que sai dele não tira material novo, desde que a sobra já tenha saído do estoque na OS
 * de origem (ver `doRetalho`). Sem essa prova, a peça sai como as outras. Na chapa, contam-se as chapas das que restam.
 *
 * Só material ligado a um produto que controla estoque; peça com material do cliente não tira nada. O material já foi
 * gasto quando a baixa acontece, então ela não é barrada por falta de saldo: o que saiu sem compra registrada fica em
 * `quantidade_sem_lote`, sem custo, e a ficha avisa. Custo e lote são os do núcleo (`SaidaParaProducao`).
 *
 * Com "metro_da_bobina" ligada, o material de bobina não sai no apontamento: sai pelo metro real que a pessoa informa
 * (`MetroDaBobina`). Se ninguém informar, a entrega tira o que foi apontado mais o que faltou apontar, como sempre.
 *
 * A venda da OS usa produtos sem estoque (`ProdutosDoFaturamento`), então o material sai uma vez só.
 * Idempotente por `(os_id, material_id, origem)`. Tier 0 (ADR 0093): filtra o `$businessId`.
 */
final class BaixaDeMaterial
{
    public function __construct(private readonly RecursosDaGrafica $recursos, private readonly SaidaParaProducao $saida, private readonly OrcamentoCalculator $calculadora) {}

    public function doApontamento(Apontamento $a, ?int $userId): void
    {
        $biz = (int) $a->business_id;
        $m2 = self::mil($a->m2_produzido) + self::mil($a->m2_refugo);
        if ($m2 <= 0 || ! $this->recursos->ligado($biz, 'baixa_estoque')) {
            return;
        }
        if (DB::table('comvis_os')->where('business_id', $biz)->where('id', $a->os_id)->lockForUpdate()->value('status_etapa') === 'concluida') {
            return; // a entrega já tirou o material desta peça
        }
        $pecas = $this->pecas($biz, (int) $a->os_id);
        // Sem dizer a peça só dá para saber o material quando a OS inteira é de um só; senão fica para a entrega.
        $daPeca = $a->orcamento_item_id === null ? $pecas : $pecas->where('orcamento_item_id', (int) $a->orcamento_item_id);
        if ($daPeca->pluck('material_id')->unique()->count() !== 1 || $daPeca->contains(fn ($p) => $p->product_id === null)) {
            return;
        }
        if ($daPeca->contains(fn ($p) => self::deBobina($p)) && $this->recursos->ligado($biz, MetroDaBobina::FUNCAO)) {
            return; // sai pelo metro real, ou na entrega
        }
        $coberto = array_sum(array_intersect_key($this->doRetalho($biz, (int) $a->os_id, $pecas), $daPeca->keyBy('id')->all()));
        if ($coberto > 0) { // o primeiro m² apontado é o do retalho, que já saiu na OS de origem
            $antes = self::mil(DB::table('comvis_apontamentos')->where('business_id', $biz)->where('os_id', $a->os_id)->where('id', '!=', $a->id)->whereNotNull('finalizado_em')
                ->when($a->orcamento_item_id !== null, fn ($q) => $q->where(fn ($w) => $w->whereNull('orcamento_item_id')->orWhere('orcamento_item_id', (int) $a->orcamento_item_id)))
                ->selectRaw('SUM(COALESCE(m2_produzido, 0) + COALESCE(m2_refugo, 0)) as m2')->value('m2'));
            $m2 = $antes + $m2 - max($antes, $coberto);
        }
        if ($m2 > 0) {
            $this->tirar($biz, (int) $a->os_id, $daPeca->first(), $m2, 'apontamento:'.$a->id, $userId);
        }
    }

    public function daEntrega(Os $os, ?int $userId): void
    {
        $biz = (int) $os->business_id;
        if (! $this->recursos->ligado($biz, 'baixa_estoque')) {
            return;
        }
        $todas = $this->pecas($biz, (int) $os->id);
        foreach ($this->faltaSair($biz, (int) $os->id, $todas) as $material => $falta) {
            $this->tirar($biz, (int) $os->id, $todas->firstWhere('material_id', $material), $falta, 'entrega', $userId);
        }
    }

    /**
     * O que a entrega tira, em milésimos de m², por material com estoque. A ficha mostra este mesmo número antes.
     *
     * @return array<int, int>
     */
    private function faltaSair(int $businessId, int $osId, \Illuminate\Support\Collection $todas): array
    {
        return array_filter(array_map(fn (array $c) => $c['sai'], $this->conta($businessId, $osId, $todas)));
    }

    /**
     * Por material com estoque, em milésimos de m²: `sai` = o que ainda tira do estoque; `area` = peça ainda por fazer, fora
     * a que sai de retalho; `total` = área de todas as peças. `$comEsperando` soma o que foi apontado e espera o metro real.
     *
     * @return array<int, array{sai: int, area: int, total: int}>
     */
    private function conta(int $businessId, int $osId, \Illuminate\Support\Collection $todas, bool $comEsperando = true): array
    {
        $coberto = $this->doRetalho($businessId, $osId, $todas);
        $apontado = $this->apontado($businessId, $osId, $todas);
        $esperando = $comEsperando ? $this->esperandoMetro($businessId, $osId, $todas, $coberto) : [];
        foreach ($esperando as $material => $e) {
            foreach ($e['prontos'] as $item => $m2) {
                $apontado[$material][$item] = ($apontado[$material][$item] ?? 0) + $m2;
            }
        }
        $sai = [];
        foreach ($todas->whereNotNull('product_id')->groupBy('material_id') as $material => $pecas) {
            $aberto = [];
            foreach ($pecas as $p) {
                $doRetalho = $coberto[$p->id] ?? 0;
                $feito = (int) $p->orcamento_item_id === 0 ? 0 : ($apontado[$material][(int) $p->orcamento_item_id] ?? 0);
                if ($doRetalho > 0 && $feito > 0) { // o que se perdeu no próprio retalho não deixa peça pronta
                    $produzido = self::mil(DB::table('comvis_apontamentos')->where('business_id', $businessId)->where('os_id', $osId)->where('orcamento_item_id', $p->orcamento_item_id)->whereNotNull('finalizado_em')->sum('m2_produzido'));
                    $feito = min($feito, max(0, $produzido - $doRetalho));
                }
                $aberto[$p->id] = max(0, self::mil($p->area_m2) - $doRetalho - $feito);
            }
            $solto = $apontado[$material][0] ?? 0;
            $falta = $esperando[$material]['sai'] ?? 0;
            $area = 0;
            foreach ($pecas as $p) {
                $usa = min($solto, $aberto[$p->id]);
                $solto -= $usa;
                $falta += $this->materialNovo($businessId, $p, $coberto[$p->id] ?? 0, $aberto[$p->id] - $usa);
                $area += $aberto[$p->id] - $usa;
            }
            $sai[(int) $material] = ['sai' => $falta, 'area' => $area, 'total' => (int) $pecas->sum(fn ($p) => self::mil($p->area_m2))];
        }

        return $sai;
    }

    /** Material de bobina: tem a largura do rolo no cadastro e não é vendido em chapa. */
    public static function deBobina(\stdClass $peca): bool
    {
        return (float) $peca->largura_bobina_m > 0 && (float) $peca->chapa_largura_m <= 0;
    }

    /**
     * O que já foi impresso e ainda não saiu, porque o material de bobina espera o metro real. Informado o metro, ele vale
     * no lugar destes apontamentos.
     *
     * @param  array<int, int>  $coberto
     * @return array<int, array{sai: int, prontos: array<int, int>}> por material, em milésimos de m²
     */
    private function esperandoMetro(int $businessId, int $osId, \Illuminate\Support\Collection $pecas, array $coberto): array
    {
        if (! $pecas->contains(fn ($p) => $p->product_id !== null && self::deBobina($p)) || ! $this->recursos->ligado($businessId, MetroDaBobina::FUNCAO)) {
            return [];
        }
        $comMetro = MetroDaBobina::valendo($businessId)->where('x.os_id', $osId)->pluck('u.material_id')->map(fn ($m) => (int) $m)->all();
        $jaSairam = DB::table('comvis_consumos')->where('business_id', $businessId)->where('os_id', $osId)->where('origem', 'like', 'apontamento:%')->pluck('origem')->all();
        $soma = [];
        foreach (DB::table('comvis_apontamentos')->where('business_id', $businessId)->where('os_id', $osId)->whereNotNull('finalizado_em')->get(['id', 'orcamento_item_id', 'm2_produzido', 'm2_refugo']) as $a) {
            $item = (int) $a->orcamento_item_id;
            $daPeca = $item === 0 ? $pecas : $pecas->where('orcamento_item_id', $item);
            if (in_array('apontamento:'.$a->id, $jaSairam, true) || $daPeca->pluck('material_id')->unique()->count() !== 1 || $daPeca->contains(fn ($p) => $p->product_id === null || ! self::deBobina($p))) {
                continue;
            }
            $material = (int) $daPeca->first()->material_id;
            if (! in_array($material, $comMetro, true)) {
                $s = $soma[$material][$item] ?? ['bom' => 0, 'perdido' => 0, 'coberto' => array_sum(array_intersect_key($coberto, $daPeca->keyBy('id')->all()))];
                $soma[$material][$item] = ['bom' => $s['bom'] + self::mil($a->m2_produzido), 'perdido' => $s['perdido'] + self::mil($a->m2_refugo)] + $s;
            }
        }

        return array_map(function (array $itens): array {
            $total = 0;
            $prontos = [];
            foreach ($itens as $item => $s) {
                $sai = max(0, $s['bom'] + $s['perdido'] - $s['coberto']);
                $total += $sai;
                $prontos[$item] = $sai - min($sai, $s['perdido']);
            }

            return ['sai' => $total, 'prontos' => $prontos];
        }, $soma);
    }

    /**
     * Os materiais de bobina da OS que saem do estoque, com o que ainda falta fazer. Sem contar o apontado que espera o
     * metro: é o metro que vale.
     *
     * @return array<int, array{nome: string, largura_m: float, sai: int, area: int, total: int}>
     */
    public function bobinas(int $businessId, int $osId): array
    {
        $pecas = $this->pecas($businessId, $osId);
        $r = [];
        foreach ($this->conta($businessId, $osId, $pecas, false) as $material => $c) {
            $p = $pecas->firstWhere('material_id', $material);
            if (self::deBobina($p)) {
                $r[$material] = ['nome' => (string) $p->nome, 'largura_m' => (float) $p->largura_bobina_m] + $c;
            }
        }

        return $r;
    }

    /**
     * Material de bobina que as OS abertas ainda tiram, em milésimos de m², com o que já foi impresso e espera o metro. Com o
     * metro real ligado, a fila da impressão e o saldo andam em horas diferentes, e a sugestão de compra usa este número.
     *
     * @return array<int, int> por material; vazio com a função desligada
     */
    public function bobinaASair(int $businessId): array
    {
        if (! $this->recursos->ligado($businessId, MetroDaBobina::FUNCAO) || ! $this->recursos->ligado($businessId, 'baixa_estoque')) {
            return [];
        }
        $materiais = DB::table('comvis_materiais as m')->join('products as p', fn ($j) => $j->on('p.id', '=', 'm.product_id')->on('p.business_id', '=', 'm.business_id')->where('p.enable_stock', 1))->where('m.business_id', $businessId)
            ->where('m.largura_bobina_m', '>', 0)->where(fn ($q) => $q->whereNull('m.chapa_largura_m')->orWhere('m.chapa_largura_m', '<=', 0))->pluck('m.id')->map(fn ($m) => (int) $m)->all();
        $soma = array_fill_keys($materiais, 0);
        foreach (DB::table('comvis_os as o')->join('comvis_os_itens as i', fn ($j) => $j->on('i.os_id', '=', 'o.id')->on('i.business_id', '=', 'o.business_id'))->where('o.business_id', $businessId)->whereNull('o.deleted_at')
            ->whereNotIn('o.status_etapa', ['concluida', 'cancelada'])->whereIn('i.material_id', $materiais)->distinct()->pluck('o.id') as $os) {
            foreach (array_intersect_key($this->faltaSair($businessId, (int) $os, $this->pecas($businessId, (int) $os)), $soma) as $material => $m2) {
                $soma[$material] += $m2;
            }
        }

        return $soma;
    }

    /** O metro real informado, já em milésimos de m². Quem chama travou a OS e abriu a transação. */
    public function daBobina(int $businessId, int $osId, int $materialId, int $m2, int $usoId, ?int $userId): void
    {
        $peca = $this->pecas($businessId, $osId)->whereNotNull('product_id')->firstWhere('material_id', $materialId);
        if ($peca !== null) {
            $this->tirar($businessId, $osId, $peca, $m2, 'bobina:'.$usoId, $userId);
        }
        DB::table('comvis_consumos')->where('business_id', $businessId)->where('os_id', $osId)->where('origem', 'bobina:'.$usoId)->exists()
            || throw new \DomainException('Este material não tem de onde sair: confira o produto dele e a loja.');
    }

    /** Desfaz o que a bobina tirou: a quantidade volta ao lote e ao saldo. */
    public function devolverDaBobina(int $businessId, int $usoId): void
    {
        foreach (DB::table('comvis_consumos')->where('business_id', $businessId)->where('origem', 'bobina:'.$usoId)->orderBy('os_id')->lockForUpdate()->get(['id', 'transaction_id']) as $c) {
            $this->saida->devolver($businessId, (int) $c->transaction_id);
            DB::table('comvis_consumos')->where('business_id', $businessId)->where('id', $c->id)->delete();
        }
    }

    /**
     * O que a OS ainda vai tirar, com o produto e o local de onde sai: é o que a reserva guarda. Material que a entrega já
     * tirou não volta a ser guardado se a OS for reaberta.
     *
     * @return array<string, array{material: string, product_id: int, variation_id: int, location_id: int, m2: float}> por "local:variação"
     */
    public function aSair(int $businessId, int $osId): array
    {
        $pecas = $this->pecas($businessId, $osId);
        $entregues = DB::table('comvis_consumos')->where('business_id', $businessId)->where('os_id', $osId)->where('origem', 'entrega')->pluck('material_id')->map(fn ($m) => (int) $m)->all();
        $r = [];
        foreach ($this->faltaSair($businessId, $osId, $pecas) as $material => $m2) {
            $p = $pecas->firstWhere('material_id', $material);
            $variacao = $this->variacao((int) $p->product_id);
            $local = $this->local($businessId, $osId, (int) $p->product_id);
            if ($variacao === 0 || $local === null || in_array($material, $entregues, true)) {
                continue;
            }
            $antes = $r["{$local}:{$variacao}"] ?? null; // dois materiais podem apontar para o mesmo produto
            $r["{$local}:{$variacao}"] = ['material' => $antes === null ? (string) $p->nome : $antes['material'].' e '.$p->nome, 'product_id' => (int) $p->product_id,
                'variation_id' => $variacao, 'location_id' => $local, 'm2' => round(($antes['m2'] ?? 0.0) + $m2 / 1000, 3)];
        }

        return $r;
    }

    /**
     * Material que a parte ainda por fazer da peça gasta (`$aberto`), fora a que sai de retalho (`$coberto`). Tudo em
     * milésimos de m². É a conta da entrega e a da sugestão de compra.
     */
    public function materialNovo(int $businessId, \stdClass $peca, int $coberto, int $aberto): int
    {
        $area = self::mil($peca->area_m2);
        $resta = $area - $coberto;
        if ($resta <= 0 || $aberto <= 0) {
            return 0;
        }
        $consumo = self::mil($this->calculadora->consumoDaPeca($businessId, $peca, intdiv(2 * $coberto * (int) $peca->quantidade + $area, 2 * $area)));

        return intdiv(2 * $consumo * min($aberto, $resta) + $resta, 2 * $resta);
    }

    /** @return array<int, int> milésimos de m² que saem de retalho, por peça da OS */
    public function cobertoPorRetalho(int $businessId, int $osId): array
    {
        return $this->doRetalho($businessId, $osId, $this->pecas($businessId, $osId));
    }

    /**
     * O que ficou pronto do que já saiu por apontamento, em milésimos de m², por material e item do orçamento. Na chave 0
     * fica o que não se sabe de que peça é (apontado sem dizer a peça, ou na versão anterior do pedido): abate de qualquer
     * uma do material.
     *
     * @return array<int, array<int, int>>
     */
    private function apontado(int $businessId, int $osId, \Illuminate\Support\Collection $pecas): array
    {
        $total = [];
        foreach ($this->medidos($businessId, $osId) as $c) {
            $item = $pecas->where('material_id', $c['material_id'])->contains('orcamento_item_id', $c['item']) ? $c['item'] : 0;
            $total[$c['material_id']][$item] = ($total[$c['material_id']][$item] ?? 0) + $c['pronto'];
        }

        return $total;
    }

    /**
     * Cada saída por apontamento ou por metro de bobina, separando o que ficou pronto do que se perdeu (milésimos de m²).
     *
     * @return list<array{material_id: int, item: int, pronto: int, perdido: int}>
     */
    private function medidos(int $businessId, int $osId): array
    {
        $apontamentos = DB::table('comvis_apontamentos')->where('business_id', $businessId)->where('os_id', $osId)->get(['id', 'orcamento_item_id', 'm2_refugo'])->keyBy('id');

        $consumos = DB::table('comvis_consumos')->where('business_id', $businessId)->where('os_id', $osId)->where('origem', '!=', 'entrega')->get(['material_id', 'origem', 'quantidade']);
        $bobinas = ! $consumos->contains(fn ($c) => str_starts_with((string) $c->origem, 'bobina:')) ? collect()
            : MetroDaBobina::valendo($businessId)->where('x.os_id', $osId)->get(['u.id', 'x.m2_feito', 'x.m2_perdido'])->keyBy('id');

        return $consumos->map(function ($c) use ($apontamentos, $bobinas) {
                if (str_starts_with((string) $c->origem, 'bobina:')) { // a peça que o metro fez; o resto da largura é sobra, não peça
                    $b = $bobinas->get((int) substr((string) $c->origem, strlen('bobina:')));

                    return ['material_id' => (int) $c->material_id, 'item' => 0, 'pronto' => self::mil($b?->m2_feito), 'perdido' => self::mil($b?->m2_perdido)];
                }
                $a = $apontamentos->get((int) substr((string) $c->origem, strlen('apontamento:')));
                $saiu = self::mil($c->quantidade);
                $perdido = min($saiu, self::mil($a?->m2_refugo));

                return ['material_id' => (int) $c->material_id, 'item' => (int) $a?->orcamento_item_id, 'pronto' => $saiu - $perdido, 'perdido' => $perdido];
            })->values()->all();
    }

    /**
     * Área das peças que saem de retalho de outra OS, em milésimos de m², por peça da OS. Só vale o retalho cuja sobra já
     * saiu do estoque lá: o que a OS de origem tirou além das peças dela e do que perdeu (ou do que ela apontou). O que
     * outros retalhos da mesma origem já usaram não conta de novo.
     *
     * @return array<int, int>
     */
    private function doRetalho(int $businessId, int $osId, \Illuminate\Support\Collection $pecas): array
    {
        $retalhos = fn () => DB::table('comvis_retalhos')->where('business_id', $businessId)->whereNotNull('os_uso_id');
        $unidades = [];
        foreach ($retalhos()->where('os_uso_id', $osId)->where('os_origem_id', '!=', $osId)->distinct()->get(['os_origem_id', 'material_id']) as $de) {
            $consumos = fn () => DB::table('comvis_consumos')->where('business_id', $businessId)->where('os_id', $de->os_origem_id)->where('material_id', $de->material_id);
            $daOrigem = $this->pecas($businessId, (int) $de->os_origem_id)->where('material_id', $de->material_id)->sum(fn ($p) => self::mil($p->area_m2));
            $medidos = collect($this->medidos($businessId, (int) $de->os_origem_id))->where('material_id', (int) $de->material_id);
            $sobra = self::mil($consumos()->sum('quantidade')) - max($daOrigem, $medidos->sum('pronto')) - $medidos->sum('perdido');
            foreach ($retalhos()->where('os_origem_id', $de->os_origem_id)->where('material_id', $de->material_id)->orderBy('baixado_em')->orderBy('id')->get(['os_uso_id', 'largura_m', 'altura_m']) as $r) {
                $m2 = self::mil((float) $r->largura_m * (float) $r->altura_m);
                if ($m2 > $sobra) {
                    continue;
                }
                $sobra -= $m2;
                foreach ((int) $r->os_uso_id === $osId ? $pecas->where('material_id', $de->material_id) : [] as $p) {
                    $cabem = (float) $p->largura_m > 0 && (float) $p->altura_m > 0 ? RegrasDePreco::cabem((float) $p->largura_m, (float) $p->altura_m, (float) $r->largura_m, (float) $r->altura_m) : 0;
                    $n = min($cabem, (int) $p->quantidade - ($unidades[$p->id] ?? 0));
                    if ($n > 0) { // um retalho serve a uma peça do pedido, quantas unidades couberem
                        $unidades[$p->id] = ($unidades[$p->id] ?? 0) + $n;
                        break;
                    }
                }
            }
        }

        return $pecas->whereIn('id', array_keys($unidades))->mapWithKeys(fn ($p) => [(int) $p->id => intdiv(self::mil($p->area_m2) * $unidades[$p->id], (int) $p->quantidade)])->all();
    }

    /**
     * O que já saiu do estoque para a OS, por material, o que ainda sai na entrega, por que a peça gasta mais que a área
     * dela, e o que não tem como sair (material sem produto com estoque).
     *
     * @return array{saiu: list<array{material: string, m2: float, sem_compra: float, custo: float|null}>, vai_sair: list<array{material: string, m2: float}>, pecas: list<array{id: int, m2: float, motivo: string}>, sem_estoque: list<string>}
     */
    public function daOs(int $businessId, int $osId, bool $veCusto = true): array
    {
        $pecas = $this->pecas($businessId, $osId);
        $encerrada = in_array(DB::table('comvis_os')->where('business_id', $businessId)->where('id', $osId)->value('status_etapa'), ['concluida', 'cancelada'], true);
        $coberto = $this->doRetalho($businessId, $osId, $pecas);

        return [
            'saiu' => DB::table('comvis_consumos as x')->join('comvis_materiais as m', fn ($j) => $j->on('m.id', '=', 'x.material_id')->on('m.business_id', '=', 'x.business_id'))
                ->where('x.business_id', $businessId)->where('x.os_id', $osId)->groupBy('m.id', 'm.nome')->orderBy('m.nome')
                ->selectRaw('m.nome, SUM(x.quantidade) as q, SUM(x.quantidade_sem_lote) as s, SUM(x.custo) as c')->get()
                ->map(fn ($l) => ['material' => (string) $l->nome, 'm2' => (float) $l->q, 'sem_compra' => (float) $l->s, 'custo' => $veCusto ? round((float) $l->c, 2) : null])->all(),
            'vai_sair' => $encerrada ? [] : collect($this->faltaSair($businessId, $osId, $pecas))
                ->map(fn (int $m2, int $material) => ['material' => (string) $pecas->firstWhere('material_id', $material)->nome, 'm2' => (float) ($m2 / 1000)])->sortBy('material')->values()->all(),
            'pecas' => $pecas->whereNotNull('product_id')->map(fn ($p) => $this->previsto($businessId, $p, $coberto[$p->id] ?? 0))->filter()->values()->all(),
            'sem_estoque' => $pecas->whereNull('product_id')->pluck('nome')->unique()->sort()->values()->all(),
        ];
    }

    /** O material previsto da peça e o motivo, quando não é a própria área dela. @return array{id: int, m2: float, motivo: string}|null */
    private function previsto(int $businessId, \stdClass $p, int $coberto): ?array
    {
        $area = self::mil($p->area_m2);
        $resta = $area - $coberto;
        $novo = $this->materialNovo($businessId, $p, $coberto, $resta);
        $motivos = [];
        if ((int) $p->chapas > 0 && $novo > 0) {
            $n = $novo * (int) $p->chapas / self::mil($p->area_cobrada_m2);
            $motivos[] = abs($n - round($n)) > 0.01 ? 'parte das chapas' : ((int) round($n) === 1 ? '1 chapa inteira' : (int) round($n).' chapas inteiras');
        } elseif ($novo > $resta) {
            $motivos[] = 'com '.str_replace('.', ',', (string) round(($novo / $resta - 1) * 100, $resta >= 1000 ? 1 : 0)).'% de perda';
        }
        if ($coberto > 0) {
            $motivos[] = $resta <= 0 ? 'sai de retalho' : 'o resto sai de retalho';
        }

        return $motivos === [] ? null : ['id' => (int) $p->id, 'm2' => (float) ($novo / 1000), 'motivo' => implode(', ', $motivos)];
    }

    /**
     * Custo do que saiu, em centavos. Zero quando o retalho, já pago na OS de origem, cobriu todas as peças e nada mais
     * precisou sair. Null quando a conta teria buraco: nada saiu sem essa prova, saiu sem compra registrada, há material
     * sem estoque na OS ou, na OS `$entregue`, saiu menos do que as peças somam, fora as que saíram de retalho. O piso é a
     * área, e não o consumo com perda ou chapa: a OS entregue antes dessa regra continua com o custo que tinha.
     */
    public function custoEmCentavos(int $businessId, int $osId, bool $entregue): ?int
    {
        $saiu = DB::table('comvis_consumos')->where('business_id', $businessId)->where('os_id', $osId)->groupBy('material_id')
            ->selectRaw('material_id, SUM(quantidade) as q, SUM(quantidade_sem_lote) as s, SUM(custo) as c')->get()->keyBy('material_id');
        $pecas = $this->pecas($businessId, $osId);
        if ($saiu->isEmpty()) {
            return $this->tudoDeRetalho($businessId, $osId, $pecas) ? 0 : null;
        }
        if ($saiu->contains(fn ($l) => (float) $l->s > 0) || $pecas->contains(fn ($p) => $p->product_id === null)) {
            return null;
        }
        $coberto = $entregue ? $this->doRetalho($businessId, $osId, $pecas) : [];
        foreach ($entregue ? $pecas->groupBy('material_id') : [] as $material => $doMaterial) {
            if (self::mil($saiu[$material]->q ?? 0) < $doMaterial->sum(fn ($p) => self::mil($p->area_m2) - ($coberto[$p->id] ?? 0))) {
                return null;
            }
        }

        return (int) round((float) $saiu->sum(fn ($l) => (float) $l->c) * 100);
    }

    /** O retalho cobre a área de todas as peças, e ninguém apontou mais do que ele dá. */
    private function tudoDeRetalho(int $businessId, int $osId, \Illuminate\Support\Collection $pecas): bool
    {
        $coberto = $this->doRetalho($businessId, $osId, $pecas);
        if ($pecas->isEmpty() || $pecas->contains(fn ($p) => $p->product_id === null || ($coberto[$p->id] ?? 0) < self::mil($p->area_m2))) {
            return false;
        }

        return self::mil(DB::table('comvis_apontamentos')->where('business_id', $businessId)->where('os_id', $osId)->whereNotNull('finalizado_em')
            ->selectRaw('SUM(COALESCE(m2_produzido, 0) + COALESCE(m2_refugo, 0)) as m2')->value('m2')) <= array_sum($coberto);
    }

    /** Peças com material da gráfica; `product_id` nulo = o material não está ligado a produto que controla estoque. */
    private function pecas(int $businessId, int $osId): \Illuminate\Support\Collection
    {
        return DB::table('comvis_os_itens as i')->join('comvis_materiais as m', fn ($j) => $j->on('m.id', '=', 'i.material_id')->on('m.business_id', '=', 'i.business_id'))
            ->leftJoin('comvis_orcamento_itens as q', fn ($j) => $j->on('q.id', '=', 'i.orcamento_item_id')->on('q.business_id', '=', 'i.business_id'))
            ->leftJoin('products as p', fn ($j) => $j->on('p.id', '=', 'm.product_id')->on('p.business_id', '=', 'm.business_id')->where('p.enable_stock', 1))
            ->where('i.business_id', $businessId)->where('i.os_id', $osId)->where(fn ($w) => $w->whereNull('q.material_do_cliente')->orWhere('q.material_do_cliente', false))
            ->orderBy('i.id')->get(['i.id', 'i.orcamento_item_id', 'i.area_m2', 'i.largura_m', 'i.altura_m', 'i.quantidade', 'q.area_cobrada_m2', 'q.chapas', 'm.id as material_id', 'm.nome', 'm.largura_bobina_m', 'm.chapa_largura_m', 'p.id as product_id']);
    }

    private function tirar(int $businessId, int $osId, object $peca, int $m2, string $origem, ?int $userId): void
    {
        $variacao = $this->variacao((int) $peca->product_id);
        $local = $this->local($businessId, $osId, (int) $peca->product_id);
        if ($variacao === 0 || $local === null) {
            return;
        }
        $quantidade = sprintf('%d.%03d0', intdiv($m2, 1000), $m2 % 1000);
        $autor = $userId ?? (int) DB::table('business')->where('id', $businessId)->value('owner_id');
        DB::transaction(function () use ($businessId, $osId, $peca, $origem, $variacao, $local, $quantidade, $autor) {
            if (DB::table('comvis_consumos')->where('business_id', $businessId)->where('os_id', $osId)->where('material_id', $peca->material_id)->where('origem', $origem)->lockForUpdate()->exists()) {
                return;
            }
            $numero = (string) DB::table('comvis_os')->where('business_id', $businessId)->where('id', $osId)->value('numero');
            $s = $this->saida->tirar($businessId, $local, (int) $peca->product_id, $variacao, $quantidade, $numero, $autor, now(), null, true);
            DB::table('comvis_consumos')->insert(['business_id' => $businessId, 'os_id' => $osId, 'material_id' => $peca->material_id, 'origem' => $origem, 'product_id' => $peca->product_id, 'variation_id' => $variacao,
                'quantidade' => $quantidade, 'quantidade_sem_lote' => $s['sem_lote'], 'custo' => $s['custo'], 'transaction_id' => $s['transaction_id'], 'user_id' => $autor, 'created_at' => now(), 'updated_at' => now()]);
        });
    }

    private function variacao(int $productId): int
    {
        return (int) DB::table('variations')->where('product_id', $productId)->whereNull('deleted_at')->orderBy('id')->value('id');
    }

    /**
     * A unidade onde a OS é produzida; sem ela, onde o material já está guardado para a OS; sem nada guardado, a loja ativa
     * com mais saldo do material (a primeira, no empate). Com a reserva ligada, o que
     * tem dono não conta; se nada está livre em loja nenhuma, vale a de mais saldo.
     */
    private function local(int $businessId, int $osId, int $productId): ?int
    {
        $daOs = DB::table('comvis_os')->where('business_id', $businessId)->where('id', $osId)->value('producao_location_id');
        $daOs ??= ReservaDeMaterialDaOs::ativas($businessId, $osId)?->where('product_id', $productId)->orderBy('id')->value('location_id');
        $comReserva = $daOs === null && $this->recursos->ligado($businessId, ReservaDeMaterialDaOs::FUNCAO);
        $guardado = DB::table('stock_reservations')->where('business_id', $businessId)->where('product_id', $productId)->where('status', 'active')->groupBy('location_id')->selectRaw('location_id, SUM(qty_reserved) as q');
        $id = $daOs ?? DB::table('business_locations as l')->leftJoin('variation_location_details as v', fn ($j) => $j->on('v.location_id', '=', 'l.id')->where('v.product_id', $productId))
            ->whereNotIn('l.id', app(\App\Services\Suprimentos\LocalForaDaVenda::class)->locais($businessId)) // US-ESTOQUE-020
            ->where('l.business_id', $businessId)->where('l.is_active', 1)->whereNull('l.deleted_at')->groupBy('l.id')
            ->when($comReserva, fn ($q) => $q->leftJoinSub($guardado, 'g', 'g.location_id', '=', 'l.id'))->orderByRaw($comReserva ? 'GREATEST(COALESCE(SUM(v.qty_available), 0) - COALESCE(MAX(g.q), 0), 0) DESC, COALESCE(SUM(v.qty_available), 0) DESC' : 'COALESCE(SUM(v.qty_available), 0) DESC')->orderBy('l.id')->value('l.id');

        return $id === null ? null : (int) $id;
    }

    private static function mil(mixed $v): int
    {
        return (int) round((float) $v * 1000);
    }
}
