{{--
    Conferência da carteirinha digital do associado (C2 · US-ASSOC-027), aberta pelo QR. Página
    própria, sem layout do sistema (quem abre pode não ter login), no mesmo desenho da conferência
    de documento do Fisio. De fora: só se confere, a associação, as iniciais, o número e desde
    quando. O nome completo só aparece para a própria associação logada. Nenhum dado de saúde.
--}}
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Conferência de carteirinha</title>
<style>
    :root { color-scheme: light dark; --bg: #ffffff; --ink: #1d1a15; --mut: #5b5750; --line: #e4e1db; --ok: #1f7a4d; --ruim: #a3341f; }
    @media (prefers-color-scheme: dark) { :root { --bg: #141210; --ink: #efece6; --mut: #aaa59c; --line: #2e2a25; --ok: #6fd3a0; --ruim: #f0937e; } }
    body { margin: 0; background: var(--bg); color: var(--ink); font: 16px/1.5 system-ui, sans-serif; }
    main { max-width: 560px; margin: 0 auto; padding: 32px 16px; }
    h1 { font-size: 22px; margin: 0 0 4px; }
    .estado { font-weight: 600; margin: 0 0 20px; }
    .ok { color: var(--ok); } .ruim { color: var(--ruim); }
    dl { display: grid; grid-template-columns: max-content 1fr; gap: 8px 16px; margin: 0; padding: 16px 0; border-top: 1px solid var(--line); border-bottom: 1px solid var(--line); }
    dt { color: var(--mut); } dd { margin: 0; }
    p.nota { color: var(--mut); font-size: 14px; margin-top: 16px; }
</style>
</head>
<body>
<main>
    <h1>Conferência de carteirinha</h1>
    @if($confere)
        <p class="estado ok">Carteirinha confere: associado ativo.</p>
        <dl>
            <dt>Associação</dt><dd>{{ $associacao }}</dd>
            @if($nome)
                <dt>Nome</dt><dd>{{ $nome }}</dd>
            @else
                <dt>Iniciais</dt><dd>{{ $iniciais }}</dd>
            @endif
            <dt>Número</dt><dd>{{ $numero }}</dd>
            <dt>Associado desde</dt><dd>{{ $desde ?? '—' }}</dd>
        </dl>
        @if($nome)
            <p class="nota">Conferida pela associação: você está logado na empresa dela.</p>
        @else
            <p class="nota">Compare as iniciais e o número com a carteirinha mostrada. Esta página não mostra dado de saúde. A carteirinha da associação não substitui a CIPF emitida pela FCEE.</p>
        @endif
    @else
        <p class="estado ruim">Esta carteirinha não confere.</p>
        <p class="nota">O código pode estar incompleto, o associado pode ter saído da associação, ou a carteirinha foi trocada. Peça ao associado para abrir a área dele no celular e mostrar o QR de novo.</p>
    @endif
</main>
</body>
</html>
