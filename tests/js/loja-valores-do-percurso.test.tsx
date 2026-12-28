// O que as telas dizem dos números corrigidos no percurso da loja de roupa (UC-VLOJ-730, 736, 737, 740, 742 e 744).
// A conta é do servidor: tests/Feature/Domain/Loja/ValoresDoPercursoTest.php e TurnoDaLojaDaVendaTest.php.
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import type { ReactNode } from 'react';

const estado: { props: Record<string, unknown> } = { props: {} };
vi.mock('@inertiajs/react', () => ({
  Head: () => null, router: { reload: vi.fn(), get: vi.fn(), visit: vi.fn(), post: vi.fn(), delete: vi.fn() }, usePage: () => ({ props: estado.props, url: '/' }),
  Link: ({ href, children }: { href: string; children: ReactNode }) => <a href={href}>{children}</a>, Deferred: ({ children }: { children: ReactNode }) => <>{children}</>,
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: 'div' }));

import SellsCaixaIndex from '@/Pages/Sells/Caixa/Index';
import StockTransferIndex from '@/Pages/StockTransfer/Index';
import Metas, { type MetasProps } from '@/Pages/Loja/Metas/Index';
import Fechamento from '@/Pages/Loja/Fechamento/Index';
import Locais from '@/Pages/Configuracoes/Locais/Index';

afterEach(() => { cleanup(); estado.props = {}; });
const texto = () => (document.body.textContent ?? '').replace(/\s/g, ' ');

describe('Caixa do dia', () => {
  const turno = { id: 12, abertoEm: '25/12 01:20', local: 'Loja 1', trocoInicial: 100, totalVendas: 300, semVenda: 0, totalDespesas: 0, totalDevolucoes: 0, esperadoDinheiro: 400, cartoes: 0, cheques: 0, userId: 1,
    porForma: [{ key: 'cash', label: 'Dinheiro', vendas: 300, despesas: 0, devolucoes: 0 }], movimentos: [], recursos: {} };
  const base = { porFormaPagamento: [], porOrigem: [], totalDia: 0, countDia: 0, aReceberDia: 0, caixaAberto: true, cashRegisterId: 12, dateSelected: '2026-12-25', locais: [], permissions: { view: true, open: true, close: true } };

  it('UC-VLOJ-730 · o recebido em outra loja aparece ao lado do turno; sem nada fora, não há aviso', () => {
    estado.props = { ...base, turno: { ...turno, foraDoTurno: [{ loja: 'Loja 2', forma: 'Dinheiro', valor: 200 }] } };
    render(<SellsCaixaIndex />);
    expect(screen.getByRole('note').textContent?.replace(/\s/g, ' ')).toContain('fora deste turno: Loja 2, Dinheiro R$ 200,00.');
    cleanup();
    estado.props = { ...base, turno: { ...turno, foraDoTurno: [] } };
    render(<SellsCaixaIndex />);
    expect(screen.queryByRole('note')).toBeNull();
  });

  it('UC-VLOJ-736 · dia só com venda a prazo mostra "A receber", e a coluna fecha com o faturado', () => {
    estado.props = { ...base, turno: null, totalDia: 520, countDia: 2, aReceberDia: 520 };
    render(<SellsCaixaIndex />);
    const tabela = screen.getByText('A receber (venda a prazo)').closest('table')!;
    expect(within(tabela).getAllByText(/520,00/)).toHaveLength(2);
    expect(within(tabela.closest('section')!).queryByText('Sem movimentação no dia.')).toBeNull();
  });
});

describe('Caixa, totais do turno', () => {
  it('UC-VLOJ-800 · quem soma as linhas chega ao total, e o vale fica fora das vendas e longe da coluna Devoluções', () => {
    estado.props = { porFormaPagamento: [], porOrigem: [], totalDia: 0, countDia: 0, aReceberDia: 0, caixaAberto: true, cashRegisterId: 14, dateSelected: '2026-12-25', locais: [], permissions: { view: true },
      turno: { id: 14, abertoEm: '', local: null, trocoInicial: 100, totalVendas: 200, semVenda: 30, somaVendas: 250, somaDevolucoes: 50, totalDespesas: 0, totalDevolucoes: 50, esperadoDinheiro: 330, cartoes: 0, cheques: 0, userId: 1, movimentos: [], recursos: {},
        porForma: [{ key: 'cash', label: 'Dinheiro', vendas: 250, despesas: 0, devolucoes: 50 }, { key: 'card', label: 'Cartão', vendas: 0, despesas: 0, devolucoes: 0 }] } };
    render(<SellsCaixaIndex />);
    const tabela = screen.getByRole('table', { name: 'Totais do turno por forma de pagamento' });
    const linhas = within(tabela).getAllByRole('row').map((l) => within(l).queryAllByRole('cell').map((c) => (c.textContent ?? '').replace(/\s/g, ' ')));
    expect(linhas.slice(1)).toEqual([
      ['Dinheiro', 'R$ 250,00', 'R$ 0,00', 'R$ 50,00'],
      ['Total do turno', 'R$ 250,00', 'R$ 0,00', 'R$ 50,00'],
      ['Fora das vendas: vale-presente, sinal e crédito', 'R$ 30,00', ''],
    ]);
  });
});

