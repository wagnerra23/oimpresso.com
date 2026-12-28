import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import EmpresaDasFuncoes, { type Empresa } from '@/Pages/OficinaAuto/_components/funcoes/EmpresaDasFuncoes';

const empresa = (ligadas: string[] = []): Empresa => ({
  id: 98, nome: 'Oficina Exemplo', pacote: true, pessoas: 1, os_abertas: 3, mudou_em: null,
  funcoes: [
    { chave: 'controle', efeito: 'Cancelar e reabrir', ligada: ligadas.includes('controle'), motivo: null },
    { chave: 'venda', efeito: 'Peças na venda', ligada: ligadas.includes('venda'), motivo: null },
    { chave: 'entrega', efeito: 'Conta paga antes de sair', ligada: false, motivo: 'Há 2 carros prontos com valor a receber: a entrega deles ficaria presa.' },
  ],
});
const responder = (status: number, corpo: unknown) => {
  const f = vi.fn().mockResolvedValue({ ok: status < 400, status, json: async () => corpo });
  vi.stubGlobal('fetch', f);
  return f;
};

afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

describe('UC-OFE-02 · Funções da oficina por empresa', () => {
  it('liga de uma vez só as que podem e mostra o motivo das outras', async () => {
    const f = responder(200, { empresa: empresa(['controle', 'venda']) });
    render(<EmpresaDasFuncoes inicial={empresa()} />);
    expect(screen.getByText(/ficaria presa/)).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Ligar as 2 que podem' }));
    await waitFor(() => expect(screen.getByText('2 de 3 ligadas')).toBeTruthy());
    expect(f.mock.calls[0]![0]).toBe('/oficina-auto/funcoes/98');
    expect(JSON.parse(f.mock.calls[0]![1].body)).toEqual({ ligar: ['controle', 'venda'] });
    expect(screen.queryByRole('button', { name: /que pode/ })).toBeNull();
  });

  it('uma a uma: a que travaria não deixa ligar, e a ligada pode ser desligada', async () => {
    const f = responder(200, { empresa: empresa() });
    render(<EmpresaDasFuncoes inicial={empresa(['controle'])} />);
    fireEvent.click(screen.getByRole('button', { name: 'Escolher uma a uma' }));
    expect((screen.getByRole('switch', { name: 'Entrega' }) as HTMLButtonElement).disabled).toBe(true);
    fireEvent.click(screen.getByRole('switch', { name: 'Controle da OS' }));
    await waitFor(() => expect(screen.getByText('Tudo desligado')).toBeTruthy());
    expect(JSON.parse(f.mock.calls[0]![1].body)).toEqual({ desligar: ['controle'] });
  });

  it('a recusa do servidor aparece e nada muda na tela', async () => {
    responder(422, { message: 'A função "venda" fica desligada. A empresa não tem local de estoque ativo.' });
    render(<EmpresaDasFuncoes inicial={empresa()} />);
    fireEvent.click(screen.getByRole('button', { name: 'Ligar as 2 que podem' }));
    const alerta = await screen.findByRole('alert');
    expect(within(alerta).getByText(/local de estoque/)).toBeTruthy();
    expect(screen.getByText('Tudo desligado')).toBeTruthy();
  });
});
