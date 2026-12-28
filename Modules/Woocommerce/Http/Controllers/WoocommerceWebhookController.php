<?php

namespace Modules\Woocommerce\Http\Controllers;

use App\Business;
use App\Transaction;
use App\User;
use App\Utils\ModuleUtil;
use App\Utils\ProductUtil;
use App\Utils\TransactionUtil;
use DB;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Modules\Woocommerce\Utils\WoocommerceUtil;

class WoocommerceWebhookController extends Controller
{
    /**
     * All Utils instance.
     */
    protected $woocommerceUtil;

    protected $moduleUtil;

    protected $transactionUtil;

    protected $productUtil;

    /**
     * Constructor
     *
     * @param  WoocommerceUtil  $woocommerceUtil
     * @return void
     */
    public function __construct(WoocommerceUtil $woocommerceUtil, ModuleUtil $moduleUtil, TransactionUtil $transactionUtil, ProductUtil $productUtil)
    {
        $this->woocommerceUtil = $woocommerceUtil;
        $this->moduleUtil = $moduleUtil;
        $this->transactionUtil = $transactionUtil;
        $this->productUtil = $productUtil;
    }

    /**
     * Function to create sale from woocommerce webhook request.
     *
     * @return Response
     */
    public function orderCreated(Request $request, $business_id)
    {
        try {
            $payload = $request->getContent();
            $business = $this->empresaQueAceitaOWebhook($request, $business_id, 'woocommerce_wh_oc_secret', 'order.created');

            if ($business !== null) {
                $user_id = User::findOrFail($business->owner_id)->id;
                $woocommerce_api_settings = $this->woocommerceUtil->get_api_settings($business_id);
                $business_data = [
                    'id' => $business_id,
                    'accounting_method' => $business->accounting_method,
                    'location_id' => $woocommerce_api_settings->location_id,
                    'business' => $business,
                ];

                $order_data = json_decode($payload);

                // Log só com metadado (lote 2.2 da auditoria 2026-12-22): o corpo traz nome, endereço,
                // e-mail, telefone e IP do comprador, e o PiiRedactor não cobre nome, rua nem IP.
                \Log::info('[woocommerce.webhook.order_created] payload recebido', [
                    'business_id'      => $business_id,
                    'order_id'         => $order_data->id ?? null,
                    'order_number'     => $order_data->number ?? null,
                    'payload_size'     => strlen($payload),
                ]);

                DB::beginTransaction();
                $created = $this->woocommerceUtil->createNewSaleFromOrder($business_id, $user_id, $order_data, $business_data);

                $create_error_data = $created !== true ? $created : [];
                $created_data[] = $order_data->number;

                //Create log
                if (! empty($created_data)) {
                    $this->woocommerceUtil->createSyncLog($business_id, $user_id, 'orders', 'created', $created_data, $create_error_data);
                }
                DB::commit();
            }
        } catch (\Exception $e) {
            DB::rollBack();
            // Sem a mensagem da exceção: erro de SQL repete os valores gravados (dado do comprador).
            \Log::emergency('[woocommerce.webhook.order_created] exception', [
                'business_id' => $business_id,
                'file'        => $e->getFile(),
                'line'        => $e->getLine(),
                'exception'   => $e::class,
                'code'        => $e->getCode(),
            ]);

            // A loja não reenvia o webhook que falha: o pedido fica para o próximo sync.
            $this->guardarParaOSync($business_id, $order_data ?? null, 'order_created');
        }
    }

