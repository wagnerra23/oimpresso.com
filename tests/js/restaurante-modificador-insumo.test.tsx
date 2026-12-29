/**
 * Modificadores — a gaveta liga o insumo que o adicional tira do estoque e não mexe no das outras opções.
 *
 * @covers-us UC-MODIF-13
 *
 * O servidor mantém o insumo da opção que não veio no pedido (AdicionalBaixaInsumoContratoTest). Este teste trava a
 * outra metade: a gaveta só manda o insumo em que alguém mexeu, com a quantidade como texto.
 */
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({ router: { reload: vi.fn() } }));

import EditorConjunto from '../../Modules/Restaurante/Resources/js/Pages/Restaurante/Modificadores/_components/EditorConjunto';

const bacon = { variation_id: 7, text: 'Bacon - BC1', unidades: [{ id: 3, nome: 'Quilo' }], unit_id: 3, quantidade: '0,03' };
const conjunto = {
  nome: 'Extras',
  modificadores: [
    { id: 11, nome: 'Bacon extra', preco: '2.0000', insumo: bacon },
    { id: 12, nome: 'Bem passado', preco: '1.0000', insumo: null },
  ],
};
const chamada = vi.fn();
const enviado = () => JSON.parse(chamada.mock.calls.find(([, o]) => o?.method === 'PUT')![1].body as string);

beforeEach(() => {
  chamada.mockReset().mockImplementation(async (_url: string, o?: { method?: string }) => ({
    ok: true, status: 200, json: async () => (o?.method === 'PUT' ? { success: 1 } : conjunto),
  }));
  vi.stubGlobal('fetch', chamada);
});
afterEach(() => vi.unstubAllGlobals());

async function abrir() {
  render(<EditorConjunto conjuntoId={5} onClose={() => {}} />);
  await screen.findByDisplayValue('Bacon extra');
}
async function salvar() {
  fireEvent.click(screen.getByRole('button', { name: 'Salvar' }));
  await waitFor(() => expect(chamada.mock.calls.some(([, o]) => o?.method === 'PUT')).toBe(true));
}

it('mostra o insumo ligado e, ao salvar sem mexer, não manda insumo nenhum', async () => {
  await abrir();
  expect((screen.getByLabelText('Quantidade do insumo do modificador 1') as HTMLInputElement).value).toBe('0,03');

  await salvar();

  expect(enviado().modifier_insumo_edit).toEqual({});
  expect(enviado().modifier_price_edit).toEqual({ 11: '2', 12: '1' });
});

it('mudar a quantidade manda só aquela opção, com o texto digitado', async () => {
  await abrir();
  fireEvent.change(screen.getByLabelText('Quantidade do insumo do modificador 1'), { target: { value: '0,045' } });

  await salvar();

  expect(enviado().modifier_insumo_edit).toEqual({ 11: { variation_id: 7, quantity: '0,045', unit_id: 3 } });
});

it('desligar manda a opção sem insumo', async () => {
  await abrir();
  fireEvent.click(screen.getByRole('button', { name: 'Desligar o insumo do modificador 1' }));

  await salvar();

  expect(enviado().modifier_insumo_edit).toEqual({ 11: { variation_id: null } });
});
