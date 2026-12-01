// Tipos e rótulos compartilhados das telas do Psicologia (ADR 0461 · US-PSI-001/002/003).

export interface Perfil {
  crp: string;
  uf: string;
  nome: string;
}

export interface CasoLinha {
  plano_id: number;
  paciente: string;
  titulo: string;
  situacao: string;
  vinculo: 'equipe' | 'autorizado';
  meus_registros: number;
  ultimo_atendimento: string | null;
}

export interface CasoDetalhe {
  plano_id: number;
  paciente: string;
  titulo: string;
  situacao: string;
  inicio: string;
}

export interface RegistroPrivado {
  id: number;
  tipo: string;
  atendido_em: string;
  conteudo: string;
  autor: string;
  inscricao: string;
  meu: boolean;
  retifica_id: number | null;
  retificado: boolean;
  guardar_ate: string;
  gravado_em: string;
}

export interface EvolucaoPublicada {
  id: number;
  texto: string;
  autor: string;
  inscricao: string;
  publicada_em: string;
}

export interface AutorizacaoVigente {
  id: number;
  psicologo: string;
  inscricao: string;
  concedida_em: string;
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

export const ACOES_LOG: Record<string, string> = {
  perfil_salvo: 'salvou o perfil CRP',
  prontuario_visto: 'abriu o prontuário',
  registro_criado: 'gravou um registro privado',
  prontuario_exportado: 'exportou o prontuário para o paciente',
  autorizacao_concedida: 'autorizou outro psicólogo',
  autorizacao_revogada: 'revogou uma autorização',
  evolucao_publicada: 'publicou evolução para a equipe',
  acesso_negado: 'tentou abrir sem permissão',
};

/** AAAA-MM-DD → DD/MM/AAAA, sem fuso do navegador. */
export const dataBR = (d: string | null | undefined) => (d ? `${d.slice(8, 10)}/${d.slice(5, 7)}/${d.slice(0, 4)}` : '—');

/** ISO com hora → DD/MM HH:MM no horário de Brasília. */
export const quandoBR = (iso: string) =>
  new Intl.DateTimeFormat('pt-BR', { timeZone: 'America/Sao_Paulo', day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' }).format(new Date(iso));