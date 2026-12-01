// Tipos e rótulos compartilhados do Medicina (US-MED-001/003/005 · ADR 0461).
// Os códigos são os do servidor; nada aqui decide acesso — o servidor já entrega só o permitido.

export type Variante = 'success' | 'warning' | 'danger' | 'info' | 'neutral';

export interface MedicoPerfil {
  id: number;
  user_id: number;
  nome: string;
  crm: string;
  especialidade: string;
  rqe: string | null;
  ativo: boolean;
}

export interface LinhaPaciente {
  id: number;
  paciente: string;
  titulo: string;
  situacao: string;
  medico_da_equipe: boolean;
  ultimo_registro: string | null;
}

export interface Opcao {
  id: number;
  nome: string;
}

export interface Assinatura {
  medico: string;
  crm: string;
  quando: string;
}

export interface Adendo extends Assinatura {
  id: number;
  texto: string;
}

export interface RegistroSoap extends Assinatura {
  id: number;
  plano_id: number;
  subjetivo: string | null;
  objetivo: string | null;
  avaliacao: string | null;
  conduta: string | null;
  cid_principal: string | null;
  cid_rotulo: string | null;
  cids_secundarios: string[];
  psiquiatria: boolean;
  guardar_ate: string;
  adendos: Adendo[];
}

export interface AlergiaPaciente {
  id: number;
  substancia: string;
  reacao: string | null;
  gravidade: string;
  situacao: string;
  inativada_em: string | null;
}

export interface MedicamentoEmUso {
  id: number;
  nome: string;
  posologia: string | null;
  situacao: string;
  origem: string;
  inicio: string | null;
  suspenso_em: string | null;
}

export interface EscoreAplicado {
  id: number;
  instrumento: string;
  escore: number;
  maximo: number;
  aplicado_em: string;
  atencao: boolean;
}

export interface Questionario {
  nome: string;
  periodo: string;
  opcoes: string[];
  itens: string[];
  maximo: number;
}

export interface AvaliacaoAcr {
  wpi: number;
  sss: number;
  assinado_em: string;
  medico: string;
}

export interface EventoLog {
  id: number;
  acao: string;
  quem: string;
  quando: string;
}

export const GRAVIDADES: Record<string, string> = { leve: 'Leve', moderada: 'Moderada', grave: 'Grave' };

export const VARIANTE_GRAVIDADE: Record<string, Variante> = { leve: 'neutral', moderada: 'warning', grave: 'danger' };

export const ACOES_LOG: Record<string, string> = {
  prontuario_visto: 'abriu o prontuário',
  registro_criado: 'registrou uma consulta',
  adendo_criado: 'incluiu um adendo',
  alergia_incluida: 'registrou uma alergia',
  alergia_alterada: 'alterou uma alergia',
  medicamento_incluido: 'registrou um medicamento em uso',
  medicamento_alterado: 'alterou um medicamento',
  escore_aplicado: 'aplicou um questionário',
  medico_cadastrado: 'cadastrou um médico',
  medico_desativado: 'desativou um médico',
};

export function dataBR(iso: string | null): string {
  if (!iso) return '—';
  const [a, m, d] = iso.slice(0, 10).split('-');
  return `${d}/${m}/${a}`;
}

export function quandoBR(iso: string): string {
  const d = new Date(iso);
  return Number.isNaN(d.getTime()) ? iso : d.toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' });
}
