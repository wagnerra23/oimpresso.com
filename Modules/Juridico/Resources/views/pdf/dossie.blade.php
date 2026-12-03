{{--
    Dossiê da perícia em A4 (US-JURIDICO-019 · ADR 0468 · protótipo advpericia/Dossie.dc.html).
    Lê a saída do MontadorDoDossie — a mesma da prévia na tela. Só prova aceita pelo advogado; nenhum texto lido
    por IA/OCR; nenhum valor de benefício, honorário ou êxito. Os anexos entram depois, pelo GeradorDoDossie.
--}}
@php
    $c = $d['caso'];
    $r = $d['resumo'];
    $data = fn ($v) => $v ? date('d/m/Y', strtotime((string) $v)) : 'sem data';
    $situacao = ['forte' => ['Forte', '#E2F3EA', '#16683F'], 'parcial' => ['Parcial', '#FCEFD3', '#7A4E00'], 'lacuna' => ['Sem prova', '#FBE4E4', '#A3221B']];
    $forca = ['forte' => 'forte', 'parcial' => 'parcial'];
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<style>
    body { font-family: dejavusans; font-size: 8.6pt; line-height: 1.4; color: #17162A; }
    .contexto { font-size: 7.5pt; color: #6B6880; letter-spacing: .04em; }
    h1 { font-size: 17pt; margin: 2px 0 2px; }
    h2 { font-size: 11pt; margin: 14px 0 4px; }
    .linha { font-size: 8.5pt; color: #5E5B72; }
    .faixa { background: #F4F2FB; color: #2F2366; padding: 7px 10px; margin: 10px 0 8px; font-size: 8.2pt; }
    table.t { width: 100%; border-collapse: collapse; }
    table.t th { text-align: left; font-size: 7pt; color: #6B6880; text-transform: uppercase; border-bottom: 1px solid #E6E5EE; padding: 4px 4px; }
    table.t td { border-bottom: 1px solid #EEEDF3; padding: 4px 4px; vertical-align: top; }
    .selo { font-size: 7pt; font-weight: bold; padding: 1px 6px; }
    .sub { color: #5E5B72; font-size: 7.6pt; }
    .hash { font-family: dejavusansmono; font-size: 6.6pt; color: #5E5B72; }
    .vazio { color: #6B6880; padding: 4px 0; }
    .quebra { page-break-before: always; }
</style>
</head>
<body>
    {{-- 1. Capa e identificação --}}
    <div class="contexto">JURÍDICO · ADVPERÍCIA</div>
    <h1>Dossiê funcional · {{ $c['cliente'] }}</h1>
    <div class="linha">{{ $c['beneficio'] }} · versão {{ $versao }} · gerado em {{ $emitido }}</div>
    <table class="t" style="margin-top: 10px">
        <tr><td style="width: 32%" class="sub">Cliente</td><td>{{ $c['cliente'] }}</td></tr>
        <tr><td class="sub">Benefício pretendido</td><td>{{ $c['beneficio'] }}</td></tr>
        <tr><td class="sub">Situação do caso</td><td>{{ $c['situacao'] }}</td></tr>
        <tr><td class="sub">Caso aberto em</td><td>{{ $data($c['aberto_em']) }}</td></tr>
        <tr><td class="sub">Advogado responsável</td><td>{{ $c['advogado'] ?? '—' }}{{ $c['oab'] ? ' · '.$c['oab'] : '' }}</td></tr>
    </table>
    <div class="faixa">
        Documento elaborado pelo escritório com base em registros do próprio paciente, enviados com o seu consentimento.
        Análise e conclusões são do advogado responsável.
    </div>

    <h2>Sumário</h2>
    <table class="t">
        @foreach($d['secoes'] as $i => $s)
            <tr><td style="width: 8%">{{ $i + 1 }}.</td><td>{{ $s['rotulo'] }}</td></tr>
        @endforeach
    </table>

    {{-- 2. Resumo do caso --}}
    <h2>2. Resumo do caso</h2>
    <table class="t">
        <tr><td style="width: 50%" class="sub">Provas aceitas pelo advogado</td><td>{{ $r['provas_aceitas'] }}</td></tr>
        <tr><td class="sub">Quesitos do benefício</td><td>{{ $r['quesitos'] }}</td></tr>
        <tr><td class="sub">Quesitos com prova forte</td><td>{{ $r['quesitos_fortes'] }}</td></tr>
        <tr><td class="sub">Quesitos sem prova</td><td>{{ $r['lacunas'] === [] ? 'nenhum' : implode(', ', $r['lacunas']) }}</td></tr>
    </table>
    <p class="sub">{{ $aviso }}</p>

    {{-- 3. Matriz de quesitos --}}
    <h2 class="quebra">3. Matriz de quesitos</h2>
    <p class="sub">Cada quesito com as provas que o respondem. Prova forte responde o quesito sozinha. O número entre colchetes é o da prova no índice.</p>
    @if($d['matriz'] === [])
        <div class="vazio">Sem quesitos cadastrados para este benefício.</div>
    @else
        <table class="t">
            <tr><th style="width: 9%">Quesito</th><th>Texto</th><th style="width: 28%">Provas</th><th style="width: 13%">Situação</th></tr>
            @foreach($d['matriz'] as $q)
                @php [$rotulo, $fundo, $tinta] = $situacao[$q['situacao']]; @endphp
                <tr>
                    <td><b>{{ $q['codigo'] }}</b></td>
                    <td>{{ $q['texto'] }}</td>
                    <td class="sub">
                        @forelse($q['provas'] as $p)
                            [{{ $p['numero'] }}] {{ $p['titulo'] }} ({{ $forca[$p['forca']] ?? $p['forca'] }})<br>
                        @empty
                            —
                        @endforelse
                    </td>
                    <td><span class="selo" style="background: {{ $fundo }}; color: {{ $tinta }}">{{ $rotulo }}</span></td>
                </tr>
            @endforeach
        </table>
    @endif

    {{-- 4. Linha do tempo --}}
    <h2>4. Linha do tempo clínica</h2>
    @if($d['linha_do_tempo'] === [])
        <div class="vazio">Sem eventos nem provas aceitas com data.</div>
    @else
        <table class="t">
            <tr><th style="width: 14%">Data</th><th style="width: 20%">Tipo</th><th>Registro</th></tr>
            @foreach($d['linha_do_tempo'] as $i)
                <tr>
                    <td>{{ $data($i['data']) }}</td>
                    <td class="sub">{{ $i['tipo'] }}</td>
                    <td>{!! $i['marco'] ? '<b>' : '' !!}{{ $i['titulo'] }}{!! $i['marco'] ? '</b>' : '' !!}@if($i['prova']) <span class="sub">[{{ $i['prova'] }}]</span>@endif</td>
                </tr>
            @endforeach
        </table>
    @endif

    {{-- 5. Índice de provas --}}
    <h2 class="quebra">5. Índice de provas</h2>
    <p class="sub">Os anexos seguem esta ordem. O sha256 de cada arquivo confere a cópia juntada ao processo.</p>
    @if($d['provas'] === [])
        <div class="vazio">Nenhuma prova aceita pelo advogado.</div>
    @else
        <table class="t">
            <tr><th style="width: 6%">Nº</th><th>Prova</th><th style="width: 13%">Data</th><th style="width: 38%">sha256</th></tr>
            @foreach($d['provas'] as $p)
                <tr>
                    <td>{{ $p['numero'] }}</td>
                    <td>{{ $p['titulo'] }}<br><span class="sub">{{ $p['tipo'] }}{{ $p['origem'] === 'pacote' ? ' · enviada pelo cliente' : '' }}{{ $p['arquivo'] === null ? ' · sem arquivo' : '' }}</span></td>
                    <td>{{ $data($p['data']) }}</td>
                    <td class="hash">{{ $p['sha256'] ?? '—' }}</td>
                </tr>
            @endforeach
        </table>
    @endif
</body>
</html>
