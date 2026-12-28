@extends('layouts.guest')
@section('title', $business->name)

@section('content')
<!-- Content Header (Page header) -->
<section class="content-header text-center" id="top">
    <h2>{{$business->name}}</h2>
    <h4 class="mb-0">{{$business_location->name}}</h4>
    {{-- location_address junta texto digitado com um <br> fixo: escapa tudo e devolve só a quebra. --}}
    <p>{!! str_replace(e('<br>'), '<br>', e($business_location->location_address)) !!}</p>
</section>
<section class="no-print">
    <div class="container">
        <!-- Static navbar -->
        <nav class="navbar navbar-default">
            <div class="container-fluid">
                <div class="navbar-header">
                    <button type="button" class="navbar-toggle collapsed" data-toggle="collapse" data-target="#navbar" aria-expanded="false" aria-controls="navbar">
                        <span class="sr-only">Toggle navigation</span>
                        <span class="icon-bar"></span>
                        <span class="icon-bar"></span>
                        <span class="icon-bar"></span>
                    </button>
                    <a class="navbar-brand menu" href="#top">
                        @if(!empty($business->logo))
                            <img src="{{asset( 'uploads/business_logos/' . $business->logo)}}" alt="Logo" width="30">
                        @else
                            <i class="fas fa-boxes"></i>
                        @endif
                    </a>
                </div>
                <div id="navbar" class="navbar-collapse collapse">
                    <ul class="nav navbar-nav">
                    @foreach($categories as $key => $value)
                        <li><a href="#category{{$key}}" class="menu">{{$value}}</a></li>
                    @endforeach 
                        <li><a href="#category0" class="menu">{{ __('lang_v1.uncategorized') }}</a></li>           
                    </ul>
                </div><!--/.nav-collapse -->
            </div><!--/.container-fluid -->
        </nav>
    </div> <!-- /container -->
</section>
<!-- Main content -->
<section class="content pt-0">
    <div class="container">
        @foreach($products as $product_category)
            <div class="row">
                <div class="col-md-12">
                    <h2 class="page-header" id="category{{$product_category->first()->category->id ?? 0}}">{{$product_category->first()->category->name ?? __('lang_v1.uncategorized')}}</h2>
                </div>
            </div>
            <div class="row eq-height-row">
            @foreach($product_category as $product)
                <div class="col-md-3 eq-height-col col-xs-12">
                    <div class="box box-solid product-box">
                        <div class="box-body">
                            <a href="#" class="show-product-details" data-href="{{action([\Modules\ProductCatalogue\Http\Controllers\ProductCatalogueController::class, 'show'],  [$business->id, $product->id])}}?location_id={{$business_location->id}}">
                            <img src="{{$product->image_url}}" class="img-responsive catalogue"></a>

                            {{-- Mesmo desconto que o PDV aplicaria: vem do CatalogueService (getProductDiscount). --}}
                            @include('productcatalogue::catalogue.partials.discount_badge', ['discount' => $product->desconto_vitrine ?? null])

                            @php
                                $max_price = $product->variations->max('sell_price_inc_tax');
                                $min_price = $product->variations->min('sell_price_inc_tax');
                            @endphp
                            <h2 class="catalogue-title">
                                <a href="#" class="show-product-details" data-href="{{action([\Modules\ProductCatalogue\Http\Controllers\ProductCatalogueController::class, 'show'],  [$business->id, $product->id])}}?location_id={{$business_location->id}}">
                                    {{$product->name}}
                                </a>
                            </h2>
                            <table class="table no-border product-info-table">
                                <tr>
                                    <th class="pb-0"> @lang('lang_v1.price'):</th>
                                    <td class="pb-0">
                                        {{-- Faixa do menor para o maior. --}}
                                        <span class="display_currency" data-currency_symbol="true">{{($min_price)}}</span> @if($max_price != $min_price) - <span class="display_currency" data-currency_symbol="true">{{($max_price)}}</span> @endif
                                    </td>
                                </tr>
                                <tr>
                                    <th class="pb-0"> @lang('product.sku'):</th>
                                    <td class="pb-0">{{$product->sku}}</td>
                                </tr>
                            @if($product->type == 'variable')
                                @php
                                    $variations = $product->variations->groupBy('product_variation_id');
                                @endphp
                                @foreach($variations as $product_variation)
                                    <tr>
                                        <th>{{$product_variation->first()->product_variation->name}}:</th>
                                        <td>
                                            <select class="form-control input-sm">
                                            @foreach($product_variation as $variation)
                                                <option value="{{$variation->id}}">{{$variation->name}} ({{$variation->sub_sku}}) - {{ $formato->dinheiro($variation->sell_price_inc_tax) }}</option>
                                            @endforeach
                                            </select>
                                        </td>
                                    </tr>
                                @endforeach
                            @endif
                            </table>
                            @if(! empty($pedido_whatsapp) && in_array($product->type, ['single', 'variable'], true))
                                <button type="button" class="btn btn-default btn-block no-print js-pedir" data-nome="{{$product->name}}" data-codigo="{{$product->variations->first()->sub_sku ?? $product->sku}}">Quero esta peça</button>
                            @endif
                        </div>
                    </div>
                </div>
            @if($loop->iteration%4 == 0)
                <div class="clearfix"></div>
            @endif
            @endforeach
            </div>
        @endforeach
    </div>
    <div class='scrolltop no-print'>
        <div class='scroll icon'><i class="fas fa-angle-up"></i></div>
    </div>
