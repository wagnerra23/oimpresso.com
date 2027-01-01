// FONTES SELF-HOSTED (ITEM 7 · 3c) — @font-face local, servido pelo nosso domínio.
// Substitui o <link> do Google Fonts que estava em layouts/inertia.blade.php:30-32.
// Os pesos abaixo são EXATAMENTE os que a URL do CDN pedia (sans 400;500;600;700 +
// mono 400;500) — nem um a mais, pra não inflar o bundle.
//
// POR QUE self-host: o gate visual injetava `* { font-family: Arial !important }` pra
// ter fonte determinística, e isso o cegava pra regressão de font-family (318
// declarações em resources/css, 0 com !important → o universal author-!important vence
// todas). Com @font-face local + `document.fonts.ready`, a fonte real carrega
// determinística no runner e o force sai (VisregThreshold + suítes de baseline).
// Instalar a fonte no ubuntu-24.04 NÃO resolveria: o @font-face do CDN vence o SO.
//
// Importado aqui (pipeline JS do Vite) e não via `@import` no CSS: o comentário do
// inertia.blade.php registra que `@import` dentro de CSS bundleado era descartado no
// build de produção. O import JS é o caminho recomendado pelo @fontsource e emite os
// .woff2 com hash pelo manifest do `build-inertia`.
import '@fontsource/ibm-plex-sans/400.css';
import '@fontsource/ibm-plex-sans/500.css';
import '@fontsource/ibm-plex-sans/600.css';
import '@fontsource/ibm-plex-sans/700.css';
import '@fontsource/ibm-plex-mono/400.css';
import '@fontsource/ibm-plex-mono/500.css';

// inertia.css NÃO é importado aqui: ele já é entrada própria do Vite
// (vite.inertia.config.mjs `input`) e sai no <head> pelo @vite de
// layouts/inertia.blade.php. Importar também por aqui fazia o CSS entrar duas
// vezes: o build de 2026-11 o listava como dependência de 721 Pages, e o preload
// do Vite injetava um 2º <link> com href relativo (/build-inertia/…), que não casa
// com o href absoluto do Blade. Medido em produção (2026-11-04, /vendas/caixa e
// /sells, tema escuro): desligar a 2ª cópia muda 0 estilos computados; a cascata
// é decidida pela 1ª, que fica.

import { createInertiaApp, router } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot, hydrateRoot } from 'react-dom/client';
import { Toaster, toast } from 'sonner';
import { StrictMode } from 'react';
import { configureEcho } from '@laravel/echo-react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { ReactQueryDevtools } from '@tanstack/react-query-devtools';
import { showFlashToast, type PaginaComFlash } from '@/Lib/flashToast';
import { motivoDaRecusa } from '@/Lib/recusaDoServidor';
import { conferirOAcesso, limparCopias, nomeDaCopia, veioDoServidor } from '@/Lib/telaSemInternet';

configureEcho({
    broadcaster: 'reverb',
});

const appName = import.meta.env.VITE_APP_NAME || 'OI Impresso';

// ── Flash global → toast: padrão ÚNICO de alerta pra TODO o sistema ───────────
// Lê o flash compartilhado pelo HandleInertiaRequests (status.success/error/info,
// incluindo o status.msg do store UltimatePOS). Roda a cada visita Inertia bem
// sucedida, em QUALQUER página, independente de layout. Substitui handlers de
// flash espalhados por página. Catalogado 2026-06-04: vendas bloqueadas
// (PurchaseSellMismatch/estoque) falhavam em SILÊNCIO porque a msg do backend não
// chegava em toast nenhum. Agora todo controller que faz ->with('status', [...])
// ou ->with('error'/'success', ...) avisa o usuário automaticamente.
if (typeof window !== 'undefined') {
  router.on('success', (event) => showFlashToast(event.detail.page));
}

