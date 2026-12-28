// @covers-us US-ASSOC-024
/** "Marcar como pago" (UC-ASSOCV-07): o mês que vem só entra por escolha, e o clique repetido não envia de novo. */
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen } from '@testing-library/react';

const post = vi.fn();
vi.mock('@inertiajs/react', () => ({ router: { post: (...a: unknown[]) => post(...a) } }));

import { ReceberMensalidade } from '../../Modules/Associacoes/Resources/js/Pages/Associacoes/_components/ReceberMensalidade';
import { resumoDoRecebimento } from '../../Modules/Associacoes/Resources/js/Pages/Associacoes/_components/receber-mensalidade';

const proxima = { id: 71, vencimento: '2027-02-05', valor: 30 };
beforeEach(() => post.mockReset());

describe('receber mensalidade', () => {
  it('quem deve: envia sem adiantar e trava no segundo clique', () => {
    render(<ReceberMensalidade quem={[{ id: 7, nome: 'Pessoa Fixture', proxima: null }]} fechar={vi.fn()} />);
    const b = screen.getByRole('button', { name: 'Registrar recebimento' });
    fireEvent.click(b);
    fireEvent.click(b);
    expect(post).toHaveBeenCalledTimes(1);
    expect(post.mock.calls[0]![1]).toEqual({ acao: 'pagar', associadas: [7], meio: 'pix' });
  });

  it('quem não deve nada: a tela diz qual é a mensalidade e manda o título exato', () => {
    render(<ReceberMensalidade quem={[{ id: 7, nome: 'Pessoa Fixture', proxima }]} fechar={vi.fn()} />);
    expect(screen.getByText(/05\/02\/2027/)).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Receber adiantado' }));
    expect(post.mock.calls[0]![1]).toEqual({ acao: 'pagar', associadas: [7], meio: 'pix', adiantar: [71] });
  });

  it('seleção misturada: baixa quem deve e avisa quem fica de fora', () => {
    const r = resumoDoRecebimento([{ id: 1, nome: 'A', proxima: null }, { id: 2, nome: 'B', proxima }]);
    expect(r.adiantado).toBe(false);
    expect(r.texto).toContain('1 da seleção não deve nada e fica de fora');
  });
});
