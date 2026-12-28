<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Http\Controllers\Recursos;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Entities\ServiceOrderItem;

/** Base das rotas das funções por empresa: permissão, empresa da sessão e resposta curta. */
abstract class RecursoController extends Controller
{
    protected function empresa(): int
    {
        return (int) (session('user.business_id') ?? session('business.id') ?? auth()->user()->business_id);
    }

    protected function gerente(): bool
    {
        $u = auth()->user();

        return $u->can('superadmin') || $u->hasRole(['gerente', 'gerente#'.$this->empresa(), 'Admin#'.$this->empresa()]);
    }

    protected function exigirGerente(): void
    {
        abort_unless($this->gerente(), 403, 'Só o gerente pode fazer isto.');
    }

    protected function exigir(string $permissao): void
    {
        abort_unless(auth()->user()->can('superadmin') || auth()->user()->can('oficinaauto.'.$permissao), 403);
    }

    protected function item(ServiceOrder $order, int $item, bool $aberta = true): ServiceOrderItem
    {
        $this->authorize('update', $order);
        abort_if($aberta && $order->itensFechados(), 422, 'Esta OS já foi concluída ou cancelada.');

        return ServiceOrderItem::query()->where('business_id', $order->business_id)->where('service_order_id', $order->id)->findOrFail($item);
    }

    /** @param array<string,mixed> $extra */
    protected function ok(string $msg = 'Feito.', array $extra = []): JsonResponse
    {
        return response()->json(['ok' => true, 'msg' => $msg] + $extra);
    }

    /** @return array{0:string,1:string} de e até; sem informar, o mês corrente */
    protected function periodo(Request $r): array
    {
        $d = $r->validate(['de' => ['nullable', 'date_format:Y-m-d'], 'ate' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:de']]);

        return [$d['de'] ?? now()->startOfMonth()->toDateString(), $d['ate'] ?? now()->toDateString()];
    }
}
