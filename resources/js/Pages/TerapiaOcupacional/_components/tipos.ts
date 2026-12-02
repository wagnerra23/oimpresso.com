import { formatDecimalPtBR } from '@/Lib/numberPtBR';

// Tipos e rótulos compartilhados do TerapiaOcupacional (US-TO-001/002/003 · ADR 0461 · Res. COFFITO 415/2012).
// Os códigos são os do servidor; rótulos das partes do prontuário e dos instrumentos vêm nas props.

export type Variante = 'success' | 'warning' | 'danger' | 'info' | 'neutral';

export interface PacienteTo {
  plano_id: number;
  paciente: string;
  linha: string;
  situacao: string;
  registros: number;
  ultimo_registro: string | null;
  aplicacoes: number;
  whodas_percentual: number | null;
  whodas_em: string | null;
}

export interface PlanoTo {
  id: number;
  titulo: string;
  linha: string;
  paciente: string;
  situacao: string;
  inicio: string;
}

export interface PerfilCrefito {
  conselho: string | null;
  registro: string | null;
  uf: string | null;
  pode_escrever: boolean;
}

export interface TipoRegistro {
  tipo: string;
  rotulo: string;
}

export interface RegistroTo {
  id: number;
  tipo: string;
  texto: string;
  modalidade?: string;
  retifica_id: number | null;
  autor: string;
  crefito: string;
  assinatura: string;
  assinatura_confere: boolean;
  guardar_ate: string;
  em: string;
}

export interface ItemInstrumento {
  codigo: string;
  dominio: string;
  rotulo: string;
  valores: number[];
  cif: string;
  so_quem_trabalha: boolean;
}

export interface Instrumento {
  codigo: string;
  rotulo: string;
  maior_e_pior: boolean;
  itens: ItemInstrumento[];
}

export interface DominioDetalhe {
  soma: number;
  n: number;
  percentual: number;
}

export interface AplicacaoTo {
  id: number;
  instrumento: string;
  aplicado_em: string;
  momento: string | null;
  trabalha: boolean | null;
  escore: number;
  minimo: number;
  maximo: number;
  percentual: number;
  detalhe: Record<string, DominioDetalhe>;
  autor: string;
}

export interface PontoSerie {
  aplicacao_id: number;
  data: string;
  momento: string | null;
  instrumento: string;
  recorte: string;
  soma: number;
  minimo: number;
  maximo: number;
  percentual: number;
  maior_e_pior: boolean;
}

export interface CodigoCif {
  codigo: string;
  titulo: string;
  itens: string[];
  ultima: { data: string; valor: number; instrumento: string } | null;
}

export interface DominioLaudo {
  dominio: string;
  rotulo: string;
  serie: PontoSerie[];
  cif: CodigoCif[];
}

export interface SecaoFuncional {
  titulo: string;
  referencia: string;
  itens: { rotulo: string; valor: string }[];
  dominios: DominioLaudo[];
  aviso: string;
}

export const ROTULO_INSTRUMENTO: Record<string, string> = {
  whodas12: 'WHODAS 2.0 (12 itens)',
  whodas36: 'WHODAS 2.0 (36 itens)',
  barthel: 'Índice de Barthel',
  lawton: 'Escala de Lawton',
};

export const DOMINIOS_WHODAS: Record<string, string> = {
  D1: 'Cognição',
  D2: 'Mobilidade',
  D3: 'Autocuidado',
  D4: 'Relações',
  D5: 'Atividades de vida',
  D6: 'Participação',
};

export const VARIANTE_REGISTRO_TO: Record<string, Variante> = {
  perfil_ocupacional: 'neutral',
  diagnostico: 'info',
  prognostico: 'info',
  evolucao: 'success',
};

// Datas: reusa os formatadores do LinhaCuidado (módulo de que o TerapiaOcupacional depende).
export { dataBR, quandoBR } from '@/Pages/LinhaCuidado/_components/tipos';

/** Percentual com 1 casa e vírgula (37,5 %), sobre o formatador canônico. Nulo → "—". */
export function pct(v: number | null | undefined): string {
  return v === null || v === undefined ? '—' : `${formatDecimalPtBR(v, 1)} %`;
}

/** Escore inteiro (soma dos itens). Nulo → "—". */
export function inteiro(v: number | null | undefined): string {
  return v === null || v === undefined ? '—' : formatDecimalPtBR(v, 0);
}