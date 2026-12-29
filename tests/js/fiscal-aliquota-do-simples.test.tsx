/**
 * Confirmação da alíquota do Simples no card NFS-e de Fiscal › Configuração.
 *
 * @covers-us US-NFSE-026 — UC-FCFG-36
 */
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import AliquotaDoSimples from '../../resources/js/Pages/Fiscal/_components/AliquotaDoSimples';

afterEach(cleanup);

describe('UC-FCFG-36 · alíquota do Simples provisória ou confirmada', () => {
  it('mudar o número desmarca a confirmação do número antigo', () => {
    const onChange = vi.fn();
    render(<AliquotaDoSimples valor="6.00" confirmada confirmadaEm="28/12/2026" onChange={onChange} />);
    expect(screen.getByText('Confirmada em 28/12/2026.')).toBeTruthy();

    fireEvent.change(screen.getByLabelText('Alíquota efetiva do Simples (%)'), { target: { value: '7,5' } });
    expect(onChange).toHaveBeenCalledWith('7.5', false);
  });

  it('marcar confirma o número que está no campo, e sem confirmar a tela diz que é provisório', () => {
    const onChange = vi.fn();
    render(<AliquotaDoSimples valor="6.00" confirmada={false} confirmadaEm={null} onChange={onChange} />);
    expect(screen.getByText(/provisório e a produção fica bloqueada/)).toBeTruthy();

    fireEvent.click(screen.getByRole('checkbox'));
    expect(onChange).toHaveBeenCalledWith('6.00', true);
  });

  it('sem alíquota não há o que confirmar', () => {
    render(<AliquotaDoSimples valor="" confirmada={false} confirmadaEm={null} onChange={() => {}} />);
    expect((screen.getByRole('checkbox') as HTMLButtonElement).disabled).toBe(true);
  });
});
