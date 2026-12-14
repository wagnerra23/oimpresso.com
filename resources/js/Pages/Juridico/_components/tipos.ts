// Tipos compartilhados do Juridico (US-JURIDICO-001..005 · ADR 0461). Os códigos são os do servidor; os
// rótulos vêm nas props. Nada aqui calcula valor de benefício: o tempo do CNIS é só a soma de dias.

export interface Opcao {
  valor: string;
  rotulo: string;
}

export interface CasoDaCaixa {
  id: number;
  associado: string;
  tipo: string;
  situacao: string;
  autorizado_em: string;
  escopo: string[];
  proximo_prazo: string | null;
  proximo_prazo_descricao: string | null;
  prazo_alerta: boolean;
}

export interface PerfilOab {
  oab_numero: string;
  oab_uf: string;
}

export interface CasoJuridico {
  id: number;
  associado: string;
  tipo: string;
  situacao: string;
  autorizado_em: string;
  meio: string;
  finalidade: string;
  escopo: string[];
  /** Resultado do caso encerrado (US-JURIDICO-008). */
  resultado?: string | null;
  /** O associado pediu no app o aviso das datas pelo WhatsApp (US-JURIDICO-007). */
  aviso_pedido?: boolean;
}

export interface VinculoCnis {
  seq: number;
  nit: string;
  codigo_emp: string | null;
  origem: string;
  tipo: string;
  inicio: string;
  fim: string | null;
  ultima_remuneracao: string | null;
  indicadores: string[];
  pendente: boolean;
  sem_data_fim: boolean;
  beneficio: boolean;
  dias: number;
}

export interface ResumoCnis {
  referencia: string;
  vinculos: number;
  beneficios: number;
  pendencias: number;
  sem_data_fim: number;
  nao_lidas: number;
  dias: number;
  concomitancia_dias: number;
  anos: number;
  meses: number;
  dias_resto: number;
}

export interface ParteDoDossie {
  rotulo: string;
  disponivel: boolean;
  itens: Array<Record<string, unknown>>;
}

export interface CampoDoModelo {
  campo: string;
  rotulo: string;
}

export interface ModeloJuridico {
  valor: string;
  rotulo: string;
  campos: CampoDoModelo[];
  /** Peça do caso (requerimento, recurso, petição · US-JURIDICO-010): só o advogado assina. */
  peca?: boolean;
  /** Rascunho com o que o advogado já pode ver no caso; ele revisa cada campo antes de gerar. */
  sugestao?: Record<string, string>;
}

export interface AssinanteDoDocumento {
  papel: string;
  assinado: boolean;
  titular: string | null;
  em: string | null;
  cadeia_verificada: boolean | null;
}

export interface DocumentoJuridico {
  id: number;
  modelo: string;
  criado_em: string | null;
  hash: string;
  assinantes: AssinanteDoDocumento[];
}

export interface TipoDePrazo {
  valor: string;
  rotulo: string;
  contagem: string;
}

export interface PrazoJuridico {
  id: number;
  tipo: string;
  descricao: string;
  inicio: string;
  dias: number;
  contagem: string;
  vence_em: string;
  /** Perícia, recurso ou audiência: vira aviso ao associado que pediu (US-JURIDICO-007). */
  aviso_associado?: string | null;
  levar?: string | null;
  cumprido_em: string | null;
}

export interface AutorizacaoDoPlano {
  id: number;
  advogado: string;
  oab: string;
  escopo: string[];
  concedida_em: string;
  revogada_em: string | null;
  /** Escolhida pelo próprio associado no app (US-JURIDICO-011). */
  pelo_associado?: boolean;
}

export interface PlanoParaAutorizar {
  plano_id: number;
  associado: string;
  titulo: string;
  autorizacoes: AutorizacaoDoPlano[];
}

export interface AdvogadoDoCadastro {
  id: number;
  nome: string;
  oab: string;
}

export interface GrauSimulado {
  grau: string;
  requisito_meses: number;
  apurado_meses: number;
  convertido_meses: number;
  falta_meses: number;
  atingido: boolean;
}

// Resultado do simulador LC 142 do Direitos sobre o CNIS do caso (US-JURIDICO-006). Só tempo, nunca valor.
export interface SimulacaoLc142 {
  erro?: string;
  sexo?: string;
  deficiencia?: number[];
  meses_com_deficiencia?: number;
  meses_sem_deficiencia?: number;
  graus?: GrauSimulado[];
  idade?: { idade_minima: number; idade_informada: number | null; requisito_meses: number; falta_meses: number; atingido: boolean | null };
  aviso?: string;
}

export function mesesEmAnos(meses: number): string {
  const a = Math.floor(meses / 12);
  const m = meses % 12;
  return `${a}a ${m}m`;
}

export const ROTULO_SITUACAO_CASO: Record<string, string> = {
  novo: 'Novo',
  em_andamento: 'Em andamento',
  encerrado: 'Encerrado',
};

export const ROTULO_PAPEL: Record<string, string> = {
  outorgante: 'Associado (outorgante)',
  advogado: 'Advogado(a)',
};

export const ROTULO_ESCOPO_CURTO: Record<string, string> = {
  dossie: 'Pedidos',
  documentos: 'Documentos',
  laudo_conjunto: 'Laudo conjunto',
  cnis: 'CNIS',
};
