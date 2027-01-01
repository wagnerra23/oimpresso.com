// Gravar a venda da V3 — monta o MESMO payload que `Sells/Create.tsx` posta em `/pos`.
//
// POR QUE NÃO HÁ CÁLCULO NOVO NO SERVIDOR
// `SellPosController@store` já é o caminho de produção (ROTA LIVRE, biz=4). A V3 só
// troca a tela: o pedido sai no formato do `transform()` do Create.tsx (linhas
// 699-779 em main @ e322a8117a) e o servidor faz o resto — linhas, estoque, pagamento.
//
// ⚠️ O `final_total` NÃO é recalculado pelo servidor: `TransactionUtil::createSellTransaction`
// grava `num_uf($input['final_total'])`. Por isso o total daqui segue a fórmula do
// Create.tsx (linhas 323-360) ao pé da letra, e sai arredondado a 2 casas
// (incidente `num_uf` de 2026-06-05: float de 5 casas virou milhar e inflou o total).
//
// Escopo desta primeira versão: venda NOVA, final, simples. O que a tela permite e o
// Create não sabe gravar (acréscimo na linha, imposto do pedido, PIX/boleto, plano de parcelas,
// comissão por beneficiário) RECUSA com motivo em vez de sumir em silêncio — perder um
// acréscimo seria gravar valor errado. O que o store grava (as notas) vai no payload.

import {
  abaixoDoPrecoMinimo,
  arredondarTotal,
  bloqueioDaConfig,
  descontoDaVendaEfetivo,
  estoqueInsuficiente,
  type ConfigVenda,
} from './config-business-dominio';
import { meioParaCima, parseBR, submitSafe } from './numeros';
import { FORMA_DA_PARCELA, RECEBIDA, type Parcela } from './parcelas-dominio';
import { camposDoTransporte, type TransporteDaVenda } from './entrega-dominio';
import { numeroParaEnvio } from '../edicaoVenda';
import { totalDaLinha, type TipoDescontoLinha } from './calculo-item';
import { composicaoParaEnvio, type Composicao } from './grafica-dominio';
import { dataParaEnvio } from './entrega-dominio';
import { mesmoNumero, totalComGravados, type ContaDaVenda, type LinhaGravada, type TotalGravado, type ValoresGravados } from './valores-gravados-dominio';

/**
 * Medidas e produção de uma linha (US-SELL-081 · UC-V417). Vão em `producao_linhas[]`, alinhado por
 * posição com `products[]`, e o servidor guarda em `sell_line_producao` (MedidasDaLinhaV3). Nenhum
 * destes campos entra em valor: a quantidade faturada continua sendo `qtd`.
 */
export type ProducaoDaLinha = {
  pecas: number;
  altura: number | null;
  largura: number | null;
  /** Peças × área da peça — o que virou a quantidade do item dimensional. */
  area: number | null;
  tipoImpressao: string | null;
  localAplicacao: string | null;
  /** Usuário da empresa; executante de cena (`fun-01`) não é usuário e não grava. */
  funcionarioId: number | null;
  /** Linha montada pelo cadastro de materiais (UC-V444): o servidor refaz a conta e confere o total. */
  composicao?: Composicao;
  /** Instruções de produção e observação interna (UC-V449/V450). */
  instrucoes?: InstrucoesDoItem;
};

/**
 * O que a aba Produção e a aba Observação do item gravam além das medidas (UC-V449/V450). Nada daqui
 * sai no documento do cliente nem entra em valor; o local de estoque é instrução, não reserva.
 * Prazos como a tela mostra (dd/mm/aaaa) e enviados como AAAA-MM-DD; data inválida não grava.
 * Ids de posto e local são da empresa (o servidor confere).
 */
export type InstrucoesDoItem = {
  acabamento?: string | null;
  postoId?: number | null;
  prioridade?: 'normal' | 'urgente' | 'programada' | null;
  localEstoqueId?: number | null;
  prazoEquipe?: string | null;
  prazoEtapa?: string | null;
  obsProducao?: string | null;
  arquivoArte?: string | null;
  obsInterna?: string | null;
};

/** As instruções sem os campos vazios; null quando nenhuma foi preenchida. */
export function instrucoesPreenchidas(i: InstrucoesDoItem | null | undefined): InstrucoesDoItem | null {
  if (!i) return null;
  const limpo: InstrucoesDoItem = {};
  for (const [k, v] of Object.entries(i) as [keyof InstrucoesDoItem, unknown][]) {
    const valor = typeof v === 'string' ? v.trim() : v;
    if (valor !== null && valor !== undefined && valor !== '') (limpo as Record<string, unknown>)[k] = valor;
  }
  return Object.keys(limpo).length > 0 ? limpo : null;
}

/** Medidas de um item dimensional, como o lançamento as coleta (LancarItem). */
export type Dimensoes = { pecas: number; altura: number | null; largura: number | null; area: number | null };

