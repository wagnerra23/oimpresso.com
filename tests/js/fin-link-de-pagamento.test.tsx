/** Link para o cliente pagar a parcela. Servidor: PagarParcelaPeloLinkTest.php (UC-VLOJ-376 a 378). */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';

const enviarJson = vi.fn();
vi.mock('@/Lib/enviarJson', () => ({ enviarJson: (...a: unknown[]) => enviarJson(...a) }));
import FinLinkDePagamento from '@/Pages/Financeiro/Unificado/_components/FinLinkDePagamento';

afterEach(() => { cleanup(); enviarJson.mockReset(); });

describe('Link para pagar', () => {
  it('UC-FBT-LINK-01 · mostra a mensagem pronta e a validade; recusado, mostra o motivo', async () => {
    enviarJson.mockResolvedValueOnce({ ok: true, dados: { url: 'https://x/pagar/abc', expira_em: '2027-01-23T10:00:00', mensagem: 'Oi, Ana! https://x/pagar/abc', celular: '48999990000' }, erros: {} });
    const { unmount } = render(<FinLinkDePagamento titulo={{ id: 5, contraparte: 'Ana' }} />);
    fireEvent.click(screen.getByText('Link para pagar'));
    expect(await screen.findByText('Oi, Ana! https://x/pagar/abc')).toBeTruthy();
    expect(enviarJson).toHaveBeenCalledWith('/financeiro/unificado/5/link-pagamento', {});
    expect(screen.getByText(/Vale até 23\/01\/2027/)).toBeTruthy();
    expect(screen.getByText('Abrir no WhatsApp').closest('a')?.getAttribute('href')).toContain('wa.me/5548999990000');
    unmount();
    enviarJson.mockResolvedValueOnce({ ok: false, dados: null, erros: { geral: 'Este título não tem valor em aberto.' } });
    render(<FinLinkDePagamento titulo={{ id: 5, contraparte: 'Ana' }} />);
    fireEvent.click(screen.getByText('Link para pagar'));
    expect((await screen.findByRole('alert')).textContent).toBe('Este título não tem valor em aberto.');
  });
});
