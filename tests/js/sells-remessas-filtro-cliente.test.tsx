// @covers-us US-SELL-085
// 2026-12-18 — filtro "Cliente" da tela Remessas busca no servidor (UC-REM-08).
//
// Antes o filtro recebia a lista inteira de clientes (`filters.customers`) e o navegador travava
// desenhando todas as opções no Select: em produção, 12.880 clientes e 19,7 s de thread presa.
// O que este teste prova: (1) a tela não consome mais a lista inteira; (2) o filtro não busca
// nada até a pessoa digitar 2 letras; (3) digitar busca em `/shipments/clientes?q=` e escolher
// um cliente entrega id e nome; (4) "Todos" limpa o filtro.
// O que NÃO prova: o tempo de render no navegador real (medido à parte, com a Performance API).

import { readFileSync } from 'node:fs';
import { describe, it, expect, vi, afterEach, beforeEach } from 'vitest';
import { render, screen, cleanup, waitFor, fireEvent } from '@testing-library/react';
import FiltroCliente from '@/Pages/Sells/Shipments/_components/FiltroCliente';

const URL_BUSCA = '/shipments/clientes';

let chamadas: string[] = [];

beforeEach(() => {
  chamadas = [];
  vi.stubGlobal('fetch', vi.fn(async (url: string) => {
    chamadas.push(String(url));
    return new Response(JSON.stringify({ clientes: [{ id: 7, nome: 'Maria Souza' }, { id: 9, nome: 'Mariana Lima' }] }), {
      status: 200, headers: { 'Content-Type': 'application/json' },
    });
  }));
});
afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

function abrir() {
  fireEvent.click(screen.getByRole('combobox', { name: 'Cliente' }));
  return screen.getByPlaceholderText('Buscar cliente por nome ou código…');
}

describe('Remessas · filtro Cliente com busca no servidor', () => {
  it('UC-REM-08 · a tela não recebe nem desenha a lista inteira de clientes', () => {
    const tela = readFileSync('resources/js/Pages/Sells/Shipments/Index.tsx', 'utf8');
    expect(tela).not.toContain('filters.customers');
    expect(tela).toContain('<FiltroCliente');
  });

  it('UC-REM-08 · sem digitar, não busca e mostra a dica', async () => {
    render(<FiltroCliente url={URL_BUSCA} valor={null} onChange={() => {}} />);
    expect(screen.getByRole('combobox', { name: 'Cliente' }).textContent).toContain('Todos');
    const campo = abrir();
    fireEvent.change(campo, { target: { value: 'M' } });
    await new Promise((r) => setTimeout(r, 400));
    expect(chamadas).toEqual([]);
    expect(screen.getByText('Digite ao menos 2 letras do nome ou o código.')).toBeTruthy();
  });

  it('UC-REM-08 · digitar busca no servidor e escolher entrega o cliente', async () => {
    const onChange = vi.fn();
    render(<FiltroCliente url={URL_BUSCA} valor={null} onChange={onChange} />);
    const campo = abrir();
    fireEvent.change(campo, { target: { value: 'mar' } });
    const item = await screen.findByText('Mariana Lima', {}, { timeout: 2000 });
    expect(chamadas).toEqual([`${URL_BUSCA}?q=mar`]);
    fireEvent.click(item);
    expect(onChange).toHaveBeenCalledWith({ id: 9, nome: 'Mariana Lima' });
  });

  it('UC-REM-08 · com cliente escolhido, mostra o nome e "Todos" limpa', async () => {
    const onChange = vi.fn();
    render(<FiltroCliente url={URL_BUSCA} valor={{ id: 7, nome: 'Maria Souza' }} onChange={onChange} />);
    expect(screen.getByRole('combobox', { name: 'Cliente' }).textContent).toContain('Maria Souza');
    abrir();
    fireEvent.click(screen.getByText('Todos'));
    await waitFor(() => expect(onChange).toHaveBeenCalledWith(null));
  });
});
