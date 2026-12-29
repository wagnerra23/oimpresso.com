// Casos de uso do Financeiro que estavam no casos.md como [BACKLOG], na parte que só a tela prova:
//   - UC-ADVD-02 · Portal do contador: selo por cliente e contagem dos pendentes de consentimento.
//   - UC-DRE-02 · DRE: a coluna % RL mostra o sinal ("-9,3%"), nunca o módulo.
//   - UC-EXT-02 · Extrato: conta sem sincronização mostra "—" e "Sem sync", nunca R$ 0,00.
//   - UC-EXT-03 · Extrato: mudar as datas não busca nada até o clique em Aplicar.
// A parte de servidor está em Modules/Financeiro/Tests/Feature/CasosDeUsoSemProvaContratoTest.php.
//
// Páginas reais; os mocks cobrem só a casca (shell, cabeçalho) e o `router` do Inertia.

import { describe, it, expect, afterEach, vi } from 'vitest';
import { render, screen, cleanup, fireEvent, within } from '@testing-library/react';

const routerMock = vi.hoisted(() => ({
  visit: vi.fn(), post: vi.fn(), reload: vi.fn(), get: vi.fn(), delete: vi.fn(),
}));

vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: any) => <div>{children}</div> }));
vi.mock('@inertiajs/react', () => ({
  router: routerMock,
  usePage: () => ({ props: {} }),
  Head: () => null,
  Link: ({ children, ...p }: any) => <a {...p}>{children}</a>,
  Deferred: ({ children }: any) => children,
}));
vi.mock('@/Pages/Financeiro/_shared/FinanceiroAbas', () => ({ default: () => null }));
vi.mock('@/Pages/Financeiro/_shared/AcoesDaTela', () => ({ default: () => null }));
vi.mock('@/Components/PageHeader', () => ({
  PageHeader: ({ children }: any) => <div>{children}</div>,
  PageHeaderPrimary: () => null,
}));
(globalThis as any).route = (nome: string, id?: number) => `/${nome}/${id ?? ''}`;

import AdvisorDashboard from '@/Pages/Financeiro/Advisor/Dashboard';
import DrePage from '@/Pages/Financeiro/Dre/Index';
import ExtratoPage from '@/Pages/Financeiro/Extrato/Index';

afterEach(() => {
  cleanup();
  vi.clearAllMocks();
});

describe('UC-ADVD-02 · Portal do contador — falta de consentimento', () => {
  const cliente = (id: number, has_consent: boolean) => ({
    access_id: id, business_id: id, business_name: `Empresa ${id}`, granted_at_label: '01/12/2026',
    can_view_unificado: true, can_view_reports: true, has_consent, url_unificado: '/u', url_relatorios: '/r', url_cliente: null,
  });
  const montar = (clientes: ReturnType<typeof cliente>[]) =>
    render(<AdvisorDashboard advisor={{ id: 1, nome: 'Contador', email: 'c@teste.local', referral_code: 'ABCD1234' }}
      clientes={clientes} total_clientes={clientes.length} />);

  it('UC-ADVD-02 · só o cliente sem consentimento leva o selo, e o resumo conta quantos estão pendentes', () => {
    montar([cliente(1, true), cliente(2, false), cliente(3, false)]);

    const resumo = screen.getByRole('region', { name: 'Resumo' });
    expect(resumo.textContent).toMatch(/Clientes ativos\D*3/);
    expect(resumo.textContent).toMatch(/Pendentes de consentimento\D*2/);
    expect(screen.getAllByText('Sem consentimento')).toHaveLength(2);
    expect(screen.getAllByText('Consentimento LGPD ok')).toHaveLength(1);

    const cartao = (nome: string) => screen.getByText(nome).closest('[data-slot="card"]') as HTMLElement;
    expect(within(cartao('Empresa 1')).queryByText('Sem consentimento')).toBeNull();
    expect(within(cartao('Empresa 2')).getByText('Sem consentimento')).toBeTruthy();
    expect(within(cartao('Empresa 2')).getByText(/Acesso pode ser bloqueado/)).toBeTruthy();
  });

  it('UC-ADVD-02 · com todos em dia, nenhum selo de pendência e a contagem é zero', () => {
    montar([cliente(1, true)]);

    expect(screen.queryByText('Sem consentimento')).toBeNull();
    expect(screen.getByRole('region', { name: 'Resumo' }).textContent).toMatch(/Pendentes de consentimento\D*0/);
  });
});

