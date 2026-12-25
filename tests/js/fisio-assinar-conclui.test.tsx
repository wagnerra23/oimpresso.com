// UC-FAG-06: assinar a evolução ou a avaliação avisa, antes, que a sessão de hoje se conclui junto.
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', async (orig) => ({
  ...(await orig<typeof import('@inertiajs/react')>()),
  useForm: () => ({ data: { body: {} }, setData: vi.fn(), errors: {}, processing: false, transform: vi.fn(), post: vi.fn(), reset: vi.fn() }),
}));

import { NovoRegistro } from '@/../../Modules/Fisio/Resources/js/Pages/Fisio/Pacientes/Show';

afterEach(cleanup);
const base = { pacienteId: 3, crefito: 'CREFITO-10/000000-F', corrigindo: null, onPronto: vi.fn(), cif: [] };

describe('assinar o registro', () => {
  it('UC-FAG-06 · com uma sessão aberta hoje, a tela diz qual se conclui junto; sem ela, não diz nada', () => {
    const { rerender } = render(<NovoRegistro {...base} sessaoAberta="09:00" />);
    expect(screen.getByText(/A sessão das 09:00 é concluída junto\./)).toBeTruthy();
    fireEvent.click(screen.getByRole('radio', { name: 'Avaliação' }));
    expect(screen.getByText(/A sessão das 09:00 é concluída junto\./)).toBeTruthy();
    rerender(<NovoRegistro {...base} sessaoAberta={null} />);
    expect(screen.queryByText(/concluída junto/)).toBeNull();
  });
});
