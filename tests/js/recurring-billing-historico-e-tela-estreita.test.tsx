// Cobrança Recorrente — carteira (/recurring-billing): histórico real de faturas e detalhe abaixo de 1100px.
//
// UC-RBSUB-17: as 12 células do detalhe vêm do servidor (SubscriptionIndexPresenter::historico12Meses),
// e o título de cada uma só diz o que foi contado. Até 2026-12-19 eram estimadas no front a partir de
// "pagas/falhas" da vida toda.
// UC-RBSUB-18: abaixo de 1100px o detalhe abre por cima da lista, como o `Drawer` do protótipo
// (role=dialog, Esc fecha, "Voltar para a lista"); em 1100px ou mais segue a 3ª coluna do charter.
//
// Recursos com flag (Pix Automático, cartão recorrente) ficam DESLIGADOS como em produção: props null.
// Nenhuma flag é ligada aqui. Mede a Page e o componente REAIS; os mocks cobrem só a casca.
//
// Comando local: npx vitest run tests/js/recurring-billing-historico-e-tela-estreita.test.tsx
// @see resources/js/Pages/RecurringBilling/Index.casos.md (UC-RBSUB-17, UC-RBSUB-18)

import { describe, it, expect, afterEach, beforeEach, vi } from 'vitest';
import { render, screen, cleanup, fireEvent, within, waitFor } from '@testing-library/react';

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
vi.mock('@/Pages/RecurringBilling/_components/CmdPalette', () => ({ default: () => null }));
vi.mock('@/Pages/RecurringBilling/_components/printExtractStyles', () => ({
  printSubDetail: vi.fn(),
  installPrintStyles: vi.fn(),
}));

import RecurringBillingIndex from '@/Pages/RecurringBilling/Index';
import HistoricoPagamentos from '@/Pages/RecurringBilling/_components/HistoricoPagamentos';
import { descreverMes, type HistoricoMes } from '@/Pages/RecurringBilling/_components/historico';

const vazio = (mes: string): HistoricoMes => ({ mes, estado: 'sem', pagas: 0, vencidas: 0, abertas: 0, canceladas: 0 });
const HIST: HistoricoMes[] = [
  '2026-01', '2026-02', '2026-03', '2026-04', '2026-05', '2026-06',
  '2026-07', '2026-08', '2026-09', '2026-10', '2026-11', '2026-12',
].map(vazio);
HIST[9] = { mes: '2026-10', estado: 'paga', pagas: 1, vencidas: 0, abertas: 0, canceladas: 0 };
HIST[10] = { mes: '2026-11', estado: 'vencida', pagas: 1, vencidas: 1, abertas: 0, canceladas: 0 };
HIST[11] = { mes: '2026-12', estado: 'aberta', pagas: 0, vencidas: 0, abertas: 1, canceladas: 0 };

const KPIS = {
  mrr: 200, mrr_delta: 0, churn_count: 0, churn_rate: 0,
  next_charge_when: 'amanhã', next_charge_value: 100, next_charge_count: 1,
  failed_count: 0, retrying_count: 0, active_count: 2, paying_count: 1, trialing_count: 0, paused_count: 0, total_ltv: 0,
  status_counts: { em_dia: 2, retentando: 0, falhou: 0, pausada: 0, cancelada: 0 },
};

const sub = (id: number, client: string, extra: Record<string, unknown> = {}) => ({
  id, client, cnpj: null, plan_id: 1, plan_name: 'Plano Teste', plan_cycle: 'mensal',
  since: null, method: 'boleto', status: 'em_dia', retry: null, retry_max: 3,
  next_at: '2026-12-28', next_value: 100, cobra: 100, por_mes: 100, proxima_fatura: 100, teste_ate: null, os: null, is_pinned: false,
  // paid/missed de vida toda: NÃO podem mais pintar o histórico (era a estimativa).
  paid: 9, missed: 7, ltv: 900,
  contact: { name: client, phone: '0000', email: null }, note: null,
  fiscal: { type: 'none', channels: [], last_nf: null },
  pix_automatico: null, cartao_recorrente: null,
  churn_reason: null, paused_until: null, canceled_at: null,
  historico: HIST,
  ...extra,
});

function pagina(rows: any[]) {
  return render(
    <RecurringBillingIndex
      {...({
        filters: { status_visual: '', when: 'any', busca: '' }, tab: 'assinaturas', kpis: KPIS, plans: [],
        subscriptions: { data: rows, meta: { current_page: 1, last_page: 1, per_page: 50, total: rows.length } },
      } as any)}
    />,
  );
}

/** matchMedia do jsdom não existe: simula a largura pela query do hook. */
function largura(estreita: boolean) {
  vi.stubGlobal('matchMedia', (q: string) => ({
    matches: estreita && q.includes('max-width: 1099px'),
    media: q, onchange: null,
    addEventListener: vi.fn(), removeEventListener: vi.fn(),
    addListener: vi.fn(), removeListener: vi.fn(), dispatchEvent: vi.fn(),
  }));
}

beforeEach(() => {
  localStorage.setItem('oimpresso.rec.tour-done', '1');
  vi.stubGlobal('fetch', vi.fn(() => Promise.resolve({ ok: true, json: () => Promise.resolve({ events: [] }) })));
});
afterEach(() => {
  cleanup();
  vi.clearAllMocks();
  vi.unstubAllGlobals();
});

