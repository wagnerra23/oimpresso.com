// Medidor de usabilidade por tarefa (e2e/usabilidade-tarefas/medidor.ts): o 409 com que o Inertia manda
// abrir outra tela não é erro de console; o 409 de recusa é. Página falsa = emissor com a forma do Playwright.

import type { Page } from '@playwright/test';
import { describe, expect, it } from 'vitest';
import { Medidor } from '../../e2e/usabilidade-tarefas/medidor';

const COMPRAS = 'http://127.0.0.1:8000/purchases';
const TEXTO_409 = 'Failed to load resource: the server responded with a status of 409 (Conflict)';

function abrir() {
  const ouvintes: Record<string, (x: unknown) => void> = {};
  const page = { on: (ev: string, fn: (x: unknown) => void) => (ouvintes[ev] = fn), viewportSize: () => null };
  return {
    medidor: new Medidor(page as unknown as Page, 'T13', 'Lançar a compra'),
    erro: (url: string, text = TEXTO_409) =>
      ouvintes.console({ type: () => 'error', text: () => text, location: () => ({ url }) }),
    resposta: (url: string, headers: Record<string, string> = {}, status = 409) =>
      ouvintes.response({ status: () => status, headers: () => headers, url: () => url }),
  };
}
const TROCA = { 'x-inertia-location': '/compras' };

describe('Medidor de usabilidade: 409 no console', () => {
  it('a troca de tela do Inertia não conta como erro, em qualquer ordem', () => {
    const a = abrir();
    a.resposta(COMPRAS, TROCA);
    a.erro(COMPRAS);
    expect(a.medidor.relatorio()).toMatchObject({ erros_console: 0, erros_console_amostra: [] });

    const b = abrir();
    b.erro(COMPRAS);
    b.resposta(COMPRAS, TROCA);
    expect(b.medidor.relatorio()).toMatchObject({ erros_console: 0 });
  });

  it('o 409 de recusa conta, inclusive na mesma URL de uma troca de tela', () => {
    const a = abrir();
    a.resposta(COMPRAS);
    a.erro(COMPRAS);
    expect(a.medidor.relatorio()).toMatchObject({ erros_console: 1, erros_console_amostra: [`${TEXTO_409} — ${COMPRAS}`] });

    a.resposta(COMPRAS, TROCA);
    a.erro(COMPRAS);
    expect(a.medidor.relatorio()).toMatchObject({ erros_console: 1 });
  });

  it('a troca de tela não abate 409 de outra URL nem outro tipo de erro', () => {
    const a = abrir();
    a.resposta(COMPRAS, TROCA);
    a.erro('http://127.0.0.1:8000/sells');
    a.erro(COMPRAS, 'Failed to load resource: the server responded with a status of 500 (Internal Server Error)');
    expect(a.medidor.relatorio()).toMatchObject({ erros_console: 2 });
  });
});
