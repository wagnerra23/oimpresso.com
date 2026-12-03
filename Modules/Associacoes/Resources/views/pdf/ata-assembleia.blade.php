{{-- Ata da assembleia em A4 (ADR 0470 · canvas AssocAta). Gerada pelo AssembleiasDaAssociacao. --}}
@php
    $presidente = collect($diretoria)->first(fn ($d) => str_starts_with(mb_strtolower($d['cargo'] ?? ''), 'presid'));
    $secretaria = collect($diretoria)->first(fn ($d) => str_starts_with(mb_strtolower($d['cargo'] ?? ''), 'secret'));
    $rotulo = ['pendente' => '—', 'aprovado' => 'Aprovado', 'rejeitado' => 'Rejeitado', 'adiado' => 'Adiado'];
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<title>Ata da assembleia {{ $tipo }} · {{ $associacao->nome }}</title>
<style>
    @page { margin: 20mm 19mm 18mm 19mm; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 10.5pt; line-height: 1.5; color: #1d1b22; }
    .topo { text-align: center; }
    .topo .org { font-size: 9pt; letter-spacing: 0.08em; color: #555; text-transform: uppercase; }
    .topo h1 { font-size: 13.5pt; margin: 2px 0 8px; text-transform: uppercase; }
    p { margin: 0 0 6px; text-align: justify; }
    table { width: 100%; border-collapse: collapse; font-size: 9.5pt; margin: 4px 0 8px; }
    th { background: #f2f0f6; }
    th, td { border: 1px solid #ddd; padding: 5px 7px; }
    td.n { text-align: center; width: 62px; }
    td.r { text-align: center; width: 86px; font-weight: bold; }
    h2 { font-size: 10.5pt; margin: 10px 0 4px; }
    .assinaturas { margin-top: 26mm; width: 100%; }
    .assinaturas td { border: none; border-top: 1px solid #333; text-align: center; width: 45%; padding-top: 4px; font-size: 9.5pt; }
    .assinaturas td.vao { border-top: none; width: 10%; }
    .presenca td { font-size: 9pt; }
    .rodape { position: fixed; bottom: -9mm; left: 0; right: 0; font-size: 7.5pt; color: #666; border-top: 1px solid #eee; padding-top: 3px; }
</style>
</head>
<body>
    <div class="topo">
        <div class="org">{{ $associacao->nome }}@if($associacao->cnpj) · CNPJ {{ $associacao->cnpj }}@endif · {{ $associacao->cidade }}@if($associacao->uf)/{{ $associacao->uf }}@endif</div>
        <h1>Ata da Assembleia Geral {{ $tipo }} de {{ $assembleia->data->format('d/m/Y') }}</h1>
    </div>

    <p>
        Em {{ $quando }}, em {{ $assembleia->local }}, reuniram-se as associadas da {{ $associacao->nome }}
        {{-- Sem @if colado em palavra: o Blade só lê diretiva depois de espaço ou símbolo ("ativas@if" vira texto
             e o @endif sobra — erro de sintaxe que derrubava a geração da ata). Os trechos opcionais são expressões. --}}
        em Assembleia Geral {{ $tipo }}{{ $edital ? ', convocadas por edital publicado em '.$edital : '' }}, conforme o estatuto.
        Presentes {{ $quorum['presentes'] }} das {{ $quorum['ativas'] }} associadas ativas{{ $quorum['percentual'] !== null ? ' ('.$quorum['percentual'].'%)' : '' }},
        conforme a lista de presença anexa.
    </p>
    <p>
        {{ $presidente ? 'A presidente, '.$presidente['nome'].', abriu os trabalhos' : 'A presidência abriu os trabalhos' }}{{ $secretaria ? ' e convidou '.$secretaria['nome'].' para secretariar' : '' }}. Lida a ordem do dia, passou-se às deliberações:
    </p>

    <table>
        <thead><tr><th style="text-align: left">Item da pauta</th><th>A favor</th><th>Contra</th><th>Abstenção</th><th>Resultado</th></tr></thead>
        <tbody>
        @foreach($deliberacoes as $i => $d)
            <tr>
                <td>{{ $i + 1 }}. {{ $d['item'] }}</td>
                <td class="n">{{ $d['favor'] ?? '' }}</td>
                <td class="n">{{ $d['contra'] ?? '' }}</td>
                <td class="n">{{ $d['abstencao'] ?? '' }}</td>
                <td class="r">{{ $rotulo[$d['resultado'] ?? 'pendente'] ?? '—' }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <p>Nada mais havendo a tratar, a assembleia foi encerrada, e a secretária lavrou a presente ata, que vai assinada por ela e pela presidente.</p>

    <table class="assinaturas">
        <tr>
            <td>{{ $presidente['nome'] ?? '' }}<br>Presidente</td>
            <td class="vao"></td>
            <td>{{ $secretaria['nome'] ?? '' }}<br>Secretária</td>
        </tr>
    </table>

    <h2>Lista de presença ({{ count($presentes) }})</h2>
    @if(count($presentes) === 0)
        <p>Nenhuma presença registrada.</p>
    @else
        <table class="presenca">
            @foreach($presentes as $i => $p)
                <tr><td style="width: 7%">{{ $i + 1 }}</td><td>{{ $p['nome'] }}</td><td style="width: 42%">&nbsp;</td></tr>
            @endforeach
        </table>
    @endif

    <div class="rodape">Anexo: lista de presença com {{ count($presentes) }} {{ count($presentes) === 1 ? 'assinatura' : 'assinaturas' }} · gerada pelo oimpresso em {{ $emitido }} · confira antes de assinar e registrar</div>
</body>
</html>