/**
 * O prazo de cancelar que a tela mostra é o do estado e do modelo, mandado pelo servidor. Antes a gaveta e a
 * lista prometiam 7 dias em toda NF-e e 24 horas em toda NFC-e, e a SEFAZ recusava.
 *
 * @covers-us UC-FNFE-02
 */
import { describe, expect, it, vi } from 'vitest';
import { render } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
  usePage: () => ({ props: {} }),
  Link: ({ children }: { children: React.ReactNode }) => <a href="#">{children}</a>,
  router: { visit: vi.fn(), get: vi.fn(), post: vi.fn() },
}));

import NotaDrawer from '@/Pages/Fiscal/_components/NotaDrawer';
import { prazoCancel, restaCurto } from '@/Pages/Fiscal/_lib/fiscal-helpers';

const agora = Date.parse('2026-12-24T12:00:00Z');
const ha = (min: number, base = agora) => new Date(base - min * 6e4).toISOString();
const w = (modelo: number, min: number, prazoMinutos?: number) =>
  prazoCancel({ emittedAtIso: ha(min), modelo, status: 'autorizada', prazoMinutos }, agora);

describe('UC-FNFE-02 · prazo de cancelar na tela', () => {
  it('UC-FNFE-02 · usa o prazo do servidor: 7 dias no estado que aceita, 24 horas nos outros', () => {
    expect(restaCurto(w(55, 60, 10080)!)).toBe('6d');
    expect(restaCurto(w(55, 60, 1440)!)).toBe('23h');
    expect(w(55, 1441, 1440)).toBeNull();
  });

  it('UC-FNFE-02 · sem o prazo do servidor vale o menor, e nunca 7 dias', () => {
    expect(w(55, 25 * 60)).toBeNull();
    expect(w(65, 31)).toBeNull();
    expect(restaCurto(w(65, 10)!)).toBe('20min');
  });

  it('UC-FNFE-02 · a gaveta da NFC-e de 40 minutos não oferece prazo de cancelar', () => {
    const nota = (min: number) => ({
      id: 42, num: 7, serie: 1, modelo: 65, key: null, status: 'autorizada', cstat: 100, motivo: null, value: 100,
      emittedAtIso: ha(min, Date.now()), when: null, transactionId: 9, dest: 'CLIENTE', cnpj: null, cpf: null,
      uf: 'SC', items: 1, cancelavel: min < 30, prazoMinutos: 30,
    });
    const { rerender, container } = render(<NotaDrawer nota={nota(40)} sefazCodes={{}} onClose={() => {}} />);
    expect(container.ownerDocument.body.textContent).not.toContain('cancelar em');
    rerender(<NotaDrawer nota={nota(5)} sefazCodes={{}} onClose={() => {}} />);
    expect(container.ownerDocument.body.textContent).toContain('cancelar em 0h2');
  });
});