// TanStack Query (Onda 4, ADR 0211 — R7 raiz). Factory em vez de singleton
// module-level: o `setup` do Inertia client roda 1× por carga de página (o
// QueryClient persiste através das navegações Inertia — cache compartilhado é
// desejado). MAS app.tsx também é importado no caminho SSR; criar dentro do
// `setup` garante que cada request SSR tenha sua própria instância e não vaze
// cache entre requests/tenants (Tier 0 ADR 0093). Ver também ssr.tsx.
//   - staleTime 60s: Larissa raramente recarrega no PDV → menos refetch
//   - gcTime 5min: mantém cache após unmount durante a sessão
//   - retry 1: endpoints UPOS falham geralmente de forma definitiva (401/422)
function makeQueryClient(): QueryClient {
    return new QueryClient({
        defaultOptions: {
            queries: {
                staleTime: 60_000,
                gcTime: 5 * 60_000,
                retry: 1,
            },
        },
    });
}

// ── Descoberta de páginas: núcleo + módulos ───────────────────────────────────
// Onde as Pages vivem é CONVENÇÃO NOSSA, não imposição do Inertia (`.claude/rules/pages.md`,
// errata de 2026-08-12). Aproveitamos isso: um módulo pode hospedar as próprias telas em
// `Modules/<X>/Resources/js/Pages/**`, ficando dono do seu código de ponta a ponta.
//
// O namespace NÃO muda com o local do arquivo. A chave do glob de módulo é normalizada para
// o mesmo `./Pages/<Namespace>/...` do núcleo, então `Inertia::render('Settings/PaymentGateways/Index')`
// resolve igual esteja a tela no núcleo ou dentro do módulo — NENHUM call-site muda. (Sem número:
// a afirmação não depende da contagem, e a que estava aqui — "232" — não era reproduzível por
// comando nenhum. Se quiser o número do dia: `git grep -c "Inertia::render" --
// 'Modules/*/Http/Controllers/**' 'app/Http/Controllers/**'`.)
//
// ⚠️ Este bloco é ESPELHADO em `ssr.tsx` e os dois são sincronizados À MÃO. Mexeu num, mexa no
// outro — `CoworkBundleIntegralTest` (UC-2/UC-4) crava as duas pontas, e o `.jsx` segue fora de
// propósito (é o que mantém `Pages/Financeiro/_cowork-bundle/` inerte).
const paginasDoNucleo = import.meta.glob('./Pages/**/*.tsx');
const paginasDeModulos = import.meta.glob('../../Modules/*/Resources/js/Pages/**/*.tsx');

/** Normaliza a chave do módulo para o namespace do núcleo (o local do arquivo não vaza pro nome). */
function montarPaginas(): Record<string, () => Promise<unknown>> {
  const mapa: Record<string, () => Promise<unknown>> = { ...paginasDoNucleo };
  for (const [caminho, carregar] of Object.entries(paginasDeModulos)) {
    // `[Rr]esources` de propósito: a convenção nWidart deste repo é `Resources/` MAIÚSCULO
    // (`git ls-tree -r origin/main | grep -cE "^Modules/[^/]+/Resources/"` → 711; a grafia
    // minúscula é rara e some quando o casing é normalizado), e o glob acima é case-SENSITIVE.
    // Aceitar as duas grafias aqui evita que uma
    // pasta criada com o casing errado produza mapa vazio em silêncio — o gate `pages-colisao`
    // é quem acusa a divergência de casing, com mensagem, em vez de a tela sumir sem aviso.
    const m = caminho.match(/^\.\.\/\.\.\/Modules\/[^/]+\/[Rr]esources\/js\/(Pages\/.+)$/);
    if (!m) continue;
    const chave = `./${m[1]}`;
    // Colisão é SILENCIOSA por construção: sem este aviso, um módulo sobrescreve a tela de
    // outro e ela some sem erro nenhum. O gate `pages-colisao` barra isso no CI; aqui fica o
    // sinal em runtime pra quem estiver em dev.
    if (mapa[chave] && import.meta.env.DEV) {
      console.error(`[inertia] COLISÃO de página: "${chave}" declarada em mais de um lugar (${caminho})`);
    }
    mapa[chave] = carregar;
  }
  return mapa;
}
const paginas = montarPaginas();

