/**
 * Telas da gráfica média e grande.
 *   UC-CVPNL-03 · a fila pergunta ao servidor quem atrasa antes de passar alguém na frente;
 *   UC-CVPNL-05 · o apontamento só pergunta perda e lote com a função ligada, e exige o motivo;
 *   UC-CVMGR-01 · a página do cliente pede o nome quando há pessoa autorizada;
 *   UC-CVMGR-05 · a lista mostra a aprovação que falta e só o botão de quem pode dar;
 *   UC-CVMGR-06 · as linhas "3, 7-9" viram 3, 7, 8, 9.
 * O que NÃO prova: as contas (Pest PainelDaGraficaContratoTest, CombinadoMediaEGrandeContratoTest, FaturaPorEntregaContratoTest).
 */
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';

const post = vi.fn();
vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Deferred: ({ children }: { children?: ReactNode }) => children,
  Link: ({ children, href }: { children?: ReactNode; href?: string }) => <a href={href}>{children}</a>,
  router: { reload: vi.fn(), get: vi.fn(), visit: vi.fn() },
  usePage: () => ({ props: { shell: { menu: [] }, errors: {} }, url: '/' }),
  useForm: (d: Record<string, unknown>) => { let t = (x: unknown) => x; return { data: d, processing: false, setData: vi.fn(), transform: (f: (x: unknown) => unknown) => { t = f; }, post: (url: string) => post(url, t(d)) }; },
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children?: ReactNode }) => <div>{children}</div> }));

import AceitePublico from '@/Pages/ComunicacaoVisual/AceitePublico';
import AndamentoPublico from '@/Pages/ComunicacaoVisual/AndamentoPublico';
import { Producao } from '@/Pages/ComunicacaoVisual/Ordem';
import Painel, { type PecaDaFila } from '@/Pages/ComunicacaoVisual/Painel';
import { AcoesDoOrcamento } from '@/Pages/ComunicacaoVisual/_components/AcoesDoOrcamento';
import { linhasDe } from '@/Pages/ComunicacaoVisual/_components/linhasDe';

const contrato = (id: string) => document.querySelector(`[data-contract="${id}"]`);
const responde = (corpo: unknown, ok = true) => { const f = vi.fn().mockResolvedValue({ ok, status: ok ? 200 : 422, json: () => Promise.resolve(corpo) }); vi.stubGlobal('fetch', f); return f; };
afterEach(() => { cleanup(); vi.unstubAllGlobals(); post.mockClear(); });

const peca = (id: number, numero: string, x: Partial<PecaDaFila> = {}): PecaDaFila => ({ item_id: id, os_id: id, numero, cliente: 'Ana', descricao: 'Banner', material: 'Lona', falta_m2: 10, prazo: '2026-10-21', prazo_da_peca: false, urgente: false, parada: false, previsao: '2026-10-22', atrasa: true, ...x });
const LIGADO = { painel_producao: true, compra_das_os: false, rota_do_dia: false, combinado_cliente: false, manutencao_maquina: false };

