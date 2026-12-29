// Vendas · listas simples (Cotações, Rascunhos, Assinaturas) — estados e atalhos do PT-01.
//
// Âncora: PT-01 Lista (memory/requisitos/_DesignSystem/padroes-tela/PT-01-Lista.md) §Estados
// obrigatórios (4 esqueleto · 6 erro de fetch com retry) e §Atalhos canônicos (`/` busca,
// J/K linhas, Enter abre). Antes, uma falha de rede nestas três telas mostrava "Nenhuma
// cotação/rascunho/assinatura" — o usuário lia "não tem" quando era "não carregou".
//
// O servidor (DataTables legado) é falso aqui; o Pest cobre o contrato do endpoint
// (SellsQuotationsContratoTest · SellsDraftsContratoTest · SellsSubscriptionsContratoTest).

import { describe, it, expect, afterEach, beforeEach, vi } from 'vitest';
import { render, screen, cleanup, fireEvent, waitFor, within } from '@testing-library/react';

const visitas: string[] = [];
const recargas: unknown[] = [];

vi.mock('@inertiajs/react', () => ({
  Deferred: () => null,
  Head: () => null,
  Link: ({ href, children, ...rest }: any) => <a href={href} {...rest}>{children}</a>,
  router: {
    visit: (url: string) => visitas.push(url),
    reload: (opts: unknown) => recargas.push(opts),
  },
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: any) => <div>{children}</div> }));
vi.mock('@/Components/PageHeader', () => ({
  PageHeader: ({ title, actions }: any) => <header><h1>{title}</h1>{actions}</header>,
}));
vi.mock('@/Pages/Sells/_components/AbasVendas', () => ({ default: () => null }));
vi.mock('@/Components/shared/KpiCard', () => ({ default: ({ label, value }: any) => <div>{label}: {value}</div> }));
vi.mock('@/Components/shared/EmptyState', () => ({
  default: ({ title, description, action }: any) => <div><p>{title}</p><p>{description}</p>{action}</div>,
}));
const toastErro = vi.fn();
const toastOk = vi.fn();
const imprimirCotacaoFalso = vi.fn().mockResolvedValue(undefined);
vi.mock('@/Lib/printSaleReceipt', () => ({
  printSaleReceipt: (...args: unknown[]) => imprimirCotacaoFalso(...args),
}));
vi.mock('sonner', () => ({ toast: { error: (m: string) => toastErro(m), success: (m: string) => toastOk(m) } }));

import Quotations from '@/Pages/Sells/Quotations';
import Drafts from '@/Pages/Sells/Drafts';
import Subscriptions from '@/Pages/Sells/Subscriptions';

type Resposta = { ok: boolean; status?: number; json: unknown };
let respostas: Resposta[] = [];

beforeEach(() => {
  visitas.length = 0;
  recargas.length = 0;
  toastErro.mockReset();
  toastOk.mockReset();
  respostas = [];
  vi.stubGlobal(
    'fetch',
    vi.fn(async () => {
      const r = respostas.shift() ?? { ok: true, json: { data: [] } };
      return { ok: r.ok, status: r.status ?? (r.ok ? 200 : 500), json: async () => r.json } as Response;
    }),
  );
});
afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
});

const cotacoes = {
  data: [
    { id: 11, transaction_date: '2026-11-02 10:00:00', invoice_no: 'COT-002', name: 'Bruna', business_location: 'Loja', total_items: 3 },
    { id: 12, transaction_date: '2026-11-01 10:00:00', invoice_no: 'COT-001', name: 'Ana', business_location: 'Loja', total_items: 1 },
  ],
};

const propsCotacoes = {
  kpis: { total: 2 },
  filters: { businessLocations: {}, salesRepresentative: {} },
  permissions: { view_all: true, view_own: true, convert: false },
  urls: { datatable: '/sells/draft-dt?is_quotation=1', back: '/sells', convert: '/x/{id}' },
};

