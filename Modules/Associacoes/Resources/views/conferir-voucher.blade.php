{{--
    Conferência do voucher de parceiro pelo QR (US-ASSOC-048). Página pública, sem layout do sistema,
    no mesmo desenho da conferência da carteirinha: só iniciais e número da carteirinha, nenhum dado
    de saúde. Código inexistente, associado desligado ou empresa sem o pacote: "não confere".
--}}
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Conferência de voucher</title>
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
    <h1>Conferência de voucher</h1>
    @if($v === null)
        <p class="estado ruim">Este voucher não confere.</p>
        <p class="nota">O código pode estar incompleto ou o associado saiu da associação. Peça ao associado para abrir o voucher de novo no celular.</p>
    @else
        @php
            $estados = [
                'liberado' => ['ok', 'Voucher válido.'],
                'vencido' => ['ruim', 'Voucher vencido. O associado pode pedir outro pelo app.'],
                'pendente' => ['ruim', 'Voucher ainda não aprovado pela associação.'],
                'recusado' => ['ruim', 'Voucher não aprovado pela associação.'],
            ];
            [$classe, $frase] = $estados[$v['situacao']] ?? ['ruim', 'Este voucher não confere.'];
        @endphp
        <p class="estado {{ $classe }}">{{ $frase }}</p>
        <dl>
            <dt>Associação</dt><dd>{{ $v['associacao'] }}</dd>
            <dt>Parceiro</dt><dd>{{ $v['parceiro'] }}</dd>
            <dt>Serviço</dt><dd>{{ $v['servico'] }}</dd>
            @if($v['preco_desconto'] !== null)
                <dt>Valor</dt><dd>{{ 'R$ '.number_format($v['preco_desconto'], 2, ',', '.') }}</dd>
            @endif
            <dt>Iniciais</dt><dd>{{ $v['iniciais'] }}</dd>
            <dt>Carteirinha</dt><dd>{{ $v['numero'] }}</dd>
            <dt>Válido até</dt><dd>{{ $v['valido_ate'] ?? '—' }}</dd>
            <dt>Código</dt><dd>{{ $v['codigo'] }}</dd>
        </dl>
        <p class="nota">Compare as iniciais e o número com a carteirinha ou o documento do associado. Esta página não mostra dado de saúde.</p>
    @endif
</main>
</body>
</html>
