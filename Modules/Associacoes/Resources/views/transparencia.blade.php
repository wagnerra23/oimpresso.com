@php($v = fn ($n) => number_format((float) $n, 2, ',', '.'))
@php($d = fn ($x) => $x ? \Illuminate\Support\Carbon::parse($x)->format('d/m/Y') : '—')
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Transparência · {{ $p['nome'] }}</title>
<style>
:root{color-scheme:light dark}
body{margin:0;font:16px/1.5 system-ui,sans-serif;background:Canvas;color:CanvasText}
main{width:min(56rem,100% - 2rem);margin:0 auto;padding:2rem 0}
h1{font-size:1.75rem;line-height:1.2;margin:0 0 .25rem;text-wrap:balance}
h2{font-size:1.2rem;margin:2rem 0 .5rem}
h3,h4{font-size:1rem;margin:0 0 .5rem}h4{margin-top:1rem}
article{border-top:1px solid GrayText;padding:1rem 0}
dl{display:grid;grid-template-columns:repeat(auto-fit,minmax(12rem,1fr));gap:.75rem;margin:0}
dt{font-size:.85rem;opacity:.75}dd{margin:0;overflow-wrap:anywhere}
</style>
</head>
<body>
<main>
<h1>{{ $p['nome'] }}</h1>
<p>{{ implode(' · ', array_filter([$p['cnpj'] ? 'CNPJ '.$p['cnpj'] : null, $p['cidade']])) }}</p>
<h2>Diretoria</h2>
@if($p['diretoria'] === [])<p>Ainda não informada.</p>@else
<dl>@foreach($p['diretoria'] as $m)<div><dt>{{ $m['cargo'] }}</dt><dd>{{ $m['nome'] }}</dd></div>@endforeach</dl>@endif
@if($p['mandato_ate'])<p>Mandato até {{ $d($p['mandato_ate']) }}.</p>@endif
<h2>Parcerias com o poder público</h2>
@forelse($p['parcerias'] as $x)
<article><h3>{{ $x['titulo'] }}</h3><dl>
<div><dt>Instrumento</dt><dd>{{ $x['instrumento'] }}</dd></div><div><dt>Assinatura</dt><dd>{{ $x['assinado_em'] ? $d($x['assinado_em']) : 'não informada' }}</dd></div><div><dt>Órgão</dt><dd>{{ $x['orgao'] ?? '—' }}</dd></div>
<div><dt>Objeto</dt><dd>{{ $x['objeto'] ?? '—' }}</dd></div><div><dt>Execução</dt><dd>{{ $d($x['inicio']) }} a {{ $d($x['fim']) }}</dd></div>
<div><dt>Valor total</dt><dd>{{ $v($x['valor']) }}</dd></div><div><dt>Valor liberado</dt><dd>{{ $v($x['liberado']) }}</dd></div><div><dt>Prestação de contas</dt><dd>{{ $x['prestacao'] }}</dd></div>
<div><dt>Prazo da prestação</dt><dd>{{ $d($x['prestacao_prevista']) }}</dd></div><div><dt>Prazo da análise</dt><dd>{{ $d($x['analise_ate']) }}</dd></div><div><dt>Resultado</dt><dd>{{ $x['resultado'] }}</dd></div>
</dl>
@if($x['equipe'] === null)<p>Remuneração da equipe: não informada.</p>
@elseif((float) $x['equipe']['total'] === 0.0)<p>Ninguém da equipe é pago com dinheiro da parceria.</p>
@else<h4>Equipe paga pela parceria: {{ $v($x['equipe']['total']) }}</h4>
<dl>@foreach($x['equipe']['funcoes'] as $e)<div><dt>{{ $e['funcao'] }}</dt><dd>{{ $v($e['valor']) }}</dd></div>@endforeach</dl>@endif
</article>
@empty<p>Nenhuma parceria registrada.</p>@endforelse
<h2>Contas</h2>
@forelse($p['pareceres'] as $x)
<article><h3>{{ $x['periodo'] }}: {{ $x['conclusao'] }}</h3><dl>
<div><dt>Entrou</dt><dd>{{ $v($x['contas']['entradas']) }}</dd></div><div><dt>Saiu</dt><dd>{{ $v($x['contas']['saidas']) }}</dd></div><div><dt>Saldo no fim</dt><dd>{{ $v($x['contas']['saldo_final']) }}</dd></div>
</dl></article>
@empty<p>Nenhum período com parecer do conselho fiscal ainda.</p>@endforelse
</main>
</body>
</html>
