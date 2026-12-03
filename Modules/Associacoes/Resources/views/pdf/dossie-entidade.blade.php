{{-- Dossiê da entidade em A4 (US-ASSOC-028 · protótipo PlatEntidadeDossie). Mesmos blocos da tela: lê a saída do DossieDaEntidade. --}}
@php
    $e = $d['entidade'];
    $cor = ['success' => ['#E2F3EA', '#16683F'], 'warning' => ['#FCEFD3', '#7A4E00'], 'danger' => ['#FBE4E4', '#A3221B'], 'info' => ['#E3EDFB', '#1D529B'], 'neutral' => ['#ECE8F8', '#47358C']];
    $pares = array_chunk($d['blocos'], 2);
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<title>Dossiê · {{ $e['titulo'] }}</title>
<style>
    @page { margin: 16mm 14mm 16mm 14mm; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 8.6pt; line-height: 1.4; color: #17162A; }
    .trilha { font-size: 7.5pt; color: #6B6880; }
    h1 { font-size: 16pt; margin: 2px 0 2px; }
    .linha { font-size: 8.5pt; color: #5E5B72; }
    .selo { display: inline-block; font-size: 7pt; font-weight: bold; padding: 1px 6px; border-radius: 8px; white-space: nowrap; }
    .faixa { background: #F4F2FB; color: #2F2366; border-radius: 6px; padding: 7px 10px; margin: 10px 0 8px; font-size: 8.3pt; }
    table.grade { width: 100%; border-collapse: separate; border-spacing: 6px 6px; margin: 0 -6px; }
    table.grade > tbody > tr > td { width: 50%; vertical-align: top; border: 1px solid #E6E5EE; border-radius: 8px; padding: 8px 10px; }
    h2 { font-size: 10.5pt; margin: 0; }
    .meta { font-size: 7.8pt; color: #5E5B72; }
    .origem { display: inline-block; font-size: 7pt; color: #8A879C; border: 1px dashed #D9D6E6; border-radius: 4px; padding: 0 4px; margin: 2px 0 3px; }
    table.linhas { width: 100%; border-collapse: collapse; }
    table.linhas td { border-top: 1px solid #EEEDF3; padding: 4px 0; vertical-align: middle; }
    table.linhas td.s { text-align: right; width: 30%; padding-left: 6px; }
    .t { font-weight: bold; }
    .sub { color: #5E5B72; font-size: 7.8pt; }
    .vazio { color: #6B6880; padding: 4px 0; }
    .nota { font-size: 7.5pt; color: #5E5B72; margin-top: 4px; }
    .rodape { position: fixed; bottom: -9mm; left: 0; right: 0; font-size: 7pt; color: #8A879C; border-top: 1px solid #EEEDF3; padding-top: 3px; }
</style>
</head>
<body>
    <div class="trilha">Plataforma › Entidades › {{ $e['titulo'] }} › Dossiê</div>
    <h1>{{ $e['titulo'] }}</h1>
    <div class="linha">{{ $d['linha'] }}</div>
    <div style="margin-top: 4px">
        @foreach($d['etiquetas'] as $t)
            <span class="selo" style="background: {{ $cor[$t['variante']][0] ?? '#eee' }}; color: {{ $cor[$t['variante']][1] ?? '#333' }}">{{ $t['texto'] }}</span>
        @endforeach
    </div>

    <div class="faixa">
        <b>Antes de ser cliente.</b> Mesmo Dossiê das associações, montado com o que a plataforma levantou: dados da Receita,
        documentos anexados, pesquisa de nível e as leis da cidade. É o argumento da conversa: o que ela já pode pedir e o que falta.
        Na ativação, tudo vai para a empresa dela.
    </div>

    <table class="grade"><tbody>
    @foreach($pares as $par)
        <tr>
        @foreach($par as $b)
            <td>
                <table style="width: 100%; border-collapse: collapse"><tr>
                    <td style="padding: 0"><h2>{{ $b['titulo'] }}</h2></td>
                    <td style="padding: 0; text-align: right" class="meta">{{ $b['meta'] }}</td>
                </tr></table>
                <span class="origem">{{ $b['origem'] }}</span>
                @if(count($b['linhas']) === 0)
                    <div class="vazio">{{ $b['vazio'] }}</div>
                @else
                    <table class="linhas">
                    @foreach($b['linhas'] as $l)
                        <tr>
                            <td><div class="t">{{ $l['titulo'] }}</div>@if(!empty($l['sub']))<div class="sub">{{ $l['sub'] }}</div>@endif</td>
                            <td class="s">@if(!empty($l['selo']))<span class="selo" style="background: {{ $cor[$l['variante'] ?? 'neutral'][0] ?? '#eee' }}; color: {{ $cor[$l['variante'] ?? 'neutral'][1] ?? '#333' }}">{{ $l['selo'] }}</span>@endif</td>
                        </tr>
                    @endforeach
                    </table>
                @endif
                @if(!empty($b['nota']))<div class="nota">{{ $b['nota'] }}</div>@endif
            </td>
        @endforeach
        @if(count($par) === 1)<td style="border: none"></td>@endif
        </tr>
    @endforeach
    </tbody></table>

    <div class="rodape">Dossiê da entidade · montado pela plataforma em {{ $d['gerado_em'] }} · uso interno da plataforma</div>
</body>
</html>
