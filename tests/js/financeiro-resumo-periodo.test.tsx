/**
 * Financeiro › Resumo do período (`/financeiro/relatorios`) — o que a tela MOSTRA.
 *
 * O `RelatoriosTest` (Pest) prova o payload; este prova a tela: o aviso da DRE (UC-REL-05),
 * as abas com semântica de tablist e teclado (UC-REL-01/02), o estado vazio com saída
 * (UC-REL-01) e o atalho para os vencidos (UC-REL-02).
 *
 * Importa o componente de produção; os mocks cobrem só a casca (shell, cabeçalho, barra do
 * Financeiro, `@inertiajs/react`). Nenhum assert lê dinheiro: os valores são de fixture e a
 * tela não calcula nada (REGRA MESTRE — memory/proibicoes.md).
 *
 * Mordidas:
 *  - voltar o aviso para `<div style={...}>` (sem o Alert do DS) derruba o 1º caso
 *    (some o `data-slot="alert"` e aparece o atributo `style`);
 *  - tirar o `onKeyDown` das abas derruba o 2º (a seta não troca de aba);
 *  - tirar o `semMovimento` derruba o 3º (a tabela vazia volta no lugar do estado vazio);
 *  - voltar o link de vencidos para `/financeiro?tipo=...` derruba o 4º.
 *
 * @see resources/js/Pages/Financeiro/Relatorios/Index.casos.md
 */
import { describe, it, expect, afterEach, vi } from 'vitest';
import { render, screen, cleanup, fireEvent, within } from '@testing-library/react';

vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: any) => <div>{children}</div> }));
vi.mock('@inertiajs/react', () => ({
  Link: ({ href, children, ...rest }: any) => <a href={href} {...rest}>{children}</a>,
  router: { get: vi.fn(), visit: vi.fn(), reload: vi.fn() },
  Deferred: ({ children }: any) => <>{children}</>,
  usePage: () => ({ props: {}, url: '/financeiro/relatorios' }),
}));
vi.mock('@/Pages/Financeiro/_shared/FinanceiroAbas', () => ({ default: () => null }));
vi.mock('@/Components/PageHeader', () => ({
  PageHeader: ({ title, subtitle, actions }: any) => (
    <header>
      <h1>{title}</h1>
      <div>{subtitle}</div>
      {actions}
    </header>
  ),
}));

import FinanceiroRelatorios, { FluxoPanel, ResumoPanel } from '@/Pages/Financeiro/Relatorios/Index';

const filters = { data_de: '2026-09-01', data_ate: '2026-12-31' };

const fluxo = {
  semanas: [
    { semana_inicio: '2026-09-07', semana_label: '07/09', projetado_receber: 10, projetado_pagar: 5, realizado_receber: 8, realizado_pagar: 4 },
  ],
  totais: { projetado_receber: 10, projetado_pagar: 5, realizado_receber: 8, realizado_pagar: 4, saldo_projetado: 5, saldo_realizado: 4 },
};

const resumo = {
  periodo: { de: '2026-09-01', ate: '2026-12-31' },
  a_receber: { valor: 10, qtd: 3, vencidos_qtd: 1, vencidos_valor: 2 },
  a_pagar: { valor: 6, qtd: 2, vencidos_qtd: 0, vencidos_valor: 0 },
  recebido_periodo: { valor: 8, qtd: 1 },
  pago_periodo: { valor: 4, qtd: 2 },
  saldo_aberto: 4,
  saldo_periodo: 4,
};

afterEach(cleanup);

describe('Financeiro · Resumo do período', () => {
  it('UC-REL-05 · aviso da DRE é o Alert do DS (sem estilo inline), estático, com link para /financeiro/dre', () => {
    render(<FinanceiroRelatorios filters={filters} fluxo={fluxo} resumo={resumo} />);
    const aviso = screen.getByTestId('aviso-dre');
    expect(aviso.getAttribute('data-slot')).toBe('alert');
    expect(aviso.getAttribute('style')).toBeNull();
    // Aviso permanente não é alerta urgente: não deve ser anunciado como erro ao abrir.
    expect(aviso.getAttribute('role')).toBe('note');
    const link = within(aviso).getByRole('link', { name: 'Abrir a DRE' });
    expect(link.getAttribute('href')).toBe('/financeiro/dre');
    expect(screen.getByRole('heading', { level: 1 }).textContent).toBe('Resumo do período');
  });

  it('UC-REL-01 + UC-REL-02 · abas com tablist: a seta troca de aba, o painel aponta a aba ativa', () => {
    render(<FinanceiroRelatorios filters={filters} fluxo={fluxo} resumo={resumo} />);
    const tablist = screen.getByRole('tablist', { name: 'Visões do resumo do período' });
    const [abaFluxo, abaResumo] = within(tablist).getAllByRole('tab');
    expect(abaFluxo.getAttribute('aria-selected')).toBe('true');
    expect(abaFluxo.getAttribute('tabindex')).toBe('0');
    expect(abaResumo.getAttribute('tabindex')).toBe('-1');
    expect(screen.getByRole('tabpanel').getAttribute('aria-labelledby')).toBe(abaFluxo.id);
    expect(screen.getByText('Semana a semana')).toBeTruthy();

    fireEvent.keyDown(abaFluxo, { key: 'ArrowRight' });
    expect(abaResumo.getAttribute('aria-selected')).toBe('true');
    expect(document.activeElement).toBe(abaResumo);
    expect(screen.getByRole('tabpanel').getAttribute('aria-labelledby')).toBe(abaResumo.id);
    expect(screen.getByText('Saldo do período')).toBeTruthy();
  });

  it('UC-REL-01 · período sem movimento mostra estado vazio com saída, não a tabela zerada', () => {
    const vazio = {
      semanas: [{ semana_inicio: '2026-09-07', semana_label: '07/09', projetado_receber: 0, projetado_pagar: 0, realizado_receber: 0, realizado_pagar: 0 }],
      totais: { projetado_receber: 0, projetado_pagar: 0, realizado_receber: 0, realizado_pagar: 0, saldo_projetado: 0, saldo_realizado: 0 },
    };
    const onUltimos4Meses = vi.fn();
    render(<FluxoPanel fluxo={vazio} onUltimos4Meses={onUltimos4Meses} />);
    expect(screen.getByText('Nenhum movimento neste período')).toBeTruthy();
    expect(screen.queryByRole('table')).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: 'Ver os últimos 4 meses' }));
    expect(onUltimos4Meses).toHaveBeenCalledTimes(1);
  });

  it('UC-REL-02 · vencidos levam à lista já filtrada, com plural certo', () => {
    render(<ResumoPanel resumo={resumo} hoje={new Date(2026, 11, 10)} />);
    const link = screen.getByRole('link', { name: 'Ver 1 título para cobrar' });
    const href = link.getAttribute('href') ?? '';
    expect(href.startsWith('/financeiro/unificado?')).toBe(true);
    const qs = new URLSearchParams(href.split('?')[1]);
    expect(qs.get('lente')).toBe('receber');
    expect(qs.get('overdue')).toBe('1');
    expect(qs.get('data_fim')).toBe('2026-12-10');
    // A pagar sem vencido: sem link, diz que não há.
    expect(screen.getByText('Nenhum vencido')).toBeTruthy();
    expect(screen.getByText('2 baixas, com juros e descontos')).toBeTruthy();
  });
});
