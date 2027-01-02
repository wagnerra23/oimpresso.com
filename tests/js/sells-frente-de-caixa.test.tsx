// @covers-us US-SELL-090
/** Frente de caixa (US-SELL-090), o que é da tela: UC-FRENTE-01 a 08. Servidor: UC-VLOJ-825 a 831. */
import { act, cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const post = vi.fn();
vi.mock('@inertiajs/react', () => ({
  Head: () => null, Link: ({ children }: { children: React.ReactNode }) => <a>{children}</a>, router: { post: (...a: unknown[]) => post(...a), reload: vi.fn(), on: () => () => undefined },
  usePage: () => ({ props: { auth: { user: { id: 7, name: 'Operadora' } }, business: { id: 98 } } }),
}));
const aviso = vi.hoisted(() => Object.assign(vi.fn(), { error: vi.fn(), success: vi.fn(), warning: vi.fn() }));
vi.mock('sonner', () => ({ toast: aviso }));

import FrenteDeCaixa, { type FrenteDeCaixaProps } from '@/Pages/Sells/Pos/FrenteDeCaixa';
import { comPrecosDe, fazerConta, fecharDivisao, itemDe, matrizDe, notasPara, pedidoDaVenda, type Item, type Peca, type Produto } from '@/Pages/Sells/Pos/_components/frente/carrinho';

const peca = (id: number, preco: number, mais: Partial<Peca> = {}): Peca => ({ id, nome: '', tamanho: null, cor: null, sku: `SKU-${id}`, ean: '', preco, cheio: null, saldo: 5, ...mais });
const BONE: Produto = { id: 5, nome: 'Boné', sku: 'BN', foto: null, controla_estoque: true, pecas: [peca(50, 59.9, { saldo: 2 })] };
const CAMISETA: Produto = {
  id: 1, nome: 'Camiseta', sku: 'CM', foto: null, controla_estoque: true,
  pecas: [peca(11, 80, { nome: 'P / Preto', tamanho: 'P', cor: 'Preto' }), peca(12, 80, { nome: 'M / Preto', tamanho: 'M', cor: 'Preto' }), peca(13, 80, { nome: 'P / Azul', tamanho: 'P', cor: 'Azul', saldo: 0 })],
};
const props: FrenteDeCaixaProps = {
  lojas: [{ id: 1, nome: 'Centro' }], lojaInicial: 1, consumidor: { id: 9, name: 'Consumidor' }, formas: { cash: 'Dinheiro', card: 'Cartão', custom_pay_1: 'Pix' }, categorias: [], marcas: [], vendedoras: [],
  tabelaInicial: null, precoDaLoja: null, descontosDaLoja: null, pixNoCaixa: null, vendaSemInternet: false, crediario: null, vendeSemSaldo: false, vendaSalva: null,
  permissoes: { desconto: true, receber: true, trocar: true, despesa: true, caixa: true, movimentar: true, cliente: true, imprimir: true },
};

let respostas: Record<string, unknown>;
let pedidos: { url: string; corpo: unknown }[];
const clientes: Record<string, unknown> = {
  20: { id: 20, nome: 'Marina', telefone: '48999990000', consumidor: false, credito: 0, tabela: 3, aviso: '' },
  21: { id: 21, nome: 'Paula', telefone: '', consumidor: false, credito: 40, tabela: null, aviso: '' },
};
const servir = (url: string): unknown => {
  const u = new URL(url, 'http://x');
  const fixa = Object.entries(respostas).find(([k]) => u.pathname.includes(k));
  if (fixa) return fixa[1];
  if (u.pathname.endsWith('/produtos')) {
    const corte = u.searchParams.get('tabela') === '3' ? 0.9 : 1;
    let l = [BONE, CAMISETA].map((p) => ({ ...p, pecas: p.pecas.map((v) => ({ ...v, preco: Math.round(v.preco * corte * 100) / 100 })) }));
    const c = u.searchParams.get('codigo');
    const v = u.searchParams.getAll('variacoes[]').map(Number);
    if (c) l = l.filter((p) => p.pecas.some((x) => x.sku === c));
    if (v.length) l = l.filter((p) => p.pecas.some((x) => v.includes(x.id)));
    return { produtos: l, tem_mais: false };
  }
  if (u.pathname.includes('/clientes/')) return clientes[u.pathname.split('/').pop()!];
  if (u.pathname === '/contacts/customers') return [{ id: 20, text: 'Marina', mobile: '' }, { id: 21, text: 'Paula', mobile: '' }];
  if (u.pathname.endsWith('/suspensas')) return { vendas: [] };
  if (u.pathname.endsWith('/recentes')) return { vendas: [{ id: 70, numero: '1045', data: '2026-01-02 10:00:00', total: 80, cliente: 'Paula' }] };
  return {};
};

beforeEach(() => {
  respostas = {};
  pedidos = [];
  sessionStorage.clear();
  post.mockReset();
  Object.values(aviso).forEach((f) => typeof f === 'function' && 'mockClear' in f && (f as ReturnType<typeof vi.fn>).mockClear());
  vi.stubGlobal('fetch', vi.fn((url: string, o?: RequestInit) => {
    pedidos.push({ url: String(url), corpo: typeof o?.body === 'string' ? JSON.parse(o.body) : o?.body });
    const r = servir(String(url));
    return r === 'caiu' ? Promise.reject(new TypeError('rede')) : Promise.resolve({ ok: true, status: 200, json: () => Promise.resolve(r) });
  }));
});
afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

const abrir = async (mais: Partial<FrenteDeCaixaProps> = {}) => { render(<FrenteDeCaixa {...props} {...mais} />); await screen.findByRole('button', { name: /^Boné/ }); };
const botao = (nome: string | RegExp) => screen.getByRole('button', { name: nome }) as HTMLButtonElement;
const carrinho = () => within(screen.getByRole('region', { name: 'Carrinho' }));
const tecla = (key: string) => fireEvent.keyDown(window, { key });
const bipar = async (codigo: string) => {
  const c = screen.getByLabelText('Código de barras ou nome do produto');
  fireEvent.change(c, { target: { value: codigo } });
  await act(async () => { fireEvent.keyDown(c, { key: 'Enter' }); await Promise.resolve(); });
};
const enviado = (n = 0) => post.mock.calls[n]![1] as Record<string, unknown>;
const opcoes = (n = 0) => post.mock.calls[n]![2] as Record<string, (x?: unknown) => unknown>;
const SALVA = { component: 'Sells/Pos/FrenteDeCaixa', props: { vendaSalva: { id: 33, numero: '1048', total: 119.8, orcamento: false, link: 'https://x/v' } } };

describe('A conta', () => {
  const item = (preco: number, quantidade: number, desconto = 0): Item => ({ ...itemDe(BONE, peca(1, preco)), quantidade, desconto });

  it('UC-FRENTE-01 · as linhas sempre somam o total, no centavo, e batem com a conta feita por fora', () => {
    // À mão: 2 × 49,90 = 99,80; 159,90 − 15,99 = 143,91; 29,90. Soma 273,61; menos 3,61 = 270,00.
    const c = fazerConta([item(49.9, 2), item(159.9, 1, 10), item(29.9, 1)], 361);
    expect([c.linhas, c.soma, c.desconto, c.total]).toEqual([[9980, 14391, 2990], 27361, 361, 27000]);
    // Segundo caminho: inteiros, sem usar a função, em 400 carrinhos sorteados com semente fixa.
    let s = 7;
    const sorteio = (n: number) => { s = (s * 1103515245 + 12345) % 2147483648; return s % n; };
    for (let k = 0; k < 400; k++) {
      const itens = Array.from({ length: 1 + sorteio(6) }, () => ({ cent: 1 + sorteio(40000), q: 1 + sorteio(9), d: sorteio(101) }));
      const porFora = itens.reduce((t, i) => t + i.q * (i.cent - Math.min(i.cent, Math.round((i.cent * i.d) / 100))), 0);
      const conta = fazerConta(itens.map((i) => item(i.cent / 100, i.q, i.d)), 0);
      expect(conta.total).toBe(porFora);
      expect(conta.linhas.reduce((a, b) => a + b, 0)).toBe(conta.total);
    }
    // O desconto nunca deixa a venda negativa.
    expect(fazerConta([item(10, 1)], 5000).total).toBe(0);
  });

  it('UC-FRENTE-02 · o troco sai só do dinheiro; a divisão que não fecha não passa; as notas sugeridas cobrem o total', () => {
    expect(fecharDivisao([{ metodo: 'cash', centavos: 10000 }, { metodo: 'card', centavos: 5000 }], 12000)).toEqual({ pagamentos: [{ metodo: 'cash', centavos: 7000 }, { metodo: 'card', centavos: 5000 }], troco: 3000 });
    expect(fecharDivisao([{ metodo: 'card', centavos: 13000 }], 12000)).toBeNull();
    expect(fecharDivisao([{ metodo: 'cash', centavos: 11999 }], 12000)).toBeNull();
    expect(notasPara(27361)).toEqual([28000, 30000, 40000]);
  });

  it('a grade cruza cor e tamanho; peça que a loja não tem sai do carrinho com aviso', () => {
    const m = matrizDe(CAMISETA.pecas)!;
    expect([m.tamanhos, m.cores, m.peca('Azul', 'P')?.id, m.peca('Azul', 'M')]).toEqual([['P', 'M'], ['Preto', 'Azul'], 13, undefined]);
    expect(matrizDe(BONE.pecas)).toBeNull();
    const i = { ...itemDe(CAMISETA, CAMISETA.pecas[0]!), desconto: 10, quantidade: 3 };
    expect(comPrecosDe([i, itemDe(BONE, BONE.pecas[0]!)], [{ ...CAMISETA, pecas: [peca(11, 72)] }])).toMatchObject({ itens: [{ preco: 72, desconto: 10, quantidade: 3 }], saiu: ['Boné'] });
  });

  it('orçamento vai sem pagamento, e o crédito entra antes das outras formas', () => {
    const base = { loja: 1, cliente: { id: 21, nome: 'Paula', telefone: '', consumidor: false, credito: 40, tabela: null, aviso: '' }, tabela: null, itens: [item(100, 1)], descontoDaVenda: 0, vendedora: null, cpf: '', total: 10000, credito: 4000, pagamentos: [{ metodo: 'cash', centavos: 6000 }], agora: '', campanhas: {} };
    expect((pedidoDaVenda({ ...base, orcamento: false }).payment as { method: string; amount: number }[]).map((p) => [p.method, Number(p.amount)])).toEqual([['advance', 40], ['cash', 60]]);
    expect(pedidoDaVenda({ ...base, orcamento: true })).toMatchObject({ status: 'quotation', payment: [] });
  });
});

describe('Vender', () => {
  it('UC-FRENTE-03 · bipar põe a peça, bipar de novo soma, e o estoque segura a terceira', async () => {
    await abrir();
    await bipar('SKU-50');
    await bipar('SKU-50');
    expect((carrinho().getByLabelText('Quantidade de Boné') as HTMLInputElement).value).toBe('2');
    expect(carrinho().getAllByText(/119,80/).length).toBeGreaterThan(0);
    await bipar('SKU-50');
    expect(aviso.error).toHaveBeenCalledWith('Boné: não há mais no estoque desta loja.');
    expect((carrinho().getByLabelText('Quantidade de Boné') as HTMLInputElement).value).toBe('2');
    await bipar('NADA');
    expect(aviso.error).toHaveBeenLastCalledWith('Nada com o código NADA.');
  });

  it('UC-FRENTE-04 · o produto com grade abre cor e tamanho num toque só, com o que já está no carrinho descontado do saldo', async () => {
    await abrir();
    fireEvent.click(botao(/^Camiseta/));
    expect(botao(/^P \/ Azul, sem/).disabled).toBe(true);
    fireEvent.click(botao(/^M \/ Preto, 5 un/));
    expect(screen.queryByRole('dialog')).toBeNull();
    expect(carrinho().getByText(/M \/ Preto/)).toBeTruthy();
    fireEvent.click(botao(/^1 no carrinho ?Camiseta/));
    expect(botao(/^M \/ Preto, 4 un/)).toBeTruthy();
  });

  it('UC-FRENTE-05 · dinheiro: mostra o troco, manda só o valor da venda, clique duplo grava uma vez e a próxima peça começa outra venda', async () => {
    await abrir();
    await bipar('SKU-50');
    await bipar('SKU-50');
    tecla('F6');
    const campo = screen.getByLabelText('Cliente entregou');
    fireEvent.change(campo, { target: { value: '100' } });
    expect(botao('Concluir venda').disabled).toBe(true);
    fireEvent.change(campo, { target: { value: '150' } });
    fireEvent.click(botao('Concluir venda'));
    fireEvent.submit(campo.closest('form')!);
    await waitFor(() => expect(post).toHaveBeenCalledTimes(1));
    expect(post.mock.calls[0]![0]).toBe('/pos');
    expect(enviado()).toMatchObject({ origem_tela: 'frente_de_caixa', location_id: 1, contact_id: 9, final_total: 119.8, status: 'final', data_automatica: 1, payment: [{ method: 'cash', amount: 119.8 }], products: [{ variation_id: 50, quantity: 2, unit_price: 59.9, line_discount_amount: 0 }] });

    // A rede cai sem resposta: o carrinho fica, e repetir leva a mesma chave.
    act(() => { opcoes().onNetworkError!(); });
    fireEvent.click(botao('Concluir venda'));
    await waitFor(() => expect(post).toHaveBeenCalledTimes(2));
    expect(enviado(1).envio_uuid).toBe(enviado(0).envio_uuid);

    act(() => { opcoes(1).onSuccess!(SALVA); });
    expect(screen.getByRole('heading', { name: 'Venda 1048 concluída' })).toBeTruthy();
    expect(screen.getByTestId('troco').textContent).toMatch(/30,20/);
    expect(sessionStorage.length).toBe(0);
    tecla('S');
    expect(screen.queryByRole('heading', { name: 'Venda 1048 concluída' })).toBeNull();
  });

  it('UC-FRENTE-06 · venda recusada volta ao carrinho com o motivo na peça, e o carrinho sobrevive a recarregar a página', async () => {
    await abrir();
    await bipar('SKU-50');
    tecla('F7');
    fireEvent.click(botao('Cartão aprovado'));
    await waitFor(() => expect(post).toHaveBeenCalled());
    act(() => { opcoes().onError!({ venda: 'Sem estoque para Boné.', 'item.50': 'Sem estoque' }); });
    expect(carrinho().getByText('Sem estoque')).toBeTruthy();
    cleanup();
    await abrir();
    await waitFor(() => expect(carrinho().getByLabelText('Quantidade de Boné')).toBeTruthy());
    expect(pedidos.some((p) => p.url.includes('variacoes'))).toBe(true);
    // A venda que já foi gravada não volta como rascunho.
    cleanup();
    await abrir({ vendaSalva: SALVA.props.vendaSalva }).catch(() => undefined);
    expect(screen.getByRole('heading', { name: 'Venda 1048 concluída' })).toBeTruthy();
    expect(sessionStorage.length).toBe(0);
  });

  it('UC-FRENTE-07 · escolher o cliente troca os preços do carrinho pelos dele; sem rede, nada muda; o crédito dele abate o total', async () => {
    await abrir();
    await bipar('SKU-50');
    tecla('F4');
    fireEvent.click(await screen.findByRole('button', { name: /^Marina/ }));
    await waitFor(() => expect(carrinho().getAllByText(/53,91/).length).toBeGreaterThan(0));
    respostas = { '/clientes/21': 'caiu' };
    tecla('F4');
    fireEvent.click(await screen.findByRole('button', { name: /^Paula/ }));
    await waitFor(() => expect(aviso.error).toHaveBeenCalledWith(expect.stringContaining('Nada mudou na venda')));
    expect(carrinho().getByText('Marina')).toBeTruthy();
    respostas = {};
    tecla('F4');
    fireEvent.click(await screen.findByRole('button', { name: /^Paula/ }));
    // 59,90 − 40,00 de crédito = 19,90 a receber.
    await waitFor(() => expect(carrinho().getAllByText(/19,90/).length).toBeGreaterThan(0));
    tecla('F6');
    fireEvent.click(botao('Concluir venda'));
    await waitFor(() => expect(post).toHaveBeenCalled());
    const formas = enviado().payment as { method: string; amount: unknown }[];
    expect(formas.map((f) => [f.method, Number(f.amount)])).toEqual([['advance', 40], ['cash', 19.9]]);
    expect(enviado().final_total).toBe(59.9);
  });

  it('UC-FRENTE-08 · a troca grava a devolução como vale e leva o crédito para a venda nova; sem resposta, não deixa repetir às cegas', async () => {
    await abrir();
    const venda = { id: 70, numero: '1045', cliente: 'Paula', contact_id: 21, paga: true, aceita_vale: true, desconto: { tipo: 'fixed', valor: 0 }, motivos: [{ codigo: 'desistencia', rotulo: 'Desistiu' }], linhas: [{ sell_line_id: 4, produto: 'Camiseta', permite_decimal: false, preco_unitario: 80, saldo: 1 }] };
    respostas = { '/pecas': venda, '/previa': { ocorrencia_total: 80 }, '/concluir': 'caiu' };
    fireEvent.click(botao('Troca'));
    fireEvent.click(await screen.findByRole('button', { name: /venda 1045/ }));
    const confirmar = await screen.findByRole('button', { name: 'Confirmar a troca' });
    await waitFor(() => expect((confirmar as HTMLButtonElement).disabled).toBe(false));
    const gravou = () => pedidos.filter((p) => p.url.includes('/concluir'));
    await act(async () => { fireEvent.click(confirmar); await Promise.resolve(); });
    expect(await screen.findByText(/Confira em Vendas recentes/)).toBeTruthy();
    fireEvent.click(botao('Confirmar a troca'));
    expect(gravou()).toHaveLength(1);
    expect(gravou()[0]!.corpo).toMatchObject({ itens: [{ sell_line_id: 4, quantidade: 1, resolucao: 'devolver', motivo: 'desistencia' }], financeiro: { opcao: 'vale' } });

    fireEvent.click(botao('Voltar'));
    respostas['/concluir'] = { ocorrencia: { id: 1 } };
    fireEvent.click(botao('Troca'));
    fireEvent.click(await screen.findByRole('button', { name: /venda 1045/ }));
    await waitFor(() => expect(botao('Confirmar a troca').disabled).toBe(false));
    await act(async () => { fireEvent.click(botao('Confirmar a troca')); await Promise.resolve(); });
    // Lido 40,00, devolvido 80,00: vale o maior, porque quem não vê saldo de cliente lê zero.
    await waitFor(() => expect(carrinho().getByText('Paula')).toBeTruthy());
    expect(carrinho().getByText(/80,00/)).toBeTruthy();
  });

  it('quem não recebe não vê forma de pagamento, e a prazo pede o cliente antes', async () => {
    await abrir();
    await bipar('SKU-50');
    tecla('F9');
    expect(await screen.findByText('Escolha quem vai ficar devendo.')).toBeTruthy();
    expect(screen.queryByRole('button', { name: /^Consumidor Venda/ })).toBeNull();
    cleanup();
    sessionStorage.clear();
    await abrir({ permissoes: { ...props.permissoes, receber: false } });
    await bipar('SKU-50');
    tecla('F6');
    expect(screen.queryByLabelText('Cliente entregou')).toBeNull();
  });
});
