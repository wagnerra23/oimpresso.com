// UC-RBCTR-31 · UC-RBCTR-35 · UC-RBPOR-04 — telas do contrato da mensalidade (US-RB-072, US-RB-074).
//
// Dados fictícios (tenant 98). Comando: npx vitest run tests/js/recurring-contratos.test.tsx

import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { render, screen, fireEvent, waitFor, within, cleanup } from '@testing-library/react';
import type { ReactNode } from 'react';

const reload = vi.fn();
const post = vi.fn();
let pagina: Record<string, unknown> = {};
vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Link: ({ children, href }: { children: ReactNode; href: string }) => <a href={href}>{children}</a>,
  Deferred: ({ children }: { children: ReactNode }) => <>{children}</>,
  usePage: () => ({ props: pagina }),
  router: { reload: (...a: unknown[]) => reload(...a), post: (...a: unknown[]) => post(...a), on: () => () => undefined },
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: ReactNode }) => <>{children}</> }));
vi.mock('@/Components/shared/DeferredComErro', () => ({ default: ({ children }: { children: ReactNode }) => <>{children}</> }));
const ok = vi.fn();
const ruim = vi.fn();
vi.mock('sonner', () => ({ toast: { success: (...a: unknown[]) => ok(...a), error: (...a: unknown[]) => ruim(...a) } }));

import ContratoBloco from '@/Pages/RecurringBilling/_components/ContratoBloco';
import Contratos from '@/Pages/RecurringBilling/Contratos/Index';
import Portal from '@/Pages/RecurringBilling/Portal/Index';

type Resposta = [number, unknown];
function servidor(respostas: Record<string, Resposta | Resposta[]>) {
  const f = vi.fn((url: string, init?: RequestInit) => {
    const chave = Object.keys(respostas).find((k) => `${init?.method ?? 'GET'} ${url}`.endsWith(k))!;
    const r = respostas[chave]!;
    const [status, corpo] = Array.isArray(r[0]) ? ((r as Resposta[]).length > 1 ? (r as Resposta[]).shift()! : (r as Resposta[])[0]!) : (r as Resposta);
    return Promise.resolve(new Response(JSON.stringify(corpo), { status, headers: { 'Content-Type': 'application/json' } }));
  });
  vi.stubGlobal('fetch', f);
  return f;
}
const corpo = (f: ReturnType<typeof servidor>, i: number) => JSON.parse(String((f.mock.calls[i]![1] as RequestInit).body));

const contrato = {
  funcoes: { proporcional: true, itens: true, vigencia: false }, mensalidade: 10000, status: 'active', proxima: '2031-01-20', licencas: 3, teste_ate: null, vigencia_fim: null, renovacao: null,
  vigencia_meses: null, fidelidade_ate: null, multa_fidelidade: 0, multa_fidelidade_percentual: null, cancelar_em: null, reajuste_indice: null, reajuste_em: null, pedido_do_cliente: null,
  nivel_atendimento: null, valores_futuros: [], ofertas: [], arquivo: null, pagador: null, principal: null, link_do_cliente: null,
  lancamentos: [{ id: 5, tipo: 'desconto', descricao: 'Boas-vindas', centavos: 0, percentual: 10, restam: 2, espera: false }], planos: [{ id: 9, nome: 'Plano Ficticio', centavos: 19300, ciclo: 'monthly' }],
};
const funcoes = { lista: [{ nome: 'acordo', texto: 'Faturas vencidas viram um acordo parcelado.', ligada: true }], parametros: { dias_para_bloquear: 15 } };

beforeEach(() => { [reload, post, ok, ruim].forEach((m) => m.mockReset()); pagina = {}; });
afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

