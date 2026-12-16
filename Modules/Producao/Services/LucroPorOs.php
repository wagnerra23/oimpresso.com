<?php

declare(strict_types=1);

namespace Modules\Producao\Services;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Producao\Entities\Ordem;

/**
 * Relatório Lucro por OS (US-REL-003 · SDD-relatorios-grafica-v1.0 §2.3) — só LEITURA de VALOR.
 *
 * Não faz conta de custo própria (regra "uma conta, um lugar"):
 *   receita e custo total ........... PrevistoRealizadoDaOrdem (o mesmo número da Ficha da OS)
 *   material, máquina e pessoa ...... CustoRealService::daOs()
 *   instalação ...................... CustoRealService::instalacaoDaOs() (D4: horas em posto do setor
 *                                      "Instalação"), tirada de máquina e de pessoa
 *   garantia ........................ soma do custo das OS de retrabalho em GARANTIA abertas pela devolução
 *                                      para a linha da venda desta OS (G-6, devolução onda 5). O custo de
 *                                      cada uma é o da Ficha dela (PrevistoRealizadoDaOrdem: concluída =
 *                                      congelado; senão o de hoje pelo CustoRealService)
 *   abatido ......................... abatimento da devolução nessa linha, sem imposto, pela mesma conta da
 *                                      comissão (App\Domain\Devolucao\Services\AbatimentoNaComissao)
 *   lucro ........................... receita − custo − garantia − abatido, em décimos de milésimo inteiros
 *   margem .......................... lucro ÷ receita; `margem_sem_garantia_pct` guarda a margem antiga
 *                                      (receita − custo), para comparar
 *
 * A OS de retrabalho em garantia NÃO vira linha própria: o custo dela já está na OS original. Exceção: se a
 * linha da venda não tem OS original viva, a de retrabalho continua aparecendo, para o custo não sumir. A
 * de retrabalho cobrável segue como linha própria (vira venda nova).
 *
 * Total do período (cartões do topo): a soma das mesmas linhas para todas as OS do filtro, não só da página.
 *
 * OS concluída: o custo total é o CONGELADO (`pcp_ordens.custo_real`); as colunas são recalculadas
 * hoje. Se a soma delas não bater com o congelado, a linha sai com `confere = false`, em vez de
 * esconder a diferença. OS cancelada não entra. Sem float. Tier 0: `$businessId` em toda consulta.
 */
final class LucroPorOs
{
    public const POR_PAGINA = 25;

    /** Quantas OS o total do período busca de cada vez (garantia e abatimento vão numa consulta por lote). */
    private const LOTE = 200;

    private ?bool $temRetrabalho = null;

    private ?bool $temDevolucao = null;

    public function __construct(
        private readonly PrevistoRealizadoDaOrdem $comparativo,
        private readonly CustoRealService $custo,
    ) {}

    /**
     * @param  array{location_id?: string, contact_id?: string, stage_id?: string, start_date?: string, end_date?: string}  $filtros
     * @param  array<int>|'all'  $locaisPermitidos
     */
    public function pagina(int $businessId, array $filtros, array|string $locaisPermitidos, int $pagina = 1): LengthAwarePaginator
    {
        $paginador = $this->consulta($businessId, $filtros, $locaisPermitidos)
            ->orderByDesc('t.transaction_date')->orderByDesc('o.id')
            ->select(self::COLUNAS)
            ->paginate(self::POR_PAGINA, ['*'], 'page', $pagina);

        $extras = $this->garantiaEAbatido($businessId, $paginador->items());

        return $paginador->through(fn (\stdClass $r): array => $this->linha($businessId, $r, $extras));
    }

