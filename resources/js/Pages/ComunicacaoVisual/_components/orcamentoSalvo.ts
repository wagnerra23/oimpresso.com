import type { CombinadoDoOrcamento } from './AcoesDoOrcamento';

/** Quem já deu a aprovação interna (US-COMVIS-044). `eu` = quem está usando a tela. */
export interface Aprovacao { papel: string; nome: string; eu: boolean }

/** Linha da lista "Orçamentos salvos" (OrcamentoController::recentes). */
export interface OrcamentoResumo {
  id: number;
  numero: string;
  status: string;
  total: number;
  data_emissao: string | null;
  itens: number;
  os: string | null;
  os_id?: number | null;
  /** Nome do cliente, ou de quem pediu pela internet. */
  cliente?: string | null;
  opcao?: string | null;
  /** US-COMVIS-043 e 044: só com a função ligada. */
  faltam_aprovar?: string[];
  aprovaram?: Aprovacao[];
  combinado?: CombinadoDoOrcamento | null;
  pela_internet?: boolean;
  motivo_perda?: string | null;
  empenho_id?: number | null;
  contato_id?: number | null;
}

/** Status em que o orçamento reaberto ainda grava (espelha OrcamentoController::EDITAVEIS). */
export const EDITAVEIS = ['rascunho', 'enviado'];
export const STATUS_LABEL: Record<string, string> = {
  rascunho: 'Rascunho',
  enviado: 'Enviado',
  aprovado: 'Aprovado',
  recusado: 'Recusado',
  expirado: 'Expirado',
  substituido: 'Trocado por versão nova',
};

const maiuscula = (t: string) => t.charAt(0).toUpperCase() + t.slice(1);
/** "Comercial: aprovado por Ana." */
export const quemAprovou = (feitas: Aprovacao[]) => feitas.map((a) => `${maiuscula(a.papel)}: aprovado por ${a.eu ? 'você' : a.nome}.`).join(' ');
/** "Falta a aprovação do comercial e do financeiro"; depois da primeira, lembra que é de outra pessoa. */
export const faltaAprovar = (faltam: string[], feitas: Aprovacao[] = []) =>
  faltam.length === 0 ? null : `Falta a aprovação do ${faltam.join(' e do ')}${feitas.length > 0 ? ', de outra pessoa' : ''}`;
