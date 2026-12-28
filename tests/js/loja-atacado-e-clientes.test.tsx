// Pedido pela grade, fidelidade por nível, clientes para chamar e dados pessoais: o que é da tela.
// A conta é do servidor: PedidoPorGradeTest, FidelidadePorNivelTest, CampanhasDaLojaTest e DadosDoClienteTest (UC-VLOJ-500 a 526, 379 a 382).
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, renderHook, screen, waitFor } from '@testing-library/react';

const reload = vi.fn();
vi.mock('@inertiajs/react', () => ({ Head: () => null, router: { reload: (...a: unknown[]) => reload(...a), get: vi.fn() }, usePage: () => ({ props: {} }), Link: 'a' }));
vi.mock('@/Layouts/AppShellV2', () => ({ default: 'div' }));

import DadosPessoaisDoCliente from '@/Pages/Cliente/_show/DadosPessoaisDoCliente';
import Campanhas from '@/Pages/Loja/Campanhas/Index';
import Fidelidade from '@/Pages/Loja/Fidelidade/Index';
import PrecoPorQuantidade from '@/Pages/Loja/PrecoPorQuantidade/Index';
import PedidoPorGrade from '@/Pages/Sells/_components/PedidoPorGrade';
import { camposDaFaixa, precoDaFaixa, refazerFaixas, useGradeNaTroca, type LinhaDaVenda } from '@/Pages/Sells/_components/pedidoPorGrade';

type Resposta = { status?: number; corpo: unknown };
const rede = (rotas: Record<string, Resposta>) => {
  const f = vi.fn((url: string, o?: RequestInit) => {
    const r = rotas[`${o?.method ?? 'GET'} ${url.split('?')[0]}`] ?? { status: 404, corpo: {} };
    return Promise.resolve({ ok: (r.status ?? 200) < 400, status: r.status ?? 200, json: () => Promise.resolve(r.corpo) });
  });
  vi.stubGlobal('fetch', f);
  return f;
};
const corpo = (f: ReturnType<typeof rede>, i: number) => JSON.parse(f.mock.calls[i]![1]!.body as string);
const escreve = (campo: HTMLElement, valor: string) => { fireEvent.change(campo, { target: { value: valor } }); fireEvent.blur(campo); };
const botao = (nome: string | RegExp) => screen.getByRole('button', { name: nome }) as HTMLButtonElement;
afterEach(() => { cleanup(); vi.unstubAllGlobals(); reload.mockReset(); });

const FAIXAS = [{ minimo: 12, pct: 10 }, { minimo: 30, pct: 20 }];
const linha = (m: Partial<LinhaDaVenda>): LinhaDaVenda => ({ product_id: 1, variation_id: 11, quantity: 12, unit_price: 45, preco_tabela: 45, da_grade: { cheio: 50, promocao: null, pct: 10 }, ...m });

