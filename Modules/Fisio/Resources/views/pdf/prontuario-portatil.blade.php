{{--
    Prontuário exportado pelo profissional (E1-09 · ADR 0478): cópia legível do MESMO Bundle FHIR do
    JSON, com uma linha de autoria e assinatura por atendimento assinado. Base comum dos impressos.
    Nada aqui calcula ou interpreta dado.
--}}
@extends('fisio::pdf._base', ['documento' => ['titulo' => 'Prontuário']])

@section('estilos')
<style>
    .secao-hist { font-size: 11pt; font-weight: bold; margin: 5mm 0 1.5mm; border-bottom: 0.75pt solid #c9c7c2; }
    .linha { padding: 1mm 0; border-bottom: 0.5pt solid #e2e0dc; }
    .nota { font-size: 8.5pt; color: #5a5650; margin-top: 6mm; }
</style>
@endsection

@section('aviso')Cópia legível do arquivo JSON (padrão FHIR), com autoria e assinatura@endsection

@section('conteudo')
@php $atual = null; @endphp
@foreach($itens as $item)
    @if($item['secao'] !== $atual)
        @php $atual = $item['secao']; @endphp
        <div class="secao-hist">{{ $item['secao'] }}</div>
    @endif
    <div class="linha" data-item>{{ $item['texto'] }}</div>
@endforeach
<p class="nota">Este PDF traz os mesmos {{ count($itens) }} itens do arquivo JSON exportado. Cada atendimento assinado aparece com quem assinou, quando e o código (sha256) do conteúdo assinado.</p>
@endsection
