// O que o servidor manda para a aba Desempenho (DesempenhoDaColecao::montar) e o atalho para a remarcação.
export interface Resumo {
  recebido: number;
  vendido: number;
  saldo: number;
  giro: number | null;
  receita: number;
  /** Nulos para quem não pode ver custo. */
  custo: number | null;
  margem: number | null;
  dias: number | null;
}
export interface ProdutoDaColecao extends Resumo { produto: number; nome: string; colecao: string; com_saldo: string }
export type Leitura = 'tamanho_cor' | 'tamanho' | 'cor';
export interface DadosDesempenho {
  total: Resumo;
  colecoes: (Resumo & { colecao: string; lojas: (Resumo & { loja: number; nome: string })[] })[];
  grade: Record<Leitura, (Resumo & { rotulo: string })[]>;
  mais_vendidos: ProdutoDaColecao[];
  encalhados: ProdutoDaColecao[];
  encalhados_total: number;
}

const MAX_NO_ATALHO = 200; // RemarcacaoController::MAX_PRODUTOS

/** A remarcação já filtrada nas peças escolhidas (e na coleção, quando o relatório está numa só). */
export function urlDaRemarcacao(base: string, produtos: ProdutoDaColecao[]): string {
  const colecoes = [...new Set(produtos.map((p) => p.colecao))];
  const q = new URLSearchParams();
  if (colecoes.length === 1 && colecoes[0]) q.set('colecao', colecoes[0]);
  q.set('produtos', produtos.slice(0, MAX_NO_ATALHO).map((p) => p.produto).join(','));
  return `${base}?${q.toString()}`;
}
