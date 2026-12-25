{{--
    Nota promissória única do crediário, com a lista das parcelas e a linha de assinatura (App\Services\Loja\CarneImpresso).
    Cores fixas de propósito: é papel, não segue o tema. A assinatura é da cliente, à mão: o sistema não assina.
--}}
@php
    $brl = fn (int $c) => 'R$ '.number_format($c / 100, 2, ',', '.');
    $dia = fn (string $d) => \Illuminate\Support\Carbon::parse($d)->format('d/m/Y');
    $ultima = $parcelas[count($parcelas) - 1];
@endphp
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Nota promissória {{ $referencia }}</title>
<style>
    @page { size: A4; margin: 16mm; }
    body { font-family: Arial, Helvetica, sans-serif; font-size: 11pt; line-height: 1.5; color: #000; background: #fff; margin: 0; }
    .nota { border: 0.4mm solid #000; padding: 8mm; }
    h1 { font-size: 16pt; margin: 0 0 4mm; }
    table { width: 100%; border-collapse: collapse; margin: 4mm 0; }
    th, td { text-align: left; border-bottom: 0.2mm solid #000; padding: 1mm; }
    .num { text-align: right; }
    .assinatura { margin-top: 22mm; border-top: 0.3mm solid #000; width: 110mm; padding-top: 1mm; }
    .botao { padding: 3mm; }
    @media print { .botao { display: none; } }
</style>
</head>
<body>
<div class="botao"><button type="button" onclick="window.print()">Imprimir</button></div>
<div class="nota">
    <h1>Nota promissória</h1>
    <p><strong>Valor: {{ $brl($total) }}</strong><br>
    Referência: {{ $referencia }} · Último vencimento: {{ $dia($ultima['vencimento']) }}</p>
    <p>
        Pagarei por esta única via de nota promissória a <strong>{{ $empresa }}</strong>{{ $empresa_doc !== '' ? ", documento {$empresa_doc}," : ',' }}
        ou à sua ordem, a quantia de <strong>{{ $brl($total) }}</strong>{{ $total_extenso !== '' ? " ({$total_extenso})" : '' }},
        em {{ count($parcelas) }} {{ count($parcelas) === 1 ? 'parcela' : 'parcelas' }}, nas datas abaixo{{ $cidade !== '' ? ", na praça de {$cidade}" : '' }}.
    </p>
    <table>
        <thead><tr><th>Parcela</th><th>Vencimento</th><th class="num">Valor</th></tr></thead>
        <tbody>
        @foreach ($parcelas as $p)
            <tr><td>{{ $p['numero'] }} de {{ $p['de'] }}</td><td>{{ $dia($p['vencimento']) }}</td><td class="num">{{ $brl($p['centavos']) }}</td></tr>
        @endforeach
        </tbody>
    </table>
    @if ($encargos !== '')
        <p>{{ $encargos }}</p>
    @endif
    <p>{{ $cidade !== '' ? "{$cidade}, " : '' }}{{ $dia($emissao) }}</p>
    <div class="assinatura">
        {{ $cliente }}<br>
        CPF: {{ $cliente_doc !== '' ? $cliente_doc : '______________________' }}<br>
        {{ $cliente_endereco }}
    </div>
</div>
</body>
</html>
