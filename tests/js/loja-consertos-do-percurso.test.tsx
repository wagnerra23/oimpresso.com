// Defeitos que o percurso da loja de roupa achou nas telas (UC-VLOJ-711, 712, 713, 718, 720, 722, 723 e 724). O lado do servidor está em
// tests/Feature/Domain/Loja/ConsertosDoPercursoTest.php.
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { act, cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

const post = vi.fn();
vi.mock('@inertiajs/react', () => ({ Head: () => null, Link: 'a', router: { post: (...a: unknown[]) => post(...a), reload: vi.fn(), get: vi.fn(), visit: vi.fn() }, usePage: () => ({ props: {} }) }));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));

import { GeradorDeGrade } from '@/Pages/Produto/_components/formulario/GeradorDeGrade';
import { gradeInicial } from '@/Pages/Produto/_components/formulario/grade';
import Etiquetas from '@/Pages/Produto/Etiquetas/Index';
import BuscaDePeca from '@/Pages/Loja/_shared/BuscaDePeca';
import EscolherCliente from '@/Pages/Loja/_shared/EscolherCliente';
import TerminarAtendimento from '@/Pages/Loja/ListaDaVez/_components/TerminarAtendimento';
import PedidoPorGrade from '@/Pages/Sells/_components/PedidoPorGrade';
import SellsTabelaUnificada from '@/Pages/Sells/_components/SellsTabelaUnificada';
import { chaveDaFila, chaveDoEnvio, enviarFila, guardarVenda, lerFila, temInternet } from '@/Pages/Sells/_components/semInternet';
import { valorDoDia } from '@/Pages/Sells/_components/valorDoDia';

let rede: ReturnType<typeof vi.fn>;
const json = (corpo: unknown, ok = true) => ({ ok, json: () => Promise.resolve(corpo) });
/** Rede que só responde quando o teste manda, e que obedece ao corte. */
const devagar = () => {
  let responder: (v: unknown) => void = () => undefined;
  rede.mockImplementation((_u: string, o?: { signal?: AbortSignal }) => new Promise((ok, falha) => {
    responder = ok;
    o?.signal?.addEventListener('abort', () => falha(new DOMException('cortado', 'AbortError')));
  }));
  return (v: unknown) => act(async () => { responder(json(v)); });
};

beforeEach(() => {
  localStorage.clear();
  post.mockReset();
  Object.defineProperty(navigator, 'onLine', { configurable: true, value: true });
  rede = vi.fn();
  vi.stubGlobal('fetch', rede);
});
afterEach(() => { cleanup(); vi.useRealTimers(); vi.unstubAllGlobals(); });

describe('UC-VLOJ-712 · servidor lento não é falta de internet', () => {
  it('estourou o tempo: há internet e o servidor demora; a venda segue o caminho normal', async () => {
    vi.useFakeTimers();
    devagar();
    const r = temInternet(4000);
    await vi.advanceTimersByTimeAsync(4100);
    expect(await r).toEqual({ ok: true, token: '', lento: true });
  });

  it('rede caída e navegador sem rede continuam sendo falta de internet', async () => {
    rede.mockRejectedValue(new TypeError('Failed to fetch'));
    expect((await temInternet()).ok).toBe(false);
    Object.defineProperty(navigator, 'onLine', { configurable: true, value: false });
    expect((await temInternet()).ok).toBe(false);
  });

  it('com o servidor lento, a fila espera: a venda guardada não some nem vira "sessão terminou"', async () => {
    vi.useFakeTimers();
    const chave = chaveDaFila(98, 7);
    guardarVenda(chave, { uuid: 'a', vendidaEm: new Date().toISOString(), payload: {}, cliente: 'Consumidor', total: 1, pecas: 1 });
    devagar();
    const r = enviarFila(chave);
    await vi.advanceTimersByTimeAsync(60000);
    expect(await r).toEqual({ enviadas: 0, falharam: 0 });
    expect(lerFila(chave).map((v) => v.erro)).toEqual([null]);
  });

  it('salvar de novo a mesma venda leva a mesma chave; mudou a venda, chave nova', () => {
    const a = chaveDoEnvio(null, '{"total":100}');
    expect(chaveDoEnvio(a, '{"total":100}')).toBe(a);
    expect(chaveDoEnvio(a, '{"total":90}').uuid).not.toBe(a.uuid);
  });
});

