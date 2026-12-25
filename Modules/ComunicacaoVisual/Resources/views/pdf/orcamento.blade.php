{{--
    Orçamento em PDF (UC-CVPDF-01 interno · UC-CVPDF-02 pelo link do cliente). Montado por
    Services/OrcamentoParaCliente, a mesma fonte da página do aceite: valores gravados, nunca custo ou margem.
    Cores fixas de propósito: é papel, não segue o tema da tela.
--}}
@php
    $brl = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
    $medida = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, ',', '.'), '0'), ',');
    $data = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->format('d/m/Y') : null;
    $linhas = array_filter([
        'Peças com acabamento' => $subtotal + $acabamentos, // a soma da coluna Valor
        'Instalação' => $custo_instalacao,
        'Entrega' => $custo_entrega,
        'Outros acréscimos' => $extras,
        'Desconto' => -$desconto,
    ], fn ($v) => (float) $v !== 0.0);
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
    .num { text-align: right; white-space: nowrap; }
    .acab { color: #555; font-size: 9pt; }
    table.totais { width: 80mm; margin-left: auto; margin-top: 4mm; border-collapse: collapse; }
    table.totais td { padding: 1mm 0; }
    table.totais tr.total td { border-top: 0.3mm solid #222; font-weight: bold; font-size: 11pt; padding-top: 2mm; }
    .rodape { margin-top: 8mm; color: #777; font-size: 8pt; }
</style>
</head>
<body>
    <h1>Orçamento {{ $numero }}</h1>
    <p class="sub">{{ $empresa }}{{ ! empty($opcao) ? ' · '.$opcao : '' }}</p>

    <table class="dados">
        <tr><th>Cliente</th><td>{{ $cliente ?? 'não informado' }}</td></tr>
        <tr><th>Emissão</th><td>{{ $data($data_emissao) ?? '—' }}</td></tr>
        <tr><th>Válido até</th><td>{{ $data($data_validade) ?? '—' }}</td></tr>
        @if ($data_prazo)
            <tr><th>Prazo de entrega</th><td>{{ $data($data_prazo) }}</td></tr>
        @endif
        @if (($sinal_pct ?? 0) > 0 || ! empty($parcelas_dias))
            <tr><th>Pagamento</th><td>{{ implode('. ', array_filter([
                ($sinal_pct ?? 0) > 0 ? 'Sinal de '.$medida($sinal_pct).'% para começar: '.$brl($sinal_valor) : null,
                empty($parcelas_dias) ? null : 'O que faltar, em '.implode(', ', $parcelas_dias).' dias depois da entrega',
            ])) }}</td></tr>
        @endif
        @if (! empty($pedido_cliente))
            <tr><th>Seu pedido de compra</th><td>{{ $pedido_cliente }}</td></tr>
        @endif
        @if (! empty($entregar_a) || ! empty($entregar_endereco))
            <tr><th>Entregar a</th><td>{{ implode(', ', array_filter([$entregar_a ?? null, $entregar_endereco ?? null])) }}</td></tr>
        @endif
    </table>

    <table class="itens">
        <thead>
            <tr>
                <th>Peça</th>
                <th class="num">Medida (m)</th>
                <th class="num">Qtd.</th>
                <th class="num">Valor</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($itens as $item)
                <tr>
                    <td>
                        {{ $item['descricao'] }}
                        @foreach ($item['acabamentos'] as $acab)
                            <br><span class="acab">+ {{ $acab['nome'] }}: {{ $brl($acab['valor']) }}</span>
                        @endforeach
                    </td>
                    <td class="num">@if ($item['por_peca'] ?? false) por peça @else {{ $medida($item['largura_m']) }} × {{ $medida($item['altura_m']) }} @endif</td>
                    <td class="num">{{ $item['quantidade'] }}</td>
                    <td class="num">{{ $brl($item['subtotal'] + $item['valor_acabamentos']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totais">
        @foreach ($linhas as $rotulo => $valor)
            <tr><td>{{ $rotulo }}</td><td class="num">{{ $brl($valor) }}</td></tr>
        @endforeach
        <tr class="total"><td>Total</td><td class="num">{{ $brl($total) }}</td></tr>
    </table>

    @if (! empty($por_conta_cliente))
        <p><strong>Fica por conta do cliente</strong><br>{!! nl2br(e($por_conta_cliente)) !!}</p>
    @endif

    <p class="rodape">Gerado em {{ $gerado_em }} pelo oimpresso.</p>
</body>
</html>
