// UC-COB-26 · Financeiro/Cobranca — cancelar pelo detalhe, em qualquer banco. O do C6 está em cobranca-no-banco.test.tsx.
// @covers-us US-FIN-114
// O servidor (permissão, motivo, outra empresa, o que o banco responde) é do UmaDividaUmaCobrancaContratoTest.
// @see resources/js/Pages/Financeiro/Cobranca/Index.casos.md (UC-COB-26)

import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

const { reload, sucesso, erro } = vi.hoisted(() => ({ reload: vi.fn(), sucesso: vi.fn(), erro: vi.fn() }));
vi.mock('@inertiajs/react', () => ({ router: { reload } }));
vi.mock('sonner', () => ({ toast: { success: sucesso, error: erro } }));

import DrawerCobranca from '@/Pages/Financeiro/Cobranca/_components/DrawerCobranca';
import type { Cobranca } from '@/Pages/Financeiro/Cobranca/_lib/cobranca-shared';

const COB = {
  id: 42, tipo: 'card', status: 'emitida', gateway: 'asaas', account_id: null, contato: 'Pagador teste', contato_doc: null,
  valor: 90, vencimento: '2026-12-20', emitida_em: '2026-12-01T10:00:00-03:00', pode_cancelar: true,
} as unknown as Cobranca;

afterEach(() => { cleanup(); vi.unstubAllGlobals(); vi.clearAllMocks(); });

function abrir(podeCancelarNoBanco = true, cob: Partial<Cobranca> = {}, onClose = vi.fn()) {
  render(<DrawerCobranca cob={{ ...COB, ...cob } as Cobranca} accounts={[]} today="2026-12-11" podeCancelarNoBanco={podeCancelarNoBanco} onClose={onClose} />);
  return onClose;
}
const botao = () => screen.queryByRole('button', { name: 'Cancelar cobrança' });

describe('UC-COB-26 · cancelar pelo computador', () => {
  it('UC-COB-26 · só aparece para quem pode, e só no que ainda se cancela', () => {
    abrir(false);
    expect(botao()).toBeNull();
    cleanup();
    abrir(true, { pode_cancelar: false });
    expect(botao()).toBeNull();
    cleanup();
    abrir();
    expect(botao()).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Consultar' })).toBeNull();
  });

  it('UC-COB-26 · um botão de cancelar só: no boleto do C6, que também se consulta, e no de outro banco', () => {
    for (const cob of [{ gateway: 'c6', no_banco: true }, { gateway: 'asaas' }]) {
      abrir(true, { tipo: 'boleto', ...cob } as Partial<Cobranca>);
      expect(screen.getAllByRole('button', { name: /cancelar/i }).map((b) => b.textContent)).toEqual(['Cancelar boleto']);
      cleanup();
    }
  });

  it('UC-COB-26 · pede o motivo, cancela, atualiza a lista e fecha', async () => {
    const f = vi.fn(async (_url: string, _o?: RequestInit) => new Response('{"cancelada":true}', { status: 200 }));
    vi.stubGlobal('fetch', f);
    const fechou = abrir();
    fireEvent.click(botao()!);
    const vai = screen.getByRole<HTMLButtonElement>('button', { name: 'Confirmar cancelamento' });
    expect(vai.disabled).toBe(true);
    fireEvent.change(screen.getByLabelText(/Por que cancelar/), { target: { value: 'cliente vai pagar em dinheiro' } });
    fireEvent.click(vai);
    await waitFor(() => expect(fechou).toHaveBeenCalled());
    expect(f.mock.calls[0]![0]).toBe('/financeiro/cobranca/42/cancelar-no-banco');
    expect(JSON.parse(String(f.mock.calls[0]![1]!.body))).toEqual({ motivo: 'cliente vai pagar em dinheiro' });
    expect(reload).toHaveBeenCalledOnce();
  });

  it('UC-COB-26 · o banco não confirmou: diz por quê, e o painel fica aberto', async () => {
    vi.stubGlobal('fetch', vi.fn(async () => new Response('{"message":"O banco não respondeu."}', { status: 503 })));
    const fechou = abrir();
    fireEvent.click(botao()!);
    fireEvent.change(screen.getByLabelText(/Por que cancelar/), { target: { value: 'motivo' } });
    fireEvent.click(screen.getByRole('button', { name: 'Confirmar cancelamento' }));
    await waitFor(() => expect(erro).toHaveBeenCalledWith('O banco não respondeu.'));
    expect(fechou).not.toHaveBeenCalled();
    expect(reload).not.toHaveBeenCalled();
  });

  it('UC-COB-26 · cartão sem resposta não diz que o banco recusou', () => {
    abrir(true, { status: 'erro' } as Partial<Cobranca>);
    expect(screen.getByText('O banco não respondeu a este pedido')).toBeTruthy();
    expect(screen.queryByText('O banco não aceitou esta cobrança')).toBeNull();
    expect(botao()).toBeTruthy();
  });
});
