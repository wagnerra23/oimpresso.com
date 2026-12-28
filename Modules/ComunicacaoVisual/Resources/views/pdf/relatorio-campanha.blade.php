<!DOCTYPE html>
<html lang="pt-BR">
<head><meta charset="utf-8"><style>
    @page { margin: 36pt; } body { font-family: DejaVu Sans, sans-serif; font-size: 9pt; color: #111; }
    h1 { font-size: 16pt; margin: 0 0 4pt; } h2 { font-size: 11pt; margin: 0 0 2pt; } .fino { color: #555; font-size: 8pt; }
    .loja { page-break-inside: avoid; border-top: 1px solid #ccc; padding: 8pt 0; } .loja img { height: 130pt; margin: 4pt 4pt 0 0; }
</style></head>
<body>
    @php($nomes = ['aberta' => 'Sem medida', 'a_liberar' => 'Falta liberar', 'a_medir' => 'Visita marcada', 'medida' => 'Medida', 'liberada' => 'Na fila', 'em_producao' => 'Em produção', 'pronta' => 'Pronta', 'instalada' => 'Instalada', 'problema' => 'Com problema', 'cancelada' => 'Cancelada'])
    <div class="fino">{{ $empresa }}</div>
    <h1>{{ $a['nome'] }}</h1>
    <p>{{ $a['cliente'] }} · {{ $a['resumo']['instalada'] ?? 0 }} de {{ count($a['lojas']) - ($a['resumo']['cancelada'] ?? 0) }} lojas instaladas</p>
    @foreach ($a['lojas'] as $l)
        <div class="loja">
            <h2>{{ $l['codigo'] ? $l['codigo'].' · ' : '' }}{{ $l['nome'] }}</h2>
            <div>{{ $nomes[$l['etapa']] ?? $l['etapa'] }}@if ($l['instalada_em']) em {{ \Illuminate\Support\Carbon::parse($l['instalada_em'])->format('d/m/Y') }}@endif @if ($l['confirmada_por']) · confirmada por {{ $l['confirmada_por'] }}@endif</div>
            <div class="fino">{{ $l['endereco'] }}</div>
            @if ($l['problema'])<div>{{ $l['problema'] }}</div>@endif
            @foreach ($l['imagens'] as $img)<img src="{{ $img }}" alt="">@endforeach
        </div>
    @endforeach
</body>
</html>
