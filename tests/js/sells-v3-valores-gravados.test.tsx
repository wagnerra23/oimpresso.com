/**
 * Venda V3 — o orçamento da tela antiga reaberto não perde o que a V3 não mostra.
 *
 * @covers-us UC-V451
 * @covers-us UC-VALC-05
 *
 * Achado do teste "salvar sem mexer" (28/12/2026): o orçamento de 77,51 (3 × 20,00 + embalagem 5,00 + despesa 12,50 +
 * arredondamento 0,01) era salvo por 60,00. A conta de cada caso foi feita à mão pela fórmula do
 * `pos.js::calculate_billing_details`. O outro lado, o que o banco grava, está em SellsEditV3ValoresGravadosTest.php.
 */
import { describe, expect, it, vi } from 'vitest';
import { act, cleanup, fireEvent, render, screen } from '@testing-library/react';

const put = vi.hoisted(() => vi.fn());
vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Deferred: ({ children }: { children: React.ReactNode }) => children,
  router: { post: vi.fn(), get: vi.fn(), put },
  usePage: () => ({ url: '/sells/1/edit-v3', props: {} }),
  Link: ({ children }: { children: React.ReactNode }) => children,
}));
vi.mock('@/Layouts/AppShellV2', () => ({
  default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}));

import SellsCreateV3 from '@/Pages/Sells/CreateV3';
import type { ValoresGravados } from '@/Pages/Sells/_components/v3/valores-gravados-dominio';

const cliente = {
  cod: '0001', nome: 'Consumidor final', padrao: true, doc: '—', ie: '—',
  contrib: 'nao' as const, regime: '—', fone: '—', email: '—', emailNfe: '—',
  contato: 'Consumidor final', endereco: '—', cidade: 'Cidade de teste', uf: 'SC',
  grupo: '—', prazo: 'À vista', tabela: null,
};
const linha = {
  k: 51, sku: 'SKU-1', nome: 'Produto de teste', un: 'un', medidas: null,
  qtd: '3', preco: '20,00', desc: '0', descTipo: 'fixo' as const, acr: '0', estoque: null, sellLineId: 51,
  ids: { productId: 7, variationId: 8, enableStock: true, tipoProduto: 'single', precoVenda: 20, termo: 'SKU-1' },
  gravado: { unitarioComImposto: 20, garantiaId: 4, atendenteId: 9, quantidadeSecundaria: 1.5 },
};
const cena = {
  cliente, clientes: [cliente], itens: [linha], catalogo: [], tabelas: [], fsm: [], papeisDoUsuario: [], executantes: [],
  permissoes: { editarPrecoItem: true }, transportadoras: [],
};
const config = {
  dataEditavel: false, descontoDaVenda: true, descontoPadrao: 0, impostoDoPedido: true, precoMinimo: false,
  venderSemEstoque: true, comissionado: { tipo: null, obrigatorio: false }, prazoObrigatorio: false,
  rascunho: true, aPrazo: true, recorrente: true, arredondamento: 0, somaNaLinha: false,
};
const gravacao = {
  locationId: 1, contactId: 1, clienteNome: 'Consumidor final',
  permissoes: { editarPreco: true, editarDesconto: true, descontoMaximo: null, criarCliente: false, registrarPagamento: true },
  prazo: { numero: null, tipo: null }, config, comissionados: [], tabelas: [{ id: 0, nome: 'Preço padrão' }], tabelaPadraoId: null,
};
const daTelaAntiga: ValoresGravados = {
  total: 77.51, arredondamento: 0.01, imposto: null, embalagem: { tipo: 'fixed', valor: 5 },
  despesas: [{ nome: 'Montagem', valor: 12.5 }], pontos: 0, icmsSt: 0,
};
/* 3 × 20 = 60; desconto 10% = 6; pontos 2; imposto 10% de 52 = 5,20; frete 7,25; embalagem 5% de 60 = 3; despesa 12,50.
   60 − 6 − 2 + 5,20 + 7,25 + 3 + 12,50 = 79,95, arredondado para 80,00. */
const comTudo: ValoresGravados = {
  total: 80, arredondamento: 0.05, imposto: { nome: 'Taxa', taxa: 10 }, embalagem: { tipo: 'percent', valor: 5 },
  despesas: [{ nome: 'Montagem', valor: 12.5 }], pontos: 2, icmsSt: 0,
};
const semNada = { descTipo: 'fixo' as const, descVal: '0,00', frete: '0,00', notaVenda: '', notaInterna: '', comissionadoId: null };
const descontoEFrete = { ...semNada, descTipo: 'percentual' as const, descVal: '10,00', frete: '7,25' };

