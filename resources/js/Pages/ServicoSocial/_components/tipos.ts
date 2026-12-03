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
  rascunho_ia_gerado: 'pediu um rascunho à Jana',
  rascunho_ia_usado: 'levou o rascunho da Jana para a seção',
  rascunho_ia_revisado: 'revisou o texto da Jana',
  rascunho_ia_descartado: 'descartou o rascunho da Jana',
  laudo_pronto_avisado: 'avisou o paciente que o laudo ficou pronto',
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
  /** Texto da Jana ainda sem o "Revisei" — quem não é da seção não recebe o texto (E1-04). */
  aguarda_revisao_ia?: boolean;
  documento: string | null;
  assinatura: AssinaturaTela | null;
}

export interface EventoLog {
  id: number;
  acao: string;
  quem: string;
  quando: string;
}

/** E1-04 (ADR 0478): o rascunho da Jana que vale numa seção. */
export interface RascunhoTela {
  id: number;
  situacao: 'pendente' | 'em_revisao' | 'revisado';
  texto: string;
  fontes: string[];
  gerado_em: string | null;
  revisado_em: string | null;
}

/** E1-05 (ADR 0478): estado de cada seção e da conclusão. */
export interface EstadoLaudoTela {
  secoes: { secao_id: number; profissao: string; rotulo: string; estado: 'a_fazer' | 'rascunho_ia' | 'em_revisao' | 'escrevendo' | 'assinada'; rotulo_estado: string }[];
  assinadas: number;
  total: number;
  conclusao: { estado: 'aguardando_secoes' | 'em_assinatura' | 'concluido'; assinaram: number; total: number };
  pronto: boolean;
}

export interface JanaTela {
  rascunhos: Record<number, RascunhoTela>;
  estado: EstadoLaudoTela;
  autorizado: boolean;
}
