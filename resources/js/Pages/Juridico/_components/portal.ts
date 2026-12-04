// Apoio da tela pública "Meu advogado" (app do paciente · US-JURIDICO-011/007): POST JSON sem Inertia form,
// como as outras telas do app (o paciente não tem conta; o token e o PIN são os do app).
import type { Opcao } from './tipos';

export interface AdvogadoDaLista {
  id: number;
  nome: string;
  oab: string;
}

export interface MinhaAutorizacao {
  id: number;
  advogado: string;
  oab: string;
  escopo: string[];
  concedida_em: string;
  revogada_em: string | null;
  pelo_associado: boolean;
  aviso_pedido: boolean;
}

export interface PropsMeuAdvogado {
  token: string;
  portal: string;
  erro: 'link_invalido' | 'pin_pendente' | 'indisponivel' | null;
  aviso?: string;
  aviso_oab?: string;
  finalidade?: string;
  escopos?: Opcao[];
  tipos?: Opcao[];
  advogados?: AdvogadoDaLista[];
  autorizacoes?: MinhaAutorizacao[];
}

const tokenCsrf = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

/** POST JSON da tela pública: devolve status e corpo. */
export async function postarNoApp(url: string, corpo: unknown): Promise<{ status: number; json: Record<string, unknown> }> {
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
export function errosDoServidor(json: Record<string, unknown>): Record<string, string> {
  const e = (json.errors ?? {}) as Record<string, string[]>;
  return Object.fromEntries(Object.entries(e).map(([k, v]) => [k, Array.isArray(v) ? (v[0] ?? '') : String(v)]));
}
