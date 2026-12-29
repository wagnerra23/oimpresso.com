// O que GET /oficina-auto/ordens-servico/{id}/recursos devolve. Cada bloco só vem com a função dele ligada.

export type Recurso =
  | 'controle' | 'venda' | 'orcamento' | 'pecas' | 'entrega' | 'garantia'
  | 'equipe' | 'cobranca' | 'frota' | 'unidades' | 'acompanhamento' | 'automacao' | 'ia' | 'casco_fornecedor';

type Dinheiro = number | string | null;

export interface FichaDaOs {
  location_id: number | null;
  consultor_id: number | null;
  objetos_deixados: string | null;
  horimetro: number | string | null;
  pedido_cliente: string | null;
  deixado_por: string | null;
  retirado_por: string | null;
  retirada_autorizada_por: string | null;
  desconto_valor: Dinheiro;
  desconto_motivo: string | null;
  seguradora_id: number | null;
  franquia: Dinheiro;
  taxa_cartao_pct: number | string | null;
  qualidade_por: number | null;
  qualidade_em: string | null;
  pronto_avisado_em: string | null;
  socorro_local: string | null;
  socorro_km: number | string | null;
  socorro_saida: string | null;
  socorro_chegada: string | null;
}

export interface FichaDoItem {
  origem: 'estoque' | 'encomenda' | 'cliente' | null;
  condicao: 'original' | 'paralela' | 'recondicionada' | 'usada' | null;
  seguranca: boolean | number | null;
  fornecedor_id: number | null;
  custo_previsto: Dinheiro;
  custo: Dinheiro;
  previsto_para: string | null;
  recebido_em: string | null;
  mecanico_id: number | null;
  minutos_previstos: number | null;
  garantia_dias: number | null;
  garantia_km: number | null;
  casco_valor: Dinheiro;
  casco_devolvido_em: string | null;
  peca_velha: 'entregue' | 'dispensada' | 'casco' | 'descarte' | null;
  retirada_por: number | null;
  retirada_em: string | null;
  posicao: string | null;
  numero_serie: string | null;
  reservado_qtd: number | string | null;
  cobrado_em: number | null;
  defeito_em: string | null;
}

export interface EventoDaOs {
  id: number;
  tipo: string;
  dados: Record<string, unknown>;
  user_id: number | null;
  created_at: string;
}

export interface Tempo { item: number; previsto: number; feito: number; estourou: boolean; rodando: boolean }

export interface Lucro {
  receita: number; pecas: number; terceiros: number; mao_de_obra: number; cartao: number; comissao: number;
  recuperado: number; lucro: number; margem_pct: number | null; sem_custo: string[]; /** Parte de `pecas`: o casco que o fornecedor não aceitou. */ casco_recusado?: number; falta_na_mao_de_obra?: 'equipe' | 'custo' | 'tempo' | null;
}

export interface Plano {
  id: number; descricao: string; a_cada_km: number | null; a_cada_dias: number | null; a_cada_horas: number | null;
  ultimo_km: number | null; ultima_data: string | null; ultimas_horas: number | string | null;
}

export interface RecursosDaOs {
  recursos: Recurso[];
  gerente: boolean;
  fechada: boolean;
  eu: number;
  ve_valores: boolean;
  cliente_id: number | null;
  versao: string;
  padrao_garantia_dias: number;
  ficha: FichaDaOs;
  itens: Array<{ id: number; ficha: FichaDoItem }>;
  eventos: EventoDaOs[];
  andamento: Array<{ item: number; user_id: number; inicio: string }>;
  nomes: { pessoas: Record<string, string>; contatos: Record<string, string>; unidade: string | null };
  faltas?: Array<{ item: number; descricao: string; faltou: number }>;
  lucro?: Lucro | null;
  garantias?: Array<{ item: number; descricao: string; dias: number; ate: string | null; ate_km: number | null; vigente: boolean }>;
  tempos?: Tempo[];
  planos?: Plano[];
  /** Esta OS é o retorno de outra. */
  retorno_de?: { os: number; tipo: string } | null;
  contestada?: boolean;
  aprovacao?: 'dispensada' | 'pendente' | 'aprovada' | 'sem_contrato' | 'sem_limite';
  parada?: { aprovacao: number; peca: number; box: number };
  recusados?: Array<{ id: number; descricao: string; valor_total: Dinheiro; seguranca: boolean | number; created_at: string; ciencia_de: string | null }>;
  falta_receber?: number | null;
}

export const sim = (v: unknown): boolean => v === true || v === 1 || v === '1';

export const reais = (v: number | string | null | undefined): string =>
  (Number(v) || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

/** "2026-12-28" ou "2026-12-28 10:00:00" vira "28/12/2026"; sem depender do fuso do navegador. */
export function dia(v: string | null | undefined): string {
  const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(v ?? '');
  return m ? `${m[3]}/${m[2]}/${m[1]}` : '';
}

/** "2026-12-28 10:05:00" (hora do servidor) vira "28/12 às 10:05". */
export function diaHora(v: string | null | undefined): string {
  const m = /^\d{4}-(\d{2})-(\d{2})[ T](\d{2}:\d{2})/.exec(v ?? '');
  return m ? `${m[2]}/${m[1]} às ${m[3]}` : dia(v);
}

export function duracao(minutos: number): string {
  const h = Math.floor(minutos / 60);
  const m = Math.round(minutos % 60);
  return h === 0 ? `${m} min` : m === 0 ? `${h} h` : `${h} h ${m} min`;
}