describe('Pedido pela grade', () => {
  it('UC-GRADL-01 · a faixa acompanha a quantidade do modelo, o preço digitado fica e a promoção não soma', () => {
    expect([precoDaFaixa({ cheio: 50, promocao: null }, 10), precoDaFaixa({ cheio: 50, promocao: 42.5 }, 10), precoDaFaixa({ cheio: 50, promocao: 42.5 }, 20), precoDaFaixa({ cheio: 49.9, promocao: null }, 12.5)]).toEqual([45, 42.5, 40, 43.66]);
    const onze = refazerFaixas([linha({ quantity: 11 })], FAIXAS)[0]!;
    expect([onze.unit_price, onze.da_grade?.pct]).toEqual([50, 0]);
    expect(camposDaFaixa(onze)).toEqual({ da_grade: undefined });
    // A peça bipada do mesmo modelo conta na quantidade; a de outro modelo, não.
    const juntas = refazerFaixas([linha({ quantity: 11, unit_price: 50, preco_tabela: 50 }), linha({ variation_id: 12, quantity: 1, da_grade: undefined, unit_price: 50, preco_tabela: 50 }), linha({ product_id: 2, variation_id: 21, quantity: 40, da_grade: undefined, unit_price: 9 })], FAIXAS);
    expect(juntas.map((l) => l.unit_price)).toEqual([45, 50, 9]);
    const digitada = refazerFaixas([linha({ quantity: 30, unit_price: 44 })], FAIXAS)[0]!;
    expect(digitada.unit_price).toBe(44);
    expect(camposDaFaixa(digitada)).toEqual({ da_grade: undefined });
    expect(camposDaFaixa(linha({}))).toEqual({ da_grade: undefined, faixa_pct: 10 });
    const semGrade = [linha({ da_grade: undefined })];
    expect(refazerFaixas(semGrade, FAIXAS)).toBe(semGrade);
  });

  const GRADE = { product_id: 1, nome: 'Camiseta', mode: '2d', rows: [{ id: 'P', label: 'P' }, { id: 'M', label: 'M' }], cols: [{ id: 'Preto', label: 'Preto' }], cellVariationMap: { P__Preto: 11, M__Preto: 12 },
    pecas: { 11: { nome: 'P/Preto', sku: 'C-P', saldo: 20, cheio: 50, promocao: null }, 12: { nome: 'M/Preto', sku: 'C-M', saldo: 2, cheio: 50, promocao: null } } };

  it('UC-GRADL-02 · reabrir traz o que está na venda; mostra a próxima faixa, o total e o que não tem saldo', async () => {
    const f = rede({ 'GET /loja/pedido-por-grade/pecas': { corpo: [{ product_id: 1, variation_id: 11, peca: 'Camiseta', nome: 'x' }] }, 'GET /loja/pedido-por-grade/1': { corpo: GRADE } });
    const confirmar = vi.fn();
    render(<PedidoPorGrade faixas={FAIXAS} loja={3} tabela={null} cliente={7} linhas={[linha({ quantity: 8 })]} onConfirmar={confirmar} />);
    fireEvent.click(botao('Digitar pela grade'));
    fireEvent.change(screen.getByLabelText('Peça do pedido'), { target: { value: 'cam' } });
    fireEvent.click(await screen.findByRole('button', { name: 'Camiseta' }));
    const conta = await screen.findByTestId('conta-da-grade');
    expect(f.mock.calls.at(-1)![0]).toBe('/loja/pedido-por-grade/1?loja=3&cliente=7');
    expect(conta.textContent).toMatch(/8 peças: R\$\s400,00.*Com mais 4, o modelo sai com 10% a menos/);
    const casas = screen.getAllByRole('spinbutton').length ? screen.getAllByRole('spinbutton') : screen.getAllByRole('textbox');
    fireEvent.change(casas[1]!, { target: { value: '4' } });
    await waitFor(() => expect(conta.textContent).toMatch(/12 peças, 10% a menos: R\$\s540,00/));
    expect(conta.textContent).toContain('Sem saldo nesta loja: M/Preto (tem 2)');
    fireEvent.click(botao('Pôr 12 na venda'));
    expect(confirmar.mock.calls[0]![0]).toBe(1);
    expect(confirmar.mock.calls[0]![1].map((l: { variation_id: number; quantity: number; unit_price: number }) => [l.variation_id, l.quantity, l.unit_price])).toEqual([[11, 8, 45], [12, 4, 45]]);
  });

  it('UC-GRADL-02 · trocar a tabela refaz o preço das linhas da grade, e só delas', async () => {
    rede({ 'GET /loja/pedido-por-grade/1': { corpo: { ...GRADE, pecas: { 11: { ...GRADE.pecas[11], cheio: 40 } } } } });
    let linhas = [linha({}), linha({ product_id: 2, variation_id: 21, da_grade: undefined, unit_price: 9 })];
    const aplicar = (muda: (l: LinhaDaVenda[]) => LinhaDaVenda[]) => { linhas = muda(linhas); };
    const { rerender } = renderHook((p: { tabela: number | null }) => useGradeNaTroca(true, FAIXAS, linhas, 3, p.tabela, 7, aplicar), { initialProps: { tabela: null as number | null } });
    rerender({ tabela: 5 });
    await waitFor(() => expect(linhas.map((l) => l.unit_price)).toEqual([36, 9]));
  });

  it('UC-PQTDL-01 · grava a lista inteira de faixas e mostra a recusa', async () => {
    const f = rede({ 'POST /loja/preco-por-quantidade': { corpo: { ok: true } } });
    render(<PrecoPorQuantidade faixas={[{ minimo: 12, pct: 10 }]} />);
    expect(screen.getByText(/sai por R\$\s90,00/)).toBeTruthy();
    fireEvent.click(botao('Nova faixa'));
    escreve(screen.getByLabelText('Peças da faixa 2'), '30');
    fireEvent.click(botao('Gravar'));
    await screen.findByRole('status');
    expect(corpo(f, 0)).toEqual({ faixas: [{ minimo: 12, pct: 10 }, { minimo: 30, pct: 15 }] });
    rede({ 'POST /loja/preco-por-quantidade': { status: 422, corpo: { message: 'Há duas faixas a partir de 12 peças.' } } });
    fireEvent.click(botao('Gravar'));
    expect((await screen.findByRole('alert')).textContent).toBe('Há duas faixas a partir de 12 peças.');
  });
});

