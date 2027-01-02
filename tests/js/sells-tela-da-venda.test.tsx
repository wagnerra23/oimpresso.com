// @covers-us US-SELL-084
// O que a venda diz na tela: a forma pelo nome, o que entrou pelo Financeiro (também no papel) e o que é serviço.
// Cobre UC-SH-26, UC-SH-28 (Index.casos.md) e UC-VSHOW-34, 35, 45, 46 e 52 (Show.casos.md). Tudo fictício. As folhas em si: sells-papel-da-venda.
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import postcss from 'postcss';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
  Deferred: ({ children }: { children: ReactNode }) => <>{children}</>,
  Head: () => null,
  usePage: () => ({ props: {}, url: '/sells' }),
  router: { get: vi.fn(), visit: vi.fn(), post: vi.fn(), reload: vi.fn(), on: () => () => {} },
  Link: ({ href, children, ...resto }: { href: string; children: ReactNode }) => <a href={href} {...resto}>{children}</a>,
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: ReactNode }) => <>{children}</> }));

import Show from '@/Pages/Sells/Show';
import FiscalSection from '@/Pages/Sells/_components/FiscalSection';
import SalePresentationMode from '@/Pages/Sells/_components/SalePresentationMode';
import SaleSheet from '@/Pages/Sells/_components/SaleSheet';
import VdNextActionPanel from '@/Pages/Sells/_components/VdNextActionPanel';

const EMPRESA = {
  nome: 'Gráfica Fictícia', cnpj: '11.222.333/0001-81', ie: '250.123.456', // pii-allowlist (CNPJ de exemplo, empresa fictícia)
  endereco: 'Rua das Flores, 10, Tubarão/SC, 88700-000', telefone: '(48) 3000-0000', email: null, site: null,
};
const linha = { id: 1, product_name: 'Banner', product_sku: 'B-1', quantity: 1, unit_price: 60, discount: 0, subtotal: 60, tax_amount: 0, unit: 'un' };
const cabecalho = {
  id: 7, invoice_no: '7', transaction_date: '2026-12-25T10:00:00', final_total: 60, total_paid: 60, payment_status: 'paid',
  status: 'final', current_stage_key: null, customer: null, location: { id: 1, name: 'Loja 1' },
};
const recebimentos = [{ id: 90, data: '2026-12-25', forma: 'PIX', valor: 60 }];
const texto = () => document.body.textContent ?? '';

afterEach(() => { cleanup(); document.body.innerHTML = ''; document.body.className = ''; vi.unstubAllGlobals(); });

const detalhe = (mais: object = {}) => ({
  lines: [linha], payments: [], empresa_no_papel: EMPRESA, recebimentos_financeiro: [],
  taxes: { order_taxes: {}, line_taxes: {} }, activities: [], shipping: { details: '', address: '', cost: 0, status: null }, notes: null,
  sub_type: null, sales_orders: [], statuses: {}, shipping_statuses: {}, is_warranty_enabled: false, ...mais,
});
const pagina = (mais: object, topo: object = {}) => {
  vi.stubGlobal('fetch', vi.fn(async () => new Response('{}', { status: 404 })));
  render(<Show {...({
    saleId: 7, headline: { ...cabecalho, ...topo }, detail: detalhe(mais), permissions: { edit: false, delete: false, print: true },
    urls: { edit: '/x', destroy: '/x', print: '/x', sheet_data: '/x', back: '/sells' },
  } as never)} />);
};