describe('UC-RBCTR-31 — o bloco Contrato da assinatura', () => {
  it('sem nenhuma função ligada, não aparece', async () => {
    const f = servidor({ '/7/contrato': [200, { ...contrato, funcoes: { proporcional: false } }] });
    const { container } = render(<ContratoBloco subId={7} />);
    await waitFor(() => expect(f).toHaveBeenCalled());
    expect(container.innerHTML).toBe('');
  });

  it('a troca mostra a prévia do servidor antes de aplicar, e mudar o campo pede outra prévia', async () => {
    const f = servidor({ 'GET /recurring-billing/7/contrato': [200, contrato], '/contrato/dia': [[200, { previa: ['Passa para 31/01/2031.'] }], [200, { previa: ['Passa para 05/02/2031.'] }], [200, { msg: 'Trocado.' }]] });
    render(<ContratoBloco subId={7} />);
    fireEvent.click(await screen.findByRole('button', { name: 'Trocar o dia de vencimento' }));
    const d = within(await screen.findByRole('dialog'));
    expect((d.getByRole('button', { name: 'Ver como fica' }) as HTMLButtonElement).disabled).toBe(true);
    fireEvent.change(d.getByLabelText(/Dia do mês/), { target: { value: '31' } });
    fireEvent.click(d.getByRole('button', { name: 'Ver como fica' }));
    expect(await d.findByText('Passa para 31/01/2031.')).toBeTruthy();
    expect(corpo(f, 1)).toEqual({ dia: 31, simular: true });
    fireEvent.change(d.getByLabelText(/Dia do mês/), { target: { value: '5' } });
    expect(d.queryByText('Passa para 31/01/2031.')).toBeNull();
    fireEvent.click(d.getByRole('button', { name: 'Ver como fica' }));
    await d.findByText('Passa para 05/02/2031.');
    fireEvent.click(d.getByRole('button', { name: 'Trocar o dia' }));
    await waitFor(() => expect(ok).toHaveBeenCalledWith('Trocado.'));
    expect(corpo(f, 3)).toEqual({ dia: 5 });
  });

  it('a recusa fica escrita no diálogo, e ação de função desligada não aparece', async () => {
    servidor({ 'GET /recurring-billing/7/contrato': [200, contrato], '/contrato/lancar': [422, { ok: false, msg: 'Informe um valor maior que zero.' }] });
    render(<ContratoBloco subId={7} />);
    expect(await screen.findByText('Boas-vindas')).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Cancelar no fim do período' })).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: 'Lançar item, desconto ou crédito' }));
    const d = within(await screen.findByRole('dialog'));
    fireEvent.keyDown(d.getByRole('combobox', { name: /O que é/ }), { key: 'ArrowDown' });
    fireEvent.keyDown(screen.getByRole('option', { name: 'Desconto' }), { key: 'Enter' });
    fireEvent.change(d.getByLabelText(/Descrição/), { target: { value: 'Teste' } });
    fireEvent.click(d.getByRole('button', { name: 'Lançar' }));
    expect((await d.findByRole('alert')).textContent).toBe('Informe um valor maior que zero.');
    expect(ok).not.toHaveBeenCalled();
  });
});