</section>
<!-- /.content -->
@if(! empty($pedido_whatsapp))
{{-- UC-VLOJ-355: o pedido é montado aqui e quem envia é o cliente, no WhatsApp dele. --}}
<div id="barra-do-pedido" class="no-print" data-numero="{{$pedido_whatsapp}}" data-atendimento="{{$atendimento ?? ''}}" style="display:none; position:fixed; left:0; right:0; bottom:0; z-index:1030; padding:12px; background:#fff; border-top:1px solid #ccc; text-align:center">
    <span id="resumo-do-pedido" role="status"></span>
    <button type="button" class="btn btn-default" id="limpar-pedido">Limpar</button>
    <a class="btn btn-primary" id="enviar-pedido" target="_blank" rel="noopener noreferrer" href="#">Enviar pedido pelo WhatsApp</a>
</div>
@endif
<!-- Add currency related field-->
<input type="hidden" id="__code" value="{{$business->currency->code}}">
<input type="hidden" id="__symbol" value="{{$business->currency->symbol}}">
<input type="hidden" id="__thousand" value="{{$business->currency->thousand_separator}}">
<input type="hidden" id="__decimal" value="{{$business->currency->decimal_separator}}">
<input type="hidden" id="__symbol_placement" value="{{$business->currency->currency_symbol_placement}}">
<input type="hidden" id="__precision" value="{{$business->currency_precision}}">
<input type="hidden" id="__quantity_precision" value="{{$business->quantity_precision}}">
<div class="modal fade product_modal" tabindex="-1" role="dialog" 
    aria-labelledby="gridSystemModalLabel">
</div>
@stop
@section('javascript')
<script type="text/javascript">

    (function($) {
    $(document).ready( function() {
        //Set global currency to be used in the application
        __currency_symbol = $('input#__symbol').val();
        __currency_thousand_separator = $('input#__thousand').val();
        __currency_decimal_separator = $('input#__decimal').val();
        __currency_symbol_placement = $('input#__symbol_placement').val();
        if ($('input#__precision').length > 0) {
            __currency_precision = $('input#__precision').val();
        } else {
            __currency_precision = 2;
        }

        if ($('input#__quantity_precision').length > 0) {
            __quantity_precision = $('input#__quantity_precision').val();
        } else {
            __quantity_precision = 2;
        }

        //Set page level currency to be used for some pages. (Purchase page)
        if ($('input#p_symbol').length > 0) {
            __p_currency_symbol = $('input#p_symbol').val();
            __p_currency_thousand_separator = $('input#p_thousand').val();
            __p_currency_decimal_separator = $('input#p_decimal').val();
        }

        __currency_convert_recursively($('.content'));
    });

    $(document).on('click', '.show-product-details', function(e){
        e.preventDefault();
        $.ajax({
            url: $(this).data('href'),
            dataType: 'html',
            success: function(result) {
                $('.product_modal')
                    .html(result)
                    .modal('show');
                __currency_convert_recursively($('.product_modal'));
            },
        });
    });

    // Pedido do catálogo: cada linha leva o código da peça, que a loja cola em "Reservas e pedidos".
    var pedido = {};
    function mostrarPedido() {
        var codigos = Object.keys(pedido), pecas = 0;
        var linhas = codigos.map(function(c) { pecas += pedido[c].qtd; return '- ' + pedido[c].qtd + ' x ' + pedido[c].nome + ' (cód. ' + c + ')'; });
        $('#barra-do-pedido').toggle(codigos.length > 0);
        $('#resumo-do-pedido').text(pecas + (pecas === 1 ? ' peça no pedido' : ' peças no pedido'));
        // Quem veio pelo link de uma vendedora leva o código dele: a loja sabe de quem é o pedido.
        var atendimento = String($('#barra-do-pedido').attr('data-atendimento') || '');
        if (atendimento) { linhas.push('Atendimento: ' + atendimento); }
        $('#enviar-pedido').attr('href', 'https://wa.me/' + $('#barra-do-pedido').data('numero') + '?text=' + encodeURIComponent('Oi! Quero fazer este pedido do catálogo:\n' + linhas.join('\n')));
    }
    $(document).on('click', '.js-pedir', function() {
        var tamanho = $(this).closest('.product-box').find('select option:selected');
        var texto = tamanho.text(), codigo = $(this).data('codigo'), nome = $(this).data('nome');
        var achado = texto.match(/^(.*) \((.+)\) - /);
        if (achado) { nome += ' ' + achado[1]; codigo = achado[2]; }
        pedido[codigo] = {nome: nome, qtd: (pedido[codigo] ? pedido[codigo].qtd : 0) + 1};
        mostrarPedido();
    });
    $(document).on('click', '#limpar-pedido', function() { pedido = {}; mostrarPedido(); });

    $(document).on('click', '.menu', function(e){
        e.preventDefault();
        $('.navbar-toggle').addClass('collapsed');
        $('.navbar-collapse').removeClass('in');

        var cat_id = $(this).attr('href');
        if ($(cat_id).length) {
            $('html, body').animate({
                scrollTop: $(cat_id).offset().top
            }, 1000);
        }
    });

    })(jQuery);

    $(window).scroll(function() {
        var height = $(window).scrollTop();

        if(height  > 180) {
            $('nav').addClass('navbar-fixed-top');
            $('.scrolltop:hidden').stop(true, true).fadeIn();
        } else {
            $('nav').removeClass('navbar-fixed-top');
            $('.scrolltop').stop(true, true).fadeOut();
        }
    });

    $(document).on('click', '.scroll', function(e){
        $("html,body").animate({scrollTop:$("#top").offset().top},"1000");
        return false;
    });
</script>
@endsection
