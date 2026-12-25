// UC-RBFAT-20 · UC-RBFAT-21 — resources/js/Pages/RecurringBilling/Faturas/Index.casos.md
// Desenho: prototipo-ui/cowork/Wagner/cobranca-recorrente-page.jsx, `Faturas()` (Confirm "Cancelar
// fatura" e os dois vazios).
//
// Mordida (conferida contra a versão anterior da tela, 2026-12-19):
//  - o cancelamento ia por `router.post` para um endpoint que devolve JSON → os casos 2 e 3 falham
//    (nenhum fetch; nenhuma mensagem de recusa no diálogo);
//  - o diálogo era uma <div> sem papel → o caso 1 falha em `getByRole('alertdialog')`;
//  - um só texto de vazio → o caso 4 falha.
// Dados fictícios de propósito (tenant 98, nenhum cliente real). Rótulos escritos à mão (§5 2026-06-05).
//
// Lane: Vitest do `Frontend / Vite build` (.github/workflows/ci.yml).
// Comando: npx vitest run tests/js/recurring-faturas-cancelar-e-vazio.test.tsx

import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { render, screen, fireEvent, waitFor, within, cleanup } from '@testing-library/react';
import type { ReactNode } from 'react';

const reload = vi.fn();
const post = vi.fn();
vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Deferred: ({ children }: { children: ReactNode }) => <>{children}</>,
  router: { reload: (...a: unknown[]) => reload(...a), post: (...a: unknown[]) => post(...a) },
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: ReactNode }) => <>{children}</> }));
const toastOk = vi.fn();
vi.mock('sonner', () => ({ toast: { success: (...a: unknown[]) => toastOk(...a), error: vi.fn() } }));

import FaturasIndex from '@/Pages/RecurringBilling/Faturas/Index';
import { TOUR_DONE_KEY } from '@/Pages/RecurringBilling/_components/TourOnboarding';

const kpis = { total_pago_mes: 0, total_pendente: 0, total_atrasado: 0, count_overdue: 0, total_faturas: 2 };
const filtrosVazios = { status: '', gateway: '', periodo: '', busca: '' };

function fatura(over: Record<string, unknown>) {
  return {
    id: 1,
    numero_documento: 'F-98-1',
    cliente_nome: 'Cliente Ficticio 98',
    cliente_cnpj: null,
    subscription_id: 7,
    plano_nome: 'Plano Ficticio',
    valor: 10,
    vencimento: '2031-05-05',
    dias_delta_venc: 3,
    is_overdue: false,
    pago_em: null,
    status: 'open',
    gateway: null,
    gateway_ref: null,
    is_cancelavel: true,
    boleto: null,
    pode_gerar_boleto: false,
    ...over,
  };
}

function pagina(data: unknown[]) {
  return { data, meta: { current_page: 1, last_page: 1, per_page: 50, total: data.length } };
}

function responder(status: number, corpo: unknown) {
  const f = vi.fn(() =>
    Promise.resolve(new Response(JSON.stringify(corpo), { status, headers: { 'Content-Type': 'application/json' } })),
  );
  vi.stubGlobal('fetch', f);
  return f;
}

beforeEach(() => {
  localStorage.setItem(TOUR_DONE_KEY, '1');
  vi.stubGlobal('route', (nome: string, id: number) =>
    nome === 'rb-invoices.cancel' ? `/financeiro/rb-invoices/${id}/cancelar` : `/financeiro/rb-invoices/${id}/boleto`,
  );
});

afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
});