describe('painel', () => {
  it('UC-CVPNL-01 · só aparece o bloco ligado', () => {
    render(<Painel ligado={LIGADO} dia="2026-10-20" mes="2026-10" m2PorDia={20} fila={[]} numeros={null} />);
    expect(['fila', 'numeros', 'compra', 'rota', 'manutencao', 'combinado'].filter((b) => contrato(b))).toEqual(['fila', 'numeros']);
  });

  it('UC-CVPNL-03 · urgente mostra quem atrasa antes de gravar', async () => {
    const f = responde({ atrasam: [{ numero: 'OS-2', cliente: 'Bia', previsao: '2026-10-23' }] });
    render(<Painel podeMudar ligado={LIGADO} dia="2026-10-20" mes="2026-10" m2PorDia={20} fila={[peca(1, 'OS-1'), peca(2, 'OS-2', { atrasa: false })]} numeros={null} />);
    expect(screen.getAllByText('Vai atrasar')).toHaveLength(1);
    fireEvent.click(screen.getAllByRole('button', { name: 'Urgente' })[0]!);
    await waitFor(() => expect(contrato('quem-atrasa')?.textContent).toContain('OS-2, Bia: fica para 23/10/2026'));
    expect(f).toHaveBeenCalledTimes(1);
    expect(f.mock.calls[0]![1].method).toBe('GET');
    fireEvent.click(screen.getByRole('button', { name: 'Passar na frente' }));
    await waitFor(() => expect(f).toHaveBeenCalledTimes(2));
    expect(f.mock.calls[1]).toMatchObject(['/comunicacao-visual/api/os/1/urgente', { method: 'PUT', body: '{"urgente":true}' }]);
  });

  it('a recusa do servidor aparece e nada some da tela', async () => {
    responde({ message: 'Há etapa nesta máquina em 21/10 08:00.' }, false);
    render(<Painel podeCadastrar ligado={{ ...LIGADO, painel_producao: false }} dia="2026-10-20" mes="2026-10" m2PorDia={null} manutencao={{ maquinas: [{ id: 1, nome: 'Plotter' }], paradas: [{ id: 7, maquina: 'Plotter', inicio: '2026-10-21 10:00', fim: '2026-10-21 12:00', motivo: 'Cabeçote' }] }} />);
    fireEvent.click(screen.getByRole('button', { name: 'Desmarcar a parada da Plotter' }));
    await waitFor(() => expect(contrato('erro')?.textContent).toContain('Há etapa nesta máquina'));
  });
});

describe('ficha da OS', () => {
  const os = { id: 5, numero: 'OS-5', etapa: 'producao', proximas: [], inicio: null, prazo: null, concluida_em: null, observacoes: null, cliente: null };
  const abrir = (motivos: string[]) => {
    const agir = vi.fn((fn: () => Promise<unknown>) => { void fn(); });
    render(<Producao os={os} itens={[]} apontamentos={[]} meu={{ id: 9, os_id: 5, os_numero: 'OS-5', maquina: null, iniciado_em: null }} podeApontar motivosDeRefugo={motivos} ocupado={false} agir={agir} />);
  };
  it('UC-CVLIB-05 · com a impressão segura, a ficha diz por quê e não oferece iniciar', () => {
    const base = { os: { ...os, etapa: 'arte' }, itens: [], apontamentos: [], meu: null, podeApontar: true, ocupado: false, agir: vi.fn() };
    const { rerender } = render(<Producao {...base} segura="A OS-5 ainda não pode ir para a produção: falta aprovar a arte." />);
    expect(screen.getByText(/falta aprovar a arte/)).toBeTruthy();
    expect(screen.queryByRole('button', { name: /Começar o trabalho/ })).toBeNull();
    rerender(<Producao {...base} segura={null} />);
    expect(screen.getByRole('button', { name: /Começar o trabalho/ })).toBeTruthy();
  });
  it('UC-CVPNL-05 · desligada, o pedido é o de sempre', () => {
    const f = responde({});
    abrir([]);
    expect(screen.queryByLabelText(/m² perdidos/)).toBeNull();
    fireEvent.change(screen.getByLabelText('m² produzidos'), { target: { value: '3,5' } });
    fireEvent.click(screen.getByRole('button', { name: /Terminar o trabalho/ }));
    expect(JSON.parse(f.mock.calls[0]![1].body)).toEqual({ m2_produzido: '3.5', observacoes: null });
  });
  it('UC-CVPNL-05 · ligada, perda sem motivo não deixa finalizar', () => {
    abrir(['Cor errada']);
    fireEvent.change(screen.getByLabelText('m² produzidos'), { target: { value: '3' } });
    expect((screen.getByRole('button', { name: /Terminar o trabalho/ }) as HTMLButtonElement).disabled).toBe(false);
    fireEvent.change(screen.getByLabelText(/m² perdidos/), { target: { value: '1' } });
    expect((screen.getByRole('button', { name: /Terminar o trabalho/ }) as HTMLButtonElement).disabled).toBe(true);
  });
  it('UC-CVPNL-05 · a perda de uma impressão não passa para a próxima', () => {
    const f = responde({});
    const agir = vi.fn((fn: () => Promise<unknown>) => { void fn(); });
    const base = { os, itens: [], apontamentos: [], podeApontar: true, motivosDeRefugo: ['Cor errada'], ocupado: false, agir };
    const meu = { id: 9, os_id: 5, os_numero: 'OS-5', maquina: null, iniciado_em: null };
    const { rerender } = render(<Producao {...base} meu={meu} />);
    fireEvent.change(screen.getByLabelText('m² produzidos'), { target: { value: '15' } });
    fireEvent.change(screen.getByLabelText(/m² perdidos/), { target: { value: '1' } });
    fireEvent.change(screen.getByLabelText(/Lote da bobina/), { target: { value: 'L-1' } });
    rerender(<Producao {...base} meu={null} />);
    fireEvent.click(screen.getByRole('button', { name: /Começar o trabalho/ }));
    rerender(<Producao {...base} meu={{ ...meu, id: 10 }} />);
    fireEvent.change(screen.getByLabelText('m² produzidos'), { target: { value: '3' } });
    fireEvent.click(screen.getByRole('button', { name: /Terminar o trabalho/ }));
    const ultima = f.mock.calls.at(-1)!;
    expect(ultima[0]).toContain('/10/finalizar');
    expect(JSON.parse(ultima[1].body)).toMatchObject({ m2_produzido: '3', m2_refugo: null, refugo_motivo: null, lote: null });
  });
  it('UC-CVMGR-06 · linhas soltas e em faixa', () => {
    expect(linhasDe('3, 7-9 3;12')).toEqual([3, 7, 8, 9, 12]);
    expect(linhasDe('abc -4')).toEqual([]);
  });
});