function abrir(valores: ValoresGravados | undefined, inicio: typeof semNada | typeof descontoEFrete = semNada, mais: { config?: Partial<typeof config>; linha?: Partial<typeof linha>; teto?: number; icmsStNaVenda?: boolean } = {}) {
  put.mockClear();
  render(
    <SellsCreateV3
      businessId={98}
      cena={{ ...cena, itens: [{ ...linha, ...mais.linha }] }}
      gravacao={{ ...gravacao, ...(mais.icmsStNaVenda === undefined ? {} : { icmsStNaVenda: mais.icmsStNaVenda }), permissoes: { ...gravacao.permissoes, descontoMaximo: mais.teto ?? null }, config: { ...config, ...mais.config } }}
      edicao={{
        saleId: 31, numero: 'ORC-1', status: 'quotation', podeConverter: true, valores, inicio,
        base: {
          status: 'quotation', invoice_no: 'ORC-1', packing_charge: '5,0000', additional_expense_value_1: '12,5000', round_off_amount: '0.0100',
          discount_type: inicio.descTipo === 'fixo' ? 'fixed' : 'percentage', discount_amount: inicio.descTipo === 'fixo' ? '0,0000' : '10,0000',
          shipping_charges: inicio.frete === '0,00' ? '0,0000' : '7,2500',
        },
      }}
    />,
  );
}
function salvar(botao: RegExp = /Salvar (como )?orçamento/) {
  fireEvent.click(screen.getAllByRole('button', { name: botao })[0]);
  expect(put).toHaveBeenCalledTimes(1);
  return put.mock.calls[0][1] as Record<string, unknown> & { products: Record<string, unknown>[] };
}
const texto = () => document.body.textContent ?? '';
const quantidade = (v: string) => {
  const campo = screen.getAllByDisplayValue('3')[0];
  fireEvent.change(campo, { target: { value: v } });
  fireEvent.blur(campo);
};

