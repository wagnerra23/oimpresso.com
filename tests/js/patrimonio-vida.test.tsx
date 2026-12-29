// A tela Vida do bem (US-ASSET-010 e US-ASSET-012). O servidor é tests/Feature/Estoque/VidaDoBemTest.php.
// Cobre UC-VIDA-01 a UC-VIDA-05 (Patrimonio/Vida.casos.md).
// @covers-us US-ASSET-012

import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';

const { visit, reload } = vi.hoisted(() => ({ visit: vi.fn(), reload: vi.fn() }));
vi.mock('@inertiajs/react', () => ({ router: { visit, reload }, usePage: () => ({ props: {}, url: '/asset/vida' }), Link: 'a' }));

import PatrimonioVida, { type BemAberto, type VidaPageProps } from '@/Pages/Patrimonio/Vida';

let enviados: { url: string; corpo: unknown }[] = [];
let resposta: { status: number; corpo: unknown };
beforeEach(() => {
  enviados = [];
  vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
    enviados.push({ url, corpo: JSON.parse(String(init?.body ?? 'null')) });
    return { ok: resposta.status < 400, status: resposta.status, json: async () => resposta.corpo };
  }));
});
afterEach(() => { cleanup(); vi.unstubAllGlobals(); visit.mockClear(); });

const bem = (extra: Partial<BemAberto> = {}): BemAberto => ({ id: 5, nome: 'Plotter', codigo: 'B5', quantidade: 10, livre: 10, local_id: 1, residual: 600, custo_manutencao: 0, planos: [], eventos: [], ...extra });
const naLista = { id: 5, nome: 'Plotter', codigo: 'B5', quantidade: 10, local: 'Matriz', com: 'Ana', custo_manutencao: 0, manutencao: null, conferido_em: null, achado_em: null } as const;
const abrir = (extra: Partial<VidaPageProps> = {}) => render(
  <PatrimonioVida bens={[naLista]} bem={null} desde="2026-11-24" filiais={[{ id: 1, nome: 'Matriz' }]} motivos={{ venda: 'Venda', perda: 'Perda' }} pode_mudar ver_valor etiquetas={null} {...extra} />
);

it('UC-VIDA-01 · desfazer a baixa usa o evento certo, e o prejuízo aparece em palavras', async () => {
  const baixa = { id: 9, tipo: 'baixa' as const, data: '2026-12-24', por: 'Ana', quantidade: 3, valor: 100, resultado: -80, motivo: 'Venda', de: null, para: null, detalhe: null, desfeito: false };
  resposta = { status: 200, corpo: { bem: bem({ eventos: [{ ...baixa, desfeito: true }] }) } };
  abrir({ bem: bem({ quantidade: 7, eventos: [baixa] }) });
  expect(screen.getByText(/Baixa de 3, venda, recebido R\$\s100,00, prejuízo de R\$\s80,00/)).toBeTruthy();
  fireEvent.click(screen.getByRole('button', { name: 'Desfazer' }));
  expect(await screen.findByText('Desfeita')).toBeTruthy();
  expect(enviados[0]!.url).toBe('/asset/vida/5/eventos/9/desfazer');
  expect(screen.queryByRole('button', { name: 'Desfazer' })).toBeNull();
});

it('UC-VIDA-01 · clique duplo em Salvar manda uma vez, e a resposta de envio repetido não quebra a tela', async () => {
  resposta = { status: 200, corpo: { success: 1, mensagem: 'Este lançamento já foi enviado.' } };
  abrir({ bem: bem() });
  fireEvent.click(screen.getByRole('button', { name: 'Lançar manutenção' }));
  const salvar = screen.getByRole('button', { name: 'Salvar' });
  fireEvent.click(salvar);
  fireEvent.click(salvar);
  expect(await screen.findByText('Este lançamento já foi enviado.')).toBeTruthy();
  expect(enviados).toHaveLength(1);
  expect(screen.getByRole('heading', { name: /Plotter/ })).toBeTruthy();
});

it('UC-VIDA-03 · lança a manutenção com número brasileiro e mostra o erro do servidor sem perder o que foi digitado', async () => {
  resposta = { status: 422, corpo: { message: 'Diga o que foi feito.' } };
  abrir({ bem: bem() });
  fireEvent.click(screen.getByRole('button', { name: 'Lançar manutenção' }));
  fireEvent.change(screen.getByLabelText('Quanto custou'), { target: { value: '1.150,50' } });
  fireEvent.click(screen.getByRole('button', { name: 'Salvar' }));
  expect(await screen.findByText('Diga o que foi feito.')).toBeTruthy();
  expect(enviados[0]).toEqual({ url: '/asset/vida/5/manutencao', corpo: { valor: 1150.5, detalhe: '', plano: null, uso: null } });
  expect((screen.getByLabelText('Quanto custou') as HTMLInputElement).value).toBe('1.150,50');
});

it('UC-VIDA-04 · conferir avisa quando o bem está em outra filial e diz quantos faltam', async () => {
  resposta = { status: 200, corpo: { id: 5, nome: 'Plotter', no_lugar: false } };
  abrir();
  expect(screen.getByText('Falta 1 bem')).toBeTruthy();
  const campo = screen.getByLabelText('Código da etiqueta') as HTMLInputElement;
  fireEvent.change(campo, { target: { value: 'B5' } });
  fireEvent.submit(campo.closest('form')!);
  expect((await screen.findByRole('status')).textContent).toBe('Plotter: está aqui, mas o cadastro diz outra filial');
  expect(enviados[0]).toEqual({ url: '/asset/vida/conferir', corpo: { codigo: 'B5', local: 1 } });
});

it('UC-VIDA-05 · quem só vê não tem botão de mudar, e a lista traz o vencido primeiro', () => {
  abrir({ bem: bem({ residual: null, custo_manutencao: null }), pode_mudar: false });
  expect(screen.queryByRole('button', { name: 'Dar baixa' })).toBeNull();
  expect(document.body.textContent).not.toContain('gerencial');
  cleanup();
  abrir({ bens: [naLista, { ...naLista, id: 6, nome: 'Guilhotina', manutencao: 'vencida' }] });
  const nomes = screen.getAllByRole('button').map((b) => b.textContent ?? '').filter((x) => /Plotter|Guilhotina/.test(x));
  expect(nomes[0]).toContain('Guilhotina');
});
