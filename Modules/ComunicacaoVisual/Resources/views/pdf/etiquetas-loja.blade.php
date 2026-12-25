<!DOCTYPE html>
<html lang="pt-BR">
<head><meta charset="utf-8"><style>@page { margin: 12pt; } body { font-family: DejaVu Sans, sans-serif; margin: 0; color: #111; } .etiqueta { page-break-after: always; } .etiqueta:last-child { page-break-after: auto; } .loja { font-size: 15pt; font-weight: bold; margin: 4pt 0; } .onde { font-size: 9pt; } .volume { font-size: 20pt; font-weight: bold; margin-top: 6pt; } .topo { font-size: 8pt; }</style></head>
<body>
@foreach ($lojas as $l)
    @for ($n = 1; $n <= $volumes; $n++)
        <div class="etiqueta">
            <div class="topo">{{ $cliente }} · {{ $campanha }}</div>
            <div class="loja">{{ $l['codigo'] ? $l['codigo'].' · ' : '' }}{{ $l['nome'] }}</div>
            <div class="onde">{{ $l['endereco'] ?? 'Sem endereço' }}</div>
            <div class="volume">{{ $n }} de {{ $volumes }}</div>
            <div class="topo">{{ $l['os'] ? \Modules\ComunicacaoVisual\Services\NumeroDaOs::com($l['os']) : 'Ainda sem OS' }}@if ($l['onda']) · Onda {{ $l['onda'] }}@endif</div>
        </div>
    @endfor
@endforeach
</body>
</html>
