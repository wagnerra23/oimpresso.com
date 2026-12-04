<?php

declare(strict_types=1);

namespace Modules\Producao\Services;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Modules\Producao\Entities\Ordem;

/**
 * Relatório Lucro por OS (US-REL-003 · SDD-relatorios-grafica-v1.0 §2.3) — só LEITURA de VALOR.
 *
 * Não faz conta de custo própria (regra "uma conta, um lugar"):
 *   receita, custo total e margem ... PrevistoRealizadoDaOrdem (o mesmo número da Ficha da OS)
 *   material, máquina e pessoa ...... CustoRealService::daOs()
 *   instalação ...................... CustoRealService::instalacaoDaOs() (D4: horas em posto do setor
 *                                      "Instalação"), tirada de máquina e de pessoa
 *   lucro ........................... receita − custo total, em décimos de milésimo inteiros
 *
 * OS concluída: o custo total é o CONGELADO (`pcp_ordens.custo_real`); as colunas são recalculadas
 * hoje. Se a soma delas não bater com o congelado, a linha sai com `confere = false`, em vez de
 * esconder a diferença. OS cancelada não entra. Sem float. Tier 0: `$businessId` em toda consulta.
 */
final class LucroPorOs
{
    public const POR_PAGINA = 25;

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

        $paginador = $q->orderByDesc('t.transaction_date')->orderByDesc('o.id')
            ->select(['o.id', 't.invoice_no', 't.transaction_date', 'o.pronta_em', 's.name as etapa', 'c.name as cliente'])
            ->paginate(self::POR_PAGINA, ['*'], 'page', $pagina);

        return $paginador->through(fn (\stdClass $r): array => $this->linha($businessId, $r));
    }

    /** @return array<string, mixed> */
    private function linha(int $businessId, \stdClass $r): array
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
            'lucro' => self::texto($receita - $total),
            'margem_pct' => $comp['margem_real_pct'],
            // As colunas recalculadas hoje somam o custo total? (o congelado pode divergir)
            'confere' => $material + $maquina + $pessoa + $instalacao === $total,
        ];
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
