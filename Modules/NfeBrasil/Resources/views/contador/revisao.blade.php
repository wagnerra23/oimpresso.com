{{--
  Revisão do contador pelo link (playbook Fiscal thread 15b). Página pública, sem o shell do ERP:
  quem abre não tem conta. Só regras fiscais — nada de cliente, venda ou valor de nota.
--}}
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Revisão de regras fiscais — {{ $empresa }}</title>
    <style>
        body { font-family: system-ui, sans-serif; margin: 0; padding: 24px 16px; color: #1f2937; background: #f9fafb; }
        main { max-width: 960px; margin: 0 auto; }
        h1 { font-size: 20px; margin: 0 0 4px; }
        .sub { color: #6b7280; margin: 0 0 24px; }
        .card { background: #fff; border: 1px solid #e5e7eb; border-radius: 8px; padding: 16px; margin-bottom: 12px; }
        .erro { color: #b91c1c; }
        table { border-collapse: collapse; width: 100%; font-size: 14px; }
        td, th { text-align: left; padding: 4px 8px; border-bottom: 1px solid #f3f4f6; }
        button { min-height: 44px; padding: 0 16px; border-radius: 6px; border: 1px solid #d1d5db; background: #fff; cursor: pointer; }
        button.primario { background: #4f46e5; border-color: #4f46e5; color: #fff; }
        input[type=text], textarea { font: inherit; padding: 8px; border: 1px solid #d1d5db; border-radius: 6px; }
        .acoes { display: flex; gap: 8px; flex-wrap: wrap; margin-top: 12px; align-items: flex-start; }
    </style>
</head>
<body>
<main>
    <h1>Revisão de regras fiscais</h1>
    <p class="sub">{{ $empresa }} · para {{ $link->nome }}@if($link->crc) (CRC {{ $link->crc }})@endif</p>

    @if ($modo === 'codigo')
        <div class="card">
            <p>Enviamos um código de 6 dígitos para o seu e-mail. Ele vale 15 minutos.</p>
            @if (! empty($erro))<p class="erro" role="alert">{{ $erro }}</p>@endif
            <form method="post" action="{{ request()->fullUrl() }}" class="acoes">
                @csrf
                <label for="codigo">Código</label>
                <input type="text" id="codigo" name="codigo" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required>
                <button type="submit" class="primario">Entrar</button>
            </form>
        </div>
    @else
        @if (isset($errors) && $errors->any())<p class="erro" role="alert">{{ $errors->first() }}</p>@endif
        <p><a href="{{ route('nfe-brasil.contador.csv', ['link' => $link->id]) }}">Baixar regras (CSV)</a>
            — devolva o arquivo à empresa; ela importa e as mudanças voltam para você aceitar.</p>

        @if (! empty($fechamento))
            {{-- Fechamento do mês (thread 28 · D-FECHAMENTO). Só agregados: nenhuma venda, cliente ou nota individual. --}}
            <section class="card" data-contract="fechamento-contador" aria-labelledby="fechamento-h">
                <h2 id="fechamento-h" style="font-size:16px;margin:0 0 4px">Fechamento {{ $fechamento['competencia'] }}</h2>
                <p class="sub" style="margin-bottom:8px">Só informa: não gera DAS nem transmite o PGDAS. Nenhuma pendência bloqueia o fechamento.</p>
                <table>
                    <thead><tr><th>#</th><th>O que conferir</th><th>Situação do mês</th><th>Resultado</th></tr></thead>
                    <tbody>
                    @foreach ($fechamento['conferencias'] as $c)
                        <tr data-conferencia="{{ $c['id'] }}" data-situacao="{{ $c['situacao'] }}">
                            <td>{{ $c['id'] }}</td>
                            <td><strong>{{ $c['titulo'] }}</strong><div class="sub" style="margin:0">{{ $c['lei'] }}</div></td>
                            <td>{{ $c['obtido'] }}@if ($c['acao'])<div class="erro">{{ $c['acao'] }}</div>@endif</td>
                            <td>{{ ['ok' => 'ok', 'atencao' => 'atenção', 'pendente' => 'pendente', 'sem_fonte' => 'sem fonte'][$c['situacao']] ?? $c['situacao'] }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </section>
        @endif

        @php
            $rotulos = ['ncm' => 'NCM', 'uf_origem' => 'Estado de origem', 'uf_destino' => 'Estado de destino', 'operacao_id' => 'Operação', 'cfop' => 'CFOP', 'csosn' => 'CSOSN', 'cst' => 'CST do ICMS',
                'aliquota_icms' => 'ICMS', 'aliquota_pis' => 'PIS', 'aliquota_cofins' => 'Cofins', 'aliquota_ipi' => 'IPI', 'mva' => 'MVA', 'fcp' => 'Fundo de pobreza', 'c_class_trib' => 'Classificação do IBS e da CBS',
                'cst_ibs' => 'CST do IBS', 'cst_cbs' => 'CST da CBS', 'aliquota_ibs' => 'IBS', 'aliquota_cbs' => 'CBS', 'valida_de' => 'Vale a partir de', 'natureza' => 'É', 'codigo_servico' => 'Item da LC 116', 'fonte' => 'Por quê',
                'cst_pis' => 'CST do PIS', 'cst_cofins' => 'CST da Cofins', 'fora_do_estado' => 'Venda para outro estado'];
            // Alíquota é gravada em fração (0,17); o contador lê em porcentagem.
            $mostrar = fn (string $campo, $v) => match (true) {
                $v === null || $v === '' => '—',
                (str_starts_with($campo, 'aliquota_') || in_array($campo, ['mva', 'fcp'], true)) && is_numeric($v) => rtrim(rtrim(number_format((float) $v * 100, 4, ',', '.'), '0'), ',') . '%',
                $campo === 'natureza' => ['mercadoria' => 'mercadoria (ICMS, NF-e)', 'servico' => 'serviço (ISS, NFS-e)', 'pendente' => 'a decidir'][$v] ?? $v,
                $campo === 'fora_do_estado' => 'CFOP e ICMS interestadual pela tabela do Senado',
                $campo === 'valida_de' => \Illuminate\Support\Carbon::parse($v)->format('d/m/Y'),
                default => $v,
            };
        @endphp
        @forelse ($revisoes as $v)
            <div class="card">
                @if ($v->ncm === null)<strong>{{ $v->diff['produto'][1] ?? 'Produto' }}</strong>@else<strong>NCM {{ $v->ncm }}</strong> · {{ $v->uf_origem }} → {{ $v->uf_destino ?: 'todas as UFs' }}@endif
                <div class="sub">{{ $v->autor }} · {{ \Illuminate\Support\Carbon::parse($v->created_at)->format('d/m/Y H:i') }} · origem: {{ $v->origem }}</div>
                @if ($v->proposta !== null)
                    <p><strong>{{ empty($v->proposta['so_pergunta']) ? 'Proposta da IA. Ainda não vale: só passa a valer nas notas quando você aceitar.' : 'A IA não teve certeza e não propôs imposto. Responda a pergunta abaixo.' }}</strong></p>
                    <p>{{ $v->proposta_motivo }}@if (! empty($v->proposta['base_legal'])) <span class="sub">Base citada pela IA, confira: {{ $v->proposta['base_legal'] }}</span>@endif</p>
                    @foreach ($v->proposta['perguntas'] ?? [] as $pergunta)<p class="erro">{{ $pergunta }}</p>@endforeach
                @endif
                @if ($v->diff !== [])
                <table>
                    <thead><tr><th>Campo</th><th>De</th><th>Para</th></tr></thead>
                    <tbody>
                    @foreach (collect($v->diff)->except('produto') as $campo => $par)
                        <tr><td>{{ $rotulos[$campo] ?? $campo }}</td><td>{{ $mostrar($campo, $par[0] ?? null) }}</td><td>{{ $mostrar($campo, $par[1] ?? null) }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
                @endif
                @if (! empty($v->proposta['situacoes']))
                    <h3 style="font-size:14px;margin:16px 0 4px">Como a venda sai com esta proposta</h3>
                    <table>
                        <thead><tr><th>Quem compra</th><th>CFOP</th><th>CST ou CSOSN</th><th>ICMS</th><th>DIFAL</th></tr></thead>
                        <tbody>
                        @foreach ($v->proposta['situacoes'] as $s)
                            <tr><td>{{ $s['caso'] }}</td>
                            @if ($s['aviso'] !== null)<td colspan="4" class="erro">{{ $s['aviso'] }}</td>
                            @else<td>{{ $s['cfop'] }}</td><td>{{ $s['codigo'] }}</td><td>{{ $mostrar('aliquota_icms', $s['icms']) }}</td><td>{{ $mostrar('aliquota_icms', $s['difal']) }}</td>@endif</tr>
                        @endforeach
                        </tbody>
                    </table>
                @endif
                @if ($v->status === 'ajuste_pedido')
                    <p>Ajuste pedido: {{ $v->comentario }}</p>
                    <p class="sub">Recebido. A equipe do sistema corrige, e a empresa manda a lista de novo.</p>
                @else
                    <div class="acoes">
                        @if (empty($v->proposta['so_pergunta']))
                        <form method="post" action="{{ route('nfe-brasil.contador.aceitar', ['link' => $link->id, 'id' => $v->id]) }}">
                            @csrf<button type="submit" class="primario">Aceitar</button>
                        </form>
                        @endif
                        <form method="post" action="{{ route('nfe-brasil.contador.ajuste', ['link' => $link->id, 'id' => $v->id]) }}" class="acoes">
                            @csrf
                            <textarea name="comentario" rows="2" aria-label="O que precisa ser ajustado" required></textarea>
                            <button type="submit">{{ empty($v->proposta['so_pergunta']) ? 'Pedir ajuste' : 'Responder' }}</button>
                        </form>
                    </div>
                @endif
            </div>
        @empty
            <div class="card">Nada para revisar agora.</div>
        @endforelse
        @if (! empty($outras))
            <section class="card" data-contract="outras-notas">
                <h2 style="font-size:16px;margin:0 0 4px">As outras notas que o sistema tira</h2>
                <table>
                    <thead><tr><th>Nota</th><th>Tipo</th><th>CFOP</th><th>De onde vem o imposto</th></tr></thead>
                    <tbody>@foreach ($outras as $o)<tr><td>{{ $o['nota'] }}</td><td>{{ $o['sentido'] }}</td><td>{{ $o['cfop'] }}</td><td>{{ $o['imposto'] }}</td></tr>@endforeach</tbody>
                </table>
            </section>
        @endif
    @endif
</main>
</body>
</html>