describe('UC-VSHOW-34 · a venda mostra o que entrou pelo Financeiro numa lista própria', () => {
  it('data, forma e valor, sem virar pagamento da venda nem ter botão de excluir', () => {
    pagina({ recebimentos_financeiro: recebimentos });
    const lista = screen.getByTestId('recebimentos-financeiro');
    expect(lista.textContent?.replace(/\s/g, ' ')).toMatch(/PIX25\/12\/2026R\$ 60,00/);
    expect(within(lista).queryByRole('button')).toBeNull();
    expect(texto()).toContain('1 lançamento');
    expect(texto()).not.toContain('a forma e a data estão no Financeiro');
  });

  it('convive com o pagamento da própria venda, cada um na sua lista', () => {
    pagina({ payments: [{ id: 5, amount: 20, method: 'custom_pay_4', forma: 'Vale da casa', paid_on: null, note: null }], recebimentos_financeiro: [{ ...recebimentos[0], valor: 40 }] });
    expect(texto()).toContain('2 lançamentos');
    expect(texto()).toContain('Vale da casa');
    expect(screen.getByTestId('recebimentos-financeiro').textContent).not.toContain('Vale da casa');
  });

  it('o recibo de 80 mm traz as duas formas, somadas quando são a mesma', async () => {
    const pix = { id: 5, amount: 20, method: 'custom_pay_1', forma: 'PIX', paid_on: null, note: null };
    pagina({ payments: [pix, { ...pix, id: 6, amount: 5, method: 'cash', forma: 'Dinheiro' }], recebimentos_financeiro: [{ ...recebimentos[0], valor: 30 }, { ...recebimentos[0], id: 91, forma: 'Boleto', valor: 5 }] });
    fireEvent.keyDown(screen.getByRole('button', { name: /Imprimir/ }), { key: 'Enter' });
    fireEvent.click(await screen.findByRole('menuitem', { name: /Recibo térmico/ }));
    const pago = document.querySelector('.vd-folha .vd-rcp-pgto')?.textContent?.replace(/R\$\s/g, '=');
    expect(pago).toBe('PIX=50,00DINHEIRO=5,00BOLETO=5,00PAGO=60,00');
  });

  it('sem baixa no Financeiro a seção fica como era', () => {
    pagina({}, { total_paid: 0, payment_status: 'due' });
    expect(screen.queryByTestId('recebimentos-financeiro')).toBeNull();
    expect(texto()).toContain('Nenhum pagamento registrado');
  });
});

describe('UC-VSHOW-52 · no celular, o subtotal de cada item aparece', () => {
  const linhas = () => {
    pagina({
      lines: [linha, { ...linha, id: 2, product_name: 'Lona', unit_price: 50, discount: 5, subtotal: 45 }],
      itens_texto: [{ id: 3, descricao: 'Item antigo', codigo: null, quantidade: 2, unidade: 'un', valor_unitario: 10 }],
      valores_a_parte: [{ nome: 'Arte', valor: 30 }],
    });
    return screen.getAllByRole('row').slice(1);
  };

  it('UC-VSHOW-52 toda linha quebra, com o produto na linha inteira e o subtotal à direita', () => {
    const todas = linhas();
    expect(todas).toHaveLength(4);
    todas.forEach((tr) => {
      expect(tr.className).toContain('max-sm:flex-wrap');
      expect(tr.lastElementChild?.className).toContain('max-sm:ml-auto');
    });
    todas.slice(0, 3).forEach((tr) => expect(tr.firstElementChild?.className).toContain('max-sm:w-full'));
    expect(todas.map((tr) => tr.lastElementChild?.textContent?.replace(/\s/g, ' '))).toEqual(['R$ 60,00', 'R$ 45,00', 'R$ 20,00', 'R$ 30,00']);
  });

  it('UC-VSHOW-52 o desconto só aparece no item que tem; o computador segue com as cinco colunas', () => {
    const [sem, com, antigo] = linhas();
    expect(sem.children[3].className).toContain('max-sm:hidden');
    expect(antigo.children[3].className).toContain('max-sm:hidden');
    expect(com.children[3].className).not.toContain('max-sm:hidden');
    expect(screen.getAllByRole('columnheader').map((th) => th.textContent)).toEqual(['Produto', 'Qtd', 'Unit', 'Desc.', 'Subtotal']);
    // Nada sem `max-sm:` mexe na grade do computador.
    expect(sem.className.split(' ').filter((c) => /flex|grid|gap/.test(c)).every((c) => c.startsWith('max-sm:'))).toBe(true);
  });
});

