{{-- Comprovante da condicional (UC-VLOJ-108): o que o cliente levou, prazo e assinatura. ?papel=80 (bobina) ou a4.
     CSS inline: abre em aba própria, fora do layout do sistema. --}}
@php
    $brl = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
    $data = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('d/m/Y') : '—';
    $qtd = fn ($q) => rtrim(rtrim(number_format((float) $q, 4, ',', '.'), '0'), ',');
    $bobina = $papel === '80';
    $pecas = array_sum(array_column($itens, 'saiu'));
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Condicional {{ $condicional['numero'] }}</title>
    <style>
        @page { size: {{ $bobina ? '80mm auto' : 'A4' }}; margin: {{ $bobina ? '3mm' : '15mm' }}; }
        * { box-sizing: border-box; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: {{ $bobina ? '9pt' : '11pt' }}; color: #000; margin: 0 auto; padding: 8px;
            max-width: {{ $bobina ? '74mm' : '180mm' }}; line-height: 1.35; }
        h1 { font-size: {{ $bobina ? '12pt' : '16pt' }}; margin: 0; }
        h2 { font-size: {{ $bobina ? '11pt' : '13pt' }}; margin: 10px 0 6px; }
        p { margin: 2px 0; }
        table { width: 100%; border-collapse: collapse; margin: 8px 0; }
        th, td { border-bottom: 1px solid #000; padding: 4px 2px; text-align: left; vertical-align: top; }
        .n { text-align: right; white-space: nowrap; }
        .prazo { border: 2px solid #000; padding: 6px; margin: 8px 0; font-weight: bold; text-align: center; }
        .assina { border-top: 1px solid #000; margin-top: {{ $bobina ? '36px' : '56px' }}; padding-top: 4px; text-align: center; }
        .acoes { margin-bottom: 12px; }
        .acoes button, .acoes a { font-size: 11pt; padding: 8px 12px; margin-right: 8px; }
        @media print { .acoes { display: none; } body { padding: 0; } }
    </style>
</head>
<body>
    <div class="acoes">
        <button type="button" onclick="window.print()">Imprimir</button>
        <a href="?papel={{ $bobina ? 'a4' : '80' }}">{{ $bobina ? 'Ver em A4' : 'Ver em bobina de 80 mm' }}</a>
    </div>

    <h1>{{ $empresa }}</h1>
    <p>{{ $loja->name ?? '' }}@if(! empty($loja->landmark)), {{ $loja->landmark }}@endif @if(! empty($loja->city)) · {{ $loja->city }}/{{ $loja->state }}@endif</p>
    @if(! empty($loja->mobile))<p>Telefone: {{ $loja->mobile }}</p>@endif

    <h2>Condicional {{ $condicional['numero'] }}</h2>
    <p><strong>Cliente:</strong> {{ $cliente->name ?? $condicional['revendedor'] }}</p>
    @if(! empty($cliente->cpf_cnpj))<p><strong>CPF/CNPJ:</strong> {{ $cliente->cpf_cnpj }}</p>@endif
    @if(! empty($cliente->mobile))<p><strong>Celular:</strong> {{ $cliente->mobile }}</p>@endif
    @if(! empty($condicional['vendedora']))<p><strong>Atendimento:</strong> {{ $condicional['vendedora'] }}</p>@endif
    <p><strong>Saída:</strong> {{ $data($condicional['saida_em']) }}</p>

    <div class="prazo">Devolver até {{ $data($condicional['devolver_ate']) }}</div>

    <table>
        <thead>
            <tr><th>Peça</th>@unless($bobina)<th>Tamanho/cor</th><th>Código</th>@endunless<th class="n">Qtd</th><th class="n">Valor</th>@unless($bobina)<th class="n">Total</th>@endunless</tr>
        </thead>
        <tbody>
            @foreach($itens as $i)
                <tr>
                    <td>{{ $i['nome'] }}@if($bobina)<br>{{ $i['grade'] ? $i['grade'].' · ' : '' }}{{ $i['sku'] }}@endif</td>
                    @unless($bobina)<td>{{ $i['grade'] ?: '—' }}</td><td>{{ $i['sku'] }}</td>@endunless
                    <td class="n">{{ $qtd($i['saiu']) }}</td>
                    <td class="n">{{ $brl($i['preco']) }}</td>
                    @unless($bobina)<td class="n">{{ $brl($i['saiu'] * $i['preco']) }}</td>@endunless
                </tr>
            @endforeach
        </tbody>
    </table>
    <p><strong>{{ $qtd($pecas) }} {{ $pecas == 1 ? 'peça' : 'peças' }} · Total {{ $brl($total) }}</strong></p>
    @if(! empty($condicional['observacao']))<p>Observação: {{ $condicional['observacao'] }}</p>@endif

    <p style="margin-top: 10px">Recebi as peças acima para provar. Devolvo até a data combinada, com etiqueta e sem uso, ou fico com elas pelos valores acima.</p>
    <p>Este comprovante não é documento fiscal.</p>

    <div class="assina">{{ $cliente->name ?? $condicional['revendedor'] }}</div>
</body>
</html>
