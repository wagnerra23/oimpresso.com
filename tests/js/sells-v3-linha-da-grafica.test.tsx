/**
 * Linha da Venda V3 pelo cadastro de materiais — a tela pede a conta, mostra e grava o que o servidor
 * respondeu (Sells/CreateV3.casos.md · UC-V443 · UC-V444 · UC-V445).
 *
 * @covers-us US-SELL-087
 *
 * A conta em si é do servidor (OrcamentoPorM2JornadaTest). Os números são os da conta à mão de lá:
 * 2 × 1,250 × 1,000 m com 5% de perda = 2,625 m² × 50,00 = 131,25 + 8 ilhoses × 1,50 = 143,25.
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen, waitFor, within } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Deferred: ({ children }: { children: React.ReactNode }) => children,
  router: { post: vi.fn(), put: vi.fn(), get: vi.fn() },
  usePage: () => ({ url: '/sells/1/edit-v3', props: {} }),
  Link: ({ children }: { children: React.ReactNode }) => children,
}));
vi.mock('@/Layouts/AppShellV2', () => ({
  default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}));

import { OrcamentoSalvo } from '@/Pages/Sells/_components/v3/OrcamentoSalvo';
import SellsCreateV3 from '@/Pages/Sells/CreateV3';

import { LancarItem, type ItemLancado } from '@/Pages/Sells/_components/v3/LancarItem';
import { montarPayloadVenda, producaoDaTela, totalParaGravar, type ItemParaGravar, type VendaParaGravar } from '@/Pages/Sells/_components/v3/gravacao-dominio';
import { abaixoDoPrecoMinimo, type ConfigVenda } from '@/Pages/Sells/_components/v3/config-business-dominio';
import { explicacaoDaArea, textoDoAcabamento, valoresDaConta, type ContaDaLinha } from '@/Pages/Sells/_components/v3/grafica-dominio';

const conta: ContaDaLinha = {
  material_id: 1, material: 'Lona 440g', preco_m2: 50, area_m2: 2.5, minimo_m2: null, perda_pct: 5,
  quantidade: 2.625, unitario: '54.5714', subtotal: 131.25, valor_acabamentos: 12, total: 143.25,
  acabamentos: [{ acabamento_id: 7, nome: 'Ilhós', tipo: 'unitario', preco: 1.5, base: 8, valor: 12 }],
};
const produto = { sku: 'LONA', nome: 'Lona impressa', un: 'm2', preco: 50, estoque: 50, tipo: 'produto' as const, ean: null, fabrica: null, categoria: null };
const grafica = {
  productId: 11,
  material: { id: 1, nome: 'Lona 440g', preco: 50 },
  acabamentos: [{ id: 7, nome: 'Ilhós', tipo: 'unitario', preco: 1.5 }, { id: 8, nome: 'Bainha', tipo: 'm_linear', preco: 2 }],
};
const SEM_EXECUTANTES: never[] = [];

const responder = (ok: boolean, status: number, corpo: unknown) =>
  vi.fn().mockResolvedValue({ ok, status, json: () => Promise.resolve(corpo) }) as unknown as typeof fetch;
const chamadas = () => (globalThis.fetch as unknown as ReturnType<typeof vi.fn>).mock.calls;
const digitar = (rotulo: string, value: string) => fireEvent.change(screen.getByLabelText(rotulo), { target: { value } });

function abrir(props: Partial<React.ComponentProps<typeof LancarItem>> = {}) {
  const onConfirmar = vi.fn<(i: ItemLancado) => void>();
  render(
    <LancarItem produto={produto} executantes={SEM_EXECUTANTES} podeEditarPreco piso={null} gravando grafica={grafica}
      onFechar={() => {}} onConfirmar={onConfirmar} {...props} />,
  );
  return onConfirmar;
}
const medir = () => {
  digitar('Altura', '1,250');
  digitar('Largura', '1,000');
};
const adicionar = () => screen.getByRole('button', { name: 'Adicionar à venda' }) as HTMLButtonElement;

beforeEach(() => {
  globalThis.fetch = responder(true, 200, conta);
});
afterEach(() => vi.restoreAllMocks());

describe('UC-V443 · lançar item pelo cadastro de materiais', () => {
  it('pede a conta com medida e acabamento, mostra as parcelas e lança o que o servidor calculou', async () => {
    const onConfirmar = abrir();
    expect(adicionar().disabled).toBe(true);
    digitar('Peças', '2');
    digitar('Altura', '1,250');
    digitar('Largura', '1,000');
    fireEvent.click(screen.getByLabelText('Ilhós'));
    expect(screen.getByText('Informe a quantidade de Ilhós.')).toBeTruthy();
    digitar('Quantidade de Ilhós', '8');

    await waitFor(() => expect(adicionar().disabled).toBe(false));
    const [url, init] = chamadas().at(-1) as [string, RequestInit];
    expect(url).toBe('/comunicacao-visual/api/venda/preco-da-linha');
    expect(JSON.parse(String(init.body))).toEqual({
      product_id: 11, pecas: 2, altura_m: 1.25, largura_m: 1, preco_m2: 50, acabamentos: [{ acabamento_id: 7, quantidade: 8 }],
    });
    const resumo = screen.getByTestId('v3-conta-da-grafica').textContent ?? '';
    for (const texto of ['Área das peças2,50 m²', 'Área cobrada (perda de 5%)', '2,625 m²', 'R$ 131,25', 'Ilhós 8 un', 'R$ 12,00']) expect(resumo).toContain(texto);
    expect(screen.getAllByText('R$ 143,25').length).toBeGreaterThan(0);

    fireEvent.click(adicionar());
    const item = onConfirmar.mock.calls[0]?.[0] as ItemLancado;
    expect(item).toMatchObject({ qtd: '2,625', preco: '54,5714', dimensoes: { pecas: 2, altura: 1.25, largura: 1, area: 2.5 } });
    expect(item.composicao).toEqual({ ...conta, escolhas: [{ acabamento_id: 7, quantidade: 8 }] });
  });

  it('mudou a medida, a conta antiga deixa de valer na hora', async () => {
    abrir();
    medir();
    await waitFor(() => expect(adicionar().disabled).toBe(false));
    digitar('Peças', '9');
    expect(adicionar().disabled).toBe(true);
    expect(screen.queryByTestId('v3-conta-da-grafica')).toBeNull();
  });

  it('recusa do servidor aparece e não deixa lançar', async () => {
    globalThis.fetch = responder(false, 422, { message: 'Um dos acabamentos não está mais no cadastro. Escolha de novo.' });
    abrir();
    medir();
    expect(await screen.findByText(/não está mais no cadastro/)).toBeTruthy();
    expect(adicionar().disabled).toBe(true);
  });

  it('controle: produto sem material segue peças × medida × preço, sem chamar o servidor', () => {
    const onConfirmar = abrir({ grafica: null });
    digitar('Peças', '2');
    digitar('Altura', '3');
    digitar('Largura', '2');
    fireEvent.click(adicionar());
    expect(onConfirmar.mock.calls[0]?.[0]).toMatchObject({ qtd: '12,00', preco: '50,00', composicao: null });
    expect(chamadas()).toHaveLength(0);
  });
});

describe('UC-V444 · gravação da linha da gráfica', () => {
  const composicao = { ...conta, escolhas: [{ acabamento_id: 7, quantidade: 8 }] };
  const item: ItemParaGravar = {
    productId: 11, variationId: 12, nome: 'Lona impressa', sku: 'LONA', ...valoresDaConta(conta), desc: '0', acr: '0',
    enableStock: true, tipoProduto: 'single', precoVenda: 50, precoBase: 50, estoque: 50,
    producao: producaoDaTela({ dimensoes: { pecas: 2, altura: 1.25, largura: 1, area: 2.5 }, composicao }),
  };
  const venda: VendaParaGravar = {
    locationId: 1, contactId: 2, transactionDate: '21/12/2026 10:00', itens: [item], descTipo: 'percentual', descVal: '0', acr: '0', frete: '0', pagamentos: [], orcamento: true,
  };

  it('manda quantidade e unitário cheios, o total no centavo e só as escolhas', () => {
    expect(totalParaGravar(venda)).toBe(143.25);
    const r = montarPayloadVenda(venda);
    if (!r.ok) throw new Error(r.motivo);
    expect((r.payload.products as Record<string, unknown>[])[0]).toMatchObject({ quantity: 2.625, unit_price: 54.5714 });
    expect((r.payload.producao_linhas as Record<string, unknown>[])[0]).toMatchObject({
      pecas: 2, area: 2.5, composicao: { preco_m2: 50, acabamentos: [{ acabamento_id: 7, quantidade: 8 }] },
    });
  });

  it('linha com medida e sem material não leva a chave composicao', () => {
    const r = montarPayloadVenda({ ...venda, itens: [{ ...item, producao: producaoDaTela({ dimensoes: { pecas: 1, altura: 1, largura: 1, area: 1 } }) }] });
    if (!r.ok) throw new Error(r.motivo);
    expect((r.payload.producao_linhas as object[])[0]).not.toHaveProperty('composicao');
  });

  it('preço mínimo confere o preço por m², não o unitário com acabamento', () => {
    const config = { precoMinimo: true } as ConfigVenda;
    expect(abaixoDoPrecoMinimo(config, [item])).toBeNull();
    // Unitário 54,57 passaria do piso de 50, mas o m² foi cobrado a 45.
    expect(abaixoDoPrecoMinimo(config, [{ ...item, precoBase: 45 }])).toContain('abaixo do preço mínimo');
  });
});

describe('UC-V445 · texto da conta', () => {
  it('explica mínimo e perda, e mostra metro com 3 casas', () => {
    expect(explicacaoDaArea({ ...conta, minimo_m2: 0.5 })).toBe('mínimo de 0,500 m² por peça e perda de 5%');
    expect(explicacaoDaArea({ ...conta, quantidade: 2.5, perda_pct: null })).toBe('');
    expect(textoDoAcabamento({ acabamento_id: 8, nome: 'Bainha', tipo: 'm_linear', preco: 2, base: 6.66, valor: 13.32 })).toBe('Bainha 6,660 m');
  });
});

describe('UC-V445 · orçamento reaberto com linha da gráfica', () => {
  const cliente = {
    cod: '0001', nome: 'Consumidor final', padrao: true, doc: '—', ie: '—', contrib: 'nao' as const, regime: '—', fone: '—', email: '—',
    emailNfe: '—', contato: '—', endereco: '—', cidade: 'Cidade de teste', uf: 'SC', grupo: '—', prazo: 'À vista', tabela: null,
  };
  const linha = (k: number, nome: string, comConta: boolean) => ({
    k, sku: `S${k}`, nome, un: 'm2', medidas: '2× 1,25×1,00m', qtd: '2,625', preco: '54,5714', desc: '0', acr: '0', estoque: 50, sellLineId: k,
    dimensoes: { pecas: 2, altura: 1.25, largura: 1, area: 2.5 }, composicao: comConta ? { ...conta, escolhas: [] } : null,
  });
  const config = { casas: { quantidade: 2, unitario: 2 }, descontoDaVenda: true, descontoPadrao: 0, arredondamento: 0, venderSemEstoque: true, precoMinimo: false,
    somaNaLinha: false, comissionado: { modo: null, obrigatorio: false } } as unknown as ConfigVenda;

  it('quantidade e preço travados com motivo, desconto livre, conta no detalhe e o PDF do orçamento salvo', () => {
    globalThis.fetch = responder(false, 404, null);
    render(
      <SellsCreateV3
        businessId={98}
        cena={{ cliente, clientes: [cliente], itens: [linha(1, 'Lona', true), linha(2, 'Comum', false)], catalogo: [], tabelas: [], fsm: [], papeisDoUsuario: [],
          executantes: [], permissoes: { editarPrecoItem: true }, transportadoras: [] }}
        gravacao={{ locationId: 1, contactId: 2, clienteNome: 'Consumidor final', prazo: { numero: null, tipo: null }, config, comissionados: [], tabelas: [], tabelaPadraoId: null,
          permissoes: { editarPreco: true, editarDesconto: true, descontoMaximo: null, criarCliente: false, registrarPagamento: true } }}
        edicao={{ saleId: 41, numero: 'ORC-1', status: 'quotation', podeConverter: true, base: {},
          inicio: { descTipo: 'percentual', descVal: '0,00', frete: '0,00', notaVenda: '', notaInterna: '', comissionadoId: null } }}
      />,
    );
    const campo = (rotulo: string) => screen.getByLabelText(rotulo) as HTMLInputElement;
    expect(campo('Quant. — Lona').readOnly).toBe(true);
    expect(campo('Quant. — Lona').value).toBe('2,625');
    expect(campo('R$ valor — Lona').readOnly).toBe(true);
    expect(campo('R$ valor — Lona').title).toContain('cadastro de materiais');
    fireEvent.blur(campo('R$ valor — Lona'));
    expect(campo('R$ valor — Lona').value).toBe('54,5714'); // sair da célula não arredonda para as casas da empresa
    expect(campo('Desc. % — Lona').readOnly).toBe(false);
    expect(campo('Quant. — Comum').readOnly).toBe(false);

    expect(screen.getByRole('link', { name: 'PDF do orçamento salvo' }).getAttribute('href')).toBe('/sells/41/orcamento.pdf');

    fireEvent.click(screen.getAllByRole('button', { name: 'Detalhes do item' })[0] as HTMLElement);
    expect(within(screen.getByRole('dialog')).getByTestId('v3-conta-da-grafica').textContent).toContain('Ilhós 8 un');
  });
});

describe('UC-V448 · orçamento salvo: PDF e envio na mesma tela', () => {
  const envio = { pdf: 'https://exemplo.test/quote/abc/orcamento.pdf', texto: 'Olá, Ana! Segue o orçamento 41: https://exemplo.test/quote/abc/orcamento.pdf', celular: '(48) 99999-0000', autorizado: true };
  const zap = () => screen.queryByRole('link', { name: 'Enviar por WhatsApp' });

  it('recém-salvo avisa, abre o WhatsApp do cliente com o texto pronto e copia o link', async () => {
    const writeText = vi.fn().mockResolvedValue(undefined);
    Object.assign(navigator, { clipboard: { writeText } });
    render(<OrcamentoSalvo saleId={41} envio={envio} recemSalvo />);
    expect(screen.getByRole('status').textContent).toContain('Orçamento salvo');
    expect(zap()?.getAttribute('href')).toBe(`https://wa.me/5548999990000?text=${encodeURIComponent(envio.texto)}`);
    expect(screen.getByRole('link', { name: 'Nova venda' }).getAttribute('href')).toBe('/sells/create-v3');
    fireEvent.click(screen.getByRole('button', { name: 'Copiar link do PDF' }));
    expect(await screen.findByRole('button', { name: 'Link copiado' })).not.toBeNull();
    expect(writeText).toHaveBeenCalledWith(envio.pdf);
  });

  it('sem celular a pessoa escolhe o contato; sem autorização não há WhatsApp; rascunho só tem o PDF', () => {
    const { rerender } = render(<OrcamentoSalvo saleId={41} envio={{ ...envio, celular: null }} recemSalvo={false} />);
    expect(zap()?.getAttribute('href')).toContain('https://wa.me/?text=');
    expect(screen.getByText(/sem celular no cadastro/)).not.toBeNull();
    rerender(<OrcamentoSalvo saleId={41} envio={{ ...envio, autorizado: false }} recemSalvo={false} />);
    expect(zap()).toBeNull();
    expect(screen.getByText(/não autoriza mensagem por WhatsApp/)).not.toBeNull();
    rerender(<OrcamentoSalvo saleId={41} envio={null} recemSalvo={false} />);
    expect(zap()).toBeNull();
    expect(screen.queryByRole('button', { name: /Copiar link/ })).toBeNull();
    expect(screen.getByRole('link', { name: 'PDF do orçamento salvo' })).not.toBeNull();
  });
});
