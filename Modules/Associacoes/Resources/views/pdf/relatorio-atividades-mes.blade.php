{{-- Relatório de atividades do MÊS em A4 (US-ASSOC-012 · US-ASSOC-011). Gerado por
     AtividadesDaAssociacao::relatorioMesPdf() só do que foi lançado (presença marcada pelo celular
     incluída): ninguém digita nada. Presença por meta = projeto da Captação + item do plano de trabalho.
     Só números e nomes de atividade: nada de saúde e nenhum nome de associada. --}}
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<title>Relatório do mês · {{ $periodo }} · {{ $associacao->nome }}</title>
<style>
    @page { margin: 20mm 19mm 18mm 19mm; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 10pt; line-height: 1.5; color: #1d1b22; }
    .topo { border-bottom: 1px solid #ddd; padding-bottom: 6px; margin-bottom: 10px; }
    .topo .org { font-size: 12pt; font-weight: bold; }
    h1 { font-size: 13pt; margin: 8px 0 0; text-transform: uppercase; letter-spacing: 0.04em; }
    .periodo { font-size: 9pt; color: #555; margin-bottom: 10px; }
    h2 { font-size: 10pt; margin: 14px 0 6px; text-transform: uppercase; letter-spacing: 0.06em; }
    table { width: 100%; border-collapse: collapse; font-size: 9pt; margin: 4px 0 8px; }
    th { background: #f2f0f6; text-align: left; }
    th, td { border: 1px solid #ddd; padding: 4px 6px; }
    td.n, th.n { text-align: right; width: 64px; }
    .rodape { position: fixed; bottom: -9mm; left: 0; right: 0; font-size: 7.5pt; color: #666; border-top: 1px solid #eee; padding-top: 3px; }
</style>
</head>
<body>
    <div class="topo"><div class="org">{{ $associacao->nome }}</div></div>
    <h1>Relatório do mês</h1>
    <div class="periodo">{{ ucfirst($periodo) }} · {{ $resumo['atividades'] }} {{ $resumo['atividades'] === 1 ? 'atividade' : 'atividades' }} · {{ $resumo['participacoes'] }} presenças</div>

    <h2>1. Atividades</h2>
    @if(count($atividades) === 0)
        <p>Nenhuma atividade lançada neste mês.</p>
    @else
    <table>
        <thead><tr><th style="width: 46px">Data</th><th>Atividade</th><th class="n">Presentes</th><th>Meta</th></tr></thead>
        <tbody>
        @foreach($atividades as $a)
            <tr><td>{{ $a['data'] }}</td><td>{{ $a['titulo'] }}</td><td class="n">{{ $a['presentes'] }}</td><td>{{ $a['meta'] }}</td></tr>
        @endforeach
        </tbody>
    </table>
    @endif

    <h2>2. Presença por meta do plano de trabalho</h2>
    <table>
        <thead><tr><th>Projeto</th><th class="n">Item</th><th class="n">Atividades</th><th class="n">Presentes</th></tr></thead>
        <tbody>
        @foreach($porMeta as $m)
            <tr><td>{{ $m['projeto'] }}</td><td class="n">{{ $m['item'] ?? '—' }}</td><td class="n">{{ $m['atividades'] }}</td><td class="n">{{ $m['presentes'] }}</td></tr>
        @endforeach
        </tbody>
    </table>
    <div class="rodape">Gerado em {{ $emitido }} a partir das atividades lançadas. Presença é número: o relatório não traz nome de associado.</div>
</body>
</html>
