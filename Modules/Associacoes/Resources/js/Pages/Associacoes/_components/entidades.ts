// Tipos e formatos de Plataforma · Entidades (ADR 0477 · US-ASSOC-030).
// A conta da prioridade, o nível e o alcance pelo MROSC vêm prontos do servidor
// (PrioridadeDaEntidade, PesquisaDeNivel, AlcanceMrosc): a tela só pinta.

export type Variante = 'success' | 'warning' | 'danger' | 'info' | 'neutral';

export interface ItemPrioridade { t: string; v: number }
export interface Prioridade { pontos: number; itens: ItemPrioridade[]; na_fila: boolean; motivo: string | null }
export interface Ambito { chave: string; rotulo: string; anos: number; pode: boolean; a_partir_de: string | null }
export interface Mrosc { abertura: string | null; aproximada: boolean; anos: number; ambitos: Ambito[]; resumo: string }

export interface EntidadeLinha {
  id: number;
  nome: string;
  sigla: string | null;
  uf: string | null;
  cidade: string | null;
  cnpj: string | null;
  abertura: string | null;
  status: string | null;
  tipo: string | null;
  verificacao: string | null;
  instagram: string | null;
  homens: boolean;
  lider: string | null;
  contato: 'respondeu' | 'enviada' | 'a contatar' | null;
  ultimo_contato: string | null;
  decisao: string | null;
  cliente: boolean;
  nivel: number | null;
  alcance: string | null;
  /** Sem abertura do CNPJ que o AlcanceMrosc entenda: a lista diz "sem data de abertura", não "ainda não". */
  sem_abertura: boolean;
  prioridade: Prioridade;
  posicao: number | null;
}

// Formato do `interno` de assoc_mapa, o mesmo que o Dossiê da entidade lê (ADR 0477 D1).
export interface Contato { data: string; canal: string; texto: string | null; resultado: string; por?: string; em?: string }
export interface Documento { id?: string; tipo: string | null; nome: string; em: string | null; validade: string | null; url?: string | null; por?: string }
export interface Oportunidade { id?: string; titulo: string; detalhe: string | null; situacao: string | null }
export interface ItemPesquisa { chave: string; rotulo: string; ok: boolean }
export interface NivelAvaliado { nivel: number; titulo: string; permite: string; feitos: number; total: number; completo: boolean; itens: ItemPesquisa[] }
export interface ResultadoPesquisa {
  nivel: number;
  feitos_nivel1: number;
  total_nivel1: number;
  faltam_para_proximo: number;
  proximo: number | null;
  niveis: NivelAvaliado[];
}

export interface EntidadeFicha extends EntidadeLinha {
  mrosc: Mrosc;
  candidatas: number;
  regiao: string | null;
  fonte: string | null;
  telefone: string | null;
  email: string | null;
  obs: string;
  contato_levantamento: string | null;
  proximo_passo: string | null;
  oportunidades: Oportunidade[];
  historico: Contato[];
  documentos: Documento[];
  pesquisa: {
    marcados: Record<string, boolean>;
    utilidade_publica: string;
    cadastro_estadual: string;
    recursos: string | null;
    quem_respondeu: string | null;
    data: string | null;
    resultado: ResultadoPesquisa;
  };
  ativacao: { associacao_id: number | null; ativada_em: string | null; empresa: number | null; compartilhar_diagnostico: boolean };
}

/** "2026-11-30" → "30/11/2026"; "2024-01" → "01/2024". */
export function dataBR(iso: string | null | undefined): string {
  if (!iso) return '—';
  const [a, m, d] = iso.slice(0, 10).split('-');
  if (d) return `${d}/${m}/${a}`;
  if (m) return `${m}/${a}`;
  return a ?? '—';
}

export function rotuloNivel(n: number | null): string {
  if (n === null) return 'A avaliar';
  return ['0 · sem documentos', '1 · apoio (MROSC)', '2 · atendimento SUS', '3 · CEBAS'][n] ?? String(n);
}

export function varianteContato(c: EntidadeLinha['contato']): Variante {
  if (c === 'respondeu') return 'success';
  if (c === 'enviada') return 'info';
  return 'neutral';
}

export function rotuloContato(c: EntidadeLinha['contato']): string {
  if (c === 'enviada') return 'mensagem enviada';
  return c ?? 'a contatar';
}

export function ondeFica(e: Pick<EntidadeLinha, 'cidade' | 'uf'>): string {
  return [e.cidade, e.uf].filter((x) => x && x.trim() && x.trim() !== '—').join('/') || '—';
}

export function nomeCurto(e: Pick<EntidadeLinha, 'sigla' | 'nome'>): string {
  return e.sigla?.trim() || e.nome;
}

/** Ordinal feminino para "1ª da lista". */
export const ordinal = (n: number) => `${n}ª`;
