<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 12pt; }
    body { font-family: DejaVu Sans, sans-serif; margin: 0; color: #111; }
    .etiqueta { page-break-after: always; }
    .etiqueta:last-child { page-break-after: auto; }
    .empresa { font-size: 8pt; }
    .numero { font-size: 17pt; font-weight: bold; margin: 6pt 0 2pt; }
    .cliente { font-size: 11pt; }
    .volume { font-size: 24pt; font-weight: bold; margin-top: 6pt; }
    .rodape { font-size: 8pt; margin-top: 6pt; }
</style>
</head>
<body>
@for ($n = 1; $n <= (int) $e->volumes; $n++)
    <div class="etiqueta">
        <div class="empresa">{{ $empresa }}</div>
        <div class="numero">{{ $e->numero }}</div>
        <div class="cliente">{{ ($e->entregar_a ?? null) ?: ($e->cliente ?? 'Balcão') }}</div>
        <div class="rodape">{{ \Illuminate\Support\Str::limit($pecas, 90) }}</div>
        <div class="volume">{{ $n }} de {{ (int) $e->volumes }}</div>
        <div class="rodape">{{ \Illuminate\Support\Carbon::parse($e->created_at)->format('d/m/Y') }}@if ($e->prateleira) · Prateleira {{ $e->prateleira }}@endif @if (! empty($e->transportadora)) · {{ $e->transportadora }}@endif @if (! empty($e->rastreio)) · {{ $e->rastreio }}@endif</div>
    </div>
@endfor
</body>
</html>
