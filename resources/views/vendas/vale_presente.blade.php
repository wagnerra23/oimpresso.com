{{-- Vale-presente impresso (UC-VLOJ-220): quem tem este papel usa o saldo. ?papel=80 (bobina, padrão) ou a4.
     CSS inline: abre em aba própria, fora do layout do sistema. --}}
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Vale-presente</title>
    <style>
        @page { size: {{ $bobina ? '80mm auto' : 'A4' }}; margin: {{ $bobina ? '3mm' : '15mm' }}; }
        * { box-sizing: border-box; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: {{ $bobina ? '10pt' : '12pt' }}; color: #000; margin: 0 auto; padding: 8px;
            max-width: {{ $bobina ? '74mm' : '120mm' }}; line-height: 1.4; text-align: center; }
        h1 { font-size: {{ $bobina ? '13pt' : '18pt' }}; margin: 0; }
        h2 { font-size: {{ $bobina ? '12pt' : '15pt' }}; margin: 10px 0 6px; }
        p { margin: 2px 0; }
        .valor { font-size: {{ $bobina ? '22pt' : '32pt' }}; font-weight: bold; margin: 8px 0; }
        .numero { font-family: 'Courier New', monospace; font-size: {{ $bobina ? '12pt' : '15pt' }}; font-weight: bold; }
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
        <a href="?{{ http_build_query(['papel' => $bobina ? 'a4' : '80']) }}">{{ $bobina ? 'Ver em A4' : 'Ver em bobina de 80 mm' }}</a>
    </div>

    <h1>{{ $empresa }}</h1>
    <p>{{ $loja->name ?? '' }}@if(! empty($loja->landmark)), {{ $loja->landmark }}@endif @if(! empty($loja->city)) · {{ $loja->city }}/{{ $loja->state }}@endif</p>
    @if(! empty($loja->mobile))<p>Telefone: {{ $loja->mobile }}</p>@endif

    <h2>Vale-presente</h2>
    @if(! empty($vale->para))<p>Para {{ $vale->para }}</p>@endif
    <p class="valor">R$ {{ number_format((float) $vale->valor, 2, ',', '.') }}</p>
    <p class="codigo"><img alt="Código {{ $vale->codigo }}" src="data:image/png;base64,{{ DNS1D::getBarcodePNG($vale->codigo, 'C128', 2, 60) }}"></p>
    <p class="numero">{{ $vale->codigo }}</p>
    <div class="prazo">{{ $vale->validade ? 'Use até '.\Illuminate\Support\Carbon::parse($vale->validade)->format('d/m/Y') : 'Sem data para usar' }}</div>
    <p>Pode usar em mais de uma compra: o que sobra fica guardado neste código. Guarde bem: quem tem o código usa o vale.</p>
</body>
</html>
