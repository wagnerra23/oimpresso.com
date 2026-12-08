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

export const ACOES_PRONTUARIO: Record<string, string> = {
  perfil_salvo: 'salvou o perfil CRP',
  prontuario_visto: 'abriu o prontuário',
  registro_criado: 'gravou um registro privado',
  prontuario_exportado: 'exportou o prontuário para o paciente',
  autorizacao_concedida: 'autorizou outro psicólogo',
  autorizacao_revogada: 'revogou uma autorização',
  evolucao_publicada: 'publicou evolução para a equipe',
  escala_aplicada: 'aplicou uma escala',
  alerta_risco: 'gravou escala com item 9 do PHQ-9 positivo',
  documento_emitido: 'emitiu documento da Res. CFP 06/2019',
  acesso_negado: 'tentou abrir sem permissão',
};

// Datas no mesmo formato da Linha de cuidado (reuso, não cópia).
export { dataBR, quandoBR } from '@/Pages/LinhaCuidado/_components/tipos';
