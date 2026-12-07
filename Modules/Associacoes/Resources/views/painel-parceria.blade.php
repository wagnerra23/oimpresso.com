{{--
    Painel da parceria para o gabinete (US-ASSOC-011). Aberto por link ASSINADO que a associação
    gera e envia; quem abre não tem login. Só números agregados do projeto da Captação: atividades,
    presenças e metas (itens do plano de trabalho) com atividade. Nenhum nome de associado, nenhum
    valor, nenhum dado de saúde.
--}}
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Painel da parceria</title>
<style>
    :root { color-scheme: light dark; --bg: #ffffff; --ink: #1d1a15; --mut: #5b5750; --line: #e4e1db; }
    @media (prefers-color-scheme: dark) { :root { --bg: #141210; --ink: #efece6; --mut: #aaa59c; --line: #2e2a25; } }
    body { margin: 0; background: var(--bg); color: var(--ink); font: 16px/1.5 system-ui, sans-serif; }
    main { max-width: 640px; margin: 0 auto; padding: 32px 16px; }
    h1 { font-size: 22px; margin: 0 0 4px; }
    .sub { color: var(--mut); margin: 0 0 20px; }
    .nums { display: flex; flex-wrap: wrap; gap: 24px; padding: 16px 0; border-top: 1px solid var(--line); border-bottom: 1px solid var(--line); }
    .num b { display: block; font-size: 28px; }
    .num span { color: var(--mut); font-size: 14px; }
    table { width: 100%; border-collapse: collapse; margin-top: 16px; }
    th, td { text-align: left; padding: 8px 4px; border-bottom: 1px solid var(--line); }
    td.n, th.n { text-align: right; }
    p.nota { color: var(--mut); font-size: 14px; margin-top: 16px; }
</style>
</head>
<body>
<main>
    <h1>{{ $numeros['projeto'] }}</h1>
    <p class="sub">{{ $associacao }} · números somados da parceria</p>
    <div class="nums">
        <div class="num"><b>{{ $numeros['atividades'] }}</b><span>atividades</span></div>
        <div class="num"><b>{{ $numeros['presentes'] }}</b><span>presenças</span></div>
        <div class="num"><b>{{ count($numeros['metas']) }}</b><span>metas com atividade</span></div>
    </div>
    @if(count($numeros['metas']) > 0)
    <table>
        <thead><tr><th>Item do plano de trabalho</th><th class="n">Atividades</th><th class="n">Presenças</th></tr></thead>
        <tbody>
        @foreach($numeros['metas'] as $m)
            <tr><td>Item {{ $m['item'] }}</td><td class="n">{{ $m['atividades'] }}</td><td class="n">{{ $m['presentes'] }}</td></tr>
        @endforeach
        </tbody>
    </table>
    @endif
    <p class="nota">Última atividade: {{ $numeros['ultima'] ?? '—' }}. Este painel mostra só totais; nenhum nome de associado aparece aqui.</p>
</main>
</body>
</html>
