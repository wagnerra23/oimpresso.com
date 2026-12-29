<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services\Automacao;

use App\Scopes\NotasDaLoja;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Services\EsperaDoCliente;
use Modules\ComunicacaoVisual\Services\FilaDaProducao;
use Modules\ComunicacaoVisual\Services\RecursosDaGrafica;

/**
 * O que pede atenção hoje, sem ninguém procurar (US-COMVIS-057). Regras fixas, sem IA:
 *
 *  atrasar    OS que não fica pronta no prazo pelo ritmo (o informado, senão o aprendido)
 *  material   saldo ÷ gasto por dia dos últimos 30 dias, quando dura menos de DIAS_DE_MATERIAL
 *  gasto      OS que já gastou mais material que a área dela + a perda do material + FOLGA
 *  perda      máquina com perda nos últimos 7 dias maior que o dobro dos 30 anteriores (e de PERDA_MINIMA)
 *  parada     OS esperando o cliente há mais de EsperaDoCliente::DIAS_LIMITE dias
 *  semana     m² com prazo nos próximos 5 dias úteis contra o que a gráfica imprime em 5 dias
 *
 * Só lê. Tier 0 (ADR 0093): filtra o `$businessId`.
 */
final class AvisosDoDia
{
    public const DIAS_DE_MATERIAL = 7;

    private const FOLGA = 1.1;

    private const PERDA_MINIMA = 5.0;

    public function __construct(private readonly FilaDaProducao $fila, private readonly RitmoDaMaquina $ritmo, private readonly RecursosDaGrafica $recursos) {}

    /** m² por dia que vale para a empresa: o que ela informou; sem isso, o aprendido (com a automação ligada). */
    public function m2PorDia(int $businessId): ?float
    {
        $informado = $this->recursos->config($businessId, 'painel_producao')['m2_por_dia'] ?? null;

        return $informado !== null ? (float) $informado : ($this->recursos->ligado($businessId, 'automacao') ? $this->ritmo->aprender($businessId)['m2_por_dia'] : null);
    }

    /** @return list<array{tipo: string, texto: string, os_id: int|null}> do mais urgente ao menos */
    public function listar(int $businessId): array
    {
        $porDia = $this->m2PorDia($businessId);
        $fila = $this->fila->montar($businessId, $porDia);

        return [...$this->atrasar($fila), ...$this->semana($fila, $porDia), ...$this->material($businessId), ...$this->gasto($businessId), ...$this->perda($businessId), ...$this->parada($businessId)];
    }

    /** Uma frase para o sino, ou nulo se não há nada. */
    public function resumo(int $businessId): ?string
    {
        $n = array_count_values(array_column($this->listar($businessId), 'tipo'));
        $partes = array_filter([
            self::conta($n['atrasar'] ?? 0, 'OS vai atrasar', 'OS vão atrasar'), isset($n['semana']) ? 'a semana tem mais trabalho que a máquina faz' : null,
            self::conta($n['material'] ?? 0, 'material acabando', 'materiais acabando'), self::conta($n['gasto'] ?? 0, 'OS gastou material demais', 'OS gastaram material demais'),
            self::conta($n['perda'] ?? 0, 'máquina perdendo mais', 'máquinas perdendo mais'), self::conta($n['parada'] ?? 0, 'OS parada pelo cliente', 'OS paradas pelo cliente'),
        ]);

        return $partes === [] ? null : 'Gráfica hoje: '.implode(', ', $partes).'.';
    }

    /** @param list<array<string, mixed>> $fila @return list<array{tipo: string, texto: string, os_id: int|null}> */
    private function atrasar(array $fila): array
    {
        return collect($fila)->where('atrasa', true)->groupBy('os_id')->map(function ($p) {
            $pior = $p->sortByDesc('previsao')->first();

            return self::aviso('atrasar', "{$pior['numero']} fica pronta em ".self::dia($pior['previsao']).', e o prazo é '.self::dia($pior['prazo']).'.', (int) $pior['os_id']);
        })->values()->all();
    }

    /** @param list<array<string, mixed>> $fila @return list<array{tipo: string, texto: string, os_id: int|null}> */
    private function semana(array $fila, ?float $porDia): array
    {
        $ate = Carbon::today()->addWeekdays(5)->toDateString();
        $tem = round(collect($fila)->filter(fn (array $p) => ! $p['parada'] && $p['prazo'] !== null && $p['prazo'] <= $ate)->sum('falta_m2'), 1);
        $cabe = $porDia === null ? 0.0 : round($porDia * 5, 1);

        return $porDia === null || $tem <= $cabe ? [] : [self::aviso('semana', 'Os próximos 5 dias pedem '.self::num($tem).' m², e a gráfica imprime '.self::num($cabe).' m² em 5 dias.')];
    }

