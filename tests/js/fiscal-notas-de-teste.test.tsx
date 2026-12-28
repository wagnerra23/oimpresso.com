// UC-FCFG-28 · card "Notas de teste na SEFAZ" (Fiscal › Configuração)
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';

import NotasDeTeste from '@/Pages/Fiscal/_components/NotasDeTeste';

const roteiro = {
  serie: '889',
  passos: [
    { chave: 'servico', texto: 'A SEFAZ responde', resultado: null },
    { chave: 'nfe_estado', texto: 'NF-e no estado', resultado: null },
  ],
};
const resposta = (corpo: object) => ({ ok: true, status: 200, json: async () => corpo });

afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

describe('UC-FCFG-28 · notas de teste', () => {
  it('roda na ordem, um passo por vez, e mostra a resposta da SEFAZ', async () => {
    const pedidos: string[] = [];
    vi.stubGlobal('fetch', vi.fn(async (url: string) => {
      pedidos.push(url);
      return resposta(url.endsWith('servico')
        ? { ok: true, resposta: '107 Servico em Operacao', nota: null, em: '' }
        : { ok: false, resposta: '781 Emissor nao habilitado', nota: 'NF-e 1', em: '' });
    }));
    render(<NotasDeTeste roteiro={roteiro} />);
    fireEvent.click(screen.getByRole('button', { name: 'Rodar o roteiro' }));
    await waitFor(() => expect(screen.getByText(/falhou\. NF-e 1 · 781 Emissor nao habilitado/)).toBeTruthy());
    expect(screen.getByText(/deu certo\. 107/)).toBeTruthy();
    expect(pedidos).toEqual(['/fiscal/acoes/teste/servico', '/fiscal/acoes/teste/nfe_estado']);
  });

  it('sem resposta da SEFAZ, não tenta os outros passos', async () => {
    const buscar = vi.fn(async () => { throw new Error('rede'); });
    vi.stubGlobal('fetch', buscar);
    render(<NotasDeTeste roteiro={roteiro} />);
    fireEvent.click(screen.getByRole('button', { name: 'Rodar o roteiro' }));
    await waitFor(() => expect(screen.getByText(/Sem resposta do sistema/)).toBeTruthy());
    expect(buscar).toHaveBeenCalledTimes(1);
    expect(screen.getByText(/ainda não rodou/)).toBeTruthy();
  });
});