    /**
     * Totais do período (os cartões do topo): soma das MESMAS linhas da página, para todas as OS do filtro.
     * Margem média = lucro ÷ receita (ponderada pela receita, não a média das margens). Sem receita, null.
     *
     * @param  array{location_id?: string, contact_id?: string, stage_id?: string, start_date?: string, end_date?: string}  $filtros
     * @param  array<int>|'all'  $locaisPermitidos
     * @return array{os: int, receita: string, custo: string, garantia: string, abatido: string, lucro: string, margem_pct: string|null}
     */
    public function totalDoPeriodo(int $businessId, array $filtros, array|string $locaisPermitidos): array
    {
        $os = 0;
        $receita = 0;
        $custo = 0;
        $garantia = 0;
        $abatido = 0;
        $lotes = $this->consulta($businessId, $filtros, $locaisPermitidos)->orderBy('o.id')->select(self::COLUNAS)->cursor()->chunk(self::LOTE);
        foreach ($lotes as $lote) {
            $linhas = $lote->all();
            $extras = $this->garantiaEAbatido($businessId, $linhas);
            foreach ($linhas as $r) {
                $l = $this->linha($businessId, $r, $extras);
                $os++;
                $receita += self::dm($l['receita']);
                $custo += self::dm($l['custo']);
                $garantia += self::dm($l['garantia']);
                $abatido += self::dm($l['abatido']);
            }
        }
        $lucro = $receita - $custo - $garantia - $abatido;

        return [
            'os' => $os,
            'receita' => self::texto($receita),
            'custo' => self::texto($custo),
            'garantia' => self::texto($garantia),
            'abatido' => self::texto($abatido),
            'lucro' => self::texto($lucro),
            'margem_pct' => $receita === 0 ? null : self::percentual($lucro, $receita),
        ];
    }

    /** $parte ÷ $todo × 100 com 2 casas, arredondado meio para longe do zero, em inteiros. */
    private static function percentual(int $parte, int $todo): string
    {
        $centesimos = intdiv(abs($parte) * 20000 + abs($todo), 2 * abs($todo));
        $neg = ($parte < 0) !== ($todo < 0) && $centesimos > 0;

        return ($neg ? '-' : '').sprintf('%d.%02d', intdiv($centesimos, 100), $centesimos % 100);
    }

    private const COLUNAS = ['o.id', 'o.transaction_sell_line_id', 't.invoice_no', 't.transaction_date', 'o.pronta_em', 's.name as etapa', 'c.name as cliente'];

    /**
     * @param  array{location_id?: string, contact_id?: string, stage_id?: string, start_date?: string, end_date?: string}  $filtros
     * @param  array<int>|'all'  $locaisPermitidos
     */
    private function consulta(int $businessId, array $filtros, array|string $locaisPermitidos): \Illuminate\Database\Query\Builder
    {
        $q = DB::table('pcp_ordens as o')
            ->join('transactions as t', function ($j) use ($businessId) {
                $j->on('t.id', '=', 'o.transaction_id')->where('t.business_id', '=', $businessId);
            })
            ->leftJoin('contacts as c', function ($j) use ($businessId) {
                $j->on('c.id', '=', 't.contact_id')->where('c.business_id', '=', $businessId);
            })
            ->leftJoin('sale_process_stages as s', 's.id', '=', 'o.current_stage_id')
            ->where('o.business_id', $businessId)
            ->where(fn ($w) => $w->whereNull('s.key')->orWhere('s.key', '!=', 'cancelada'));

        // OS de retrabalho em garantia: o custo entra na OS original (coluna Garantia), então ela sai da
        // lista. Só fica se a linha da venda não tem OS original viva nesta empresa (o custo não some).
        if ($this->temRetrabalho()) {
            $q->where(fn ($w) => $w->whereNull('o.retrabalho_tipo')
                ->orWhere('o.retrabalho_tipo', '!=', Ordem::RETRABALHO_GARANTIA)
                ->orWhereNotExists(fn ($e) => $e->selectRaw('1')->from('pcp_ordens as orig')
                    ->leftJoin('sale_process_stages as oe', 'oe.id', '=', 'orig.current_stage_id')
                    ->where('orig.business_id', $businessId)
                    ->whereColumn('orig.transaction_sell_line_id', 'o.retrabalho_de_linha_id')
                    ->where(fn ($v) => $v->whereNull('oe.key')->orWhere('oe.key', '!=', 'cancelada'))));
        }

        if ($locaisPermitidos !== 'all') {
            $q->whereIn('t.location_id', $locaisPermitidos);
        }
        if (! empty($filtros['location_id'])) {
            $q->where('t.location_id', (int) $filtros['location_id']);
        }
        if (! empty($filtros['contact_id'])) {
            $q->where('t.contact_id', (int) $filtros['contact_id']);
        }
        if (! empty($filtros['stage_id'])) {
            $q->where('o.current_stage_id', (int) $filtros['stage_id']);
        }
        if (! empty($filtros['start_date']) && ! empty($filtros['end_date'])) {
            $q->whereBetween(DB::raw('DATE(t.transaction_date)'), [$filtros['start_date'], $filtros['end_date']]);
        }

        return $q;
    }

