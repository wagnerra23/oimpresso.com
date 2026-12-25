import { describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen } from '@testing-library/react';

vi.mock('@/Components/ui/select', () => ({
  Select: ({ value, onValueChange, children }: { value: string; onValueChange: (v: string) => void; children: React.ReactNode }) => <select aria-label="Pessoa" value={value} onChange={(e) => onValueChange(e.target.value)}><option value="">-</option>{children}</select>,
  SelectTrigger: () => null, SelectValue: () => null, SelectContent: ({ children }: { children: React.ReactNode }) => <>{children}</>,
  SelectItem: ({ value, children }: { value: string; children: React.ReactNode }) => <option value={value}>{children}</option>,
}));

import { OQueVe } from '@/Pages/Seguranca/_components/OQueVe';

const p = (id: number, nome: string) => ({ id, nome, usuario: nome, ativo: true, valido_ate: null, segundo_fator: false, parada: false });
const pessoas = [p(1, 'Lia'), p(2, 'Caio'), p(3, 'Nina')];

describe('UC-SEGU-39 · o que cada pessoa vê', () => {
  it('marca a equipe e o centro e manda os dois; a própria pessoa não entra na equipe', () => {
    const agir = vi.fn(async () => {});
    render(<OQueVe pessoas={pessoas} alcances={{ equipe: { 1: [2] }, centro: {}, centros: [{ id: 9, nome: 'Produção' }] }} agir={agir} />);
    expect(screen.queryByText('Equipe')).toBeNull();
    fireEvent.change(screen.getByLabelText('Pessoa'), { target: { value: '1' } });
    expect(screen.queryByRole('checkbox', { name: 'Lia' })).toBeNull();
    expect(screen.getByRole('checkbox', { name: 'Caio' }).getAttribute('data-state')).toBe('checked');
    fireEvent.click(screen.getByRole('checkbox', { name: 'Nina' }));
    fireEvent.click(screen.getByRole('checkbox', { name: 'Produção' }));
    fireEvent.click(screen.getByText('Salvar o que vê'));
    expect(agir).toHaveBeenCalledWith('/seguranca/pessoas/1/alcance', 'PUT', { equipe: [2, 3], centros: [9] }, ['alcances']);
  });

  it('sem centro de custo cadastrado, só a equipe aparece', () => {
    render(<OQueVe pessoas={pessoas} alcances={{ equipe: {}, centro: {}, centros: [] }} agir={vi.fn(async () => {})} />);
    fireEvent.change(screen.getByLabelText('Pessoa'), { target: { value: '2' } });
    expect(screen.queryByText('Centros de custo')).toBeNull();
  });
});