describe('UC-RBSUB-17 · o histórico de faturas é o que o servidor contou', () => {
  it('UC-RBSUB-17 · 12 células na ordem do servidor, cada uma com a situação e o texto medidos', () => {
    render(<HistoricoPagamentos historico={HIST} />);
    const lista = screen.getByRole('list', { name: 'Faturas dos últimos 12 meses' });
    const celulas = within(lista).getAllByRole('listitem');
    expect(celulas).toHaveLength(12);
    expect(celulas.map((c) => c.getAttribute('data-estado')).slice(8)).toEqual(['sem', 'paga', 'vencida', 'aberta']);
    expect(celulas[11].getAttribute('aria-label')).toMatch(/dezembro de 2026 — 1 fatura: 1 em aberto$/);
    expect(celulas[10].getAttribute('aria-label')).toMatch(/novembro de 2026 — 2 faturas: 1 paga, 1 vencida sem pagamento$/);
    expect(celulas[0].getAttribute('aria-label')).toMatch(/janeiro de 2026 — sem fatura$/);
  });

  it('UC-RBSUB-17 · a legenda soma os 12 meses medidos (não os contadores da vida toda)', () => {
    render(<HistoricoPagamentos historico={HIST} />);
    expect(screen.getByText(/paga \(2\)/)).toBeTruthy();
    expect(screen.getByText(/vencida \(1\)/)).toBeTruthy();
    expect(screen.getByText(/em aberto \(1\)/)).toBeTruthy();
  });

  it('UC-RBSUB-17 · descreverMes nunca afirma o que não foi contado', () => {
    expect(descreverMes(vazio('2026-01'))).toBe('sem fatura');
    expect(descreverMes({ mes: '2026-02', estado: 'cancelada', pagas: 0, vencidas: 0, abertas: 0, canceladas: 2 }))
      .toBe('2 faturas: 2 canceladas');
  });

  it('UC-RBSUB-17 · sem histórico no payload diz "indisponível" em vez de inventar células', () => {
    render(<HistoricoPagamentos historico={undefined} />);
    expect(screen.getByText('Histórico de faturas indisponível.')).toBeTruthy();
    expect(screen.queryByRole('list')).toBeNull();
  });

  it('UC-RBSUB-17 · no detalhe da Page, as células vêm do `historico`, não de paid/missed', () => {
    largura(false);
    pagina([sub(1, 'Cliente Alfa')]);
    const detalhe = screen.getByRole('complementary', { name: 'Detalhe da assinatura' });
    const celulas = within(detalhe).getAllByRole('listitem').filter((li) => li.hasAttribute('data-estado'));
    expect(celulas).toHaveLength(12);
    // paid=9/missed=7 na estimativa antiga pintavam meses de "falhou"; o servidor contou só 1 vencida.
    expect(celulas.filter((c) => c.getAttribute('data-estado') === 'vencida')).toHaveLength(1);
  });
});

describe('UC-RBSUB-18 · abaixo de 1100px o detalhe abre por cima da lista', () => {
  it('UC-RBSUB-18 · em 1100px ou mais o detalhe é a 3ª coluna e não há dialog', () => {
    largura(false);
    pagina([sub(1, 'Cliente Alfa'), sub(2, 'Cliente Beta')]);
    expect(screen.getByRole('complementary', { name: 'Detalhe da assinatura' })).toBeTruthy();
    expect(screen.queryByRole('dialog')).toBeNull();
  });

  it('UC-RBSUB-18 · estreita: sem 3ª coluna; abrir a linha mostra o dialog com o cliente e "Voltar para a lista"', async () => {
    largura(true);
    pagina([sub(1, 'Cliente Alfa'), sub(2, 'Cliente Beta')]);
    expect(screen.queryByRole('complementary', { name: 'Detalhe da assinatura' })).toBeNull();
    expect(screen.queryByRole('dialog')).toBeNull();

    const linha = screen.getByRole('button', { name: 'Abrir assinatura de Cliente Beta' });
    expect(linha.getAttribute('aria-haspopup')).toBe('dialog');
    expect(linha.getAttribute('aria-expanded')).toBe('false');
    fireEvent.click(linha);

    const dialogo = await screen.findByRole('dialog');
    expect(within(dialogo).getByRole('heading', { name: 'Cliente Beta' })).toBeTruthy();
    expect(linha.getAttribute('aria-expanded')).toBe('true');

    fireEvent.click(within(dialogo).getByRole('button', { name: /Voltar para a lista/ }));
    await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull());
    expect(linha.getAttribute('aria-expanded')).toBe('false');
  });

  it('UC-RBSUB-18 · estreita: Esc fecha o dialog, e j/k não andam a lista por trás dele', async () => {
    largura(true);
    pagina([sub(1, 'Cliente Alfa'), sub(2, 'Cliente Beta')]);
    fireEvent.click(screen.getByRole('button', { name: 'Abrir assinatura de Cliente Alfa' }));
    const dialogo = await screen.findByRole('dialog');

    fireEvent.keyDown(window, { key: 'j' });
    expect(within(dialogo).getByRole('heading', { name: 'Cliente Alfa' })).toBeTruthy();

    fireEvent.keyDown(dialogo, { key: 'Escape' });
    await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull());
  });
});

describe('US-FIN-102 · conserto do filtro por loja', () => {
  it('US-FIN-102 · sem os pagamentos, o contrato abre com o valor e sem os quadros de pago ou vencido', () => {
    largura(false);
    pagina([sub(1, 'Cliente Um', { paid: null, missed: null, ltv: null, historico: null })]);
    fireEvent.click(screen.getAllByText('Cliente Um')[0]);
    expect(screen.queryByText('Já pagou, no total')).toBeNull();
    expect(screen.queryByRole('list', { name: 'Faturas dos últimos 12 meses' })).toBeNull();
    cleanup();
    pagina([sub(1, 'Cliente Um')]);
    fireEvent.click(screen.getAllByText('Cliente Um')[0]);
    expect(screen.getByText('Já pagou, no total')).toBeTruthy();
    expect(screen.getByRole('list', { name: 'Faturas dos últimos 12 meses' })).toBeTruthy();
  });
});
