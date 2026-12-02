// Tipos do termo de telessaúde (US-TO-005) e do diário de pacing (US-TO-004), compartilhados entre o
// prontuário da TO e a tela do paciente no app. Os códigos são os do servidor.

export interface EventoTermo {
  tipo: 'aceite' | 'revogacao';
  nome: string;
  papel: 'paciente' | 'representante';
  em: string;
  hash: string;
}

export interface TermoTelessaude {
  id: number;
  versao: string;
  modalidades: string[];
  texto: string;
  hash: string;
  situacao: 'pendente' | 'aceito' | 'revogado';
  emitido_em: string;
  crefito: string;
  norma: string;
  eventos: EventoTermo[];
}

export interface DiaPacing {
  dia: string;
  blocos: number;
  energia: number;
  dor: number;
}

export interface AlertaPacing {
  id: number;
  dia_pico: string;
  dia_queda: string;
  blocos_pico: number;
  cota: number;
  energia: [number, number];
  dor: [number, number];
  whatsapp: string;
}

export interface PainelPacing {
  periodos: { periodo: string; rotulo: string }[];
  bloco_minutos: number;
  cota: { blocos_dia: number; orientacao: string | null; desde: string; crefito: string } | null;
  dias: DiaPacing[];
  alertas: AlertaPacing[];
}

export interface LancamentoPacing {
  periodo: string;
  energia: number;
  dor: number;
  blocos: number;
  nota: string | null;
}

export const ROTULO_MODALIDADE: Record<string, string> = {
  presencial: 'Presencial',
  tele_sincrona: 'Telessaúde síncrona',
  tele_assincrona: 'Telessaúde assíncrona',
};

export const ROTULO_SITUACAO_TERMO: Record<TermoTelessaude['situacao'], string> = {
  pendente: 'Aguardando o aceite do paciente',
  aceito: 'Aceito',
  revogado: 'Revogado pelo paciente',
};

export const ROTULO_WHATSAPP: Record<string, string> = {
  enfileirado: 'aviso enviado pelo WhatsApp',
  sem_canal: 'sem WhatsApp da clínica ativo',
  sem_consentimento: 'paciente sem autorização de WhatsApp',
  sem_telefone: 'paciente sem celular cadastrado',
};

const tokenCsrf = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

/** POST JSON da tela pública (sem Inertia form): devolve status e corpo. */
export async function postar(url: string, corpo: unknown): Promise<{ status: number; json: Record<string, unknown> }> {
  const res = await fetch(url, {
    method: 'POST',
    credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': tokenCsrf(), 'X-Requested-With': 'XMLHttpRequest' },
    body: JSON.stringify(corpo),
  });
  let json: Record<string, unknown> = {};
  try {
    json = (await res.json()) as Record<string, unknown>;
  } catch {
    json = {};
  }

  return { status: res.status, json };
}

/** Primeira mensagem de cada campo de um 422 do Laravel. */
export function errosDoLaravel(json: Record<string, unknown>): Record<string, string> {
  const e = (json.errors ?? {}) as Record<string, string[]>;
  return Object.fromEntries(Object.entries(e).map(([k, v]) => [k, Array.isArray(v) ? (v[0] ?? '') : String(v)]));
}