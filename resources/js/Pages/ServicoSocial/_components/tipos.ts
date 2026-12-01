// Tipos e rótulos compartilhados do ServicoSocial (US-SS-001/002/003 · ADR 0461).

export type Variante = 'success' | 'warning' | 'danger' | 'info' | 'neutral';

export const SITUACOES_LAUDO: Record<string, string> = {
  em_secoes: 'Seções em andamento',
  em_conclusao: 'Conclusão conjunta',
  concluido: 'Concluído',
};

export const VARIANTE_LAUDO: Record<string, Variante> = {
  em_secoes: 'warning',
  em_conclusao: 'info',
  concluido: 'success',
};

export const ACOES_AUDITORIA: Record<string, string> = {
  laudo_criado: 'iniciou o laudo',
  laudo_visto: 'abriu o laudo',
  secao_salva: 'salvou uma seção',
  secao_assinada: 'assinou uma seção',
  conclusao_salva: 'salvou a conclusão',
  conclusao_assinada: 'assinou a conclusão',
  assinatura_recusada: 'teve uma assinatura recusada',
};

export interface LinhaLaudo {
  id: number;
  paciente: string;
  plano: string;
  situacao: string;
  secoes_assinadas: number;
  secoes_total: number;
  criado_em: string | null;
}

export interface PlanoResumo {
  id: number;
  titulo: string;
  paciente: string;
}

export interface Profissao {
  profissao: string;
  rotulo: string;
  conselho: string;
  obrigatoria: boolean;
}

export interface PerfilCress {
  id: number;
  user_id: number;
  nome: string;
  cress: string;
  situacao: 'ativo' | 'desligado';
  desligado_em: string | null;
}

export interface Opcao {
  id: number;
  nome: string;
}

export interface ResumoModulo {
  titulo: string;
  referencia: string;
  itens: { rotulo: string; valor: string }[];
}

export interface AssinaturaTela {
  nome: string;
  conselho: string;
  titular: string;
  cadeia_verificada: boolean;
  hash: string;
  em: string | null;
}

export interface SecaoLaudo {
  id: number;
  profissao: string;
  rotulo: string;
  conselho: string;
  obrigatoria: boolean;
  fonte: 'modulo' | 'texto_livre';
  tem_profissional: boolean;
  texto: string;
  dados_modulo: ResumoModulo | null;
  editado_em: string | null;
  pode_editar: boolean;
  documento: string | null;
  assinatura: AssinaturaTela | null;
}

export interface EventoLog {
  id: number;
  acao: string;
  quem: string;
  quando: string;
}

/** ISO com hora → DD/MM/AAAA HH:MM no horário de Brasília. */
export const quandoBR = (iso: string | null | undefined) =>
  iso
    ? new Intl.DateTimeFormat('pt-BR', { timeZone: 'America/Sao_Paulo', day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' }).format(new Date(iso))
    : '—';
