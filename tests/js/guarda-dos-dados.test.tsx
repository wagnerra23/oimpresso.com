import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen } from '@testing-library/react';

const router = vi.hoisted(() => ({ post: vi.fn(), delete: vi.fn(), get: vi.fn(), reload: vi.fn() }));
vi.mock('@inertiajs/react', async (o) => ({ ...(await o<object>()), router }));

import { Encerradas, type Encerrada } from '../../Modules/Superadmin/Resources/js/Pages/superadmin/Assinaturas/Index';

const base: Encerrada = { id: 7, empresa: 'Empresa Que Saiu', fim: '2030-12-31', ate: '2031-03-31', venceu: true, apagar_em: null, apagado_em: null };

describe('UC-SAASS-25 · contratos encerrados', () => {
  beforeEach(() => { router.post.mockClear(); router.delete.mockClear(); });

  it('vencido o prazo, marca digitando o nome; antes do prazo não há botão', () => {
    render(<Encerradas lista={[base, { ...base, id: 8, empresa: 'No Prazo', venceu: false }]} />);
    expect(screen.getAllByText('Apagar dados pessoais')).toHaveLength(1);
    fireEvent.click(screen.getByText('Apagar dados pessoais'));
    const marcar = screen.getByText('Marcar para apagar').closest('button') as HTMLButtonElement;
    expect(marcar.disabled).toBe(true);
    fireEvent.change(screen.getByLabelText('Digite o nome da empresa para confirmar'), { target: { value: 'Empresa Que Saiu' } });
    fireEvent.click(marcar);
    expect(router.post).toHaveBeenCalledWith('/superadmin/encerradas/7', { nome: 'Empresa Que Saiu' }, expect.anything());
  });

  it('marcada, dá para desistir; apagada, não há mais ação', () => {
    const { rerender } = render(<Encerradas lista={[{ ...base, apagar_em: '2031-04-10 09:00:00' }]} />);
    fireEvent.click(screen.getByText('Desistir'));
    expect(router.delete).toHaveBeenCalledWith('/superadmin/encerradas/7', expect.anything());
    rerender(<Encerradas lista={[{ ...base, apagar_em: '2031-04-10 09:00:00', apagado_em: '2031-04-10 09:00:00' }]} />);
    expect(screen.queryByText('Desistir')).toBeNull();
    rerender(<Encerradas lista={[]} />);
    expect(screen.queryByText('Contratos encerrados')).toBeNull();
  });
});