describe('UC-VSHOW-35 · venda só de serviço não oferece NF-e de mercadoria', () => {
  const painel = (soServico: boolean | undefined, acoes: object | null) => {
    vi.stubGlobal('fetch', vi.fn(async () => (acoes ? new Response(JSON.stringify(acoes)) : new Response('{}', { status: 404 }))));
    render(<VdNextActionPanel saleId={7} saleStatus="final" fiscalStatus={null} soServico={soServico} onOpenEmit={() => {}} />);
  };
  const bloqueada = { transaction_id: 7, in_pipeline: true, current_stage: { key: 'a', name: 'Aprovado', color: null },
    actions: [{ key: 'f', label: 'Faturar', target_stage: null, is_critical: false, requires_confirmation: false, has_side_effect: false, can_execute: false }] };

  it.each([['fora das etapas', null], ['com a etapa travada', bloqueada]])('%s: só a NFS-e', async (_nome, acoes) => {
    painel(true, acoes);
    expect(await screen.findByRole('button', { name: /NFS-e/ })).toBeTruthy();
    expect(screen.queryByRole('button', { name: /NF-e/ })).toBeNull();
    expect(texto()).not.toMatch(/Emita NF-e/);
  });

  it.each([['fora das etapas', null], ['com a etapa travada', bloqueada]])('com mercadoria, %s: as duas, como antes', async (_nome, acoes) => {
    painel(false, acoes);
    expect(await screen.findByRole('button', { name: /NF-e/ })).toBeTruthy();
    expect(screen.getByRole('button', { name: /NFS-e/ })).toBeTruthy();
  });
});

describe('UC-VSHOW-35 · a aba Fiscal da gaveta segue o que a venda tem', () => {
  const post = vi.fn();
  const abrir = (props: object, resposta: () => Response = () => new Response('{}')) => {
    post.mockReset();
    vi.stubGlobal('fetch', vi.fn(async (url: string, opcoes?: RequestInit) => {
      if (opcoes?.method !== 'POST') return new Response(JSON.stringify({ data: [], emissoes: [] }));
      post(url, opcoes.body);
      return resposta();
    }));
    render(<FiscalSection saleId={7} total={60} {...props} />);
  };
  const emitir = async () => {
    fireEvent.click(await screen.findByRole('button', { name: 'Emitir NFS-e' }));
    expect(post).not.toHaveBeenCalled(); // o primeiro clique só pergunta
    expect(texto().replace(/\s/g, ' ')).toContain('total da venda, R$ 60,00');
    fireEvent.click(screen.getByRole('button', { name: 'Confirmar e emitir' }));
  };

  it('só serviço: pergunta, manda uma NFS-e sem valor da tela e não oferece outra', async () => {
    abrir({ soServico: true });
    await emitir();
    expect(await screen.findByText(/enviada para a prefeitura/)).toBeTruthy();
    expect(post.mock.calls).toEqual([['/nfse/transactions/7/emitir', '{}']]);
    expect(screen.queryByRole('button')).toBeNull();
    expect(texto()).not.toMatch(/NFC-e|NFe\b|NF-e\b/);
  });

  it.each([
    ['sem permissão', () => new Response('{}', { status: 403 }), 'Você não tem permissão para emitir NFS-e.'],
    ['recusa do servidor', () => new Response(JSON.stringify({ message: 'Configure o provedor NFS-e antes de emitir.' }), { status: 422 }), 'Configure o provedor NFS-e antes de emitir.'],
    ['sem resposta', () => { throw new TypeError('rede'); }, 'A resposta não chegou. Confira em Fiscal, NFS-e, antes de emitir de novo.'],
  ])('%s: diz o motivo', async (_nome, resposta, motivo) => {
    abrir({ soServico: true }, resposta);
    await emitir();
    expect((await screen.findByRole('status')).textContent).toBe(motivo);
  });

  it('já emitida: diz onde está e não oferece outra', () => {
    abrir({ soServico: true, notaEmitida: true });
    expect(texto()).toContain('já foi emitida');
    expect(screen.getByRole('link', { name: 'Ver as NFS-e' }).getAttribute('href')).toBe('/fiscal/nfse');
    expect(screen.queryByRole('button')).toBeNull();
  });

  it('com mercadoria, a aba fica como era', async () => {
    abrir({ soServico: false });
    expect(await screen.findByRole('button', { name: /Emitir NFC-e/ })).toBeTruthy();
    expect(screen.getByRole('button', { name: 'Emitir NF-e' })).toBeTruthy();
    expect(screen.queryByRole('button', { name: /NFS-e/ })).toBeNull();
  });

  it('a gaveta passa adiante o que o servidor diz da venda', async () => {
    const venda = { id: 7, invoice_no: '7', transaction_date: '2026-12-25T08:50:00', final_total: 60, total_paid: 0, tax_amount: 0, discount_amount: 0, discount_type: 'fixed', shipping_charges: 0,
      payment_status: 'due', shipping_status: null, status: 'final', additional_notes: null, customer: null, location: null, lines: [linha], payments: [], urls: { edit: '/x', print: '/x' },
      cobranca: null, fiscal_liberado: true, so_servico: true, nota_emitida: false };
    vi.stubGlobal('fetch', vi.fn(async (url: string) => new Response(JSON.stringify(String(url).includes('sheet-data') ? venda : {}))));
    render(<SaleSheet saleId={7} open onOpenChange={() => {}} initialAba="fiscal" />);
    expect(await screen.findByRole('button', { name: 'Emitir NFS-e' })).toBeTruthy();
    expect(screen.queryByRole('button', { name: /Emitir NFC-e|Emitir NF-e/ })).toBeNull();
  });
});

