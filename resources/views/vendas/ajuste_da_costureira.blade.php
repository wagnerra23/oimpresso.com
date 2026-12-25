{{-- Papel que vai preso na peça até a costureira (UC-VLOJ-359). Bobina de 80 mm, sem preço. --}}
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Ajuste {{ $o['numero'] }}</title>
    <style>
        @page { size: 80mm auto; margin: 3mm; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 10pt; color: #000; margin: 0 auto; padding: 8px; max-width: 74mm; line-height: 1.35; }
        h1 { font-size: 13pt; margin: 0 0 6px; }
        p { margin: 3px 0; }
        .fazer { border: 2px solid #000; padding: 6px; margin: 8px 0; white-space: pre-line; font-weight: bold; }
        @media print { .acoes { display: none; } }
    </style>
</head>
<body>
    <div class="acoes"><button type="button" onclick="window.print()">Imprimir</button></div>
    <p>{{ $empresa }}</p>
    <h1>Ajuste {{ $o['numero'] }}</h1>
    <p><strong>Peça:</strong> {{ $o['peca'] }}</p>
    <p><strong>Cliente:</strong> {{ $o['cliente'] }}</p>
    @if($o['costureira'])<p><strong>Costureira:</strong> {{ $o['costureira'] }}</p>@endif
    <div class="fazer">{{ $o['o_que'] }}</div>
    <p><strong>Pronto até {{ \Illuminate\Support\Carbon::parse($o['prazo'])->format('d/m/Y') }}</strong></p>
    <p>Venda {{ $o['venda']['numero'] }}</p>
</body>
</html>
