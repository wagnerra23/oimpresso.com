<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Observers;

use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Entities\ServiceOrderItem;
use Modules\OficinaAuto\Exceptions\RegraDaOficina;
use Modules\OficinaAuto\Services\Recursos\EstoqueDaOs;
use Modules\OficinaAuto\Services\Recursos\FichaDaOs;
use Modules\OficinaAuto\Services\Recursos\FrotaDaOficina;
use Modules\OficinaAuto\Services\Recursos\RecursosDaOficina;
use Modules\OficinaAuto\Services\Recursos\TemposDaOs;

/** Peça separada acompanha o item: mudou a quantidade ou saiu da OS, o estoque acompanha. Preço de contrato entra na criação. */
class ServiceOrderItemObserver
{
    public function __construct(private readonly RecursosDaOficina $recursos) {}

    public function creating(ServiceOrderItem $item): void
    {
        if ($this->recursos->ligado((int) $item->business_id, 'frota')) {
            app(FrotaDaOficina::class)->aplicarPreco($item);
        }
    }

    /** Item já cobrado numa etapa não muda: a diferença ficaria sem cobrar (ou o cliente, devendo a mais). */
    public function updating(ServiceOrderItem $item): void
    {
        if ($item->isDirty(['quantidade', 'valor_unitario', 'valor_total', 'product_id', 'tipo'])) {
            $this->recusarCobrado($item);
        }
    }

    public function deleting(ServiceOrderItem $item): void
    {
        $this->recusarCobrado($item);
    }

    private function recusarCobrado(ServiceOrderItem $item): void
    {
        if (app(FichaDaOs::class)->item($item)->cobrado_em !== null) {
            throw new RegraDaOficina("\"{$item->descricao}\" já foi cobrado numa etapa. Para cobrar a mais, lance outro item; para cobrar a menos, reabra ou cancele a cobrança.");
        }
    }

    public function updated(ServiceOrderItem $item): void
    {
        if (! $item->wasChanged(['quantidade', 'product_id']) || (float) app(FichaDaOs::class)->item($item)->reservado_qtd <= 0) {
            return;
        }
        $antes = clone $item;
        $antes->product_id = $item->getOriginal('product_id');
        app(EstoqueDaOs::class)->soltarItem($antes);
        $os = ServiceOrder::withoutGlobalScope('business_id')->where('business_id', $item->business_id)->find($item->service_order_id); // SUPERADMIN: empresa do item
        if ($os !== null && $item->product_id !== null) {
            app(EstoqueDaOs::class)->separarItem($item, app(EstoqueDaOs::class)->localDaOs($os));
        }
    }

    public function deleted(ServiceOrderItem $item): void
    {
        app(TemposDaOs::class)->fechar((int) $item->business_id, (int) $item->service_order_id, 'Item retirado da OS', (int) $item->id);
        app(EstoqueDaOs::class)->soltarItem($item);
    }
}
