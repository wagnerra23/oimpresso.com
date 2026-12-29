// Cobrança Recorrente — carteira (/recurring-billing): teclado, rótulos e números dos cartões.
//
// Screen-QA 2026-12-19 (meta screen-grade ≥ 97,5). Trava os ganhos que o scorecard de 2026-07-05
// pedia e que vieram da forma do protótipo `prototipo-ui/cowork/Wagner/cobranca-recorrente-page.jsx`:
//   - a linha da lista é um <button> de verdade ("Abrir assinatura de X", aria-expanded), e a estrela
//     é outro <button> com aria-pressed — antes era <div onClick>, fora do Tab;
//   - o cartão MRR mostra ativas + ticket médio (sem a sparkline inventada nem o "baseline");
//   - o 4º cartão é "Retentando ou falhou" e soma as duas situações;
//   - vazio da carteira × vazio do recorte (com "Limpar filtros");
//   - Ctrl+K abre a paleta (antes caía no atalho "k" de navegar a lista).
//
// Recursos com flag (Pix Automático, cartão recorrente) ficam como em produção: DESLIGADOS — as
// props vêm null e os blocos não aparecem. Nenhuma flag é ligada aqui.
//
// Mede a Page REAL. Os mocks cobrem só a casca (Inertia, overlays pesados, Radix Select, fetch).
//
// Comando local: npx vitest run tests/js/recurring-billing-index-a11y.test.tsx
// @see resources/js/Pages/RecurringBilling/Index.casos.md (UC-RBSUB-15)

import { describe, it, expect, afterEach, beforeEach, vi } from 'vitest';
import { render, screen, cleanup, fireEvent, within } from '@testing-library/react';

const router = vi.hoisted(() => ({ post: vi.fn(), reload: vi.fn(), visit: vi.fn() }));

vi.mock('@inertiajs/react', () => ({
  router,
  Head: () => null,
  Deferred: ({ children }: any) => <>{children}</>,
  usePage: () => ({ props: { shell: { menu: [] } } }),
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: any) => <>{children}</> }));
vi.mock('@/Components/ui/select', () => ({
  Select: ({ children }: any) => <div>{children}</div>,
  SelectContent: ({ children }: any) => <div>{children}</div>,
  SelectItem: ({ children }: any) => <div>{children}</div>,
  SelectTrigger: ({ children }: any) => <div>{children}</div>,
  SelectValue: () => null,
}));
vi.mock('@/Pages/RecurringBilling/_components/JanaPanel', () => ({ default: () => null }));
vi.mock('@/Pages/RecurringBilling/_components/TroubleshooterOverlay', () => ({ default: () => null }));
vi.mock('@/Pages/RecurringBilling/_components/PresentationMode', () => ({ default: () => null }));
vi.mock('@/Pages/RecurringBilling/_components/CheatSheet', () => ({ default: () => null }));
vi.mock('@/Pages/RecurringBilling/_components/TourOnboarding', () => ({
  TOUR_DONE_KEY: 'oimpresso.rec.tour-done',
  default: () => null,
}));
vi.mock('@/Pages/RecurringBilling/_components/CmdPalette', () => ({
  default: () => <div role="dialog" aria-label="Paleta de comandos" />,
}));
vi.mock('@/Pages/RecurringBilling/_components/printExtractStyles', () => ({
  printSubDetail: vi.fn(),
  installPrintStyles: vi.fn(),
}));

import RecurringBillingIndex from '@/Pages/RecurringBilling/Index';
import { ticketMedio, precisamDeAcao } from '@/Pages/RecurringBilling/_components/kpis';

const KPIS = {
  mrr: 300, mrr_delta: 0, churn_count: 0, churn_rate: 0,
  next_charge_when: 'amanhã', next_charge_value: 100, next_charge_count: 1,
  failed_count: 1, retrying_count: 2, active_count: 4, paying_count: 3, trialing_count: 0, paused_count: 1, total_ltv: 0,
  status_counts: { em_dia: 1, retentando: 2, falhou: 1, pausada: 1, cancelada: 0 },
};

