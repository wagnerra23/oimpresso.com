// UC-FNFE-125 · quadro "Corrigir e enviar de novo" · UC-FSPED-18 · "Conferir com as notas"
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({ router: { reload: vi.fn() } }));

import ConferirSped from '@/Pages/Fiscal/_components/ConferirSped';
import CorrigirRecusa from '@/Pages/Fiscal/_components/CorrigirRecusa';

const resposta = (status: number, corpo: object) => ({ ok: status < 400, status, json: async () => corpo });
const previa = { cliente: 'Cliente de Teste', ie: '251040852', fonte: 'Cadastro de contribuintes da SEFAZ de SC', mudancas: [{ campo: 'Inscrição estadual', de: '', para: '251040852' }] };

afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

describe('UC-FNFE-125 · corrigir a recusa', () => {
  it('não aparece em outra recusa', () => {
    const { container } = render(<CorrigirRecusa emissaoId={1} cstat={778} />);
    expect(container.innerHTML).toBe('');
  });

  it('mostra o que muda antes de enviar, e só envia no segundo clique', async () => {
    const pedidos: string[] = [];
    vi.stubGlobal('fetch', vi.fn(async (_u: string, o: RequestInit) => {
      pedidos.push(o.method ?? 'GET');
      return o.method === 'POST' ? resposta(200, { ok: true, numero: 6, motivo: '100' }) : resposta(200, previa);
    }));
    render(<CorrigirRecusa emissaoId={1} cstat={232} />);
    fireEvent.click(screen.getByRole('button', { name: 'Buscar a inscrição na SEFAZ' }));
    const enviar = await screen.findByRole('button', { name: 'Corrigir o cliente e enviar' });
    expect(screen.getByText(/vazio → 251040852/)).toBeTruthy();
    expect(pedidos).toEqual(['GET']);
    fireEvent.click(enviar);
    await waitFor(() => expect(screen.getByRole('status').textContent).toBe('Cliente corrigido e nota 6 autorizada.'));
    expect(pedidos).toEqual(['GET', 'POST']);
  });

  it('com a função desligada, o quadro some', async () => {
    vi.stubGlobal('fetch', vi.fn(async () => resposta(404, {})));
    const { container } = render(<CorrigirRecusa emissaoId={1} cstat={805} />);
    fireEvent.click(screen.getByRole('button'));
    await waitFor(() => expect(container.innerHTML).toBe(''));
  });
});

describe('UC-FSPED-18 · conferir com as notas', () => {
  it('lista a nota e o campo que não batem', async () => {
    vi.stubGlobal('fetch', vi.fn(async () => resposta(200, { notas: 2, no_sped: 2, diferencas: [{ nota: 'NF-e 52, série 1', chave: 'x', problema: 'Valor diferente', campos: [{ campo: 'ICMS', nota: 17, sped: 0 }] }] })));
    render(<ConferirSped mesIso="2026-11" rotulo="novembro/2026" />);
    fireEvent.click(screen.getByRole('button', { name: 'Conferir com as notas' }));
    await waitFor(() => expect(screen.getByText('NF-e 52, série 1')).toBeTruthy());
    expect(screen.getByText(/ICMS: nota/).textContent).toContain('17,00');
  });
});