/** O que a linha da tela guarda de produção → o que grava; null quando não há nada a guardar. */
export function producaoDaTela(l: {
  dimensoes?: Dimensoes | null;
  impressao?: string;
  local?: string;
  executanteId?: string | null;
  composicao?: Composicao | null;
  instrucoes?: InstrucoesDoItem | null;
}): ProducaoDaLinha | null {
  const texto = (v: string | undefined) => (v ?? '').trim() || null;
  const funcionarioId = l.executanteId && /^\d+$/.test(l.executanteId) ? Number(l.executanteId) : null;
  const p: ProducaoDaLinha = {
    pecas: l.dimensoes ? Math.max(Math.floor(l.dimensoes.pecas), 1) : 1,
    altura: l.dimensoes?.altura ?? null,
    largura: l.dimensoes?.largura ?? null,
    area: l.dimensoes?.area ?? null,
    tipoImpressao: texto(l.impressao),
    localAplicacao: texto(l.local),
    funcionarioId,
    ...(l.composicao ? { composicao: l.composicao } : {}),
  };
  const instrucoes = instrucoesPreenchidas(l.instrucoes);
  if (instrucoes) p.instrucoes = instrucoes;
  const vazia = !l.dimensoes && !p.tipoImpressao && !p.localAplicacao && p.funcionarioId === null && !instrucoes;
  return vazia ? null : p;
}

/** Linha de `producao_linhas[]` no formato do servidor (snake_case, números crus). */
function producaoParaEnvio(p: ProducaoDaLinha | null | undefined): Record<string, unknown> | null {
  if (!p) return null;
  return {
    pecas: p.pecas,
    altura: p.altura,
    largura: p.largura,
    area: p.area,
    tipo_impressao: p.tipoImpressao,
    local_aplicacao: p.localAplicacao,
    funcionario_id: p.funcionarioId,
    ...(p.composicao ? { composicao: composicaoParaEnvio(p.composicao) } : {}),
    ...(p.instrucoes
      ? {
          acabamento: p.instrucoes.acabamento ?? null,
          posto_id: p.instrucoes.postoId ?? null,
          prioridade: p.instrucoes.prioridade ?? null,
          local_estoque_id: p.instrucoes.localEstoqueId ?? null,
          prazo_equipe: dataParaEnvio(p.instrucoes.prazoEquipe ?? '') || null,
          prazo_etapa: dataParaEnvio(p.instrucoes.prazoEtapa ?? '') || null,
          obs_producao: p.instrucoes.obsProducao ?? null,
          arquivo_arte: p.instrucoes.arquivoArte ?? null,
          obs_interna: p.instrucoes.obsInterna ?? null,
        }
      : {}),
  };
}

export type ItemParaGravar = {
  productId: number | null;
  variationId: number | null;
  nome: string;
  sku: string;
  qtd: string; // texto pt-BR, como na tela
  preco: string;
  desc: string; // % da linha, ou R$ por unidade com descTipo 'fixo'
  /** Tipo do desconto da linha (UC-V441). Ausente = percentual, como sempre foi. */
  descTipo?: TipoDescontoLinha;
  acr: string; // % da linha — não suportado pelo store
  enableStock: boolean;
  tipoProduto: string;
  /** Preço de venda do cadastro (piso com `enable_msp`) e saldo na busca; só com config. */
  precoVenda?: number | null;
  estoque?: number | null;
  /** Preço por m² da linha da gráfica: é ele, não o unitário com acabamento, que se confere com o piso. */
  precoBase?: number;
  /** Medidas e produção (UC-V417). Ausente = item comum, como antes. */
  producao?: ProducaoDaLinha | null;
  /** Observação do item para o documento do cliente (UC-V433). Vazia = sem `sell_line_note`. */
  nota?: string;
  /** Linha já gravada, ao reabrir a venda (UC-V419). Ausente = linha nova. */
  sellLineId?: number | null;
  /** O que a linha gravada tem e a V3 não mostra (UC-V457). Ausente = linha nova. */
  gravado?: LinhaGravada | null;
};

/** O fechamento da tela: itens, desconto da venda, frete e acréscimo com o motivo (UC-V477). */
type Fechamento = Pick<VendaParaGravar, 'itens' | 'descTipo' | 'descVal' | 'frete'> & Partial<Pick<VendaParaGravar, 'acr' | 'acrMotivo'>>;

/** Valores que a venda reaberta tem e a V3 não edita, com o fechamento como ele abriu (UC-V457). */
export type VendaReaberta = { valores: ValoresGravados; inicial: Fechamento };

