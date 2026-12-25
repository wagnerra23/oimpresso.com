{{-- Resumo do que foi contratado (US-CRM-107), para conferir e assinar. Não é modelo jurídico: as cláusulas são da empresa. --}}
@php
    $brl = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
    $qtd = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, ',', '.'), '0'), ',');
@endphp
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<title>Contrato {{ $c['id'] }}</title>
@include('crm::vendas._papel')
</head>
<body>
    <h1>{{ $c['aditivo'] ? 'Aditivo' : 'Contrato' }} {{ $c['id'] }}</h1>
    <p class="sub">{{ $titulo }}</p>
    <table class="dados">
        <tr><th>Quem vende</th><td>{{ $empresa }}</td></tr>
        <tr><th>Quem contrata</th><td>{{ $cliente }}{{ $documento ? ' · '.$documento : '' }}</td></tr>
        <tr><th>Primeira cobrança</th><td>{{ $c['inicio'] ?? 'a combinar' }}</td></tr>
        <tr><th>Aceito por</th><td>{{ $c['aceito_por'] ? $c['aceito_por'].', em '.$c['aceito_em'] : 'valor confirmado pela equipe' }}</td></tr>
    </table>
    @if ($c['itens'])
        <table class="itens">
            <thead><tr><th>Item</th><th class="num">Qtd.</th><th class="num">Total</th></tr></thead>
            <tbody>@foreach ($c['itens'] as $i)<tr><td>{{ $i['descricao'] }}<br><span class="fraco">{{ $i['tipo'] === 'mensal' ? 'por mês' : 'uma vez' }}{{ ! empty($i['loja']) ? ' · '.$i['loja'] : '' }}</span></td><td class="num">{{ $qtd($i['quantidade']) }}</td><td class="num">{{ $brl($i['total']) }}</td></tr>@endforeach</tbody>
        </table>
    @endif
    <table class="totais">
        <tr class="total"><td>Por mês</td><td class="num">{{ $brl($c['valor_mensal']) }}</td></tr>
        <tr class="total"><td>Uma vez</td><td class="num">{{ $brl($c['valor_unico']) }}</td></tr>
        @if ($c['aditivos'] || $c['aditivo'])<tr><td>Mensalidade com os aditivos</td><td class="num">{{ $brl($c['mensal_com_aditivos']) }}</td></tr>@endif
    </table>
    @if ($c['prometido'])<h2>O que foi combinado</h2><p>{!! nl2br(e($c['prometido'])) !!}</p>@endif
    <table class="assinar"><tr><td><span>{{ $empresa }}</span></td><td><span>{{ $cliente }}</span></td></tr></table>
    <p class="rodape">Gerado em {{ $gerado_em }}. Código do contrato: {{ $codigo }}</p>
</body>
</html>
