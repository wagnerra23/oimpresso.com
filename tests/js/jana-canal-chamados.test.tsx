// O canal Chamados da Jana: o dono decide o que a equipe e o Claude resolveram (UC-VOZ-36, ADR 0507).
// Quem pode ler e decidir é do Pest (tests/Feature/VozDoCliente/ConversaContratoTest.php).

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({ Link: ({ children, href }: { children: React.ReactNode; href: string }) => <a href={href}>{children}</a> }));

import ChamadosNaConversa from '@/Pages/Jana/_components/unica/ChamadosNaConversa';

const decisao = (id: number, extra = {}) => ({
  id, etapa: 'entrega', titulo: `Título ${id}`, modulo: 'Vendas', empresa: 'Empresa A', autor: 'Ana', relato: `relato ${id}`, quem_fez: 'claude',
  entrega: { causa: 'O frete não somava', mudanca: 'O total soma o frete', testes: '12 passaram', risco: 'Baixo' }, resposta: 'O total agora soma o frete.', ...extra,
});
let lista: unknown[] = [];
let novidade: unknown = null;
let resposta = { ok: true, status: 200, corpo: { ok: true, msg: 'Chamado 1 concluído. Quem relatou recebe a resposta.' } };
const envios: Array<[string, unknown]> = [];
const quantas = vi.fn();

beforeEach(() => {
  lista = [decisao(1)];
  novidade = null;
  resposta = { ok: true, status: 200, corpo: { ok: true, msg: 'Chamado 1 concluído. Quem relatou recebe a resposta.' } };
  envios.length = 0;
  quantas.mockClear();
  globalThis.fetch = vi.fn(async (url: string, init: RequestInit) => {
    if (init.method === 'GET') return { ok: true, status: 200, json: async () => ({ decisoes: lista, novidade }) };
    envios.push([url, JSON.parse(String(init.body))]);
    return { ok: resposta.ok, status: resposta.status, json: async () => resposta.corpo };
  }) as unknown as typeof fetch;
});
afterEach(cleanup);

const cartao = async (id = 1) => within(await screen.findByRole('article', { name: `Chamado ${id}` }));

describe('UC-VOZ-36 · decidir na Jana', () => {
  it('mostra o relato, o que muda e o texto exato que a pessoa recebe; aprovar envia esse mesmo texto', async () => {
    render(<ChamadosNaConversa onQuantas={quantas} />);
    const c = await cartao();
    expect(c.getByText('O frete não somava')).toBeTruthy();
    expect(c.getByText('O total agora soma o frete.')).toBeTruthy();
    fireEvent.click(c.getByRole('button', { name: 'Aprovar' }));
    expect(await screen.findByText('Chamado 1 concluído. Quem relatou recebe a resposta.')).toBeTruthy();
    expect(envios).toEqual([['/voz-do-cliente/1/decidir', { acao: 'aprovar', texto: 'O total agora soma o frete.' }]]);
    expect(screen.getByText('Nenhum chamado espera a sua decisão.')).toBeTruthy();
    await waitFor(() => expect(quantas).toHaveBeenLastCalledWith(0));
  });

  it('UC-VOZ-42 com PR: mostra o link e diz que a pessoa só recebe quando entrar no ar', async () => {
    const link = 'https://github.com/wagnerra23/oimpresso.com/pull/90001';
    lista = [decisao(1, { espera_publicar: true, entrega: { mudanca: 'O total soma o frete', link } }), decisao(2, { entrega: { link: 'javascript:alert(1)' } })];
    render(<ChamadosNaConversa onQuantas={quantas} />);
    const c = await cartao();
    expect(c.getByRole('link', { name: 'Ver a mudança no GitHub' }).getAttribute('href')).toBe(link);
    expect(c.getByText('Quem relatou recebe, quando entrar no ar')).toBeTruthy();
    const semPr = await cartao(2);
    expect(semPr.queryByRole('link', { name: 'Ver a mudança no GitHub' })).toBeNull();
    expect(semPr.getByText('Quem relatou recebe')).toBeTruthy();
  });

  it('pedir ajuste e recusar exigem o motivo; os motivos prontos preenchem o campo', async () => {
    render(<ChamadosNaConversa onQuantas={quantas} />);
    const c = await cartao();
    fireEvent.click(c.getByRole('button', { name: 'Pedir ajuste' }));
    fireEvent.click(c.getByRole('button', { name: 'Pedir ajuste' }));
    expect(c.getByRole('alert').textContent).toBe('Escreva o que falta ajustar.');
    fireEvent.click(c.getByRole('button', { name: 'Cancelar' }));
    fireEvent.click(c.getByRole('button', { name: 'Não' }));
    fireEvent.click(c.getByRole('button', { name: 'Agora não' }));
    fireEvent.click(c.getByRole('button', { name: 'Não fazer' }));
    await waitFor(() => expect(envios).toEqual([['/voz-do-cliente/1/decidir', { acao: 'recusar', texto: 'Agora não' }]]));
  });

  it('o que pede para começar só tem Pode começar e Não', async () => {
    lista = [decisao(2, { etapa: 'comecar', entrega: {} })];
    render(<ChamadosNaConversa onQuantas={quantas} />);
    expect((await cartao(2)).getAllByRole('button').map((b) => b.textContent)).toEqual(['Pode começar', 'Não']);
  });

  it('outra pessoa decidiu antes: diz o que houve e o cartão fica', async () => {
    resposta = { ok: false, status: 409, corpo: { ok: false, msg: 'Este chamado já não espera a sua decisão.' } };
    render(<ChamadosNaConversa onQuantas={quantas} />);
    const c = await cartao();
    fireEvent.click(c.getByRole('button', { name: 'Aprovar' }));
    expect((await c.findByRole('alert')).textContent).toBe('Este chamado já não espera a sua decisão.');
  });

  it('pronto sem explicação: diz isso em vez de esconder', async () => {
    lista = [decisao(3, { entrega: {} })];
    render(<ChamadosNaConversa onQuantas={quantas} />);
    expect((await cartao(3)).getByText(/sem dizer o que mudou/)).toBeTruthy();
  });
});