export type VendaParaGravar = {
  locationId: number;
  contactId: number;
  transactionDate: string; // d/m/Y H:i — o formato que o store parseia explicitamente
  itens: ItemParaGravar[];
  descTipo: 'percentual' | 'fixo';
  descVal: string;
  acr: string;
  /** O que é o acréscimo: sai com esse nome no papel (UC-V477). */
  acrMotivo?: string;
  frete: string;
  pagamentos: { m: string; v: string }[];
  /** Teto de desconto da venda do usuário (`users.max_sales_discount_percent`); null = sem teto. */
  descontoMaximo?: number | null;
  /** Prazo do cliente (`pay_term_number`/`pay_term_type`); ausente = vai vazio, como antes. */
  prazo?: { numero: number | string | null; tipo: string | null };
  /** Configurações do business (UC-V386..V392). Ausente = regras de antes, sem config. */
  config?: ConfigVenda;
  /** Comissionado escolhido (UC-V395); null = nenhum. */
  comissionadoId?: number | null;
  /** Sinal mínimo do cliente, em % ('' = sem sinal) — o Create preenche com o do cliente. */
  sinal?: string;
  /** Tabela de preço da venda (UC-V397): vai como `price_group`; null = preço padrão. */
  tabelaId?: number | null;
  /**
   * "Salvar como orçamento" (UC-V401): grava com `status: 'quotation'`, como o Create, sem
   * pagamento e sem conferir estoque — o store não baixa estoque nem lança pagamento de orçamento.
   */
  orcamento?: boolean;
  /**
   * Crédito do cliente (saldo de Adiantamento) para conferir a forma "Adiantamento do cliente"
   * (UC-V3ADI-01). Ausente = 0: sem crédito, a forma não grava.
   */
  creditoCliente?: number;
  /**
   * Notas da gaveta "Observações e produção" (UC-V403), como o Create: a nota da venda vai em
   * `sale_note` e `additional_notes` (o store grava `sale_note` em `transactions.additional_notes`,
   * que sai no documento) e a nota interna em `staff_note`. Ausente = vazias, como antes.
   */
  notas?: { venda: string; interna: string };
  /** Parcelas do plano montado no fechamento, só a contagem: sem `planoDeParcelas`, recusa (UC-V381). */
  parcelas?: number;
  /**
   * O plano montado no fechamento (UC-V436). Parcela RECEBIDA vai como pagamento (`payment[]`);
   * A RECEBER vai em `parcelas_plano[]` e vira um título a receber por parcela no Financeiro.
   */
  planoDeParcelas?: ParcelaParaGravar[];
  /** Contas do Financeiro da empresa (UC-V436): a conta da parcela é escolhida pelo nome. */
  contas?: ContaDaParcela[];
  /** Formas da empresa que quitam na hora, além de dinheiro e cartão (UC-V460). Ausente = só as duas. */
  formas?: FormaDaEmpresa[];
  /** Beneficiários da comissão dividida. O store só grava um comissionado: com algum, recusa (UC-V381). */
  beneficiarios?: number;
  /** Transporte da gaveta "Entrega e frete" (UC-V409). Ausente = só o valor do frete, como antes. */
  transporte?: TransporteDaVenda;
  /** Só na venda reaberta (UC-V457): o total soma o que já estava gravado e a tela não edita. */
  reaberta?: VendaReaberta;
  /** Número digitado (UC-V471). Vazio ou ausente = o sistema numera. */
  numero?: string;
  /** Entrega sem cobrança (UC-V472): mesmo valor e mesma baixa de estoque, sem recebimento nem parcela. */
  bonificacao?: boolean;
  /** ICMS-ST mostrado na tela (US-SELL-078); entra depois do arredondamento. Ausente = empresa sem ST. */
  icmsSt?: number;
};

/**
 * Desconto da venda acima do teto do usuário — a regra do `validateDiscount` do Create.tsx:
 * em % compara direto; em R$ compara com teto% do subtotal dos produtos. Teto nulo ou 0 = livre.
 * Devolve o texto do aviso, ou null quando está dentro.
 */
export function descontoAcimaDoTeto(v: Pick<VendaParaGravar, 'itens' | 'descTipo' | 'descVal' | 'descontoMaximo' | 'reaberta'>): string | null {
  const teto = v.descontoMaximo ?? null;
  if (teto === null || teto <= 0) return null;
  if (v.reaberta && descontoJaDado(v, v.reaberta.inicial)) return null;
  const valor = parseBR(v.descVal);
  const tetoBR = String(teto).replace('.', ',');
  if (v.descTipo === 'percentual') return valor > teto ? `Desconto acima do seu teto de ${tetoBR}%.` : null;
  const subtotal = v.itens.reduce((s, l) => s + linhaDoItem(l), 0);
  return valor > (subtotal * teto) / 100 ? `Desconto acima do seu teto de ${tetoBR}% do subtotal.` : null;
}

/**
 * O desconto é o que a venda reaberta já tinha, sobre o mesmo tanto de itens? Quem reabre não deu desconto novo (UC-VALC-05).
 * Em %, itens a mais aumentam o desconto; em R$, itens a menos o tornam maior que o combinado.
 */
function descontoJaDado(v: Omit<Fechamento, 'frete'>, inicial: Fechamento): boolean {
  if (v.descTipo !== inicial.descTipo || !mesmoNumero(v.descVal, inicial.descVal)) return false;
  const mudou = contaDaVenda({ ...v, frete: '0' }).subtotal - contaDaVenda(inicial).subtotal;
  return v.descTipo === 'percentual' ? mudou < 0.01 : mudou > -0.01;
}

/** Parcela como a tela guarda (`Parcela` de `parcelas-dominio`), só o que a gravação lê. */
export type ParcelaParaGravar = Pick<Parcela, 'valor' | 'venc' | 'tipo' | 'lanc' | 'conta'>;

/** Conta do Financeiro: `id` grava na parcela A RECEBER, `accountId` no pagamento da RECEBIDA. */
export type ContaDaParcela = { id: number; accountId: number | null; nome: string };

type PlanoMontado =
  | { ok: true; pagamentos: Record<string, unknown>[]; plano: Record<string, unknown>[] }
  | { ok: false; motivo: string };

/**
 * Plano de parcelas → o que o store grava (UC-V436).
 *
 * ⚠️ TIER 0 — VALOR. A conta que decide é em centavos inteiros: pagamentos à vista + parcelas
 * recebidas + parcelas a receber = total da venda. Não fechou, a venda não sai — nada é dividido
 * nem ajustado aqui. O servidor confere de novo (`PlanoDeParcelasDaVenda`).
 */
