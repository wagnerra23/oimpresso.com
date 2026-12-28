// PurchaseReturn · tipos da expedição e do acerto no Financeiro da devolução de compra (onda 7 do
// roteiro Devolução V3.2, "Compras: expedição e conta a pagar"). Fora dos componentes para o Fast
// Refresh (react-refresh/only-export-components).
//
// Paridade: DevolucaoCompraController::expedicaoDaTela (registro) e ConsultaDevolucoesCompra::detalhe
// (`expedicao` e `financeiro` da gaveta). REGRA MESTRE: a tela não calcula valor; os números chegam
// também em texto, e as opções e os bloqueios vêm do servidor, que confere de novo ao concluir.

export type OpcaoAcerto = 'abater' | 'receber' | 'credito';

export interface ParcelaDaCompra {
  titulo_id: number;
  numero: string;
  vencimento: string;
  vencimento_texto: string;
  valor: number;
  aberto: number;
  aberto_texto: string;
  status: string;
}

/** FinanceiroDaDevolucaoCompra::situacao, com os textos do controller. */
export interface SituacaoAcerto {
  /** A empresa ligou a regra: "abater" já desconta da conta da compra, sem agrupar à mão. */
  abate_na_hora?: boolean;
  opcoes: { valor: OpcaoAcerto; rotulo: string; descricao: string; bloqueio: string | null }[];
  padrao: OpcaoAcerto | null;
  parcelas: ParcelaDaCompra[];
  em_aberto: number;
  em_aberto_texto: string;
  financeiro: boolean;
  saldo_fornecedor: number;
  saldo_fornecedor_texto: string;
  formas_receber: { valor: string; rotulo: string }[];
}

/** DevolucaoCompraController::expedicaoDaTela. Null com a chave da onda 7 desligada. */
export interface ExpedicaoDaTela {
  modo: 'nota' | 'conclusao' | null;
  texto: string;
  local_padrao: number;
  locais: { id: number; nome: string }[];
  /** Frete lançado na compra; null quando não há. */
  frete_texto: string | null;
  financeiro: SituacaoAcerto;
}

export interface EscolhaAcerto {
  opcao: OpcaoAcerto | null;
  forma: string;
  vencimento: string;
}

/** ExpedicaoDaDevolucaoCompra::resumo (gaveta). */
export interface ExpedicaoNaGaveta {
  /** 'manual': a saída foi registrada à mão (nota emitida fora daqui, ou sem nota). */
  modo: 'nota' | 'manual' | 'conclusao' | 'conclusao_antiga';
  saiu: boolean;
  expedida_em: string | null;
  texto: string;
  locais: string[];
  /** Devolução cancelada: nada sai nem está a expedir. */
  cancelada: boolean;
  /** A expedir, sem NF-e valendo e com permissão de editar compra. */
  pode_registrar_saida: boolean;
}

/** FinanceiroDaDevolucaoCompra::resumo + textos (gaveta). */
export interface AcertoNaGaveta {
  opcao: OpcaoAcerto;
  rotulo: string;
  aplicada: boolean;
  desfeita: boolean;
  /** Compra com NF-e: o acerto só é lançado quando a mercadoria sai. */
  aguardando: boolean;
  valor: number;
  valor_texto: string;
  forma: string | null;
  vencimento: string | null;
  vencimento_texto: string | null;
  titulo: {
    id: number;
    numero: string;
    vencimento: string;
    vencimento_texto: string | null;
    valor: number;
    valor_texto: string;
    aberto: number;
    aberto_texto: string;
    status: string;
  } | null;
  agrupar_com: string[];
  agrupamento: { numero: string; saldo: number; saldo_texto: string; titulo_numero: string | null } | null;
  /** Por que o abatimento não saiu sozinho. */
  pendente?: string | null;
}

export function escolhaInicialAcerto(s: SituacaoAcerto | null | undefined): EscolhaAcerto {
  return { opcao: s?.padrao ?? null, forma: 'pix', vencimento: '' };
}

/** A escolha está completa para concluir? (o servidor confere de novo) */
export function acertoCompleto(e: EscolhaAcerto): boolean {
  if (e.opcao === null) return false;
  if (e.opcao === 'receber') return e.forma !== '' && /^\d{4}-\d{2}-\d{2}$/.test(e.vencimento);
  return true;
}
