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
main{width:min(34rem,100% - 2rem);padding:1.5rem 0}
h1{font-size:1.5rem;line-height:1.25;margin:0 0 .75rem;text-wrap:balance}
h2{font-size:1.1rem;margin:1.75rem 0 .5rem}
p{margin:0 0 1rem;overflow-wrap:anywhere;white-space:pre-line}
.quem,time{font-size:.9rem;opacity:.75}
.quem{margin:0 0 .5rem}
.etapa{border:1px solid GrayText;border-radius:.5rem;padding:1rem}
.etapa strong{display:block;font-size:1.15rem}
.etapa p{margin:0}
ul{list-style:none;margin:0;padding:0}
li{padding:.75rem 0;border-top:1px solid GrayText;overflow-wrap:anywhere}
li:first-child{border-top:0}
li span{display:block}
label{display:block;margin:0 0 1rem}
input,textarea{display:block;width:100%;box-sizing:border-box;font:inherit;min-height:2.75rem;padding:.5rem .75rem;border-radius:.5rem;border:1px solid GrayText;margin-top:.25rem;background:Field;color:FieldText}
textarea{min-height:8rem}
input:focus-visible,textarea:focus-visible,button:focus-visible,a:focus-visible{outline:3px solid Highlight;outline-offset:2px}
button{width:100%;min-height:3rem;font:inherit;font-weight:600;border:0;border-radius:.5rem;background:CanvasText;color:Canvas;cursor:pointer}
</style>
</head>
<body>
<main>
@if($escritorio)<p class="quem">{{ $escritorio }}</p>@endif
<h1>{{ $titulo }}</h1>
@if($texto !== '')<p>{{ $texto }}</p>@endif
@if($tipo === 'cliente')
<div class="etapa"><strong>{{ $v['etapa'] }}</strong>@if($v['explica'] !== '')<p>{{ $v['explica'] }}</p>@endif</div>
@if($v['proximos'])
<h2>Próximos compromissos</h2>
<ul>@foreach($v['proximos'] as $k)<li><strong>{{ $k['tipo'] }}, {{ $k['quando'] }}</strong>@if($k['local'])<span>{{ $k['local'] }}</span>@endif @if($k['link'])<span><a href="{{ $k['link'] }}" rel="noreferrer noopener">Entrar na sala</a></span>@endif @if($k['levar'])<span>Leve: {{ $k['levar'] }}</span>@endif</li>@endforeach</ul>
@endif
<h2>O que aconteceu</h2>
@if($v['novidades'])<ul>@foreach($v['novidades'] as $n)<li><time>{{ $n['dia'] }}</time><span>{{ $n['texto'] }}</span></li>@endforeach</ul>@else<p>Ainda não há novidade. Quando houver, aparece aqui.</p>@endif
@endif
@if($acao)
<form method="post" action="{{ $acao }}" enctype="multipart/form-data">
@csrf
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
@if($tipo === 'cadastro')
<label>Seu nome<input name="nome" autocomplete="name" value="{{ old('nome') }}" required minlength="3" maxlength="120"></label>
<label>Celular com DDD<input name="celular" type="tel" inputmode="tel" autocomplete="tel" value="{{ old('celular') }}" required maxlength="20"></label>
<label>CPF, se quiser<input name="documento" inputmode="numeric" value="{{ old('documento') }}" maxlength="20"></label>
<label>O que aconteceu<textarea name="relato" required minlength="10" maxlength="5000">{{ old('relato') }}</textarea></label>
<label>Documentos, até 6 (PDF ou foto)<input name="arquivos[]" type="file" multiple accept=".pdf,.jpg,.jpeg,.png"></label>
<button type="submit">Enviar</button>
@else
<label>O que foi feito<textarea name="relato" required minlength="5" maxlength="5000">{{ old('relato') }}</textarea></label>
<label>Despesas, se houve<input name="despesas" inputmode="decimal" value="{{ old('despesas') }}" placeholder="45,90"></label>
<label>Comprovante ou ata (PDF ou foto)<input name="arquivo" type="file" accept=".pdf,.jpg,.jpeg,.png"></label>
<button type="submit">Entregar</button>
@endif
</form>
@endif
</main>
</body>
</html>