export function montarPlanoDeParcelas(
  parcelas: ParcelaParaGravar[],
  contas: ContaDaParcela[],
  total: number,
  pagamentosAVista: { v: string }[],
  formas: FormaDaEmpresa[] = [],
): PlanoMontado {
  const cent = (n: number) => Math.round(submitSafe(n) * 100);
  const somaPlano = parcelas.reduce((s, p) => s + cent(parseBR(p.valor)), 0);
  const somaAVista = pagamentosAVista.reduce((s, p) => s + cent(parseBR(p.v)), 0);
  if (somaPlano + somaAVista !== cent(total)) {
    return {
      ok: false,
      motivo: somaAVista > 0
        ? 'As parcelas e os pagamentos passam do total — com parcelas, lance a entrada como parcela recebida.'
        : 'As parcelas não fecham no total da venda.',
    };
  }
  const pagamentos: Record<string, unknown>[] = [];
  const plano: Record<string, unknown>[] = [];
  for (const [i, p] of parcelas.entries()) {
    const n = i + 1;
    if (cent(parseBR(p.valor)) <= 0) return { ok: false, motivo: `A parcela ${n} está sem valor.` };
    const conta = p.conta ? contas.find((c) => c.nome === p.conta) : undefined;
    if (p.conta && !conta) return { ok: false, motivo: `A conta da parcela ${n} não é uma conta do Financeiro.` };
    const valor = (cent(parseBR(p.valor)) / 100).toFixed(2);
    if (p.lanc === RECEBIDA) {
      const method = metodoDaForma(p.tipo, formas);
      if (!method || method === 'advance') {
        return { ok: false, motivo: `Parcela recebida em ${p.tipo} ainda não é gravada — use Dinheiro ou Cartão de crédito.` };
      }
      pagamentos.push({ amount: Number(valor), method, paid_on: '', account_id: conta?.accountId ?? null, note: `Parcela ${n}/${parcelas.length}` });
      continue;
    }
    const forma = FORMA_DA_PARCELA[p.tipo];
    if (!forma) return { ok: false, motivo: `A forma da parcela ${n} não é aceita.` };
    if (!/^\d{4}-\d{2}-\d{2}$/.test(p.venc)) return { ok: false, motivo: `A parcela ${n} está sem vencimento.` };
    plano.push({ valor, vencimento: p.venc, forma_pagamento: forma, conta_bancaria_id: conta?.id ?? null });
  }

  return { ok: true, pagamentos, plano };
}

/** Rótulo da tela → chave de `Util::payment_types`. Só o que é à vista sem integração. */
/** Forma de pagamento que usa o crédito do cliente (rótulo do protótipo `venda-v3.jsx`). */
export const METODO_CREDITO = 'Adiantamento do cliente';

export const METODO_DO_PAGAMENTO: Record<string, string> = {
  Dinheiro: 'cash',
  'Cartão de crédito': 'card',
  // UC-V3ADI-01: o crédito do cliente (saldo de Adiantamento, vale-troca) — o rótulo é o do protótipo.
  [METODO_CREDITO]: 'advance',
};

/** Forma de pagamento da empresa (UC-V460): o código que o store grava e o nome que ela deu. */
export type FormaDaEmpresa = { codigo: string; nome: string };

/** O código da forma pelo nome mostrado: as fixas primeiro, depois as da empresa ("PIX" acha "Pix"). */
export function metodoDaForma(nome: string, formas: FormaDaEmpresa[] = []): string | undefined {
  return METODO_DO_PAGAMENTO[nome] ?? formas.find((f) => f.nome.trim().toLowerCase() === nome.trim().toLowerCase())?.codigo;
}

/** Preço da unidade com o desconto da linha, sem arredondar; em R$ o desconto é por unidade (UC-V441). */
function unidadeLiquida(l: Pick<ItemParaGravar, 'preco' | 'desc' | 'descTipo'>): number {
  const [preco, desc] = [parseBR(l.preco), parseBR(l.desc)];
  return Math.max(l.descTipo === 'fixo' ? preco - desc : preco - (preco * desc) / 100, 0);
}

/** Total da linha em centavos, o mesmo que a tabela mostra e a nota leva (UC-V465). */
function linhaDoItem(l: Pick<ItemParaGravar, 'qtd' | 'preco' | 'desc' | 'descTipo'>): number {
  return totalDaLinha(parseBR(l.qtd), parseBR(l.preco), parseBR(l.desc), l.descTipo);
}

type ParaOTotal = Fechamento & Pick<VendaParaGravar, 'config' | 'reaberta'>;

/** Total da venda: soma das linhas em centavos − desconto + frete (UC-V465). */
export function totalParaGravar(v: ParaOTotal): number {
  return totalDoFechamento(v).total;
}

/**
 * Total com as configurações aplicadas: desconto da venda zerado com `disable_discount` e
 * arredondamento por `amount_rounding_method` SÓ NO FIM, sobre o total de 2 casas (UC-V392).
 * Venda reaberta (UC-V457): soma o que ela já tinha, e o desconto gravado vale mesmo com o campo escondido.
 */
export function totalDoFechamento(v: ParaOTotal): TotalGravado {
  const arredondar = (t: number) => (v.config ? arredondarTotal(t, v.config.arredondamento) : { total: t, diferenca: 0 });
  if (v.reaberta) {
    return totalComGravados(v.reaberta.valores, contaDaVenda(v.reaberta.inicial), contaDaVenda(v), arredondar);
  }
  const efetivo = v.config ? { ...v, ...descontoDaVendaEfetivo(v.config, v.descTipo, v.descVal) } : v;
  const c = contaDaVenda(efetivo);
  const r = arredondar(submitSafe(Math.max(c.subtotal - c.desconto + c.frete + (c.acrescimo ?? 0), 0)));
  return { total: r.total, arredondamento: r.diferenca, imposto: 0, linhas: [] };
}

