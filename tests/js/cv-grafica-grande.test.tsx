/**
 * Telas da gráfica grande.
 *   UC-CVPNL-11 · o lucro troca entre cliente, vendedor e tipo e avisa a OS sem custo;
 *   UC-CVPNL-12 · a equipe mostra a meta e grava quem foi marcado;
 *   UC-CVPNL-13 · o empenho mostra o saldo, e o orçamento só oferece o do cliente dele;
 *   UC-CVPNL-14 · a ficha manda a unidade escolhida;
 *   UC-CVPED-01/02 · o preço vem do servidor e o pedido leva o total que a pessoa viu.
 * O que NÃO prova: as contas (Pest GraficaGrandeContratoTest).
 */
import { act, cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Deferred: ({ children }: { children?: ReactNode }) => children,
  Link: ({ children, href }: { children?: ReactNode; href?: string }) => <a href={href}>{children}</a>,
  router: { reload: vi.fn(), get: vi.fn(), visit: vi.fn() },
  usePage: () => ({ props: { shell: { menu: [] }, errors: {} }, url: '/' }),
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children?: ReactNode }) => <div>{children}</div> }));

import Painel from '@/Pages/ComunicacaoVisual/Painel';
import PedidoPublico from '@/Pages/ComunicacaoVisual/PedidoPublico';
import { AcoesDoOrcamento } from '@/Pages/ComunicacaoVisual/_components/AcoesDoOrcamento';
import { Empenhos, Equipes, PedidosPelaInternet } from '@/Pages/ComunicacaoVisual/_components/GraficaGrande';

const contrato = (id: string) => document.querySelector(`[data-contract="${id}"]`);
const responde = (corpo: unknown, ok = true, status = ok ? 200 : 422) => { const f = vi.fn().mockResolvedValue({ ok, status, json: () => Promise.resolve(corpo) }); vi.stubGlobal('fetch', f); return f; };
const agir = (fn: () => Promise<unknown>) => { void fn(); };
const digita = (rotulo: string, v: string) => fireEvent.change(screen.getByLabelText(rotulo), { target: { value: v } });
afterEach(() => { cleanup(); vi.useRealTimers(); vi.unstubAllGlobals(); });

