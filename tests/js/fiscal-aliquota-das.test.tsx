// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { useState } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';

const post = vi.fn();
vi.mock('@inertiajs/react', () => ({
  useForm: (inicial: Record<string, unknown>) => {
    const [data, setTudo] = useState(inicial);
    const setData = (c: string | Record<string, unknown>, v?: unknown) => setTudo((d) => (typeof c === 'string' ? { ...d, [c]: v } : c));
    let muda = (d: Record<string, unknown>) => d;
    return { data, setData, transform: (f: typeof muda) => { muda = f; }, post: (url: string) => post(url, muda(data)), errors: {}, processing: false };
  },
}));

import AliquotasDaDas from '@/Pages/Fiscal/_components/AliquotasDaDas';

afterEach(() => { cleanup(); post.mockClear(); });

const linhas = [
  { competencia: '2026-10', mercadoria: 7.8512, servico: null, por: 'Ana' },
  { competencia: '2026-09', mercadoria: 7.5, servico: 11, por: null },
];

describe('Alíquota do Simples por competência', () => {
  it('UC-FCFG-42 · adiciona a DAS do mês esperado, com vírgula virando ponto', () => {
    render(<AliquotasDaDas quadro={{ linhas: [], esperada: '2026-11', atrasada: false, conferencia: null }} />);
    const botao = screen.getByRole('button', { name: 'Adicionar competência' }) as HTMLButtonElement;
    expect(botao.disabled).toBe(true);
    fireEvent.change(screen.getByLabelText('Mercadoria (%)'), { target: { value: '8,25' } });
    fireEvent.click(botao);
    expect(post).toHaveBeenCalledWith('/fiscal/config/aliquota-das', { competencia: '2026-11', mercadoria: '8.25', servico: '', corrigir: false });
  });

  it('UC-FCFG-42 · avisa o mês que falta e Corrigir abre com o gravado, sem perder casas', () => {
    render(<AliquotasDaDas quadro={{ linhas, esperada: '2026-11', atrasada: true, conferencia: null }} />);
    expect(screen.getByText('A última alíquota é de 10/2026.')).toBeTruthy();
    expect(screen.getByText('Atualize com a DAS de 11/2026.')).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Corrigir 10/2026' }));
    expect((screen.getByLabelText('Mercadoria (%)') as HTMLInputElement).value).toBe('7,8512');
    fireEvent.submit(screen.getByLabelText('Mercadoria (%)').closest('form')!);
    expect(post).toHaveBeenCalledWith('/fiscal/config/aliquota-das', { competencia: '2026-10', mercadoria: '7.8512', servico: '', corrigir: true });
  });
});
