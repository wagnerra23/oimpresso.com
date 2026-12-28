<?php

namespace Modules\Woocommerce\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Woocommerce\Services\WoocommerceAuthorizationService;

/**
 * Validação do salvar da configuração Woocommerce (POST /woocommerce/update-api-settings), usada pela Blade e pela
 * tela React. NÃO é o webhook: esse continua com Request cru para preservar a assinatura HMAC.
 *
 * Multi-tenant Tier 0 (ADR 0093): `business_id` nunca vem do input — é o da sessão. Local e grupo de preço só passam
 * se forem dessa empresa; antes o input ia cru para o JSON e um `location_id` de outra empresa era gravado.
 *
 * Só os campos daqui chegam ao Controller (`validated()`): chave desconhecida não entra mais no JSON.
 */
class UpdateApiSettingsRequest extends FormRequest
{
    public const CAMPOS_DO_PRODUTO = ['name', 'price', 'category', 'quantity', 'weight', 'image', 'description'];

    public function authorize(): bool
    {
        // Mesmo gate que o Controller tinha: superadmin OU (pacote woocommerce_module + permissão). Aborta 403 antes de
        // validar, para quem não pode não receber mensagem de validação.
        app(WoocommerceAuthorizationService::class)
            ->ensureAcao($this->businessId(), 'woocommerce.access_woocommerce_api_settings');

        return true;
    }

    public function rules(): array
    {
        $biz = $this->businessId();
        $triEstado = ['nullable', Rule::in(['true', 'false', 'none'])];
        $segredo = ['nullable', 'string', 'max:255'];

        return [
            'woocommerce_app_url' => ['nullable', 'string', 'max:255', 'url'],
            'woocommerce_consumer_key' => $segredo,
            'woocommerce_consumer_secret' => $segredo,
            'woocommerce_wh_oc_secret' => $segredo,
            'woocommerce_wh_ou_secret' => $segredo,
            'woocommerce_wh_od_secret' => $segredo,
            'woocommerce_wh_or_secret' => $segredo,

            'location_id' => ['nullable', 'integer', Rule::exists('business_locations', 'id')->where('business_id', $biz)],
            'default_selling_price_group' => ['nullable', 'integer', Rule::exists('selling_price_groups', 'id')->where('business_id', $biz)],

            'enable_auto_sync' => ['nullable', 'boolean'],
            'default_tax_class' => ['nullable', 'string', 'max:100'],
            'product_tax_type' => ['nullable', Rule::in(['inc', 'exc'])],
            'sync_description_as' => ['nullable', Rule::in(['short', 'long', 'both'])],
            'product_fields_for_create' => ['nullable', 'array'],
            'product_fields_for_create.*' => [Rule::in(self::CAMPOS_DO_PRODUTO)],
            'product_fields_for_update' => ['nullable', 'array'],
            'product_fields_for_update.*' => [Rule::in(self::CAMPOS_DO_PRODUTO)],
            'manage_stock_for_create' => $triEstado,
            'in_stock_for_create' => $triEstado,
            'manage_stock_for_update' => $triEstado,
            'in_stock_for_update' => $triEstado,
            'order_statuses' => ['nullable', 'array'],
            'order_statuses.*' => ['nullable', 'string', 'max:50'],
            'shipping_statuses' => ['nullable', 'array'],
            'shipping_statuses.*' => ['nullable', 'string', 'max:50'],

            'manter_segredos' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'woocommerce_app_url.url' => 'A URL da loja Woocommerce precisa ser uma URL válida.',
            'location_id.exists' => 'O local escolhido não é desta empresa.',
            'default_selling_price_group.exists' => 'O grupo de preço escolhido não é desta empresa.',
        ];
    }

    private function businessId(): int
    {
        return (int) $this->session()->get('business.id');
    }
}
