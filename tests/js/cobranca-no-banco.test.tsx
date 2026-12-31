// UC-COB-33, 34 e 36 · Financeiro/Cobranca — consultar e cancelar o boleto direto no banco, no detalhe.
//
// O lado servidor (permissão, motivo, valor do banco, 404 de outra empresa) é do
// Modules/PaymentGateway/Tests/Feature/C6NoDetalheDaCobrancaContratoTest.php.
//
// Comando local: npx vitest run tests/js/cobranca-no-banco.test.tsx
// @see resources/js/Pages/Financeiro/Cobranca/Index.casos.md

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

const { reload, sucesso, aviso, erro } = vi.hoisted(() => ({ reload: vi.fn(), sucesso: vi.fn(), aviso: vi.fn(), erro: vi.fn() }));
vi.mock('@inertiajs/react', () => ({ router: { post: vi.fn(), reload } }));
vi.mock('sonner', () => ({ toast: { success: sucesso, warning: aviso, error: erro } }));

import DrawerCobranca from '@/Pages/Financeiro/Cobranca/_components/DrawerCobranca';
import type { Account, Cobranca } from '@/Pages/Financeiro/Cobranca/_lib/cobranca-shared';

const COB = {
  id: 42, tipo: 'boleto', status: 'emitida', gateway: 'c6', account_id: 7, no_banco: true, pode_cancelar: true,
  contato: 'Pagador teste', contato_doc: null, valor: 100, vencimento: '2027-01-05',
  emitida_em: '2026-12-29T10:00:00-03:00', paga_em: null, cancelada_em: null,
  origem_type: null, origem_id: null, origem_label: null, nosso_numero: '10669074', linha_digitavel: null,
  codigo_barras: null, pix_emv: null, erro_msg: null, cancelamento_motivo: null,
} as unknown as Cobranca;
const CONTAS = [{ id: 7, name: 'Conta do C6', banco: 'C6', agencia: null, conta: null, driver: 'c6' }] as Account[];

const fechar = vi.fn();
let resposta: { status: number; corpo: Record<string, unknown> };
const pedido = vi.fn(async (_url: string, _init?: RequestInit) => new Response(JSON.stringify(resposta.corpo), { status: resposta.status }));

const abrir = (cob: Partial<Cobranca> = {}, podeCancelarNoBanco = true) =>
  render(<DrawerCobranca cob={{ ...COB, ...cob } as Cobranca} accounts={CONTAS} today="2026-12-30" podeCancelarNoBanco={podeCancelarNoBanco} onClose={fechar} />);

beforeEach(() => { vi.clearAllMocks(); vi.stubGlobal('fetch', pedido); });
afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

describe('Cobrança · ações no banco', () => {
  it('UC-COB-33 pago no banco: avisa, recarrega a lista e fecha o detalhe', async () => {
    resposta = { status: 200, corpo: { resultado: 'paga', mudou: true, message: 'O banco confirmou o pagamento e a baixa foi feita.' } };
    abrir();
    fireEvent.click(screen.getByRole('button', { name: 'Consultar' }));

    await waitFor(() => expect(fechar).toHaveBeenCalledTimes(1));
    expect(pedido.mock.calls[0]?.[0]).toBe('/financeiro/cobranca/42/consultar-no-banco');
    expect(sucesso).toHaveBeenCalledWith('O banco confirmou o pagamento e a baixa foi feita.');
    expect(reload).toHaveBeenCalledWith({ only: ['cobrancas', 'kpis', 'funil', 'pagamentosSemDestino'] });
  });

  it('UC-COB-33 em aberto ou pago sem valor: o detalhe continua aberto, e o sem valor é aviso', async () => {
    resposta = { status: 200, corpo: { resultado: 'sem_valor', mudou: false, message: 'Nada foi baixado' } };
    abrir();
    fireEvent.click(screen.getByRole('button', { name: 'Consultar' }));

    await waitFor(() => expect(aviso).toHaveBeenCalledWith('Nada foi baixado'));
    expect(sucesso).not.toHaveBeenCalled();
    expect(fechar).not.toHaveBeenCalled();
    expect(reload).not.toHaveBeenCalled();
  });

  it('UC-COB-34 cancelar pede o motivo antes de falar com o banco', async () => {
    resposta = { status: 200, corpo: { message: 'Boleto cancelado no banco.' } };
    abrir();
    fireEvent.click(screen.getByRole('button', { name: 'Cancelar boleto' }));
    const confirmar = screen.getByRole('button', { name: 'Confirmar cancelamento' }) as HTMLButtonElement;
    expect(confirmar.disabled).toBe(true);
    expect(pedido).not.toHaveBeenCalled();

    fireEvent.change(screen.getByLabelText(/Por que cancelar/), { target: { value: ' cliente desistiu ' } });
    fireEvent.click(confirmar);

    await waitFor(() => expect(fechar).toHaveBeenCalledTimes(1));
    expect(pedido.mock.calls[0]?.[0]).toBe('/financeiro/cobranca/42/cancelar-no-banco');
    expect(JSON.parse(String(pedido.mock.calls[0]?.[1]?.body))).toEqual({ motivo: 'cliente desistiu' });
  });

  it('UC-COB-34 recusado pelo banco: mostra o motivo e o detalhe continua aberto', async () => {
    resposta = { status: 422, corpo: { message: 'O banco recusou o cancelamento. A cobrança continua valendo.' } };
    abrir();
    fireEvent.click(screen.getByRole('button', { name: 'Cancelar boleto' }));
    fireEvent.change(screen.getByLabelText(/Por que cancelar/), { target: { value: 'cliente desistiu' } });
    fireEvent.click(screen.getByRole('button', { name: 'Confirmar cancelamento' }));

    await waitFor(() => expect(erro).toHaveBeenCalledWith('O banco recusou o cancelamento. A cobrança continua valendo.'));
    expect(fechar).not.toHaveBeenCalled();
  });

  it('UC-COB-34 sem a permissão não há botão de cancelar; sem banco que se consulte, não há nenhum', () => {
    abrir({}, false);
    expect(screen.getByRole('button', { name: 'Consultar' })).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Cancelar boleto' })).toBeNull();
    cleanup();
    abrir({ no_banco: false, pode_cancelar: false });
    expect(screen.queryByRole('button', { name: 'Consultar' })).toBeNull();
  });

  it('UC-COB-36 o detalhe mostra o nome da conta destino', () => {
    abrir();
    expect(screen.getByText('Conta do C6')).toBeTruthy();
  });
});