    /**
     * Garantia e abatimento de um lote de OS, por linha da venda (uma consulta de cada para o lote todo),
     * em décimos de milésimo inteiros.
     *
     * Garantia: OS de retrabalho em garantia desta empresa, não canceladas, que refazem a linha; o custo
     * de cada uma vem do PrevistoRealizadoDaOrdem (o mesmo da Ficha da OS dela).
     * Abatido: AbatimentoNaComissao::porLinha() (ocorrência efetivada, não cancelada, sem imposto),
     * arredondado uma vez a 4 casas. Sem a tabela da devolução (ou sem o domínio), 0.
     *
     * @param  array<int, \stdClass>  $linhas
     * @return array{garantia: array<int, int>, abatido: array<int, int>}
     */
    private function garantiaEAbatido(int $businessId, array $linhas): array
    {
        /** @var array{garantia: array<int, int>, abatido: array<int, int>} $out */
        $out = ['garantia' => [], 'abatido' => []];
        $ids = [];
        foreach ($linhas as $r) {
            if ($r->transaction_sell_line_id !== null) {
                $ids[(int) $r->transaction_sell_line_id] = true;
            }
        }
        $ids = array_keys($ids);
        if ($ids === []) {
            return $out;
        }

        if ($this->temRetrabalho()) {
            $refeitas = DB::table('pcp_ordens as g')
                ->leftJoin('sale_process_stages as gs', 'gs.id', '=', 'g.current_stage_id')
                ->where('g.business_id', $businessId)
                ->where('g.origem', Ordem::ORIGEM_RETRABALHO)
                ->where('g.retrabalho_tipo', Ordem::RETRABALHO_GARANTIA)
                ->whereIn('g.retrabalho_de_linha_id', $ids)
                ->where(fn ($w) => $w->whereNull('gs.key')->orWhere('gs.key', '!=', 'cancelada'))
                ->orderBy('g.id')
                ->get(['g.id', 'g.retrabalho_de_linha_id']);
            foreach ($refeitas as $g) {
                $ficha = $this->comparativo->daOrdem($businessId, (int) $g->id);
                $linha = (int) $g->retrabalho_de_linha_id;
                $out['garantia'][$linha] = ($out['garantia'][$linha] ?? 0) + self::dm((string) ($ficha['realizado'] ?? '0'));
            }
        }

        // FQCN + class_exists: a devolução é do app, a Produção não depende dela para existir.
        if ($this->temDevolucao() && class_exists(\App\Domain\Devolucao\Services\AbatimentoNaComissao::class)) {
            $abatidos = DB::table('transaction_sell_lines as L')
                ->join('transactions as tv', function ($j) use ($businessId) {
                    $j->on('tv.id', '=', 'L.transaction_id')->where('tv.business_id', '=', $businessId);
                })
                ->whereIn('L.id', $ids)
                ->selectRaw('L.id, ROUND('.\App\Domain\Devolucao\Services\AbatimentoNaComissao::porLinha('L', 'tv').', 4) AS abatido')
                ->get();
            foreach ($abatidos as $a) {
                $out['abatido'][(int) $a->id] = self::dm((string) $a->abatido);
            }
        }

        return $out;
    }

