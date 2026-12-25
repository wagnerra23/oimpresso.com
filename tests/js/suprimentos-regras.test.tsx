// @covers-us US-ESTOQUE-015
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import RegrasDaEmpresa, { type EmpresaComRegras } from '@/Pages/Suprimentos/_components/RegrasDaEmpresa';

const empresa = (valores: Record<string, boolean | number> = {}): EmpresaComRegras => ({
  id: 98, nome: 'Empresa Exemplo', mudou_em: null,
  regras: [
    { chave: 'trilha_de_compras', efeito: 'Trilha de quem pediu', valor: valores.trilha_de_compras ?? null, campo: null, motivo: null, aviso: null },
    { chave: 'custo_so_para_quem_ve', efeito: 'Quem não tem a permissão deixa de receber o custo', valor: null, campo: null, motivo: 'Pessoa Do Depósito lançou ajuste.', aviso: null },
    { chave: 'periodo_fechado_ate', efeito: 'Fecha o mês', valor: valores.periodo_fechado_ate ?? null, campo: { rotulo: 'Fechado até', tipo: 'data', obrigatorio: true }, motivo: null, aviso: null },
  ],
});
const responder = (status: number, corpo: unknown) => {
  const f = vi.fn().mockResolvedValue({ ok: status < 400, status, json: async () => corpo });
  vi.stubGlobal('fetch', f);
  return f;
};
const chave = (nome: RegExp) => screen.getByRole('switch', { name: nome }) as HTMLButtonElement;

afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

describe('UC-SUPRI-57 a 59 · Regras por empresa', () => {
  it('liga uma regra e mostra quantas estão ligadas; a que tiraria algo de alguém não deixa ligar', async () => {
    const f = responder(200, { empresa: empresa({ trilha_de_compras: true }) });
    render(<RegrasDaEmpresa inicial={empresa()} />);
    expect(chave(/deixa de receber o custo/).disabled).toBe(true);
    expect(screen.getByText(/Pessoa Do Depósito/)).toBeTruthy();
    fireEvent.click(chave(/Trilha/));
    await waitFor(() => expect(screen.getByText('1 de 3 ligadas')).toBeTruthy());
    expect(f.mock.calls[0]![0]).toBe('/suprimentos/regras/98');
    expect(JSON.parse(f.mock.calls[0]![1].body)).toEqual({ regra: 'trilha_de_compras', ligar: true });
  });

  it('a data vai como número, e sem ela a regra não liga', async () => {
    const f = responder(200, { empresa: empresa({ periodo_fechado_ate: 20261130 }) });
    render(<RegrasDaEmpresa inicial={empresa()} />);
    expect(chave(/Fecha o mês/).disabled).toBe(true);
    fireEvent.change(screen.getByLabelText('Fechado até'), { target: { value: '2026-11-30' } });
    fireEvent.click(chave(/Fecha o mês/));
    await waitFor(() => expect((screen.getByLabelText('Fechado até') as HTMLInputElement).value).toBe('2026-11-30'));
    expect(JSON.parse(f.mock.calls[0]![1].body)).toEqual({ regra: 'periodo_fechado_ate', ligar: true, valor: 20261130 });
  });

  it('a recusa do servidor aparece e nada muda; o campo de busca acha sem acento', async () => {
    responder(422, { message: 'Dê antes a permissão a quem precisa dele.' });
    render(<RegrasDaEmpresa inicial={empresa()} />);
    fireEvent.click(chave(/Trilha/));
    expect((await screen.findByRole('alert')).textContent).toContain('Dê antes a permissão');
    expect(screen.getByText('Tudo desligado')).toBeTruthy();
    fireEvent.change(screen.getByLabelText(/Achar uma regra/), { target: { value: 'mes' } });
    expect(screen.getAllByRole('switch')).toHaveLength(1);
  });
});