describe('painel da gráfica grande', () => {
  it('UC-CVPNL-11 · lucro por cliente e por tipo, com aviso do que ficou fora', () => {
    const l = (nome: string, lucro: number) => ({ nome, valor: 1000, custo: 1000 - lucro, lucro, pct: lucro / 10 });
    const n = { pontualidade: { no_prazo: 0, total: 0, pct: null, fora_por_cliente: 0 }, entregues: [], maquinas: [], motivos: [], pessoas: null, lotes_misturados: [] };
    render(<Painel ligado={{ painel_producao: true }} dia="2026-10-20" mes="2026-10" m2PorDia={20} fila={[]} numeros={n as never}
      lucro={{ total: l('', 350), os: 2, sem_custo: 1, cliente: [l('Ana Ótica', 310)], vendedor: [l('Rui', 350)], tipo: [l('lona', 190)] }} />);
    expect(contrato('lucro')?.textContent).toContain('1 OS ficou fora porque tem peça sem custo');
    expect(contrato('lucro')?.textContent).toContain('Ana Ótica');
    fireEvent.click(screen.getByRole('button', { name: 'Tipo de trabalho' }));
    expect(contrato('lucro')?.textContent).toContain('lona');
    expect(contrato('lucro')?.textContent).not.toContain('Ana Ótica');
  });

  it('UC-CVPNL-22 · a porcentagem é do lucro, e as colunas de valor não encostam', () => {
    const l = (nome: string) => ({ nome, valor: 450, custo: 121.38, lucro: 328.62, pct: 73 });
    render(<Painel ligado={{ painel_producao: true }} dia="2026-10-20" mes="2026-10" m2PorDia={20} semFeriado abreFeriados fila={[]} lucro={{ total: l(''), os: 1, sem_custo: 0, cliente: [l('Ana')], vendedor: [], tipo: [] }}
      numeros={{ pontualidade: { no_prazo: 0, atrasadas: 0, fora_da_conta: 0, pct: null }, mes: '2026-10', motivos: [], pessoas: null, lotes_misturados: [], maquinas: [{ nome: 'Plotter 1', m2: 30, refugo_m2: 0, m2_por_hora: 10, refugo_pct: 0, curtos: 2 }] }} />);
    expect(contrato('lucro')?.textContent).toMatch(/Lucro de 73%: R\$\s450,00 vendidos, R\$\s121,38 de custo/);
    expect(contrato('lucro')?.textContent).not.toMatch(/de custo \(73%\)/);
    const celulas = [...document.querySelectorAll('[data-contract="numeros"] td.tabular-nums')];
    expect(celulas).toHaveLength(6);
    expect(celulas.every((c) => c.classList.contains('pl-4') && c.classList.contains('whitespace-nowrap'))).toBe(true);
    // UC-CVPNL-20 e 19: o que ficou fora da conta é dito, e a falta de feriado leva ao cadastro.
    expect(contrato('numeros')?.textContent).toContain('2 apontamentos de menos de 1 minuto ficaram fora do m² por hora');
    expect(contrato('sem-feriado')?.querySelector('a')?.getAttribute('href')).toBe('/hrm/holiday');
    cleanup();
    render(<Painel ligado={{ painel_producao: true }} dia="2026-10-20" mes="2026-10" m2PorDia={20} semFeriado fila={[]} />);
    expect(contrato('sem-feriado')?.textContent).toContain('A previsão já pula os feriados nacionais.');
    expect(contrato('sem-feriado')?.querySelector('a')).toBeNull(); // sem o RH no pacote o link dava 403
  });

  it('UC-CVPNL-24 · a correção abre dentro do empenho tocado, e o novo no fim', () => {
    const e = (id: number) => ({ id, numero: `2026NE${id}`, contato_id: 9, orgao: 'Prefeitura', vale_ate: '2026-12-31', vencido: false, itens: [{ material_id: 3, material: 'Lona', m2: 30, usado: 0, saldo: 30, preco_m2: 45 }] });
    render(<Empenhos ocupado={false} agir={agir} d={{ clientes: [{ id: 9, nome: 'Prefeitura' }], materiais: [{ id: 3, nome: 'Lona' }], lista: [e(1), e(2)] }} />);
    fireEvent.click(screen.getByRole('button', { name: 'Corrigir o empenho 2026NE1' }));
    const forms = () => screen.getAllByRole('form');
    expect(forms()).toHaveLength(1);
    expect(forms()[0]!.closest('li')?.textContent).toContain('2026NE1');
    fireEvent.click(screen.getByRole('button', { name: 'Empenho' }));
    expect(forms()).toHaveLength(1);
    expect(forms()[0]!.closest('li')).toBeNull();
  });

  it('UC-CVPNL-12 · edita a equipe e manda as pessoas marcadas', async () => {
    const f = responde({ id: 5 });
    render(<Equipes ocupado={false} agir={agir} d={{ pessoas: [{ id: 1, nome: 'Rui' }, { id: 2, nome: 'Bia' }], lista: [{ id: 5, nome: 'Rua', supervisor_id: 1, supervisor: 'Rui', vendedores: [1], pessoas: [{ nome: 'Rui', vendido: 600 }],
      vendido: 600, meta: 1000, atingido_pct: 60, bateu: false, pct: 1.5, pct_supervisor: 1.5, pct_com_meta: 2, comissao: 9 }] }} />);
    expect(contrato('equipes')?.textContent).toContain('60% da meta');
    expect(contrato('equipes')?.textContent).toMatch(/Comissão do supervisor: R\$\s9,00/);
    fireEvent.click(screen.getByRole('button', { name: 'Editar' }));
    fireEvent.click(screen.getByLabelText('Bia'));
    digita('Comissão (%)', '1,8');
    fireEvent.click(screen.getByRole('button', { name: 'Salvar' }));
    await waitFor(() => expect(f).toHaveBeenCalledTimes(1));
    expect(f.mock.calls[0]![0]).toBe('/comunicacao-visual/api/equipes/5');
    expect(JSON.parse(f.mock.calls[0]![1].body)).toMatchObject({ vendedores: [1, 2], pct_supervisor: 1.8, pct_com_meta: 2, supervisor_id: 1 });
  });

  it('UC-CVPNL-13 · saldo por material, e no orçamento só o empenho daquele cliente', () => {
    render(<Empenhos ocupado={false} agir={agir} d={{ clientes: [], materiais: [], lista: [{ id: 1, numero: '2026NE1', orgao: 'Prefeitura', vale_ate: '2026-12-31', vencido: false, itens: [{ material_id: 3, material: 'Lona', m2: 30, usado: 20, saldo: 10, preco_m2: 45 }] }] }} />);
    expect(contrato('empenhos')?.textContent).toContain('saldo 10 de 30 m²');
    cleanup();
    const funcoes = { empenhos: [{ id: 1, numero: '2026NE1', contato_id: 9, vale_ate: '2027-03-31', saldo: 5.5 }] };
    const base = { id: 7, numero: 'ORC-7', aberto: true, funcoes } as never;
    render(<AcoesDoOrcamento {...(base as object as Parameters<typeof AcoesDoOrcamento>[0])} clienteId={8} />);
    expect(screen.queryByLabelText('Empenho do ORC-7')).toBeNull();
    cleanup();
    render(<AcoesDoOrcamento {...(base as object as Parameters<typeof AcoesDoOrcamento>[0])} clienteId={9} empenho={1} />);
    expect(screen.getByLabelText('Empenho do ORC-7').textContent).toBe('Empenho 2026NE1, saldo 5,5 m², até 31/03/2027');
    cleanup();
    render(<AcoesDoOrcamento {...(base as object as Parameters<typeof AcoesDoOrcamento>[0])} aberto={false} clienteId={9} empenho={1} />);
    expect(screen.queryByLabelText('Empenho do ORC-7')).toBeNull(); // decidido não troca de empenho
  });

  it('UC-CVPNL-21 · corrige, reforça e anula o empenho, e mostra o histórico', async () => {
    const f = responde({ id: 1 });
    const d = { clientes: [{ id: 9, nome: 'Prefeitura' }], materiais: [{ id: 3, nome: 'Lona' }], lista: [{ id: 1, numero: '2026NE1', contato_id: 9, orgao: 'Prefeitura', vale_ate: '2026-12-31', vencido: false,
      itens: [{ material_id: 3, material: 'Lona', m2: 1234.5, usado: 1224.5, saldo: 10, preco_m2: 45 }], historico: [{ tipo: 'reforco', motivo: 'NE 9', mudancas: ['Lona: mais 5 m²'], quem: 'Rui', quando: '20/10/2026 08:00' }] }] };
    render(<Empenhos ocupado={false} agir={agir} d={d} />);
    expect(contrato('empenhos')?.textContent).toContain('Reforço em 20/10/2026 08:00, Rui: NE 9');
    fireEvent.click(screen.getByRole('button', { name: 'Reforçar o empenho 2026NE1' }));
    digita('Lona (m²)', '7,5');
    digita('Documento ou motivo', 'NE 10');
    fireEvent.click(screen.getByRole('button', { name: 'Reforçar' }));
    await waitFor(() => expect(f).toHaveBeenCalledTimes(1));
    expect([f.mock.calls[0]![0], JSON.parse(f.mock.calls[0]![1].body)]).toEqual(['/comunicacao-visual/api/empenhos/1/movimentos', { tipo: 'reforco', motivo: 'NE 10', itens: [{ material_id: 3, m2: 7.5 }] }]);

    fireEvent.click(await screen.findByRole('button', { name: 'Anular o empenho 2026NE1' }));
    fireEvent.click(screen.getByRole('button', { name: 'Todo o saldo' }));
    expect((screen.getByLabelText('Lona (m²)') as HTMLInputElement).value).toBe('10');
    // Corrigir abre com o que está gravado; mil e tanto volta como mil e tanto.
    fireEvent.click(screen.getByRole('button', { name: 'Corrigir o empenho 2026NE1' }));
    digita('Motivo da correção', 'Digitado errado');
    fireEvent.click(screen.getByRole('button', { name: 'Salvar' }));
    await waitFor(() => expect(f).toHaveBeenCalledTimes(2));
    expect([f.mock.calls[1]![0], f.mock.calls[1]![1].method, JSON.parse(f.mock.calls[1]![1].body)]).toEqual(['/comunicacao-visual/api/empenhos/1', 'PUT',
      { contato_id: 9, numero: '2026NE1', vale_ate: '2026-12-31', motivo: 'Digitado errado', itens: [{ material_id: 3, m2: 1234.5, preco_m2: 45 }] }]);
  });

  it('UC-CVPNL-21 · enquanto a lista nova não chega, o cartão não diz que não há empenho', async () => {
    responde({ id: 1 });
    const { router } = await import('@inertiajs/react');
    vi.mocked(router.reload).mockClear();
    render(<Painel ligado={{ empenho: true }} dia="2026-10-20" mes="2026-10" m2PorDia={null} empenhos={{ clientes: [], materiais: [], lista: [] }} internet={{ url: null, escolhidos: [3], materiais: [{ id: 3, nome: 'Lona' }] }} />);
    expect(contrato('empenhos')?.textContent).toContain('Nenhum empenho cadastrado');
    fireEvent.click(screen.getByRole('button', { name: 'Criar o link' }));
    await waitFor(() => expect(router.reload).toHaveBeenCalledTimes(1));
    expect(contrato('empenhos')?.textContent).not.toContain('Nenhum empenho cadastrado');
    act(() => (vi.mocked(router.reload).mock.calls[0]![0] as { onFinish: () => void }).onFinish());
    await waitFor(() => expect(contrato('empenhos')?.textContent).toContain('Nenhum empenho cadastrado'));
  });

  it('UC-CVPED-01 · a gráfica escolhe os materiais e cria o link', async () => {
    const f = responde({ url: 'https://x.test/pedido-cv/abc' });
    render(<PedidosPelaInternet ocupado={false} agir={agir} d={{ url: null, escolhidos: [], materiais: [{ id: 3, nome: 'Lona' }, { id: 4, nome: 'Vinil' }] }} />);
    expect((screen.getByRole('button', { name: 'Criar o link' }) as HTMLButtonElement).disabled).toBe(true);
    fireEvent.click(screen.getByLabelText('Vinil'));
    fireEvent.click(screen.getByRole('button', { name: 'Criar o link' }));
    await waitFor(() => expect(f.mock.calls[0]).toMatchObject(['/comunicacao-visual/api/pedido-internet', { method: 'PUT', body: '{"materiais":[4]}' }]));
  });
});