    /**
     * @param  array{garantia: array<int, int>, abatido: array<int, int>}  $extras
     * @return array<string, mixed>
     */
    private function linha(int $businessId, \stdClass $r, array $extras): array
    {
        $comp = $this->comparativo->daOrdem($businessId, (int) $r->id);
        $partes = $this->custo->daOs($businessId, Ordem::OS_TIPO, (int) $r->id);
        $instal = $this->custo->instalacaoDaOs($businessId, Ordem::OS_TIPO, (int) $r->id);

        $maquina = self::dm($partes['maquina']) - self::dm($instal['maquina']);
        $pessoa = self::dm($partes['pessoa']) - self::dm($instal['pessoa']);
        $material = self::dm($partes['material']);
        $instalacao = self::dm($instal['total']);
        $receita = self::dm((string) $comp['receita']);
        $total = self::dm((string) ($comp['realizado'] ?? '0'));
        $linhaVenda = $r->transaction_sell_line_id !== null ? (int) $r->transaction_sell_line_id : 0;
        $garantia = $extras['garantia'][$linhaVenda] ?? 0;
        $abatido = $extras['abatido'][$linhaVenda] ?? 0;
        $lucro = $receita - $total - $garantia - $abatido;

        return [
            'id' => (int) $r->id,
            'venda' => $r->invoice_no,
            'cliente' => (string) ($r->cliente ?? ''),
            'vendido_em' => (string) $r->transaction_date,
            'pronta_em' => $r->pronta_em !== null ? (string) $r->pronta_em : null,
            'etapa' => (string) ($r->etapa ?? ''),
            'status' => (string) $comp['status'],
            'receita' => self::texto($receita),
            'material' => self::texto($material),
            'maquina' => self::texto($maquina),
            'pessoa' => self::texto($pessoa),
            'instalacao' => self::texto($instalacao),
            'custo' => self::texto($total),
            'garantia' => self::texto($garantia),
            'abatido' => self::texto($abatido),
            'lucro' => self::texto($lucro),
            // Mesma regra da Ficha da OS: sem receita, sem margem.
            'margem_pct' => $receita > 0 ? self::percentual($lucro, $receita) : null,
            // A margem de antes (receita − custo), sem garantia nem abatimento, para comparar.
            'margem_sem_garantia_pct' => $comp['margem_real_pct'],
            // As colunas recalculadas hoje somam o custo total? (o congelado pode divergir)
            'confere' => $material + $maquina + $pessoa + $instalacao === $total,
        ];
    }

    /** A migração do retrabalho (Devolução V3.2, onda 4) já rodou nesta base? */
    private function temRetrabalho(): bool
    {
        return $this->temRetrabalho ??= Schema::hasColumn('pcp_ordens', 'retrabalho_tipo');
    }

    /** A devolução por ocorrência existe nesta base? (lane sem a tabela: abatido 0) */
    private function temDevolucao(): bool
    {
        return $this->temDevolucao ??= Schema::hasTable('devolucao_ocorrencia_itens');
    }

    /** "12.34" ou "12.3456" → décimos de milésimo inteiros, sem float. */
    public static function dm(string $valor): int
    {
        $valor = trim($valor) === '' ? '0' : trim($valor);
        $neg = str_starts_with($valor, '-');
        [$inteiro, $fracao] = array_pad(explode('.', ltrim($valor, '-'), 2), 2, '');
        $n = (int) $inteiro * 10000 + (int) substr(str_pad($fracao, 4, '0'), 0, 4);

        return $neg ? -$n : $n;
    }

    public static function texto(int $n): string
    {
        return ($n < 0 ? '-' : '').sprintf('%d.%04d', intdiv(abs($n), 10000), abs($n) % 10000);
    }
}