describe('Clientes da loja', () => {
  it('UC-FIDEL-01 · diz quanto falta para subir, e quem não gere não vê o botão de gravar', () => {
    const p = { niveis: [{ nome: 'Prata', minimo: 500, multiplicador: 1.5 }], meses: 12, busca: '', pontos: { ligados: true, por: 2 }, por_nivel: { Prata: 1 }, cortou: false,
      clientes: [{ id: 1, nome: 'Fabi', comprado: 820.5, pontos: 90, nivel: 'Prata', multiplicador: 1.5, proximo: 'Ouro', falta: 179.5 }] };
    const { rerender } = render(<Fidelidade {...p} podeMudar={false} />);
    expect(screen.getByText(/R\$\s179,50 para Ouro/)).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Gravar níveis' })).toBeNull();
    rerender(<Fidelidade {...p} podeMudar pontos={{ ligados: false, por: 2 }} />);
    expect(screen.getByText(/venda de R\$\s100,00 dá 75 pontos/)).toBeTruthy();
    expect(screen.getByRole('note').textContent).toContain('pontos estão desligados');
  });

  const PROPS = { semResposta: false, campanhas: [], opcoes: { lojas: { 1: 'Centro' }, categorias: { 4: 'Calças' }, colecoes: [] }, podeCriar: true,
    hoje: { sem_resposta: 2, clientes: [{ id: 8, nome: 'Bia', celular: '48999990000', motivo: 'sumiu', porque: 'Comprava sempre e não vem há 100 dias.', texto: 'Oi, Bia!' }] } };

  it('UC-CAMPL-01 · a mensagem é a daquela cliente, nada é enviado sozinho, e "Já chamei" grava com o motivo', async () => {
    const f = rede({ 'POST /loja/campanhas/chamei': { corpo: { ok: true } } });
    render(<Campanhas {...PROPS} />);
    expect(screen.getByText(/2 clientes ficaram de fora porque ainda não disseram se aceita mensagem/)).toBeTruthy();
    fireEvent.click(botao('Mensagem para Bia'));
    expect(screen.getByText('Oi, Bia!')).toBeTruthy();
    expect(screen.getByText(/Nada é enviado sozinho: quem manda é você/)).toBeTruthy();
    expect(f).not.toHaveBeenCalled();
    fireEvent.click(botao('Já chamei Bia'));
    await waitFor(() => expect(reload).toHaveBeenCalled());
    expect(corpo(f, 0)).toEqual({ cliente: 8, motivo: 'sumiu' });
  });

  it('UC-CAMPL-02 · o segmento vai só com o que foi preenchido, conta antes e abre a lista depois de gravar', async () => {
    const f = rede({ 'POST /loja/campanhas/previa': { corpo: { entram: 5, sem_resposta: 3, recusaram: 1, sem_celular: 0 } }, 'POST /loja/campanhas': { corpo: { id: 12 } },
      'GET /loja/campanhas/12': { corpo: { campanha: { id: 12, nome: 'Jeans 42' }, cortou: false, clientes: [{ id: 8, nome: 'Bia', celular: '1', texto: 'Oi, Bia!', ultima: '2026-09-15', chamada_em: null }] } } });
    render(<Campanhas {...PROPS} />);
    fireEvent.click(botao('Nova campanha'));
    escreve(screen.getByLabelText('Não compra há (dias)'), '90');
    fireEvent.change(screen.getByLabelText('Veste'), { target: { value: '42' } });
    fireEvent.click(botao('Ver quantas'));
    expect((await screen.findByText(/5 clientes entram/)).textContent).toBe('5 clientes entram. 3 de fora sem dizer se aceita mensagem. 1 de fora porque não aceitam mensagem.');
    expect(corpo(f, 0)).toEqual({ filtro: { sem_comprar_dias: 90, tamanho: '42' } });
    fireEvent.change(screen.getByLabelText('Nome da campanha'), { target: { value: 'Jeans 42' } });
    fireEvent.click(botao('Montar a lista'));
    expect(await screen.findByText('1 para chamar.')).toBeTruthy();
    expect(corpo(f, 1)).toEqual({ nome: 'Jeans 42', texto: 'Oi, {nome}!', filtro: { sem_comprar_dias: 90, tamanho: '42' } });
  });

  it('UC-DPESL-01 · desligada não aparece; com impedimento diz o motivo; apagar só com a palavra escrita', async () => {
    const dados = { ligado: true, pode_alterar: true, pode_apagar: true, whatsapp: null, email: null, respondido_em: null, respondido_por: null, apagado_em: null, impedimentos: ['Tem conta em aberto.'], formas: { loja: 'Na loja' } };
    rede({ 'GET /cliente/5/dados-pessoais': { corpo: { ligado: false } } });
    const { container, unmount } = render(<DadosPessoaisDoCliente contactId={5} />);
    await waitFor(() => expect(container.innerHTML).toBe(''));
    unmount();
    rede({ 'GET /cliente/5/dados-pessoais': { corpo: dados } });
    const outra = render(<DadosPessoaisDoCliente contactId={5} />);
    fireEvent.click(await screen.findByRole('button', { name: 'Apagar dados a pedido' }));
    expect(screen.getByText('Tem conta em aberto.')).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Apagar os dados' })).toBeNull();
    outra.unmount();
    const f = rede({ 'GET /cliente/5/dados-pessoais': { corpo: { ...dados, impedimentos: [] } }, 'POST /cliente/5/dados-pessoais/apagar': { corpo: { ...dados, apagado_em: '2026-12-24 10:00:00' } } });
    render(<DadosPessoaisDoCliente contactId={5} />);
    fireEvent.click(await screen.findByRole('button', { name: 'Apagar dados a pedido' }));
    expect(botao('Apagar os dados').disabled).toBe(true);
    fireEvent.change(screen.getByLabelText('Escreva APAGAR para confirmar'), { target: { value: 'apagar' } });
    fireEvent.click(botao('Apagar os dados'));
    expect(await screen.findByText(/Apagados a pedido em 24\/12\/2026/)).toBeTruthy();
    expect(corpo(f, 1)).toEqual({ pedido_por: 'loja', confirmar: 'APAGAR' });
  });

  it('UC-DPESL-03 · quem altera a ficha baixa a cópia; quem só vê, não', async () => {
    const dados = { ligado: true, pode_alterar: true, pode_apagar: false, whatsapp: null, email: null, respondido_em: null, respondido_por: null, apagado_em: null, impedimentos: [], formas: { loja: 'Na loja' } };
    rede({ 'GET /cliente/5/dados-pessoais': { corpo: dados } });
    const { unmount } = render(<DadosPessoaisDoCliente contactId={5} />);
    expect((await screen.findByRole('link', { name: 'Baixar dados a pedido' })).getAttribute('href')).toBe('/cliente/5/dados-pessoais/copia?pedido_por=loja');
    unmount();
    rede({ 'GET /cliente/5/dados-pessoais': { corpo: { ...dados, pode_alterar: false } } });
    render(<DadosPessoaisDoCliente contactId={5} />);
    await screen.findByText('Dados pessoais');
    expect(screen.queryByRole('link', { name: 'Baixar dados a pedido' })).toBeNull();
  });

  it('UC-DPESL-02 · sem CPF, a ficha diz que as conversas da Jana não foram procuradas, antes e depois de apagar', async () => {
    const aviso = 'Conversas com a Jana: não verificadas (sem CPF no cadastro).';
    const dados = { ligado: true, pode_alterar: true, pode_apagar: true, whatsapp: null, email: null, respondido_em: null, respondido_por: null, apagado_em: null, impedimentos: [], avisos: [aviso], formas: { loja: 'Na loja' } };
    rede({ 'GET /cliente/5/dados-pessoais': { corpo: dados } });
    const { unmount } = render(<DadosPessoaisDoCliente contactId={5} />);
    fireEvent.click(await screen.findByRole('button', { name: 'Apagar dados a pedido' }));
    expect(screen.getByText(aviso)).toBeTruthy();
    unmount();
    rede({ 'GET /cliente/5/dados-pessoais': { corpo: { ...dados, apagado_em: '2026-12-24 10:00:00' } } });
    render(<DadosPessoaisDoCliente contactId={5} />);
    expect(await screen.findByText(aviso)).toBeTruthy();
  });
});
