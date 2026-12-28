{{--
    Carnê do crediário: uma folha destacável por parcela, com o canhoto da loja ao lado (App\Services\Loja\CarneImpresso).
    A4 (três por página) ou bobina de 80 mm (?papel=80). Cores fixas de propósito: é papel, não segue o tema.
--}}
@php
    $brl = fn (int $c) => 'R$ '.number_format($c / 100, 2, ',', '.');
    $dia = fn (string $d) => \Illuminate\Support\Carbon::parse($d)->format('d/m/Y');
    $emParte = fn (array $p) => $p['situacao'] === 'aberta' && ($p['falta'] ?? $p['centavos']) < $p['centavos'];
    $rotulo = ['paga' => 'PAGA', 'substituida' => 'RENEGOCIADA, NÃO RECEBER'];
@endphp
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Carnê {{ $referencia }}</title>
<style>
    @page { size: {{ $bobina ? '80mm auto' : 'A4' }}; margin: {{ $bobina ? '3mm' : '10mm' }}; }
    * { box-sizing: border-box; }
    body { font-family: Arial, Helvetica, sans-serif; font-size: 10pt; color: #000; margin: 0; background: #fff; }
    .folha { display: flex; border: 0.3mm solid #000; margin-bottom: 4mm; min-height: 82mm; break-inside: avoid; page-break-inside: avoid; }
    .canhoto { width: 34%; border-right: 0.3mm dashed #000; padding: 3mm; }
    .parte { flex: 1; padding: 3mm; }
    .corte { border-top: 0.3mm dashed #000; margin-bottom: 4mm; }
    h1 { font-size: 12pt; margin: 0 0 1mm; }
    .menor { font-size: 8.5pt; }
    dl { margin: 2mm 0 0; }
    dt { font-size: 8pt; }
    dd { margin: 0 0 1.5mm; font-weight: bold; }
    .grande dd { font-size: 13pt; }
    .situacao { border: 0.4mm solid #000; padding: 1mm 2mm; font-weight: bold; display: inline-block; }
    .recibo { margin-top: 4mm; border-top: 0.2mm solid #000; padding-top: 1mm; }
    .botao { padding: 3mm; }
    @if ($bobina)
    body { width: 74mm; }
    .folha { display: block; border: 0; min-height: 0; margin: 0; }
    .canhoto { width: auto; border-right: 0; border-top: 0.3mm dashed #000; }
    .folha + .folha { break-before: page; page-break-before: always; }
    @endif
    @media print { .botao { display: none; } }
</style>
</head>
<body>
<div class="botao">
    <button type="button" onclick="window.print()">Imprimir</button>
    <a href="?papel={{ $bobina ? 'a4' : '80' }}">{{ $bobina ? 'Ver em folha A4' : 'Ver em bobina de 80 mm' }}</a>
</div>
@foreach ($parcelas as $p)
    @php ob_start(); @endphp
    <div class="canhoto">
        <strong>Via da loja</strong>
        <dl>
            <dt>Parcela</dt><dd>{{ $p['numero'] }} de {{ $p['de'] }}</dd>
            <dt>Vencimento</dt><dd>{{ $dia($p['vencimento']) }}</dd>
            @if ($emParte($p))
                <dt>Já recebido</dt><dd>{{ $brl($p['centavos'] - $p['falta']) }} de {{ $brl($p['centavos']) }}</dd>
                <dt>Falta pagar</dt><dd>{{ $brl($p['falta']) }}</dd>
            @else
                <dt>Valor</dt><dd>{{ $brl($p['centavos']) }}</dd>
            @endif
            <dt>Cliente</dt><dd>{{ $cliente }}</dd>
            <dt>Referência</dt><dd>{{ $referencia }}</dd>
        </dl>
        <div class="recibo menor">Recebido em ____/____/______ · R$ ______________</div>
    </div>
    @php $canhoto = ob_get_clean(); @endphp
    <section class="folha" data-parcela="{{ $p['numero'] }}">
        @unless ($bobina) {!! $canhoto !!} @endunless
        <div class="parte">
            <h1>{{ $empresa }}</h1>
            <div class="menor">{{ implode(' · ', array_filter([$loja, $empresa_doc, $telefone])) }}</div>
            @isset($rotulo[$p['situacao']])
                <p><span class="situacao">{{ $rotulo[$p['situacao']] }}</span></p>
            @endisset
            <dl class="grande">
                <dt>Parcela</dt><dd>{{ $p['numero'] }} de {{ $p['de'] }}</dd>
                <dt>Vencimento</dt><dd>{{ $dia($p['vencimento']) }}</dd>
                @if ($emParte($p))
                <dt>Já recebido</dt><dd>{{ $brl($p['centavos'] - $p['falta']) }} de {{ $brl($p['centavos']) }}</dd>
                <dt>Falta pagar</dt><dd>{{ $brl($p['falta']) }}</dd>
            @else
                <dt>Valor</dt><dd>{{ $brl($p['centavos']) }}</dd>
            @endif
            </dl>
            <dl>
                <dt>Cliente</dt><dd>{{ $cliente }}</dd>
                <dt>Referência</dt><dd>{{ $referencia }}, de {{ $dia($emissao) }}</dd>
                @if ($retirou)
                    <dt>Quem retirou</dt><dd>{{ $retirou }}</dd>
                @endif
            </dl>
            @if ($encargos !== '')
                <div class="menor">{{ $encargos }}</div>
            @endif
            <div class="recibo menor">Recebido em ____/____/______ · R$ ______________ · Visto ______________</div>
        </div>
        @if ($bobina) {!! $canhoto !!} @endif
    </section>
@endforeach
</body>
</html>