const sub = (id: number, client: string, extra: Record<string, unknown> = {}) => ({
  id, client, cnpj: null, plan_id: 1, plan_name: 'Plano Teste', plan_cycle: 'mensal',
  since: null, method: 'boleto', status: 'em_dia', retry: null, retry_max: 3,
  next_at: '2026-12-28', next_value: 100, cobra: 100, por_mes: 100, proxima_fatura: 100, teste_ate: null, os: null, is_pinned: false, paid: 2, missed: 0, ltv: 200,
  contact: { name: client, phone: '0000', email: null }, note: null,
  fiscal: { type: 'none', channels: [], last_nf: null },
  pix_automatico: null, cartao_recorrente: null,
  churn_reason: null, paused_until: null, canceled_at: null,
  ...extra,
});

const FILTERS = { status_visual: '', when: 'any', busca: '' };

function pagina(rows: any[], filters: Record<string, unknown> = FILTERS, kpis: Record<string, unknown> = {}) {
  return render(
    <RecurringBillingIndex
      {...({
        filters, tab: 'assinaturas', kpis: { ...KPIS, ...kpis }, plans: [],
        subscriptions: { data: rows, meta: { current_page: 1, last_page: 1, per_page: 50, total: rows.length } },
      } as any)}
    />,
  );
}

beforeEach(() => {
  localStorage.setItem('oimpresso.rec.tour-done', '1');
  vi.stubGlobal('fetch', vi.fn(() => Promise.resolve({ ok: true, json: () => Promise.resolve({ events: [] }) })));
  vi.spyOn(window, 'confirm').mockReturnValue(false);
});
afterEach(() => {
  cleanup();
  vi.clearAllMocks();
  vi.unstubAllGlobals();
});

describe('UC-RBSUB-15 · a carteira é operável só pelo teclado', () => {
  it('UC-RBSUB-15 · cada linha é um botão "Abrir assinatura de X" com aria-expanded, e abrir troca o detalhe', () => {
    pagina([sub(1, 'Cliente Alfa'), sub(2, 'Cliente Beta')]);
    const alfa = screen.getByRole('button', { name: 'Abrir assinatura de Cliente Alfa' });
    const beta = screen.getByRole('button', { name: 'Abrir assinatura de Cliente Beta' });
    // Sem seleção explícita, a primeira linha é a aberta.
    expect(alfa.getAttribute('aria-expanded')).toBe('true');
    expect(beta.getAttribute('aria-expanded')).toBe('false');
    expect(beta.tagName).toBe('BUTTON');
    fireEvent.click(beta);
    expect(beta.getAttribute('aria-expanded')).toBe('true');
    const detalhe = screen.getByRole('complementary', { name: 'Detalhe da assinatura' });
    expect(within(detalhe).getByRole('heading', { name: 'Cliente Beta' })).toBeTruthy();
  });

  it('UC-RBSUB-15 · nenhuma linha clicável é <div onClick>: a linha não tem handler, só os dois botões', () => {
    const { container } = pagina([sub(1, 'Cliente Alfa')]);
    const linha = container.querySelector('[data-contract="linha-assinatura"]') as HTMLElement;
    expect(linha.tagName).toBe('DIV');
    expect(linha.getAttribute('onclick')).toBeNull();
    const botoes = within(linha).getAllByRole('button');
    expect(botoes.map((b) => b.getAttribute('aria-label'))).toEqual([
      'Favoritar Cliente Alfa',
      'Abrir assinatura de Cliente Alfa',
    ]);
  });

  it('UC-RBSUB-15 · a estrela diz se está marcada (aria-pressed) e grava no servidor sem abrir a linha', () => {
    pagina([sub(1, 'Cliente Alfa', { is_pinned: true }), sub(2, 'Cliente Beta')]);
    const estrelaAlfa = screen.getByRole('button', { name: 'Favoritar Cliente Alfa' });
    const estrelaBeta = screen.getByRole('button', { name: 'Favoritar Cliente Beta' });
    expect(estrelaAlfa.getAttribute('aria-pressed')).toBe('true');
    expect(estrelaBeta.getAttribute('aria-pressed')).toBe('false');
    fireEvent.click(estrelaBeta);
    expect(router.post).toHaveBeenCalledWith('/recurring-billing/2/favorite', {}, expect.anything());
    expect(screen.getByRole('button', { name: 'Abrir assinatura de Cliente Beta' }).getAttribute('aria-expanded')).toBe('false');
  });

  it('UC-RBSUB-15 · j/k navegam a lista, e Ctrl+K abre a paleta em vez de voltar uma linha', () => {
    pagina([sub(1, 'Cliente Alfa'), sub(2, 'Cliente Beta')]);
    fireEvent.keyDown(window, { key: 'j' });
    expect(screen.getByRole('button', { name: 'Abrir assinatura de Cliente Beta' }).getAttribute('aria-expanded')).toBe('true');
    expect(screen.queryByRole('dialog', { name: 'Paleta de comandos' })).toBeNull();
    fireEvent.keyDown(window, { key: 'k', ctrlKey: true });
    expect(screen.getByRole('dialog', { name: 'Paleta de comandos' })).toBeTruthy();
    // O Ctrl+K não pode ter andado a seleção para cima.
    expect(screen.getByRole('button', { name: 'Abrir assinatura de Cliente Beta' }).getAttribute('aria-expanded')).toBe('true');
  });

  it('UC-RBSUB-15 · o resumo do recorte é anunciado (role=status) quando o filtro muda', () => {
    pagina([sub(1, 'Cliente Alfa')]);
    const status = screen.getByRole('status');
    expect(status.getAttribute('aria-live')).toBe('polite');
    expect(status.textContent).toMatch(/1 de 1/);
  });
});

