@extends('layouts.app')
@section('title', __('restaurant.modifiers'))

@section('content')

<!-- Content Header (Page header) -->
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang( 'restaurant.modifier_sets' )
        <small class="tw-text-sm md:tw-text-base tw-text-gray-700 tw-font-semibold">@lang( 'restaurant.manage_your_modifiers' )</small>
    </h1>
    <!-- <ol class="breadcrumb">
        <li><a href="#"><i class="fa fa-dashboard"></i> Level</a></li>
        <li class="active">Here</li>
    </ol> -->
</section>

<!-- Main content -->
<section class="content">


    @component('components.widget')
    <div class="box-header">
        <h3 class="box-title">@lang( 'restaurant.all_your_modifiers' )</h3>
        {{-- `product.create` é o que o ModifierSetsController::create() exige (L91).
             Antes aqui estava `restaurant.create`, que não é declarada em lugar nenhum:
             ninguém podia recebê-la, então o botão só aparecia pra admin via Gate::before
             — escondendo de quem TEM product.create uma ação que o endpoint liberaria.
             Mesmo defeito do `kb.ai` (US-GOV-059 classe A caso 1). --}}
        @can('product.create')
            <div class="box-tools">
                    <button class="tw-dw-btn tw-bg-gradient-to-r tw-from-indigo-600 tw-to-blue-500 tw-font-bold tw-text-white tw-border-none tw-rounded-full btn-modal"
                    data-href="{{action([\Modules\Restaurante\Http\Controllers\ModifierSetsController::class, 'create'])}}" 
                    data-container=".modifier_modal">
                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                        class="icon icon-tabler icons-tabler-outline icon-tabler-plus">
                        <path stroke="none" d="M0 0h24v24H0z" fill="none" />
                        <path d="M12 5l0 14" />
                        <path d="M5 12l14 0" />
                    </svg> @lang('messages.add')
                </button>
            </div>
        @endcan
    </div>
    <div class="box-body">
        {{-- `product.view` pelo mesmo motivo do `product.create` acima: o módulo
             de restaurante não existe nesta árvore e `restaurant.view` não é
             declarada em lugar nenhum — ninguém podia recebê-la, então a tabela
             só aparecia pra admin via Gate::before, escondendo de quem tem
             product.view uma listagem que o endpoint já servia. O controller
             inteiro gateia por `product.*` (create/update). US-GOV-059 classe B. --}}
        @can('product.view')
            <table class="table table-bordered table-striped" id="modifier_table">
                <thead>
                    <tr>
                        <th>@lang( 'restaurant.modifier_sets' )</th>
                        <th>@lang( 'restaurant.modifiers' )</th>
                        <th>@lang( 'restaurant.products' )</th>
                        <th>@lang( 'messages.action' )</th>
                    </tr>
                </thead>
            </table>
        @endcan
    </div>
    @endcomponent

    <div class="modal fade modifier_modal" tabindex="-1" role="dialog" 
    	aria-labelledby="gridSystemModalLabel">
    </div>

</section>
<!-- /.content -->

@endsection