describe('UC-RBFAT-20 · cancelar a fatura confirma num diálogo acessível e mostra a recusa do servidor', () => {
  it('UC-RBFAT-20 o botão da linha diz qual fatura, abre o alertdialog com número, cliente e o que acontece; Voltar não envia nada e devolve o foco', async () => {
    const f = responder(200, { ok: true });
    render(<FaturasIndex filters={filtrosVazios} kpis={kpis} invoices={pagina([fatura({})])} />);

    const botao = screen.getByRole('button', { name: 'Cancelar fatura F-98-1' });
    botao.focus();
    fireEvent.click(botao);

    const dialogo = screen.getByRole('alertdialog');
    expect(within(dialogo).getByText('Cancelar fatura')).toBeTruthy();
    expect(dialogo.textContent).toContain('F-98-1 · Cliente Ficticio 98');
    expect(dialogo.textContent).toContain('cancelado no gateway e a fatura fica registrada como cancelada');

    fireEvent.click(within(dialogo).getByRole('button', { name: 'Voltar' }));
    await waitFor(() => expect(screen.queryByRole('alertdialog')).toBeNull());
    expect(f).not.toHaveBeenCalled();
    expect(post).not.toHaveBeenCalled();
    await waitFor(() => expect(document.activeElement).toBe(screen.getByRole('button', { name: 'Cancelar fatura F-98-1' })));
  });

  it('UC-RBFAT-20 confirmar vai por fetch à rota de cancelar (não por router.post); motivo em branco não vai no corpo; sucesso fecha e recarrega', async () => {
    const f = responder(200, { ok: true, gateway_call: false });
    render(<FaturasIndex filters={filtrosVazios} kpis={kpis} invoices={pagina([fatura({})])} />);

    fireEvent.click(screen.getByRole('button', { name: 'Cancelar fatura F-98-1' }));
    fireEvent.click(screen.getByRole('button', { name: 'Confirmar cancelamento' }));

    await waitFor(() => expect(screen.queryByRole('alertdialog')).toBeNull());
    expect(post).not.toHaveBeenCalled();
    expect(f).toHaveBeenCalledTimes(1);
    const [url, init] = f.mock.calls[0] as unknown as [string, RequestInit];
    expect(url).toBe('/financeiro/rb-invoices/1/cancelar');
    expect(init.method).toBe('POST');
    expect(init.body).toBeUndefined();
    expect(toastOk).toHaveBeenCalledWith('Fatura F-98-1 cancelada.');
    expect(reload).toHaveBeenCalledWith({ only: ['invoices', 'kpis'] });
  });

  it('UC-RBFAT-20 motivo preenchido vai no corpo; recusa 422 fica escrita no diálogo, que segue aberto', async () => {
    const f = responder(422, { ok: false, error: 'Invoice já paga. Use estorno em vez de cancelamento.' });
    render(<FaturasIndex filters={filtrosVazios} kpis={kpis} invoices={pagina([fatura({})])} />);

    fireEvent.click(screen.getByRole('button', { name: 'Cancelar fatura F-98-1' }));
    fireEvent.change(screen.getByLabelText('Motivo (opcional)'), { target: { value: '  duplicidade ' } });
    fireEvent.click(screen.getByRole('button', { name: 'Confirmar cancelamento' }));

    const alerta = await screen.findByRole('alert');
    expect(alerta.textContent).toBe('Invoice já paga. Use estorno em vez de cancelamento.');
    expect(screen.getByRole('alertdialog')).toBeTruthy();
    const [, init] = f.mock.calls[0] as unknown as [string, RequestInit];
    expect(JSON.parse(String(init.body))).toEqual({ motivo: 'duplicidade' });
    expect(reload).not.toHaveBeenCalled();
  });
});

describe('UC-RBFAT-21 · a lista separa "nenhuma fatura ainda" de "filtro sem resultado" e só conta prazo de fatura em aberto', () => {
  it('UC-RBFAT-21 sem filtro diz que nenhuma fatura foi gerada; com filtro diz para ajustar', () => {
    render(<FaturasIndex filters={filtrosVazios} kpis={{ ...kpis, total_faturas: 0 }} invoices={pagina([])} />);
    expect(screen.getByText('Nenhuma fatura gerada ainda.')).toBeTruthy();
    expect(screen.queryByText('Nenhuma fatura encontrada.')).toBeNull();

    fireEvent.click(screen.getByRole('button', { name: 'Pagas' }));
    expect(screen.getByText('Nenhuma fatura encontrada.')).toBeTruthy();
    expect(screen.getByText('Ajuste os filtros ou a busca.')).toBeTruthy();
  });

  it('UC-RBFAT-21 fatura paga não mostra "há Nd" no vencimento; a em aberto mostra o prazo; a tabela tem legenda e cabeçalhos de coluna', () => {
    render(
      <FaturasIndex
        filters={filtrosVazios}
        kpis={kpis}
        invoices={pagina([
          fatura({ id: 2, numero_documento: 'F-98-2', status: 'paid', dias_delta_venc: -40, is_cancelavel: false }),
          fatura({ id: 3, numero_documento: 'F-98-3', status: 'open', dias_delta_venc: 3 }),
        ])}
      />,
    );
    const tabela = screen.getByRole('table', { name: 'Faturas da cobrança recorrente' });
    expect(within(tabela).queryByText('há 40d')).toBeNull();
    expect(within(tabela).getByText('em 3d')).toBeTruthy();
    expect(within(tabela).getAllByRole('columnheader')).toHaveLength(8);
    expect(tabela.querySelectorAll('th[scope="col"]')).toHaveLength(8);
  });
});