describe('UC-VSHOW-46 · na gaveta, a nota só sai depois da prévia', () => {
  const resumo = { teste: true, cliente: 'Cliente de Teste', total: 100, troco: 0, pagamentos: [{ nome: 'Pix', valor: 30 }, { nome: 'A prazo', valor: 70 }], duplicatas: [{ vencimento: '2027-01-20', valor: 70 }] };
  const abrir = (previa: object, status = 200) => {
    const chamadas: string[] = [];
    vi.stubGlobal('fetch', vi.fn(async (url: string, o?: RequestInit) => {
      if (String(url).includes('/previa')) { chamadas.push(`previa ${String(url).split('?')[1]}`); return new Response(JSON.stringify(previa), { status }); }
      if (o?.method === 'POST') { chamadas.push(`emitir ${o.body}`); return new Response(JSON.stringify({ emissao: { status: 'pendente' } })); }
      return new Response(JSON.stringify({ data: [], emissoes: [] }));
    }));
    render(<FiscalSection saleId={7} total={100} />);
    return chamadas;
  };

  it.each([['Emitir NF-e', '55', 'NF-e'], ['Emitir NFC-e', '65', 'NFC-e']])('%s: mostra cliente, total e como foi paga; só o segundo toque emite', async (botao, modelo, nome) => {
    const chamadas = abrir({ xml: '<x/>', avisos: ['Confira se não é repetida.'], resumo });
    fireEvent.click(await screen.findByRole('button', { name: botao }));
    const quadro = await screen.findByRole('group', { name: `Conferir a ${nome}` });
    await waitFor(() => expect(quadro.textContent!.replace(/\s/g, ' ')).toContain('Para Cliente de Teste, total de R$ 100,00'));
    expect(quadro.textContent!.replace(/\s/g, ' ')).toMatch(/Nota de teste, sem valor fiscal.*PixR\$ 30,00.*A prazoR\$ 70,00.*Vence em 20\/01\/2027R\$ 70,00.*Confira se não é repetida/);
    expect(chamadas).toEqual([`previa modelo=${modelo}`]);
    fireEvent.click(within(quadro).getByRole('button', { name: 'Confirmar e emitir' }));
    await waitFor(() => expect(chamadas).toEqual([`previa modelo=${modelo}`, `emitir {"modelo":"${modelo}"}`]));
    await waitFor(() => expect(screen.queryByRole('group', { name: `Conferir a ${nome}` })).toBeNull());
  });

  it('com a prévia aberta some a dica de clicar em Emitir, e ela volta ao cancelar', async () => {
    abrir({ xml: '<x/>', avisos: [], resumo });
    expect((await screen.findByText(/Nenhuma emissão fiscal nessa venda/)).textContent).toBe('Nenhuma emissão fiscal nessa venda. Clique em Emitir NFC-e ou Emitir NF-e acima.');
    fireEvent.click(screen.getByRole('button', { name: 'Emitir NF-e' }));
    await screen.findByRole('group', { name: 'Conferir a NF-e' });
    expect(screen.queryByText(/Clique em/)).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: 'Cancelar' }));
    expect(screen.getByText(/Clique em/)).toBeTruthy();
  });

  it('nota montada, mas sem certificado: mostra a prévia e o botão que resolve, e não deixa emitir', async () => {
    const chamadas = abrir({ xml: '<x/>', avisos: [], resumo, message: 'Envie o certificado A1.', acao: { label: 'Enviar o certificado', url: '/fiscal/config?tab=cert' } });
    fireEvent.click(await screen.findByRole('button', { name: 'Emitir NF-e' }));
    expect(await screen.findByRole('link', { name: 'Enviar o certificado' })).toBeTruthy();
    expect(texto()).toContain('Cliente de Teste');
    expect((screen.getByRole('button', { name: 'Confirmar e emitir' }) as HTMLButtonElement).disabled).toBe(true);
    expect(chamadas).toEqual(['previa modelo=55']);
  });

  it('prévia recusada: diz o motivo com o botão que resolve, não deixa emitir, e Cancelar fecha sem enviar', async () => {
    const chamadas = abrir({ xml: null, avisos: [], message: 'Empresa sem NCM padrão.', acao: { label: 'Escolher NCM padrão', url: '/nfe-brasil/tributacao/config#ncm_default' } }, 422);
    fireEvent.click(await screen.findByRole('button', { name: 'Emitir NF-e' }));
    const recusa = await screen.findByRole('alert');
    expect(recusa.textContent).toBe('Empresa sem NCM padrão. Escolher NCM padrão');
    expect(within(recusa).getByRole('link', { name: 'Escolher NCM padrão' }).getAttribute('href')).toBe('/nfe-brasil/tributacao/config#ncm_default');
    expect((screen.getByRole('button', { name: 'Confirmar e emitir' }) as HTMLButtonElement).disabled).toBe(true);
    fireEvent.click(screen.getByRole('button', { name: 'Cancelar' }));
    expect(screen.queryByRole('alert')).toBeNull();
    expect(chamadas).toEqual(['previa modelo=55']);
  });
});

