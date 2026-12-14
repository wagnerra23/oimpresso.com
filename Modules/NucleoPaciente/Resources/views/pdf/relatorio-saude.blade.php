{{-- Relatório para a consulta (US-ASSOC-043 · UC-AMB-45): só contagens do que a pessoa registrou.
     Sem "melhorou"/"piorou", sem cor, sem faixa (ADR 0450). Nada de nome, CPF ou diagnóstico. --}}
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<title>Relatório para a consulta</title>
<style>
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 12pt; color: #222; margin: 24pt; }
    h1 { font-size: 18pt; margin: 0 0 4pt; }
    p.periodo { margin: 0 0 16pt; color: #555; }
    table { width: 100%; border-collapse: collapse; }
    td { padding: 8pt 4pt; border-bottom: 1px solid #ddd; }
    td.valor { text-align: right; font-weight: bold; }
    p.nota { margin-top: 18pt; font-size: 10pt; color: #555; }
</style>
</head>
<body>
    <h1>Relatório para a consulta</h1>
    <p class="periodo">Últimos {{ $c['dias'] }} dias · {{ \Illuminate\Support\Carbon::parse($c['de'])->format('d/m/Y') }} a {{ \Illuminate\Support\Carbon::parse($c['ate'])->format('d/m/Y') }}</p>
    <table>
        <tr><td>Dias com registro no diário</td><td class="valor">{{ $c['dias_com_registro'] }}</td></tr>
        <tr><td>Dias de crise</td><td class="valor">{{ $c['dias_de_crise'] }}</td></tr>
        <tr><td>Dor média (0 a 10)</td><td class="valor">{{ $c['dor_media'] === null ? 'sem registro' : number_format((float) $c['dor_media'], 1, ',', '') }}</td></tr>
        <tr><td>Dias com dor 7 ou mais</td><td class="valor">{{ $c['dias_dor_alta'] }}</td></tr>
        <tr><td>Dias com ajuda</td><td class="valor">{{ $c['dias_com_ajuda'] === null ? 'não perguntado no diário' : $c['dias_com_ajuda'] }}</td></tr>
        <tr><td>Documentos guardados no período</td><td class="valor">{{ $c['documentos'] }}</td></tr>
        <tr><td>Remédios na minha lista</td><td class="valor">{{ $c['remedios'] }}</td></tr>
    </table>
    <p class="nota">Contagens do que eu registrei no app. Não é diagnóstico nem avaliação. Emitido em {{ $emitido_em }}.</p>
</body>
</html>
