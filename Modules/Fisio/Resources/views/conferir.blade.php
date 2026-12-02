{{--
    Conferência pública de documento da clínica (US-FISIO-090), aberta pelo QR do PDF. Página
    própria, sem layout do sistema (quem abre não tem login). Mostra só o que o papel já mostra de
    fora — clínica, tipo, número, data, quem emitiu e o código — nunca o paciente nem o texto
    (LGPD art. 11). Quem tem o papel compara com ele.
--}}
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Conferência de documento</title>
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
    .codigo { font-family: ui-monospace, monospace; font-size: 13px; word-break: break-all; }
    p.nota { color: var(--mut); font-size: 14px; margin-top: 16px; }
</style>
</head>
<body>
<main>
    <h1>Conferência de documento</h1>
    @if($achou)
        <p class="estado ok">Documento encontrado. Ele foi emitido assim e não muda.</p>
        <dl>
            <dt>Clínica</dt><dd>{{ $clinica }}</dd>
            <dt>Documento</dt><dd>{{ $titulo }} nº {{ $numero }}</dd>
            <dt>Emitido em</dt><dd>{{ $emitido_em }}</dd>
            <dt>Por</dt><dd>{{ $profissional }}@if($crefito) · {{ $crefito }}@endif</dd>
            <dt>Código</dt><dd class="codigo">{{ $codigo }}</dd>
        </dl>
        <p class="nota">Compare o número, a data e o código com o papel. Esta página não mostra o paciente nem o texto do documento. A assinatura digital, quando houver, se confere no leitor de PDF ou no validador do ITI (validar.iti.gov.br).</p>
    @else
        <p class="estado ruim">Nenhum documento com este código.</p>
        <p class="nota">Confira se o código foi digitado inteiro. Se o papel tem QR, abra pela câmera do celular.</p>
    @endif
</main>
</body>
</html>
