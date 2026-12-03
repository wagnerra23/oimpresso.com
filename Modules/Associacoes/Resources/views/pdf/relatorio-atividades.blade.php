{{-- Relatório de atividades do ano em A4 (US-ASSOC-035 · canvas AssocRelatorioAtividades).
     Gerado por AtividadesDaAssociacao::relatorioPdf(), no mesmo molde da ata (DomPDF).
     Só números e nomes de atividade: nada de saúde e nenhum nome de associada. --}}
@php
    $presidente = collect($diretoria)->first(fn ($d) => str_starts_with(mb_strtolower($d['cargo'] ?? ''), 'presid'));
    $secretaria = collect($diretoria)->first(fn ($d) => str_starts_with(mb_strtolower($d['cargo'] ?? ''), 'secret'));
    $horas = fn (int $min) => $min > 0 ? (intdiv($min, 60).'h'.($min % 60 ? str_pad((string) ($min % 60), 2, '0', STR_PAD_LEFT) : '')) : '—';
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<title>Relatório de atividades {{ $ano }} · {{ $associacao->nome }}</title>
<style>
    @page { margin: 20mm 19mm 18mm 19mm; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 10pt; line-height: 1.5; color: #1d1b22; }
    .topo { border-bottom: 1px solid #ddd; padding-bottom: 6px; margin-bottom: 10px; }
    .topo .org { font-size: 12pt; font-weight: bold; }
    .topo .sub { font-size: 8.5pt; color: #555; }
    h1 { font-size: 13pt; margin: 8px 0 0; text-transform: uppercase; letter-spacing: 0.04em; }
    .periodo { font-size: 9pt; color: #555; margin-bottom: 10px; }
    h2 { font-size: 10pt; margin: 14px 0 6px; text-transform: uppercase; letter-spacing: 0.06em; }
    p { margin: 0 0 6px; text-align: justify; }
    table { width: 100%; border-collapse: collapse; font-size: 9pt; margin: 4px 0 8px; }
    th { background: #f2f0f6; text-align: left; }
    th, td { border: 1px solid #ddd; padding: 4px 6px; }
    td.n, th.n { text-align: right; width: 64px; }
    .resumo td { border: none; text-align: center; width: 25%; }
    .resumo .v { font-size: 15pt; font-weight: bold; }
    .resumo .l { font-size: 8pt; color: #555; }
    .proj { border: 1px solid #ddd; padding: 6px 8px; margin-bottom: 6px; }
    .proj .t { font-weight: bold; }
    .proj .m { font-size: 8.5pt; color: #555; }
    .assinaturas { margin-top: 22mm; width: 100%; }
    .assinaturas td { border: none; border-top: 1px solid #333; text-align: center; width: 45%; padding-top: 4px; font-size: 9pt; }
    .assinaturas td.vao { border-top: none; width: 10%; }
    .rodape { position: fixed; bottom: -9mm; left: 0; right: 0; font-size: 7.5pt; color: #666; border-top: 1px solid #eee; padding-top: 3px; }
</style>
</head>
<body>
    <div class="topo">
        <div class="org">{{ $associacao->nome }}</div>
        <div class="sub">{{ $associacao->cidade }}@if($associacao->uf)/{{ $associacao->uf }}@endif @if($associacao->cnpj) · CNPJ {{ $associacao->cnpj }}@endif</div>
    </div>

    <h1>Relatório de atividades</h1>
    <div class="periodo">Janeiro a dezembro de {{ $ano }} · Posição em {{ $posicao }}</div>

    <h2>1. Resumo em números</h2>
    <table class="resumo">
        <tr>
            <td><div class="v">{{ $resumo['atividades'] }}</div><div class="l">atividades realizadas</div></td>
            <td><div class="v">{{ $resumo['participacoes'] }}</div><div class="l">participações</div></td>
            <td><div class="v">{{ $resumo['media'] === null ? '—' : number_format($resumo['media'], 1, ',', '.') }}</div><div class="l">presentes por atividade</div></td>
            <td><div class="v">{{ $horas($resumo['minutos']) }}</div><div class="l">horas de atividade</div></td>
        </tr>
    </table>
    @if($resumo['atividades'] > 0)
        <p>Em {{ $ano }} a {{ $associacao->sigla ?: $associacao->nome }} realizou {{ $resumo['atividades'] }} {{ $resumo['atividades'] === 1 ? 'atividade' : 'atividades' }}@if(count($tipos)) ({{ implode(', ', $tipos) }})@endif, com {{ $resumo['participacoes'] }} participações.</p>
    @else
        <p>Nenhuma atividade lançada em {{ $ano }}.</p>
    @endif

    <h2>2. Atividades realizadas</h2>
    <table>
        <thead><tr><th style="width: 46px">Data</th><th>Atividade</th><th>Local</th><th class="n">Presentes</th><th>Projeto</th></tr></thead>
        <tbody>
        @foreach($atividades as $a)
            <tr><td>{{ $a['data'] }}</td><td>{{ $a['titulo'] }}</td><td>{{ $a['local'] }}</td><td class="n">{{ $a['presentes'] }}</td><td>{{ $a['projeto'] }}</td></tr>
        @endforeach
        <tr><th colspan="3">Total · {{ $resumo['atividades'] }} {{ $resumo['atividades'] === 1 ? 'atividade' : 'atividades' }}</th><th class="n">{{ $resumo['participacoes'] }}</th><th></th></tr>
        </tbody>
    </table>

    <h2>3. Atividades por projeto</h2>
    @forelse($porProjeto as $p)
        <div class="proj">
            <div class="t">{{ $p['projeto'] }}</div>
            <div class="m">{{ $p['atividades'] }} {{ $p['atividades'] === 1 ? 'atividade' : 'atividades' }} · {{ $p['presentes'] }} presentes · {{ $horas($p['minutos']) }}</div>
        </div>
    @empty
        <p>—</p>
    @endforelse
    @if($resumo['sem_lista'] > 0)
        <p>{{ $resumo['sem_lista'] }} {{ $resumo['sem_lista'] === 1 ? 'atividade está' : 'atividades estão' }} sem lista de presença anexada e {{ $resumo['sem_lista'] === 1 ? 'aparece' : 'aparecem' }} aqui só como realizada.</p>
    @endif

    <p style="margin-top: 14px">{{ $associacao->cidade }}@if($associacao->uf)/{{ $associacao->uf }}@endif, ____ de ______________ de {{ $ano }}.</p>
    <table class="assinaturas">
        <tr>
            <td>{{ $presidente['nome'] ?? '' }}<br>Presidente</td>
            <td class="vao"></td>
            <td>{{ $secretaria['nome'] ?? '' }}<br>Secretária</td>
        </tr>
    </table>

    <div class="rodape">Gerado pelo oimpresso em {{ $emitido }} · só números e nomes de atividades, sem dados de saúde</div>
</body>
</html>
