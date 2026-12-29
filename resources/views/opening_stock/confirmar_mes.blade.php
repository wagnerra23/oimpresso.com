@extends('layouts.app')
@section('title', __('lang_v1.add_opening_stock'))

@section('content')
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('lang_v1.add_opening_stock')</h1>
</section>
<section class="content">
    <p role="alert">{{ $msg }}</p>
    <form method="post" action="{{ $url }}" onsubmit="this.querySelector('[type=submit]').disabled = true">
        @csrf
        @foreach ($campos as $nome => $valor)
            <input type="hidden" name="{{ $nome }}" value="{{ $valor }}">
        @endforeach
        <input type="hidden" name="{{ \App\Http\Middleware\AvisoDeMesEntregue::SIM }}" value="1">
        <button type="button" class="btn btn-default" onclick="history.back()">Mudar a data</button>
        <button type="submit" class="btn btn-primary">Lançar assim mesmo</button>
    </form>
</section>
@stop
