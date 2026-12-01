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

/** 2026-12-01 → 01/12/2026 (sem fuso: a data já vem do servidor). */
export function dataBR(iso: string | null): string {
  if (!iso) return '—';
  const [a, m, d] = iso.slice(0, 10).split('-');
  return `${d}/${m}/${a}`;
}

/** Data e hora locais de um ISO 8601. */
export function quandoBR(iso: string): string {
  return new Date(iso).toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' });
}

/** Número com vírgula decimal e casas fixas (68,4 · 25,1). */
export function num(v: number | null | undefined, casas = 1): string {
  return v === null || v === undefined ? '—' : v.toLocaleString('pt-BR', { minimumFractionDigits: casas, maximumFractionDigits: casas });
}