describe('orçamento', () => {
  it('UC-CVMGR-05 · mostra o que falta e só o botão de quem pode', () => {
    render(<AcoesDoOrcamento id={3} numero="ORC-3" aberto funcoes={{ repetir: false, perder: null, combinado: false, aprovar: ['financeiro'] }} faltam={['comercial', 'financeiro']} />);
    expect(screen.getByText('Falta aprovar: comercial e financeiro')).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Aprovar pelo comercial' })).toBeNull();
    expect((screen.getByRole('button', { name: 'Aprovar pelo financeiro' }) as HTMLButtonElement).disabled).toBe(false);
  });

  const orcamento = { empresa: 'Gráfica', numero: 'ORC-1', data_emissao: null, data_validade: null, itens: [], subtotal: 10, desconto: 0, extras: 0, custo_instalacao: 0, custo_entrega: 0, total: 10, situacao: 'aberto' as const, decisao: null };
  it('UC-CVMGR-01 · com pessoa autorizada, só aceita com o nome; sem, o pedido é o de sempre', () => {
    render(<AceitePublico token="t" feito={null} orcamento={{ ...orcamento, pede_nome: true }} />);
    const aceitar = screen.getByRole('button', { name: 'Aceitar orçamento' });
    expect((aceitar as HTMLButtonElement).disabled).toBe(true);
    fireEvent.change(screen.getByLabelText('Seu nome completo'), { target: { value: 'Ana Souza' } });
    fireEvent.click(aceitar);
    expect(post).toHaveBeenLastCalledWith('/orcamento-cv/t/aceitar', { quem: 'Ana Souza' });
    cleanup();
    render(<AceitePublico token="t" feito={null} orcamento={orcamento} />);
    expect(contrato('quem-aprova')).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: 'Aceitar orçamento' }));
    expect(post).toHaveBeenLastCalledWith('/orcamento-cv/t/aceitar', {});
  });

  it('UC-CVAND-01 · o andamento marca a etapa de agora', () => {
    render(<AndamentoPublico andamento={{ empresa: 'Gráfica', numero: 'OS-1', prazo: '2026-10-30', entregue_em: null, esperando_cliente: true, passos: [{ nome: 'Arte', situacao: 'feito' }, { nome: 'Impressão', situacao: 'agora' }], pecas: [{ descricao: 'Banner', quantidade: 2 }] }} />);
    expect(document.querySelector('[aria-current="step"]')?.textContent).toContain('Impressão');
    expect(contrato('esperando')).not.toBeNull();
    expect(document.body.textContent).not.toContain('R$');
  });
});
