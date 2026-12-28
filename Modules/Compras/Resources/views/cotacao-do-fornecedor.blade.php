@php($n = fn ($v) => $v === null ? '' : rtrim(rtrim(number_format((float) $v, 4, ',', '.'), '0'), ','))
@php($preco = fn ($v) => $v === null ? '' : preg_replace('/(,\d\d)0+$/', '$1', number_format((float) $v, 4, ',', '')))
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="color-scheme" content="light">
<title>Cotação{{ $c === null ? '' : ' '.$c['ref'].' · '.$c['empresa'] }}</title>
<style>
*{box-sizing:border-box}
body{margin:0;background:#f5f6f8;color:#1c2230;font:16px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}
main{max-width:720px;margin:0 auto;padding:32px 16px 48px}
h1{font-size:24px;line-height:1.25;margin:0 0 4px}
p{margin:0}
.leve{color:#5a6274;font-size:14px}
.cartao{background:#fff;border:1px solid #e2e5eb;border-radius:12px;margin-top:20px;overflow:hidden}
.item{display:grid;grid-template-columns:1fr 132px 112px;gap:12px;align-items:end;padding:16px 20px;border-bottom:1px solid #eceef2}
.item strong{display:block;font-weight:600}
label{display:block;font-size:13px;color:#5a6274;margin-bottom:4px}
input{width:100%;height:44px;border:1px solid #c6ccd8;border-radius:8px;padding:0 12px;font:inherit;text-align:right;background:#fff;color:inherit}
input:focus-visible,button:focus-visible{outline:3px solid #9dbcf5;outline-offset:1px;border-color:#2458c5}
.pe{display:flex;gap:16px;align-items:end;justify-content:space-between;padding:16px 20px;flex-wrap:wrap}
.pe div{width:160px}
button{height:44px;border:0;border-radius:8px;padding:0 24px;background:#2458c5;color:#fff;font:inherit;font-weight:600;cursor:pointer}
button:hover{background:#1c469e}
.aviso{margin-top:20px;border-radius:12px;padding:14px 20px;background:#e7f5ec;color:#14532d}
.erro{background:#fdecec;color:#8a1c1c}
@media(max-width:560px){.item{grid-template-columns:1fr 1fr}.item>div:first-child{grid-column:1/-1}.pe div,.pe button{width:100%}}
</style>
</head>
<body>
<main>
@if ($c === null)
  <h1>Esta cotação não está mais aberta</h1>
  <p class="leve">O prazo terminou ou o comprador já fechou. Fale com quem mandou o link para receber outro.</p>
@else
  <h1>Cotação para {{ $c['empresa'] }}</h1>
  <p class="leve">{{ $c['ref'] }} · para {{ $c['fornecedor'] }} · responda até {{ \Illuminate\Support\Carbon::parse($c['vale_ate'])->format('d/m/Y') }}</p>
  @if (session('enviada'))
    <p class="aviso" role="status">Resposta enviada. Você pode mudar os valores até o comprador fechar a cotação.</p>
  @elseif ($c['respondido_em'] !== null)
    <p class="aviso" role="status">Você já respondeu em {{ \Illuminate\Support\Carbon::parse($c['respondido_em'])->format('d/m/Y H:i') }}. Se mudar algo, envie de novo.</p>
  @endif
  @if ($errors->any())
    <p class="aviso erro" role="alert">{{ $errors->first() }}</p>
  @endif
  <form method="post" action="{{ route('cotacao.responder', ['senha' => $senha]) }}" class="cartao">
    @csrf
    @foreach ($c['itens'] as $i)
      <div class="item">
        <div><strong>{{ $i->produto }}</strong><span class="leve">{{ $n($i->quantidade) }} {{ $i->unidade }}</span></div>
        <div><label for="p{{ $i->id }}">Preço de cada (R$)</label><input id="p{{ $i->id }}" name="itens[{{ $i->id }}][preco]" inputmode="decimal" autocomplete="off" value="{{ old("itens.{$i->id}.preco", $preco($i->preco)) }}"></div>
        <div><label for="d{{ $i->id }}">Prazo (dias)</label><input id="d{{ $i->id }}" name="itens[{{ $i->id }}][prazo]" inputmode="numeric" autocomplete="off" value="{{ old("itens.{$i->id}.prazo", $i->prazo) }}"></div>
      </div>
    @endforeach
    <div class="pe">
      <div><label for="frete">Frete total (R$)</label><input id="frete" name="frete" inputmode="decimal" autocomplete="off" value="{{ old('frete', $preco($c['frete'])) }}"></div>
      <button type="submit">Enviar resposta</button>
    </div>
  </form>
  <p class="leve" style="margin-top:12px">Deixe em branco o que você não fornece.</p>
@endif
</main>
</body>
</html>
