<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Observers;

use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Entities\ServiceOrderItem;
use Modules\OficinaAuto\Services\Recursos\EstoqueDaOs;
use Modules\OficinaAuto\Services\Recursos\FichaDaOs;
use Modules\OficinaAuto\Services\Recursos\FrotaDaOficina;
use Modules\OficinaAuto\Services\Recursos\RecursosDaOficina;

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
        app(EstoqueDaOs::class)->soltarItem($item);
    }
}