describe('UC-DRE-02 · DRE — % RL com sinal', () => {
  it('UC-DRE-02 · dedução e subtotal negativos aparecem com o menos na coluna % RL', () => {
    const base = { prev: 0, delta_pct: 0 };
    render(<DrePage aba="demonstrativo"
      meta={{ periodo_label: 'Junho 2026', periodo_label_prev: 'Maio 2026', anchor_mes: '2026-06', prev_mes: '2026-05', base_rl: 1000, business_name: 'Teste', aviso_sem_mapping: false }}
      margem_operacional={{ atual_pct: 0, meta_pct: 12, prev_pct: 0, delta_pp: 0 }} top_categorias_receita={[]}
      linhas={[
        { type: 'h', label: 'Deduções', kind: 'ded', v: -93, pct_rl: -9.3, ...base },
        { type: 'i', label: 'Imposto sobre a venda', indent: 1, v: -93, pct_rl: -9.3, ...base },
        { type: 'subtotal', label: 'Resultado', v: -250, pct_rl: -25, ...base },
      ]} />);

    const pctRl = (rotulo: string) => {
      const tabela = screen.getByRole('table');
      const coluna = within(tabela).getAllByRole('columnheader').findIndex((c) => /% RL/.test(c.textContent ?? ''));
      expect(coluna).toBeGreaterThan(0);
      const linha = within(tabela).getByRole('rowheader', { name: rotulo }).closest('tr') as HTMLTableRowElement;
      return linha.cells[coluna].textContent;
    };
    expect(pctRl('Deduções')).toBe('-9,3%');
    expect(pctRl('Imposto sobre a venda')).toBe('-9,3%');
    expect(pctRl('Resultado')).toBe('-25,0%');
  });
});

describe('UC-DRE-14 · Sinal e cor da variação', () => {
  it('UC-DRE-14 · a despesa que sobe sai com + em vermelho; a que cai, com − em verde', () => {
    render(<DrePage aba="demonstrativo"
      meta={{ periodo_label: 'Abril 2031', periodo_label_prev: 'Março 2031', anchor_mes: '2031-04', prev_mes: '2031-03', base_rl: 42000, business_name: 'Teste', aviso_sem_mapping: false }}
      margem_operacional={{ atual_pct: 0, meta_pct: 12, prev_pct: 0, delta_pp: 0 }} top_categorias_receita={[]}
      linhas={[
        { type: 'h', label: 'Receita', kind: 'rec', v: 42000, prev: 40000, pct_rl: 100, delta_pct: 5 },
        { type: 'h', label: 'Despesas', kind: 'ded', v: -13000, prev: -10000, pct_rl: -31, delta_pct: 30 },
        { type: 'i', label: 'Luz', indent: 1, v: -800, prev: -1000, pct_rl: -2, delta_pct: -20 },
      ]} />);
    const celula = (rotulo: string) => {
      const tabela = screen.getByRole('table');
      const coluna = within(tabela).getAllByRole('columnheader').findIndex((c) => /Variação/.test(c.textContent ?? ''));
      return (within(tabela).getByRole('rowheader', { name: rotulo }).closest('tr') as HTMLTableRowElement).cells[coluna]!;
    };
    expect([celula('Receita').textContent, celula('Despesas').textContent, celula('Luz').textContent]).toEqual(['+5%', '+30%', '-20%']);
    expect(celula('Receita').className).toContain('--pos');
    expect(celula('Despesas').className).toContain('--neg');
    expect(celula('Luz').className).toContain('--pos');
  });
});

describe('Extrato — saldo sem sincronização e filtro manual', () => {
  const conta = { id: 5, nome: 'Conta movimento', banco_nome: 'Banco Teste', numero_conta: '123', saldo_cached: null, saldo_atualizado_em: null };
  const montar = (extra: { saldo_cached: number | null; saldo_atualizado_em: string | null } = conta) =>
    render(<ExtratoPage conta={{ ...conta, ...extra }} lancamentos={[]} filtros={{ from: '2026-01-01', to: '2026-01-31' }}
      totais={{ creditos: 1, debitos: 1, count: 2 }} />);
  const cartaoDoSaldo = () => screen.getByText('Saldo atual').closest('[data-slot="card"]') as HTMLElement;

  it('UC-EXT-02 · sem sincronização, o saldo é "—" com "Sem sync", nunca zero', () => {
    montar();
    expect(within(cartaoDoSaldo()).getByText('—')).toBeTruthy();
    expect(within(cartaoDoSaldo()).getByText('Sem sync')).toBeTruthy();
    expect(cartaoDoSaldo().textContent).not.toMatch(/\d/);
  });

  it('UC-EXT-02 · saldo zero que veio do banco é mostrado como zero, com a data', () => {
    montar({ saldo_cached: 0, saldo_atualizado_em: '2026-01-31T10:00:00-03:00' });
    expect(cartaoDoSaldo().textContent).toMatch(/0,00/);
    expect(within(cartaoDoSaldo()).getByText(/Sincronizado em/)).toBeTruthy();
    expect(within(cartaoDoSaldo()).queryByText('Sem sync')).toBeNull();
  });

  it('UC-EXT-03 · mudar as datas não busca nada; Aplicar busca uma vez, sem perder a posição', () => {
    montar();
    fireEvent.change(screen.getByLabelText('De'), { target: { value: '2026-02-01' } });
    fireEvent.change(screen.getByLabelText('Até'), { target: { value: '2026-02-28' } });
    for (const pedido of Object.values(routerMock)) expect(pedido).not.toHaveBeenCalled();

    fireEvent.click(screen.getByRole('button', { name: 'Aplicar filtro' }));

    expect(routerMock.get).toHaveBeenCalledTimes(1);
    const [url, periodo, opcoes] = routerMock.get.mock.calls[0];
    expect(url).toBe('/financeiro.extrato.index/5');
    expect(periodo).toEqual({ from: '2026-02-01', to: '2026-02-28' });
    expect(opcoes).toMatchObject({ preserveScroll: true, preserveState: true, only: ['lancamentos', 'totais', 'filtros'] });
  });
});
