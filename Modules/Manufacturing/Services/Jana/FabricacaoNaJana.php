<?php

declare(strict_types=1);

namespace Modules\Manufacturing\Services\Jana;

use App\Business;
use App\Contracts\Jana\Ajuste;
use App\Contracts\Jana\ModuloConectado;
use App\Utils\ModuleUtil;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Support\Facades\DB;
use Modules\Manufacturing\Utils\ManufacturingUtil;

/**
 * A Fabricação conectada à Jana: os três ajustes de `/manufacturing/settings`, no mesmo campo
 * `business.manufacturing_settings` e com a mesma permissão de {@see \Modules\Manufacturing\Http\Controllers\SettingsController}.
 */
final class FabricacaoNaJana implements ModuloConectado
{
    public function __construct(private readonly ModuleUtil $modulos, private readonly ManufacturingUtil $fabricacao) {}

    public function modulo(): string
    {
        return 'Manufacturing';
    }

    public function nome(): string
    {
        return 'Fabricação';
    }

    public function podeConfigurar(Authorizable $usuario, int $businessId): bool
    {
        return ($usuario->can('superadmin') || $this->modulos->hasThePermissionInSubscription($businessId, 'manufacturing_module'))
            && $usuario->can('manufacturing.access_production');
    }

    public function ajustes(int $businessId): array
    {
        $atual = (array) $this->fabricacao->getSettings($businessId);

        return [
            Ajuste::texto('ref_no_prefix', 'Prefixo da referência', (string) ($atual['ref_no_prefix'] ?? ''), 50, 'Vem antes do número de cada produção.'),
            Ajuste::liga('disable_editing_ingredient_qty', 'Bloquear edição da quantidade de ingrediente', ! empty($atual['disable_editing_ingredient_qty']), 'Ligado, a receita manda: nem editor nem ordem de produção permitem ajustar consumo.'),
            Ajuste::liga('enable_updating_product_price', 'Atualizar preço do produto ao finalizar produção', ! empty($atual['enable_updating_product_price']), 'Cada produção finalizada leva o custo calculado para a ficha do produto.', pedeConfirmacao: true),
        ];
    }

    public function salvar(int $businessId, string $chave, bool|int|string $valor): void
    {
        DB::transaction(function () use ($businessId, $chave, $valor) {
            $empresa = Business::where('id', $businessId)->lockForUpdate()->firstOrFail();
            $atual = (array) json_decode((string) $empresa->getAttribute('manufacturing_settings'), true);
            Business::where('id', $businessId)->update(['manufacturing_settings' => json_encode([$chave => $valor] + $atual)]);
        });
    }

    public function telaCompleta(): string
    {
        return '/manufacturing/settings';
    }
}
