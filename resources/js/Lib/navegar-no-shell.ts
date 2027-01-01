// Navegação do shell (menu, trilha do topo, atalhos): troca só a página filha.
// Casos: resources/js/Layouts/AppShellV2.casos.md (UC-SHELL-10 a UC-SHELL-12 e UC-SHELL-40).
//
// O servidor é quem sabe se a rota responde React ou Blade: o mesmo controller devolve uma ou outra
// conforme chave por empresa ou `?classico=1`, então uma lista de rotas aqui mentiria. Tentamos a
// visita Inertia; resposta que não é Inertia abre com carga completa, como o `<a href>` sempre fez,
// e o endereço fica anotado na aba para o próximo clique ir direto.
import type * as React from 'react';
import type { VisitOptions } from '@inertiajs/core';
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

/**
 * Abrir estas telas já grava alguma coisa: `/ia` cria a conversa da pessoa e pede o resumo do dia à IA; o Atendimento marca
 * presença e zera as não lidas da conversa. O mouse passando por cima não pode fazer isso, só o clique.
 */
const GRAVA_AO_ABRIR = /^\/(ia|atendimento)(\/|$)/;

/** O mouse precisa parar no item: atravessar o menu não pede nada. */
const ESPERA_DO_MOUSE_MS = 120;
/** Quanto vale a tela pedida antes do clique. Curto, para o número da lista não ficar velho. */
const VALE_POR_MS = 5000;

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

function anotar(url: URL): void {
  const lista = anotados();
  if (!lista.includes(endereco(url))) gravar([...lista, endereco(url)]);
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
  if (semVolta.has(url.href)) {
    window.location.assign(url.href);
    return;
  }
  router.visit(url.href, opcoesDaVisita(url, null));
}

type Adiantada = { href: string; clicada: boolean; cancelar: () => void };

/** Uma por vez: o servidor atende o clique de verdade antes de palpite. */
let adiantando: Adiantada | null = null;
/** Item em que o mouse está parado agora. */
let sobOMouse: string | null = null;
let relogio: ReturnType<typeof setTimeout> | undefined;
/** Muda quando algo é gravado: tela pedida antes disso não serve mais. */
let gravacoes = 0;
let ouvindo = false;
/** Adiantada que foi cancelada: o Inertia segue esperando por ela, então o próximo clique abre com carga completa. */
const semVolta = new Set<string>();

/**
 * As mesmas opções no adiantamento e no clique. O Inertia só entrega a tela adiantada quando o texto das funções é igual
 * nas duas chamadas; por isso nascem todas aqui, e o que muda entre elas vai em `adiantada`.
 */
function opcoesDaVisita(url: URL, adiantada: Adiantada | null): VisitOptions {
  const cargaCompleta = (): false => {
    window.location.assign(url.href);
    return false;
  };
  return {
    onHttpException: (resposta) => {
      // 503 = janela de deploy: o app.tsx avisa e mantém a tela com o que foi digitado.
      if (resposta.status === 503 || resposta.headers?.['x-inertia']) return undefined;
      // Só anota o que respondeu bem: erro passageiro não condena a rota à carga completa.
      if (resposta.status < 400) anotar(url);
      return cargaCompleta();
    },
    // Inclui redirecionamento para outro domínio, que o XHR não segue e o navegador sim.
    // A rede caiu com o mouse em cima e sem clique: a pessoa fica onde está.
    onNetworkError: () => (adiantada && !adiantada.clicada ? undefined : cargaCompleta()),
    // Quem rola é o `.main-body`, não a janela: sem isto a tela nova abriria no meio.
    onSuccess: () => document.querySelector('.cockpit .main-body')?.scrollTo?.(0, 0),
  };
}

/** Pedido de adiantamento (no `finish` o Inertia já apagou o `prefetch`: sobra a visita paralela, sem barra e inteira). */
export function ehAdiantamento(visita: { prefetch?: boolean; async?: boolean; showProgress?: boolean; only?: string[] } | undefined): boolean {
  return visita?.prefetch === true || (visita?.async === true && visita.showProgress === false && (visita.only ?? []).length === 0);
}

function ouvirVisitas(): void {
  if (ouvindo) return;
  ouvindo = true;
  router.on('before', (evento) => {
    const visita = evento.detail.visit;
    if (ehAdiantamento(visita)) return;
    if (String(visita.method).toLowerCase() !== 'get') {
      gravacoes += 1;
      router.flushAll();
    }
    // Depois de todos os ouvintes: quem tem coisa sem salvar pode ter segurado a saída.
    queueMicrotask(() => {
      if (!adiantando || evento.defaultPrevented || visita.async) return;
      if (visita.url.href === adiantando.href) {
        adiantando.clicada = true;
      } else if (adiantando.clicada) {
        // Clicou num item e, antes de abrir, foi para outro lugar: a primeira tela não pode chegar depois por cima.
        semVolta.add(adiantando.href);
        adiantando.cancelar();
      }
    });
  });
}

/** Pede a tela antes do clique. Quem não puder ser adiantada fica como sempre foi. */
function adiantar(href: string): void {
  const url = destinoNoShell(href);
  if (!url || adiantando || semVolta.has(url.href) || GRAVA_AO_ABRIR.test(url.pathname) || endereco(url) === window.location.pathname + window.location.search) return;
  if ((navigator as { connection?: { saveData?: boolean } }).connection?.saveData) return;
  ouvirVisitas();
  const esta: Adiantada = { href: url.href, clicada: false, cancelar: () => undefined };
  const antes = gravacoes;
  adiantando = esta;
  router.prefetch(url.href, {
    ...opcoesDaVisita(url, esta),
    onCancelToken: (t: { cancel: () => void }) => { esta.cancelar = () => t.cancel(); },
    onPrefetched: (resposta: unknown) => {
      const { status = 200, headers = {} } = (resposta ?? {}) as { status?: number; headers?: Record<string, string> };
      if (status < 400 && !headers['x-inertia']) anotar(url);
      // Erro não se guarda, nem tela de antes de uma gravação. O Inertia guarda logo depois deste aviso.
      if (status >= 400 || antes !== gravacoes) setTimeout(() => router.flushAll(), 0);
    },
    onFinish: () => {
      if (adiantando === esta) adiantando = null;
      if (sobOMouse && sobOMouse !== href) adiantar(sobOMouse);
    },
  }, { cacheFor: VALE_POR_MS });
}

/** `onPointerOver` do contêiner: o mouse parou num item, a tela dele começa a vir. Toque não adianta nada: já é o clique. */
export function aoPassarNoShell(e: React.PointerEvent<HTMLElement>): void {
  if (e.pointerType !== 'mouse') return;
  const href = linkDoContainer(e);
  if (href === sobOMouse) return;
  clearTimeout(relogio);
  sobOMouse = href;
  if (href) relogio = setTimeout(() => adiantar(href), ESPERA_DO_MOUSE_MS);
}

/** `onPointerLeave` do contêiner. */
export function aoSairDoShell(): void {
  clearTimeout(relogio);
  sobOMouse = null;
}

/** Endereço do link em que a pessoa deu um clique simples; nulo quando o clique é do navegador. */
export function linkDoClique(e: React.MouseEvent<HTMLElement>): string | null {
  if (e.defaultPrevented || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return null;
  return linkDoContainer(e);
}

function linkDoContainer(e: React.MouseEvent<HTMLElement>): string | null {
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
