// Multa e juros ao receber na ficha da cliente e no pagamento da venda. Servidor: tests/Feature/Domain/Loja/JurosNaFichaENaVendaTest.php.
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

let props: Record<string, unknown> = {};
vi.mock('@inertiajs/react', () => ({ router: { reload: vi.fn(), visit: vi.fn() }, usePage: () => ({ props }), Link: 'a' }));

import ReceberDividaDialog from '@/Pages/Cliente/_show/ReceberDividaDialog';
import QuickPaymentPopover from '@/Pages/Sells/_components/QuickPaymentPopover';

const DEVIDO = { principal: 100, multa: 2, juros: 10.67, total: 112.67, pode_dispensar: true, formas: { cash: 'Dinheiro', card: 'Cartão' },
  parcelas: [{ vencimento: '2026-11-14', principal: 100, dias: 40, multa: 2, juros: 10.67, total: 112.67 }] };
const servidor = (get: unknown, post: unknown = { success: true }, status = 200) => vi.fn((_url: string, o?: RequestInit) =>
  Promise.resolve({ ok: o?.method === 'POST' ? status < 300 : get !== null, status, json: () => Promise.resolve(o?.method === 'POST' ? post : get) }));
const enviado = (f: ReturnType<typeof servidor>) => JSON.parse(f.mock.calls.find((c) => c[1]?.method === 'POST')![1]!.body as string);
afterEach(() => { cleanup(); vi.unstubAllGlobals(); props = {}; });

describe('Receber com multa e juros', () => {
  it('UC-JUROF-01 · a ficha mostra a conta, propõe o total e envia uma vez só', async () => {
    const f = servidor(DEVIDO);
    vi.stubGlobal('fetch', f);
    const ok = vi.fn();
    render(<ReceberDividaDialog contactId={7} contactName="Ana" onClose={vi.fn()} onSuccess={ok} />);
    expect((await screen.findByTestId('multa-e-juros')).textContent).toMatch(/há 40 dias: R\$\s100,00 \+ R\$\s2,00 de multa \+ R\$\s10,67 de juros/);
    expect((screen.getByLabelText('Valor (R$)') as HTMLInputElement).value).toBe('112,67');
    const botao = screen.getByRole('button', { name: 'Receber' });
    fireEvent.click(botao);
    fireEvent.click(botao);
    await waitFor(() => expect(ok).toHaveBeenCalledTimes(1));
    expect(f.mock.calls.filter((c) => c[1]?.method === 'POST')).toHaveLength(1);
    expect(enviado(f)).toMatchObject({ contact_id: 7, due_payment_type: 'sell', amount: '112.67', method: 'cash' });
    expect(enviado(f)).not.toHaveProperty('dispensar_acrescimo');
  });

  it('UC-JUROF-02 · dispensar troca o valor pelo principal; a recusa do servidor aparece', async () => {
    const f = servidor(DEVIDO, { success: false, msg: 'O valor não cobre a multa.' }, 422);
    vi.stubGlobal('fetch', f);
    render(<ReceberDividaDialog contactId={7} contactName="Ana" onClose={vi.fn()} onSuccess={vi.fn()} />);
    fireEvent.click(await screen.findByRole('checkbox'));
    expect((screen.getByLabelText('Valor (R$)') as HTMLInputElement).value).toBe('100,00');
    fireEvent.click(screen.getByRole('button', { name: 'Receber' }));
    expect((await screen.findByRole('alert')).textContent).toBe('O valor não cobre a multa.');
    expect(enviado(f)).toMatchObject({ amount: '100.00', dispensar_acrescimo: 1 });
  });

  it('UC-JUROF-03 · sem permissão não há dispensa; na venda, o valor só muda com a chave ligada', async () => {
    const f = servidor({ ...DEVIDO, pode_dispensar: false });
    vi.stubGlobal('fetch', f);
    const janela = () => <QuickPaymentPopover saleId={5} invoiceNo="0005" dueAmount={100} onSuccess={vi.fn()} trigger={<button type="button">pagar</button>} />;
    render(janela());
    fireEvent.click(screen.getByText('pagar'));
    expect(((await screen.findByLabelText('Valor')) as HTMLInputElement).value).toBe('100.00');
    expect(f).not.toHaveBeenCalled();
    cleanup();

    props = { cobraAtraso: true };
    render(janela());
    fireEvent.click(screen.getByText('pagar'));
    await waitFor(() => expect((screen.getByLabelText('Valor') as HTMLInputElement).value).toBe('112.67'));
    expect(String(f.mock.calls[0]![0])).toMatch(/^\/sells\/5\/a-receber\?em=\d{4}-\d{2}-\d{2}$/);
    expect(screen.queryByRole('checkbox')).toBeNull();
  });
});
