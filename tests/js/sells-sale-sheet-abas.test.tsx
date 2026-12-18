// Consulta de vendas — a gaveta da venda segue o protótipo: cabeçalho, painel Etapa e abas.
//
// Cobre UC-SIDX-17 e o lugar do checklist da nota, UC-SH-10 (resources/js/Pages/Sells/Index.casos.md). Gabarito: `VendaDetailDrawer` em
// prototipo-ui/cowork/Wagner/vendas-page.jsx + `OiEtapaPainel` em fsm-etapa.jsx.
//
// Lane: Vitest do `Frontend / Vite build` (.github/workflows/ci.yml).
// Comando: npx vitest run tests/js/sells-sale-sheet-abas.test.tsx

import { describe, it, expect, afterEach, vi } from 'vitest';
import { render, screen, cleanup, fireEvent, within } from '@testing-library/react';
import type { ReactNode } from 'react';

// A gaveta vive dentro da página Inertia; aqui ela é montada sozinha (o SubNav das abas lê a URL).
vi.mock('@inertiajs/react', () => ({
  usePage: () => ({ props: {}, url: '/sells' }),
  router: { get: vi.fn(), visit: vi.fn(), post: vi.fn(), reload: vi.fn() },
  Link: ({ href, children, ...resto }: { href: string; children: ReactNode }) => <a href={href} {...resto}>{children}</a>,
}));

import SaleSheet from '@/Pages/Sells/_components/SaleSheet';

const VENDA = {
  id: 42,
  invoice_no: 'V-7834',
  transaction_date: '2026-05-14T08:50:00',
  final_total: 1520,
  total_paid: 0,
  tax_amount: 0,
  discount_amount: 0,
  discount_type: 'fixed',
  shipping_charges: 0,
  payment_status: 'due',
  shipping_status: null,
  status: 'final',
  additional_notes: null,
  customer: { name: 'Cliente Fictício Ltda', secondary: null, mobile: null, email: null },
  location: { name: 'Loja 1' },
  lines: [
    { id: 1, product_name: 'Banner lona', product_sku: 'BAN-01', quantity: 2, unit_price: 500, discount: 0, subtotal: 1000 },
    { id: 2, product_name: 'Adesivo', product_sku: 'ADE-02', quantity: 4, unit_price: 130, discount: 0, subtotal: 520 },
  ],
  payments: [],
  urls: { edit: '/sells/42/edit', print: '/sells/42/print', sell_return_add: null, editar_v3: null },
  duplicated_from: null,
  duplicated_into: [],
  cobranca: null,
  fiscal_liberado: true,
};

const FSM = {
  transaction_id: 42,
  in_pipeline: true,
  current_stage: { id: 3, key: 'aprovado', name: 'Aprovado', is_terminal: false, is_cancelled: false },
  process: { name: 'Venda' },
  stages: [
    { key: 'orcamento', name: 'Orçamento', is_terminal: false, is_cancelled: false },
    { key: 'aprovado', name: 'Aprovado', is_terminal: false, is_cancelled: false },
    { key: 'faturado', name: 'Faturado', is_terminal: true, is_cancelled: false },
    { key: 'perdido', name: 'Perdido', is_terminal: true, is_cancelled: true },
  ],
  actions: [],
};

// O endpoint devolve do mais novo pro mais antigo.
const LINHA = {
  transaction_id: 42,
  count: 2,
  events: [
    { type: 'payment', occurred_at: '2026-05-14T09:10:00', user: null, icon: 'CreditCard', tone: 'green', title: 'Pagamento recebido', description: null, payload: null },
    { type: 'activity', occurred_at: '2026-05-14T08:50:00', user: null, icon: 'FileText', tone: 'neutral', title: 'Venda registrada', description: null, payload: null },
  ],
};

// GET /sells/{id}/faturar-receber com a flag da venda V3 ligada (US-SELL-084).
const FATURAR = {
  data: {
    ligado: true,
    venda: { id: 42, numero: 'V-7834', valor: 1520, status: 'final' },
    prontidao: {
      pronto: false,
      faltam: 1,
      itens: [
        { chave: 'finalizada', ok: true, informativo: false, texto: 'Venda finalizada.', onde: null, link: null },
        { chave: 'certificado', ok: false, informativo: false, texto: 'Sem certificado A1.', onde: 'Fiscal › Certificado', link: '/nfe-brasil/certificados' },
      ],
    },
    recebivel: {
      situacao: 'a_receber', texto: 'Em aberto.', valor_total: 1520, valor_recebido: 0, valor_aberto: 1520,
      vencimento: '2026-12-30', recebido_em: null, titulo_id: 9, conta_bancaria: true,
    },
    pode: { receber: false },
  },
};

