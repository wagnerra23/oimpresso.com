// A tela Consultas de estoque (US-ESTOQUE-011). O servidor é tests/Feature/Estoque/ConsultasDeEstoqueTest.php.
// Cobre UC-CEST-01 a UC-CEST-05 (Estoque/Consultas/Index.casos.md).
// @covers-us US-ESTOQUE-011

import { afterEach, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';

const { visit } = vi.hoisted(() => ({ visit: vi.fn() }));
vi.mock('@inertiajs/react', () => ({ router: { visit }, usePage: () => ({ props: {}, url: '/estoque/consultas' }) }));

import ConsultasIndex, { type ConsultasPageProps } from '@/Pages/Estoque/Consultas/Index';

afterEach(() => { cleanup(); visit.mockClear(); });

const filtros = { ver: 'situacao', local: null, busca: '', dia: '2026-12-24', lote: '', situacao: null } as const;
const linha = { variation_id: 1, location_id: 2, produto: 'Lona', sku: 'L1', unidade: 'm', local: 'Matriz', saldo: 12.5 };
const painel = {
  total: 300, valor: 25, pedidos_atrasados: 1,
  linhas: [{ ...linha, valor: 25, a_chegar: 0, prometido: 0, previsto: 12.5, cobertura: null, dias_parado: 120, situacao: 'parado' as const }],
  resumo: { valor: 1000, giro: 2.5, situacoes: { ruptura: { itens: 3, valor: 0 }, vai_faltar: { itens: 0, valor: 0 }, parado: { itens: 1, valor: 25 }, excesso: { itens: 0, valor: 0 }, normal: { itens: 9, valor: 9 } } },
};
const abrir = (extra: Partial<ConsultasPageProps>) => render(<ConsultasIndex filtros={filtros} filiais={[{ id: 2, nome: 'Matriz' }]} ver_custo dados={painel} {...extra} />);

it('UC-CEST-02 · hoje: os números do alto filtram a lista, e a lista cortada avisa', () => {
  abrir({});
  expect(screen.getByText('Parado há 120 dias')).toBeTruthy();
  expect(screen.getByText(/gira 2,5 vezes por ano · 1 pedido de compra atrasado/)).toBeTruthy();
  expect(screen.getByText(/Mostrando 1 de 300/)).toBeTruthy();
  fireEvent.click(screen.getByRole('button', { name: /^Acabou/ }));
  expect(visit.mock.calls[0]![0]).toBe('/estoque/consultas?ver=situacao&situacao=ruptura');
});

it('UC-CEST-01 · numa data: valor e planilha com os mesmos filtros; sem permissão o custo não aparece', () => {
  const dados = { total: 1, valor: 100, linhas: [{ ...linha, custo: 8, valor: 100 }] };
  const f = { ...filtros, ver: 'data', dia: '2026-11-30', busca: 'lona' } as const;
  const { rerender } = abrir({ filtros: f, dados });
  expect(screen.getByRole('link', { name: 'Planilha para o contador' }).getAttribute('href')).toBe('/estoque/consultas?ver=data&busca=lona&dia=2026-11-30&planilha=1');
  expect(screen.getByRole('columnheader', { name: 'Custo' })).toBeTruthy();
  rerender(<ConsultasIndex filtros={f} filiais={[]} ver_custo={false} dados={{ ...dados, valor: null, linhas: [{ ...linha, custo: null, valor: null }] }} />);
  expect(screen.queryByRole('columnheader', { name: 'Custo' })).toBeNull();
  expect(document.body.textContent).not.toContain('100,00');
});

it('UC-CEST-03 · lote: pede o número, avisa quando não acha e mostra o caminho', () => {
  const f = { ...filtros, ver: 'lote', lote: 'T7' } as const;
  const { rerender } = abrir({ filtros: { ...f, lote: '' }, dados: null });
  fireEvent.change(screen.getByLabelText('Número do lote'), { target: { value: ' T7 ' } });
  fireEvent.click(screen.getByRole('button', { name: 'Rastrear' }));
  expect(visit.mock.calls[0]![0]).toBe('/estoque/consultas?ver=lote&lote=T7');
  rerender(<ConsultasIndex filtros={f} filiais={[]} ver_custo dados={{ nada: true, origens: [], ordens: [], vendas: [], em_estoque: [] }} />);
  expect(screen.getByText('Nenhuma entrada com o lote T7.')).toBeTruthy();
  rerender(<ConsultasIndex filtros={f} filiais={[]} ver_custo dados={{
    origens: [{ tipo: 'purchase', referencia: 'C1', data: '2026-11-01', fornecedor: 'Tintas SA', produto: 'Tinta', quantidade: 50, unidade: 'L', local: 'Matriz', validade: null, insumos: [] }],
    ordens: [], vendas: [{ id: 1, numero: 'V9', data: '2026-12-01', cliente: 'Ana', produto: 'Placa', quantidade: 1.5, unidade: 'un' }], em_estoque: [],
  }} />);
  expect(screen.getByText('Ana')).toBeTruthy();
  expect(screen.getByText('Compra · Tintas SA · C1 · 01/11/2026 · Matriz')).toBeTruthy();
});

it('UC-CEST-04 e 05 · conferir explica cada caso; fornecedores deixa vazio o que não dá para medir', () => {
  const { rerender } = abrir({ filtros: { ...filtros, ver: 'estranhos' }, dados: { total: 1, valor: null, linhas: [{ ...linha, saldo: 7, esperado: 10, motivo: 'extrato' }] } });
  expect(screen.getByText('O saldo é 7 e a soma das entradas e saídas dá 10.')).toBeTruthy();
  rerender(<ConsultasIndex filtros={{ ...filtros, ver: 'fornecedores' }} filiais={[]} ver_custo dados={{ linhas: [{ id: 1, nome: 'Tintas SA', compras: 2, no_prazo: null, atraso_medio: null, devolvido: 20, variacao_preco: 5, nota: 6.8 }] }} />);
  expect(screen.getAllByRole('cell').map((c) => c.textContent)).toEqual(['Tintas SA', '2', '', '', '20%', '+5%', '6,8']);
});

it('UC-CEST-09 · a linha diz quanto do saldo está em endereço bloqueado, só quando há', () => {
  const { rerender } = abrir({ dados: { ...painel, linhas: [{ ...painel.linhas[0]!, saldo: 10, bloqueado: 4, previsto: 6 }] } });
  expect(screen.getByText('4 em endereço bloqueado')).toBeTruthy();
  rerender(<ConsultasIndex filtros={filtros} filiais={[]} ver_custo dados={painel} />);
  expect(screen.queryByText(/em endereço bloqueado/)).toBeNull();
});