// Marca da pele (US-ASSOC-017): vem do share do servidor; muda o nome no título da aba.
let marcaApp = 'oimpresso';

createInertiaApp({
  title: (title) => {
    const nome = marcaApp === 'vivafibro' ? 'VivaFibro' : appName;
    return title ? `${title} · ${nome}` : nome;
  },
  resolve: (name) => resolvePageComponent(`./Pages/${name}.tsx`, paginas),
  setup({ el, App, props }) {
    marcaApp = (props.initialPage.props as { marca?: string }).marca ?? 'oimpresso';
    const queryClient = makeQueryClient();
    const tree = (
      <StrictMode>
        <QueryClientProvider client={queryClient}>
          <App {...props} />
          <Toaster position="top-right" richColors closeButton />
          {import.meta.env.DEV && (
            <ReactQueryDevtools initialIsOpen={false} />
          )}
        </QueryClientProvider>
      </StrictMode>
    );

    // Uso real das tarefas principais (config/usabilidade.php). Desligado = o
    // chunk do coletor nem é baixado. Falha de carga nunca afeta a tela.
    if (typeof window !== 'undefined') {
      const usab = (props.initialPage.props as {
        usabilidade?: { ligada?: boolean; tarefas?: Record<string, string[]> };
      }).usabilidade;
      if (usab?.ligada && usab.tarefas) {
        const tarefas = usab.tarefas;
        import('./Lib/usabilidade/coletor')
          .then((m) => {
            m.iniciarColetaUsabilidade({
              router: router as unknown as import('./Lib/usabilidade/coletor').RouterLike,
              tarefas,
              telaInicial: props.initialPage.component,
            });
          })
          .catch(() => {});
      }
    }

    if (import.meta.env.SSR) {
      hydrateRoot(el, tree);
      return;
    }

    createRoot(el).render(tree);

    // Flash presente já no primeiro carregamento (redirect full-page) — o
    // router.on('success') só cobre visitas Inertia subsequentes.
    showFlashToast((props as { initialPage?: PaginaComFlash }).initialPage);
  },
  progress: {
    color: '#4f46e5',
    showSpinner: false,
  },
});