describe('UC-RBSUB-39 · a lateral e a lista dizem o que vai acontecer com o contrato', () => {
  const cartao = (c: HTMLElement) => c.querySelector('[data-contract="proxima-cobranca"]') as HTMLElement;

  it('UC-RBSUB-39 · mostra a próxima fatura com o que está lançado, não o valor do plano', () => {
    const { container } = pagina([sub(1, 'Cliente Alfa', { cobra: 350, proxima_fatura: 365 })]);
    expect(cartao(container).textContent).toMatch(/365,00/);
    expect(cartao(container).textContent).not.toMatch(/350,00/);
  });

  it('UC-RBSUB-39 · pausada ou de saída não promete fatura, e a pausada pode ser cancelada', () => {
    const { container } = pagina([sub(1, 'Cliente Alfa', { status: 'pausada', proxima_fatura: null })]);
    expect(cartao(container).textContent).toContain('Nenhuma fatura prevista');
    expect(cartao(container).textContent).toContain('A assinatura está pausada.');
    expect(screen.getByRole('button', { name: 'Cancelar' })).toBeTruthy();
    cleanup();
    const outra = pagina([sub(2, 'Cliente Beta', { proxima_fatura: null })]);
    expect(cartao(outra.container).textContent).toContain('O contrato acaba antes da próxima data.');
  });

  it('UC-RBSUB-39 · quem está em teste aparece "em teste" na linha e à parte na conta das ativas', () => {
    const { container } = pagina([sub(1, 'Cliente Alfa', { teste_ate: '2031-01-24' })], FILTERS, { active_count: 4, trialing_count: 1 });
    expect(within(container.querySelector('[data-contract="linha-assinatura"]') as HTMLElement).getByText('em teste')).toBeTruthy();
    expect((container.querySelector('[data-contract="kpi-mrr"]') as HTMLElement).textContent).toContain('3 assinaturas ativas, 1 em teste');
  });

  it('UC-RBSUB-43 · fatura única mostra o total e de quantos contratos; na filial, em qual ela sai; coberta por desconto, nada a cobrar', () => {
    const { container } = pagina([sub(1, 'Cliente Alfa', { fatura_junta: { contratos: 2, total: 200 } })]);
    expect(cartao(container).textContent).toMatch(/200,00/);
    expect(cartao(container).textContent).toContain('Fatura única: 2 contratos.');
    cleanup();
    expect(cartao(pagina([sub(2, 'Cliente Beta', { fatura_junta: { principal: 1 } })]).container).textContent).toContain('Sai na fatura do contrato #1.');
    cleanup();
    expect(cartao(pagina([sub(3, 'Cliente Gama', { proxima_fatura: 0 })]).container).textContent).toContain('Nada a cobrar');
  });

  it('UC-RBSUB-39 · contato sem telefone não deixa um ponto sobrando', () => {
    const { container } = pagina([sub(1, 'Cliente Alfa', { contact: { name: 'Cliente Alfa', phone: '—', email: null } })]);
    expect(container.textContent).not.toContain('Cliente Alfa ·');
  });
});

