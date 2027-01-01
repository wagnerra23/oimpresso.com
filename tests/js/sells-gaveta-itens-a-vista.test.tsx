// @covers-us US-SELL-083
// UC-SIDX-47 (Index.casos.md): abrir a gaveta já mostra os itens; a produção vem resumida e o rodapé cabe numa linha.
// UC-VSHOW-51 (Show.casos.md): venda paga com etapa pela frente não diz que o ciclo acabou. Tudo fictício.
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
  router: { get: vi.fn(), visit: vi.fn(), post: vi.fn(), reload: vi.fn(), on: () => () => {} },
  usePage: () => ({ props: {}, url: '/sells' }),
  Link: ({ href, children, ...resto }: { href: string; children: ReactNode }) => <a href={href} {...resto}>{children}</a>,
}));

import SaleSheet from '@/Pages/Sells/_components/SaleSheet';
import VdNextActionPanel from '@/Pages/Sells/_components/VdNextActionPanel';
import { ProducaoDaVenda } from '@/Pages/Sells/_components/sale-sheet/ProducaoDaVenda';

const os = (id: number, estado: string) => ({
  id, numero: `OP ${id}`, produto: 'Lona 440 g', quantidade: '5,19', situacao: 'x', situacao_nome: 'Aguardando liberação', etapa_atual: 'Impressão',
  etapas_total: 2, etapas_feitas: 0, prazo: null, material: [],
  arte: { estado, versao: 1, expira_em: null, comentario: null, acao: null, programacao_id: null },
});
const producao = (estado = 'sem_prova') => ({
  disponivel: true, pode_gerar_prova: false, ordens: [os(5, 'aprovada'), os(6, estado)], entregue: { bloqueado: true, total: 2, prontas: 0, motivo: null },
});
const etapa = (chave: string, name: string, fim = false) => ({ key: chave, name, color: null, is_terminal: fim, is_cancelled: chave === 'cancelado' });
const acao = (key: string, label: string, destino: ReturnType<typeof etapa>) => ({
  key, label, target_stage: destino, is_critical: false, requires_confirmation: false, has_side_effect: false, can_execute: true,
});
const etapas = {
  transaction_id: 42, in_pipeline: true, current_stage: etapa('aprovado', 'Aprovado'), stages: [],
  actions: [
    acao('ir_faturado', 'Ir para Faturado', etapa('faturado', 'Faturado')),
    acao('cancelar', 'Cancelar', etapa('cancelado', 'Cancelado')),
    acao('enviar', 'Enviar para a máquina', etapa('producao', 'Em produção')),
  ],
};
const VENDA = {
  id: 42, invoice_no: '42', transaction_date: '2026-12-25T08:50:00', final_total: 60, total_paid: 0, tax_amount: 0, discount_amount: 0,
  discount_type: 'fixed', shipping_charges: 0, payment_status: 'due', shipping_status: null, status: 'final', additional_notes: null,
  customer: null, location: { id: 1, name: 'Loja 1' }, payments: [], recebimentos_financeiro: [], empresa_no_papel: null, vendedor: null, forma_pagamento: null,
  lines: [{ id: 1, product_name: 'Banner', product_sku: 'B-1', quantity: 1, unit_price: 60, discount: 0, subtotal: 60, tax_amount: 0, unit: 'un' }],
  urls: { edit: '/x', print: '/x', sell_return_add: '/d' }, cobranca: null, fiscal_liberado: false,
};
const servidor = (respostas: Record<string, unknown>) =>
  vi.stubGlobal('fetch', vi.fn(async (url: string) => {
    const achou = Object.entries(respostas).find(([parte]) => String(url).includes(parte));
    return new Response(JSON.stringify(achou?.[1] ?? {}), { status: achou ? 200 : 404 });
  }));

afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