describe('UC-VOZ-45 · as novidades da semana esperam o dono', () => {
  const rascunho = (extra = {}) => ({ id: 7, titulo: 'O que mudou até 04/01', texto: 'Corrigido:\n- O total soma o frete', no_cliente: true, ...extra });
  const semana = async () => within(await screen.findByRole('article', { name: 'Novidades da semana' }));

  it('publica o texto como o dono deixou, uma vez só, e o cartão sai', async () => {
    lista = [];
    novidade = rascunho();
    resposta = { ok: true, status: 200, corpo: { ok: true, msg: 'Publicada.' } };
    render(<ChamadosNaConversa onQuantas={quantas} />);
    const c = await semana();
    await waitFor(() => expect(quantas).toHaveBeenLastCalledWith(1));
    expect(screen.queryByText('Nenhum chamado espera a sua decisão.')).toBeNull();
    fireEvent.change(c.getByLabelText('O que mudou'), { target: { value: 'Corrigido:\n- O frete entra no total' } });
    fireEvent.click(c.getByRole('button', { name: 'Publicar' }));
    fireEvent.click(c.getByRole('button', { name: 'Publicar' }));
    expect(await screen.findByText('Publicada.')).toBeTruthy();
    expect(envios).toEqual([['/forja/desenvolvimento/novidades/7/publicar', { titulo: 'O que mudou até 04/01', texto: 'Corrigido:\n- O frete entra no total', visto: 'Corrigido:\n- O total soma o frete' }]]);
    expect(screen.queryByRole('article')).toBeNull();
    await waitFor(() => expect(quantas).toHaveBeenLastCalledWith(0));
  });

  it('texto vazio não sai, a recusa do servidor aparece, e avisa quando nenhum cliente vê', async () => {
    novidade = rascunho({ no_cliente: false });
    resposta = { ok: false, status: 422, corpo: { ok: false, msg: 'Só dá para publicar um rascunho.' } };
    render(<ChamadosNaConversa onQuantas={quantas} />);
    const c = await semana();
    expect(c.getByText(/falta ligar em Ajustes/)).toBeTruthy();
    fireEvent.change(c.getByLabelText('Título'), { target: { value: ' ' } });
    fireEvent.click(c.getByRole('button', { name: 'Publicar' }));
    expect(c.getByRole('alert').textContent).toBe('Escreva o título e o que mudou.');
    expect(envios).toEqual([]);
    fireEvent.click(c.getByRole('button', { name: 'Não publicar' }));
    await waitFor(() => expect(c.getByRole('alert').textContent).toBe('Só dá para publicar um rascunho.'));
    expect(envios[0][0]).toBe('/forja/desenvolvimento/novidades/7/dispensar');
  });

  it('o cartão do chamado mostra a linha que vai para as Novidades', async () => {
    lista = [decisao(1, { entrega: { novidade: 'O total do orçamento soma o frete' } })];
    render(<ChamadosNaConversa onQuantas={quantas} />);
    expect((await cartao()).getByText('O total do orçamento soma o frete')).toBeTruthy();
  });
});