describe('UC-RBFAT-16 · na tela, a chave do boleto desligada (o padrão) não mostra ação de boleto', () => {
  it('UC-RBFAT-16 com a chave desligada nenhuma ação de boleto aparece; ligada só neste teste, os botões dizem a fatura', () => {
    // Desligada: é o que o servidor manda com `recurringbilling.boleto_da_fatura` no padrão.
    const { unmount } = render(<FaturasIndex filters={filtrosVazios} kpis={kpis} invoices={pagina([fatura({})])} />);
    expect(screen.queryByRole('button', { name: /boleto/i })).toBeNull();
    expect(screen.queryByRole('link', { name: /boleto/i })).toBeNull();
    unmount();

    // Ligada só aqui, pelo payload que a tela receberia com a chave ligada.
    render(
      <FaturasIndex
        filters={filtrosVazios}
        kpis={kpis}
        invoices={pagina([
          fatura({ id: 4, numero_documento: 'F-98-4', pode_gerar_boleto: true }),
          fatura({ id: 5, numero_documento: 'F-98-5', boleto: { pdf_url: '/boleto/5.pdf', linha_digitavel: '0000' } }),
        ])}
      />,
    );
    expect(screen.getByRole('button', { name: 'Gerar boleto da fatura F-98-4' })).toBeTruthy();
    expect(screen.getByRole('link', { name: 'Imprimir boleto da fatura F-98-5 (abre em nova aba)' })).toBeTruthy();
    expect(screen.getByRole('button', { name: 'Copiar linha digitável da fatura F-98-5' })).toBeTruthy();
  });
});

describe('fatura encerrada — UC-RBFAT-40 · UC-RBFAT-41', () => {
  const linhas = [
    fatura({ id: 1, numero_documento: 'F-98-1', is_overdue: true, status: 'overdue' }),
    fatura({ id: 2, numero_documento: 'F-98-2' }),
    fatura({ id: 3, numero_documento: 'F-98-3', status: 'paid', pago_em: '2031-05-01', is_cancelavel: false }),
  ];
  const tela = (encerrar?: Array<'perda' | 'devolucao'>) =>
    render(<FaturasIndex filters={filtrosVazios} kpis={kpis} invoices={pagina(linhas)} encerrar={encerrar} />);

  it('UC-RBFAT-40 · "Dar como perda" só na vencida, e só com a função ligada; envia o motivo', async () => {
    const f = vi.fn().mockResolvedValue({ ok: true, status: 200, json: async () => ({ msg: 'ok' }) });
    vi.stubGlobal('fetch', f);
    tela();
    expect(screen.queryByRole('button', { name: /Dar como perda/ })).toBeNull();
    cleanup();
    tela(['perda']);
    expect(screen.getAllByRole('button', { name: /Dar como perda a fatura/ })).toHaveLength(1);
    fireEvent.click(screen.getByRole('button', { name: 'Dar como perda a fatura F-98-1' }));
    fireEvent.change(screen.getByLabelText(/Motivo/), { target: { value: 'Empresa fechou' } });
    fireEvent.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Dar como perda' }));
    await waitFor(() => expect(f).toHaveBeenCalled());
    expect(String(f.mock.calls[0]![0])).toContain('contratos/faturas/1/perda');
    expect(JSON.parse(String(f.mock.calls[0]![1].body))).toMatchObject({ motivo: 'Empresa fechou' });
  });

  it('UC-RBFAT-41 · "Devolver" só na paga, e só com a função ligada', () => {
    tela(['devolucao']);
    expect(screen.getAllByRole('button', { name: /Devolver o valor da fatura/ })).toHaveLength(1);
    fireEvent.click(screen.getByRole('button', { name: 'Devolver o valor da fatura F-98-3' }));
    expect(screen.getByText(/Nenhum dinheiro sai agora/)).toBeTruthy();
    expect(screen.getByLabelText(/Quanto devolver/)).toBeTruthy();
  });
});
