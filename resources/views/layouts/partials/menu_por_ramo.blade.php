{{-- Menu por ramo na tela antiga (ADR 0511): só com a chave da empresa ligada, e o menu anterior fica a um clique.
     Sem JavaScript, ou se o arquivo dele não carregar, a classe sai do <html> e o menu de sempre volta sozinho. --}}
<script>
    (function (raiz) {
        var anterior = false;
        try { anterior = localStorage.getItem('oimpresso.menu') === 'anterior'; } catch (e) {}
        if (anterior) return;
        raiz.classList.add('menu-por-ramo');
        window.addEventListener('load', function () {
            if (!document.getElementById('menu-por-ramo').shadowRoot) raiz.classList.remove('menu-por-ramo');
        });
    })(document.documentElement);
</script>
<style>
    #menu-por-ramo { display: none; }
    .menu-por-ramo #menu-por-ramo { display: block; position: relative; z-index: 1030; flex: none; width: 260px; height: 100vh; }
    .menu-por-ramo .side-bar, .menu-por-ramo .small-view-button, .menu-por-ramo .side-bar-collapse, .menu-por-ramo .menu-por-ramo-voltar { display: none !important; }
    /* O cabeçalho antigo vira uma faixa fina e clara: o que o menu novo já tem (PDV, reparo, pessoa, data) sai dela, e
       ficam o atalho de criar, a calculadora, o lucro do dia, os avisos e a volta de quem entrou como outra pessoa. */
    .menu-por-ramo .cabecalho-antigo { height: auto !important; min-height: 0 !important; background: #fff !important; border-bottom: 1px solid #e7e5e0; }
    .menu-por-ramo .cabecalho-antigo > div { padding: 6px 24px !important; }
    .menu-por-ramo .titulo-na-faixa { flex: 1 1 auto; min-width: 0; margin: 0 !important; padding: 0 !important; overflow: hidden; color: #1c1917; font: 600 22px/1.375 'IBM Plex Sans', ui-sans-serif, system-ui, sans-serif !important; letter-spacing: -.015em; white-space: nowrap; text-overflow: ellipsis; }
    .menu-por-ramo .titulo-na-faixa small { font: 400 13px/1.4 'IBM Plex Sans', ui-sans-serif, system-ui, sans-serif !important; letter-spacing: 0; color: #57534e; }
    .menu-por-ramo .titulo-na-faixa .aba-do-titulo { color: #57534e; }
    .menu-por-ramo .secao-sem-titulo { display: none; }
    @media screen { .menu-por-ramo .content-header > .visible-print-block { display: none !important; } }
    @media print { .menu-por-ramo .secao-sem-titulo { display: block; } }
    .menu-por-ramo .cabecalho-antigo > div > div { align-items: center; justify-content: flex-end; min-height: 36px; }
    .menu-por-ramo .cabecalho-antigo .sai-no-menu-novo, .menu-por-ramo .cabecalho-antigo a[href*="sub_type=repair"] { display: none !important; }
    .menu-por-ramo .cabecalho-antigo button:not(.btn), .menu-por-ramo .cabecalho-antigo summary, .menu-por-ramo .cabecalho-antigo .load_notifications { background: transparent !important; color: #57534e !important; box-shadow: none !important; }
    .menu-por-ramo .cabecalho-antigo button:not(.btn):hover, .menu-por-ramo .cabecalho-antigo summary:hover, .menu-por-ramo .cabecalho-antigo .load_notifications:hover { background: #f5f4f1 !important; color: #1c1917 !important; }
    .menu-por-ramo .cabecalho-antigo .fa-info-circle { margin: 0 auto 0 0 !important; color: #57534e !important; }
    @media (max-width: 768px) {
        .menu-por-ramo #menu-por-ramo { width: 0; }
        .menu-por-ramo .cabecalho-antigo > div { padding: 6px 16px !important; }
        .menu-por-ramo .cabecalho-antigo > div > div { flex-wrap: nowrap; gap: 8px; }
        .menu-por-ramo .cabecalho-antigo > div > div > div { flex: none; flex-wrap: nowrap; }
        .menu-por-ramo .titulo-na-faixa { font-size: 18px !important; }
        .menu-por-ramo .titulo-na-faixa .sai-no-celular { display: none; }
        .menu-por-ramo .titulo-na-faixa .sai-no-celular + .aba-do-titulo { color: #1c1917; }
    }
    @media print { .menu-por-ramo #menu-por-ramo, #menu-por-ramo-barra { display: none; } }
</style>
@php
    $doShell = app(\App\Http\Middleware\HandleInertiaRequests::class);
    $dadosDoMenu = ['menu' => $menuPorRamo, 'casa' => $doShell->cockpitShellProps(request(), auth()->user(), session('user.business_id')), 'numeros' => $doShell->numerosDoMenu(request(), (int) session('user.business_id'))];
@endphp
<script type="application/json" id="menu-por-ramo-dados">@json($dadosDoMenu, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE)</script>
<div id="menu-por-ramo" class="no-print"></div>
{{ $arquivoDoMenu }}
