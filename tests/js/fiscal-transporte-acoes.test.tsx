// UC-FTX-32 — os botões seguem a situação do documento, e nada vai à SEFAZ sem a confirmação que diz o que acontece.
import { fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const post = vi.fn();
vi.mock('@inertiajs/react', async () => {
  const { useState } = await import('react');
  return {
    useForm: (inicial: Record<string, unknown>) => {
      const [data, set] = useState(inicial);
      return { data, setData: (k: string, v: unknown) => set((d) => ({ ...d, [k]: v })), errors: {}, processing: false, post: (url: string) => post(url, data) };
    },
  };
});

import TransporteAcoes from '@/Pages/Fiscal/_components/TransporteAcoes';

const doc = { id: 7, tipo: 'mdfe' as const, nome: 'MDF-e 3', status: 'rascunho', arquivo: false, cidadeFim: 'CURITIBA', ufFim: 'PR' };

describe('UC-FTX-32 · ações do transporte', () => {
  beforeEach(() => post.mockClear());

  it('rascunho só transmite, depois da confirmação que avisa que é teste', () => {
    render(<TransporteAcoes doc={doc} podeAgir producao={false} />);
    expect(screen.queryByText('Encerrar')).toBeNull();
    fireEvent.click(screen.getByText('Transmitir'));
    expect(post).not.toHaveBeenCalled();
    expect(screen.getByText(/ambiente de teste da SEFAZ. Não tem validade fiscal/)).toBeTruthy();
    fireEvent.click(screen.getAllByText('Transmitir').at(-1)!);
    expect(post).toHaveBeenCalledWith('/fiscal/transporte/mdfe/7/transmitir', expect.anything());
  });

  it('autorizado encerra na cidade de descarga e só cancela com motivo', () => {
    render(<TransporteAcoes doc={{ ...doc, status: 'autorizado', arquivo: true }} podeAgir producao={false} />);
    expect(screen.queryByText('Transmitir')).toBeNull();
    expect(screen.getByText('DAMDFE').getAttribute('href')).toBe('/fiscal/transporte/mdfe/7/pdf');
    fireEvent.click(screen.getByText('Encerrar'));
    fireEvent.click(screen.getAllByText('Encerrar').at(-1)!);
    expect(post).toHaveBeenCalledWith('/fiscal/transporte/mdfe/7/encerrar', expect.objectContaining({ municipio: 'CURITIBA', uf: 'PR' }));
    fireEvent.click(screen.getByText('Voltar'));
    fireEvent.click(screen.getByText('Cancelar'));
    expect((screen.getAllByText('Cancelar').at(-1) as HTMLButtonElement).disabled).toBe(true);
  });

  it('sem permissão, ou encerrado, não aparece botão', () => {
    const { rerender } = render(<TransporteAcoes doc={doc} podeAgir={false} producao={false} />);
    expect(screen.queryByRole('button')).toBeNull();
    rerender(<TransporteAcoes doc={{ ...doc, status: 'encerrado' }} podeAgir producao={false} />);
    expect(screen.queryByRole('button')).toBeNull();
  });
});
