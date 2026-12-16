// Foco dos diálogos da tela de gateways (drawer, assistente, confirmação, atalhos).
//
// Ao abrir: guarda quem tinha o foco e põe o foco no primeiro controle do diálogo.
// Enquanto aberto: Tab e Shift+Tab circulam dentro do diálogo, sem vazar para a lista atrás.
// Ao fechar: devolve o foco a quem o tinha (o botão que abriu), quando ele ainda existe.
//
// O ouvinte fica no próprio diálogo, não no document: com dois diálogos abertos (confirmação por cima
// do drawer) só o de cima recebe o Tab. Conteúdo em portal (Select, menu) fica fora do diálogo e
// segue com o foco próprio do Radix.

import { useEffect, type RefObject } from 'react';

const FOCAVEIS = [
  'a[href]', 'button:not([disabled])', 'input:not([disabled]):not([type="hidden"])',
  'select:not([disabled])', 'textarea:not([disabled])', '[tabindex]:not([tabindex="-1"])',
].join(',');

const focaveis = (raiz: HTMLElement) =>
  Array.from(raiz.querySelectorAll<HTMLElement>(FOCAVEIS)).filter(el => el.getAttribute('aria-hidden') !== 'true');

export function useFocoNoDialogo(ref: RefObject<HTMLElement | null>) {
  useEffect(() => {
    const raiz = ref.current;
    if (!raiz) return;
    const anterior = document.activeElement instanceof HTMLElement ? document.activeElement : null;

    (focaveis(raiz)[0] ?? raiz).focus();

    const onKey = (e: KeyboardEvent) => {
      if (e.key !== 'Tab') return;
      const lista = focaveis(raiz);
      const primeiro = lista[0];
      const ultimo = lista[lista.length - 1];
      if (!primeiro || !ultimo) { e.preventDefault(); return; }
      if (e.shiftKey && document.activeElement === primeiro) { e.preventDefault(); ultimo.focus(); }
      else if (!e.shiftKey && document.activeElement === ultimo) { e.preventDefault(); primeiro.focus(); }
    };
    raiz.addEventListener('keydown', onKey);

    return () => {
      raiz.removeEventListener('keydown', onKey);
      if (anterior && anterior.isConnected) anterior.focus();
    };
  }, [ref]);
}
