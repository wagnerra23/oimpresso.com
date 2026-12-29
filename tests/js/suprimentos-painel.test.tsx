// Controles de suprimentos (US-ESTOQUE-012): a tela desenha o que o servidor manda. O servidor é
// tests/Feature/Estoque/Controles*Test.php. Cobre UC-SUPRI-50.
// @covers-us US-ESTOQUE-012
// @covers-us US-ESTOQUE-090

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

it('UC-SUPRI-263 · quantidade aparece sem zero sobrando: 1, e não 1,0000', () => {
  render(<Painel {...base} campos={[{ chave: 'quantidade', rotulo: 'Quantidade', tipo: 'numero', inicial: 1 }, { chave: 'peso', rotulo: 'Peso', tipo: 'numero', inicial: 21.375 }, { chave: 'preco', rotulo: 'Preço', tipo: 'dinheiro', inicial: 10.5 }]} />);
  fireEvent.click(screen.getByRole('button', { name: 'Nova' }));
  expect((screen.getByLabelText(/Quantidade/) as HTMLInputElement).value).toBe('1');
  expect((screen.getByLabelText(/Peso/) as HTMLInputElement).value).toBe('21,375');
  const preco = screen.getByLabelText(/Preço/) as HTMLInputElement;
  expect(preco.value).toBe('10,50');
  // Digitar mais casas não arredonda o que foi digitado.
  const campo = screen.getByLabelText(/Quantidade/) as HTMLInputElement;
  fireEvent.focus(campo);
  fireEvent.change(campo, { target: { value: '0,0812' } });
  fireEvent.blur(campo);
  expect(campo.value).toBe('0,0812');
});

it('UC-SUPRI-256 · escolhe o cliente pelo nome e manda só o número dele', async () => {
  render(<Painel {...base} campos={[{ chave: 'cliente', rotulo: 'Cliente', tipo: 'cliente' }]} />);
  const gravar = fetch;
  const buscas: string[] = [];
  vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
    if (init?.body) return gravar(url, init);
    buscas.push(url);
    return { ok: true, status: 200, json: async () => [{ id: 31, text: 'Ana Fictícia', mobile: '48900000000' }] };
  }));
  fireEvent.click(screen.getByRole('button', { name: 'Nova' }));
  fireEvent.change(screen.getByLabelText(/Cliente/), { target: { value: 'ana' } });
  fireEvent.click(await screen.findByRole('button', { name: 'Ana Fictícia' }));
  expect(screen.getByRole('button', { name: 'Trocar Ana Fictícia' })).toBeTruthy();
  fireEvent.click(screen.getByRole('button', { name: 'Gravar' }));
  await waitFor(() => expect(enviados[0]?.corpo).toEqual({ cliente: 31 }));
  expect(buscas).toEqual(['/contacts/customers?q=ana']);
});

it('UC-SUPRI-256 · a conversa é um link para a pessoa enviar; sem peça chegada, não há link', () => {
  const colunas: PainelPageProps['colunas'] = [{ chave: 'ordem', rotulo: 'Cliente', tipo: 'texto' }, { chave: 'conversa', rotulo: 'Conversa', tipo: 'conversa' }];
  const linha = (id: string, conversa: unknown) => ({ id, celulas: { ordem: `C${id}`, conversa }, acoes: [], valores: {} });
  render(<Painel {...base} colunas={colunas} linhas={[linha('1', ['48900000000', 'Oi, Ana!']), linha('2', null)]} />);
  const links = within(screen.getByRole('table')).getAllByRole('link', { name: 'Abrir conversa' });
  expect(links).toHaveLength(1);
  expect(links[0]!.getAttribute('href')).toBe('https://wa.me/5548900000000?text=Oi%2C%20Ana!');
  expect(enviados).toEqual([]);
});