    /**
     * Function to update sale from woocommerce webhook request.
     *
     * @return Response
     */
    public function orderUpdated(Request $request, $business_id)
    {
        try {
            $payload = $request->getContent();
            $business = $this->empresaQueAceitaOWebhook($request, $business_id, 'woocommerce_wh_ou_secret', 'order.updated');

            if ($business !== null) {
                $user_id = User::findOrFail($business->owner_id)->id;
                $woocommerce_api_settings = $this->woocommerceUtil->get_api_settings($business_id);
                $business_data = [
                    'id' => $business_id,
                    'accounting_method' => $business->accounting_method,
                    'location_id' => $woocommerce_api_settings->location_id,
                ];

                $order_data = json_decode($payload);

                // Log só com metadado (lote 2.2): ids e tamanho, nunca o corpo.
                \Log::info('[woocommerce.webhook.order_updated] payload recebido', [
                    'business_id'      => $business_id,
                    'order_id'         => $order_data->id ?? null,
                    'order_number'     => $order_data->number ?? null,
                    'payload_size'     => strlen($payload),
                ]);

                // Sem id válido não há o que procurar: com null o where vira whereNull e pegaria
                // a primeira venda comum da empresa (as que não vieram da loja) e a reescreveria
                // com as linhas do pedido, mexendo no estoque.
                $order_id = $this->idDoPedido($order_data);
                if ($order_id === null) {
                    \Log::info('[woocommerce.webhook.order_updated] aviso sem id do pedido', [
                        'business_id' => $business_id,
                    ]);

                    // 200 sem corpo, o mesmo que o Laravel manda quando o método não devolve nada.
                    return response('', 200);
                }

                $sell = Transaction::where('business_id', $business_id)
                                ->where('woocommerce_order_id', $order_id)
                                ->with('sell_lines', 'sell_lines.product', 'payment_lines')
                                ->first();

                if (! empty($sell)) {
                    DB::beginTransaction();

                    $updated = $this->woocommerceUtil->updateSaleFromOrder($business_id, $user_id, $order_data, $sell, $business_data);

                    $updated_data[] = $order_data->number;
                    $update_error_data = $updated !== true ? $updated : [];

                    //Create log
                    if (! empty($updated_data)) {
                        $this->woocommerceUtil->createSyncLog($business_id, $user_id, 'orders', 'updated', $updated_data, $update_error_data);
                    }
                    DB::commit();
                }
            }
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('[woocommerce.webhook.order_updated] exception', [
                'business_id' => $business_id,
                'file'        => $e->getFile(),
                'line'        => $e->getLine(),
                'exception'   => $e::class,
                'code'        => $e->getCode(),
            ]);

            // A loja não reenvia o webhook que falha: o pedido fica para o próximo sync.
            $this->guardarParaOSync($business_id, $order_data ?? null, 'order_updated');
        }
    }

    /**
     * Function to delete sale from woocommerce webhook request.
     *
     * Não devolve corpo: a loja só lê o status HTTP (200).
     *
     * @return void
     */
    public function orderDeleted(Request $request, $business_id)
    {
        try {
            $payload = $request->getContent();
            $business = $this->empresaQueAceitaOWebhook($request, $business_id, 'woocommerce_wh_od_secret', 'order.deleted');

            if ($business !== null) {
                $user_id = User::findOrFail($business->owner_id)->id;
                //$woocommerce_api_settings = $this->woocommerceUtil->get_api_settings($business_id);

                $order_data = json_decode($payload);

                // Log só com metadado (lote 2.2): ids e tamanho, nunca o corpo.
                \Log::info('[woocommerce.webhook.order_deleted] payload recebido', [
                    'business_id'      => $business_id,
                    'order_id'         => $order_data->id ?? null,
                    'payload_size'     => strlen($payload),
                ]);

                // Sem id válido não há o que procurar: com null o where vira whereNull e pegaria
                // a primeira venda comum da empresa (as que não vieram da loja).
                $order_id = $this->idDoPedido($order_data);
                if ($order_id === null) {
                    \Log::info('[woocommerce.webhook.order_deleted] aviso sem id do pedido', [
                        'business_id' => $business_id,
                    ]);

                    return;
                }

                $transaction = Transaction::where('business_id', $business_id)
                                ->where('woocommerce_order_id', $order_id)
                                ->with('sell_lines')
                                ->first();

                // Pedido que nunca virou venda aqui (ou já foi tratado): nada a desfazer.
                if (empty($transaction)) {
                    \Log::info('[woocommerce.webhook.order_deleted] pedido sem venda', [
                        'business_id' => $business_id,
                        'order_id'    => $order_id,
                    ]);

                    return;
                }

                $log_data[] = $transaction->invoice_no;

                DB::beginTransaction();

                $status_before = $transaction->status;
                $transaction->status = 'draft';
                $transaction->save();

                // Uma entrada por linha da venda: adjustProductStockForInvoice itera
                // $input['products'] como LISTA de linhas (antes cada linha sobrescrevia
                // a anterior com escalares e o estoque não voltava).
                $input = ['location_id' => $transaction->location_id, 'products' => []];
                foreach ($transaction->sell_lines as $sell_line) {
                    $input['products'][] = [
                        'transaction_sell_lines_id' => $sell_line->id,
                        'product_id' => $sell_line->product_id,
                        'variation_id' => $sell_line->variation_id,
                        'quantity' => $sell_line->quantity,
                    ];
                }

                // Quantidade vem do banco (número), não de formulário: sem num_uf.
                $this->productUtil->adjustProductStockForInvoice($status_before, $transaction, $input, false);

                $business = ['id' => $business_id,
                    'accounting_method' => $business->accounting_method,
                    'location_id' => $transaction->location_id,
                ];
                $this->transactionUtil->adjustMappingPurchaseSell($status_before, $transaction, $business);

                //Create log
                if (! empty($log_data)) {
                    $this->woocommerceUtil->createSyncLog($business_id, $user_id, 'orders', 'deleted', $log_data);
                }

                DB::commit();
            }
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('[woocommerce.webhook.order_deleted] exception', [
                'business_id' => $business_id,
                'file'        => $e->getFile(),
                'line'        => $e->getLine(),
                'exception'   => $e::class,
                'code'        => $e->getCode(),
            ]);
        }
    }

