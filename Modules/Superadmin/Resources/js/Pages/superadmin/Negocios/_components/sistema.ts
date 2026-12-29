// Tipos e textos de Office × online, sem componente (regra react-refresh/only-export-components).

import { plural } from '../../_components/assinatura';

export type Sistema = 'office' | 'online';

/** Dias desde o último sinal; `null` = nunca. */
export interface Sinal {
  em_uso: boolean;
  conferir: boolean;
  programa: number | null;
  venda: number | null;
}

export interface Maquinas {
  total: number;
  versao: string | null;
}

export interface Pessoas {
  tipo: 'associacao' | 'clinica';
  total: number;
}

export function ha(dias: number): string {
  if (dias === 0) return 'hoje';
  if (dias === 1) return 'ontem';
  return dias < 60 ? `há ${dias} dias` : `há ${Math.round(dias / 30)} meses`;
}

/** O que aparece embaixo da situação de uso. Sinal do outro sistema só entra quando existe. */
export function linhasDeUso(sistema: Sistema, s: Sinal): string[] {
  const linhas: string[] = [];
  if (sistema === 'office' || s.programa !== null) linhas.push(`Programa: ${s.programa === null ? 'nunca abriu' : ha(s.programa)}`);
  if (sistema === 'online' || s.venda !== null) linhas.push(`Venda online: ${s.venda === null ? 'nenhuma' : ha(s.venda)}`);
  return linhas;
}

export const maquinasEVersao = (m: Maquinas) =>
  m.total === 0 ? 'Nenhuma máquina' : plural(m.total, 'máquina', 'máquinas') + (m.versao ? `, versão ${m.versao}` : '');

export function textoDePessoas(p: Pessoas): string {
  return p.tipo === 'clinica' ? plural(p.total, 'paciente', 'pacientes') : plural(p.total, 'associado ativo', 'associados ativos');
}
