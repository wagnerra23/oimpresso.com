import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, expect, it, vi } from 'vitest';

import SpedSaldos from '@/Pages/Fiscal/_components/SpedSaldos';

afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

const resumo = { itens: 3, com_terceiros: 1, de_terceiros: 0, avisos: ['Confira o tipo de cada item.'], guardado: false,
  correcoes: [{ dia: '2026-10-31', codigo: 'VINIL', a_mais: 0, a_menos: 4 }] };

it('UC-FSPED-30 · a tela mostra os saldos e a correção, e guarda o arquivo entregue', async () => {
  const fetch = vi.fn(async (url: string) => ({ ok: true, json: async () => (url.includes('entregue') ? { mes: '11/2026', saldos: 3 } : resumo) }));
  vi.stubGlobal('fetch', fetch);
  render(<SpedSaldos mesIso="2026-11" rotulo="nov/26" />);
  fireEvent.click(screen.getByRole('button', { name: /Saldos de estoque/ }));
  expect(await screen.findByText(/VINIL, em 31\/10\/2026: 4 a menos/)).toBeTruthy();
  expect(screen.getByText('Confira o tipo de cada item.')).toBeTruthy();
  expect(fetch).toHaveBeenCalledWith('/fiscal/sped/saldos/2026/11', expect.anything());

  fireEvent.change(screen.getByLabelText(/Guardar o arquivo entregue/), { target: { files: [new File(['|0000|'], 'sped.txt')] } });
  expect(await screen.findByText('Arquivo de 11/2026 guardado, com 3 saldos.')).toBeTruthy();
});

it('UC-FSPED-31 · quando o sistema recusa, a tela diz o motivo', async () => {
  vi.stubGlobal('fetch', vi.fn(async () => ({ ok: false, status: 422, json: async () => ({ message: 'O mês ainda não terminou: o saldo é o do último dia.' }) })));
  render(<SpedSaldos mesIso="2026-12" rotulo="dez/26" />);
  fireEvent.click(screen.getByRole('button', { name: /Saldos de estoque/ }));
  expect((await screen.findByRole('alert')).textContent).toContain('ainda não terminou');
});
