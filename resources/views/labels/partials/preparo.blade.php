{{-- Etiqueta do alimento preparado (US-ESTOQUE-050): nome, lote, preparo, validade e quem fez. A letra sai do tamanho da
     etiqueta, para as cinco informações caberem nos modelos prontos; o nome comprido quebra em duas linhas. --}}
@php
	$letra = round(min($barcode_details->height * 0.125, $barcode_details->width / 15), 3);
@endphp
<div style="width: 94%; text-align: left; line-height: 1.12; font-size: {{ $letra }}cm; color: #000;">
	<b style="display: block; font-size: 1.1em; max-height: 2.24em; overflow: hidden;">{{ $nome }}</b>
	<span style="display: block;">Lote: {{ $preparo['lote'] }}</span>
	<span style="display: block;">Preparo: {{ $preparo['preparo'] }}</span>
	<b style="display: block;">Validade: {{ $preparo['validade'] }}</b>
	<span style="display: block; white-space: nowrap; overflow: hidden;">Feito por: {{ $preparo['por'] }}</span>
</div>
