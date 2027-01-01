{{--
    Orçamento da venda em PDF (US-SELL-087 · UC-V446). Montado por App\Services\Sells\OrcamentoDaVendaEmPdf,
    só com valores gravados; nunca custo, perda, mínimo por peça ou nota interna. Mesmo papel do orçamento
    da Comunicação Visual (comunicacao-visual::pdf.orcamento). Cores fixas de propósito: é papel, não segue o tema.
--}}
@php
    $brl = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
    $tres = fn ($v) => number_format((float) $v, 3, ',', '.');
    $curto = fn ($v) => rtrim(rtrim(number_format((float) $v, 4, ',', '.'), '0'), ',');
    $quanto = fn (array $a) => match ($a['tipo']) {
        'unitario' => ': '.$curto($a['base']).' un',
        'm_linear', 'emenda' => ': '.$tres($a['base']).' m',
        'm2' => ': '.$tres($a['base']).' m²',
        default => '',
    };
    $linhas = array_filter([['Subtotal', $subtotal], ['Desconto', -$desconto], ['Frete', $frete], ...array_map(fn (array $v) => [$v['nome'], $v['valor']], $aParte), ['Outros valores', $outros]], fn (array $l) => (float) $l[1] !== 0.0);
@endphp
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<title>Orçamento {{ $numero }}</title>
<style>
    @page { margin: 16mm 14mm; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 10pt; color: #222; }
    h1 { font-size: 15pt; margin: 0 0 1mm; }
    .sub { color: #555; margin: 0 0 6mm; }
    table.dados { width: 100%; border-collapse: collapse; margin-bottom: 5mm; }
    table.dados th { text-align: left; width: 32mm; color: #555; font-weight: normal; padding: 1mm 0; vertical-align: top; }
    table.dados td { padding: 1mm 0; vertical-align: top; }
    table.itens { width: 100%; border-collapse: collapse; }
    table.itens th { text-align: left; color: #555; font-weight: normal; border-bottom: 0.3mm solid #bbb; padding: 1.5mm 1mm; }
    table.itens td { border-bottom: 0.2mm solid #ddd; padding: 1.5mm 1mm; vertical-align: top; }
    .num, table.itens th.num { text-align: right; white-space: nowrap; }
    .det { color: #555; font-size: 9pt; }
    table.totais { width: 80mm; margin-left: auto; margin-top: 4mm; border-collapse: collapse; }
    table.totais td { padding: 1mm 0; }
    table.totais tr.total td { border-top: 0.3mm solid #222; font-weight: bold; font-size: 11pt; padding-top: 2mm; }
    .obs { margin-top: 6mm; white-space: pre-line; }
</style>
</head>
<body>
    <h1>Orçamento {{ $numero }}</h1>
    <p class="sub">{{ $empresa }}</p>

    <table class="dados">
        <tr><th>Cliente</th><td>{{ $cliente ?? 'não informado' }}</td></tr>
        <tr><th>Data</th><td>{{ $data }}</td></tr>
    </table>

    <table class="itens">
        <thead>
            <tr>
                <th>Item</th>
                <th class="num">Medida (alt. × larg.)</th>
                <th class="num">Quantidade</th>
                <th class="num">Valor</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($itens as $item)
                <tr>
                    <td>
                        {{ $item['nome'] }}
                        @foreach ($item['acabamentos'] as $acab)
                            <br><span class="det">+ {{ $acab['nome'] }}{{ $quanto($acab) }}</span>
                        @endforeach
                        @if ($item['nota'] !== '')
                            <br><span class="det">{{ $item['nota'] }}</span>
                        @endif
                    </td>
                    <td class="num">
                        @if ($item['largura'] !== null)
                            {{ $item['altura'] !== null ? $tres($item['altura']).' × ' : '' }}{{ $tres($item['largura']) }} m
                        @else
                            —
                        @endif
                    </td>
                    <td class="num">
                        @if ($item['pecas'] !== null)
                            {{ $item['pecas'] }} {{ $item['pecas'] === 1 ? 'peça' : 'peças' }}
                            @if ($item['area'] !== null)
                                <br><span class="det">{{ $tres($item['area']) }} m²</span>
                            @endif
                        @else
                            {{ $curto($item['quantidade']) }} {{ $item['unidade'] }}
                        @endif
                    </td>
                    <td class="num">{{ $brl($item['total']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totais">
        @foreach ($linhas as [$rotulo, $valor])
            <tr><td>{{ $rotulo }}</td><td class="num">{{ $brl($valor) }}</td></tr>
        @endforeach
        <tr class="total"><td>Total</td><td class="num">{{ $brl($total) }}</td></tr>
    </table>

    @if ($observacao !== '')
        <p class="obs">{{ $observacao }}</p>
    @endif
</body>
</html>
