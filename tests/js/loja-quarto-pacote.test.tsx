// O que a terceira volta na empresa de demonstração mostrou nas telas da loja de roupa (UC-VLOJ-790, 791, 792 e 795). O lado do servidor está em
// tests/Feature/Domain/Loja/QuartoPacoteDaLojaTest.php.
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({ Head: () => null, Link: 'a', router: { post: vi.fn(), reload: vi.fn(), get: vi.fn(), visit: vi.fn(), on: () => () => {} }, usePage: () => ({ props: {}, url: '/' }) }));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
const avisos = vi.hoisted(() => ({ success: vi.fn(), error: vi.fn() }));
vi.mock('sonner', () => ({ toast: avisos }));

import Autoatendimento from '@/Pages/Loja/Autoatendimento/Index';
import NotasDeTransferencia from '@/Pages/Loja/NotasDeTransferencia/Index';
import { GRADE_VENCIDA, situacaoDoTitulo } from '@/Pages/Home/_components/situacaoDoTitulo';
import ExcluirPagamento from '@/Pages/Sells/_components/ExcluirPagamento';
import { porOQueFalta } from '@/Pages/Sells/_components/porOQueFalta';

afterEach(() => { cleanup(); vi.unstubAllGlobals(); vi.clearAllMocks(); });
const responde = (status: number, corpo: unknown) => {
  const f = vi.fn((_u: string, _o?: RequestInit) => Promise.resolve({ ok: status < 400, status, json: () => Promise.resolve(corpo) }));
  vi.stubGlobal('fetch', f);
  return f;
};

describe('UC-VLOJ-790 · excluir o recebimento', () => {
  const abrir = (onExcluiu = vi.fn()) => {
    render(<ExcluirPagamento id={9} valor="R$ 40,00" forma="Dinheiro" onExcluiu={onExcluiu} />);
    fireEvent.click(screen.getByRole('button', { name: 'Excluir o recebimento de R$ 40,00' }));
    return onExcluiu;
  };

  it('só exclui depois de confirmar, e diz o que acontece com o dinheiro', async () => {
    const f = responde(200, { success: true, msg: 'ok' });
    const excluiu = abrir();
    expect(screen.getByText(/volta a ficar a receber/)).toBeTruthy();
    expect(f).not.toHaveBeenCalled();
    fireEvent.click(screen.getByRole('button', { name: 'Excluir recebimento' }));
    await waitFor(() => expect(excluiu).toHaveBeenCalledTimes(1));
    expect([f.mock.calls[0]![0], f.mock.calls[0]![1]?.method]).toEqual(['/payments/9', 'DELETE']);
  });

  it('recusado, a venda não recarrega e a pessoa lê o motivo', async () => {
    responde(403, { message: 'Esta conta é de outra loja.' });
    const excluiu = abrir();
    fireEvent.click(screen.getByRole('button', { name: 'Excluir recebimento' }));
    await waitFor(() => expect(avisos.error).toHaveBeenCalledWith('Esta conta é de outra loja.'));
    expect(excluiu).not.toHaveBeenCalled();
  });
});

describe('UC-VLOJ-795 · o que confundia', () => {
  const pg = (amount: number, method = 'cash') => ({ amount, method, paid_on: '', account_id: null, note: '' });

  it('"Pagar o restante" preenche a linha que está em zero, em vez de abrir outra', () => {
    expect(porOQueFalta([pg(0)], 50, 'pix')).toEqual([pg(50, 'pix')]);
    expect(porOQueFalta([pg(30), pg(0)], 20, 'card')).toEqual([pg(30), pg(20, 'card')]);
    expect(porOQueFalta([pg(30)], 20, 'card')).toEqual([pg(30), pg(20, 'card')]);
    // O crédito da cliente zerado não vira outra forma.
    expect(porOQueFalta([pg(0, 'advance')], 20, 'cash')).toEqual([pg(0, 'advance'), pg(20)]);
    expect(porOQueFalta([pg(0)], 0, 'cash')).toEqual([pg(0), pg(0)]);
  });

  it('título a prazo que ainda não venceu diz "A vencer", e só o vencido diz "Vencido"', () => {
    expect([situacaoDoTitulo('due', null), situacaoDoTitulo('due', GRADE_VENCIDA), situacaoDoTitulo('partial', null)]).toEqual(['a_vencer', 'due', 'partial']);
  });

  it('a tela que liga o terminal avisa que quem está no sistema sai dele', () => {
    render(<Autoatendimento terminal={null} estado={null} />);
    expect(screen.getByText(/Quem estiver no sistema neste navegador sai dele/)).toBeTruthy();
  });

  it('sem CNPJ em nenhuma loja, a tela pede o cadastro em vez de dizer que o CNPJ é o mesmo', () => {
    const p = { filtros: { de: '2026-12-01', ate: '2026-12-25' }, transferencias: [], podePreparar: true, verCusto: true, abrirFiscal: false };
    render(<NotasDeTransferencia {...p} semCnpj />);
    expect(screen.getByText(/Preencha o CNPJ de cada loja/)).toBeTruthy();
    cleanup();
    render(<NotasDeTransferencia {...p} />);
    expect(screen.getByText(/Entre lojas do mesmo CNPJ não há nota/)).toBeTruthy();
  });
});