describe('UC-SIDX-47 · a gaveta abre com os itens à vista', () => {
  it('UC-SIDX-47 a produção vem numa linha, com quantas prontas e o Entregue travado; um clique abre as OS', async () => {
    servidor({ '/producao': producao() });
    render(<ProducaoDaVenda transactionId={42} />);
    const linha = await screen.findByRole('button', { name: /Produção \(2 OS\)/ });
    expect(linha.getAttribute('aria-expanded')).toBe('false');
    expect(linha.textContent).toContain('0 de 2 prontas · "Entregue" travado');
    expect(screen.queryByText(/OP 5/)).toBeNull();

    fireEvent.click(linha);
    expect(linha.getAttribute('aria-expanded')).toBe('true');
    expect(screen.getByText(/OP 5/)).toBeTruthy();
    expect(screen.getByRole('status').textContent).toContain('A venda só passa para Entregue com todas prontas.');
  });

  it.each(['ajuste', 'vencida'])('UC-SIDX-47 arte que espera a loja (%s) abre sozinha', async (estado) => {
    servidor({ '/producao': producao(estado) });
    render(<ProducaoDaVenda transactionId={42} />);
    expect(await screen.findByText(/OP 6/)).toBeTruthy();
  });

  it('UC-SIDX-47 Resumo e Apresentar ficam em Mais ações; cobrar, imprimir, ver e devolver seguem no rodapé', async () => {
    servidor({ 'sheet-data': VENDA, 'fsm-actions': etapas });
    render(<SaleSheet saleId={42} open onOpenChange={() => {}} />);
    const mais = await screen.findByRole('button', { name: 'Mais ações da venda' });
    const rodape = within(mais.parentElement!);
    expect(rodape.getByRole('button', { name: /Imprimir/ })).toBeTruthy();
    expect(rodape.getByRole('link', { name: /Ver tela/ })).toBeTruthy();
    expect(rodape.getByRole('link', { name: /Devolução/ })).toBeTruthy();
    expect(rodape.queryByText('Resumo')).toBeNull();
    fireEvent.keyDown(mais, { key: 'Enter' });
    expect(await screen.findByRole('menuitem', { name: /Resumo em A4/ })).toBeTruthy();
    expect(screen.getByRole('menuitem', { name: /Apresentar em tela cheia/ })).toBeTruthy();
  });

  it('UC-SIDX-47 item por medida diz a unidade; o que se conta em peças segue como sempre', async () => {
    const [banner] = VENDA.lines;
    servidor({ 'sheet-data': { ...VENDA, lines: [{ ...banner, quantity: 5.19, medida: '3 peças de 0,73 × 2,37 m', unidade: 'm2' }, { ...banner, id: 2, product_name: 'Cola', quantity: 2 }] }, 'fsm-actions': etapas });
    render(<SaleSheet saleId={42} open onOpenChange={() => {}} />);
    expect(await screen.findByText('5,19 m²')).toBeTruthy();
    expect(screen.getByText('2×')).toBeTruthy();
  });

  it('UC-SIDX-47 o botão da etapa não repete o destino que o nome já diz', async () => {
    servidor({ 'sheet-data': VENDA, 'fsm-actions': etapas });
    render(<SaleSheet saleId={42} open onOpenChange={() => {}} />);
    expect((await screen.findByRole('button', { name: /Ir para Faturado/ })).textContent).toBe('Ir para Faturado');
    expect(screen.getByRole('button', { name: /^Cancelar/ }).textContent).toBe('Cancelar');
    expect(screen.getByRole('button', { name: /Enviar para a máquina/ }).textContent).toBe('Enviar para a máquina → Em produção');
  });
});

describe('UC-VSHOW-51 · venda paga com etapa pela frente', () => {
  const painel = () => render(<VdNextActionPanel saleId={42} saleStatus="final" paymentStatus="paid" fiscalStatus={null} onOpenEmit={() => {}} />);

  it('UC-VSHOW-51 paga e aprovada: diz que o pagamento entrou e a etapa em que está', async () => {
    servidor({ 'fsm-actions': etapas });
    painel();
    await waitFor(() => expect(document.body.textContent).toContain('Pagamento recebido'));
    expect(document.body.textContent).toContain('Etapa atual · Aprovado');
    expect(document.body.textContent).not.toContain('Ciclo concluído');
  });

  it('UC-VSHOW-51 controle: paga e na última etapa segue "Ciclo concluído"', async () => {
    servidor({ 'fsm-actions': { ...etapas, current_stage: etapa('entregue', 'Entregue', true), actions: [] } });
    painel();
    await waitFor(() => expect(document.body.textContent).toContain('Ciclo concluído'));
  });
});