const resposta = (corpo: unknown) => ({ ok: true, status: 200, json: async () => corpo });

afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
  vi.restoreAllMocks();
});

function montar() {
  vi.spyOn(console, 'error').mockImplementation(() => {});
  vi.stubGlobal(
    'fetch',
    vi.fn(async (url: string) => {
      if (String(url).includes('/sheet-data')) return resposta(VENDA);
      if (String(url).includes('fsm-actions')) return resposta(FSM);
      if (String(url).includes('timeline-unified')) return resposta(LINHA);
      if (String(url).includes('/faturar-receber')) return resposta(FATURAR);
      return resposta({});
    }),
  );
  render(<SaleSheet saleId={42} open onOpenChange={() => {}} />);
}

describe('UC-SIDX-17 · A gaveta da venda segue o protótipo', () => {
  it('UC-SIDX-17 cabeçalho: nº, cliente como título e total; a gaveta segue se chamando "Venda <nº>"', async () => {
    montar();
    const gaveta = await screen.findByRole('dialog', { name: /Venda V-7834/ });
    expect(within(gaveta).getByText('#V-7834')).toBeTruthy();
    expect(within(gaveta).getByText('Cliente Fictício Ltda')).toBeTruthy();
  });

  it('UC-SIDX-17 painel Etapa: trilha na ordem do processo, sem a etapa lateral de perda', async () => {
    montar();
    const trilha = await screen.findByRole('list', { name: 'Etapas do processo' });
    const nomes = within(trilha).getAllByRole('listitem').map((li) => li.textContent);
    expect(nomes).toEqual(['Orçamento', 'Aprovado', 'Faturado']);
  });

  it('UC-SIDX-17 abas: abre em Itens com os itens em cartões; Pagamento mostra o saldo', async () => {
    montar();
    const abas = await screen.findByRole('tablist', { name: 'Abas da venda' });
    const rotulos = within(abas).getAllByRole('tab').map((t) => t.textContent);
    expect(rotulos).toEqual(['Itens2', 'Fiscal', 'Pagamento', 'Timeline', '✦ IA']);
    expect(screen.getByText('Banner lona')).toBeTruthy();
    expect(screen.getByText('Adesivo')).toBeTruthy();

    // Lápis de cada item leva à tela Editar da venda (onde quantidade e preço se mudam).
    const lapis = screen.getByRole('link', { name: 'Editar Banner lona na tela Editar da venda' });
    expect(lapis.getAttribute('href')).toBe('/sells/42/edit');
    expect(screen.getAllByTestId('venda-item-editar')).toHaveLength(2);

    fireEvent.click(within(abas).getByRole('tab', { name: /Pagamento/ }));
    const painel = screen.getByRole('tabpanel');
    expect(within(painel).getByText('Saldo')).toBeTruthy();
    expect(within(painel).queryByText('Banner lona')).toBeNull();
  });

  it('UC-SIDX-17 Timeline: linha do tempo do protótipo, do evento mais antigo pro mais novo', async () => {
    montar();
    const abas = await screen.findByRole('tablist', { name: 'Abas da venda' });
    fireEvent.click(within(abas).getByRole('tab', { name: 'Timeline' }));
    expect(await screen.findByText('Linha do tempo')).toBeTruthy();
    const titulos = within(screen.getByRole('tabpanel'))
      .getAllByText(/Venda registrada|Pagamento recebido/)
      .map((el) => el.textContent);
    expect(titulos).toEqual(['Venda registrada', 'Pagamento recebido']);
  });
});

describe('UC-SH-10 · O checklist da nota fica na aba Fiscal, não entre a etapa e as abas', () => {
  it('UC-SH-10 o "Pronto para faturar" só aparece ao abrir a aba Fiscal', async () => {
    montar();
    const abas = await screen.findByRole('tablist', { name: 'Abas da venda' });
    // Aberta em Itens: nada do checklist na gaveta (antes ele vinha acima das abas e as empurrava).
    expect(screen.queryByText('Pronto para faturar')).toBeNull();
    expect(screen.queryByText('Sem certificado A1.')).toBeNull();

    fireEvent.click(within(abas).getByRole('tab', { name: 'Fiscal' }));
    const painel = screen.getByRole('tabpanel');
    expect(await within(painel).findByText('Pronto para faturar')).toBeTruthy();
    expect(within(painel).getByText('Falta 1 item para emitir a nota.')).toBeTruthy();
    expect(within(painel).getByText('Sem certificado A1.')).toBeTruthy();
    // O a receber não vem junto para a aba Fiscal.
    expect(within(painel).queryByText('Recebimento')).toBeNull();
  });
});
