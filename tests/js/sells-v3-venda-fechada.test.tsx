/**
 * Venda V3 — editar a venda já fechada com as medidas, e o fechamento que cabe na tela.
 *
 * @covers-us UC-V466
 * @covers-us UC-V467
 * @covers-us UC-V468
 *
 * Conta à mão: 5,19 m² × 50,00 = 259,50; com 3,46 m² = 173,00. O que o servidor grava e recusa está em
 * GraficaVendaComMedidaTest.php e SellsEditV3ConverterAprovaContratoTest.php.
 */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { act, cleanup, fireEvent, render, screen, within } from '@testing-library/react';

const { put, post } = vi.hoisted(() => ({ put: vi.fn(), post: vi.fn() }));
vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Deferred: ({ children }: { children: React.ReactNode }) => children,
  router: { post, get: vi.fn(), put },
  usePage: () => ({ url: '/sells/31/edit-v3', props: {} }),
  Link: ({ children }: { children: React.ReactNode }) => children,
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));

import SellsCreateV3 from '@/Pages/Sells/CreateV3';

const cliente = {
  cod: '0001', nome: 'Cliente de teste', padrao: false, doc: '—', ie: '—', contrib: 'nao' as const, regime: '—', fone: '—', email: '—', emailNfe: '—',
  contato: '—', endereco: '—', cidade: 'Cidade de teste', uf: 'SC', grupo: '—', prazo: 'À vista', tabela: null,
};
const lona = {
  k: 51, sku: 'LONA', nome: 'Lona 440 g', un: 'm²', medidas: '3 peças de 0,73 × 2,37 m', qtd: '5,19', preco: '50,00', desc: '0', descTipo: 'percentual' as const, acr: '0',
  estoque: null, sellLineId: 51, dimensoes: { pecas: 3, altura: 0.73, largura: 2.37, area: 5.19 },
  ids: { productId: 7, variationId: 8, enableStock: true, tipoProduto: 'single', precoVenda: 60, termo: 'LONA' },
  gravado: { unitarioComImposto: 50, garantiaId: null, atendenteId: null, quantidadeSecundaria: 0 },
};
const cena = {
  cliente, clientes: [cliente], itens: [lona], catalogo: [], tabelas: [], fsm: [], papeisDoUsuario: [], executantes: [],
  permissoes: { editarPrecoItem: true }, transportadoras: [],
};
const gravacao = {
  locationId: 1, contactId: 1, clienteNome: 'Cliente de teste',
  permissoes: { editarPreco: true, editarDesconto: true, descontoMaximo: null, criarCliente: false, registrarPagamento: true },
  prazo: { numero: 30, tipo: 'days' },
  config: {
    dataEditavel: false, descontoDaVenda: true, descontoPadrao: 0, impostoDoPedido: true, precoMinimo: true, venderSemEstoque: true,
    comissionado: { tipo: null, obrigatorio: false }, prazoObrigatorio: false, rascunho: true, aPrazo: true, recorrente: true, arredondamento: 0, somaNaLinha: false,
  },
  comissionados: [], tabelas: [{ id: 0, nome: 'Preço padrão' }], tabelaPadraoId: null,
};
const livre = { trava: { itensValores: false, tudo: false, motivo: null as string | null }, recebido: 0, carne: null, versao: 'v1' };
const parcelas = [2, 3, 4].map((m, i) => ({ numero: i + 1, valor: 86.5, vencimento: `2027-0${m}-10`, recebida: false }));

function abrir(fechada: Record<string, unknown> = {}) {
  put.mockClear();
  render(
    <SellsCreateV3
      businessId={98}
      cena={cena}
      gravacao={gravacao}
      edicao={{
        saleId: 31, numero: '0042', status: 'final', podeConverter: false,
        valores: { total: 259.5, arredondamento: 0, imposto: null, embalagem: null, despesas: [], pontos: 0, icmsSt: 0 },
        inicio: { descTipo: 'percentual', descVal: '0,00', frete: '0,00', notaVenda: '', notaInterna: '', comissionadoId: null },
        base: { status: 'final', invoice_no: '0042', contact_id: 1, discount_type: 'percentage', discount_amount: '0,0000', shipping_charges: '0,0000', custom_field_1: 'fica' },
        fechada: { ...livre, ...fechada } as never,
      }}
    />,
  );
}
const salvar = () => fireEvent.click(screen.getByRole('button', { name: 'Salvar alterações' }));
const pedido = () => put.mock.calls[0]![1] as Record<string, unknown> & { products: Record<string, unknown>[] };
const mudarQuantidade = (v: string) => {
  const campo = screen.getByLabelText('Quant. — Lona 440 g');
  fireEvent.change(campo, { target: { value: v } });
  fireEvent.blur(campo);
};
afterEach(cleanup);

