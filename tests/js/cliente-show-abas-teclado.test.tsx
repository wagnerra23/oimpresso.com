// UC-CSHW-04 — a ficha do cliente (Cliente/Show) fala PT-BR, navega as abas pelo teclado e
// não carrega cor crua de status.
//
// Âncora: Show.casos.md (UC-CSHW-04) + os gaps do scorecard de 2026-07-05 (abas sem
// role=tablist/setas, cores sky/amber/rose/stone cruas, aside lateral no celular).
//
// O QUE MEDE (render real do Show.tsx em jsdom; as abas filhas são trocadas por marcadores
// porque buscam dados por conta própria e não são o assunto aqui):
//  - tablist WAI-ARIA: aba ↔ painel ligados por id; só a aba ativa entra no Tab; setas, Home e
//    End trocam de aba, levam o foco e gravam ?tab= na URL;
//  - o tipo do contato aparece em PT-BR ("Cliente"), não o valor cru do banco ("customer");
//  - nenhuma classe de paleta crua de status (sky/amber/rose/stone) no DOM renderizado;
//  - no celular o bloco de contato abre e fecha por um botão com aria-expanded;
//  - axe-core sem violação crítica nem séria no DOM da tela.

import { describe, it, expect, afterEach, vi } from 'vitest';
import { render, screen, cleanup, fireEvent } from '@testing-library/react';
import axe from 'axe-core';

const pagina: { props: Record<string, unknown> } = { props: {} };

vi.mock('@inertiajs/react', () => ({
  Deferred: ({ children, data, fallback }: any) =>
    pagina.props[data] !== undefined ? <>{children}</> : <>{fallback}</>,
  Link: ({ href, children, ...rest }: any) => <a href={href} {...rest}>{children}</a>,
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: any) => <div>{children}</div> }));

const { marcador } = vi.hoisted(() => ({
  marcador: (nome: string) => ({ default: () => <div data-testid={`aba-${nome}`}>{nome}</div> }),
}));
vi.mock('@/Pages/Cliente/_show/LedgerTab', () => marcador('ledger'));
vi.mock('@/Pages/Cliente/_show/SalesTab', () => marcador('sales'));
vi.mock('@/Pages/Cliente/_show/PaymentsTab', () => marcador('payments'));
vi.mock('@/Pages/Cliente/_show/DocumentsTab', () => marcador('documents'));
vi.mock('@/Pages/Cliente/_show/ActivitiesTab', () => marcador('activities'));
vi.mock('@/Pages/Cliente/_show/PessoasContatoTab', () => marcador('persons'));
vi.mock('@/Pages/Cliente/_show/SubscriptionsTab', () => marcador('subscriptions'));
vi.mock('@/Pages/Cliente/_show/RewardPointsTab', () => marcador('rewards'));
vi.mock('@/Pages/Cliente/_show/VehiclesTab', () => marcador('vehicles'));
vi.mock('@/Pages/Cliente/_show/ContactPicker', () => ({ default: () => <div /> }));
vi.mock('@/Pages/Cliente/_show/ActionsMenu', () => ({ default: () => <button type="button">Ações</button> }));

import ClienteShow from '@/Pages/Cliente/Show';

// Contato fictício (tenant de teste 98 — nenhum dado real).
const contato = {
  id: 9801,
  name: 'Cliente Teste QA',
  supplier_business_name: null,
  type: 'customer' as const,
  is_active: false,
  tax_number_masked: null,
  mobile: '(48) 90000-0000',
  landline: null,
  email: 'qa@example.test',
  city: 'Cidade Teste',
  state: 'SC',
  address_line_1: null,
  inscricao_estadual: '000',
  contribuinte: false,
  consumidor_final: true,
};

const stats = { total_invoice: 10, invoice_due: 5, total_purchase: 0, purchase_due: 0, opening_balance: 0 };

const permissoes = {
  update: true, pay_due: false, delete: false, toggle_status: false, add_discount: false,
  upload: false, delete_document: false, edit_note: false, view_sell: false,
};

function montar() {
  pagina.props = { stats, contact_dropdown: [], sales: {} };
  window.history.replaceState(null, '', '/cliente/9801');
  return render(
    <ClienteShow
      contact={contato}
      initialTab="ledger"
      stats={stats}
      locations={[]}
      permissions={permissoes}
      modules={{ oficinaauto_enabled: false }}
    />,
  );
}

const abas = () => screen.getAllByRole('tab');
const ativa = () => abas().find((t) => t.getAttribute('aria-selected') === 'true')!;