describe('pedido pela internet', () => {
  it('UC-CVPED-01/02 · pede o preço, mostra o total e envia o que a pessoa viu', async () => {
    vi.useFakeTimers();
    const f = responde({ itens: [300], total: 300 });
    render(<PedidoPublico codigo="abc" empresa="Gráfica Teste" materiais={[{ id: 3, nome: 'Lona' }]} />);
    expect((screen.getByRole('button', { name: 'Enviar pedido' }) as HTMLButtonElement).disabled).toBe(true);
    digita('Largura (m)', '2'); digita('Altura (m)', '1,5'); digita('Quantidade', '2');
    await act(async () => { await vi.advanceTimersByTimeAsync(600); });
    expect(f).toHaveBeenCalledTimes(1);
    expect(f.mock.calls[0]![0]).toBe('/pedido-cv/abc/preco');
    expect(JSON.parse(f.mock.calls[0]![1].body)).toEqual({ itens: [{ material_id: 3, largura_m: 2, altura_m: 1.5, quantidade: 2 }] });
    expect(contrato('total')?.textContent).toMatch(/R\$\s300,00/);
    vi.useRealTimers();
    const g = responde({ numero: 'ORC-9' });
    digita('Seu nome', 'Fulano'); digita('Telefone com DDD', '48 90000-0000');
    fireEvent.click(screen.getByRole('button', { name: 'Enviar pedido' }));
    await waitFor(() => expect(contrato('feito')?.textContent).toContain('ORC-9'));
    expect(JSON.parse(g.mock.calls[0]![1].body)).toMatchObject({ total_visto: 300, nome: 'Fulano', site: '' });
  });

  it('UC-CVPED-05 · avisa o que é à parte e, no fim, repete os itens e o total e deixa pedir de novo', async () => {
    vi.useFakeTimers();
    responde({ itens: [300], total: 300 });
    render(<PedidoPublico codigo="abc" empresa="Gráfica Teste" materiais={[{ id: 3, nome: 'Lona' }]} />);
    expect(contrato('a-parte')?.textContent).toMatch(/Acabamento .* criação da arte.* à parte/);
    digita('Largura (m)', '2'); digita('Altura (m)', '1.5'); digita('Quantidade', '2');
    await act(async () => { await vi.advanceTimersByTimeAsync(600); });
    vi.useRealTimers();
    responde({ numero: 'ORC-9' });
    digita('Seu nome', 'Fulano'); digita('Telefone com DDD', '48 90000-0000');
    fireEvent.click(screen.getByRole('button', { name: 'Enviar pedido' }));
    await waitFor(() => expect(contrato('feito')).not.toBeNull());
    expect(contrato('feito')?.textContent).toMatch(/Lona.*2 × 2 × 1,5 m.*R\$\s300,00.*Total.*R\$\s300,00.*à parte/);
    fireEvent.click(screen.getByRole('button', { name: 'Fazer outro pedido' }));
    expect((screen.getByLabelText('Largura (m)') as HTMLInputElement).value).toBe('');
    expect((screen.getByLabelText('Seu nome') as HTMLInputElement).value).toBe('Fulano');
  });

  it('UC-CVPED-02 · se o preço mudou, a recusa aparece e o pedido continua na tela', async () => {
    vi.useFakeTimers();
    responde({ itens: [50], total: 50 });
    render(<PedidoPublico codigo="abc" empresa="Gráfica Teste" materiais={[{ id: 3, nome: 'Lona' }]} />);
    digita('Largura (m)', '1'); digita('Altura (m)', '1');
    await act(async () => { await vi.advanceTimersByTimeAsync(600); });
    vi.useRealTimers();
    responde({ message: 'O preço mudou. Confira o novo valor e envie de novo.' }, false);
    digita('Seu nome', 'Fulano'); digita('Telefone com DDD', '48 90000-0000');
    fireEvent.click(screen.getByRole('button', { name: 'Enviar pedido' }));
    await waitFor(() => expect(screen.getByRole('alert').textContent).toContain('O preço mudou'));
    expect(contrato('feito')).toBeNull();
  });
});
