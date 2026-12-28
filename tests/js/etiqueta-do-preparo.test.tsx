// Etiqueta do que foi preparado (UC-SUPRI-162): botão na ordem finalizada e tela de etiquetas com o preparo.
// @covers-us US-ESTOQUE-050

import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({ router: { visit: vi.fn(), reload: vi.fn() }, usePage: () => ({ props: {}, url: '/labels/show' }), Head: () => null, Link: 'a' }));

import Etiquetas from '@/Pages/Produto/Etiquetas/Index';
import OrdemDrawer, { type OrdemResumo } from '@/Pages/Manufacturing/_components/OrdemDrawer';

const ordem = (final: number): OrdemResumo => ({
  id: 7, ref_no: 'MFG7', transaction_date: null, location_name: null, produto: 'Molho', unidade: 'kg', quantidade: 8, perdidas: 0, criado_por: '', mfg_is_final: final,
});
const linha = (validade: string | null) => ({
  product_id: 1, variation_id: 2, nome: 'Molho de tomate', variacao: null, sku: 'M1', precos: { 0: { inclusive: 'R$ 1,00', exclusive: 'R$ 1,00' } }, qtd: 1, lote: '', validade: '',
  preparo: { ordem_id: 7, lote: 'MFG7', preparo: '27/12/2026 14:30', validade, por: 'Cozinha Teste' },
});
const tela = (validade: string | null) => render(<Etiquetas {...({
  linhas: [linha(validade)], grupos: [], modelos: [{ id: 3, nome: 'Folha', colunas: 1, por_folha: 10, largura: 6, altura: 4, padrao: true }], podeCriarModelo: false, negocio: 'Teste', usa_lote: true, usa_validade: true,
} as unknown as Parameters<typeof Etiquetas>[0])} />);

const abrir = vi.fn();
beforeEach(() => { abrir.mockClear(); vi.stubGlobal('open', abrir); });
afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

it('UC-SUPRI-162 · o botão Etiqueta só aparece na ordem finalizada de quem tem a regra', () => {
  const acoes = { andamento: false, reabrir: false, etiqueta: true };
  const { rerender } = render(<OrdemDrawer ordem={ordem(1)} onClose={() => {}} acoes={acoes} />);
  expect(screen.getByRole('link', { name: 'Etiqueta' }).getAttribute('href')).toBe('/labels/show?ordem_id=7');
  rerender(<OrdemDrawer ordem={ordem(0)} onClose={() => {}} acoes={acoes} />);
  expect(screen.queryByRole('link', { name: 'Etiqueta' })).toBeNull();
  rerender(<OrdemDrawer ordem={ordem(1)} onClose={() => {}} acoes={{ andamento: true, reabrir: true }} />);
  expect(screen.queryByRole('link', { name: 'Etiqueta' })).toBeNull();
});

it('UC-SUPRI-162 · mostra os cinco dados, esconde preço e manda só o número da ordem para imprimir', () => {
  tela('01/01/2027 14:30');
  for (const t of ['Lote: MFG7', 'Preparo: 27/12/2026 14:30', 'Validade: 01/01/2027 14:30', 'Feito por: Cozinha Teste']) expect(screen.getByText(t)).toBeTruthy();
  expect(screen.queryByText('Preço a imprimir')).toBeNull();
  fireEvent.click(screen.getByRole('button', { name: /^Imprimir/ }));
  const url = decodeURIComponent(String(abrir.mock.calls[0]![0]));
  expect(url).toContain('[ordem_id]=7');
  expect(url).not.toContain('Cozinha');
});

it('UC-SUPRI-162 · sem validade não imprime e diz o que fazer', () => {
  tela(null);
  expect(screen.getByRole('alert').textContent).toMatch(/Preencha o prazo no cadastro do produto/);
  expect((screen.getByRole('button', { name: /^Imprimir/ }) as HTMLButtonElement).disabled).toBe(true);
});
