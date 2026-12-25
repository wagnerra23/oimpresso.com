// UC-EST-63, 64 e 65 · Manufacturing/Index — a ordem em andamento no painel: previsto contra usado, terminar uma parte,
// trocar insumo e reabrir. Cada ação só aparece na empresa que ligou a regra dela.
// @see resources/js/Pages/Estoque/Movimentacao.casos.md (UC-EST-63 a 65)
// @covers-us US-ESTOQUE-010

import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import OrdemDrawer, { type OrdemDetalhe, type OrdemResumo } from '@/Pages/Manufacturing/_components/OrdemDrawer';

const ordem = (final: number): OrdemResumo => ({
  id: 7, ref_no: 'MFG7', transaction_date: null, location_name: null, produto: 'Placa', unidade: 'un', quantidade: 10, perdidas: 0, criado_por: '', mfg_is_final: final,
});
const detalhe = (finalizada: boolean): OrdemDetalhe => ({
  id: 7, ref_no: 'MFG7', finalizada, quantidade: 10, unidade: 'un',
  linhas: [{ id: 91, nome: 'Vinil', sku: 'V1', grupo: null, quantidade: 23, unidade: 'm', custo_unitario: 1, subtotal: 23 }],
  previsto: { versao: 2, insumos: [{ variation_id: 5, nome: 'Vinil', previsto: 20, realizado: 23, diferenca_custo: 15 }, { variation_id: 6, nome: 'Tinta', previsto: 1, realizado: 1 }] },
  custo: { ingredientes: 23, extra: 0, total_hoje: 23, gravado: 23, por_unidade: 2.3 },
});
const responder = (corpo: unknown) => {
  const f = vi.fn(async () => ({ ok: true, status: 200, json: async () => corpo }) as Response);
  vi.stubGlobal('fetch', f);
  return f as unknown as ReturnType<typeof vi.fn>;
};
const LIGADAS = { andamento: true, reabrir: true };

afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
});

describe('Ordem em andamento', () => {
  it('UC-EST-63 mostra a versão da receita e quanto o uso passou do previsto', () => {
    render(<OrdemDrawer ordem={ordem(1)} detalhe={detalhe(true)} onClose={() => {}} />);
    expect(screen.getByText('Previsto e usado (receita versão 2)')).toBeTruthy();
    expect(screen.getByText(/3,000 a mais/).textContent).toMatch(/\(R\$ 15,00\)/);
    expect(screen.getByText(/A ordem gastou R\$ 15,00 a mais/)).toBeTruthy();
    expect(screen.getByText('igual')).toBeTruthy();
  });

  it('UC-EST-64 terminar parte confere o número, envia e avisa a lista; recusa do servidor fica na tela', async () => {
    const mudou = vi.fn();
    const f = responder({ success: false, msg: 'Falta insumo.' });
    render(<OrdemDrawer ordem={ordem(0)} detalhe={detalhe(false)} onClose={() => {}} acoes={LIGADAS} onMudou={mudou} />);
    fireEvent.click(screen.getByRole('button', { name: 'Terminar parte' }));
    const campo = screen.getByLabelText('Quantas já estão prontas (un)');
    fireEvent.change(campo, { target: { value: '11' } });
    fireEvent.click(screen.getByRole('button', { name: 'Terminar' }));
    expect(await screen.findByText(/até 10,00/)).toBeTruthy();
    expect(f).not.toHaveBeenCalled();

    fireEvent.change(campo, { target: { value: '2,5' } });
    fireEvent.click(screen.getByRole('button', { name: 'Terminar' }));
    expect(await screen.findByText('Falta insumo.')).toBeTruthy();
    expect(mudou).not.toHaveBeenCalled();
    expect(f.mock.calls[0][0]).toBe('/manufacturing/production/7/terminar-parte');
    expect(JSON.parse(f.mock.calls[0][1].body)).toEqual({ quantidade: 2.5 });

    responder({ success: true, msg: 'ok' });
    fireEvent.click(screen.getByRole('button', { name: 'Terminar' }));
    await waitFor(() => expect(mudou).toHaveBeenCalledTimes(1));
  });

  it('UC-EST-65 trocar insumo pede o novo antes de enviar', async () => {
    const f = responder({ success: true, msg: 'ok' });
    render(<OrdemDrawer ordem={ordem(0)} detalhe={detalhe(false)} onClose={() => {}} acoes={LIGADAS} />);
    fireEvent.click(screen.getByRole('button', { name: 'Trocar Vinil' }));
    fireEvent.click(screen.getByRole('button', { name: 'Trocar' }));
    expect(await screen.findByText('Escolha o insumo que entra no lugar.')).toBeTruthy();
    expect(f).not.toHaveBeenCalled();
  });

  it('UC-EST-64 e 65 sem a regra nada aparece; finalizada só oferece reabrir', () => {
    const { rerender } = render(<OrdemDrawer ordem={ordem(0)} detalhe={detalhe(false)} onClose={() => {}} />);
    const nomes = () => screen.getAllByRole('button').map((b) => b.getAttribute('aria-label') ?? b.textContent);
    expect(nomes()).not.toContain('Terminar parte');
    expect(nomes()).not.toContain('Trocar Vinil');
    rerender(<OrdemDrawer ordem={ordem(1)} detalhe={detalhe(true)} onClose={() => {}} acoes={LIGADAS} />);
    expect(nomes()).toContain('Reabrir ordem');
    expect(nomes()).not.toContain('Terminar parte');
    expect(nomes()).not.toContain('Trocar Vinil');
  });
});
