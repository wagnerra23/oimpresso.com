{{-- Documento gerado do Direitos em A4 (US-DIREITOS-004). Texto puro do modelo, com quebras de linha. --}}
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<title>{{ $titulo }}</title>
<style>
    @page { margin: 22mm 20mm 20mm 22mm; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 11pt; line-height: 1.5; color: #1d1b2e; }
    .rodape { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 7.5pt; color: #6b6b80; }
</style>
</head>
<body>
    <div class="texto">{!! nl2br(e($texto)) !!}</div>
    <div class="rodape">Gerado no oimpresso em {{ $emitido }} · confira antes de assinar</div>
</body>
</html>
