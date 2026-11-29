{{--
    Cópia legível de "Baixar meu histórico" (ADR 0459 D7 · US-NP-010). Base comum dos impressos (pdf/_base).
    As linhas vêm de NucleoPaciente\Support\HistoricoLegivel sobre o MESMO Bundle do JSON — uma linha por
    recurso, na mesma ordem, agrupadas pela seção. Nada aqui calcula ou interpreta dado.
--}}
@extends('fisio::pdf._base', ['documento' => ['titulo' => 'Meu histórico']])

@section('estilos')
<style>
    .secao-hist { font-size: 11pt; font-weight: bold; margin: 5mm 0 1.5mm; border-bottom: 0.75pt solid #c9c7c2; }
    .linha { padding: 1mm 0; border-bottom: 0.5pt solid #e2e0dc; }
    .nota { font-size: 8.5pt; color: #5a5650; margin-top: 6mm; }
</style>
@endsection

@section('aviso')Cópia legível do arquivo JSON (padrão FHIR)@endsection

@section('conteudo')
@php $atual = null; @endphp
@foreach($itens as $item)
    @if($item['secao'] !== $atual)
        @php $atual = $item['secao']; @endphp
        <div class="secao-hist">{{ $item['secao'] }}</div>
    @endif
    <div class="linha" data-item>{{ $item['texto'] }}</div>
@endforeach
<p class="nota">Este PDF traz os mesmos {{ count($itens) }} itens do arquivo JSON baixado no mesmo portal. Os arquivos de exames, receitas e laudos ficam dentro do JSON.</p>
@endsection
