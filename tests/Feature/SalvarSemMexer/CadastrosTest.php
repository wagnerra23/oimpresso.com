<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\RegistroCheio;
use Tests\Support\SalvaSemMexer;

uses(DatabaseTransactions::class, RegistroCheio::class, SalvaSemMexer::class);

beforeEach(fn () => $this->prepararEmpresa());

it('cadastro: salvar sem mexer não muda nada', function (string $caso) {
    $blade = fn (string $rota, string $base, int $id, array $mais = []): array => $mais + ['rota' => $rota, 'url' => "/{$base}/{$id}", 'tela' => "/{$base}/{$id}/edit"];
    $this->provar($caso, match ($caso) {
        'imposto' => $blade('tax-rates/{tax_rate}', 'tax-rates', $this->cheia('tax_rates', ['is_tax_group' => 0, 'for_tax_group' => 1, 'amount' => 18.25])),
        'grupo de impostos' => (function () use ($blade) {
            $id = $this->cheia('tax_rates', ['is_tax_group' => 1, 'amount' => 18.25, 'for_tax_group' => 0]);
            \Illuminate\Support\Facades\DB::table('group_sub_taxes')->insert(['group_tax_id' => $id, 'tax_id' => $this->cheia('tax_rates', ['is_tax_group' => 0, 'for_tax_group' => 1, 'amount' => 18.25])]);

            return $blade('group-taxes/{group_tax}', 'group-taxes', $id);
        })(),
        'unidade' => $blade('units/{unit}', 'units', $this->cheia('units', ['base_unit_id' => \Tests\Support\EstoqueFixture::unitId(98), 'base_unit_multiplier' => 12.5])),
        'marca' => $blade('brands/{brand}', 'brands', $this->cheia('brands')),
        'numeração de nota' => $blade('invoice-schemes/{invoice_scheme}', 'invoice-schemes', $this->cheia('invoice_schemes', ['scheme_type' => 'blank', 'total_digits' => 4, 'number_type' => 'sequential', 'is_default' => 0])),
        'modelo de nota' => $blade('invoice-layouts/{invoice_layout}', 'invoice-layouts', $this->cheia('invoice_layouts', ['is_default' => 0, 'design' => 'classic', 'common_settings' => json_encode(['proforma_heading' => 'SSM', 'due_date_label' => 'Vence', 'num_to_word_format' => 'indian']), 'module_info' => null, 'table_tax_headings' => json_encode(['T1', 'T2', 'T3', 'T4']),
            'product_custom_fields' => json_encode(['product_custom_field1']), 'contact_custom_fields' => json_encode(['custom_field1']), 'location_custom_fields' => json_encode(['custom_field1']), 'qr_code_fields' => json_encode(['business_name']), 'show_qr_code' => 1])),
        'categoria de despesa' => $blade('expense-categories/{expense_category}', 'expense-categories', $this->cheia('expense_categories')),
        'grupo de preço' => $blade('selling-price-group/{selling_price_group}', 'selling-price-group', $this->cheia('selling_price_groups')),
        'garantia' => $blade('warranties/{warranty}', 'warranties', $this->cheia('warranties', ['duration_type' => 'months'])),
        'tipo de serviço' => $blade('types-of-service/{types_of_service}', 'types-of-service', $this->cheia('types_of_services', ['packing_charge_type' => 'percent', 'location_price_group' => json_encode(\Illuminate\Support\Facades\DB::table('business_locations')->where('business_id', 98)->pluck('id')->mapWithKeys(fn ($l) => [$l => '0']))])),
        'conta' => $blade('account/account/{account}', 'account/account', $this->cheia('accounts', ['is_closed' => 0, 'account_type_id' => $this->cheia('account_types'), 'account_details' => json_encode([['label' => 'Pix', 'value' => 'chave ssm']])])),
        'tipo de conta' => $blade('account-types/{account_type}', 'account-types', $this->cheia('account_types', ['parent_account_type_id' => $this->cheia('account_types')])),
        'variação' => (function () use ($blade) {
            $id = $this->cheia('variation_templates');
            $this->cheia('variation_value_templates', ['variation_template_id' => $id, 'name' => 'Azul']);

            return $blade('variation-templates/{variation_template}', 'variation-templates', $id);
        })(),
        'categoria de produto' => $blade('taxonomies/{taxonomy}', 'taxonomies', $categoria = $this->cheia('categories', ['category_type' => 'product', 'parent_id' => $this->cheia('categories', ['category_type' => 'product', 'parent_id' => 0])]), ['tela' => "/taxonomies/{$categoria}/edit?type=product", 'acao' => "/taxonomies/{$categoria}"]),
    });
})->with(['imposto', 'grupo de impostos', 'unidade', 'marca', 'numeração de nota', 'modelo de nota', 'categoria de despesa', 'grupo de preço', 'garantia', 'tipo de serviço', 'conta', 'tipo de conta', 'variação', 'categoria de produto']);
