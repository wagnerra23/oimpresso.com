/**
 * Gaveta da NF-e: selo de status e linha do motivo na forma do `FxNotaDrawer` do protótipo
 * (`prototipo-ui/cowork/Wagner/fiscal-page.jsx`). Divergências medidas em produção em 2026-12-15.
 *
 * @covers-us UC-FNFE-03
 *
 * - O selo é um texto só, situação primeiro e código depois ("… · cstat 100"). O texto é o oficial
 *   da SEFAZ (UC-FNFE-03), não o apelido do protótipo.
 * - A caixa vermelha do motivo só aparece em nota recusada. Na autorizada o `motivo` é o
 *   "Autorizado o uso da NF-e" da SEFAZ, e saía em vermelho como se fosse erro.
 */
import { describe, expect, it, vi } from 'vitest';
import { render } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
  // O FxShell lê o menu (`shell.menu`) para decidir a aba do DAS; sem menu, ela não aparece.
  usePage: () => ({ props: {} }),
  Link: ({ children }: { children: React.ReactNode }) => <a href="#">{children}</a>,
  router: { visit: vi.fn(), get: vi.fn(), post: vi.fn() },
}));

import NotaDrawer from '@/Pages/Fiscal/_components/NotaDrawer';

const base = {
  id: 42, num: 7, serie: 1, modelo: 55, key: null, status: 'autorizada', cstat: 100,
  motivo: 'Autorizado o uso da NF-e', value: 100,
  emittedAtIso: new Date(Date.now() - 36e5).toISOString(), when: null, transactionId: 9,
  dest: 'CLIENTE', cnpj: null, cpf: null, uf: 'SC', items: 1, cancelavel: true,
};

const codes = {
  100: { tone: 'ok', label: 'Autorizado o uso da NF-e', hint: '' },
  778: { tone: 'bad', label: 'Informado NCM inexistente', hint: '' },
};

const abrir = (over: Partial<typeof base>) =>
  render(<NotaDrawer nota={{ ...base, ...over }} sefazCodes={codes as never} onClose={() => {}} />);

const selo = () => document.querySelector('.fx-drawer-status-row .fx-sefaz')?.textContent;
const caixaMotivo = () => document.querySelector('.fx-drawer-rej');

describe('UC-FNFE-03 · gaveta da NF-e na forma do protótipo', () => {
  it('selo: texto oficial primeiro, código depois', () => {
    abrir({});
    expect(selo()).toBe('Autorizado o uso da NF-e · cstat 100');
  });

  it('nota autorizada com motivo não mostra a caixa vermelha', () => {
    abrir({});
    expect(caixaMotivo()).toBeNull();
  });

  it('nota rejeitada mostra o motivo na caixa vermelha', () => {
    abrir({ status: 'rejeitada', cstat: 778, motivo: 'Rejeicao: Informado NCM inexistente [nItem:1]' });
    expect(caixaMotivo()?.textContent).toBe('↳ Rejeicao: Informado NCM inexistente [nItem:1]');
    expect(selo()).toBe('Informado NCM inexistente · cstat 778');
  });
});
