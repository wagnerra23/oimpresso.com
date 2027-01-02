{{-- Acesso negado. A página padrão saía em inglês: "Forbidden", "Unauthorized action.". Quem nega com motivo próprio em português continua com ele. --}}
{{-- Quem abre um link da empresa (cliente, paciente) não tem usuário: a página não fala em usuário nem em administrador com ele. --}}
@php
  $linkVencido = $exception instanceof \Illuminate\Routing\Exceptions\InvalidSignatureException;
  $temUsuario = auth()->check();
  $motivo = \App\Exceptions\Handler::motivoDaRecusa($exception->getMessage());
  $titulo = $linkVencido ? 'Este link não vale mais' : ($temUsuario ? 'Seu usuário não tem acesso a esta tela' : 'Esta página não está disponível');
@endphp
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>{{ $titulo }} — oimpresso</title>
<style>
  html, body {
    margin: 0;
    padding: 0;
    height: 100%;
    background: #EEF1F4;
    color: #16191E;
    font-family: "IBM Plex Sans", -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
    -webkit-font-smoothing: antialiased;
  }
  .tela {
    min-height: 100%;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 24px;
    box-sizing: border-box;
  }
  .cartao {
    background: #FFFFFF;
    border: 1px solid #D6DBE1;
    border-radius: 8px;
    box-shadow: 0 1px 2px rgba(22,25,30,.05), 0 12px 32px -18px rgba(22,25,30,.28);
    max-width: 460px;
    width: 100%;
    padding: 36px 34px;
    box-sizing: border-box;
  }
  .selo {
    font-size: 11px;
    font-weight: 600;
    letter-spacing: .14em;
    text-transform: uppercase;
    color: #00655C;
    margin: 0 0 14px;
  }
  h1 {
    font-size: 25px;
    line-height: 1.2;
    font-weight: 600;
    letter-spacing: -.02em;
    margin: 0 0 14px;
  }
  p {
    font-size: 15px;
    line-height: 1.6;
    color: #4E5865;
    margin: 0 0 12px;
  }
  .acoes { display: flex; flex-wrap: wrap; gap: 10px; margin: 22px 0 0; }
  .acoes a {
    font-size: 15px;
    font-weight: 600;
    line-height: 20px;
    padding: 12px 18px;
    border-radius: 6px;
    border: 1px solid #00655C;
    background: #00655C;
    color: #FFFFFF;
    text-decoration: none;
  }
  .acoes a.leve { background: #FFFFFF; color: #00655C; }
  .acoes a:focus-visible { outline: 2px solid #16191E; outline-offset: 2px; }
</style>
</head>
<body>
  <div class="tela">
    <main class="cartao">
      <p class="selo">oimpresso</p>
      <h1>{{ $titulo }}</h1>
      @if ($linkVencido)
        <p>Ele venceu ou chegou incompleto.</p>
        <p>Peça um novo a quem enviou.</p>
      @elseif ($temUsuario)
        <p>{{ $motivo ?? 'Nada foi gravado nem apagado.' }}</p>
        <p>Se você precisa dela no seu trabalho, peça o acesso a quem administra o sistema na sua empresa.</p>
      @else
        <p>{{ $motivo ?? 'O link pode ter vencido ou chegado incompleto.' }}</p>
        <p>Se alguém enviou este link a você, peça um novo a essa pessoa.</p>
      @endif
      @if ($temUsuario)
        <div class="acoes">
          <a href="{{ url('/home') }}" target="_top">Ir para o início</a>
          <a class="leve" href="{{ url()->previous(url('/home')) }}" target="_top">Voltar</a>
        </div>
      @endif
    </main>
  </div>
</body>
</html>