afterEach(cleanup);

describe('UC-CSHW-04 · ficha do cliente: abas por teclado, PT-BR e tokens', () => {
  it('UC-CSHW-04 · tablist liga aba e painel e só a aba ativa entra no Tab', () => {
    montar();
    const lista = screen.getByRole('tablist', { name: 'Seções do cliente' });
    expect(lista).toBeTruthy();
    expect(abas()).toHaveLength(8); // sem OficinaAuto: sem Veículos

    const painel = screen.getByRole('tabpanel');
    expect(painel.getAttribute('aria-labelledby')).toBe(ativa().id);
    for (const t of abas()) {
      expect(t.getAttribute('aria-controls')).toBe(painel.id);
      expect(t.tabIndex).toBe(t === ativa() ? 0 : -1);
    }
  });

  it('UC-CSHW-04 · setas, Home e End trocam de aba, levam o foco e gravam ?tab=', () => {
    montar();
    const primeira = abas()[0];
    primeira.focus();

    fireEvent.keyDown(primeira, { key: 'ArrowRight' });
    expect(ativa().textContent).toContain('Vendas');
    expect(document.activeElement).toBe(ativa());
    expect(screen.getByTestId('aba-sales')).toBeTruthy();
    expect(new URL(window.location.href).searchParams.get('tab')).toBe('sales');

    fireEvent.keyDown(ativa(), { key: 'End' });
    expect(ativa().textContent).toContain('Pontos');
    fireEvent.keyDown(ativa(), { key: 'ArrowRight' }); // dá a volta
    expect(ativa().textContent).toContain('Extrato');
    fireEvent.keyDown(ativa(), { key: 'ArrowLeft' }); // volta para a última
    expect(ativa().textContent).toContain('Pontos');
    fireEvent.keyDown(ativa(), { key: 'Home' });
    expect(ativa().textContent).toContain('Extrato');
    expect(document.activeElement).toBe(ativa());
  });

  it('UC-CSHW-04 · a aba Assinaturas abre pelo clique e o painel mostra o conteúdo dela', () => {
    montar();
    pagina.props.subscriptions = [];
    fireEvent.click(screen.getByRole('tab', { name: /Assinaturas/ }));
    expect(ativa().textContent).toContain('Assinaturas');
    expect(screen.getByTestId('aba-subscriptions')).toBeTruthy();
  });

  it('UC-CSHW-04 · o tipo do contato aparece em PT-BR, e nenhuma cor crua de status no DOM', () => {
    const { container } = montar();
    expect(screen.getByTestId('cliente-tipo').textContent).toBe('Cliente');
    expect(container.textContent).not.toMatch(/\bcustomer\b/);
    expect(container.innerHTML).not.toMatch(/\b(?:[a-z]+:)*(?:bg|text|border|from|to)-(?:sky|amber|rose|stone)-\d{2,3}/);
    expect(container.textContent).not.toMatch(/redacted/);
  });

  it('UC-CSHW-04 · no celular o bloco de contato abre e fecha por botão com aria-expanded', () => {
    montar();
    const botao = screen.getByTestId('cliente-show-aside-toggle');
    const aside = document.getElementById(botao.getAttribute('aria-controls')!)!;
    expect(botao.getAttribute('aria-expanded')).toBe('false');
    expect(aside.className).toMatch(/(^|\s)hidden(\s|$)/);
    expect(aside.className).toContain('md:block');
    fireEvent.click(botao);
    expect(botao.getAttribute('aria-expanded')).toBe('true');
    expect(aside.className).not.toMatch(/(^|\s)hidden(\s|$)/);
  });

  it('UC-CSHW-04 · telefone e e-mail viram links de ação', () => {
    montar();
    expect(screen.getByRole('link', { name: '(48) 90000-0000' }).getAttribute('href')).toBe('tel:48900000000');
    expect(screen.getByRole('link', { name: 'qa@example.test' }).getAttribute('href')).toBe('mailto:qa@example.test');
  });

  it('UC-CSHW-04 · axe-core sem violação crítica ou séria', async () => {
    const { container } = montar();
    const resultado = await axe.run(container, {
      rules: { 'color-contrast': { enabled: false }, region: { enabled: false } },
    });
    const graves = resultado.violations
      .filter((v) => v.impact === 'critical' || v.impact === 'serious')
      .map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(' ')).join(', ')}`);
    expect(graves).toEqual([]);
  });
});
