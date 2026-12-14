{{-- Dossiê de direitos em A4 (US-DIREITOS-009). Só o que é do Direitos: pedidos, linha do tempo e documentos gerados. --}}
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<title>Dossiê de direitos — {{ $plano['paciente'] }}</title>
<style>
    @page { margin: 20mm 18mm 20mm 20mm; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 10pt; line-height: 1.45; color: #1d1b2e; }
    h1 { font-size: 14pt; margin: 0 0 2mm; }
    h2 { font-size: 11pt; margin: 6mm 0 2mm; border-bottom: 1px solid #d9d7e3; padding-bottom: 1mm; }
    .sub { color: #6b6b80; font-size: 9pt; }
    .pedido { margin: 0 0 4mm; }
    .linha { margin: 1mm 0 0 4mm; font-size: 9pt; color: #3c3a4f; }
    .aviso { margin-top: 8mm; font-size: 8.5pt; color: #3c3a4f; border-top: 1px solid #d9d7e3; padding-top: 2mm; }
    .rodape { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 7.5pt; color: #6b6b80; }
</style>
</head>
<body>
    <h1>Dossiê de direitos</h1>
    <div class="sub">{{ $plano['paciente'] }} · {{ $plano['linha'] }} · {{ $plano['titulo'] }}</div>

    <h2>Pedidos</h2>
    @forelse ($conteudo['pedidos'] as $p)
        <div class="pedido">
            <strong>{{ $p['tipo'] }}</strong>@if ($p['orgao']) · {{ $p['orgao'] }}@endif — {{ $p['situacao'] }}@if ($p['resultado']) ({{ $p['resultado'] }})@endif
            <div class="linha">
                @if ($p['protocolo'])Protocolo {{ $p['protocolo'] }} em {{ $p['protocolado_em'] }}. @endif
                @if ($p['pericia_em'])Perícia em {{ $p['pericia_em'] }}@if ($p['pericia_local']) — {{ $p['pericia_local'] }}@endif. @endif
                @if ($p['decidido_em'])Decidido em {{ $p['decidido_em'] }}. @endif
                @if ($p['prazo_recurso_ate'])Prazo de recurso pela nossa conta até {{ $p['prazo_recurso_ate'] }} (confira a carta de decisão). @endif
            </div>
            @foreach ($p['linha'] as $e)
                <div class="linha">{{ $e['em'] }} · {{ $e['situacao'] }}</div>
            @endforeach
        </div>
    @empty
        <div class="sub">Nenhum pedido acompanhado.</div>
    @endforelse

    <h2>Documentos gerados</h2>
    @forelse ($conteudo['documentos'] as $d)
        <div class="linha">{{ $d['em'] }} · {{ $d['titulo'] }}</div>
    @empty
        <div class="sub">Nenhum documento gerado.</div>
    @endforelse

    <div class="aviso">{{ $aviso }}</div>
    <div class="rodape">Exportado no oimpresso em {{ $emitido }} com a autorização do paciente no app · a saída ficou registrada</div>
</body>
</html>
