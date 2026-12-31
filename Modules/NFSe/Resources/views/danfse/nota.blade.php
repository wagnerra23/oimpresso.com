{{-- DANFSe v2.0, Nota Técnica SE/CGNFS-e 008/2026. Os dados vêm prontos de Modules\NFSe\Services\Danfse. --}}
@php
    $linhas = fn (array $campos, int $porLinha): array => array_chunk($campos, $porLinha, true);
    $pessoas = [
        ['TOMADOR / ADQUIRENTE', $tomador, 'TOMADOR/ADQUIRENTE DA OPERAÇÃO NÃO IDENTIFICADO NA NFS-e'],
        ['DESTINATÁRIO DA OPERAÇÃO', $destinatario, $destinatarioTexto],
        ['INTERMEDIÁRIO DA OPERAÇÃO', $intermediario, 'INTERMEDIÁRIO DA OPERAÇÃO NÃO IDENTIFICADO NA NFS-e'],
    ];
@endphp
<style>
    table { width: 100%; border-collapse: collapse; }
    td { vertical-align: top; padding: 0.7mm 1mm; font-size: 7pt; }
    .bloco { border-top: 0.5pt solid #000; }
    .tit { background: #f2f2f2; font-weight: bold; font-size: 7pt; text-transform: uppercase; }
    .rot { font-weight: bold; font-size: 6pt; }
    .cinza { background: #f2f2f2; }
    .centro { text-align: center; }
</style>
<div style="border: 1pt solid #000;">
<table class="cinza">
    <tr>
        <td style="width: 25%; font-size: 11pt; font-weight: bold; vertical-align: middle;">NFS-e<br><span style="font-size: 6pt;">Nota Fiscal de Serviço eletrônica</span></td>
        <td class="centro" style="width: 50%; font-size: 9pt; font-weight: bold;">DANFSe v2.0<br>Documento Auxiliar da NFS-e
            @if ($homologacao)<br><span style="color: #ff0000;">NFS-e SEM VALIDADE JURÍDICA</span>@endif</td>
        <td style="width: 25%; font-size: 6pt;">{{ $municipio }}<br>Ambiente gerador: {{ $ambiente }}<br>Tipo de ambiente: {{ $tipoAmbiente }}</td>
    </tr>
</table>
<table class="bloco">
    <tr>
        <td colspan="3" style="width: 80%;"><span class="rot">CHAVE DE ACESSO DA NFS-e</span><br>{{ $chave }}</td>
        <td rowspan="4" class="centro" style="width: 20%; font-size: 5.5pt;"><img src="data:image/png;base64,{{ $qr }}" style="width: 17mm; height: 17mm;"><br>&nbsp;<br>
            A autenticidade desta NFS-e pode ser verificada pela leitura deste código QR ou pela consulta da chave de acesso no portal nacional da NFS-e</td>
    </tr>
    @foreach ($linhas($nota, 3) as $linha)
        <tr>@foreach ($linha as $rotulo => $valor)<td @if ($rotulo === 'Emitente da NFS-e') class="cinza" @endif><span class="rot">{{ $rotulo }}</span><br>{{ $valor }}</td>@endforeach</tr>
    @endforeach
</table>
@include('nfse::danfse.pessoa', ['titulo' => 'PRESTADOR / FORNECEDOR', 'p' => $prestador, 'vazio' => ''])
@foreach ($pessoas as [$titulo, $p, $vazio])
    @include('nfse::danfse.pessoa', ['titulo' => $titulo, 'p' => $p, 'vazio' => $vazio])
@endforeach
<table class="bloco">
    <tr>
        <td class="tit" style="width: 25%;">SERVIÇO PRESTADO</td>
        <td style="width: 25%;"><span class="rot">Código de Tributação Nacional / Municipal</span><br>{{ $servico['codigo'] }}</td>
        <td style="width: 20%;"><span class="rot">Código da NBS</span><br>{{ $servico['nbs'] }}</td>
        <td style="width: 30%;"><span class="rot">Local da Prestação / Sigla UF / País</span><br>{{ $servico['local'] }}</td>
    </tr>
    <tr><td colspan="4"><span class="rot">Descrição do Código de Tributação Nacional / Municipal</span><br>{{ $servico['nome'] }}</td></tr>
    <tr><td colspan="4"><span class="rot">Descrição do Serviço</span><br>{!! nl2br(e($servico['descricao'])) !!}</td></tr>
</table>
@foreach ([['TRIBUTAÇÃO MUNICIPAL (ISSQN)', $municipal], ['TRIBUTAÇÃO FEDERAL (EXCETO CBS)', $federal], ['TRIBUTAÇÃO IBS / CBS', $ibscbs], ['VALOR TOTAL DA NFS-e', $totais]] as [$titulo, $campos])
    <table class="bloco">
        <tr><td colspan="4" class="tit">{{ $titulo }}</td></tr>
        @if ($campos === null)
            <tr><td colspan="4">IBS/CBS NÃO IDENTIFICADO NA NFS-e</td></tr>
        @else
            @foreach ($linhas($campos, 4) as $linha)
                <tr>@foreach ($linha as $rotulo => $valor)<td style="width: 25%;" @if (str_ends_with($rotulo, '+ IBS/CBS')) class="cinza" @endif><span class="rot">{{ $rotulo }}</span><br>{{ $valor }}</td>@endforeach
                    @for ($i = count($linha); $i < 4; $i++)<td style="width: 25%;"></td>@endfor</tr>
            @endforeach
        @endif
    </table>
@endforeach
<table class="bloco">
    <tr><td class="tit">INFORMAÇÕES COMPLEMENTARES</td></tr>
    <tr><td>@if ($complementares !== ''){!! nl2br(e($complementares)) !!}<br>@endif{{ $tributos }}</td></tr>
</table>
</div>