/** Soma das linhas já em centavos, menos o desconto em centavos: o que a pessoa soma na tela é o total (UC-V465). */
function contaDaVenda(v: Fechamento): ContaDaVenda {
  const subtotal = submitSafe(v.itens.reduce((s, l) => s + linhaDoItem(l), 0));
  const desconto = v.descTipo === 'percentual' ? meioParaCima((subtotal * parseBR(v.descVal)) / 100, 2) : parseBR(v.descVal);
  return { subtotal, desconto, frete: parseBR(v.frete), acrescimo: submitSafe(parseBR(v.acr ?? '0')), linhas: v.itens.length };
}

function nomeDoAcrescimo(v: Partial<Pick<VendaParaGravar, 'acr' | 'acrMotivo'>>): string {
  return parseBR(v.acr ?? '0') > 0 ? (v.acrMotivo ?? '').trim() || 'Acréscimo' : '';
}

/** O acréscimo da venda vai no primeiro valor à parte: soma no total, sai no papel com o nome e a nota o distribui (UC-V477). */
function acrescimoParaEnvio(v: Partial<Pick<VendaParaGravar, 'acr' | 'acrMotivo'>>): Record<string, unknown> {
  const valor = submitSafe(parseBR(v.acr ?? '0'));
  return valor > 0 ? { additional_expense_key_1: nomeDoAcrescimo(v), additional_expense_value_1: valor } : {};
}

export type ResultadoGravacao =
  | { ok: true; total: number; payload: Record<string, unknown> }
  | { ok: false; motivo: string };

