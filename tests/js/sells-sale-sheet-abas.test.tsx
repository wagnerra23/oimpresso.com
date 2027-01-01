// Consulta de vendas — a gaveta da venda segue o protótipo: cabeçalho, painel Etapa e abas.
//
// Cobre UC-SIDX-17, o lugar de faturar e receber na gaveta, UC-SH-10 e UC-SH-15, e quanto o "Receber" recebe,
// UC-SH-30 e UC-SH-31 (resources/js/Pages/Sells/Index.casos.md). Gabarito: `VendaDetailDrawer` em
// prototipo-ui/cowork/Wagner/vendas-page.jsx + `OiEtapaPainel` em fsm-etapa.jsx.
//
// Lane: Vitest do `Frontend / Vite build` (.github/workflows/ci.yml).
// Comando: npx vitest run tests/js/sells-sale-sheet-abas.test.tsx

import { describe, it, expect, afterEach, vi } from 'vitest';
import { act, render, screen, cleanup, fireEvent, waitFor, within } from '@testing-library/react';
import type { ReactNode } from 'react';

// A gaveta vive dentro da página Inertia; aqui ela é montada sozinha (o SubNav das abas lê a URL).
vi.mock('@inertiajs/react', () => ({
  usePage: () => ({ props: {}, url: '/sells' }),
  router: { get: vi.fn(), visit: vi.fn(), post: vi.fn(), reload: vi.fn(), on: () => () => {} },
  Head: () => null,
  Link: ({ href, children, ...resto }: { href: string; children: ReactNode }) => <a href={href} {...resto}>{children}</a>,
}));

vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: ReactNode }) => <>{children}</> }));

import SellsIndex from '@/Pages/Sells/Index';
import SaleSheet from '@/Pages/Sells/_components/SaleSheet';
import { abaDoLink, type AbaVenda } from '@/Pages/Sells/_components/sale-sheet/abasDaVenda';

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
      resumo: 'Falta 1 item para emitir a nota.',
      itens: [
        { chave: 'finalizada', ok: true, informativo: false, texto: 'Venda finalizada.', onde: null, link: null },
        { chave: 'certificado', ok: false, informativo: false, texto: 'Sem certificado A1.', onde: 'Fiscal › Certificado', link: '/nfe-brasil/certificados' },
      ],
    },
    recebivel: {
      situacao: 'a_receber', texto: 'A receber.', valor_total: 1520, valor_recebido: 0, valor_aberto: 1520,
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
  window.history.replaceState(null, '', '/');
});

function servidor(venda: unknown = VENDA) {
  vi.spyOn(console, 'error').mockImplementation(() => {});
  vi.stubGlobal(
    'fetch',
    vi.fn(async (url: string) => {
      if (String(url).includes('/sells-list-json')) return resposta({ data: [], total: 0, current_page: 1, last_page: 1, per_page: 50 });
      if (String(url).includes('/sheet-data')) return resposta(venda);
      if (String(url).includes('fsm-actions')) return resposta(FSM);
      if (String(url).includes('timeline-unified')) return resposta(LINHA);
      if (String(url).includes('/faturar-receber')) return resposta(FATURAR);
      return resposta({});
    }),
  );
}

