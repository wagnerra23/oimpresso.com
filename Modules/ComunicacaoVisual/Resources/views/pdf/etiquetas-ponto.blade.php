<!DOCTYPE html>
<html lang="pt-BR">
<head><meta charset="utf-8"><style>@page { margin: 12pt; } body { font-family: DejaVu Sans, sans-serif; margin: 0; color: #111; } .etiqueta { page-break-after: always; } .etiqueta:last-child { page-break-after: auto; } .etiqueta { text-align: center; } .numero { font-size: 16pt; font-weight: bold; } .pequeno { font-size: 7pt; }</style></head>
<body>
@foreach ($pontos as $p)
    <div class="etiqueta">
        <div class="numero">{{ $p['numero'] }}</div>
        <img src="data:image/png;base64,{{ $p['qr'] }}" width="92" height="92" alt="">
        <div class="pequeno">{{ \Illuminate\Support\Str::limit($p['descricao'], 40) }}</div>
        <div class="pequeno">{{ $local }} · aponte a câmera para pedir manutenção</div>
    </div>
@endforeach
</body>
</html>
