<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 40pt; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 10pt; color: #111; margin: 0; }
    h1 { font-size: 16pt; margin: 4pt 0 12pt; }
    h2 { font-size: 11pt; margin: 18pt 0 6pt; }
    table { width: 100%; border-collapse: collapse; }
    th, td { text-align: left; padding: 5pt 4pt; border-bottom: 1px solid #ccc; vertical-align: top; }
    th { font-size: 8pt; }
    .resultado { font-size: 13pt; font-weight: bold; margin-top: 18pt; }
</style>
</head>
<body>
    <div>{{ $empresa }}</div>
    <h1>Laudo de qualidade da {{ \Modules\ComunicacaoVisual\Services\NumeroDaOs::com($numero) }}</h1>
    <table>
        <tr><th>Cliente</th><td>{{ $cliente ?? 'Balcão' }}</td></tr>
        @if ($entregar_a)<tr><th>Entregue a</th><td>{{ $entregar_a }}</td></tr>@endif
        @if ($pedido)<tr><th>Pedido do cliente</th><td>{{ $pedido }}</td></tr>@endif
        <tr><th>Conferido em</th><td>{{ $quando }}, por {{ $responsavel }}</td></tr>
    </table>
    <h2>Peças</h2>
    <table>
        <tr><th>Peça</th><th>Medida</th><th>Quantidade</th></tr>
        @foreach ($pecas as $p)
            <tr><td>{{ $p['descricao'] }}</td><td>{{ number_format((float) $p['largura_m'], 2, ',', '.') }} × {{ number_format((float) $p['altura_m'], 2, ',', '.') }} m</td><td>{{ (int) $p['quantidade'] }}</td></tr>
        @endforeach
    </table>
    <h2>Conferência</h2>
    <table>
        <tr><th>O que foi conferido</th><th>Medido</th><th>Resultado</th></tr>
        @foreach ($verificacoes as $v)
            <tr><td>{{ $v['o_que'] }}</td><td>{{ $v['medido'] ?? '' }}</td><td>{{ $v['ok'] ? 'Certo' : 'Fora do combinado' }}</td></tr>
        @endforeach
    </table>
    @if ($observacoes)<p>{{ $observacoes }}</p>@endif
    <p class="resultado">{{ $aprovado ? 'Lote aprovado' : 'Lote reprovado' }}</p>
</body>
</html>
