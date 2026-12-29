<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services\Recursos;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Entities\ServiceOrderItem;

/**
 * O que as funções novas guardam sobre a OS, o item e o que aconteceu. Tier 0 (ADR 0093): toda leitura e
 * escrita leva o `business_id` da OS ou do item já carregado, nunca o da requisição.
 */
final class FichaDaOs
{
    /** Item sem nada separado do estoque. */
    public const NADA_SEPARADO = ['reservado_qtd' => 0, 'reservado_local' => null, 'reservado_outros' => null];

    /**
     * De onde saiu a peça separada: o primeiro local e, se faltou nele, os outros. A soma é sempre `reservado_qtd`.
     *
     * @return list<array{local:int,qtd:float}>
     */
    public static function separado(object $ficha): array
    {
        $total = (float) ($ficha->reservado_qtd ?? 0);
        if ($total <= 0) {
            return [];
        }
        $outros = array_map(static fn (mixed $qtd): float => (float) $qtd, (array) json_decode((string) ($ficha->reservado_outros ?? ''), true));
        $lista = [['local' => (int) $ficha->reservado_local, 'qtd' => round($total - array_sum($outros), 4)]];
        foreach ($outros as $local => $qtd) {
            $lista[] = ['local' => (int) $local, 'qtd' => $qtd];
        }

        return $lista;
    }

    public function os(ServiceOrder $os): object
    {
        return DB::table('oficina_os_fichas')->where('business_id', $os->business_id)->where('service_order_id', $os->id)->first()
            ?? $this->vazia('oficina_os_fichas');
    }

    public function salvarOs(ServiceOrder $os, array $dados): void
    {
        $this->gravar('oficina_os_fichas', ['business_id' => (int) $os->business_id, 'service_order_id' => (int) $os->id], $dados);
    }

    public function item(ServiceOrderItem $item): object
    {
        return DB::table('oficina_os_item_fichas')->where('business_id', $item->business_id)->where('item_id', $item->id)->first()
            ?? $this->vazia('oficina_os_item_fichas');
    }

    public function salvarItem(ServiceOrderItem $item, array $dados): void
    {
        $this->gravar('oficina_os_item_fichas', ['business_id' => (int) $item->business_id, 'item_id' => (int) $item->id],
            ['service_order_id' => (int) $item->service_order_id] + $dados);
    }

    /** @return Collection<int,\stdClass> itens vivos da OS com a ficha (campos `f_*` nulos quando não há) */
    public function itens(ServiceOrder $os): Collection
    {
        $fichas = DB::table('oficina_os_item_fichas')->where('business_id', $os->business_id)->where('service_order_id', $os->id)->get()->keyBy('item_id');
        $vazia = $this->vazia('oficina_os_item_fichas');

        return collect(ServiceOrderItem::withoutGlobalScope('business_id') // SUPERADMIN: business_id da OS, explícito
            ->where('business_id', $os->business_id)->where('service_order_id', $os->id)->orderBy('id')->get()->all())
            ->map(static function (ServiceOrderItem $i) use ($fichas, $vazia): \stdClass {
                $par = new \stdClass;
                $par->item = $i;
                $par->ficha = $fichas[$i->id] ?? $vazia;

                return $par;
            });
    }

    public function evento(int $businessId, string $tipo, array $dados, ?int $osId = null, ?int $veiculoId = null, ?int $userId = null): int
    {
        return (int) DB::table('oficina_os_eventos')->insertGetId([
            'business_id' => $businessId, 'service_order_id' => $osId, 'vehicle_id' => $veiculoId, 'tipo' => $tipo,
            'dados' => json_encode($dados, JSON_UNESCAPED_UNICODE), 'user_id' => $userId ?? auth()->id(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @return Collection<int,\stdClass> com `dados` já como array */
    public function eventos(int $businessId, array $filtro): Collection
    {
        return DB::table('oficina_os_eventos')->where('business_id', $businessId)->where($filtro)->orderBy('id')->get()
            ->map(function (\stdClass $e): \stdClass {
                $e->dados = (array) json_decode((string) $e->dados, true);

                return $e;
            });
    }

    private function gravar(string $tabela, array $chave, array $dados): void
    {
        $dados += ['updated_at' => now()];
        // Duas telas criando a mesma ficha: a segunda atualiza a que a primeira criou, em vez de dar erro.
        if (DB::table($tabela)->where($chave)->exists() || DB::table($tabela)->insertOrIgnore($chave + $dados + ['created_at' => now()]) === 0) {
            DB::table($tabela)->where($chave)->update($dados);
        }
    }

    private function vazia(string $tabela): object
    {
        static $colunas = [];
        $colunas[$tabela] ??= array_fill_keys(\Illuminate\Support\Facades\Schema::getColumnListing($tabela), null);

        return (object) $colunas[$tabela];
    }
}