export function montarPayloadVenda(v: VendaParaGravar): ResultadoGravacao {
  if (v.itens.length === 0) return { ok: false, motivo: 'A venda não tem item.' };
  const semId = v.itens.find((l) => !l.productId || !l.variationId);
  if (semId) return { ok: false, motivo: `${semId.nome} não veio do cadastro de produtos.` };
  const invalida = v.itens.find((l) => parseBR(l.qtd) <= 0 || parseBR(l.preco) < 0);
  if (invalida) return { ok: false, motivo: `${invalida.nome} está com quantidade ou preço inválido.` };
  // UC-V441: o servidor não limita o desconto em R$ — passar do preço gravaria unitário negativo.
  const descontoAlto = v.itens.find((l) =>
    parseBR(l.desc) < 0 || (l.descTipo === 'fixo' ? parseBR(l.desc) > parseBR(l.preco) : parseBR(l.desc) > 100));
  if (descontoAlto) return { ok: false, motivo: `${descontoAlto.nome} está com desconto maior que o preço.` };
  if (parseBR(v.acr) < 0) return { ok: false, motivo: 'O acréscimo não pode ser negativo. Para baixar o valor, use o desconto.' };
  if (v.itens.some((l) => parseBR(l.acr || '0') !== 0)) {
    return { ok: false, motivo: 'Acréscimo na linha ainda não é gravado — use o acréscimo da venda.' };
  }
  const comPlano = (v.planoDeParcelas?.length ?? 0) > 0;
  if (!comPlano && (v.parcelas ?? 0) > 0) {
    return { ok: false, motivo: 'O plano de parcelas ainda não é gravado — remova as parcelas para salvar.' };
  }
  if (comPlano && v.orcamento) {
    return { ok: false, motivo: 'O orçamento não grava parcelas — remova as parcelas ou grave como venda.' };
  }
  if ((v.beneficiarios ?? 0) > 0) {
    return { ok: false, motivo: 'A comissão por beneficiário ainda não é gravada — remova os beneficiários para salvar.' };
  }
  // Com o desconto da venda desligado ele vale 0, e o teto não tem o que conferir.
  const acimaDoTeto = descontoAcimaDoTeto(v.config ? { ...v, ...descontoDaVendaEfetivo(v.config, v.descTipo, v.descVal) } : v);
  if (acimaDoTeto) return { ok: false, motivo: acimaDoTeto };
  if (v.config) {
    const motivo =
      bloqueioDaConfig(v.config, v.prazo ?? { numero: null, tipo: null }, v.comissionadoId ?? null) ??
      abaixoDoPrecoMinimo(v.config, v.itens) ??
      (v.orcamento ? null : estoqueInsuficiente(v.config, v.itens.map((l) => ({ ...l, estoque: l.estoque ?? null }))));
    if (motivo) return { ok: false, motivo };
  }
  const pagamentosDaVenda = v.orcamento ? [] : v.pagamentos;
  const metodoDesconhecido = pagamentosDaVenda.find((p) => !metodoDaForma(p.m, v.formas));
  if (metodoDesconhecido) {
    return { ok: false, motivo: `${metodoDesconhecido.m} ainda não é gravado — use Dinheiro ou Cartão.` };
  }

  // UC-V3ADI-01: a soma das linhas de crédito não passa do crédito do cliente (em centavos).
  // O servidor confere de novo ao gravar; aqui a venda nem sai, com o motivo na tela.
  const centavos = (n: number) => Math.round(n * 100);
  const creditoUsado = pagamentosDaVenda.filter((p) => p.m === METODO_CREDITO).reduce((s, p) => s + centavos(parseBR(p.v)), 0);
  if (creditoUsado > centavos(Math.max(v.creditoCliente ?? 0, 0))) {
    return { ok: false, motivo: 'O Adiantamento do cliente passa do crédito que ele tem.' };
  }

  const { total: totalSemSt, arredondamento: diferenca } = totalDoFechamento(v);
  const total = submitSafe(totalSemSt + (v.icmsSt ?? 0));
  const frete = submitSafe(parseBR(v.frete));
  // UC-V436: o plano fecha com o total; a parcela recebida entra como pagamento, a A RECEBER no plano.
  const planoMontado = comPlano ? montarPlanoDeParcelas(v.planoDeParcelas!, v.contas ?? [], total, pagamentosDaVenda, v.formas) : null;
  if (planoMontado && !planoMontado.ok) return planoMontado;
  const linhasDePagamento: Record<string, unknown>[] = [
    ...pagamentosDaVenda.map((p) => ({
      amount: submitSafe(parseBR(p.v)),
      method: metodoDaForma(p.m, v.formas),
      paid_on: '',
      account_id: null,
      note: '',
    })),
    ...(planoMontado?.ok ? planoMontado.pagamentos : []),
  ];
  const pagamentos = linhasDePagamento.length
    ? linhasDePagamento
    : [{ amount: 0, method: 'cash', paid_on: '', account_id: null, note: '' }];

  const products = v.itens.map((l) => {
    // Sem arredondar: o total usa o valor cheio, e a linha gravada tem de ser a mesma conta
    // (3,333% arredondado a 3,33 na linha divergiria do final_total). Só o total arredonda.
    const descPct = parseBR(l.desc);
    const preco = parseBR(l.preco);
    // UC-V441: 'fixed' = R$ por unidade, o que o TransactionUtil subtrai do preço de cada unidade.
    const tipoLinha = l.descTipo === 'fixo' ? 'fixed' : 'percentage';
    return {
      product_id: l.productId,
      variation_id: l.variationId,
      name: l.nome,
      variation: null,
      sku: l.sku,
      quantity: parseBR(l.qtd),
      unit_price: preco,
      discount: descPct,
      discount_type: tipoLinha,
      imei_number: '',
      unit_price_inc_tax: preco,
      item_tax: 0,
      tax_id: null,
      line_discount_type: tipoLinha,
      line_discount_amount: descPct,
      enable_stock: l.enableStock ? 1 : 0,
      product_type: l.tipoProduto,
      // UC-V433: só com texto, para a venda sem observação seguir com o payload de sempre. Na
      // reabertura, a ausência apaga a nota antiga (`TransactionUtil` grava '' sem a chave).
      ...((l.nota ?? '').trim() ? { sell_line_note: (l.nota ?? '').trim() } : {}),
    };
  });

  const desconto = v.config ? descontoDaVendaEfetivo(v.config, v.descTipo, v.descVal) : v;
  const discountType = desconto.descTipo === 'percentual' ? 'percentage' : 'fixed';
  const discountAmount = submitSafe(parseBR(desconto.descVal));

  return {
    ok: true,
    total,
    payload: {
      location_id: v.locationId,
      contact_id: v.contactId,
      transaction_date: v.transactionDate,
      status: v.orcamento ? 'quotation' : 'final',
      invoice_no: (v.numero ?? '').trim(),
      ...(v.bonificacao ? { sub_type: 'bonificacao' } : {}),
      pay_term_number: v.prazo?.numero ?? '',
      pay_term_type: v.prazo?.tipo || 'days',
      sinal_minimo_pct: v.sinal ? Number(v.sinal) : null,
      commission_agent: v.comissionadoId ?? null,
      // O Create manda o mesmo grupo nas duas chaves; o store grava em selling_price_group_id.
      price_group: v.tabelaId ?? null,
      default_price_group: v.tabelaId ?? null,
      tax_rate_id: null,
      vehicle_id: null,
      products,
      payment: pagamentos,
      discount_type: discountType,
      discount_amount: discountAmount,
      rp_redeemed: 0,
      rp_redeemed_amount: '0.00',
      sale_note: v.notas?.venda ?? '',
      additional_notes: v.notas?.venda ?? '',
      staff_note: v.notas?.interna ?? '',
      is_recurring: 0,
      customer_secondary_address: '',
      shipping_details: '',
      shipping_address: '',
      shipping_charges: frete,
      ...acrescimoParaEnvio(v),
      shipping_status: '',
      delivered_to: '',
      ...(v.transporte ? camposDoTransporte(v.transporte) : {}),
      is_direct_sale: 1,
      is_save_and_print: 0,
      final_total: total,
      ...(v.icmsSt === undefined ? {} : { icms_st_valor: submitSafe(v.icmsSt) }),
      // Marca a venda como da V3: o store põe ela no pipeline FSM (UC-V400). Sells/Create não manda.
      origem_tela: 'venda_v3',
      // Só com arredondamento: o store grava round_off_amount (TransactionUtil:131).
      ...(diferenca !== 0 ? { round_off_amount: diferenca } : {}),
      // UC-V417: medidas e produção alinhadas com `products`. Só quando alguma linha tem: a venda
      // comum segue com o payload de sempre.
      ...(v.itens.some((l) => l.producao) ? { producao_linhas: v.itens.map((l) => producaoParaEnvio(l.producao)) } : {}),
      // UC-V436: só com parcela A RECEBER. Venda sem plano segue com o payload de sempre.
      ...(planoMontado?.ok && planoMontado.plano.length ? { parcelas_plano: planoMontado.plano } : {}),
    },
  };
}