describe('UC-VLOJ-713 · a fila diz há quanto tempo a venda foi feita', () => {
  it('manda os segundos de espera, e só quando a pessoa não escolheu a data', async () => {
    vi.useFakeTimers({ now: new Date('2026-12-25T17:00:00Z') });
    const chave = chaveDaFila(98, 7);
    const v = (uuid: string, horaAutomatica?: boolean) => ({ uuid, vendidaEm: '2026-12-25T16:40:00.000Z', payload: { status: 'final' }, cliente: 'Consumidor', total: 1, pecas: 1, horaAutomatica });
    guardarVenda(chave, v('auto', true));
    guardarVenda(chave, v('escolhida', false));
    rede.mockImplementation((url: string) => Promise.resolve(json(url === '/pos' ? { success: 1 } : { token: 't' })));
    expect(await enviarFila(chave)).toEqual({ enviadas: 2, falharam: 0 });
    const corpos = rede.mock.calls.filter((c) => c[0] === '/pos').map((c) => JSON.parse(c[1].body));
    expect(corpos.map((c) => [c.offline_uuid, c.offline_ha_segundos])).toEqual([['auto', 1200], ['escolhida', undefined]]);
  });
});

describe('UC-VLOJ-718 · Gerar variações no primeiro clique', () => {
  const abrir = (mudar = vi.fn()) => {
    render(<GeradorDeGrade grade={gradeInicial(25)} mudar={mudar} modelos={[]} margemPadrao={25} opcoes={{ modelo: 'Tamanho e cor', grades: [], cores: [] }} />);
    return mudar;
  };

  it('o que está digitado nos campos entra na conta, sem Enter e sem segundo clique', () => {
    const mudar = abrir();
    fireEvent.change(screen.getByLabelText('Cores'), { target: { value: 'Preto' } });
    fireEvent.blur(screen.getByLabelText('Cores'));
    fireEvent.change(screen.getByLabelText('Tamanhos'), { target: { value: 'P, M, G' } });
    const botao = screen.getByRole('button', { name: /Gerar/ });
    // Apertar o botão não tira o foco do campo: a tela não muda de altura embaixo do dedo.
    expect(fireEvent.mouseDown(botao)).toBe(false);
    fireEvent.click(botao);
    expect(mudar).toHaveBeenCalledTimes(1);
    expect(mudar.mock.calls[0]![0].valores.map((v: { nome: string }) => v.nome)).toEqual(['P/Preto', 'M/Preto', 'G/Preto']);
    expect(screen.getByRole('status').textContent).toContain('3 variações geradas');
  });
});

describe('UC-VLOJ-720 · enquanto procura, diz que está procurando', () => {
  it('peça: "Procurando..." até a resposta, e só então "Nenhuma peça encontrada."', async () => {
    const responder = devagar();
    render(<BuscaDePeca url="/x" rotulo="Peça" escolhida={null} onEscolher={vi.fn()} />);
    fireEvent.change(screen.getByLabelText('Peça'), { target: { value: 'vest' } });
    expect(screen.getByText('Procurando...')).toBeTruthy();
    await waitFor(() => expect(rede).toHaveBeenCalled());
    expect(screen.queryByText('Nenhuma peça encontrada.')).toBeNull();
    await responder([]);
    expect(screen.getByText('Nenhuma peça encontrada.')).toBeTruthy();
    expect(screen.queryByText('Procurando...')).toBeNull();
  });

  it('cliente: o mesmo; e busca que falhou não diz que o cliente não existe', async () => {
    const responder = devagar();
    render(<EscolherCliente url="/x" valor={null} onChange={vi.fn()} />);
    fireEvent.change(screen.getByLabelText('Cliente'), { target: { value: 'ana' } });
    expect(screen.getByText('Procurando...')).toBeTruthy();
    await waitFor(() => expect(rede).toHaveBeenCalled());
    await responder({ revendedores: [] });
    expect(screen.getByText('Nenhum cliente com esse nome.')).toBeTruthy();
    rede.mockRejectedValue(new TypeError('rede'));
    fireEvent.change(screen.getByLabelText('Cliente'), { target: { value: 'bia' } });
    await waitFor(() => expect(screen.getByText('Não deu para procurar. Tente de novo.')).toBeTruthy());
    expect(screen.queryByText('Nenhum cliente com esse nome.')).toBeNull();
  });
});

