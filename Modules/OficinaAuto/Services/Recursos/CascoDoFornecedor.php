<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services\Recursos;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\OficinaAuto\Entities\ServiceOrderItem;
use Modules\OficinaAuto\Exceptions\RegraDaOficina;
use Modules\OficinaAuto\Services\UmaPorVez;

/**
 * Função `casco_fornecedor` (US-OFICINA-052): o casco que a oficina pagou ao fornecedor e tem de receber de volta.
 *
 * Três passos, cada um só acrescenta uma linha em `oficina_casco_movimentos`: a peça velha voltou, o fornecedor pagou o
 * crédito, ou recusou o casco (aí o valor vira custo da OS). `casco_valor` é por unidade. Sempre fecha no centavo:
 * que voltou = crédito recebido + recusado + o que o fornecedor ainda deve.
 *
 * Controle do que falta receber. O dinheiro ou o abatimento é lançado no Financeiro por quem recebe.
 */
final class CascoDoFornecedor
{
    public const RECURSO = 'casco_fornecedor';

    public function __construct(private readonly RecursosDaOficina $recursos, private readonly FichaDaOs $ficha) {}

    /** O valor do casco é um campo da função de peças: sem ela não há o que acompanhar. */
    public function ligado(int $businessId): bool
    {
        return $this->recursos->ligado($businessId, self::RECURSO) && $this->recursos->ligado($businessId, 'pecas');
    }

    /** A peça velha foi para o fornecedor. Sem quantidade, todas as que faltam. */
    public function voltou(ServiceOrderItem $item, ?float $quantidade, ?int $quem): void
    {
        $this->travado($item, function (object $ficha, ServiceOrderItem $item) use ($quantidade, $quem): void {
            $s = $this->saldo($item, $ficha);
            $falta = round((float) $item->quantidade - $s['voltou_qtd'], 4);
            if ($falta <= 0 || ($ficha->casco_devolvido_em !== null && $s['voltou_qtd'] <= 0)) {
                throw new RegraDaOficina('Os cascos desta peça já voltaram para o fornecedor.');
            }
            $qtd = $this->dentroDe($quantidade ?? $falta, $falta, 'Só falta devolver %s.');
            $casco = (float) $ficha->casco_valor;
            // A conta é feita no acumulado: a soma das devoluções é o casco inteiro, sem centavo perdido.
            $valor = round(round(($s['voltou_qtd'] + $qtd) * $casco, 2) - round($s['voltou_qtd'] * $casco, 2), 2);
            $this->lancar($item, 'voltou', $qtd, $valor, null, $quem);
            if ($qtd >= $falta - 0.00005) {
                $this->ficha->salvarItem($item, ['casco_devolvido_em' => now()]);
            }
        });
    }

    /** O fornecedor não aceitou um casco que voltou: some do que ele deve e entra no custo da OS. */
    public function recusou(ServiceOrderItem $item, float $quantidade, string $motivo, ?int $quem): void
    {
        $this->travado($item, function (object $ficha, ServiceOrderItem $item) use ($quantidade, $motivo, $quem): void {
            $s = $this->saldo($item, $ficha);
            $qtd = $this->dentroDe($quantidade, round($s['voltou_qtd'] - $s['recusado_qtd'], 4), 'O fornecedor só tem %s para avaliar.');
            $valor = round($qtd * (float) $ficha->casco_valor, 2);
            // Meio centavo de arredondamento não pode deixar um centavo devendo para sempre.
            $valor = abs($valor - $s['deve']) < 0.015 ? $s['deve'] : $valor;
            if ($s['deve'] <= 0 || $valor > $s['deve']) {
                throw new RegraDaOficina('O fornecedor já pagou este casco. Só dá para recusar o que ele ainda deve.');
            }
            $this->lancar($item, 'recusado', $qtd, $valor, $motivo, $quem);
        });
    }

    /** O fornecedor pagou ou abateu. Sem valor, tudo o que ele deve deste item. */
    public function recebeu(ServiceOrderItem $item, ?float $valor, ?string $como, ?int $quem): void
    {
        $this->travado($item, function (object $ficha, ServiceOrderItem $item) use ($valor, $como, $quem): void {
            $deve = $this->saldo($item, $ficha)['deve'];
            $valor = round($valor ?? $deve, 2);
            if ($deve <= 0 || $valor <= 0 || $valor > $deve) {
                throw new RegraDaOficina($deve <= 0 ? 'O fornecedor não deve casco desta peça.' : 'O valor passa do que o fornecedor deve desta peça.');
            }
            $this->lancar($item, 'credito', 0.0, $valor, $como, $quem);
        });
    }

