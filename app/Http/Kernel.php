<?php

namespace App\Http;

use Illuminate\Foundation\Http\Kernel as HttpKernel;

class Kernel extends HttpKernel
{
    /**
     * The application's global HTTP middleware stack.
     *
     * These middleware are run during every request to your application.
     *
     * @var array
     */
    protected $middleware = [
        // Fallback PHP-side do redirect /public/X → /X. Roda ANTES de tudo
        // porque o .htaccess raiz não consegue interceptar em LiteSpeed em
        // alguns paths (request com auth passava direto). Ver hostinger.md.
        \App\Http\Middleware\RedirectPublicPath::class,
        \App\Http\Middleware\TrustProxies::class,
        \Illuminate\Http\Middleware\HandleCors::class,
        \App\Http\Middleware\PreventRequestsDuringMaintenance::class,
        \Illuminate\Foundation\Http\Middleware\ValidatePostSize::class,
        \App\Http\Middleware\TrimStrings::class,
        \Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull::class,
        // Resposta da API sem detalhe técnico (no grupo `web` ele olha também a mensagem da sessão).
        \App\Http\Middleware\SemDetalheTecnico::class,
    ];

    /**
     * The application's route middleware groups.
     *
     * @var array
     */
    protected $middlewareGroups = [
        'web' => [
            \App\Http\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            // ADR 0212 Camada 1 (2026-05-28) — injeta business_id/user_id/request_id/
            // route_name em Log::withContext pra toda request. Camada base do
            // "fail loud not silent" — fallbacks WARN/ERROR têm rastreabilidade
            // automática. Posicionado APÓS StartSession (precisa session ativa).
            \App\Http\Middleware\LogContextMiddleware::class,
            \App\Http\Middleware\SemDetalheTecnico::class,
            \App\Http\Middleware\EncerraOutrosAcessos::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \App\Http\Middleware\VerifyCsrfToken::class,
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            // Wagner 2026-05-20 Fase 2 deprecação legacy — captura bookmarks
            // /expenses /account/* e 301 pra telas Financeiro canônicas.
            // Early return rápido em path desconhecido (99% dos requests).
            \App\Http\Middleware\RedirectLegacyFinanceiro::class,
            // Wagner 2026-05-21 Fase 2 deprecação legacy Cliente. Ficou comentado até 2026-10-13;
            // ligado pela thread cliente/04 (D1/D3 [W]) para aposentar o dual-render da lista
            // /contacts → /cliente. Só a lista: o ramo do Show foi retirado do middleware.
            \App\Http\Middleware\RedirectLegacyContacts::class,
            // ADR 0475 (U1-01): empresa num espaço (ex.: associação) não abre Vendas, Fiscal, Estoque
            // nem Produção pelo endereço; /home leva ao início do espaço. Regra em config/espacos.php.
            \App\Http\Middleware\RespeitaEspacoDaEmpresa::class,
            // ADR 0511: com o menu por ramo ligado na empresa, tela antiga ou repetida abre a atual.
            \App\Http\Middleware\TelaAntigaAbreAAtual::class,
            \App\Http\Middleware\RegistraExportacao::class,
            // Documento, limite e salário não saem para a função da qual a empresa os escondeu; sem a regra, nada muda.
            \App\Http\Middleware\EscondeCampos::class,
            \App\Http\Middleware\HandleInertiaRequests::class,
            // PR C1 (ADR 0476 D3 · C1-07): empresa VivaFibro com teste encerrado ou mensalidade
            // vencida grava só o que é clínico; o resto fica em só leitura (403 com aviso). GET nunca é barrado;
            // empresa sem assinatura VivaFibro não é afetada (1 consulta indexada só em escrita).
            \App\Http\Middleware\SomenteLeituraSemAssinatura::class,
            // Módulo fora do plano não abre pelo endereço; só com a regra ligada pela plataforma.
            \App\Http\Middleware\ModuloDoPlano::class,
            // Lançamento de outra loja não abre pelo endereço; só com a regra ligada pela empresa.
            \App\Http\Middleware\LojaPermitida::class,
            // Tela de preço de compra não abre para quem não o vê; só com a regra ligada na empresa.
            \App\Http\Middleware\PrecoDeCompraSoParaQuemVe::class,
            // Tela sensível pede a senha de novo; só com a regra ligada pela empresa.
            \App\Http\Middleware\SenhaDeNovo::class,
            // Depois da resposta: em que dia a pessoa usou cada área e, com a regra ligada, quem abriu cadastro.
            \App\Http\Middleware\RastroDeUso::class,
            // Gate L2 (estados isolados do VRT): le a flag `_visreg_state` (gravada pela
            // rota env-guarded /_visreg-state) e forca dark/loading EM MEMORIA. No-op em
            // producao (isProduction guard interno) e barato no caminho sem flag.
            \App\Http\Middleware\VisregStateMiddleware::class,
            // Sinal "servido" (grade v3 verificação runtime): conta hits por rota
            // em terminate() (pós-response, cache increment — zero DB síncrono).
            // Default OFF (ROUTE_HITS_ENABLED). Zero PII/tenant na chave.
            // Consumido por route-hits:flush/export → anchor-lint/charter-live-signal.
            \App\Http\Middleware\ContadorHitsRota::class,
        ],

        'api' => [
            'throttle:api',
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
        ],
    ];