// ── Rede de segurança pós-deploy: chunk que sumiu não pode matar a tela ──────
// Cada página é um chunk lazy (o `import.meta.glob('./Pages/**/*.tsx')` acima).
// Quem está com o sistema aberto quando sai um deploy continua com o manifest
// ANTIGO em memória — a próxima navegação pede um arquivo cujo hash mudou. Antes,
// o deploy trocava o diretório de bundles inteiro, então esse arquivo simplesmente
// não existia mais: 404 → "Failed to fetch dynamically imported module" → tela
// morta até o usuário descobrir sozinho que precisa dar F5.
//
// A defesa PRINCIPAL é no servidor: o deploy agora MESCLA os assets em vez de
// trocar o diretório, e só poda chunk morto há +3 dias (ver deploy.yml, passo
// "Publicar bundles"). Isto aqui é a SEGUNDA linha — cobre o chunk podado por
// idade, o cache/CDN que erra, e a aba esquecida aberta por dias.
//
// Regra de ouro: nunca recarregar por cima de dado não salvo. Só navegamos
// sozinhos quando a visita que falhou era um GET — aí o usuário já estava saindo
// da tela, e a carga completa o leva justamente aonde ele queria ir, com o
// manifest novo. Em POST/PUT a mutação já foi processada pelo servidor e um
// reload não repete o request: nesse caso só avisamos e deixamos a decisão com
// ele, pra não descartar um formulário preenchido.
if (typeof window !== 'undefined') {
    const CHAVE_RECARGA = 'oi:recarga-pos-deploy';
    let ultimoDestino: { url: string; ehGet: boolean } | null = null;

    router.on('before', (evento) => {
        const visita = evento.detail.visit;
        if (visita.prefetch) return; // o mouse parou no menu: a pessoa ainda não foi a lugar nenhum
        ultimoDestino = {
            url: String(visita.url),
            ehGet: String(visita.method).toLowerCase() === 'get',
        };
    });

    const recuperar = (motivo: string): void => {
        // Anti-loop: se já tentamos há menos de 20s, o problema não é chunk
        // stale (recarregar de novo só faria o usuário girar em falso).
        try {
            const ultima = Number(window.sessionStorage.getItem(CHAVE_RECARGA) ?? '0');
            if (Date.now() - ultima < 20_000) return;
            window.sessionStorage.setItem(CHAVE_RECARGA, String(Date.now()));
        } catch {
            return; // sessionStorage bloqueado → sem guarda, não arrisca loop
        }

        console.warn(`[deploy] chunk indisponível (${motivo}) — recuperando`);

        if (ultimoDestino?.ehGet) {
            window.location.assign(ultimoDestino.url);
            return;
        }
        toast.error(
            'Uma nova versão do sistema foi publicada. Atualize a página (F5) para continuar.',
            { duration: Infinity },
        );
    };

    // Vite avisa quando o preload de um chunk falha. Sem o preventDefault, ele
    // deixa o erro estourar e recarrega a página por conta própria.
    window.addEventListener('vite:preloadError', (evento) => {
        evento.preventDefault();
        recuperar('vite:preloadError');
    });

    // Import dinâmico que falha chega como promise rejeitada não tratada. A
    // mensagem varia por navegador — Chrome/Firefox falam em "dynamically
    // imported module", Safari em "Importing a module script failed", e o helper
    // de preload do Vite em "Unable to preload". O último normalmente já é pego
    // pelo listener acima; fica aqui também porque cobrir duas vezes é barato e
    // o custo de NÃO cobrir é a tela morta que este bloco existe pra evitar.
    window.addEventListener('unhandledrejection', (evento) => {
        const msg = String((evento.reason as Error | undefined)?.message ?? evento.reason ?? '');
        if (/dynamically imported module|Importing a module script failed|Unable to preload|Loading chunk \S+ failed/i.test(msg)) {
            recuperar('import dinâmico');
        }
    });
}