describe('UC-V451 · orçamento da tela antiga reaberto na venda nova', () => {
  it('salvar sem mexer mantém o total de 77,51, a embalagem, a despesa e o arredondamento', () => {
    abrir(daTelaAntiga);
    const p = salvar();
    expect(p).toMatchObject({ final_total: 77.51, round_off_amount: 0.01, packing_charge: '5,0000', additional_expense_value_1: '12,5000' });
  });

  it('o fechamento mostra cada valor que entra no total', () => {
    abrir(daTelaAntiga);
    expect(texto()).toMatch(/R\$\s*77,51/);
    for (const l of [/Embalagem\s*\+ 5,00/, /Montagem\s*\+ 12,50/, /Arredondamento\s*\+ 0,01/]) expect(texto()).toMatch(l);
    expect(texto()).not.toContain('Outros valores já gravados');
  });

  it('imposto do pedido, desconto em %, pontos, frete e embalagem em % ficam: 80,00', () => {
    abrir(comTudo, descontoEFrete);
    expect(texto()).toMatch(/Imposto\s*5,20/);
    expect(texto()).toMatch(/Pontos resgatados\s*− 2,00/);
    expect(salvar()).toMatchObject({ final_total: 80, round_off_amount: 0.05, discount_type: 'percentage', discount_amount: '10,0000', shipping_charges: '7,2500' });
  });

  it('mudar a quantidade refaz a conta com tudo dentro', () => {
    abrir(comTudo, descontoEFrete);
    quantidade('5');
    // 100 − 10 − 2 + 8,80 + 7,25 + 5 + 12,50 = 121,55, sem arredondamento na empresa.
    expect(salvar()).toMatchObject({ final_total: 121.55, round_off_amount: 0 });
  });

  it('o arredondamento da empresa vale quando o total muda', () => {
    abrir(comTudo, descontoEFrete, { config: { arredondamento: 0.5 } });
    quantidade('5');
    expect(salvar()).toMatchObject({ final_total: 121.5, round_off_amount: -0.05 });
  });

  it('transformar em venda leva o total inteiro', () => {
    abrir(daTelaAntiga);
    expect(salvar(/Transformar em venda/)).toMatchObject({ status: 'final', final_total: 77.51, packing_charge: '5,0000' });
  });

  it('garantia, atendente, segunda unidade e unitário com imposto do item voltam como estavam', () => {
    abrir(daTelaAntiga, semNada, { linha: { desc: '2,00', gravado: { ...linha.gravado, unitarioComImposto: 18 } } });
    expect(salvar().products[0]).toMatchObject({
      warranty_id: 4, res_service_staff_id: 9, secondary_unit_quantity: '1,5000', unit_price: '20,0000', unit_price_inc_tax: '18,0000',
    });
  });

  it('desconto da venda desligado na empresa não apaga o desconto já gravado', () => {
    abrir(comTudo, descontoEFrete, { config: { descontoDaVenda: false } });
    expect(salvar()).toMatchObject({ final_total: 80, discount_type: 'percentage', discount_amount: '10,0000' });
  });

  it('orçamento que já tinha perdido o valor não muda sozinho, e a tela mostra a diferença', () => {
    abrir({ ...daTelaAntiga, total: 60, arredondamento: 0 });
    expect(texto()).toMatch(/Outros valores já gravados\s*− 17,50/);
    expect(salvar()).toMatchObject({ final_total: 60, round_off_amount: 0 });
  });

  // 4 × 20 = 80, mais 132 de ICMS ST = 212. O #13547 calcula o ST na tela quando a empresa tem alíquota interna (`icmsStNaVenda`):
  // aí o gravado não soma de novo (344). Sem alíquota interna, fica o gravado.
  it.each([['com alíquota interna cadastrada', true], ['sem alíquota interna', false]])('ICMS ST já gravado entra uma vez só, empresa %s: 212,00', async (_, icmsStNaVenda) => {
    vi.useFakeTimers();
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: true, json: () => Promise.resolve({ icms_st: '132.00' }) }));
    try {
      abrir({ total: 212, arredondamento: 0, imposto: null, embalagem: null, despesas: [], pontos: 0, icmsSt: 132 }, semNada, { linha: { qtd: '4' }, icmsStNaVenda });
      await act(async () => { await vi.advanceTimersByTimeAsync(1000); });
      expect(texto()).toMatch(/R\$\s*212,00/);
      expect(texto().match(/ICMS.ST\s*\+/g)).toHaveLength(1);
      expect(salvar()).toMatchObject({ final_total: 212, round_off_amount: 0 });
    } finally {
      vi.unstubAllGlobals();
      vi.useRealTimers();
    }
  });

  it('controle: orçamento sem esses valores segue com o total dos itens', () => {
    abrir({ total: 60, arredondamento: 0, imposto: null, embalagem: null, despesas: [], pontos: 0, icmsSt: 0 });
    expect(texto()).not.toContain('Embalagem');
    expect(salvar()).toMatchObject({ final_total: 60, round_off_amount: 0 });
  });
});

describe('UC-VALC-05 · desconto já dado, acima do limite de quem reabre', () => {
  it('sem mexer, salva', () => {
    abrir(comTudo, descontoEFrete, { teto: 5 });
    expect(salvar()).toMatchObject({ final_total: 80, discount_amount: '10,0000' });
  });

  it('com mais peças, avisa o limite e não salva', () => {
    abrir(comTudo, descontoEFrete, { teto: 5 });
    quantidade('300');
    fireEvent.click(screen.getAllByRole('button', { name: /Salvar (como )?orçamento/ })[0]);
    expect(put).not.toHaveBeenCalled();
    expect(texto()).toContain('Desconto acima do seu teto de 5%');
  });

  it('em reais, com menos peças, avisa o limite; com mais, salva', () => {
    const emReais = { total: 57, arredondamento: 0, imposto: null, embalagem: null, despesas: [], pontos: 0, icmsSt: 0 };
    abrir(emReais, { ...semNada, descVal: '3,00' }, { teto: 5 }); // 60,00 − 3,00 = 5%
    quantidade('1');
    fireEvent.click(screen.getAllByRole('button', { name: /Salvar (como )?orçamento/ })[0]);
    expect(put).not.toHaveBeenCalled();
    expect(texto()).toContain('Desconto acima do seu teto de 5%');
    cleanup();
    abrir(emReais, { ...semNada, descVal: '3,00' }, { teto: 5 });
    quantidade('5');
    expect(salvar()).toMatchObject({ final_total: 97 });
  });
});
