// Tipos e rótulos compartilhados do EducacaoFisica (US-EF-001/002/003 · ADR 0461 · Res. CONFEF 542/2024).
// Os códigos são os do servidor; o rótulo das modalidades vem em `modalidades` (config).

export type Variante = 'success' | 'warning' | 'danger' | 'info' | 'neutral';

export interface Modalidade {
  modalidade: string;
  rotulo: string;
}

export interface PacienteEf {
  plano_id: number;
  paciente: string;
  linha: string;
  situacao: string;
  passagem: boolean;
  modalidade: string | null;
  volume_min: number | null;
  nivel: number | null;
  valido_ate: string | null;
  vencido: boolean;
}

export interface PlanoCuidado {
  id: number;
  titulo: string;
  linha: string;
  paciente: string;
  situacao: string;
  inicio: string;
}

export interface PerfilConselho {
  papel: string | null;
  conselho: string | null;
  registro: string | null;
  uf: string | null;
  pode_prescrever: boolean;
  modalidades: string[];
}

export interface PassagemFisio {
  id: number;
  resumo_alta: string;
  restricoes: string[];
  encaminhamento_nome: string;
  fisio_assinado_em: string | null;
  recebido_por: string;
  em: string;
}

export interface PlanoIndividual {
  id: number;
  substitui_id: number | null;
  modalidade: string;
  objetivo: string;
  frequencia_semanal: number;
  volume_min: number;
  nivel: number;
  borg_alvo_min: number;
  borg_alvo_max: number;
  dor_base: number;
  a_distancia: boolean;
  valido_ate: string | null;
  vencido: boolean;
  termo_canal: string;
  termo_versao: string;
  assinado_por: string;
  conselho: string;
  assinado_em: string;
  assinatura_confere: boolean;
}

export interface Dose {
  volume_min: number;
  nivel: number;
}

export interface AjusteDose {
  id: number;
  dor_base: number;
  dor_24h: number;
  borg: number;
  regra: string;
  volume_de: number;
  volume_para: number;
  nivel_de: number;
  nivel_para: number;
  decisao: string;
  nota: string | null;
  autor: string;
  em: string;
}

export interface Sugestao {
  regra: string;
  versao: string;
  texto: string;
  volume_de: number;
  volume_para: number;
  nivel_de: number;
  nivel_para: number;
}

export const REGRAS: Record<string, string> = {
  subir_volume: '+10% de volume',
  voltar_nivel: 'Volta um nível',
  manter: 'Manter',
};

export const VARIANTE_REGRA: Record<string, Variante> = {
  subir_volume: 'success',
  voltar_nivel: 'warning',
  manter: 'neutral',
};

export const CANAIS_TERMO: Record<string, string> = {
  presencial: 'Presencial',
  app: 'Pelo app',
};

// Datas: reusa os formatadores do LinhaCuidado (módulo de que o EducacaoFisica depende).
export { dataBR, quandoBR } from '@/Pages/LinhaCuidado/_components/tipos';

/** Rótulo da modalidade pelo código; desconhecido → o próprio código. */
export function rotuloModalidade(lista: Modalidade[], codigo: string | null): string {
  if (codigo === null) return '—';
  return lista.find((m) => m.modalidade === codigo)?.rotulo ?? codigo;
}