describe('UC-SH-26 · a apresentação e a mensagem dizem a empresa e a forma pelo nome', () => {
  const VENDA = {
    id: 42, invoice_no: '42', transaction_date: '2026-12-25T08:50:00', final_total: 60, total_paid: 60, tax_amount: 0, discount_amount: 0,
    discount_type: 'fixed', shipping_charges: 0, payment_status: 'paid', shipping_status: null, status: 'final', additional_notes: null,
    customer: null, location: { id: 1, name: 'Loja 1' }, lines: [linha],
    payments: [{ id: 1, amount: 20, method: 'custom_pay_1', forma: 'Pix da loja', paid_on: null, note: null }],
    empresa_no_papel: EMPRESA, vendedor: 'Ana Lima', forma_pagamento: 'Pix da loja + Boleto', recebimentos_financeiro: [{ ...recebimentos[0], forma: 'Boleto', valor: 40 }],
    urls: { edit: '/x', print: '/x' }, cobranca: null, fiscal_liberado: false,
  };
  const abrir = async (mais: object = {}, aba: 'itens' | 'pagamento' = 'itens') => {
    vi.stubGlobal('fetch', vi.fn(async (url: string) => new Response(JSON.stringify(String(url).includes('sheet-data') ? { ...VENDA, ...mais } : {}), { status: String(url).includes('sheet-data') ? 200 : 404 })));
    render(<SaleSheet saleId={42} open onOpenChange={() => {}} initialAba={aba} />);
    await screen.findByRole('button', { name: 'Mais ações da venda' });
  };

  it('UC-VSHOW-34 · o resumo impresso traz a forma recebida pelo Financeiro, e não o desconto da baixa', async () => {
    await abrir({ recebimentos_financeiro: [{ ...recebimentos[0], forma: 'Boleto', valor: 38, forma_de_pagar: true }, { ...recebimentos[0], id: 91, forma: 'Desconto', valor: 2, forma_de_pagar: false }] });
    fireEvent.keyDown(screen.getByRole('button', { name: 'Mais ações da venda' }), { key: 'Enter' });
    fireEvent.click(await screen.findByRole('menuitem', { name: /Resumo em A4/ }));
    const folha = await waitFor(() => { const f = document.querySelector('.vd-folha .vd-transcript-page'); expect(f).not.toBeNull(); return f as HTMLElement; });
    expect(within(folha).getByText('Pix da loja + Boleto')).toBeTruthy();
    expect(folha.textContent).not.toMatch(/custom_pay|Desconto/);
  });

  it('UC-VSHOW-54 · o resumo impresso soma a linha no mesmo centavo da gaveta, antes do desconto', async () => {
    // 0,15 × 49,90 = 7,485 → 7,49; 5,19 × 50,00 = 259,50, com 25,95 de desconto no item.
    await abrir({ lines: [{ ...linha, quantity: 0.15, unit_price: 49.9, subtotal: 7.49, desconto_da_linha: 0 }, { ...linha, id: 2, quantity: 5.19, unit_price: 50, subtotal: 233.55, desconto_da_linha: 25.95 }] });
    fireEvent.keyDown(screen.getByRole('button', { name: 'Mais ações da venda' }), { key: 'Enter' });
    fireEvent.click(await screen.findByRole('menuitem', { name: /Resumo em A4/ }));
    const folha = await waitFor(() => { const f = document.querySelector('.vd-folha .vd-transcript-page'); expect(f).not.toBeNull(); return f as HTMLElement; });
    expect([...folha.querySelectorAll('tbody tr')].map((l) => l.lastElementChild!.textContent!.replace(/\s/g, ' '))).toEqual(['R$ 7,49', 'R$ 259,50']);
  });

  it('UC-VSHOW-34 · a aba Pagamento conta também o que entrou pelo Financeiro, e venda paga não oferece cobrança nova', async () => {
    const semCobranca = { kind: 'none' };
    await abrir({ cobranca: semCobranca }, 'pagamento');
    expect(texto()).toContain('Pagamentos (2)');
    expect(texto()).not.toMatch(/Emitir cobrança/i);
    expect(document.querySelector('.vd-msg-bubble')?.textContent).toMatch(/Situação: \S/);
    cleanup();
    await abrir({ cobranca: semCobranca, payment_status: 'due', payments: [], recebimentos_financeiro: [], total_paid: 0 }, 'pagamento');
    expect(texto()).toContain('Pagamentos (0)');
    expect(texto()).toMatch(/Emitir cobrança/i);
  });

  it('na apresentação, e nada de código da forma na mensagem ao cliente', async () => {
    render(<SalePresentationMode open onClose={() => {}} venda={{ customer_name: null, final_total: 60, payment_status: 'paid', lines: [], business_name: 'Gráfica Fictícia' }} />);
    expect(document.querySelector('.vd-slide-intro small')?.textContent).toBe('Gráfica Fictícia');
    cleanup();
    await abrir({}, 'pagamento');
    expect(document.querySelector('.vd-msg-bubble')?.textContent).toContain('via Pix da loja + Boleto');
    expect(texto()).not.toContain('custom_pay');
    expect(screen.getByTestId('recebimentos-financeiro').textContent).toContain('Boleto · 25/12/2026');
  });

  it('UC-SH-28 · "Criar OS" some para a empresa sem oficina nem produção, e fala simples para as outras', async () => {
    await abrir({ os_liberada: false });
    expect(screen.queryByRole('button', { name: /Criar OS/ })).toBeNull();
    cleanup();
    for (const os_liberada of [true, undefined]) {
      await abrir({ os_liberada });
      expect(screen.getByRole('button', { name: /Criar OS/ })).toBeTruthy();
      expect(texto()).not.toMatch(/Idempotente|modo|\bpra\b/);
      cleanup();
    }
  });
});

