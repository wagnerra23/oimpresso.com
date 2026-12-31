// O que a Jana terminou e a pessoa ainda não viu, para o aviso na conversa (RUNBOOK-tela-unica,
// "Seis mudanças", 4). O "já vi" é comodidade deste navegador: sem ele o aviso só se repete.

import type { TrabalhoDoGerente } from './motor';

const CHAVE = 'oimpresso.jana.vistas';
const DIAS = 3;
const NO_MAXIMO = 3;

export type Desfecho = 'terminei' | 'pronto_para_decidir' | 'parei';

/** `null` = ainda trabalhando, ou foi a própria pessoa que encerrou. */
export function desfecho(t: TrabalhoDoGerente): Desfecho | null {
  // Lembrete quem conclui é a pessoa.
  if (t.tipo === 'aviso' || t.trabalho_longo?.cancelado) return null;
  if (t.estado === 'feito') return 'terminei';
  if (t.estado === 'precisa_de_voce' && t.trabalho_longo?.relatorio) return 'pronto_para_decidir';
  if (t.estado === 'parado' && !t.pode_retomar) return 'parei';
  return null;
}

const marca = (t: TrabalhoDoGerente) => `${t.id}:${t.estado === 'parado' ? 'parado' : 'pronto'}`;

export function vistas(): string[] {
  try {
    const v: unknown = JSON.parse(window.localStorage.getItem(CHAVE) ?? '[]');
    return Array.isArray(v) ? v.map(String) : [];
  } catch {
    return [];
  }
}

export const jaVista = (t: TrabalhoDoGerente, jaVistas: string[]) => jaVistas.includes(marca(t));

export function guardarVista(t: TrabalhoDoGerente): string[] {
  const novas = [...new Set([...vistas(), marca(t)])].slice(-200);
  try {
    window.localStorage.setItem(CHAVE, JSON.stringify(novas));
  } catch {
    // navegador sem localStorage: o aviso volta na próxima visita
  }
  return novas;
}

export function naoVistas(trabalhos: TrabalhoDoGerente[], jaVistas: string[], agora = Date.now()): TrabalhoDoGerente[] {
  return trabalhos
    .filter((t) => desfecho(t) && !jaVista(t, jaVistas))
    .filter((t) => t.atualizado_em && agora - Date.parse(t.atualizado_em) < DIAS * 86_400_000)
    .slice(0, NO_MAXIMO);
}
