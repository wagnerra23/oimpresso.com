// Tipos e rótulos do Dossiê do paciente (lote N3 · ADR 0466 D5 · ADR 0467 D1).
// Os códigos vêm do servidor (DossieDoPaciente); aqui só o texto que a equipe lê.
import type { Variante } from './tipos';

/** Quem lançou o dado (ADR 0467 D1) — quatro valores fixos, exibidos como etiqueta. */
export type Origem = 'medico_crm' | 'equipe' | 'paciente_app' | 'manual';

interface InfoOrigem {
  chave: Origem;
  rotulo: string;
  explica: string;
  variante: 'success' | 'secondary' | 'info' | 'warning';
}

const MANUAL: InfoOrigem = { chave: 'manual', rotulo: 'manual', explica: 'documento externo, não conferido', variante: 'warning' };

export const ORIGENS: InfoOrigem[] = [
  { chave: 'medico_crm', rotulo: 'médico · CRM', explica: 'registrado e assinado no sistema', variante: 'success' },
  { chave: 'equipe', rotulo: 'equipe', explica: 'profissional com conselho', variante: 'secondary' },
  { chave: 'paciente_app', rotulo: 'paciente · app', explica: 'autorrelato', variante: 'info' },
  MANUAL,
];

export const origem = (o: string): InfoOrigem => ORIGENS.find((x) => x.chave === o) ?? MANUAL;

// Mesma lista fechada de Patient::CONDITION_FLAGS (Modules/Fisio · condicoes.ts).
const ROTULO_CONDICAO: Record<string, string> = {
  protese_quadril_posterior: 'Prótese de quadril (via posterior)',
  protese_quadril_anterior: 'Prótese de quadril (via anterior)',
  pos_op_manguito: 'Pós-operatório de manguito rotador',
  pos_lca: 'Pós-operatório de LCA',
  gestante: 'Gestante',
  osteoporose: 'Osteoporose',
  risco_queda: 'Risco de queda',
  hipertensao_nao_controlada: 'Hipertensão não controlada',
};

export const rotuloAlerta = (codigo: string) => ROTULO_CONDICAO[codigo] ?? codigo.replace(/_/g, ' ');

export interface PacienteDossie {
  id: number;
  nome: string;
  idade: number | null;
  cidade: string | null;
  alertas: string[];
  bloqueado: boolean;
  responsavel_fisio: string | null;
}

export interface PlanoDossie {
  id: number;
  titulo: string;
  linha: string | null;
  situacao: string;
  inicio: string;
  coordenador: string | null;
  equipe: Array<{ id: number; nome: string; papel: string; conselho: string | null; registro: string | null; uf: string | null; coordenador: boolean }>;
  metas: Array<{ id: number; descricao: string; prazo: string; situacao: string; responsavel: string | null }>;
}

export interface AcaoAgora {
  chave: string;
  total: number;
  titulo: string;
  detalhe: string;
  href: string;
  acao: string;
  tom: Variante;
}

export interface LinhaTodo {
  titulo: string;
  detalhe: string;
  origem: Origem;
}

export interface Categoria {
  chave: string;
  rotulo: string;
  total: number;
}

export interface DocumentoDossie {
  id: number;
  categoria: string;
  tipo: string;
  data: string | null;
  data_do_papel: boolean;
  mes: string;
  observacao: string | null;
  origem: Origem;
  quem: string;
  pendente: boolean;
  url: string;
}

export interface RemedioDossie {
  id: number;
  nome: string;
  dose: string | null;
  frequencia: string | null;
  desde: string | null;
  ate: string | null;
  origem: Origem;
  quem: string;
  removido_em: string | null;
  motivo: string | null;
}

export interface PedidoDireito {
  id: number;
  tipo: string;
  orgao: string | null;
  situacao: string;
  situacao_rotulo: string;
  pericia_em: string | null;
  plano_id: number;
  url: string;
}

const MESES = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];

/** AAAA-MM → "dez/2023"; "sem-data" → "Sem data". */
export const mesBR = (mes: string) => (mes === 'sem-data' ? 'Sem data' : `${MESES[Number(mes.slice(5, 7)) - 1] ?? mes.slice(5, 7)}/${mes.slice(0, 4)}`);

/** Grupo maior que isto nasce recolhido na linha do tempo. */
export const GRUPO_GRANDE = 6;