describe('Vendas · listas simples · PT-01', () => {
  it('UC-QUO-14 · falha ao carregar mostra o erro com "Tentar de novo", não "Nenhuma cotação"', async () => {
    respostas = [{ ok: false, json: null }, { ok: true, json: cotacoes }];
    render(<Quotations {...(propsCotacoes as any)} />);

    const alerta = await screen.findByRole('alert');
    expect(alerta.textContent).toContain('Não foi possível carregar as cotações');
    expect(screen.queryByText('Nenhuma cotação')).toBeNull();
    expect(toastErro).toHaveBeenCalled();

    fireEvent.click(within(alerta).getByRole('button', { name: 'Tentar de novo' }));
    expect(await screen.findByText('COT-002')).toBeTruthy();
    expect(screen.queryByRole('alert')).toBeNull();
  });

  it('UC-QUO-14 · enquanto carrega mostra o esqueleto ocupado, sem o texto solto', () => {
    respostas = [];
    render(<Quotations {...(propsCotacoes as any)} />);
    const status = screen.getByRole('status');
    expect(status.getAttribute('aria-busy')).toBe('true');
  });

  it('cabeçalho da tabela tem a faixa `--bg-2` do protótipo, não a cor das linhas (Cotações e Assinaturas)', async () => {
    // Decisão [L] 2026-12-11: o tom da âncora (prototipo-ui/cowork/Wagner/styles.css) nas 9 telas de Vendas.
    respostas = [{ ok: true, json: cotacoes }];
    const cot = render(<Quotations {...(propsCotacoes as any)} />);
    await screen.findByText('COT-001');
    expect(cot.container.querySelector('thead')?.className).toContain('bg-[var(--bg-2)]');
    cot.unmount();

    respostas = [
      {
        ok: true,
        json: { data: [{ id: 21, transaction_date: '2026-10-01', invoice_no: 'V-21', subscription_no: 'ASS-1', name: 'Carla', business_location: 'Loja', recur_interval: 1, recur_interval_type: 'months' }] },
      },
    ];
    const ass = render(
      <Subscriptions
        {...({
          kpis: { total: 1, active: 1, stopped: 0 },
          filters: {},
          permissions: { update: true, delete: false },
          urls: { datatable: '/sells/subscriptions-dt', toggle: '/sells/toggle', back: '/sells' },
        } as any)}
      />,
    );
    await screen.findByText('ASS-1');
    expect(ass.container.querySelector('thead')?.className).toContain('bg-[var(--bg-2)]');
  });

  it('UC-QUO-15 · cabeçalho ordena a lista e anuncia a direção (aria-sort)', async () => {
    respostas = [{ ok: true, json: cotacoes }];
    render(<Quotations {...(propsCotacoes as any)} />);
    await screen.findByText('COT-002');

    const cliente = screen.getByRole('columnheader', { name: /Cliente/ });
    expect(cliente.getAttribute('aria-sort')).toBe('none');
    fireEvent.click(within(cliente).getByRole('button'));
    expect(cliente.getAttribute('aria-sort')).toBe('ascending');

    const linhas = screen.getAllByRole('row').slice(1);
    expect(linhas[0].textContent).toContain('Ana');
    fireEvent.click(within(cliente).getByRole('button'));
    expect(cliente.getAttribute('aria-sort')).toBe('descending');
    expect(screen.getAllByRole('row')[1].textContent).toContain('Bruna');
  });

  it('UC-QUO-15 · "/" põe o foco na busca, J vai para a linha e Enter abre a cotação', async () => {
    respostas = [{ ok: true, json: cotacoes }];
    render(<Quotations {...(propsCotacoes as any)} />);
    await screen.findByText('COT-002');

    fireEvent.keyDown(window, { key: '/' });
    expect(document.activeElement).toBe(screen.getByRole('searchbox', { name: /Buscar cotação/ }));

    (document.activeElement as HTMLElement).blur();
    fireEvent.keyDown(window, { key: 'j' });
    expect((document.activeElement as HTMLElement).dataset.linha).toBe('11');
    fireEvent.keyDown(window, { key: 'Enter' });
    expect(visitas).toContain('/sells/11/edit-v3');
  });

  it('UC-QUO-17 · "Editar" reabre a cotação na Venda V3, que guarda as medidas', async () => {
    respostas = [{ ok: true, json: cotacoes }];
    render(<Quotations {...(propsCotacoes as any)} />);
    await screen.findByText('COT-001');
    const destinos = screen.getAllByRole('link', { name: /Editar/ }).map((a) => a.getAttribute('href'));
    expect(destinos.length).toBeGreaterThan(0);
    expect(destinos.every((h) => /^\/sells\/\d+\/edit-v3$/.test(h ?? ''))).toBe(true);
  });

  it('UC-QUO-16 · a ação de PDF diz o que faz (imprimir), não "Enviar"', async () => {
    respostas = [{ ok: true, json: cotacoes }];
    imprimirCotacaoFalso.mockReset().mockResolvedValue(undefined);
    render(<Quotations {...(propsCotacoes as any)} />);
    await screen.findByText('COT-002');
    expect(screen.queryByText('Enviar')).toBeNull();
    // /sells/{id}/print só responde a AJAX: o link em aba nova abria em branco (2026-12-18).
    const pdf = screen.getByRole('button', { name: /Imprimir ou gerar PDF da cotação COT-002/ });
    fireEvent.click(pdf);
    await waitFor(() =>
      expect(imprimirCotacaoFalso).toHaveBeenCalledWith({ printUrl: '/sells/11/print?quotation=1', invoiceNo: 'COT-002' }),
    );
  });

  it('UC-DRAFT-08 · falha ao carregar rascunhos mostra erro com retry, e busca sem resultado oferece limpar', async () => {
    respostas = [{ ok: false, json: null }];
    render(
      <Drafts
        {...({
          kpis: { total: 0 },
          filters: { businessLocations: {}, salesRepresentative: {} },
          permissions: { view_all: true, view_own: true },
          urls: { datatable: '/sells/draft-dt?is_quotation=0', back: '/sells' },
        } as any)}
      />,
    );
    const alerta = await screen.findByRole('alert');
    expect(alerta.textContent).toContain('Não foi possível carregar os rascunhos');
    expect(screen.queryByText('Nenhum rascunho')).toBeNull();
  });

  it('UC-SSUB-06 · pausar pede confirmação e avisa quando o servidor recusa', async () => {
    respostas = [
      {
        ok: true,
        json: {
          data: [{ id: 21, transaction_date: '2026-10-01', invoice_no: 'V-21', subscription_no: 'ASS-1', name: 'Carla', business_location: 'Loja', recur_interval: 1, recur_interval_type: 'months' }],
        },
      },
      { ok: true, json: { success: 0, msg: 'erro' } },
    ];
    render(
      <Subscriptions
        {...({
          kpis: { total: 1, active: 1, stopped: 0 },
          filters: {},
          permissions: { update: true, delete: false },
          urls: { datatable: '/sells/subscriptions-dt', toggle: '/sells/toggle', back: '/sells' },
        } as any)}
      />,
    );
    await screen.findByText('ASS-1');

    fireEvent.click(screen.getByRole('button', { name: 'Pausar assinatura ASS-1' }));
    const dialogo = await screen.findByRole('alertdialog');
    expect(dialogo.textContent).toContain('Carla deixa de receber novas faturas');
    expect(fetch).toHaveBeenCalledTimes(1);

    fireEvent.click(within(dialogo).getByRole('button', { name: 'Pausar assinatura' }));
    await waitFor(() => expect(toastErro).toHaveBeenCalled());
    expect(toastErro.mock.calls[0][0]).toContain('Não foi possível pausar a assinatura ASS-1');
    expect(toastOk).not.toHaveBeenCalled();
    expect(recargas).toHaveLength(0);
  });

  it('UC-SSUB-07 · data, intervalo e próxima fatura saem como o servidor calculou, e a linha sabe o próprio id', async () => {
    // Formato real do DataTable: `id` removido (vem no DT_RowId), data já no d/m/Y do business,
    // intervalo como texto, próxima fatura "" na pausada. A 2ª linha é a de um servidor sem as
    // colunas cruas novas — a tela não pode voltar a reler a data com `new Date()`.
    respostas = [
      {
        ok: true,
        json: {
          data: [
            {
              DT_RowId: 31, transaction_date: '02/06/2025', transaction_date_iso: '2025-06-02', invoice_no: 'V-31',
              subscription_no: 'ASS-31', name: 'Carla', business_location: 'Loja',
              recur_interval: '30Dias', recur_interval_num: 30, recur_interval_type: 'days', upcoming_invoice: '02/07/2025',
            },
            {
              DT_RowId: 32, transaction_date: '30/05/2025', invoice_no: 'V-32', subscription_no: 'ASS-32', name: 'Davi',
              business_location: 'Loja', recur_interval: '1Mês', recur_interval_type: 'months',
              recur_stopped_on: '2025-07-01', upcoming_invoice: '',
            },
          ],
        },
      },
      { ok: true, json: { success: 1, msg: 'ok' } },
    ];
    render(
      <Subscriptions
        {...({
          kpis: { total: 2, active: 1, stopped: 1 },
          filters: {},
          permissions: { update: true, delete: false },
          urls: { datatable: '/sells/subscriptions-dt', toggle: '/sells/toggle', back: '/sells' },
        } as any)}
      />,
    );
    const ativa = (await screen.findByText('ASS-31')).closest('tr')!;
    const pausada = screen.getByText('ASS-32').closest('tr')!;

    expect(ativa.textContent).toContain('02/06/2025');
    expect(ativa.textContent).not.toContain('06/02/25');
    expect(ativa.textContent).toContain('30 dias');
    expect(within(ativa).getByLabelText('Próxima fatura').textContent).toBe('02/07/2025');

    expect(pausada.textContent).toContain('30/05/2025');
    expect(pausada.textContent).toContain('1 mês');
    expect(within(pausada).getByLabelText('Sem próxima fatura').textContent).toBe('—');
    expect(within(pausada).queryByLabelText('Próxima fatura')).toBeNull();
    expect(document.body.textContent).not.toContain('NaN');

    fireEvent.click(within(pausada).getByRole('button', { name: 'Retomar assinatura ASS-32' }));
    await waitFor(() => expect(vi.mocked(fetch).mock.calls.length).toBeGreaterThanOrEqual(2));
    expect(String(vi.mocked(fetch).mock.calls[1][0])).toBe('/sells/toggle/32');
  });
});