    /**
     * Function to restore sale from woocommerce webhook request.
     *
     * @return Response
     */
    public function orderRestored(Request $request, $business_id)
    {
        try {
            $payload = $request->getContent();
            $business = $this->empresaQueAceitaOWebhook($request, $business_id, 'woocommerce_wh_or_secret', 'order.restored');

            if ($business !== null) {
                $user_id = User::findOrFail($business->owner_id)->id;
                $woocommerce_api_settings = $this->woocommerceUtil->get_api_settings($business_id);
                $business_data = [
                    'id' => $business_id,
                    'accounting_method' => $business->accounting_method,
                    'location_id' => $woocommerce_api_settings->location_id,
                    'business' => $business,
                ];

                $order_data = json_decode($payload);

                // Log só com metadado (lote 2.2): ids e tamanho, nunca o corpo.
                \Log::info('[woocommerce.webhook.order_restored] payload recebido', [
                    'business_id'      => $business_id,
                    'order_id'         => $order_data->id ?? null,
                    'order_number'     => $order_data->number ?? null,
                    'payload_size'     => strlen($payload),
                ]);

                // Sem id válido não há o que procurar: com null o where vira whereNull e pegaria
                // a primeira venda comum da empresa (as que não vieram da loja) e a reescreveria
                // com as linhas do pedido, mexendo no estoque.
                $order_id = $this->idDoPedido($order_data);
                if ($order_id === null) {
                    \Log::info('[woocommerce.webhook.order_restored] aviso sem id do pedido', [
                        'business_id' => $business_id,
                    ]);

                    // 200 sem corpo, o mesmo que o Laravel manda quando o método não devolve nada.
                    return response('', 200);
                }

                $sell = Transaction::where('business_id', $business_id)
                                ->where('woocommerce_order_id', $order_id)
                                ->with('sell_lines', 'sell_lines.product', 'payment_lines')
                                ->first();

                DB::beginTransaction();
                //If sell not deleted restore from draft else create new sale
                if (! empty($sell)) {
                    $updated = $this->woocommerceUtil->updateSaleFromOrder($business_id, $user_id, $order_data, $sell, $business_data);

                    $updated_data[] = $order_data->number;
                    $update_error_data = $updated !== true ? $updated : [];

                    //Create log
                    if (! empty($updated_data)) {
                        $this->woocommerceUtil->createSyncLog($business_id, $user_id, 'orders', 'restored', $updated_data, $update_error_data);
                    }
                } else {
                    $created = $this->woocommerceUtil->createNewSaleFromOrder($business_id, $user_id, $order_data, $business_data);

                    $create_error_data = $created !== true ? $created : [];
                    $created_data[] = $order_data->number;

                    //Create log
                    if (! empty($created_data)) {
                        $this->woocommerceUtil->createSyncLog($business_id, $user_id, 'orders', 'created', $created_data, $create_error_data);
                    }
                }

                DB::commit();
            }
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('[woocommerce.webhook.order_restored] exception', [
                'business_id' => $business_id,
                'file'        => $e->getFile(),
                'line'        => $e->getLine(),
                'exception'   => $e::class,
                'code'        => $e->getCode(),
            ]);

            // A loja não reenvia o webhook que falha: o pedido fica para o próximo sync.
            $this->guardarParaOSync($business_id, $order_data ?? null, 'order_restored');
        }
    }