/** Orçamento reaberto na V3 (US-SELL-081 · UC-V419/V420), gravado pelo update de sempre. */
export type EdicaoParaGravar = {
  saleId: number;
  /** `BaseEdicaoVendaV3::daVenda`: o que o update sobrescreveria sem a tela ter controle dele. */
  base: Record<string, unknown>;
  /** true = o orçamento vira venda (status final), pelo mesmo PUT /pos/{id}. */
  converter: boolean;
  /** Venda já fechada (UC-V467): segue final, com o número dela e sem mexer no que já entrou. */
  fechada?: boolean;
  /** A impressão da venda como a tela a leu: outra pessoa gravou no meio, o servidor avisa. */
  versao?: string;
  /** As parcelas refeitas porque o total mudou; o servidor divide em centavos. */
  refazerParcelas?: { quantidade: number; primeiro: string } | null;
};

/** O que segue livre com nota autorizada ou acerto (`TravaDaVenda::CAMPOS_LIVRES`), com o nome que vai no pedido. */
const TEXTOS_LIVRES = new Set(['sale_note', 'additional_notes', 'staff_note', 'shipping_details', 'shipping_address', 'delivered_to']);

/**
 * Com nota, o servidor grava só os textos livres e deixa o resto como estava. Aqui a pessoa fica sabendo antes: mudou outra
 * coisa, não salva calado (UC-V467).
 */
export function mudouForaDosTextos(agora: Record<string, unknown>, comoAbriu: Record<string, unknown>): boolean {
  const chaves = new Set([...Object.keys(agora), ...Object.keys(comoAbriu)]);
  return [...chaves].some((k) => !TEXTOS_LIVRES.has(k) && JSON.stringify(agora[k]) !== JSON.stringify(comoAbriu[k]));
}

export type ResultadoEdicao =
  | { ok: true; total: number; url: string; payload: Record<string, unknown> }
  | { ok: false; motivo: string };

/**
 * O que a tela controla na edição e passa por cima da base. O resto (endereços de entrega, campos
 * personalizados, despesas adicionais, data…) volta da base intacto: a V3 ainda não carrega esses
 * campos e mandar vazio apagaria o que a venda tinha.
 */
const CAMPOS_DA_TELA_NA_EDICAO = [
  'contact_id', 'pay_term_number', 'pay_term_type', 'sinal_minimo_pct', 'commission_agent',
  'price_group', 'default_price_group', 'discount_type', 'discount_amount', 'sale_note',
  'additional_notes', 'staff_note', 'shipping_charges', 'final_total', 'icms_st_valor', 'origem_tela',
] as const;

/**
 * Payload do `SellPosController@update` (PUT /pos/{id}) para o orçamento reaberto.
 *
 * As regras de valor são as da criação (`montarPayloadVenda`, mesma fórmula do total, mesmas
 * recusas); muda o destino e o formato das linhas:
 * - linha já gravada leva `transaction_sell_lines_id` (o update altera a mesma linha; a que saiu da
 *   tela é apagada pelo próprio update);
 * - os números das linhas vão como texto pt-BR de 4 casas: `1.125` m² como número seria lido como
 *   milhar pelo num_uf (incidente de 2026-06-05) — a regra da edição React (`edicaoVenda.ts`);
 * - `producao_linhas` vai sempre, para a medida apagada na tela sair também do banco.
 *
 * Converter lança o recebimento da tela (UC-V440): o rascunho que a ROTA LIVRE usa como condicional
 * vira venda e é pago no mesmo gesto, como no editor Blade (`sell/edit.blade.php`, "Adicionar
 * pagamento"). Os pagamentos passam pelas MESMAS regras da criação (forma conhecida, teto do
 * Adiantamento) e vão no formato do store; o update os grava por `createOrUpdatePaymentLines`, que
 * não guarda pagamento de rascunho — por isso o rascunho não tem pagamento antigo a preservar.
 * Sem pagamento, ou salvando sem converter, a venda segue a prazo (`is_credit_sale`), como antes.
 */
/**
 * Preço unitário para o `num_uf` do servidor: vírgula decimal, sem milhar, até 10 casas (o banco
 * guarda decimal(28,10) desde o UC-V424) e no mínimo 4, como o `numeroParaEnvio`. Com vírgula o
 * `num_uf` nunca lê o ponto como milhar (incidente de 2026-06-05).
 */
export function unitarioParaEnvio(n: number): string {
  const v = Number.isFinite(n) ? n : 0;
  const [inteiro, dec = ''] = v.toFixed(10).split('.');
  return `${inteiro},${dec.replace(/0+$/, '').padEnd(4, '0')}`;
}

/**
 * O que a linha tem e a V3 não mostra (UC-V457): garantia, atendente e segunda unidade voltam como estavam, e o
 * unitário com imposto também, enquanto preço e desconto da linha não mudam. Mudando, ele segue o que a linha
 * usava: o preço já com o desconto (a tela antiga) ou o preço cheio (a V3).
 */