describe('UC-V467 · a venda fechada na V3', () => {
  it('salva como venda, com o número dela, sem pagamento nem data novos, e com as medidas', () => {
    abrir();
    expect(screen.getByText('Venda 0042')).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Transformar em venda' })).toBeNull();
    expect(screen.queryByRole('button', { name: /orçamento/i })).toBeNull();
    mudarQuantidade('3,46');
    salvar();

    const p = pedido();
    expect(put.mock.calls[0]![0]).toBe('/pos/31');
    expect(p).toMatchObject({ status: 'final', invoice_no: '0042', final_total: 173, is_credit_sale: 1, _versao: 'v1', custom_field_1: 'fica' });
    expect(p).not.toHaveProperty('payment');
    expect(p).not.toHaveProperty('transaction_date');
    expect(p.products[0]).toMatchObject({ transaction_sell_lines_id: 51, quantity: '3,4600' });
    expect((p.producao_linhas as Record<string, unknown>[])[0]).toMatchObject({ pecas: 3, altura: 0.73, largura: 2.37 });
  });

  it('o preço que a venda já tinha não esbarra no piso de hoje; um preço novo, sim', () => {
    abrir(); // vendida a 50,00, cadastro de hoje a 60,00
    salvar();
    expect(put).toHaveBeenCalledTimes(1);
    put.mockClear();
    const preco = screen.getByLabelText('R$ valor — Lona 440 g');
    fireEvent.change(preco, { target: { value: '49,00' } });
    salvar();
    expect(put).not.toHaveBeenCalled();
    expect(screen.getByRole('alert').textContent).toContain('abaixo do preço mínimo');
  });

  it('com recebimento, mostra o que entrou e o que falta, trava itens e valores e deixa a observação', () => {
    abrir({ recebido: 100, trava: { itensValores: true, tudo: false, motivo: 'Venda com pagamento: valores não podem ser alterados; estorne o pagamento antes.' } });
    expect(screen.getByText('Itens e valores travados')).toBeTruthy();
    expect(screen.getByText('Já recebido').parentElement!.textContent).toContain('100,00');
    expect(document.body.textContent!.replace(/\s/g, '')).toContain('R$159,50');
    expect((screen.getByLabelText('Quant. — Lona 440 g') as HTMLInputElement).readOnly).toBe(true);
    expect(screen.queryByLabelText('Buscar produto')).toBeNull();
    expect(screen.queryByTitle('Remover item')).toBeNull();
    expect((screen.getByLabelText('Desconto do pedido em percentual') as HTMLInputElement).readOnly).toBe(true);

    fireEvent.click(screen.getByRole('button', { name: /Observações e produção/ }));
    fireEvent.change(screen.getByLabelText('Nota da venda (sai no documento)'), { target: { value: 'Entregar cedo' } });
    salvar();
    expect(pedido()).toMatchObject({ final_total: 259.5, sale_note: 'Entregar cedo' });
  });

  it('em parcelas, o total novo pede para refazê-las e manda a quantidade e o primeiro vencimento', () => {
    abrir({ carne: { parcelas, maxParcelas: 48 } });
    expect(screen.queryByLabelText('Quantidade de parcelas')).toBeNull(); // nada mudou
    mudarQuantidade('3,46');
    fireEvent.change(screen.getByLabelText('Quantidade de parcelas'), { target: { value: '2' } });
    salvar();
    expect(pedido().refazer_parcelas).toEqual({ quantidade: 2, primeiro: '2027-02-10' });
  });

  it('a recusa do servidor aparece na tela e o que foi digitado continua lá', () => {
    abrir();
    mudarQuantidade('3,46');
    salvar();
    const opcoes = put.mock.calls[0]![2] as { preserveState: (p: unknown) => boolean; onSuccess: (p: unknown) => void };
    const pagina = (props: unknown) => ({ props });
    const recusa = pagina({ flash: { error: 'Não dá para mudar "Lona 440 g": a OS 23 já começou.' }, errors: {} });
    expect(opcoes.preserveState(recusa)).toBe(true);
    expect(opcoes.preserveState(pagina({ flash: { error: null }, errors: {} }))).toBe(false);
    act(() => opcoes.onSuccess(recusa));
    expect(screen.getByRole('alert').textContent).toContain('a OS 23 já começou');
    expect((screen.getByLabelText('Quant. — Lona 440 g') as HTMLInputElement).value).toBe('3,46');
  });

  it('com nota autorizada, mudar o que não é texto avisa em vez de salvar calado', () => {
    abrir({ trava: { itensValores: true, tudo: true, motivo: 'Venda com nota autorizada: cancele a nota para alterar itens e valores.' } });
    expect((screen.getByRole('button', { name: /Consultar cadastro/ }) as HTMLButtonElement).disabled).toBe(true);
    fireEvent.click(screen.getByRole('button', { name: /Observações e produção/ }));
    fireEvent.change(screen.getByLabelText('Nota interna do balcão'), { target: { value: 'ligar antes' } });
    salvar();
    expect(put).toHaveBeenCalledTimes(1);

    put.mockClear();
    fireEvent.click(screen.getByTitle(/Detalhes do item/));
    fireEvent.click(screen.getByRole('tab', { name: /Observação/ }));
    const obs = within(screen.getByRole('dialog')).getAllByRole('textbox')[0]!;
    fireEvent.change(obs, { target: { value: 'outra' } });
    fireEvent.keyDown(screen.getByRole('dialog'), { key: 'Escape' });
    salvar();
    expect(put).not.toHaveBeenCalled();
    expect(screen.getByRole('alert').textContent).toContain('nota autorizada');
  });
});