describe('UC-VLOJ-722 · terminar o atendimento', () => {
  const quem = { user_id: 2, nome: 'Bia', situacao: 'atendendo' as const, desde: '2026-12-25 10:05:00', preferencia: false };
  const abrir = (vendas: Parameters<typeof TerminarAtendimento>[0]['vendas']) => render(<TerminarAtendimento quem={quem} vendas={vendas} motivos={{ olhando: 'Só olhando' }} erro="" ocupado={false} fechar={vi.fn()} terminar={vi.fn()} />);

  it('só a venda feita depois que ela começou, e venda sem número é legível', () => {
    abrir([{ id: 9, numero: '', hora: '10:20', total: 440, vendedora: 2, lancada: '2026-12-25 10:20:00' }, { id: 8, numero: '0006', hora: '09:50', total: 100, vendedora: 2, lancada: '2026-12-25 09:50:00' }]);
    expect(screen.getByLabelText(/^Venda sem número, 10:20/)).toBeTruthy();
    expect(screen.queryByLabelText(/0006/)).toBeNull();
  });

  it('nenhuma ainda: diz isso em vez de deixar a lista muda', () => {
    abrir([]);
    expect(screen.getByText('Nenhuma venda desta loja desde 10:05.')).toBeTruthy();
  });
});

describe('UC-VLOJ-723 · grade da venda com o saldo à vista', () => {
  const grade = (mais: Record<string, unknown> = {}) => ({
    product_id: 5, nome: 'Vestido', mode: '2d', rows: [{ id: 'P', label: 'P' }, { id: 'G', label: 'G' }], cols: [{ id: 'Azul', label: 'Azul' }], cellVariationMap: { P__Azul: 51, G__Azul: 52 },
    pecas: { 51: { nome: 'P/Azul', sku: 'a', saldo: 4, cheio: 100, promocao: null }, 52: { nome: 'G/Azul', sku: 'b', saldo: 5, cheio: 100, promocao: null } }, controla_estoque: true, trava_no_saldo: true, ...mais,
  });
  const abrir = async (g: unknown, finalizada = true) => {
    rede.mockImplementation((url: string) => Promise.resolve(json(String(url).includes('/pecas') ? [{ product_id: 5, variation_id: 51, peca: 'Vestido', nome: 'P/Azul' }] : g)));
    render(<PedidoPorGrade faixas={[]} loja={1} tabela={null} cliente={3} linhas={[]} onConfirmar={vi.fn()} finalizada={finalizada} />);
    fireEvent.click(screen.getByRole('button', { name: /Digitar pela grade/ }));
    fireEvent.change(screen.getByLabelText('Peça do pedido'), { target: { value: 'vest' } });
    fireEvent.click(await screen.findByRole('button', { name: 'Vestido' }));
    return screen.findByLabelText('Quantidade G Azul');
  };
  const botao = () => screen.getByRole('button', { name: /^Pôr/ }) as HTMLButtonElement;

  it('mostra o saldo de cada tamanho antes de digitar e apaga o botão só enquanto passa dele', async () => {
    const campo = await abrir(grade());
    expect(screen.getByText('tem 4')).toBeTruthy();
    expect(screen.getByText('tem 5')).toBeTruthy();
    fireEvent.change(campo, { target: { value: '9' } });
    expect(screen.getByText(/Sem saldo nesta loja: G\/Azul \(tem 5\)/)).toBeTruthy();
    expect(botao().disabled).toBe(true);
    fireEvent.change(campo, { target: { value: '5' } });
    expect(botao().disabled).toBe(false);
  });

  it('empresa que vende sem estoque e orçamento só avisam; peça sem controle de estoque nem fala em saldo', async () => {
    fireEvent.change(await abrir(grade({ trava_no_saldo: false })), { target: { value: '9' } });
    expect(botao().disabled).toBe(false);
    cleanup();
    fireEvent.change(await abrir(grade(), false), { target: { value: '9' } });
    expect(botao().disabled).toBe(false);
    cleanup();
    fireEvent.change(await abrir(grade({ controla_estoque: false, trava_no_saldo: false })), { target: { value: '9' } });
    expect(screen.queryByText(/tem 5|Sem saldo/)).toBeNull();
    expect(botao().disabled).toBe(false);
  });
});