it('UC-SH-26 · o botão "Baixar PDF" tem o mesmo fundo dos vizinhos', () => {
  const comFundo: string[] = [];
  postcss.parse(readFileSync(resolve(process.cwd(), 'resources/css/sells-cowork-distribuicao.css'), 'utf8'))
    .walkDecls('background', (d) => { comFundo.push(...((d.parent as postcss.Rule).selectors ?? [])); });
  expect(comFundo).toContain('.vd-transcript-pdf');
});

describe('UC-VSHOW-49 e 50 · a página e a gaveta dizem a medida e o que ainda se cobra', () => {
  const aPrazo = { final_total: 259.5, total_paid: 0, payment_status: 'due' };
  const espacos = () => texto().replace(/\s/g, ' ');

  it('UC-VSHOW-50 a página mostra a medida só no item que tem', () => {
    pagina({ lines: [{ ...linha, medida: '3 peças de 0,73 × 2,37 m' }, { ...linha, id: 2, product_name: 'Cola', medida: null }] });
    expect(screen.getAllByText('3 peças de 0,73 × 2,37 m')).toHaveLength(1);
  });

  it('UC-VSHOW-49 bonificação na página: sem falta, sem "A receber"', () => {
    pagina({}, { ...aPrazo, sem_cobranca: true, falta: 0, devolvido: 0, a_descontar: 0 });
    expect(espacos()).toContain('Bonificação: entrega sem cobrança.');
    expect(espacos()).not.toMatch(/A receber|Falta receber/);
  });

  it('UC-VSHOW-49 devolução na página: a falta do Financeiro e o que há para descontar', () => {
    pagina({}, { ...aPrazo, falta: 259.5, devolvido: 86.5, a_descontar: 86.5 });
    expect(espacos()).toContain('Falta receber R$ 259,50. Há R$ 86,50 de devolução a descontar no acerto.');
  });

  const gaveta = async (mais: object) => {
    const venda = { ...cabecalho, ...aPrazo, tax_amount: 0, discount_amount: 0, discount_type: 'fixed', shipping_charges: 0, shipping_status: null, additional_notes: null,
      lines: [linha], payments: [], cobranca: { kind: 'none' }, fiscal_liberado: false, duplicated_from: null, duplicated_into: [],
      urls: { edit: '/sells/7/edit', print: '/x', sell_return_add: null, editar_v3: null }, ...mais };
    vi.stubGlobal('fetch', vi.fn(async (url: string) => (String(url).includes('sheet-data') ? new Response(JSON.stringify(venda)) : new Response('{}', { status: 404 }))));
    render(<SaleSheet saleId={7} open onOpenChange={() => {}} initialAba="pagamento" />);
    await screen.findByText('Saldo');
  };

  it('UC-VSHOW-55 a devolução abatida não vira dinheiro que entrou, na página nem na gaveta', async () => {
    pagina({}, { ...aPrazo, total_paid: 86.5, payment_status: 'partial', falta: 173, devolvido: 86.5, a_descontar: 0, por_devolucao: 86.5 });
    expect(espacos()).toContain('É devolução abatida da conta, não entrou dinheiro');
    expect(espacos()).toContain('A devolução abateu R$ 86,50 da conta, sem entrada de dinheiro. Falta receber R$ 173,00.');
    expect(espacos()).not.toMatch(/Entraram|Recebida pelo Financeiro/);
    cleanup();
    pagina({}, { ...aPrazo, total_paid: 186.5, payment_status: 'partial', falta: 73, devolvido: 86.5, a_descontar: 0, por_devolucao: 86.5 });
    expect(espacos()).toContain('R$ 86,50 são de devolução abatida da conta');
    expect(espacos()).toContain('Entraram R$ 100,00 pela baixa do título');
    cleanup();
    await gaveta({ total_paid: 86.5, payment_status: 'partial', sem_cobranca: false, falta: 173, devolvido: 86.5, a_descontar: 0, por_devolucao: 86.5 });
    expect(espacos()).toContain('É devolução abatida da conta, não entrou dinheiro');
    expect(espacos()).not.toContain('Recebida pelo Financeiro');
  });

  it('UC-SH-36 a gaveta diz o desconto do item, só no que tem', async () => {
    const venda = { ...cabecalho, ...aPrazo, tax_amount: 0, discount_amount: 0, discount_type: 'fixed', shipping_charges: 0, shipping_status: null, additional_notes: null,
      lines: [{ ...linha, desconto_da_linha: 51.9, subtotal: 207.6 }, { ...linha, id: 2, product_name: 'Cola', desconto_da_linha: 0 }], payments: [], cobranca: { kind: 'none' }, fiscal_liberado: false,
      duplicated_from: null, duplicated_into: [], urls: { edit: '/sells/7/edit', print: '/x', sell_return_add: null, editar_v3: null } };
    vi.stubGlobal('fetch', vi.fn(async (url: string) => (String(url).includes('sheet-data') ? new Response(JSON.stringify(venda)) : new Response('{}', { status: 404 }))));
    render(<SaleSheet saleId={7} open onOpenChange={() => {}} />);
    await screen.findByText('Cola');
    expect(screen.getAllByText(/desconto de/).map((e) => e.textContent!.replace(/\s/g, ' '))).toEqual(['desconto de R$ 51,90']);
    expect(document.querySelector('[data-slot="sheet-content"]')!.className).toContain('top-[var(--faixa-do-suporte,0px)]');
  });

  it('UC-VSHOW-56 as parcelas que faltam aparecem com o vencimento; sem plano, nada', () => {
    pagina({ parcelas_abertas: [{ numero: '2/3', vencimento: '01/03/2027', forma: 'Boleto', valor: 86.5 }, { numero: '3/3', vencimento: '01/04/2027', forma: 'Boleto', valor: 86.5 }] }, aPrazo);
    expect(screen.getByTestId('parcelas-abertas').textContent!.replace(/\s/g, ' ')).toContain('Parcela 2/3 · Boletovence em 01/03/2027R$ 86,50');
    cleanup();
    pagina({}, aPrazo);
    expect(screen.queryByTestId('parcelas-abertas')).toBeNull();
  });

  it('UC-VSHOW-49 bonificação na gaveta: não oferece receber nem cobrar', async () => {
    await gaveta({ sem_cobranca: true, falta: 0, devolvido: 0, a_descontar: 0 });
    expect(screen.getAllByText('Bonificação').length).toBeGreaterThan(0);
    expect(screen.queryByRole('button', { name: /^Adicionar$/ })).toBeNull();
    expect(espacos()).not.toMatch(/A receber|Emitir cobrança/);
  });

  it('UC-VSHOW-49 a mensagem de WhatsApp da bonificação não fala em pagamento nem oferece cobrar; a da venda a prazo segue igual', async () => {
    const bolha = () => document.querySelector('.vd-msg-bubble p')?.textContent ?? '';
    const link = () => decodeURIComponent(screen.getByRole('link', { name: /Abrir no WhatsApp/ }).getAttribute('href') ?? '');
    await gaveta({ sem_cobranca: true, falta: 0, devolvido: 0, a_descontar: 0 });
    expect(screen.getAllByRole('tab').map((t) => t.textContent)).not.toContain('Cobrança amigável');
    for (const aba of ['Confirmação', 'Retirada / Entrega']) {
      fireEvent.click(screen.getByRole('tab', { name: aba }));
      expect(bolha()).toContain('sem cobrança');
      expect(bolha()).not.toMatch(/pendente|pagamento|Total|259,50|\{\{/i);
      expect(link()).toContain('sem cobrança');
    }
    cleanup();
    await gaveta({ sem_cobranca: false, falta: 259.5, devolvido: 0, a_descontar: 0 });
    expect(bolha()).toMatch(/Total: R\$\s259,50 via .* Situação: pagamento pendente\./);
    expect(screen.getByRole('tab', { name: 'Cobrança amigável' })).toBeTruthy();
  });

  it('UC-VSHOW-49 a prazo, com devolução: segue recebendo, com o desconto à vista; e há um Editar só', async () => {
    await gaveta({ sem_cobranca: false, falta: 259.5, devolvido: 86.5, a_descontar: 86.5 });
    expect(screen.getByRole('button', { name: /^Adicionar$/ })).toBeTruthy();
    expect(espacos()).toContain('R$ 86,50 a descontar no acerto');
    expect(screen.getAllByRole('link', { name: /^Editar$/ })).toHaveLength(1);
    expect(screen.queryByRole('link', { name: /Editar com medidas/ })).toBeNull();
  });
});
