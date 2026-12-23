<div class="pos-tab-content">
    <div class="row">
        <div class="col-xs-12">
            <h4>@lang('woocommerce::lang.order_created')</h4>
        </div>
    	<div class="col-xs-4">
            <div class="form-group">
            	{!! Form::label('woocommerce_wh_oc_secret',  __('woocommerce::lang.webhook_secret') . ':') !!}
            	<input type="password" name="woocommerce_wh_oc_secret" value="" id="woocommerce_wh_oc_secret" class="form-control" autocomplete="off"
                    placeholder="{{ !empty($segredos_preenchidos['woocommerce_wh_oc_secret']) ? '•••••••• (preenchido — deixe em branco para manter)' : __('woocommerce::lang.webhook_secret') }}">
            </div>
        </div>
        <div class="col-xs-8">
            <div class="form-group">
                <strong>@lang('woocommerce::lang.webhook_delivery_url'):</strong>
                <p>{{action([\Modules\Woocommerce\Http\Controllers\WoocommerceWebhookController::class, 'orderCreated'], ['business_id' => session()->get('business.id')])}}</p>
            </div>
        </div>

        <div class="col-xs-12">
            <h4>@lang('woocommerce::lang.order_updated')</h4>
        </div>
        <div class="col-xs-4">
            <div class="form-group">
                {!! Form::label('woocommerce_wh_ou_secret',  __('woocommerce::lang.webhook_secret') . ':') !!}
                <input type="password" name="woocommerce_wh_ou_secret" value="" id="woocommerce_wh_ou_secret" class="form-control" autocomplete="off"
                    placeholder="{{ !empty($segredos_preenchidos['woocommerce_wh_ou_secret']) ? '•••••••• (preenchido — deixe em branco para manter)' : __('woocommerce::lang.webhook_secret') }}">
            </div>
        </div>
        <div class="col-xs-8">
            <div class="form-group">
                <strong>@lang('woocommerce::lang.webhook_delivery_url'):</strong>
                <p>{{action([\Modules\Woocommerce\Http\Controllers\WoocommerceWebhookController::class, 'orderUpdated'], ['business_id' => session()->get('business.id')])}}</p>
            </div>
        </div>

        <div class="col-xs-12">
            <h4>@lang('woocommerce::lang.order_deleted')</h4>
        </div>
        <div class="col-xs-4">
            <div class="form-group">
                {!! Form::label('woocommerce_wh_od_secret',  __('woocommerce::lang.webhook_secret') . ':') !!}
                <input type="password" name="woocommerce_wh_od_secret" value="" id="woocommerce_wh_od_secret" class="form-control" autocomplete="off"
                    placeholder="{{ !empty($segredos_preenchidos['woocommerce_wh_od_secret']) ? '•••••••• (preenchido — deixe em branco para manter)' : __('woocommerce::lang.webhook_secret') }}">
            </div>
        </div>
        <div class="col-xs-8">
            <div class="form-group">
                <strong>@lang('woocommerce::lang.webhook_delivery_url'):</strong>
                <p>{{action([\Modules\Woocommerce\Http\Controllers\WoocommerceWebhookController::class, 'orderDeleted'], ['business_id' => session()->get('business.id')])}}</p>
            </div>
        </div>

        <div class="col-xs-12">
            <h4>@lang('woocommerce::lang.order_restored')</h4>
        </div>
        <div class="col-xs-4">
            <div class="form-group">
                {!! Form::label('woocommerce_wh_or_secret',  __('woocommerce::lang.webhook_secret') . ':') !!}
                <input type="password" name="woocommerce_wh_or_secret" value="" id="woocommerce_wh_or_secret" class="form-control" autocomplete="off"
                    placeholder="{{ !empty($segredos_preenchidos['woocommerce_wh_or_secret']) ? '•••••••• (preenchido — deixe em branco para manter)' : __('woocommerce::lang.webhook_secret') }}">
            </div>
        </div>
        <div class="col-xs-8">
            <div class="form-group">
                <strong>@lang('woocommerce::lang.webhook_delivery_url'):</strong>
                <p>{{action([\Modules\Woocommerce\Http\Controllers\WoocommerceWebhookController::class, 'orderRestored'], ['business_id' => session()->get('business.id')])}}</p>
            </div>
        </div>

    </div>
</div>