describe('UC-VLOJ-711 · etiqueta sem modelo cadastrado', () => {
  const props = (mais: Record<string, unknown> = {}) => ({
    linhas: [{ product_id: 1, variation_id: 2, nome: 'Vestido', variacao: 'P', sku: 'V-1', precos: { 0: { inclusive: 'R$ 100,00', exclusive: 'R$ 100,00' } } }],
    grupos: [], modelos: [], negocio: 'Loja', usa_lote: false, usa_validade: false, podeCriarModelo: true, ...mais,
  }) as never;
  const modelo = (id: number, padrao: boolean) => ({ id, nome: `Modelo ${id}`, colunas: 3, por_folha: 33, largura: 6.3, altura: 2.5, padrao });

  it('diz por que não imprime, cria no clique e já escolhe o padrão quando os modelos chegam', () => {
    const { rerender } = render(<Etiquetas {...props()} />);
    const aviso = screen.getByRole('alert');
    expect(aviso.textContent).toContain('ainda não tem modelo de etiqueta');
    expect(aviso.querySelector('a')?.getAttribute('href')).toBe('/barcodes');
    expect(post).not.toHaveBeenCalled();
    fireEvent.click(screen.getByRole('button', { name: 'Criar modelos prontos' }));
    expect(post.mock.calls[0]![0]).toBe('/barcodes/modelos-prontos');
    rerender(<Etiquetas {...props({ modelos: [modelo(7, false), modelo(8, true)] })} />);
    expect(screen.queryByRole('alert')).toBeNull();
    expect((screen.getByRole('button', { name: /^Imprimir/ }) as HTMLButtonElement).disabled).toBe(false);
    expect(screen.getByLabelText('Modelo de etiqueta').textContent).toContain('Modelo 8');
  });

  it('quem não pode cadastrar modelo lê a quem pedir, sem botão que daria erro', () => {
    render(<Etiquetas {...props({ podeCriarModelo: false })} />);
    expect(screen.getByRole('alert').textContent).toContain('Peça');
    expect(screen.queryByRole('button', { name: 'Criar modelos prontos' })).toBeNull();
  });
});

describe('UC-VLOJ-724 · valores e plural', () => {
  it('faturado do dia aparece inteiro até 99.999,99', () => {
    const limpo = (n: number) => valorDoDia(n).replace(/\s/g, ' ');
    expect([1020, 999.9, 99999.99, 100000, 1234567].map(limpo)).toEqual(['R$ 1.020,00', 'R$ 999,90', 'R$ 99.999,99', 'R$ 100,0k', 'R$ 1234,6k']);
  });
});

describe('UC-VLOJ-725 · forma de pagamento na lista de vendas', () => {
  const linha = (mais: Record<string, unknown>) => ({ id: 1, transaction_date: '2026-12-25 10:00:00', invoice_no: '0005', final_total: 100, total_paid: 100, payment_status: 'paid', status: 'final', customer_name: 'Ana', installments: 2, seller_origin: 'balcão', items_count: 1, ...mais });
  const abrir = (mais: Record<string, unknown>) => render(<SellsTabelaUnificada {...({ rows: [linha(mais)], loading: false, visibleColumns: ['payment'], selectedIds: new Set(), favSet: new Set(), focusIdx: -1, filteredCount: 1,
    rowsRef: { current: [] }, onToggleSel: vi.fn(), onToggleAll: vi.fn(), onRowClick: vi.fn(), onPaySuccess: vi.fn() } as never)} />);

  it('duas formas aparecem por extenso, sem contagem; duas vezes a mesma forma diz "2 pagamentos"', () => {
    abrir({ payment_method_label: 'Dinheiro + Vale-presente', formas_diferentes: true, payment_methods_count: 2 });
    expect(screen.getByText('Dinheiro + Vale-presente')).toBeTruthy();
    expect(screen.queryByText('2 pagamentos')).toBeNull();
    cleanup();
    abrir({ payment_method_label: 'Dinheiro', formas_diferentes: false });
    expect(screen.getByText('2 pagamentos')).toBeTruthy();
  });
});