    /** O que há de casco com cada fornecedor e ainda não terminou. @return Collection<int,\stdClass> */
    public function pendentes(int $businessId): Collection
    {
        $linhas = DB::table('oficina_os_item_fichas as f')->join('oficina_service_order_items as i', 'i.id', '=', 'f.item_id')
            ->leftJoin('contacts as c', 'c.id', '=', 'f.fornecedor_id')
            ->leftJoinSub($this->somas($businessId), 'm', 'm.item_id', '=', 'f.item_id')
            ->where('f.business_id', $businessId)->whereNull('i.deleted_at')->where('f.casco_valor', '>', 0)
            // Casco dado como devolvido antes desta função: já estava encerrado e não volta para a lista.
            ->where(fn ($q) => $q->whereNull('f.casco_devolvido_em')->orWhereNotNull('m.item_id'))
            ->orderBy('f.id')->get(['f.item_id', 'f.service_order_id as os', 'i.descricao', 'f.casco_valor', 'c.name as fornecedor', 'i.quantidade',
                'm.voltou_qtd', 'm.recusado_qtd', 'm.voltou', 'm.recusado', 'm.recebido']);

        return $linhas->each(function (\stdClass $l): void {
            foreach ($this->contas((float) $l->quantidade, (float) $l->casco_valor, $l) as $campo => $v) {
                $l->{$campo} = $v;
            }
        })->filter(fn (\stdClass $l) => $l->conosco > 0 || $l->deve > 0)->values();
    }

    /** Casco recusado pelo fornecedor nesta OS: é custo dela. */
    public function recusadoNaOs(int $businessId, int $osId): float
    {
        return round((float) DB::table('oficina_casco_movimentos as m')->join('oficina_service_order_items as i', 'i.id', '=', 'm.item_id')->whereNull('i.deleted_at')
            ->where('m.business_id', $businessId)->where('m.service_order_id', $osId)->where('m.tipo', 'recusado')->sum('m.valor'), 2);
    }

    /** @return array{total: float, conosco_qtd: float, conosco: float, voltou_qtd: float, voltou: float, recebido: float, recusado_qtd: float, recusado: float, deve: float} */
    public function saldo(ServiceOrderItem $item, ?object $ficha = null): array
    {
        $ficha ??= $this->ficha->item($item);

        return $this->contas((float) $item->quantidade, (float) $ficha->casco_valor, $this->somas((int) $item->business_id)->where('item_id', $item->id)->first());
    }

    /** @return array{total: float, conosco_qtd: float, conosco: float, voltou_qtd: float, voltou: float, recebido: float, recusado_qtd: float, recusado: float, deve: float} */
    private function contas(float $quantidade, float $casco, ?object $m): array
    {
        $voltouQtd = (float) ($m->voltou_qtd ?? 0);
        [$voltou, $recebido, $recusado] = [round((float) ($m->voltou ?? 0), 2), round((float) ($m->recebido ?? 0), 2), round((float) ($m->recusado ?? 0), 2)];

        return ['total' => round($quantidade * $casco, 2), 'conosco_qtd' => max(0.0, round($quantidade - $voltouQtd, 4)),
            'conosco' => max(0.0, round(round($quantidade * $casco, 2) - round($voltouQtd * $casco, 2), 2)), 'voltou_qtd' => $voltouQtd, 'voltou' => $voltou, 'recebido' => $recebido,
            'recusado_qtd' => (float) ($m->recusado_qtd ?? 0), 'recusado' => $recusado, 'deve' => round($voltou - $recebido - $recusado, 2)];
    }

    private function somas(int $businessId): \Illuminate\Database\Query\Builder
    {
        return DB::table('oficina_casco_movimentos')->where('business_id', $businessId)->groupBy('item_id')
            ->selectRaw("item_id, SUM(IF(tipo = 'voltou', quantidade, 0)) as voltou_qtd, SUM(IF(tipo = 'recusado', quantidade, 0)) as recusado_qtd,
                SUM(IF(tipo = 'voltou', valor, 0)) as voltou, SUM(IF(tipo = 'recusado', valor, 0)) as recusado, SUM(IF(tipo = 'credito', valor, 0)) as recebido");
    }

    /** Trava a OS e lê o item de novo: duas telas não devolvem o mesmo casco. Vale também com a OS já fechada. */
    private function travado(ServiceOrderItem $item, \Closure $fazer): void
    {
        DB::transaction(function () use ($item, $fazer): void {
            UmaPorVez::travar((int) $item->business_id, (int) $item->service_order_id);
            $agora = ServiceOrderItem::withoutGlobalScope('business_id') // SUPERADMIN: empresa do item já carregado, explícita
                ->where('business_id', $item->business_id)->findOrFail($item->id);
            $ficha = $this->ficha->item($agora);
            if ((float) $ficha->casco_valor <= 0) {
                throw new RegraDaOficina('Esta peça não tem casco. Informe o valor do casco nos detalhes dela.');
            }
            $fazer($ficha, $agora);
        });
    }

    private function dentroDe(float $quantidade, float $maximo, string $aviso): float
    {
        if ($quantidade <= 0 || $quantidade > $maximo + 0.00005) {
            throw new RegraDaOficina(sprintf($aviso, rtrim(rtrim(number_format(max(0, $maximo), 4, ',', '.'), '0'), ',')));
        }

        return min($quantidade, $maximo);
    }

    private function lancar(ServiceOrderItem $item, string $tipo, float $quantidade, float $valor, ?string $motivo, ?int $quem): void
    {
        DB::table('oficina_casco_movimentos')->insert(['business_id' => (int) $item->business_id, 'service_order_id' => (int) $item->service_order_id, 'item_id' => (int) $item->id, 'tipo' => $tipo,
            'quantidade' => $quantidade, 'valor' => $valor, 'motivo' => $motivo, 'created_by' => $quem, 'created_at' => now(), 'updated_at' => now()]);
    }
}
