<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Duas pessoas no mesmo cadastro: a tela leva a impressão do que abriu e a devolve ao salvar. Se o
 * cadastro mudou no meio, quem salva por último é avisado antes de apagar a mudança do outro e decide.
 * Pedido sem `_versao` (tela antiga, API, importação) segue como sempre.
 */
final class MesmaVersao
{
    /** Contas que o sistema refaz sozinho: não são edição de ninguém. */
    private const DO_SISTEMA = ['updated_at', 'balance', 'total_rp', 'total_rp_used', 'total_rp_expired', 'remember_token'];

    /** @param  array<int|string, mixed>  $junto  o que a mesma tela edita e mora em outra tabela */
    public static function de(Model $registro, array $junto = []): string
    {
        $campos = array_diff_key($registro->getAttributes(), array_flip(self::DO_SISTEMA));
        ksort($campos);

        return substr(hash('sha256', json_encode([array_map(fn ($v) => $v === null ? null : (string) $v, $campos), $junto], JSON_INVALID_UTF8_SUBSTITUTE) ?: ''), 0, 24);
    }

    /** Preço, custo e lojas do produto, que a tela dele edita e moram em outras tabelas. @return array<int, string> */
    public static function precos(int $productId): array
    {
        return DB::table('variations')->where('product_id', $productId)->whereNull('deleted_at')->orderBy('id')
            ->get(['id', 'sub_sku', 'ean', 'default_purchase_price', 'profit_percent', 'default_sell_price', 'sell_price_inc_tax'])
            ->map(fn ($v) => implode('|', array_map(strval(...), (array) $v)))
            ->push('lojas '.DB::table('product_locations')->where('product_id', $productId)->orderBy('location_id')->pluck('location_id')->implode(','))->all();
    }

    /** O que as telas de editar venda e compra regravam. Pagamento, etapa e estoque andam sozinhos e não contam. */
    private const DO_LANCAMENTO = ['contact_id', 'location_id', 'status', 'sub_status', 'transaction_date', 'final_total', 'discount_type', 'discount_amount', 'tax_id',
        'shipping_charges', 'shipping_details', 'shipping_address', 'shipping_status', 'delivered_to', 'delivery_person', 'additional_notes', 'staff_note', 'commission_agent',
        'pay_term_number', 'pay_term_type', 'invoice_no', 'ref_no', 'exchange_rate', 'custom_field_1', 'custom_field_2', 'custom_field_3', 'custom_field_4'];

    /** Impressão da venda ou da compra com os itens dela, lida do banco. Vazio quando não é desta empresa. */
    public static function doLancamento(int $businessId, int $id): string
    {
        $t = DB::table('transactions')->where('business_id', $businessId)->where('id', $id)->first([...self::DO_LANCAMENTO, 'type']);
        if ($t === null) {
            return '';
        }
        $texto = fn (object $l) => implode('|', array_map(strval(...), (array) $l));
        $itens = $t->type === 'purchase'
            ? DB::table('purchase_lines')->where('transaction_id', $id)->orderBy('id')->get(['id', 'variation_id', 'quantity', 'pp_without_discount', 'discount_percent', 'purchase_price_inc_tax', 'tax_id'])
            : DB::table('transaction_sell_lines')->where('transaction_id', $id)->orderBy('id')->get(['id', 'variation_id', 'quantity', 'unit_price_before_discount', 'line_discount_type', 'line_discount_amount', 'unit_price_inc_tax', 'tax_id', 'sell_line_note']);

        return substr(hash('sha256', json_encode([$texto($t), $itens->map($texto)->all()], JSON_INVALID_UTF8_SUBSTITUTE) ?: ''), 0, 24);
    }

    public static function conferirLancamento(Request $request, int $businessId, int $id): void
    {
        self::exigir($request, fn () => self::doLancamento($businessId, $id), 'este lançamento');
    }

    /** @param  array<int|string, mixed>  $junto */
    public static function conferir(Request $request, Model $registro, array $junto = []): void
    {
        self::exigir($request, fn () => self::de($registro, $junto), 'este cadastro');
    }

    /** @param  \Closure(): string  $agora */
    private static function exigir(Request $request, \Closure $agora, string $oQue): void
    {
        $aberta = $request->input('_versao');
        if (! is_string($aberta) || $aberta === '' || $request->boolean('_por_cima') || hash_equals($agora(), $aberta)) {
            return;
        }

        throw ValidationException::withMessages(['_versao' => 'Outra pessoa mudou '.$oQue.' depois que você abriu. Se salvar assim, a mudança dela se perde.']);
    }
}
