// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { useState } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';

const post = vi.fn();
vi.mock('@inertiajs/react', () => ({
  useForm: (inicial: Record<string, unknown>) => {
    const [data, setTudo] = useState(inicial);
    const setData = (c: string, v: unknown) => setTudo((d) => ({ ...d, [c]: v }));
    return { data, setData, post: (url: string) => post(url, data), errors: {}, processing: false, isDirty: true };
  },
}));

import FuncoesDaNota from '@/Pages/Fiscal/_components/FuncoesDaNota';

afterEach(cleanup);

describe('Funções da nota', () => {
  it('UC-FCFG-37 · anexo e receita de 12 meses aparecem com a função desligada, e salvar não liga nada', () => {
    render(<FuncoesDaNota funcoes={{
      lista: [{ chave: 'simples_2027', texto: 'Simples 2027', ligada: false }], tributosPct: 0, pedidoCampo: 'ref_no', autorizados: [],
      simplesAnexo: 'I', simplesRbt12: 0, spedAtividade: 'revenda', spedCodReceita: '', spedSaldoCredor: 0, difalCompraBase: 'dupla',
      aviso: { url: '', segredo: '' },
    }} />);
    expect(screen.getByLabelText('Anexo do Simples, conforme o contador')).toBeTruthy();
    fireEvent.change(screen.getByLabelText('Receita dos últimos 12 meses, informada pelo contador'), { target: { value: '300000' } });
    fireEvent.click(screen.getByRole('button', { name: 'Salvar funções' }));
    expect(post).toHaveBeenCalledWith('/fiscal/config/funcoes', expect.objectContaining({ ligadas: [], simples_anexo: 'I', simples_rbt12: '300000' }));
  });

  it('UC-FCFG-41 · o perfil do SPED aparece com a função do SPED desligada, abre com o gravado e vai no salvar', () => {
    post.mockClear();
    render(<FuncoesDaNota funcoes={{
      lista: [{ chave: 'sped_das_notas', texto: 'SPED das notas', ligada: false }], tributosPct: 0, pedidoCampo: 'ref_no', autorizados: [],
      simplesAnexo: 'I', simplesRbt12: 0, spedAtividade: 'revenda', spedPerfil: 'B', spedCodReceita: '', spedSaldoCredor: 0, difalCompraBase: 'dupla',
      aviso: { url: '', segredo: '' },
    }} />);
    expect(screen.getByLabelText('Perfil do SPED, conforme o contador').textContent).toContain('Perfil B');
    fireEvent.click(screen.getByRole('button', { name: 'Salvar funções' }));
    expect(post).toHaveBeenCalledWith('/fiscal/config/funcoes', expect.objectContaining({ ligadas: [], sped_perfil: 'B' }));
  });
});
