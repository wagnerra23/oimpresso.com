// UC-RBSUB-24 — resources/js/Pages/RecurringBilling/Index.casos.md
//
// Cancelar a assinatura pergunta o que fazer com a fatura que já saiu, em vez do `window.prompt`.
// Dados fictícios (tenant 98). Comando: npx vitest run tests/js/recurring-cancelar-assinatura.test.tsx

import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { render, screen, fireEvent, waitFor, cleanup } from '@testing-library/react';

type Opcoes = { onSuccess?: () => void; onError?: (e: Record<string, string>) => void; onFinish?: () => void };
const post = vi.fn();
const reload = vi.fn();
vi.mock('@inertiajs/react', () => ({
  router: { post: (...a: unknown[]) => post(...a), reload: (...a: unknown[]) => reload(...a) },
}));

import CancelarAssinaturaDialog from '@/Pages/RecurringBilling/_components/CancelarAssinaturaDialog';

const fechar = vi.fn();
const abrir = () => render(
  <CancelarAssinaturaDialog subId={7} cliente="Cliente Ficticio 98" motivoInicial="outro" origem={null} onClose={fechar} />,
);
const confirmar = () => fireEvent.click(screen.getByRole('button', { name: 'Cancelar assinatura' }));

describe('UC-RBSUB-24 — cancelar a assinatura', () => {
  beforeEach(() => { post.mockReset(); reload.mockReset(); fechar.mockReset(); });
  afterEach(cleanup);

  it('manda o motivo da lista e cancela as faturas a vencer, que é a opção marcada', () => {
    abrir();
    expect(screen.getByRole('alertdialog')).toBeTruthy();
    fireEvent.keyDown(screen.getByRole('combobox', { name: 'Motivo' }), { key: 'ArrowDown' });
    fireEvent.keyDown(screen.getByRole('option', { name: 'Preço' }), { key: 'Enter' });
    confirmar();
    expect(post).toHaveBeenCalledWith('/recurring-billing/7/cancelar', { churn_reason: 'preço', faturas_a_vencer: 'cancelar' }, expect.anything());
  });

  it('quem quer manter as faturas em cobrança escolhe isso', () => {
    abrir();
    fireEvent.click(screen.getByRole('radio', { name: 'Manter em cobrança' }));
    confirmar();
    expect(post.mock.calls[0]![1]).toEqual({ churn_reason: 'outro', faturas_a_vencer: 'manter' });
  });

  it('a recusa do servidor fica no diálogo, que continua aberto', () => {
    post.mockImplementation((_u: string, _d: unknown, o: Opcoes) => { o.onError?.({ _error: 'Já estava cancelada.' }); o.onFinish?.(); });
    abrir();
    confirmar();
    expect(screen.getByRole('alert').textContent).toBe('Já estava cancelada.');
    expect(fechar).not.toHaveBeenCalled();
  });

  it('deu certo: fecha e recarrega a lista', () => {
    post.mockImplementation((_u: string, _d: unknown, o: Opcoes) => { o.onSuccess?.(); o.onFinish?.(); });
    abrir();
    confirmar();
    expect(fechar).toHaveBeenCalled();
    expect(reload).toHaveBeenCalledWith({ only: ['subscriptions', 'kpis'] });
  });

  it('UC-RBCTR-63 com multa de fidelidade, só cancela depois de dizer se cobra', async () => {
    vi.stubGlobal('fetch', vi.fn(() => Promise.resolve(new Response(JSON.stringify({ funcoes: { vigencia: true }, multa_fidelidade: 10000 }), { status: 200, headers: { 'Content-Type': 'application/json' } }))));
    abrir();
    await waitFor(() => expect(screen.getByText(/Multa de fidelidade/).textContent).toContain('100,00'));
    const botao = screen.getByRole('button', { name: 'Cancelar assinatura' }) as HTMLButtonElement;
    expect(botao.disabled).toBe(true);
    fireEvent.click(screen.getByRole('radio', { name: 'Cobrar a multa' }));
    confirmar();
    expect(post.mock.calls[0]![1]).toEqual({ churn_reason: 'outro', faturas_a_vencer: 'cancelar', multa: 'cobrar' });
    vi.unstubAllGlobals();
  });
});