@section('javascript')
    <script type="text/javascript">
        $(document).ready(function(){

            var proxima_linha = 1;

            // Insumo que o adicional baixa do estoque: busca, quantidade por adicional e unidade (UC-MODIF-13).
            function montarInsumos() {
                $('td.insumo-do-adicional').not('.montado').each(function(){
                    var td = $(this).addClass('montado');
                    var campo = td.data('campo');
                    var atual = td.data('insumo');
                    var busca = $('<select class="form-control" style="width:100%" aria-label="Insumo"></select>').attr('name', campo + '[variation_id]');
                    var quantidade = $('<input type="text" class="form-control" inputmode="decimal" placeholder="Quantidade por adicional, ex.: 0,030" aria-label="Quantidade do insumo por adicional">').attr('name', campo + '[quantity]');
                    var unidade = $('<select class="form-control" aria-label="Unidade do insumo"></select>').attr('name', campo + '[unit_id]');
                    var mostrarUnidades = function(lista, escolhida) {
                        unidade.empty();
                        // Unidade gravada que saiu do cadastro: fica escolhida, para salvar sem mexer não virar a primeira da lista.
                        if (escolhida && !$.grep(lista || [], function(u) { return u.id == escolhida; }).length) {
                            unidade.append($('<option selected></option>').val(escolhida).text('Unidade excluída: escolha outra'));
                        }
                        $.each(lista || [], function(i, u) {
                            unidade.append($('<option></option>').val(u.id).text(u.nome).prop('selected', u.id == escolhida));
                        });
                    };
                    if (atual) {
                        busca.append($('<option selected></option>').val(atual.variation_id).text(atual.text));
                        quantidade.val(atual.quantidade);
                        mostrarUnidades(atual.unidades, atual.unit_id);
                    }
                    td.append(busca, quantidade, unidade);
                    busca.select2({
                        allowClear: true,
                        placeholder: 'Nenhum insumo',
                        minimumInputLength: 2,
                        dropdownParent: td.closest('.modal'),
                        ajax: {
                            url: '/modules/modifiers/insumos',
                            dataType: 'json',
                            delay: 250,
                            data: function(p) { return { term: p.term }; },
                            processResults: function(lista) {
                                return { results: $.map(lista, function(i) { return $.extend({ id: i.variation_id }, i); }) };
                            }
                        }
                    }).on('select2:select', function(e) {
                        mostrarUnidades(e.params.data.unidades);
                    }).on('select2:clear', function() {
                        quantidade.val('');
                        unidade.empty();
                    });
                });
            }
            $('div.modifier_modal').on('shown.bs.modal', montarInsumos);

            // Recusa da validação (422): mostra a primeira mensagem, em vez de não acontecer nada.
            function mostrarErro(xhr) {
                var erros = (xhr.responseJSON || {}).errors || {};
                var primeiro = Object.keys(erros)[0];
                toastr.error(primeiro ? erros[primeiro][0] : LANG.something_went_wrong);
            }

            $(document).on('click', 'button.remove-modifier-row', function(e){
                $(this).closest('tr').remove();
            });

            $(document).on('submit', 'form#table_add_form', function(e){
                e.preventDefault();
                var data = $(this).serialize();

                $.ajax({
                    method: "POST",
                    url: $(this).attr("action"),
                    dataType: "json",
                    data: data,
                    success: function(result){
                        if(result.success == true){
                            $('div.modifier_modal').modal('hide');
                            toastr.success(result.msg);
                            modifier_table.ajax.reload();
                        } else {
                            toastr.error(result.msg);
                        }
                    },
                    error: mostrarErro
                });
            });

            //Brands table
            var modifier_table = $('#modifier_table').DataTable({
                    processing: true,
                    serverSide: true,
                    fixedHeader:false,
                    ajax: '/modules/modifiers',
                    columnDefs: [ {
                        "targets": [1,2, 3],
                        "orderable": false,
                        "searchable": false
                    } ],
                    columns: [
                        { data: 'name', name: 'name'  },
                        { data: 'variations', name: 'variations'},
                        { data: 'modifier_products', name: 'modifier_products'},
                        { data: 'action', name: 'action'}
                    ],
                });

            $(document).on('click', 'button.edit_modifier_button', function(){

                $( "div.modifier_modal" ).load( $(this).data('href'), function(){

                    $(this).modal('show');

                    $('form#edit_form').submit(function(e){
                        e.preventDefault();
                        var data = $(this).serialize();

                        $.ajax({
                            method: "POST",
                            url: $(this).attr("action"),
                            dataType: "json",
                            data: data,
                            success: function(result){
                                if(result.success == true){
                                    $('div.modifier_modal').modal('hide');
                                    toastr.success(result.msg);
                                    modifier_table.ajax.reload();
                                } else {
                                    toastr.error(result.msg);
                                }
                            },
                            error: mostrarErro
                        });
                    });
                });
            });

            $(document).on('click', 'button.delete_modifier_button', function(){
                swal({
                  title: LANG.sure,
                  text: LANG.confirm_delete_table,
                  icon: "warning",
                  buttons: true,
                  dangerMode: true,
                }).then((willDelete) => {
                    if (willDelete) {
                        var href = $(this).data('href');
                        var data = $(this).serialize();

                        $.ajax({
                            method: "DELETE",
                            url: href,
                            dataType: "json",
                            data: data,
                            success: function(result){
                                if(result.success == true){
                                    toastr.success(result.msg);
                                    modifier_table.ajax.reload();
                                } else {
                                    toastr.error(result.msg);
                                }
                            }
                        });
                    }
                });
            });

            $(document).on('click', 'button.add-modifier-row', function(){
                // Índice próprio por linha: nome, preço e insumo da mesma opção chegam juntos ao servidor.
                $('table#add-modifier-table').append(String($(this).data('html')).replace(/__i__/g, proxima_linha++));
                montarInsumos();
            });

            $(document).on('click', 'button.remove_modifier_product', function(){
                swal({
                  title: LANG.sure,
                  icon: "warning",
                  buttons: true,
                  dangerMode: true,
                }).then((willDelete) => {
                    if (willDelete) {
                        $(this).closest('tr').remove();
                    }
                });
            });
            
        });
    </script>
@endsection