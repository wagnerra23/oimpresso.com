/** Pix no caixa: só conclui quando o banco confirma, e oferece o Pix que ficou sem venda. Servidor: PixConfirmadoNoCaixaTest.php (UC-VLOJ-372 a 375). */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { act, cleanup, fireEvent, render, screen } from '@testing-library/react';

const enviarJson = vi.fn();
vi.mock('@/Lib/enviarJson', () => ({ enviarJson: (...a: unknown[]) => enviarJson(...a) }));
import ReceberPix from '@/Pages/Sells/_components/ReceberPix';

let pago = false;
let sobras: { id: number; valor: number; quando: string }[] = [];
const props = { valor: 80, loja: 1, cliente: 3, podeLiberar: false, onConfirmado: vi.fn(), onSemConfirmacao: vi.fn(), onFechar: vi.fn() };
const andar = (ms: number) => act(async () => { await vi.advanceTimersByTimeAsync(ms); });

beforeEach(() => {
  vi.useFakeTimers(); pago = false; sobras = [];
  vi.stubGlobal('fetch', vi.fn((url: string) => Promise.resolve({ ok: true, json: () => Promise.resolve(url.includes('sobras') ? { sobras } : { pago }) })));
  enviarJson.mockResolvedValue({ ok: true, dados: { id: 9, copia_cola: '000201' }, erros: {} });
});
afterEach(() => { cleanup(); vi.useRealTimers(); vi.unstubAllGlobals(); vi.clearAllMocks(); });

describe('Receber Pix no caixa', () => {
  it('UC-V2PIX-01 · mostra o QR, espera e confirma uma vez só', async () => {
    render(<ReceberPix {...props} />);
    await andar(10);
    expect(enviarJson).toHaveBeenCalledWith('/loja/pix-no-caixa', { valor: 80, location_id: 1, contact_id: 3 });
    expect(screen.getByRole('status').textContent).toContain('Esperando o banco');
    await andar(6100);
    expect(props.onConfirmado).not.toHaveBeenCalled();
    pago = true;
    await andar(9100);
    expect(props.onConfirmado).toHaveBeenCalledTimes(1);
    expect(props.onConfirmado).toHaveBeenCalledWith(9);
    expect(screen.queryByText(/concluir sem esperar/)).toBeNull();
  });
  it('UC-V2PIX-02 · Pix igual já recebido e sem venda é oferecido antes de cobrar outro', async () => {
    sobras = [{ id: 4, valor: 80, quando: '2026-12-24 14:02:00' }, { id: 5, valor: 50, quando: '2026-12-24 14:03:00' }];
    render(<ReceberPix {...props} podeLiberar />);
    await andar(10);
    expect(enviarJson).not.toHaveBeenCalled();
    expect(screen.getAllByText('Sim, usar este Pix')).toHaveLength(1);
    fireEvent.click(screen.getByText('Sim, usar este Pix'));
    expect(props.onConfirmado).toHaveBeenCalledWith(4);
    fireEvent.click(screen.getByText(/concluir sem esperar/));
    expect(props.onSemConfirmacao).toHaveBeenCalled();
  });
  it('UC-V2PIX-03 · o Pix de outro dia aparece com a data; o de hoje, só com a hora', async () => {
    vi.setSystemTime(new Date(2026, 11, 24, 15, 0));
    sobras = [{ id: 4, valor: 80, quando: '2026-12-21 14:02:00' }, { id: 6, valor: 80, quando: '2026-12-24 09:30:00' }];
    render(<ReceberPix {...props} />);
    await andar(10);
    expect(screen.getByText(/foi confirmado em 21\/12 às 14:02 e ficou sem venda/)).toBeTruthy();
    expect(screen.getByText(/foi confirmado às 09:30 e ficou sem venda/)).toBeTruthy();
  });
});