describe('UC-RBCTR-35 — a tela Contratos', () => {
  const atrasados = { faixas: { '1 a 30': { clientes: 0, centavos: 0 }, 'mais de 90': { clientes: 1, centavos: 10000 } }, bloqueio: [], protesto: [{ contato: 3, falta: ['CEP'] }],
    clientes: [{ contato: 3, cliente: 'Devedor Ficticio', desde: '2030-10-01', dias: 101, faixa: 'mais de 90', centavos: 10000, encargos: 0, faturas: [{ id: 11, numero: 'F-1', vencimento: '2030-10-01', centavos: 10000 }] }] };

  it('acordo: vê as parcelas antes, fecha depois e recarrega a lista', async () => {
    const f = servidor({ 'contratos/acordo': [[200, { acordo: { divida: 10000, encargos: 0, desconto: 0, total: 10000, parcelas: [{ vencimento: '2031-01-31', centavos: 5000 }, { vencimento: '2031-02-28', centavos: 5000 }] } }], [200, { msg: 'Acordo 1 fechado em 2 parcelas.' }]] });
    render(<Contratos aba="atrasados" podeLigar podeMexer funcoes={funcoes} atrasados={atrasados} />);
    expect(screen.getByText(/para protesto falta CEP/)).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Fazer acordo' }));
    fireEvent.change(screen.getByLabelText('Parcelas'), { target: { value: '2' } });
    fireEvent.change(screen.getByLabelText('Primeira em'), { target: { value: '2031-01-31' } });
    fireEvent.click(screen.getByRole('button', { name: 'Ver parcelas' }));
    expect(await screen.findByText(/28\/02\/2031/)).toBeTruthy();
    expect(corpo(f, 0)).toEqual({ faturas: [11], parcelas: 2, primeira: '2031-01-31', desconto: 0, simular: true });
    fireEvent.click(screen.getByRole('button', { name: 'Fechar acordo' }));
    await waitFor(() => expect(reload).toHaveBeenCalledWith({ only: ['atrasados'] }));
    expect(corpo(f, 1).simular).toBeUndefined();
  });

  it('quem só consulta não vê acordo nem consegue ligar função', () => {
    const { rerender } = render(<Contratos aba="atrasados" podeLigar={false} podeMexer={false} funcoes={funcoes} atrasados={atrasados} />);
    expect(screen.queryByRole('button', { name: 'Fazer acordo' })).toBeNull();
    rerender(<Contratos key="f" aba="funcoes" podeLigar={false} podeMexer={false} funcoes={funcoes} />);
    expect((screen.getByRole('switch') as HTMLButtonElement).disabled).toBe(true);
  });

  it('listas vazias dizem que está vazio, em vez de tela em branco', () => {
    const { rerender } = render(<Contratos aba="agenda" podeLigar podeMexer funcoes={funcoes} agenda={{ reajustes: [], terminando: [], testes: [], cancelamentos: [], licencas: [], risco: [] }} />);
    expect(screen.getByText('Nada vencendo por agora')).toBeTruthy();
    rerender(<Contratos key="c" aba="conferencia" podeLigar podeMexer funcoes={funcoes} conferencia={{ contrato_sem_fatura: [], fatura_sem_conta: [], paga_sem_nota: [] }} />);
    expect(screen.getByText('Tudo confere')).toBeTruthy();
  });
});

describe('UC-RBPOR-04 — a página do cliente', () => {
  const dados = { valido: true as const, empresa: 'Empresa Ficticia', cliente: 'Cliente Ficticio', formas: { boleto: 'Boleto', pix: 'Pix' }, acao: '/mensalidade/98/3/forma?signature=x',
    contratos: [{ id: 7, plano: 'Plano Ficticio', centavos: 10000, ciclo: 'mensal', proxima: '2031-01-20', licencas: 1, forma: 'boleto', pausado: false, ate: null }],
    faturas: [{ id: 1, numero: 'F-1', vencimento: '2030-12-20', centavos: 12500, situacao: 'vencida' as const, linhas: [{ descricao: 'Módulo extra', centavos: 2500 }], boleto: null }] };

  it('troca a forma de pagamento só depois do botão, com o link assinado que veio do servidor', () => {
    render(<Portal {...dados} />);
    expect(screen.queryByRole('button', { name: 'Trocar' })).toBeNull();
    fireEvent.keyDown(screen.getByRole('combobox', { name: 'Forma de pagamento' }), { key: 'ArrowDown' });
    fireEvent.keyDown(screen.getByRole('option', { name: 'Pix' }), { key: 'Enter' });
    expect(post).not.toHaveBeenCalled();
    fireEvent.click(screen.getByRole('button', { name: 'Trocar' }));
    expect(post).toHaveBeenCalledWith(dados.acao, { contrato: 7, forma: 'pix' }, expect.anything());
  });

  it('link vencido mostra o que fazer, sem dado nenhum', () => {
    render(<Portal valido={false} />);
    expect(screen.getByRole('heading').textContent).toBe('Este link não vale mais');
  });
});
