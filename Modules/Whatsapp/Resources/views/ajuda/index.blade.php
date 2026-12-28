<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $artigo['titulo'] ?? 'Ajuda' }} · {{ $empresa }}</title>
    <style>
        :root { color-scheme: light dark; }
        body { font: 16px/1.6 system-ui, sans-serif; max-width: 720px; margin: 0 auto; padding: 24px 16px 64px; }
        h1 { font-size: 24px; line-height: 1.25; margin: 16px 0; }
        input { font: inherit; width: 100%; box-sizing: border-box; padding: 10px 12px; border: 1px solid GrayText; border-radius: 8px; background: Canvas; color: CanvasText; }
        ul { list-style: none; padding: 0; } li { padding: 12px 0; border-bottom: 1px solid color-mix(in srgb, CanvasText 15%, transparent); }
        a { color: LinkText; } .resumo, .empresa { opacity: .75; font-size: 14px; } .texto { white-space: pre-line; }
    </style>
</head>
<body>
    <div class="empresa">{{ $empresa }}</div>
    @if ($artigo)
        <p><a href="{{ route('atendimento.ajuda.index', $codigo) }}">Todos os artigos</a></p>
        <h1>{{ $artigo['titulo'] }}</h1>
        <div class="texto">{{ $artigo['texto'] }}</div>
    @else
        <h1>Como podemos ajudar?</h1>
        <form method="get"><input type="search" name="q" value="{{ $q }}" placeholder="Digite sua dúvida e aperte Enter" aria-label="Procurar nos artigos"></form>
        <ul>
            @forelse ($artigos as $a)
                <li><a href="{{ route('atendimento.ajuda.artigo', [$codigo, $a['id']]) }}">{{ $a['titulo'] }}</a><div class="resumo">{{ $a['resumo'] }}</div></li>
            @empty
                <li>Nenhum artigo encontrado{{ $q !== '' ? ' para "'.$q.'"' : '' }}.</li>
            @endforelse
        </ul>
    @endif
</body>
</html>
