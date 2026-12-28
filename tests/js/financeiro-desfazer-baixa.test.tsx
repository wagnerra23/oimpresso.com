// UC-FUNI-35 · desfazer o recebimento: pede o motivo e manda para a rota da conta, uma vez, só depois do motivo escrito.
// @covers-us US-FIN-104
// Comando local: npx vitest run tests/js/financeiro-desfazer-baixa.test.tsx
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { useState } from 'react';

const post = vi.fn();
vi.mock('@inertiajs/react', () => ({
  useForm: (inicial: Record<string, unknown>) => {
    // eslint-disable-next-line react-hooks/rules-of-hooks
    const [data, setDataState] = useState(inicial);
    return { data, setData: (k: string, v: unknown) => setDataState((d) => ({ ...d, [k]: v })), errors: {}, processing: false, post: (url: string) => post(url, data) };
  },
}));

import { FinDesfazerSheet } from '@/Pages/Financeiro/Unificado/_components/FinDesfazerSheet';

afterEach(() => { cleanup(); post.mockReset(); });

describe('UC-FUNI-35 · desfazer recebimento ou pagamento', () => {
  it('UC-FUNI-35 · só envia com o motivo escrito, para a conta certa', () => {
    render(<FinDesfazerSheet id={42} contraparte="Cliente Alfa" valor={100} recebimento onClose={() => {}} />);
    const botao = screen.getByRole('button', { name: 'Desfazer recebimento' });
    expect((botao as HTMLButtonElement).disabled).toBe(true);
    fireEvent.change(screen.getByLabelText(/Motivo/), { target: { value: 'Conta errada' } });
    fireEvent.click(botao);
    expect(post).toHaveBeenCalledTimes(1);
    expect(post).toHaveBeenCalledWith('/financeiro/unificado/42/estornar', { motivo: 'Conta errada' });
  });

  it('UC-FUNI-35 · na conta a pagar o texto fala de pagamento', () => {
    render(<FinDesfazerSheet id={7} contraparte="Fornecedor Beta" valor={50} recebimento={false} onClose={() => {}} />);
    expect(screen.getByRole('heading', { name: 'Desfazer pagamento' })).toBeTruthy();
  });
});