function linhaComoEstava(l: ItemParaGravar, antes: ItemParaGravar | undefined): Record<string, unknown> {
  const g = l.gravado;
  if (!g) return {};
  const mesmoPreco = !!antes && (l.descTipo ?? 'percentual') === (antes.descTipo ?? 'percentual')
    && mesmoNumero(l.preco, antes.preco) && mesmoNumero(l.desc, antes.desc);
  const gravaLiquido = !!antes && Math.abs(g.unitarioComImposto - unidadeLiquida(antes)) < 0.0001;
  return {
    warranty_id: g.garantiaId,
    res_service_staff_id: g.atendenteId,
    secondary_unit_quantity: numeroParaEnvio(g.quantidadeSecundaria),
    ...(mesmoPreco
      ? { unit_price_inc_tax: unitarioParaEnvio(g.unitarioComImposto) }
      : gravaLiquido ? { unit_price_inc_tax: unitarioParaEnvio(unidadeLiquida(l)) } : {}),
  };
}

export function montarPayloadEdicaoVenda(v: VendaParaGravar, e: EdicaoParaGravar): ResultadoEdicao {
  if ((v.planoDeParcelas?.length ?? 0) > 0 || (v.parcelas ?? 0) > 0) {
    return { ok: false, motivo: 'O plano de parcelas ainda não é gravado — remova as parcelas para salvar.' };
  }
  const recebe = e.converter && v.pagamentos.length > 0;
  /* O piso de hoje não vale para o preço que a venda fechada já tinha: corrigir uma observação não é vender de novo. */
  const inicial = v.reaberta?.inicial.itens ?? [];
  const jaVendida = (l: ItemParaGravar) => !!l.sellLineId && inicial.some((a) => a.sellLineId === l.sellLineId && mesmoNumero(a.preco, l.preco));
  const itens = e.fechada ? v.itens.map((l) => (jaVendida(l) ? { ...l, precoVenda: null } : l)) : v.itens;
  const r = montarPayloadVenda({ ...v, itens, orcamento: !e.converter && !e.fechada, pagamentos: recebe ? v.pagamentos : [] });
  if (!r.ok) return r;
  const criado = r.payload;
  const payload: Record<string, unknown> = { ...structuredClone(e.base) };
  for (const k of CAMPOS_DA_TELA_NA_EDICAO) {
    if (k in criado) payload[k] = criado[k];
  }
  if (v.reaberta) {
    // UC-V457: campo que a pessoa não mudou volta como estava, com todas as casas.
    const { inicial } = v.reaberta;
    if (v.descTipo === inicial.descTipo && mesmoNumero(v.descVal, inicial.descVal)) {
      payload.discount_type = e.base.discount_type;
      payload.discount_amount = e.base.discount_amount;
    } else {
      payload.discount_type = v.descTipo === 'percentual' ? 'percentage' : 'fixed';
      payload.discount_amount = submitSafe(parseBR(v.descVal));
    }
    if (mesmoNumero(v.frete, inicial.frete)) payload.shipping_charges = e.base.shipping_charges;
    // UC-V477: sem mudar o acréscimo, os quatro valores à parte voltam como estavam.
    if (inicial.acr !== undefined && (!mesmoNumero(v.acr, inicial.acr) || nomeDoAcrescimo(v) !== nomeDoAcrescimo(inicial))) {
      Object.assign(payload, { additional_expense_key_1: '', additional_expense_value_1: 0 }, acrescimoParaEnvio(v));
    }
  }
  // A base traz o arredondamento antigo; sem arredondamento agora, ele zera.
  payload.round_off_amount = criado.round_off_amount ?? 0;
  if (v.transporte) Object.assign(payload, camposDoTransporte(v.transporte));
  payload.status = e.converter ? 'final' : String(e.base.status ?? 'quotation');
  // A venda ganha o número de venda; com o número do orçamento na base, o update o manteria.
  if (e.converter) payload.invoice_no = '';
  // UC-V471: o digitado vence; vazio, a venda fechada segue com o que tem.
  if ((v.numero ?? '').trim()) payload.invoice_no = (v.numero ?? '').trim();
  payload.products = (criado.products as Record<string, unknown>[]).map((linha, i) => {
    const item = v.itens[i];
    const sellLineId = item?.sellLineId ?? null;
    return {
      ...linha,
      quantity: numeroParaEnvio(Number(linha.quantity)),
      // UC-V424/V425: o unitário guarda até 10 casas; `numeroParaEnvio` corta em 4 (é o da edição React).
      unit_price: unitarioParaEnvio(Number(linha.unit_price)),
      unit_price_inc_tax: unitarioParaEnvio(Number(linha.unit_price_inc_tax)),
      discount: numeroParaEnvio(Number(linha.discount)),
      line_discount_amount: numeroParaEnvio(Number(linha.line_discount_amount)),
      ...(sellLineId ? { transaction_sell_lines_id: sellLineId } : {}),
      ...(item && sellLineId ? linhaComoEstava(item, v.reaberta?.inicial.itens.find((l) => l.sellLineId === sellLineId)) : {}),
    };
  });
  payload.producao_linhas = v.itens.map((l) => producaoParaEnvio(l.producao));
  if (recebe) {
    // UC-V440: as linhas que o montarPayloadVenda já conferiu; sem `is_credit_sale` o update as grava.
    payload.payment = criado.payment;
    delete payload.is_credit_sale;
  } else {
    payload.is_credit_sale = 1;
  }
  if (e.versao) payload._versao = e.versao;
  if (e.refazerParcelas) payload.refazer_parcelas = e.refazerParcelas;
  return { ok: true, total: r.total, url: `/pos/${e.saleId}`, payload };
}
