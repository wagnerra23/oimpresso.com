import { formatDecimalPtBR } from '@/Lib/numberPtBR';

// Tipos e rótulos compartilhados do Nutricao (US-NUT-001/002 · ADR 0461 · Res. CFN 594/2017).
// Os códigos são os do servidor; o rótulo das partes do prontuário vem em `tipos` (config).

export type Variante = 'success' | 'warning' | 'danger' | 'info' | 'neutral';

export interface PacienteNutricao {
  plano_id: number;
  paciente: string;
  linha: string;
  situacao: string;
  registros: number;
  ultimo_registro: string | null;
  peso: number | null;
  imc: number | null;
}

export interface PlanoNutricao {
  id: number;
  titulo: string;
  linha: string;
  paciente: string;
  situacao: string;
  inicio: string;
}

export interface PerfilCrn {
  conselho: string | null;
  registro: string | null;
  uf: string | null;
  pode_escrever: boolean;
}

export interface TipoRegistro {
  tipo: string;
  rotulo: string;
}

export interface RegistroProntuario {
  id: number;
  tipo: string;
  texto: string;
  retifica_id: number | null;
  autor: string;
  crn: string;
  em: string;
  /** O usuário logado escreveu este registro (só o autor assina). */
  meu: boolean;
  /** Assinatura ICP-Brasil do registro (ADR 0472 · US-LC-018). */
  assinatura: { situacao: 'sem_assinatura' | 'valida' | 'invalidada'; versao: number | null };
}

export interface Medida {
  id: number;
  medido_em: string;
  peso_kg: number;
  altura_cm: number;
  cintura_cm: number | null;
  imc: number;
  faixa_imc: string;
  observacao: string | null;
}

export const FAIXAS_IMC: Record<string, string> = {
  baixo_peso: 'Baixo peso',
  eutrofia: 'Eutrofia',
  sobrepeso: 'Sobrepeso',
  obesidade: 'Obesidade',
};

export const VARIANTE_IMC: Record<string, Variante> = {
  baixo_peso: 'warning',
  eutrofia: 'success',
  sobrepeso: 'warning',
  obesidade: 'danger',
};

export const VARIANTE_TIPO: Record<string, Variante> = {
  anamnese: 'neutral',
  diagnostico: 'info',
  conduta: 'success',
  evolucao: 'neutral',
};

// Datas: reusa os formatadores do LinhaCuidado (módulo de que o Nutricao depende).
export { dataBR, quandoBR } from '@/Pages/LinhaCuidado/_components/tipos';

/** Medida com 1 casa e vírgula (68,4 · 25,1), sobre o formatador canônico. Nulo → "—". */
export function decimal1(v: number | null | undefined): string {
  return v === null || v === undefined ? '—' : formatDecimalPtBR(v, 1);
}