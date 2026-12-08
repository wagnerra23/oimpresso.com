{{--
    Voucher de parceiro da associação para imprimir ou salvar em PDF (US-ASSOC-048). Aberto pelo
    próprio associado, com o PIN aceito. Página própria, sem layout do sistema; o botão chama a
    impressão do navegador ("Salvar como PDF" sai dali). O QR abre a conferência pública do voucher,
    que mostra só as iniciais. Não é guia de plano de saúde: o texto nunca fala em plano nem em cobertura.
--}}
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Voucher · {{ $parceiro }}</title>
<style>
    :root { --ink: #1d1a15; --mut: #5b5750; --line: #d9d5ce; --bg: #ffffff; }
    body { margin: 0; background: #f4f2ee; color: var(--ink); font: 16px/1.5 system-ui, sans-serif; }
    main { max-width: 560px; margin: 0 auto; padding: 16px; }
    .acoes { display: flex; gap: 12px; flex-wrap: wrap; margin-bottom: 16px; }
    .acoes a, .acoes button { min-height: 44px; padding: 0 16px; font: inherit; border-radius: 8px; border: 1px solid var(--line); background: var(--bg); color: var(--ink); cursor: pointer; display: inline-flex; align-items: center; text-decoration: none; }
    .acoes button { background: var(--ink); color: #fff; border-color: var(--ink); }
    .voucher { background: var(--bg); border: 2px dashed var(--line); border-radius: 12px; padding: 20px; }
    .topo { display: flex; justify-content: space-between; gap: 16px; align-items: flex-start; }
    h1 { font-size: 22px; margin: 0; }
    .assoc { color: var(--mut); margin: 4px 0 0; }
    .qr { width: 132px; height: 132px; flex-shrink: 0; }
    .qr img { width: 100%; height: 100%; }
    dl { display: grid; grid-template-columns: max-content 1fr; gap: 6px 16px; margin: 16px 0 0; padding-top: 16px; border-top: 1px solid var(--line); }
    dt { color: var(--mut); } dd { margin: 0; }
    .codigo { font: 600 22px/1.2 ui-monospace, monospace; letter-spacing: 2px; }
    .de { text-decoration: line-through; color: var(--mut); margin-right: 8px; }
    p.nota { color: var(--mut); font-size: 14px; margin: 16px 0 0; }
    @media print {
        body { background: #fff; }
        main { padding: 0; }
        .acoes { display: none; }
        .voucher { border-color: #999; }
    }
</style>
</head>
<body>
<main>
    <div class="acoes">
        <a href="/associacoes/m/{{ $token }}/descontos">Voltar</a>
        <button type="button" onclick="window.print()">Imprimir ou salvar em PDF</button>
    </div>
    <section class="voucher" aria-label="Voucher">
        <div class="topo">
            <div>
                <h1>Voucher · {{ $parceiro }}</h1>
                <p class="assoc">{{ $associacao }}</p>
            </div>
            @if($qr)
                <div class="qr"><img src="{{ $qr }}" alt="QR para o parceiro conferir o voucher"></div>
            @endif
        </div>
        <dl>
            <dt>{{ $tipo === 'consulta' ? 'Consulta' : 'Exame' }}</dt><dd>{{ $servico }}</dd>
            @if($preco_desconto !== null)
                <dt>Valor</dt>
                <dd>
                    @if($preco_particular !== null && $preco_particular > $preco_desconto)<span class="de">{{ 'R$ '.number_format($preco_particular, 2, ',', '.') }}</span>@endif
                    <strong>{{ 'R$ '.number_format($preco_desconto, 2, ',', '.') }}</strong>
                </dd>
            @endif
            <dt>Associado</dt><dd>{{ $nome }}</dd>
            <dt>Carteirinha</dt><dd>{{ $numero }}</dd>
            <dt>Válido até</dt><dd>{{ $valido_ate }}</dd>
            <dt>Código</dt><dd class="codigo">{{ $codigo }}</dd>
            @if($codigo_uso !== '')
                <dt>Código de uso</dt><dd class="codigo">{{ $codigo_uso }}</dd>
            @endif
        </dl>
        @if($como_usar)
            <p class="nota">{{ $como_usar }}</p>
        @endif
        <p class="nota">Desconto com parceiro da associação: o pagamento é feito direto ao parceiro. Para conferir, o parceiro lê o QR ou abre {{ $url }}. No atendimento, informe o código de uso: o parceiro marca o voucher como usado e ele não vale de novo.</p>
    </section>
</main>
</body>
</html>
