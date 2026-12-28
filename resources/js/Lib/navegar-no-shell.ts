// Navegação do shell (menu, trilha do topo, atalhos): troca só a página filha.
// Casos: resources/js/Layouts/AppShellV2.casos.md (UC-SHELL-10 a UC-SHELL-12).
//
// O servidor é quem sabe se a rota responde React ou Blade: o mesmo controller devolve uma ou outra
// conforme chave por empresa ou `?classico=1`, então uma lista de rotas aqui mentiria. Tentamos a
// visita Inertia; resposta que não é Inertia abre com carga completa, como o `<a href>` sempre fez,
// e o endereço fica anotado na aba para o próximo clique ir direto.
import type * as React from 'react';
import { router } from '@inertiajs/react';

const CHAVE = 'oimpresso.shell.carga-completa';

/** Rotas que trocam a sessão: a página inteira precisa nascer de novo. */
const TROCA_SESSAO = /^\/(logout|sign-in-as-user)(\/|$)/;

/**
 * Telas cujo CSS próprio tem classe sem escopo (`.os-btn` do cowork-os-bundle, cópia integral do
 * protótipo). Sem recarregar, o estilo ficaria na página e mudaria os botões da tela seguinte:
 * ao SAIR delas a carga é completa.
 */
const CSS_SEM_ESCOPO = /^\/producao\/ordens(\/|$)/;

const endereco = (url: URL): string => url.pathname + url.search;

function anotados(): string[] {
  try {
    const lido: unknown = JSON.parse(window.sessionStorage.getItem(CHAVE) ?? '[]');
    return Array.isArray(lido) ? lido.filter((x): x is string => typeof x === 'string') : [];
  } catch {
    return [];
  }
}

function gravar(lista: string[]): void {
  try {
    window.sessionStorage.setItem(CHAVE, JSON.stringify(lista));
  } catch {
    /* sem storage: só perde o atalho, a navegação segue certa */
  }
}

/** A tela abriu pelo React: se estava anotada como carga completa (migrou, chave ligou), desanota. */
export function telaAbriuNoShell(url: string): void {
  const lista = anotados();
  const chave = endereco(new URL(url, window.location.origin));
  if (lista.includes(chave)) gravar(lista.filter((x) => x !== chave));
}

/** Destino que o shell pode tentar abrir sem recarregar; `null` = deixar com o navegador. */
function destinoNoShell(href: string): URL | null {
  if (!href || href.startsWith('#') || CSS_SEM_ESCOPO.test(window.location.pathname)) return null;
  let url: URL;
  try {
    url = new URL(href, window.location.origin);
  } catch {
    return null;
  }
  // `#aba` fica com o navegador: a tela lê o hash ao abrir.
  if (url.origin !== window.location.origin || url.hash || TROCA_SESSAO.test(url.pathname)) return null;
  return anotados().includes(endereco(url)) ? null : url;
}

export function navegarNoShell(href: string): void {
  const url = destinoNoShell(href);
  if (!url) {
    window.location.assign(href);
    return;
  }
  const cargaCompleta = (): false => {
    window.location.assign(url.href);
    return false;
  };
  router.visit(url.href, {
    onHttpException: (resposta) => {
      // 503 = janela de deploy: o app.tsx avisa e mantém a tela com o que foi digitado.
      if (resposta.status === 503 || resposta.headers?.['x-inertia']) return undefined;
      // Só anota o que respondeu bem: erro passageiro não condena a rota à carga completa.
      if (resposta.status < 400) gravar([...anotados(), endereco(url)]);
      return cargaCompleta();
    },
    // Inclui redirecionamento para outro domínio, que o XHR não segue e o navegador sim.
    onNetworkError: cargaCompleta,
    // Quem rola é o `.main-body`, não a janela: sem isto a tela nova abriria no meio.
    onSuccess: () => document.querySelector('.cockpit .main-body')?.scrollTo?.(0, 0),
  });
}

/** Endereço do link em que a pessoa deu um clique simples; nulo quando o clique é do navegador. */
export function linkDoClique(e: React.MouseEvent<HTMLElement>): string | null {
  if (e.defaultPrevented || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return null;
  const link = (e.target as Element | null)?.closest?.('a[href]');
  if (!link || !e.currentTarget.contains(link)) return null;
  if (link.hasAttribute('download') || (link.getAttribute('target') ?? '_self') !== '_self') return null;
  return link.getAttribute('href');
}

/**
 * `onClick` do contêiner (menu lateral, barra de cima): um lugar só para todos os links dentro dele.
 * Ctrl/Cmd/Shift/Alt, botão do meio, `target`, `download` e clique já tratado seguem com o navegador.
 */
export function aoClicarNoShell(e: React.MouseEvent<HTMLElement>): void {
  const href = linkDoClique(e);
  if (!href || !destinoNoShell(href)) return;
  e.preventDefault();
  navegarNoShell(href);
}
