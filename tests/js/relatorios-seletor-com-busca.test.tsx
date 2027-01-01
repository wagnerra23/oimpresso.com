// UC-RIT-09, UC-RVP-11, UC-RPV-12, UC-RPC-11, UC-RCP-07, UC-RCT-06 e UC-RIM-09 · casos.md de cada tela em resources/js/Pages/Relatorios.
import { readFileSync } from 'node:fs';
import { fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { MAXIMO_NA_LISTA, SeletorComBusca } from '@/Pages/Relatorios/_shared/SeletorComBusca';

const opcoes = [{ id: 1, nome: 'João Conceição (CO0001)' }, { id: 2, nome: 'Papel Exemplo Ltda' }, ...Array.from({ length: 12_883 }, (_, i) => ({ id: i + 3, nome: `Cliente ${i + 3}` }))];
const escolher = vi.fn();
const montar = (valor = '') => render(<SeletorComBusca rotulo="Cliente" todos="Todos os clientes" opcoes={opcoes} valor={valor} escolher={escolher} />);
const abrir = () => fireEvent.click(screen.getByRole('combobox', { name: 'Cliente' }));
const buscar = (texto: string) => fireEvent.change(screen.getByPlaceholderText('Digite para buscar'), { target: { value: texto } });
const nomes = () => screen.getAllByRole('option').map(o => o.textContent);

beforeEach(() => escolher.mockReset());

describe('Filtro de lista grande', () => {
  it('fechado não monta opção nenhuma; aberto mostra só os primeiros e diz quantos há', () => {
    montar();
    expect(screen.queryAllByRole('option')).toHaveLength(0);
    abrir();
    expect(screen.getAllByRole('option')).toHaveLength(MAXIMO_NA_LISTA + 1);
    expect(nomes()[0]).toBe('Todos os clientes');
    expect(screen.getByRole('status').textContent).toBe('Mostrando 50 de 12.885. Digite para achar os outros.');
  });

  it('acha sem acento, por qualquer parte e em qualquer ordem, também quem está no fim da lista', () => {
    montar();
    abrir();
    buscar('conceicao joao');
    expect(nomes()).toEqual(['João Conceição (CO0001)']);
    buscar('12885');
    expect(nomes()).toEqual(['Cliente 12885']);
    fireEvent.click(screen.getByRole('option', { name: 'Cliente 12885' }));
    expect(escolher.mock.calls).toEqual([['12885']]);
    expect(screen.queryAllByRole('option')).toHaveLength(0);
  });

  it('Enter escolhe o achado; sem achado, diz o que fazer', () => {
    montar();
    abrir();
    buscar('papel');
    fireEvent.keyDown(screen.getByPlaceholderText('Digite para buscar'), { key: 'Enter' });
    expect(escolher.mock.calls).toEqual([['2']]);
    abrir();
    buscar('zzqxv');
    expect(screen.queryAllByRole('option')).toHaveLength(0);
    expect(screen.getByRole('status').textContent).toContain('Nada encontrado');
  });

  it('mostra o escolhido, volta para todos e não consulta de novo quando nada muda', () => {
    montar('2');
    expect(screen.getByRole('combobox', { name: 'Cliente' }).textContent).toBe('Papel Exemplo Ltda');
    abrir();
    buscar('papel');
    fireEvent.click(screen.getByRole('option', { name: 'Papel Exemplo Ltda' }));
    expect(escolher).not.toHaveBeenCalled();
    abrir();
    fireEvent.click(screen.getByRole('option', { name: 'Todos os clientes' }));
    expect(escolher.mock.calls).toEqual([['']]);
  });

  it.each([
    ['UC-RIT-09', 'Itens/Index.tsx', 'clientes', 'customer_id'], ['UC-RIT-09', 'Itens/Index.tsx', 'fornecedores', 'supplier_id'],
    ['UC-RVP-11', '_shared/FiltrosVendas.tsx', 'clientes', 'customer_id'], ['UC-RPV-12', 'PagamentosVenda/Index.tsx', 'clientes', 'supplier_id'],
    ['UC-RPC-11', 'PagamentosCompra/Index.tsx', 'fornecedores', 'supplier_id'], ['UC-RCP-07', 'ComprasProduto/Index.tsx', 'fornecedores', 'supplier_id'],
    ['UC-RCT-06', 'Contatos/Index.tsx', 'contatos', 'contact_id'], ['UC-RIM-09', 'Impostos/Index.tsx', 'contatos', 'contact_id'],
  ])('%s · %s usa a busca em %s', (_uc, arquivo, lista, campo) => {
    const fonte = readFileSync(`resources/js/Pages/Relatorios/${arquivo}`, 'utf8');
    expect(fonte).toMatch(new RegExp(`<SeletorComBusca [^>]*opcoes=\\{${lista}\\} valor=\\{filtros\\.${campo}\\}`));
  });
});
