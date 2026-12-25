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
main{width:min(32rem,100% - 2rem);padding:1.5rem 0}
h1{font-size:1.5rem;line-height:1.25;margin:0 0 .75rem;text-wrap:balance}
p{margin:0 0 1rem;overflow-wrap:anywhere}
.quem{font-size:.9rem;opacity:.75;margin:0 0 .5rem}
fieldset{border:0;margin:0 0 1rem;padding:0;display:grid;gap:.5rem}
legend{position:absolute;clip-path:inset(50%)}
.opcao{display:flex;gap:.75rem;align-items:center;min-height:3rem;padding:.5rem .75rem;border:1px solid GrayText;border-radius:.5rem;cursor:pointer}
.opcao input{inline-size:1.25rem;block-size:1.25rem;flex:none}
.opcao small{display:block;opacity:.75}
.opcao:has(input:checked){outline:3px solid CanvasText;outline-offset:-1px}
label.campo{display:block;margin:0 0 1rem}
label.campo input{display:block;width:100%;box-sizing:border-box;font:inherit;min-height:2.75rem;padding:0 .75rem;border-radius:.5rem;border:1px solid GrayText;margin-top:.25rem}
input:focus-visible,button:focus-visible{outline:3px solid Highlight;outline-offset:2px}
button{width:100%;min-height:3rem;font:inherit;font-weight:600;border:0;border-radius:.5rem;background:CanvasText;color:Canvas;cursor:pointer}
</style>
</head>
<body>
<main>
@if($associacao)<p class="quem">{{ $associacao }}</p>@endif
<h1>{{ $titulo }}</h1>
@if($texto !== '')<p>{{ $texto }}</p>@endif
@if($acao)
<form method="post" action="{{ $acao }}">
@csrf
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
@if($tipo === 'voto')
<fieldset><legend>Opções</legend>@foreach($opcoes as $id => $o)<label class="opcao"><input type="radio" name="opcao" value="{{ $id }}" required><span>{{ $o['nome'] }}@if($o['detalhe'] !== '')<small>{{ $o['detalhe'] }}</small>@endif</span></label>@endforeach</fieldset>
@endif
@if($tipo === 'evento')
<label class="campo">Seu nome<input name="nome" autocomplete="name" value="{{ is_string(old('nome')) ? old('nome') : '' }}" required minlength="3" maxlength="120"></label>
<label class="campo">Celular com DDD<input name="celular" type="tel" inputmode="tel" autocomplete="tel" value="{{ is_string(old('celular')) ? old('celular') : '' }}" required maxlength="30"></label>
@endif
<button type="submit">{{ $botao }}</button>
</form>
@endif
</main>
</body>
</html>
