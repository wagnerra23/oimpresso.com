{{-- Cupom de presente (UC-VLOJ-215): vai na sacola. Sem preço, sem total, sem pagamento e sem o nome de quem comprou.
     ?papel=80 (bobina, padrão) ou a4. CSS inline: abre em aba própria, fora do layout do sistema. --}}
@php
    $qtd = fn ($q) => rtrim(rtrim(number_format((float) $q, 4, ',', '.'), '0'), ',');
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Cupom de presente {{ $numero }}</title>
    <style>
        @page { size: {{ $bobina ? '80mm auto' : 'A4' }}; margin: {{ $bobina ? '3mm' : '15mm' }}; }
        * { box-sizing: border-box; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: {{ $bobina ? '10pt' : '12pt' }}; color: #000; margin: 0 auto; padding: 8px;
            max-width: {{ $bobina ? '74mm' : '120mm' }}; line-height: 1.4; text-align: center; }
        h1 { font-size: {{ $bobina ? '13pt' : '18pt' }}; margin: 0; }
        h2 { font-size: {{ $bobina ? '12pt' : '15pt' }}; margin: 10px 0 6px; }
        p { margin: 2px 0; }
        ul { list-style: none; margin: 8px 0; padding: 8px 0; border-top: 1px solid #000; border-bottom: 1px solid #000; text-align: left; }
        li { padding: 3px 0; }
        .codigo img { max-width: 100%; height: 16mm; }
        .prazo { border: 2px solid #000; padding: 6px; margin: 8px 0; font-weight: bold; }
        .acoes { margin-bottom: 12px; }
        .acoes button, .acoes a { font-size: 11pt; padding: 8px 12px; margin-right: 8px; }
        @media print { .acoes { display: none; } body { padding: 0; } }
    </style>
</head>
<body>
    <div class="acoes">
        <button type="button" onclick="window.print()">Imprimir</button>
        <a href="?{{ http_build_query(array_filter(['papel' => $bobina ? 'a4' : '80', 'linhas' => request()->query('linhas')])) }}">{{ $bobina ? 'Ver em A4' : 'Ver em bobina de 80 mm' }}</a>
    </div>

    <h1>{{ $empresa }}</h1>
    <p>{{ $loja->name ?? '' }}@if(! empty($loja->landmark)), {{ $loja->landmark }}@endif @if(! empty($loja->city)) · {{ $loja->city }}/{{ $loja->state }}@endif</p>
    @if(! empty($loja->mobile))<p>Telefone: {{ $loja->mobile }}</p>@endif

    <h2>Cupom de presente</h2>
    <ul>
        @foreach($pecas as $p)
            <li>{{ $qtd($p['quantidade']) }} × {{ $p['nome'] }}@if($p['tamanho']) · {{ $p['tamanho'] }}@endif <br><small>{{ $p['sku'] }}</small></li>
        @endforeach
    </ul>

    <div class="prazo">{{ $trocaAte ? 'Troca até '.$trocaAte->format('d/m/Y') : 'Para trocar, traga este cupom' }}</div>
    <p>Peça com etiqueta e sem uso.</p>

    <p class="codigo"><img alt="Código {{ $codigo }}" src="data:image/png;base64,{{ DNS1D::getBarcodePNG($codigo, 'C128', 2, 60) }}"></p>
    <p>{{ $codigo }}</p>
    <p>Venda {{ $numero }} · {{ $data->format('d/m/Y') }}</p>
</body>
</html>
