// UC-FCH-08 · a contagem que fecha o caixa · resources/js/Pages/Relatorios/FechamentoCaixa/Index.casos.md
import { fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const { post } = vi.hoisted(() => ({ post: vi.fn() }));
vi.mock('@inertiajs/react', () => ({ router: { post }, Link: 'a', Head: () => null, usePage: () => ({ props: {} }) }));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: unknown }) => children }));
vi.mock('@/Components/PageHeader', () => ({ PageHeader: ({ title, subtitle }: { title: string; subtitle?: string }) => <header><h1>{title}</h1><p>{subtitle}</p></header> }));

import FechamentoCaixa, { type Caixa } from '@/Pages/Relatorios/FechamentoCaixa/Index';

const caixa: Caixa = {
  id: 7, aberto: true, aberto_em: '30/12/2026 14:05', fechado_em: null, pessoa: 'Ana Exemplo', email: 'ana@exemplo.test', loja: 'Loja Centro', observacao: '',
  formas: [{ chave: 'cash', rotulo: 'Dinheiro', vendas: 85, devolucoes: 10, despesas: 20 }],
  soma_das_formas: { vendas: 85, devolucoes: 10, despesas: 20 },
  totais: { troco_inicial: 100, vendas: 75, sem_venda: 50, do_financeiro: 0, devolucoes: 10, despesas: 20, movimentos: -30, vendido: 75, a_prazo: 0, dinheiro_vendas: 135, dinheiro_devolucoes: 10, dinheiro_despesas: 20 },
  conferencia: { esperado: 1175.1, informado: null, diferenca: null, cartoes: 2, cheques: 0 },
  cedulas: [], produtos: [{ sku: 'P1', nome: 'Peça Teste', quantidade: 2, total: 75 }], marcas: [], tipos_de_servico: null,
  rodape: { quantidade: 2, produtos: 75, imposto: 0, desconto: 0, frete: 0, total: 75 },
};
const base = { historico_url: '/financeiro/caixa', moeda: { simbolo: 'R$', casas: 2 } };
const contagem = { user_id: 3, cash_register_id: 7, cedulas: ['100', '0.1'], formas: [] };

describe('UC-FCH-08 · contagem do caixa', () => {
  beforeEach(() => post.mockReset());

  it('soma as cédulas em centavos, diz a diferença, pede a observação e manda um pedido só', () => {
    render(<FechamentoCaixa {...base} caixa={caixa} contagem={contagem} fechar_url={null} />);
    const fechar = screen.getByRole('button', { name: 'Fechar o caixa com esta contagem' });
    fireEvent.click(fechar);
    expect(screen.getByRole('alert').textContent?.replace(/\s+/g, ' ')).toContain('Informe quanto há em dinheiro.');

    fireEvent.change(screen.getByLabelText('R$ 100,00'), { target: { value: '11' } });
    fireEvent.change(screen.getByLabelText('R$ 0,10'), { target: { value: '3' } });
    expect((screen.getByLabelText('Contado em dinheiro') as HTMLInputElement).value).toBe('1.100,30');
    expect(screen.getByTestId('fc-diferenca-contada').textContent?.replace(/\s+/g, ' ')).toContain('falta R$ 74,80');
    fireEvent.click(fechar);
    expect(screen.getByRole('alert').textContent?.replace(/\s+/g, ' ')).toContain('Há diferença');
    expect(post).not.toHaveBeenCalled();

    fireEvent.change(screen.getByLabelText('Observação do fechamento'), { target: { value: 'Faltou troco' } });
    fireEvent.click(fechar);
    fireEvent.click(screen.getByRole('button', { name: 'Fechando…' }));
    expect(post).toHaveBeenCalledTimes(1);
    expect(post.mock.calls[0]![0]).toBe('/cash-register/close-register');
    expect(post.mock.calls[0]![1]).toEqual({ user_id: 3, cash_register_id: 7, closing_amount: '1.100,30', total_card_slips: 2, total_cheques: 0,
      closing_note: 'Faltou troco', denominations: { '100': 11, '0.1': 3 } });
  });

  it('sem cédulas cadastradas conta pelo total; o contado certo diz que bateu', () => {
    render(<FechamentoCaixa {...base} caixa={caixa} contagem={{ ...contagem, cedulas: [], formas: [{ chave: 'card', rotulo: 'Cartão' }] }} fechar_url={null} />);
    fireEvent.change(screen.getByLabelText('Contado em dinheiro'), { target: { value: '1.175,10' } });
    fireEvent.change(screen.getByLabelText('Contado em Cartão'), { target: { value: '40,00' } });
    expect(screen.getByTestId('fc-diferenca-contada').textContent?.replace(/\s+/g, ' ')).toContain('bateu certinho');
    fireEvent.click(screen.getByRole('button', { name: 'Fechar o caixa com esta contagem' }));
    expect(post.mock.calls[0]![1]).toMatchObject({ closing_amount: '1.175,10', contado: { card: '40,00' } });
    expect(post.mock.calls[0]![1]).not.toHaveProperty('denominations');
  });

  it('o fechado mostra o informado e a diferença, sem botão de fechar; sem caixa, diz o que fazer', () => {
    const fechado: Caixa = { ...caixa, aberto: false, fechado_em: '30/12/2026 22:10', conferencia: { ...caixa.conferencia, informado: 1175.6, diferenca: 0.5 }, cedulas: [{ valor: 0.5, quantidade: 4, total: 2 }] };
    const { rerender } = render(<FechamentoCaixa {...base} caixa={fechado} contagem={null} fechar_url={null} />);
    expect(screen.getByTestId('fc-esperado').textContent?.replace(/\s+/g, ' ')).toContain('R$ 1.175,10');
    expect(screen.getByTestId('fc-diferenca').textContent?.replace(/\s+/g, ' ')).toContain('sobra R$ 0,50');
    expect(screen.getByText('Ana Exemplo · Loja Centro · 30/12/2026 14:05 a 30/12/2026 22:10')).toBeTruthy();
    expect(screen.getByRole('row', { name: 'Sangria e suprimento -R$ 30,00' })).toBeTruthy();
    expect(screen.queryByText('Fechar este caixa')).toBeNull();
    expect(screen.queryByText('Abrir a versão clássica')).toBeNull();
    rerender(<FechamentoCaixa {...base} caixa={null} contagem={null} fechar_url={null} />);
    expect(screen.getByRole('link', { name: 'Abrir o caixa' }).getAttribute('href')).toBe('/vendas/caixa');
  });

  it('UC-FCH-09 · observação e marcas ficam ao lado das cédulas, antes dos produtos', () => {
    render(<FechamentoCaixa {...base} caixa={{ ...caixa, aberto: false, fechado_em: '30/12/2026 22:10', observacao: 'Faltou troco.', marcas: [{ nome: 'Marca Exemplo', quantidade: 1, total: 10 }], cedulas: [{ valor: 0.5, quantidade: 4, total: 2 }] }} contagem={null} fechar_url={null} />);
    const quadros = [...document.querySelectorAll('section[data-contract]')].map(q => q.getAttribute('data-contract'));
    expect(quadros).toEqual(['gaveta', 'formas', 'cedulas', 'observacao', 'marcas', 'produtos']);
    expect(document.querySelector('[data-contract="cedulas"]')!.nextElementSibling!.contains(document.querySelector('[data-contract="marcas"]'))).toBe(true);
  });
});
