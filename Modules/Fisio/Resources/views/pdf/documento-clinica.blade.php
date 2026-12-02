{{--
    Documentos que a clínica emite (US-FISIO-085..079): declaração de comparecimento, receituário
    fisioterapêutico, atestado, solicitação de exames e encaminhamento. Base comum dos impressos
    (pdf/_base): cabeçalho com a clínica, rodapé com emissão e "Página X de Y".

    Tudo vem de `$doc`, o `conteudo` gravado na emissão (fisio_issued_documents): a reimpressão sai
    igual à primeira via. Linguagem visual do protótipo
    prototipo-ui/cowork/Wagner/prototipos/fisio/ExamesReceitas.dc.html (bloco "Receituário"):
    título, paciente, texto, lista numerada e a linha de assinatura com o CREFITO.

    `$assinatura_digital` = titular do A1 ICP-Brasil da empresa, ou null: o PDF diz qual dos dois
    (US-FISIO-090). O texto entra ANTES da assinatura; por isso ele fala do certificado, não do
    resultado da conta.
--}}
@extends('fisio::pdf._base', ['documento' => [
    'titulo' => $doc['titulo'] ?? 'Documento',
    'numero' => 'Documento nº '.($doc['numero'] ?? '—'),
]])

@section('estilos')
<style>
    body { font-size: 11pt; line-height: 1.45; }
    .texto { font-size: 11.5pt; margin: 2mm 0 5mm; text-align: justify; }
    .itens { margin: 0 0 5mm; padding: 0; }
    .itens li { margin: 0 0 2.5mm 6mm; }
    .itens .cat { font-size: 7.5pt; font-weight: bold; color: #5e3d9e; text-transform: uppercase; letter-spacing: 0.4pt; }
    .itens .uso { color: #58554f; font-size: 9.5pt; }
    .local { margin-top: 8mm; }
    .verificacao { margin-top: 8mm; border-top: 0.5pt solid #dfdedb; padding-top: 2mm; font-size: 7pt; color: #58554f; line-height: 1.4; }
    .verificacao .qr { float: right; width: 22mm; height: 22mm; margin: 0 0 2mm 4mm; }
    .verificacao .hash { font-family: DejaVu Sans Mono, monospace; font-size: 6.5pt; word-break: break-all; }
</style>
@endsection

@section('aviso')
Documento com dado de saúde (LGPD, art. 11): compartilhe só com quem precisa.
@endsection

@section('conteudo')
<h1 class="titulo-doc">{{ $doc['titulo'] ?? '' }}</h1>
<div class="subtitulo-doc">Paciente: <b>{{ $doc['paciente'] ?? '' }}</b></div>

@if(($doc['tipo'] ?? '') === 'encaminhamento' && !empty($doc['destino']))
    <table class="ficha" style="margin-bottom: 3mm">
        <tr><th>Para</th><td>{{ $doc['destino'] }}</td></tr>
    </table>
@endif

<div class="texto">{{ $doc['texto'] ?? '' }}</div>

@if(!empty($doc['acompanhante']))
    <div class="texto">Acompanhante durante o atendimento: <b>{{ $doc['acompanhante'] }}</b>.</div>
@endif

@if(!empty($doc['atendimento']))
    <div class="texto">Atendimento em <b>{{ $doc['atendimento']['dia'] ?? '' }}</b>, das {{ $doc['atendimento']['entrada'] ?? '' }} às {{ $doc['atendimento']['saida'] ?? '' }}.</div>
@endif

@if(!empty($doc['cid']))
    <div class="texto">CID-10: <b>{{ $doc['cid'] }}</b> — incluído com a autorização expressa do paciente (LGPD, art. 11, I).</div>
@endif

@if(!empty($doc['afastamento']))
    <div class="texto">Recomendo o afastamento do ambiente de trabalho por <b>{{ $doc['afastamento']['dias'] }} {{ $doc['afastamento']['dias'] === 1 ? 'dia' : 'dias' }}</b>, a partir de <b>{{ $doc['afastamento']['inicio'] }}</b>, para a eficácia do tratamento fisioterapêutico (Res. COFFITO 464/2016, art. 1º, "b").</div>
@endif

@if(!empty($doc['sessoes']) && count($doc['sessoes']) > 1)
    <div class="secao">Sessões ({{ count($doc['sessoes']) }})</div>
    <table class="grade">
        <tr><th>Data</th><th class="num">Entrada</th><th class="num">Saída</th></tr>
        @foreach($doc['sessoes'] as $s)
            <tr><td>{{ $s['dia'] }}</td><td class="num">{{ $s['entrada'] }}</td><td class="num">{{ $s['saida'] }}</td></tr>
        @endforeach
    </table>
@endif

@if(!empty($doc['itens']))
    <div class="secao">
        @switch($doc['tipo'] ?? '')
            @case('receituario') Prescrição @break
            @case('solicitacao_exames') Exames solicitados @break
            @default Itens
        @endswitch
    </div>
    <ol class="itens">
        @foreach($doc['itens'] as $item)
            <li>
                @if(!empty($item['categoria']))<span class="cat">{{ $categorias[$item['categoria']] ?? $item['categoria'] }}</span><br>@endif
                <b>{{ $item['descricao'] ?? '' }}</b>@if(!empty($item['codigo'])) <span class="uso">· TUSS {{ $item['codigo'] }}</span>@endif
                @if(($item['categoria'] ?? '') === 'medicamento' && !empty($item['via']))
                    {{-- Medicamento estruturado (US-FISIO-086): via · dose · frequência · duração; quantidade à parte. --}}
                    <br><span class="uso">Via {{ mb_strtolower($vias[$item['via']] ?? $item['via']) }} · {{ $item['dose'] ?? '' }} · {{ $item['frequencia'] ?? '' }} · por {{ $item['duracao'] ?? '' }}</span>
                    @if(!empty($item['quantidade']))<br><span class="uso">Quantidade: {{ $item['quantidade'] }}</span>@endif
                    @if(!empty($item['uso']))<br><span class="uso">Orientação: {{ $item['uso'] }}</span>@endif
                @elseif(!empty($item['uso']))
                    <br><span class="uso">@if(($item['categoria'] ?? '') === 'medicamento')Posologia: @endif{{ $item['uso'] }}</span>
                @endif
            </li>
        @endforeach
    </ol>
@endif

@if(!empty($doc['observacao']))
    <div class="secao">{{ ($doc['tipo'] ?? '') === 'encaminhamento' ? 'Motivo' : (($doc['tipo'] ?? '') === 'solicitacao_exames' ? 'Indicação' : 'Observações') }}</div>
    <div>{{ $doc['observacao'] }}</div>
@endif

<div class="local">{{ $clinica['nome'] ?? '' }}, {{ $emitido_em }}.</div>

<div class="assinatura">
    <div class="linha">
        <div class="nome">{{ $doc['profissional'] ?? '' }}</div>
        <div class="dados">
            @if(($doc['tipo'] ?? '') === 'comparecimento')
                {{ !empty($doc['crefito']) ? 'Fisioterapeuta · '.$doc['crefito'] : 'Pela administração da clínica' }}
            @else
                Fisioterapeuta · {{ $doc['crefito'] ?? 'CREFITO não informado' }}
            @endif
        </div>
    </div>
</div>

<div class="verificacao">
    @if(!empty($conferir_url))
        {{-- QR da conferência pública (US-FISIO-090): abre a página com clínica, tipo, número e data. --}}
        <img class="qr" src="data:image/png;base64,{{ \Milon\Barcode\Facades\DNS2DFacade::getBarcodePNG($conferir_url, 'QRCODE', 3, 3) }}" alt="QR para conferir o documento">
    @endif
    @if($assinatura_digital)
        Assinado digitalmente com certificado ICP-Brasil de {{ $assinatura_digital }}, na Política AD-RB para PDF (PA_PAdES_AD_RB v1.3; MP 2.200-2/2001, art. 10).
        Confira a assinatura no leitor de PDF.
    @else
        Documento sem assinatura digital: a empresa não tem certificado A1 ICP-Brasil ativo.
        Vale com a assinatura de próprio punho acima.
    @endif
    @if(($doc['tipo'] ?? '') === 'comparecimento')
        <br>Declaração de comparecimento, sem recomendação de afastamento (Res. CFM 2.381/2024, art. 4º, III).
    @endif
    <br>Registrado no prontuário (Res. COFFITO 414/2012). Primeira via em {{ $emitido_em }}@if($reimpresso_em !== $emitido_em); esta via em {{ $reimpresso_em }}@endif.
    <br>Código de conferência (SHA-256): <span class="hash">{{ $hash }}</span>
    @if(!empty($conferir_url))<br>Confira em {{ $conferir_url }}@endif
</div>
@endsection