    /**
     * The application's route middleware.
     *
     * These middleware may be assigned to groups or used individually.
     *
     * @var array
     */
    protected $routeMiddleware = [
        'aviso.mes.entregue' => \App\Http\Middleware\AvisoDeMesEntregue::class,
        'envio.unico' => \App\Http\Middleware\EnvioUnico::class,
        'filtro.simples' => \App\Http\Middleware\FiltroSimples::class,
        'periodo.fechado' => \App\Http\Middleware\PeriodoFechado::class,
        'um.por.vez' => \App\Http\Middleware\UmPorVez::class,
        'auth' => \App\Http\Middleware\Authenticate::class,
        'gestao' => \App\Http\Middleware\FuncaoDaGestaoLigada::class,
        'confere.leitura' => \App\Http\Middleware\ConfereLeitura::class,
        'loja.permitida' => \App\Http\Middleware\LojaPermitida::class,
        'auth.basic' => \Illuminate\Auth\Middleware\AuthenticateWithBasicAuth::class,
        'auth.session' => \App\Http\Middleware\EncerraOutrosAcessos::class,
        'cache.headers' => \Illuminate\Http\Middleware\SetCacheHeaders::class,
        'can' => \Illuminate\Auth\Middleware\Authorize::class,
        'guest' => \App\Http\Middleware\RedirectIfAuthenticated::class,
        'password.confirm' => \Illuminate\Auth\Middleware\RequirePassword::class,
        'signed' => \Illuminate\Routing\Middleware\ValidateSignature::class,
        'throttle' => \Illuminate\Routing\Middleware\ThrottleRequests::class,
        'verified' => \Illuminate\Auth\Middleware\EnsureEmailIsVerified::class,
        'language' => \App\Http\Middleware\Language::class,
        'timezone' => \App\Http\Middleware\Timezone::class,
        'SetSessionData' => \App\Http\Middleware\SetSessionData::class,
        'setData' => \App\Http\Middleware\IsInstalled::class,
        'na_versao' => \App\Http\Middleware\NaVersao::class,
        'authh' => \App\Http\Middleware\IsInstalled::class,
        'EcomApi' => \App\Http\Middleware\EcomApi::class,
        'AdminSidebarMenu' => \App\Http\Middleware\AdminSidebarMenu::class,
        'superadmin' => \App\Http\Middleware\Superadmin::class,
        'CheckUserLogin' => \App\Http\Middleware\CheckUserLogin::class,
        'support.access' => \App\Http\Middleware\EnsureSupportAccess::class,
    ];
}
