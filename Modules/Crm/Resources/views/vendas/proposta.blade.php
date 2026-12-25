{{-- Proposta em PDF (US-CRM-105). Mesma fonte da página do cliente: OfertaService::documento. Cores fixas de propósito: é papel. --}}
@php
    $brl = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
    $qtd = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, ',', '.'), '0'), ',');
@endphp
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<title>Proposta {{ $p['numero'] }}</title>
@include('crm::vendas._papel')
</head>
<body>
    <h1>{{ $p['titulo'] }}</h1>
    <p class="sub">{{ $p['empresa'] }} · proposta {{ $p['numero'] }}, versão {{ $p['versao'] }}</p>
    <table class="dados">
        <tr><th>Para</th><td>{{ $p['cliente'] ?: 'não informado' }}</td></tr>
        <tr><th>Válida até</th><td>{{ $p['valida_ate'] }}</td></tr>
    </table>
    @if ($p['texto'])<p>{!! nl2br(e($p['texto'])) !!}</p>@endif
    @foreach ($p['opcoes'] as $o)
        <h2>{{ count($p['opcoes']) > 1 ? 'Opção '.$o['opcao'].': '.$o['nome'] : 'O que está incluído' }}</h2>
        <table class="itens">
            <thead><tr><th>Item</th><th class="num">Qtd.</th><th class="num">Preço</th><th class="num">Desconto</th><th class="num">Total</th></tr></thead>
            <tbody>
                @foreach ($o['itens'] as $i)
                    <tr>
                        <td>{{ $i['descricao'] }}<br><span class="fraco">{{ $i['tipo'] === 'mensal' ? 'por mês' : 'uma vez' }}{{ $i['loja'] ? ' · '.$i['loja'] : '' }}{{ $i['horas'] ? ' · '.$i['horas'].' h incluídas' : '' }}</span></td>
                        <td class="num">{{ $qtd($i['quantidade']) }}</td><td class="num">{{ $brl($i['preco']) }}</td><td class="num">{{ $i['desconto_pct'] > 0 ? $qtd($i['desconto_pct']).'%' : '' }}</td><td class="num">{{ $brl($i['total']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <table class="totais">
            @if ($o['desconto'] > 0)<tr><td>Desconto</td><td class="num">{{ $brl($o['desconto']) }}</td></tr>@endif
            @if ($o['mensal'] > 0)<tr class="total"><td>Por mês</td><td class="num">{{ $brl($o['mensal']) }}</td></tr>@endif
            @if ($o['unico'] > 0)<tr class="total"><td>Uma vez</td><td class="num">{{ $brl($o['unico']) }}</td></tr>@endif
        </table>
    @endforeach
    @if ($p['comparativo'])
        <h2>O que muda</h2>
        <table class="itens"><thead><tr><th></th><th>Hoje</th><th>Depois</th></tr></thead><tbody>
            @foreach ($p['comparativo'] as $c)<tr><td>{{ $c['item'] }}</td><td>{{ $c['hoje'] ?? '' }}</td><td>{{ $c['depois'] ?? '' }}</td></tr>@endforeach
        </tbody></table>
    @endif
    <p class="rodape">Gerado em {{ $gerado_em }}.</p>
</body>
</html>
