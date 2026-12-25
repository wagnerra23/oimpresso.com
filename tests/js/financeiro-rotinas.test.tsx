// @covers-us US-FIN-100
// @covers-us US-FIN-101
// US-FIN-100 e US-FIN-101 — tela das Rotinas do Financeiro.
//
// O que prova: só se confirma o que a prévia mostrou, mudar um campo apaga a prévia, a consulta não oferece confirmar, e a
// planilha sai com o que está na tela. O que grava é provado no Pest (Rotinas*ContratoTest).
// Comando local: npx vitest run tests/js/financeiro-rotinas.test.tsx

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

const { get, post } = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn() }));
vi.mock('@inertiajs/react', () => ({ router: { get, post }, usePage: () => ({ props: {} }), Head: () => null, Link: ({ children }: any) => <a>{children}</a> }));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: any) => <>{children}</> }));
vi.mock('@/Pages/Financeiro/_shared/FinanceiroAbas', () => ({ default: () => null }));

import Rotinas from '@/Pages/Financeiro/Rotinas/Index';
import { planilha } from '@/Pages/Financeiro/Rotinas/_lib/planilha';

const lista = [
  { nome: 'protesto', titulo: 'Protesto', descricao: 'Separa contas.', consulta: false },
  { nome: 'devedores', titulo: 'Quem deve', descricao: 'Lista.', consulta: true },
];
const aberta = (x: object = {}) => ({ ...lista[0]!, historico: [], arquivos: [], campos: [{ nome: 'motivo', rotulo: 'Motivo', tipo: 'texto' as const, obrigatorio: true }], ...x });
const previa = { colunas: ['Conta', 'Valor'], linhas: [['R-1', 'R$ 10,00']], resumo: [['Total', 'R$ 10,00']], avisos: ['Confira antes.'], marca: 'm'.repeat(64) };
const responder = (ok: boolean, corpo: object) => { globalThis.fetch = vi.fn().mockResolvedValue({ ok, json: () => Promise.resolve(corpo) }) as never; };

beforeEach(() => { get.mockClear(); post.mockClear(); responder(true, previa); });
afterEach(cleanup);

describe('Rotinas do Financeiro', () => {
  it('separa o que faz do que só consulta, e abre pelo nome', () => {
    render(<Rotinas segredo={null} rotinas={lista} aberta={null} />);
    expect(screen.getByRole('region', { name: 'Fazer' }).textContent).toContain('Protesto');
    expect(screen.getByRole('region', { name: 'Consultar' }).textContent).toContain('Quem deve');
    fireEvent.click(screen.getByLabelText('Abrir Quem deve'));
    expect(get).toHaveBeenCalledWith('/financeiro/rotinas', { r: 'devedores' }, expect.anything());
  });

  it('UC-FROT-03 · confirma com a marca da prévia; mudou um campo, a prévia some', async () => {
    render(<Rotinas segredo={null} rotinas={lista} aberta={aberta()} />);
    expect(screen.queryByText('Confirmar e gravar')).toBeNull();
    fireEvent.change(screen.getByLabelText(/Motivo/), { target: { value: 'a' } });
    fireEvent.click(screen.getByText('Ver a prévia'));
    await screen.findByText('Confirmar e gravar');
    expect(screen.getByText('Confira antes.')).toBeTruthy();
    fireEvent.change(screen.getByLabelText(/Motivo/), { target: { value: 'b' } });
    expect(screen.queryByText('Confirmar e gravar')).toBeNull();
    fireEvent.click(screen.getByText('Ver a prévia'));
    fireEvent.click(await screen.findByText('Confirmar e gravar'));
    expect(post).toHaveBeenCalledWith('/financeiro/rotinas/protesto', expect.objectContaining({ dados: { motivo: 'b' }, marca: previa.marca, idempotency_key: expect.any(String) }), expect.anything());
  });

  it('recusa do servidor aparece com a frase dele', async () => {
    responder(false, { message: 'Escolha a conta bancária.' });
    render(<Rotinas segredo={null} rotinas={lista} aberta={aberta()} />);
    fireEvent.click(screen.getByText('Ver a prévia'));
    await waitFor(() => expect(screen.getByRole('alert').textContent).toBe('Escolha a conta bancária.'));
  });

  it('a consulta mostra o resultado e não oferece confirmar', async () => {
    render(<Rotinas segredo={null} rotinas={lista} aberta={aberta({ ...lista[1], campos: [] })} />);
    fireEvent.click(screen.getByText('Consultar'));
    await screen.findByText('Baixar planilha');
    expect(screen.queryByText('Confirmar e gravar')).toBeNull();
    expect(screen.queryByText('Ainda não foi gravado.')).toBeNull();
  });

  it('a planilha leva o quadro e o resumo, e o que parece fórmula vai como texto', () => {
    const t = planilha({ colunas: ['A', 'B'], linhas: [['=1+1', 'diz "oi"']], resumo: [['Total', 'R$ 1,00']] });
    expect(t).toBe('\uFEFF"A";"B"\r\n"\'=1+1";"diz ""oi"""\r\n\r\n"Total";"R$ 1,00"');
  });
});
