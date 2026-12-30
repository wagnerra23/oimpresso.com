{{-- O sistema inteiro como app instalável (janela própria + ícone). Regra de onde aparece e por que
     não há service worker: App\Support\Shell\AppInstalavel. --}}
@if (\App\Support\Shell\AppInstalavel::ofereceEm(request()->getPathInfo(), request()->getHost()))
    <link rel="manifest" href="{{ \App\Support\Shell\AppInstalavel::MANIFESTO }}" />
    <link rel="apple-touch-icon" href="{{ \App\Support\Shell\AppInstalavel::ICONE_APPLE }}" />
@endif