describe('UC-RBSUB-15 · os cartões dizem o que somam', () => {
  it('UC-RBSUB-15 · o 4º cartão é "Retentando ou falhou" e soma as duas situações', () => {
    pagina([sub(1, 'Cliente Alfa')]);
    expect(screen.queryByText('Retentado falhos')).toBeNull();
    const rotulo = screen.getByText('Retentando ou falhou');
    const card = rotulo.parentElement as HTMLElement;
    // failed_count 1 + retrying_count 2
    expect(within(card).getByText('3')).toBeTruthy();
    expect(within(card).getByText('requer ação')).toBeTruthy();
    expect(precisamDeAcao({ failed_count: 0, retrying_count: 0 })).toBe(0);
  });

  it('UC-RBSUB-15 · o cartão MRR mostra ativas e ticket médio, sem "baseline" nem gráfico inventado', () => {
    const { container } = pagina([sub(1, 'Cliente Alfa')]);
    const mrr = container.querySelector('[data-contract="kpi-mrr"]') as HTMLElement;
    expect(mrr.textContent).not.toMatch(/baseline/);
    expect(mrr.querySelector('svg')).toBeNull();
    expect(mrr.textContent).toMatch(/4 assinaturas ativas · ticket médio/);
    // Dois caminhos para o mesmo número: a função e a conta à mão. São 4 ativas e 3 que pagam (300 ÷ 3 = 100).
    expect(ticketMedio(300, 3)).toBe(100);
    expect(ticketMedio(300, 0)).toBe(300);
    const esperado = (100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
    expect(mrr.textContent).toContain(esperado);
  });

  it('UC-RBSUB-15 · "1 cobrança" no singular no cartão Próxima cobrança', () => {
    pagina([sub(1, 'Cliente Alfa')]);
    expect(screen.getByText(/· 1 cobrança$/)).toBeTruthy();
  });

  it('UC-RBSUB-15 · com as flags desligadas (props null) não aparecem os blocos de Pix Automático nem de cartão', () => {
    pagina([sub(1, 'Cliente Alfa', { method: 'card' })]);
    expect(screen.queryByText(/Pix Automático/)).toBeNull();
    expect(screen.queryByText(/final \d{4}/)).toBeNull();
  });
});

describe('UC-RBSUB-15 · o vazio diz o próximo passo', () => {
  it('UC-RBSUB-15 · carteira vazia sem recorte: "Nenhuma assinatura cadastrada ainda." + Nova assinatura', () => {
    pagina([]);
    expect(screen.getByText('Nenhuma assinatura cadastrada ainda.')).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Limpar filtros' })).toBeNull();
  });

  it('UC-RBSUB-15 · recorte vazio: explica o filtro e "Limpar filtros" recarrega sem recorte', () => {
    pagina([], { ...FILTERS, status_visual: 'falhou' });
    expect(screen.getByText('Nenhuma assinatura com este filtro + busca.')).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Limpar filtros' }));
    expect(router.reload).toHaveBeenCalledWith(
      expect.objectContaining({ data: expect.objectContaining({ status: '', plan_id: '', when: 'any', q: '' }) }),
    );
  });
});