function montar(initialAba?: AbaVenda) {
  servidor();
  render(<SaleSheet saleId={42} open onOpenChange={() => {}} initialAba={initialAba} />);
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

  it('UC-SIDX-17 link com aba: a venda abre direto na Fiscal; aba que não existe abre em Itens', async () => {
    expect(abaDoLink('fiscal')).toBe('fiscal');
    expect(abaDoLink('nao-existe')).toBeUndefined();
    expect(abaDoLink(null)).toBeUndefined();

    montar(abaDoLink('fiscal'));
    const abas = await screen.findByRole('tablist', { name: 'Abas da venda' });
    expect(within(abas).getByRole('tab', { name: 'Fiscal' }).getAttribute('aria-selected')).toBe('true');
    expect(screen.queryByText('Banner lona')).toBeNull();
  });

  it('UC-SIDX-17 abas: abre em Itens com os itens em cartões; Pagamento mostra o saldo', async () => {
    montar();
    const abas = await screen.findByRole('tablist', { name: 'Abas da venda' });
    const rotulos = within(abas).getAllByRole('tab').map((t) => t.textContent);
    expect(rotulos).toEqual(['Itens2', 'Fiscal', 'Pagamento', 'Histórico', '✦ IA']);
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

  it('UC-SIDX-17 Histórico: linha do tempo do protótipo, do evento mais antigo pro mais novo', async () => {
    montar();
    const abas = await screen.findByRole('tablist', { name: 'Abas da venda' });
    fireEvent.click(within(abas).getByRole('tab', { name: 'Histórico' }));
    expect(await screen.findByText('Linha do tempo')).toBeTruthy();
    const titulos = within(screen.getByRole('tabpanel'))
      .getAllByText(/Venda registrada|Pagamento recebido/)
      .map((el) => el.textContent);
    expect(titulos).toEqual(['Venda registrada', 'Pagamento recebido']);
  });
});

describe('UC-VLOJ-797 · a lixeira só no recebimento que pode sair', () => {
  it('o do banco e o troco aparecem sem lixeira, e o troco com o nome dele', async () => {
    const pg = (id: number, amount: number, method: string, troco = false) => ({ id, amount, method, paid_on: '2026-12-20 10:00:00', note: null, troco });
    servidor({ ...VENDA, payments: [pg(1, 100, 'cash'), pg(2, 20, 'cash', true), pg(3, 50, 'bank_transfer')], excluir_pagamentos: [1] });
    render(<SaleSheet saleId={42} open onOpenChange={() => {}} initialAba="pagamento" />);
    expect(await screen.findByText(/^Troco em /)).toBeTruthy();
    expect(screen.getAllByRole('button', { name: /^Excluir o recebimento de/ })).toHaveLength(1);
    expect(screen.getByRole('button', { name: /^Excluir o recebimento de.*100,00/ })).toBeTruthy();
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
    expect(await within(painel).findByText('Falta 1 item para emitir a nota.')).toBeTruthy();
    expect(within(painel).getByText('Sem certificado A1.')).toBeTruthy();
    // O a receber não vem junto para a aba Fiscal.
    expect(within(painel).queryByText('Recebimento')).toBeNull();
  });

  const abrirFiscal = async (prontidao: object, venda: object = {}) => {
    const pedidos: string[] = [];
    vi.stubGlobal('fetch', vi.fn(async (url: string) => {
      pedidos.push(String(url));
      if (String(url).includes('/sheet-data')) return resposta({ ...VENDA, ...venda });
      if (String(url).includes('fsm-actions')) return resposta(FSM);
      if (String(url).includes('/faturar-receber')) return resposta({ data: { ...FATURAR.data, prontidao } });
      return resposta({ data: [], emissoes: [] });
    }));
    render(<SaleSheet saleId={42} open onOpenChange={() => {}} initialAba="fiscal" />);
    await screen.findByRole('button', { name: 'Resumo' }).catch(() => null);
    return pedidos;
  };

  it('UC-SH-35 a frase é a do servidor, o aviso não conta como falta, e a recusa traz o botão que resolve', async () => {
    const pedidos = await abrirFiscal({
      pronto: false, faltam: 1, resumo: 'Tudo certo para a NFC-e. Para a NF-e, falta 1 item. O que está como aviso não impede a nota.',
      itens: [
        { chave: 'entregue', ok: false, informativo: true, texto: 'A venda ainda não foi entregue.', onde: 'Marque a entrega.', link: null },
        { chave: 'cliente_fiscal', ok: false, informativo: false, texto: 'O cliente está sem CPF ou CNPJ.', onde: 'Cadastro', link: '/x', acao: { label: 'Abrir o cadastro do cliente', url: '/contacts/5' } },
      ],
    });
    expect(await screen.findByText(/^Tudo certo para a NFC-e\. Para a NF-e, falta 1 item\./)).toBeTruthy();
    expect(document.querySelectorAll('[data-falta="1"]').length).toBe(1);
    expect(document.querySelector('[data-chave="entregue"]')!.getAttribute('data-falta')).toBe('0');
    expect(screen.getByRole('link', { name: 'Abrir o cadastro do cliente' }).getAttribute('href')).toBe('/contacts/5');
    expect(pedidos.some((u) => u.endsWith('/faturar-receber?parte=faturar'))).toBe(true);
  });

  it('UC-SH-17 empresa sem o fiscal no pacote não vê a lista de uma nota que ela não emite', async () => {
    const pedidos = await abrirFiscal(FATURAR.data.prontidao, { fiscal_liberado: false });
    await screen.findByRole('tabpanel');
    expect(screen.queryByText('Pronto para faturar')).toBeNull();
    expect(pedidos.some((u) => u.includes('parte=faturar'))).toBe(false);
  });

  it('UC-SIDX-17 no celular o topo empilha e os botões têm altura de dedo; no computador ficam como eram', async () => {
    await abrirFiscal(FATURAR.data.prontidao);
    const editar = await screen.findByRole('link', { name: 'Editar' });
    expect(editar.className).toContain('h-7');
    expect(editar.className).toContain('max-sm:h-11');
    expect(editar.parentElement!.parentElement!.className).toContain('max-sm:flex-col');
    for (const nome of ['Emitir NFC-e', 'Emitir NF-e']) {
      expect((await screen.findByRole('button', { name: nome })).className).toContain('max-sm:min-h-11');
    }
  });
});

describe('UC-SH-15 · O a receber e o "Receber" ficam na aba Pagamento, no cartão do resumo', () => {
  it('UC-SH-15 o título do Financeiro aparece só na aba Pagamento, dentro do cartão do resumo, sem repetir os valores', async () => {
    montar();
    const abas = await screen.findByRole('tablist', { name: 'Abas da venda' });
    expect(document.querySelector('[data-contract="sale-receber"]')).toBeNull();

    fireEvent.click(within(abas).getByRole('tab', { name: /Pagamento/ }));
    const painel = screen.getByRole('tabpanel');
    expect(await within(painel).findByText('Vencimento')).toBeTruthy();
    const receber = painel.querySelector('[data-contract="sale-receber"]') as HTMLElement;
    // Um cartão só: o título do Financeiro continua o resumo Total/Pago/Saldo, logo abaixo dele, na mesma borda.
    const resumo = receber.previousElementSibling as HTMLElement;
    expect(resumo.tagName).toBe('DL');
    expect(within(resumo).getByText('Total')).toBeTruthy();
    expect(within(resumo).getByText('Saldo')).toBeTruthy();
    expect((receber.parentElement as HTMLElement).className).toMatch(/\bborder\b/);
    expect(within(receber).getByText('A receber')).toBeTruthy();
    // Com o Financeiro de acordo com a venda, não repete o que o resumo já mostra.
    expect(within(painel).queryByText('Em aberto')).toBeNull();
    expect(within(painel).queryByText(/No Financeiro o título está com/)).toBeNull();
    expect(within(painel).queryByText('Recebimento')).toBeNull();
    // O checklist da nota não vem junto para a aba Pagamento.
    expect(within(painel).queryByText('Pronto para faturar')).toBeNull();
  });

  it('UC-SH-15 quando o Financeiro discorda da venda, o cartão avisa o recebido e o em aberto de lá', async () => {
    vi.spyOn(console, 'error').mockImplementation(() => {});
    const r = FATURAR.data.recebivel;
    vi.stubGlobal(
      'fetch',
      vi.fn(async (url: string) => {
        const u = String(url);
        if (u.includes('/sheet-data')) return resposta(VENDA);
        if (u.includes('fsm-actions')) return resposta(FSM);
        if (u.includes('timeline-unified')) return resposta(LINHA);
        if (u.includes('/faturar-receber')) {
          return resposta({ data: { ...FATURAR.data, recebivel: { ...r, texto: 'A receber (recebido em parte).', valor_recebido: 500, valor_aberto: 1020 } } });
        }
        return resposta({});
      }),
    );
    render(<SaleSheet saleId={42} open onOpenChange={() => {}} />);
    const abas = await screen.findByRole('tablist', { name: 'Abas da venda' });
    fireEvent.click(within(abas).getByRole('tab', { name: /Pagamento/ }));
    const painel = screen.getByRole('tabpanel');
    const aviso = await within(painel).findByText(/No Financeiro o título está com/);
    expect(aviso.textContent).toMatch(/500,00 recebido e .*1\.020,00 em aberto/);
    expect(within(painel).getByText('A receber (recebido em parte).')).toBeTruthy();
  });

  it('UC-SH-15 recebeu pelo "Receber": a gaveta relê a venda para o resumo mostrar o pago', async () => {
    vi.spyOn(console, 'error').mockImplementation(() => {});
    document.head.insertAdjacentHTML('beforeend', '<meta name="csrf-token" content="t">');
    let recebido = false;
    const pedidos: string[] = [];
    vi.stubGlobal(
      'fetch',
      vi.fn(async (url: string, init?: RequestInit) => {
        const u = String(url);
        pedidos.push(`${init?.method ?? 'GET'} ${u}`);
        if (u.includes('/sheet-data')) return resposta(VENDA);
        if (u.includes('fsm-actions')) return resposta(FSM);
        if (u.includes('timeline-unified')) return resposta(LINHA);
        if (u.includes('/baixar')) {
          recebido = true;
          return { ok: false, status: 0, json: async () => ({}) };
        }
        if (u.includes('/faturar-receber')) {
          const r = FATURAR.data.recebivel;
          return resposta({
            data: {
              ...FATURAR.data,
              pode: { receber: true },
              recebivel: recebido ? { ...r, situacao: 'recebido', valor_recebido: 1520, valor_aberto: 0, recebido_em: '2026-12-18' } : r,
            },
          });
        }
        return resposta({});
      }),
    );
    render(<SaleSheet saleId={42} open onOpenChange={() => {}} />);
    const abas = await screen.findByRole('tablist', { name: 'Abas da venda' });
    fireEvent.click(within(abas).getByRole('tab', { name: /Pagamento/ }));
    const botao = await within(screen.getByRole('tabpanel')).findByRole('button', { name: 'Receber' });
    const leiturasAntes = pedidos.filter((p) => p.includes('/sheet-data')).length;

    fireEvent.click(botao);
    expect(await screen.findByText('Recebimento registrado. A venda está recebida.')).toBeTruthy();
    expect(pedidos.filter((p) => p.includes('/sheet-data')).length).toBe(leiturasAntes + 1);
  });
});

// Venda de 1.520,00 em 3 parcelas de 500,00 · 500,00 · 520,00, com quem pode receber. `baixas` guarda o que foi enviado.
const PARCELADA = { valor_a_cobrar: 500, parcela: { numero: 1, total: 3, ha_outras: true } };

async function abrirReceber(recebivel: Record<string, unknown>) {
  vi.spyOn(console, 'error').mockImplementation(() => {});
  const baixas: string[] = [];
  vi.stubGlobal(
    'fetch',
    vi.fn(async (url: string, init?: RequestInit) => {
      const u = String(url);
      if (u.includes('/sheet-data')) return resposta(VENDA);
      if (u.includes('fsm-actions')) return resposta(FSM);
      if (u.includes('timeline-unified')) return resposta(LINHA);
      if (u.includes('/baixar')) {
        baixas.push(`${u} ${new URLSearchParams(String(init?.body)).get('valor_baixa')}`);
        return { ok: false, status: 0, json: async () => ({}) };
      }
      if (u.includes('/faturar-receber')) {
        return resposta({ data: { ...FATURAR.data, pode: { receber: true }, recebivel: { ...FATURAR.data.recebivel, ...recebivel } } });
      }
      return resposta({});
    }),
  );
  render(<SaleSheet saleId={42} open onOpenChange={() => {}} initialAba="pagamento" />);
  const campo = (await screen.findByLabelText('Valor', {}, { timeout: 15_000 })) as HTMLInputElement;
  const botao = screen.getByRole('button', { name: 'Receber' }) as HTMLButtonElement;
  const digitar = (texto: string) => {
    fireEvent.focus(campo);
    fireEvent.change(campo, { target: { value: texto } });
    fireEvent.blur(campo);
  };
  return { campo, botao, digitar, baixas, bloco: document.querySelector('[data-contract="sale-receber"]') as HTMLElement };
}

describe('UC-SH-30 · O campo Valor vem com a parcela que o "Receber" vai receber', () => {
  it('UC-SH-30 em parcelas: mostra qual é, propõe o valor dela (não o aberto da venda) e é esse que vai na baixa', async () => {
    const { campo, botao, baixas, bloco } = await abrirReceber(PARCELADA);
    expect(within(bloco).getByText('Parcela')).toBeTruthy();
    expect(within(bloco).getByText('1 de 3')).toBeTruthy();
    expect(campo.value).toBe('500,00');
    expect(screen.queryByRole('alert')).toBeNull();

    fireEvent.click(botao);
    await waitFor(() => expect(baixas).toEqual(['/financeiro/unificado/9/baixar 500.00']));
  });

  it('UC-SH-30 sem parcelas: propõe o aberto inteiro e não fala em parcela', async () => {
    const { campo, bloco } = await abrirReceber({});
    expect(campo.value).toBe('1.520,00');
    expect(within(bloco).queryByText('Parcela')).toBeNull();
  });
});

describe('UC-SH-31 · Valor acima da parcela não é registrado pela metade em silêncio', () => {
  it('UC-SH-31 acima da parcela: avisa quanto falta dela, trava o botão e não envia nada; até o valor dela, volta', async () => {
    const { campo, botao, digitar, baixas } = await abrirReceber(PARCELADA);
    digitar('1520,00');
    const aviso = screen.getByRole('alert');
    expect(aviso.textContent).toMatch(/Falta receber R\$\s500,00 desta parcela\. Receba esse valor primeiro; a próxima aparece aqui em seguida\./);
    expect(campo.getAttribute('aria-describedby')).toBe(aviso.id);
    expect(botao.disabled).toBe(true);
    fireEvent.click(botao);
    digitar('500,01'); // um centavo a mais já avisa
    expect(botao.disabled).toBe(true);
    expect(baixas).toEqual([]);

    digitar('500,00');
    expect(screen.queryByRole('alert')).toBeNull();
    expect(botao.disabled).toBe(false);
    digitar('200,00'); // receber parte da parcela segue valendo
    fireEvent.click(botao);
    await waitFor(() => expect(baixas).toEqual(['/financeiro/unificado/9/baixar 200.00']));
  });

  it('UC-SH-31 na última parcela e na venda sem parcelas o aviso não promete uma próxima', async () => {
    const ultima = await abrirReceber({ valor_recebido: 1000, valor_aberto: 520, parcela: { numero: 3, total: 3, ha_outras: false } });
    ultima.digitar('600');
    expect(screen.getByRole('alert').textContent).toMatch(/Falta receber R\$\s520,00 desta parcela\. Digite até esse valor\./);
    cleanup();

    const semParcelas = await abrirReceber({});
    semParcelas.digitar('2000');
    expect(screen.getByRole('alert').textContent).toMatch(/Falta receber R\$\s1\.520,00 nesta venda\. Digite até esse valor\./);
    expect(semParcelas.botao.disabled).toBe(true);
  });
});

function abrirVendas(endereco: string) {
  servidor();
  window.history.replaceState(null, '', endereco);
  const props = { sellKpis: {}, permissions: { create: false, view: true } } as Parameters<typeof SellsIndex>[0];
  render(<SellsIndex {...props} />);
}
const abaAcesa = async () => {
  const abas = await screen.findByRole('tablist', { name: 'Abas da venda' }, { timeout: 15_000 });
  return within(abas).getAllByRole('tab').find((t) => t.getAttribute('aria-selected') === 'true')?.textContent;
};

describe('UC-SIDX-17 · o link escolhe a aba em que a venda abre', () => {
  it('UC-SIDX-17 `&aba=fiscal` abre na Fiscal, e só pelo link: reaberta depois, a mesma venda volta a abrir em Itens', async () => {
    abrirVendas('/sells?open=42&aba=fiscal');
    expect(await abaAcesa()).toBe('Fiscal');

    fireEvent.keyDown(window, { key: 'Escape' });
    await waitFor(() => expect(screen.queryByRole('tablist', { name: 'Abas da venda' })).toBeNull());

    act(() => { window.dispatchEvent(new CustomEvent('oimpresso:open-venda', { detail: { venda_id: 42 } })); });
    expect(await abaAcesa()).toBe('Itens2');
  }, 30_000);

  it('UC-SIDX-17 sem `aba`, ou com aba que não existe, abre em Itens', async () => {
    abrirVendas('/sells?open=42&aba=nao-existe');
    expect(await abaAcesa()).toBe('Itens2');
  }, 30_000);
});
