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
    @media (max-width: 768px) { .menu-por-ramo #menu-por-ramo { width: 0; } }
    @media print { .menu-por-ramo #menu-por-ramo, #menu-por-ramo-barra { display: none; } }
</style>
<script type="application/json" id="menu-por-ramo-dados">@json(['menu' => $menuPorRamo, 'empresa' => (string) session('business.name')], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE)</script>
<div id="menu-por-ramo" class="no-print"></div>
@vite(['resources/js/menu-na-tela-antiga.tsx'], 'build-inertia')
