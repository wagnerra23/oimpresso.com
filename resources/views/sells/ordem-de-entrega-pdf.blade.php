{{--
    Ordem de entrega da venda em PDF (US-SELL-081 · UC-V462). Montada por App\Services\Sells\OrdemDeEntregaDaVendaEmPdf,
    só com valores gravados; nunca custo, perda, preço por m² ou nota interna. Itens e totais no desenho do orçamento
    (sells.orcamento-pdf). Cores fixas de propósito: é papel, não segue o tema.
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
    $cabeca = implode(' · ', array_filter([$loja['cnpj'] ? 'CNPJ '.$loja['cnpj'] : null, $loja['endereco'], $loja['telefone']]));
    $entrou = array_sum(array_column($recebido, 'valor'));
@endphp
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<title>Ordem de entrega {{ $numero }}</title>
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
    h2 { font-size: 10.5pt; margin: 0 0 1mm; }
    table.lado { width: 100%; border-collapse: collapse; margin-top: 6mm; }
    table.lado > tbody > tr > td { width: 50%; vertical-align: top; padding: 0 3mm 0 0; }
    table.lado > tbody > tr > td + td { padding: 0 0 0 3mm; }
    .obs { margin-top: 5mm; white-space: pre-line; }
    .recebi { margin-top: 12mm; page-break-inside: avoid; }
    .recebi p { margin: 0 0 16mm; }
    table.assina { width: 100%; border-collapse: collapse; }
    table.assina td { border-top: 0.3mm solid #222; padding-top: 1mm; color: #555; font-size: 9pt; }
    table.assina td.vao { border: 0; width: 8mm; }
</style>
</head>
<body>
    <h1>Ordem de entrega {{ $numero }}</h1>
    <p class="sub">{{ $loja['nome'] ?: $empresa }}@if ($cabeca !== '')<br>{{ $cabeca }}@endif</p>

    <table class="dados">
        <tr><th>Cliente</th><td>{{ $cliente ?? 'não informado' }}{{ $telefone !== '' ? ' · '.$telefone : '' }}</td></tr>
        <tr><th>Data</th><td>{{ $data }}</td></tr>
        @if ($entrega !== '')<tr><th>Entregar em</th><td>{{ $entrega }}</td></tr>@endif
        @if ($vendedor !== '')<tr><th>Atendido por</th><td>{{ $vendedor }}</td></tr>@endif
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
                        @if ($item['devolvida'] > 0)
                            <br><span class="det">devolvido: {{ $curto($item['devolvida']) }} {{ $item['area'] !== null ? 'm²' : $item['unidade'] }}</span>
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
        @if ($devolvido > 0)
            <tr><td>Já devolvido pelo cliente</td><td class="num">{{ $brl($devolvido) }}</td></tr>
        @endif
    </table>

    <table class="lado"><tbody><tr>
        <td>
            <h2>Caixa</h2>
            <table class="itens">
                @forelse ($recebido as $r)
                    <tr><td>{{ $r['data'] }}</td><td>{{ $r['forma'] }}</td><td class="num">{{ $brl($r['valor']) }}</td></tr>
                @empty
                    <tr><td>{{ $semCobranca ? 'Sem recebimento.' : 'Nada recebido até agora.' }}</td></tr>
                @endforelse
                @if (count($recebido) > 1)
                    <tr><td colspan="2"><b>Recebido</b></td><td class="num"><b>{{ $brl($entrou) }}</b></td></tr>
                @endif
            </table>
        </td>
        <td>
            <h2>{{ $semCobranca ? 'Bonificação' : 'Parcelas a receber' }}</h2>
            <table class="itens">
                @forelse ($parcelas as $p)
                    <tr><td>{{ $p['numero'] }}</td><td>{{ $p['vencimento'] }}{{ $p['forma'] !== '' ? ' · '.$p['forma'] : '' }}</td><td class="num">{{ $brl($p['valor']) }}</td></tr>
                @empty
                    <tr><td>{{ $semCobranca ? 'Entrega sem cobrança.' : 'Venda quitada.' }}</td></tr>
                @endforelse
                @if ($falta > 0)
                    <tr><td colspan="2"><b>Falta receber</b></td><td class="num"><b>{{ $brl($falta) }}</b></td></tr>
                @endif
                @if ($aDescontar > 0)
                    <tr><td colspan="2">Devolução a descontar</td><td class="num">{{ $brl($aDescontar) }}</td></tr>
                    <tr><td colspan="2"><b>Fica a pagar</b></td><td class="num"><b>{{ $brl($falta - $aDescontar) }}</b></td></tr>
                @endif
            </table>
        </td>
    </tr></tbody></table>

    @if ($observacao !== '')
        <p class="obs">{{ $observacao }}</p>
    @endif

    <div class="recebi">
        <p>Recebi os itens desta ordem, conferidos.</p>
        <table class="assina"><tr><td>Nome e assinatura</td><td class="vao"></td><td>Documento</td><td class="vao"></td><td>Data e hora</td></tr></table>
    </div>
</body>
</html>
