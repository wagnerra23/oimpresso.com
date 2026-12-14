// Vai no onKeyDown de cada cartão (o grupo em volta não recebe foco). Setas num grupo de cartões `role="radio"` (padrão WAI-ARIA radio group): a seta move a seleção
// para o cartão vizinho e leva o foco junto; só o cartão marcado entra no Tab (roving tabindex,
// feito por quem renderiza: `tabIndex={on ? 0 : -1}`). Usado no Onboarding e em Configurações ›
// WhatsApp, onde a escolha é um cartão com título, descrição e selo — o RadioGroup do DS só tem a
// bolinha. Cartão desabilitado é pulado.
import type { KeyboardEvent } from 'react';

const PROXIMO: Record<string, number> = { ArrowDown: 1, ArrowRight: 1, ArrowUp: -1, ArrowLeft: -1 };

export function teclasRadio(e: KeyboardEvent<HTMLElement>) {
  const passo = PROXIMO[e.key] ?? (e.key === 'Home' ? 'inicio' : e.key === 'End' ? 'fim' : null);
  if (passo === null || passo === undefined) return;
  const grupo = e.currentTarget.closest('[role="radiogroup"]') ?? e.currentTarget;
  const cartoes = Array.from(grupo.querySelectorAll<HTMLButtonElement>('[role="radio"]:not([disabled])'));
  if (cartoes.length === 0) return;
  e.preventDefault();
  const atual = cartoes.findIndex((c) => c === document.activeElement || c.getAttribute('aria-checked') === 'true');
  const alvo = passo === 'inicio' ? 0 : passo === 'fim' ? cartoes.length - 1 : (Math.max(0, atual) + passo + cartoes.length) % cartoes.length;
  const destino = cartoes[alvo];
  if (!destino) return;
  destino.focus();
  destino.click();
}
