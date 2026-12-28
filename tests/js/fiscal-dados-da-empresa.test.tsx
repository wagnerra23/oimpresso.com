// UC-FCFG-31 e UC-FCFG-32: o quadro "Dados da empresa na nota".
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';

const post = vi.hoisted(() => vi.fn());
vi.mock('@inertiajs/react', async () => {
  const { useState } = await import('react');
  return {
    useForm: (inicial: Record<string, string>) => {
      const [data, set] = useState(inicial);
      return {
        data, errors: {}, processing: false, isDirty: JSON.stringify(data) !== JSON.stringify(inicial),
        setData: (a: string | Record<string, string>, v?: string) => set((d) => (typeof a === 'string' ? { ...d, [a]: v ?? '' } : a)),
        post: (url: string) => post(url, data),
      };
    },
  };
});
vi.mock('sonner', () => ({ toast: { success: vi.fn(), error: vi.fn() } }));

import DadosDaEmpresa, { type Emitente } from '@/Pages/Fiscal/_components/DadosDaEmpresa';

const vazio: Emitente = { cnpj: '', razao_social: '', ie: '', rua: '', numero: '', bairro: '', cep: '', cidade: '', uf: '', soLeitura: false, completo: false, cnpjRepetido: false };

afterEach(() => { cleanup(); vi.unstubAllGlobals(); post.mockReset(); });

describe('Dados da empresa na nota', () => {
  it('UC-FCFG-31 · busca pelo CNPJ, preenche os campos e a cidade, e só grava ao salvar', async () => {
    const fetchFalso = vi.fn().mockResolvedValue({ ok: true, json: async () => ({ razao_social: 'EMPRESA DE TESTE LTDA', rua: 'RUA B', numero: '1', bairro: 'CENTRO', cep: '88701000', cidade: 'Tubarão', uf: 'SC' }) });
    vi.stubGlobal('fetch', fetchFalso);
    render(<DadosDaEmpresa emitente={vazio} />);
    expect(screen.getByText(/não emite NF-e nem NFC-e/)).toBeTruthy();
    fireEvent.change(screen.getByLabelText('CNPJ'), { target: { value: '11222333000181' } }); // pii-allowlist (documento fictício)
    fireEvent.click(screen.getByRole('button', { name: 'Buscar pelo CNPJ' }));
    await waitFor(() => expect((screen.getByLabelText('Razão social') as HTMLInputElement).value).toBe('EMPRESA DE TESTE LTDA'));
    expect((screen.getByLabelText('CEP') as HTMLInputElement).value).toBe('88701-000');
    expect(screen.getByText('Cidade: Tubarão / SC')).toBeTruthy();
    expect(post).not.toHaveBeenCalled();
    fireEvent.click(screen.getByRole('button', { name: 'Salvar dados da empresa' }));
    expect(post).toHaveBeenCalledWith('/fiscal/config/emitente', expect.objectContaining({ cnpj: '11.222.333/0001-81', bairro: 'CENTRO' })); // pii-allowlist (documento fictício)
  });

  it('UC-FCFG-32 · dados do programa instalado: só leitura, sem buscar nem salvar', () => {
    render(<DadosDaEmpresa emitente={{ ...vazio, razao_social: 'DO PROGRAMA LTDA', soLeitura: true }} />);
    expect(screen.getByText(/vêm do programa instalado/)).toBeTruthy();
    expect((screen.getByLabelText('Razão social') as HTMLInputElement).readOnly).toBe(true);
    expect(screen.queryByRole('button')).toBeNull();
    expect(screen.queryByText(/outra empresa do sistema/)).toBeNull();
  });

  it('UC-FCFG-34 · CNPJ que está em outra empresa do sistema mostra o aviso', () => {
    render(<DadosDaEmpresa emitente={{ ...vazio, cnpjRepetido: true }} />);
    expect(screen.getByText(/outra empresa do sistema/)).toBeTruthy();
  });
});