    /**
     * Devolve a empresa só quando ela pode receber este webhook; senão null.
     *
     * Três condições, todas obrigatórias (lote 0.2 da auditoria 2026-12-22):
     *   1. a empresa existe;
     *   2. tem o pacote `woocommerce_module` (o mesmo gate do EnviarEstoqueWooJob);
     *   3. a assinatura confere com um segredo NÃO vazio (HMAC de chave vazia qualquer um calcula).
     *
     * Quem chama responde igual nos três casos de recusa, para a rota pública não servir para
     * descobrir quais ids de empresa existem ou têm o módulo.
     */
    private function empresaQueAceitaOWebhook(Request $request, $business_id, string $colunaSegredo, string $evento): ?Business
    {
        $business = Business::find($business_id);

        // Nao e fallback silencioso: toda recusa cai no Log::emergency logo abaixo.
        $motivo = null;
        if ($business === null) {
            $motivo = 'empresa';
        } elseif (! $this->moduleUtil->hasThePermissionInSubscription($business->id, 'woocommerce_module', 'superadmin_package')) {
            $motivo = 'pacote';
        } elseif (! $this->isValidWebhookRequest($request, $business->{$colunaSegredo})) {
            $motivo = 'assinatura';
        }

        if ($motivo !== null) {
            // D7 LGPD — só metadado, nunca o payload (tem dado do cliente final).
            \Log::emergency('Woocommerce webhook recusado', [
                'business_id'  => $business_id,
                'event'        => $evento,
                'motivo'       => $motivo,
                'payload_size' => strlen($request->getContent()),
            ]);

            return null;
        }

        return $business;
    }

    /**
     * Id do pedido no corpo do webhook, só quando é inteiro positivo; senão null.
     *
     * Corpo que não é JSON, sem o campo ou com id nulo/zero não identifica pedido nenhum.
     */
    /**
     * Guarda para o próximo sync o pedido cujo processamento falhou (lote 2.2 da auditoria 2026-12-22).
     *
     * O webhook segue respondendo 200: o WooCommerce não reenvia o que recebeu erro e desliga o
     * webhook depois de 5 falhas seguidas. Só há o que guardar quando a empresa já aceitou o webhook
     * (o corpo só é lido depois disso) e o corpo tem id válido.
     */
    private function guardarParaOSync($business_id, $order_data, string $evento): void
    {
        $order_id = $this->idDoPedido($order_data);
        if ($order_id === null) {
            return;
        }

        try {
            $this->woocommerceUtil->guardarPedidoParaOSync((int) $business_id, $order_id);
            \Log::warning('[woocommerce.webhook.'.$evento.'] pedido guardado para o próximo sync', [
                'business_id' => $business_id,
                'order_id'    => $order_id,
            ]);
        } catch (\Throwable $e) {
            \Log::emergency('[woocommerce.webhook.'.$evento.'] pedido não foi guardado para o sync', [
                'business_id' => $business_id,
                'order_id'    => $order_id,
                'exception'   => $e::class,
            ]);
        }
    }

    private function idDoPedido($order_data): ?int
    {
        $id = is_object($order_data) ? ($order_data->id ?? null) : null;
        $valido = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $valido === false ? null : $valido;
    }

    private function isValidWebhookRequest($request, $secret): bool
    {
        $secret = (string) $secret;
        $signature = (string) $request->header('x-wc-webhook-signature');

        // Segredo vazio = assinatura forjável por qualquer pessoa: recusa sempre.
        if (trim($secret) === '' || $signature === '') {
            return false;
        }

        $calculated_hmac = base64_encode(hash_hmac('sha256', $request->getContent(), $secret, true));

        return hash_equals($calculated_hmac, $signature);
    }
}