    /** @return list<array{tipo: string, texto: string, os_id: int|null}> */
    private function material(int $businessId): array
    {
        $gasto = $this->ritmo->gastoPorMaterial($businessId);
        $materiais = DB::table('comvis_materiais')->where('business_id', $businessId)->whereNull('deleted_at')->whereNotNull('product_id')->whereIn('id', array_keys($gasto))->orderBy('nome')->get(['id', 'nome', 'product_id']);
        $saldos = DB::table('variation_location_details as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $businessId)->whereIn('v.product_id', $materiais->pluck('product_id')->all())
            ->whereNotIn('v.location_id', app(\App\Services\Suprimentos\LocalForaDaVenda::class)->locais($businessId)) // US-ESTOQUE-020
            ->groupBy('v.product_id')->selectRaw('v.product_id, SUM(v.qty_available) as tem')->pluck('tem', 'product_id');

        return $materiais->map(function ($m) use ($gasto, $saldos) {
            $porDia = $gasto[$m->id] / RitmoDaMaquina::JANELA;
            $dias = $porDia > 0 ? (int) floor(max(0.0, (float) ($saldos[$m->product_id] ?? 0)) / $porDia) : null;

            return $dias === null || $dias >= self::DIAS_DE_MATERIAL ? null
                : self::aviso('material', $dias === 0 ? "{$m->nome} acabou ou acaba hoje." : "{$m->nome} dura mais ".($dias === 1 ? '1 dia' : "{$dias} dias").' no ritmo do último mês.');
        })->filter()->values()->all();
    }

    /** @return list<array{tipo: string, texto: string, os_id: int|null}> */
    private function gasto(int $businessId): array
    {
        $ap = DB::table('comvis_apontamentos')->where('business_id', $businessId)->whereNotNull('finalizado_em')->where(fn ($q) => $q->whereNull('observacoes')->orWhere('observacoes', 'not like', '[CANCELADO]%'))
            ->groupBy('os_id')->selectRaw('os_id, SUM(m2_produzido + COALESCE(m2_refugo, 0)) as m2');

        return DB::table('comvis_os as o')->joinSub($ap, 'a', 'a.os_id', '=', 'o.id')->join('comvis_os_itens as i', fn ($j) => $j->on('i.os_id', '=', 'o.id')->on('i.business_id', '=', 'o.business_id'))
            ->leftJoin('comvis_materiais as m', fn ($j) => $j->on('m.id', '=', 'i.material_id')->on('m.business_id', '=', 'i.business_id'))
            ->tap(fn ($q) => NotasDaLoja::limitar($q, 'comvis_os', 'o'))->where('o.business_id', $businessId)->whereNull('o.deleted_at')->whereNotIn('o.status_etapa', ['concluida', 'cancelada'])->groupBy('o.id', 'o.numero', 'a.m2')->orderBy('o.id')
            ->selectRaw('o.id, o.numero, a.m2, SUM(i.area_m2 * (1 + COALESCE(m.perda_pct, 0) / 100)) as previsto')->get()
            ->filter(fn ($o) => (float) $o->m2 > round((float) $o->previsto * self::FOLGA, 3))
            ->map(fn ($o) => self::aviso('gasto', "{$o->numero} já gastou ".self::num((float) $o->m2).' m² e devia gastar '.self::num((float) $o->previsto).' m².', (int) $o->id))->values()->all();
    }

    /** @return list<array{tipo: string, texto: string, os_id: int|null}> */
    private function perda(int $businessId): array
    {
        $corte = now()->startOfDay()->subDays(7)->toDateTimeString();
        $soma = fn (string $campo, string $quando) => "SUM(IF(a.finalizado_em {$quando} ?, {$campo}, 0))";

        return RitmoDaMaquina::apontamentos($businessId, 37)->whereNotNull('a.maquina')->where('a.maquina', '!=', '')->groupBy('a.maquina')->orderBy('a.maquina')
            ->selectRaw("a.maquina, {$soma('COALESCE(a.m2_refugo, 0)', '>=')} as perda, {$soma('a.m2_produzido', '>=')} as bom, {$soma('COALESCE(a.m2_refugo, 0)', '<')} as perda_antes, {$soma('a.m2_produzido', '<')} as bom_antes", [$corte, $corte, $corte, $corte])->get()
            ->map(function ($m) {
                $pct = fn (float $perda, float $bom) => $perda + $bom > 0 ? $perda / ($perda + $bom) * 100 : 0.0;
                $agora = round($pct((float) $m->perda, (float) $m->bom), 1);
                $antes = round($pct((float) $m->perda_antes, (float) $m->bom_antes), 1);

                return $agora < self::PERDA_MINIMA || $agora <= 2 * $antes ? null : self::aviso('perda', "{$m->maquina} perdeu ".self::num($agora).'% nos últimos 7 dias; antes perdia '.self::num($antes).'%.');
            })->filter()->values()->all();
    }

    /** @return list<array{tipo: string, texto: string, os_id: int|null}> */
    private function parada(int $businessId): array
    {
        return DB::table('comvis_os')->tap(fn ($q) => NotasDaLoja::limitar($q, 'comvis_os'))->where('business_id', $businessId)->whereNull('deleted_at')->whereNotNull('parada_desde')->whereNotIn('status_etapa', ['concluida', 'cancelada'])
            ->where('parada_desde', '<', Carbon::today()->subDays(EsperaDoCliente::DIAS_LIMITE)->toDateString())->orderBy('parada_desde')->get(['id', 'numero', 'parada_desde'])
            ->map(fn ($o) => self::aviso('parada', "{$o->numero} espera o cliente há ".(int) Carbon::parse($o->parada_desde)->diffInDays(Carbon::today()).' dias.', (int) $o->id))->all();
    }

    /** @return array{tipo: string, texto: string, os_id: int|null} */
    private static function aviso(string $tipo, string $texto, ?int $osId = null): array
    {
        return ['tipo' => $tipo, 'texto' => $texto, 'os_id' => $osId];
    }

    private static function conta(int $n, string $um, string $varios): ?string
    {
        return $n === 0 ? null : "{$n} ".($n === 1 ? $um : $varios);
    }

    private static function dia(string $d): string
    {
        return Carbon::parse($d)->format('d/m');
    }

    private static function num(float $n): string
    {
        return rtrim(rtrim(number_format($n, 1, ',', '.'), '0'), ',');
    }
}
