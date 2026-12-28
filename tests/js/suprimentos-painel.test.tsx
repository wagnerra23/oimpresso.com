// Controles de suprimentos (US-ESTOQUE-012): a tela desenha o que o servidor manda. O servidor é
// tests/Feature/Estoque/Controles*Test.php. Cobre UC-SUPRI-50.
// @covers-us US-ESTOQUE-012

import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';

const { visit, reload } = vi.hoisted(() => ({ visit: vi.fn(), reload: vi.fn() }));
vi.mock('@inertiajs/react', () => ({ router: { visit, reload }, usePage: () => ({ props: {}, url: '/suprimentos' }) }));

import { Painel, type PainelPageProps } from '@/Pages/Suprimentos/Painel';

const base: PainelPageProps = {
  grupo: { chave: 'fabricacao', titulo: 'Controle da fabricação' },
  assuntos: [{ chave: 'inspecoes', titulo: 'Inspeções' }, { chave: 'fichas', titulo: 'Fichas' }],
  assunto: { chave: 'inspecoes', titulo: 'Inspeções', explica: 'Ordens que precisam de inspeção.', botao: 'Nova' },
  busca: '', total: 1, numeros: [{ rotulo: 'Diferença', valor: -0.0001, tipo: 'pct' }],
  colunas: [{ chave: 'ordem', rotulo: 'Ordem', tipo: 'texto' }, { chave: 'q', rotulo: 'Quantidade', tipo: 'qtd' }, { chave: 'custo', rotulo: 'Custo', tipo: 'custo' }, { chave: 'sit', rotulo: 'Situação', tipo: 'selo' }],
  linhas: [{ id: '7', celulas: { ordem: 'OP-7', q: 21.375, custo: 0.0812, sit: ['Reprovada', 'destructive'] }, acoes: ['inspecionar'], valores: { inspecionar: { respostas: [{ pergunta: 'A cor bate?', passou: false }] } } }],
  campos: [{ chave: 'quantidade', rotulo: 'Quantidade', tipo: 'numero' }],
  acoes: { inspecionar: { rotulo: 'Inspecionar', campos: [{ chave: 'respostas', rotulo: 'Conferência', tipo: 'itens', fixo: true, campos: [{ chave: 'pergunta', rotulo: 'Pergunta', tipo: 'texto', fixo: true }, { chave: 'passou', rotulo: 'Passou', tipo: 'sim' }] }] } },
};
const enviados: { url: string; corpo: unknown }[] = [];
let recusa = '';
beforeEach(() => {
  enviados.length = 0;
  recusa = '';
  vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
    enviados.push({ url, corpo: JSON.parse(String(init?.body)) });
    return { ok: recusa === '', status: recusa === '' ? 200 : 422, json: async () => (recusa === '' ? { mensagem: 'Pronto' } : { message: recusa }) };
  }));
});
afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

it('UC-SUPRI-50 · mostra número em português, custo pequeno com quatro casas e nunca "-0%"', () => {
  render(<Painel {...base} />);
  const tabela = within(screen.getByRole('table'));
  expect(tabela.getByText('21,375')).toBeTruthy();
  expect(tabela.getByText(/0,0812/)).toBeTruthy();
  expect(screen.getByText('0%')).toBeTruthy();
});

it('UC-SUPRI-50 · a pergunta da ficha não se edita, e a resposta vai com ela', async () => {
  render(<Painel {...base} />);
  fireEvent.click(within(screen.getByRole('table')).getByRole('button', { name: 'Inspecionar' }));
  const janela = within(screen.getByRole('dialog'));
  expect(janela.getByText('A cor bate?')).toBeTruthy();
  expect(janela.queryByRole('textbox')).toBeNull();
  fireEvent.click(janela.getByRole('switch', { name: 'Passou' }));
  fireEvent.click(janela.getByRole('button', { name: 'Inspecionar' }));
  await waitFor(() => expect(enviados[0]).toEqual({ url: '/suprimentos/fabricacao/inspecoes/7/inspecionar', corpo: { respostas: [{ pergunta: 'A cor bate?', passou: true }] } }));
  await waitFor(() => expect(reload).toHaveBeenCalled());
});

it('UC-SUPRI-50 · 21,375 digitado chega como 21.375, e a recusa fica na janela', async () => {
  recusa = 'Só há 10.';
  render(<Painel {...base} />);
  fireEvent.click(screen.getByRole('button', { name: 'Nova' }));
  const campo = screen.getByLabelText(/Quantidade/);
  fireEvent.focus(campo);
  fireEvent.change(campo, { target: { value: '21,375' } });
  fireEvent.blur(campo);
  fireEvent.click(screen.getByRole('button', { name: 'Gravar' }));
  expect(await screen.findByText('Só há 10.')).toBeTruthy();
  expect(enviados[0]!.corpo).toEqual({ quantidade: 21.375 });
  expect(screen.getByRole('dialog')).toBeTruthy();
});
