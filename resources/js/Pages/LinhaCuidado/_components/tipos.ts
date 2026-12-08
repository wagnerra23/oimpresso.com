// Tipos e rótulos compartilhados do LinhaCuidado (US-LC-001/002/004 · ADR 0461).
// Situações seguem o FHIR CarePlan e o FHIR Goal; os códigos são os do servidor.

export type Variante = 'success' | 'warning' | 'danger' | 'info' | 'neutral';

export const SITUACOES_PLANO: Record<string, string> = {
  rascunho: 'Rascunho',
  ativo: 'Ativo',
  pausado: 'Pausado',
  concluido: 'Concluído',
  cancelado: 'Cancelado',
};

export const VARIANTE_PLANO: Record<string, Variante> = {
  rascunho: 'neutral',
  ativo: 'success',
  pausado: 'warning',
  concluido: 'info',
  cancelado: 'neutral',
};

export const SITUACOES_META: Record<string, string> = {
  proposta: 'Proposta',
  em_andamento: 'Em andamento',
  alcancada: 'Alcançada',
  nao_alcancada: 'Não alcançada',
  cancelada: 'Cancelada',
};

export const VARIANTE_META: Record<string, Variante> = {
  proposta: 'neutral',
  em_andamento: 'info',
  alcancada: 'success',
  nao_alcancada: 'warning',
  cancelada: 'neutral',
};

export const ACOES_LOG: Record<string, string> = {
  plano_visto: 'abriu o plano',
  plano_criado: 'criou o plano',
  plano_alterado: 'alterou o plano',
  membro_incluido: 'incluiu um membro na equipe',
  membro_saiu: 'tirou um membro da equipe',
  coordenador_definido: 'definiu o coordenador do caso',
  meta_criada: 'incluiu uma meta',
  meta_alterada: 'alterou uma meta',
  dossie_visto: 'abriu o dossiê do paciente',
  resposta_registrada: 'registrou um instrumento no marco',
  evolucao_publicada: 'publicou uma evolução',
  consentimento_registrado: 'registrou o consentimento do paciente',
  consentimento_revogado: 'revogou o consentimento do paciente',
  mural_mensagem: 'escreveu no mural do caso',
  trilha_licao_concluida: 'marcou uma lição da trilha de dor',
};

export interface LinhaPlano {
  id: number;
  titulo: string;
  paciente: string;
  /** PR U1: abre a ficha única do associado no espaço da associação. */
  paciente_id?: number;
  linha: string;
  situacao: string;
  inicio: string;
  coordenador: string | null;
  profissionais: number;
  metas_abertas: number;
}

export interface PlanoDetalhe {
  id: number;
  fhir_id: string;
  titulo: string;
  linha: string;
  paciente: string;
  situacao: string;
  inicio: string;
  fim: string | null;
}

export interface MembroEquipe {
  id: number;
  tipo: 'profissional' | 'paciente' | 'cuidador';
  papel: string;
  papel_rotulo: string;
  nome: string;
  conselho: string | null;
  registro: string | null;
  uf: string | null;
  coordenador: boolean;
  entrou_em: string;
  saiu_em: string | null;
}

export interface MetaPlano {
  id: number;
  descricao: string;
  prazo: string;
  situacao: string;
  responsavel_id: number;
  pode_alterar: boolean;
}

export interface Papel {
  papel: string;
  rotulo: string;
  conselho: string | null;
}

export interface Opcao {
  id: number;
  nome: string;
}

export interface EventoLog {
  id: number;
  acao: string;
  quem: string;
  quando: string;
}

/** AAAA-MM-DD → DD/MM/AAAA, sem fuso do navegador. */
export const dataBR = (d: string | null | undefined) => (d ? `${d.slice(8, 10)}/${d.slice(5, 7)}/${d.slice(0, 4)}` : '—');

/** ISO com hora → DD/MM HH:MM no horário de Brasília. */
export const quandoBR = (iso: string) =>
  new Intl.DateTimeFormat('pt-BR', { timeZone: 'America/Sao_Paulo', day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' }).format(new Date(iso));

/** Rótulo dos marcos da agenda de instrumentos (basal, 4, 8 e 12 semanas). */
export const ROTULO_MARCO: Record<string, string> = { basal: 'Basal', s4: '4 semanas', s8: '8 semanas', s12: '12 semanas' };