describe('Transferências de estoque', () => {
  const Pagina = StockTransferIndex as unknown as (p: object) => JSX.Element;
  const linha = { id: 1, ref_no: 'ST-1', transaction_date: '2026-12-25 10:00:00', location_from: 'Loja 1', location_to: 'Loja 2', status: 'in_transit', shipping_charges: 0, final_total: 10, additional_notes: null };
  const props = { filters: { location_id: '', status: '', start_date: '', end_date: '' }, business_locations: [], statuses: {}, permissions: { view: true, create: true, update: true, delete: true, view_purchase_price: true } };

  it('UC-VLOJ-744 · em trânsito que já baixou a origem não diz "Não", e a legenda explica', () => {
    render(<Pagina {...props} rows={[{ ...linha, saiu_da_origem: true }]} />);
    expect(screen.getByText('Saiu da origem, falta entrar no destino')).toBeTruthy();
    expect(texto()).toContain('Em trânsito já baixa a origem');
    fireEvent.click(screen.getByRole('button', { name: 'Excluir transferência ST-1' }));
    expect(texto()).toContain('o que saiu da origem volta para o saldo dela');
  });

  it('UC-VLOJ-744 · sem a regra, continua "Não" e o texto de sempre', () => {
    render(<Pagina {...props} rows={[{ ...linha, saiu_da_origem: false }]} />);
    expect(screen.getByText('Não')).toBeTruthy();
    expect(texto()).toContain('Pendente e em trânsito só reservam.');
  });
});

describe('Metas, fechamento e cadastro da loja', () => {
  const R = { vendas: 1, bruto: 200, devolvido: 0, vendido: 200, ticket: 200, pecas_por_venda: 1, meta: 1000, pct: 20, falta: 800, por_dia: 114.29 };

  it('UC-VLOJ-740 · com loja sem meta, o cartão diz que o percentual é das lojas que têm meta', () => {
    const semMeta = { ...R, vendido: 1433.33, meta: null, pct: null, falta: null, por_dia: null };
    const painel: MetasProps['painel'] = { mes: '2026-12', dias_restantes: 7, total: { ...R, vendido: 1633.33 }, vendedoras: [], lojas: [{ ...semMeta, id: 1, nome: 'Loja 1' }, { ...R, id: 2, nome: 'Loja 2' }] };
    render(<Metas gere faixasUrl={null} painel={painel} />);
    expect(screen.getByText('20% da meta das lojas que têm meta')).toBeTruthy();
    cleanup();
    render(<Metas gere faixasUrl={null} painel={{ ...painel, lojas: [painel.lojas[1]!] }} />);
    expect(screen.getByText('20% da meta das lojas')).toBeTruthy();
  });

  it('UC-VLOJ-742 · o fechamento diz quanto foi devolvido no dia', () => {
    render(<Fechamento dia="2026-12-25" hoje="2026-12-25" lojas={[{ id: 1, loja: 'Loja 1', vendas: 10, total: 1433.33, devolvido: 66.67, recebido: 913.33, pendencias: [], fechado: null }]} />);
    expect(texto()).toContain('10 vendas, R$ 1.433,33 vendidos, R$ 913,33 recebidos. O vendido já está sem R$ 66,67 de devoluções');
  });

  it('UC-VLOJ-737 · o campo do CEP aceita 9 caracteres e explica o formato', async () => {
    const Pagina = Locais as unknown as (p: object) => JSX.Element;
    render(<Pagina locais={[]} opcoes={{ esquemas: {}, layouts: {}, tabelas: {}, formas: {}, contas: {}, rotulos: {} }} />);
    fireEvent.click(screen.getAllByRole('button', { name: /(Novo|Nova|Adicionar)/ })[0]!);
    await waitFor(() => expect(document.getElementById('loc-zip_code')).not.toBeNull());
    expect((document.getElementById('loc-zip_code') as HTMLInputElement).maxLength).toBe(10);
    expect(texto()).toContain('88700-000 ou só os 8 números.');
    expect(texto()).not.toContain('char(7)');
  });
});