describe('UC-V468 · desconto, pagamento e finalizar juntos, no alto da coluna', () => {
  it('a ordem é fechamento, pagamento e finalizar; tabela, comissão e situação vêm depois, e linha zerada não ocupa espaço', () => {
    cleanup();
    render(<SellsCreateV3 businessId={98} cena={{ ...cena, itens: [{ ...lona, sellLineId: undefined, gravado: undefined }] as never }} gravacao={gravacao} />);
    const coluna = document.querySelector('aside')!.textContent!;
    const pos = ['Fechamento', 'Desconto', 'Pagamento', 'Finalizar venda', 'Tabela de preço', 'Comissão da venda', 'Situação'].map((t) => coluna.indexOf(t));
    expect(pos.every((n) => n >= 0)).toBe(true);
    expect(pos).toEqual([...pos].sort((a, b) => a - b));
    expect(screen.queryByLabelText('Acréscimo')).toBeNull(); // só abre pelo botão do título (UC-V477)
    expect(coluna).not.toContain('Imposto');
    fireEvent.change(screen.getByLabelText('Desconto do pedido em percentual'), { target: { value: '10' } });
    expect(document.querySelector('aside')!.textContent).toContain('− 25,95'); // 10% de 259,50
    fireEvent.click(screen.getByRole('button', { name: 'Desconto do pedido em percentual — trocar' }));
    expect(document.querySelector('aside')!.textContent).toContain('− 10,00');
  });
});

describe('UC-V466 · a faixa da venda gravada diz se a produção começou', () => {
  it.each([['aprovada', 'Os itens foram para a produção.'], ['aguarda', 'Falta aprovar a venda para a produção começar.'], [null, null]])('%s', (producao, texto) => {
    render(
      <SellsCreateV3 businessId={98} cena={{ ...cena, itens: [] }} gravacao={gravacao}
        vendaSalva={{ id: 9, numero: '0043', total: 80, ordemDeEntrega: null, producao } as never} />,
    );
    const faixa = screen.getAllByRole('status')[0]!.textContent!;
    expect(faixa).toContain('0043');
    if (texto) expect(faixa).toContain(texto);
    else expect(faixa).not.toContain('produção');
  });
});

describe('UC-V469 · material por m² sem estoque é produto, não serviço', () => {
  it('na busca, o material aparece "sem controle de estoque" e o serviço segue "serviço"', async () => {
    const achado = (id: number, nome: string) => ({ product_id: id, variation_id: id, name: nome, variation: null, type: 'single', enable_stock: 0, qty_available: null, selling_price: 50, sub_sku: `S${id}`, unit: 'm²' });
    vi.stubGlobal('fetch', vi.fn(async (url: string) => ({ ok: true, status: 200, json: async () => (String(url).startsWith('/products/list') ? [achado(11, 'Lona impressa'), achado(12, 'Instalação')] : {}) })));
    const porMedida = { materiais: { 11: { preco: 50 } }, acabamentos: [] };
    render(<SellsCreateV3 businessId={98} cena={{ ...cena, itens: [] }} gravacao={{ ...gravacao, porMedida } as never} />);
    fireEvent.change(screen.getByLabelText('Buscar produto'), { target: { value: 'lona' } });
    const opcoes = await screen.findAllByRole('option', undefined, { timeout: 3000 });
    expect(opcoes[0]!.textContent).toContain('sem controle de estoque');
    expect(opcoes[1]!.textContent).toContain('serviço');
    vi.unstubAllGlobals();
  });
});
