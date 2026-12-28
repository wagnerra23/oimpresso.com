<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>{{ $titulo }}</title>
<style>
:root{color-scheme:light dark}
body{margin:0;min-height:100vh;display:grid;place-items:center;font:16px/1.5 system-ui,sans-serif;background:Canvas;color:CanvasText}
main{width:min(30rem,100% - 2rem);padding:1.5rem 0}
h1{font-size:1.5rem;line-height:1.25;margin:0 0 .75rem;text-wrap:balance}
p{margin:0 0 1rem}
.clinica{font-size:.9rem;opacity:.75;margin:0 0 .5rem}
fieldset{border:0;margin:0 0 1rem;padding:0;display:grid;grid-template-columns:repeat(6,1fr);gap:.5rem}
legend{position:absolute;clip-path:inset(50%)}
.nota{display:block;position:relative}
.nota input{position:absolute;inset:0;opacity:0;width:100%;height:100%;margin:0;cursor:pointer}
.nota span{display:grid;place-items:center;min-height:2.75rem;border:1px solid GrayText;border-radius:.5rem}
.nota input:checked+span{background:CanvasText;color:Canvas}
.nota input:focus-visible+span,button:focus-visible,textarea:focus-visible{outline:3px solid Highlight;outline-offset:2px}
textarea{width:100%;box-sizing:border-box;font:inherit;padding:.75rem;border-radius:.5rem;border:1px solid GrayText;margin:.25rem 0 1rem}
button{width:100%;min-height:3rem;font:inherit;font-weight:600;border:0;border-radius:.5rem;background:CanvasText;color:Canvas;cursor:pointer}
</style>
</head>
<body>
<main>
@if($clinica)<p class="clinica">{{ $clinica }}</p>@endif
<h1>{{ $titulo }}</h1>
@if($texto !== '')<p>{{ $texto }}</p>@endif
@if($acao)
<form method="post" action="{{ $acao }}">
@csrf
@if($tipo === 'pesquisa')
<fieldset><legend>Nota de 0 a 10</legend>@for($i = 0; $i <= 10; $i++)<label class="nota"><input type="radio" name="nota" value="{{ $i }}" required><span>{{ $i }}</span></label>@endfor</fieldset>
@error('nota')<p role="alert">{{ $message }}</p>@enderror
<label for="comentario">Quer contar por quê? (opcional)</label>
<textarea id="comentario" name="comentario" rows="4" maxlength="1000"></textarea>
@endif
@if($tipo === 'video')<input type="hidden" name="aceito" value="1">@endif
<button type="submit">{{ $botao }}</button>
</form>
@endif
</main>
</body>
</html>