// ── 503 do deploy: avisar sem tirar o operador da tela ────────────────────
// Durante a janela de manutenção do deploy o servidor responde 503 a tudo. Numa
// visita Inertia isso é uma resposta não-Inertia: sem handler, o comportamento
// padrão tira o operador de onde ele estava — e leva junto o que estava digitado
// em memória. Foi o que fez a ROTA LIVRE (biz=4) anotar código de produto no
// papel: 76 janelas de 503 em 7 dias, mediana de 78s.
//
// Aqui o 503 vira aviso, a tela CONTINUA como está, e uma sonda diz quando voltou.
// O operador só clica "Salvar" de novo — nada precisa ser redigitado. Complementa
// (não substitui) o auto-save de rascunho em localStorage do Sells/Create.
//
// Cast pontual: o nome do evento e o shape do `detail` variam entre versões do
// Inertia. Com o cast, uma versão que não emita `httpException` simplesmente não
// dispara o handler — degrada para o comportamento atual em vez de quebrar o build.
if (typeof window !== 'undefined') {
    const ID_TOAST_503 = 'oi-deploy-503';
    let emManutencao = false;

    const sondarVolta = (tentativa: number): void => {
        // 4s no começo, afrouxando depois; jitter evita que todas as abas
        // voltem no mesmo instante e batam no servidor recém-levantado.
        const espera = (tentativa < 10 ? 4000 : 8000) + Math.floor(Math.random() * 1500);
        window.setTimeout(() => {
            fetch(window.location.href, { method: 'HEAD', cache: 'no-store' })
                .then((resposta) => {
                    if (resposta.status === 503) {
                        sondarVolta(tentativa + 1);
                        return;
                    }
                    emManutencao = false;
                    toast.dismiss(ID_TOAST_503);
                    toast.success('Sistema no ar de novo — pode salvar.', { duration: 8000 });
                })
                .catch(() => sondarVolta(tentativa + 1)); // rede oscilando no deploy é esperado
        }, espera);
    };

    type EventoHttpInertia = {
        detail?: { response?: { status?: number; data?: unknown } };
        preventDefault?: () => void;
    };

    const aoReceber503 = (evento: EventoHttpInertia): void => {
        if (evento?.detail?.response?.status !== 503) return;
        evento.preventDefault?.(); // não navega pra fora nem abre o modal de erro cru
        if (emManutencao) return;  // já avisado nesta janela — não empilha toast
        emManutencao = true;
        toast(
            'Sistema em atualização — costuma levar cerca de 1 minuto. O que você preencheu continua aqui; é só salvar de novo quando voltar.',
            { id: ID_TOAST_503, duration: Infinity },
        );
        sondarVolta(1);
    };

    (router.on as unknown as (nome: string, cb: (e: EventoHttpInertia) => void) => void)(
        'httpException',
        aoReceber503,
    );

    // Recusa com motivo: mostra o motivo e deixa a pessoa onde estava, no lugar da janela de erro do sistema.
    (router.on as unknown as (nome: string, cb: (e: EventoHttpInertia) => void) => void)('httpException', (evento) => {
        const motivo = motivoDaRecusa(evento?.detail?.response);
        if (motivo === null) return;
        evento.preventDefault?.();
        toast.error(motivo);
    });
}

// ── PWA Service Worker registration (US-FIN-036, Onda 30) ─────────────────
// Registra sw-financeiro.js APENAS quando o usuário está em /financeiro/*.
// Lazy load no DOMContentLoaded pra não bloquear hydration. Falha silenciosa
// (PWA é progressivo — desktop/browser velho continua funcionando normal).
if (typeof window !== 'undefined' && 'serviceWorker' in navigator) {
    const registerSw = () => {
        if (!window.location.pathname.startsWith('/financeiro')) return;
        navigator.serviceWorker
            .register('/sw-financeiro.js', { scope: '/financeiro/' })
            .catch(() => {
                // Falha silenciosa — UX não pode quebrar por causa de PWA
            });
    };
    if (document.readyState === 'complete' || document.readyState === 'interactive') {
        registerSw();
    } else {
        window.addEventListener('DOMContentLoaded', registerSw, { once: true });
    }
    // O menu troca de tela sem recarregar: chegar em /financeiro por ele também registra.
    router.on('navigate', registerSw);
}

// UC-VLOJ-821 — a cópia da tela da venda é da pessoa e da empresa: quem entra, sai ou troca de empresa não abre a de outro.
if (typeof window !== 'undefined') {
    router.on('navigate', (event) => {
        const { auth, business } = event.detail.page.props as { auth?: { user?: { id?: number } | null }; business?: { id?: number } | null };
        const nome = auth?.user?.id && business?.id ? nomeDaCopia(business.id, auth.user.id) : null;
        void limparCopias(nome).then(() => (nome ? conferirOAcesso(nome) : undefined));
    });
    router.on('success', veioDoServidor);
    // "Sair" apaga já no clique: se a rede cair antes de a tela de entrada abrir, a cópia não fica.
    document.addEventListener('click', (e) => {
        if ((e.target as Element | null)?.closest?.('a[href$="/logout"], [data-sair]')) void limparCopias(null);
    }, true);
}
