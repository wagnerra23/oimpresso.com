// As abas do que está aberto ao lado (UC-JUNICA-23): cada conversa guarda as suas, como cada sessão no
// Claude Code. Até três; a quarta fecha a mais antiga. Só estado de tela, nada vai ao servidor.

import type { ArtefatoDaJana } from './ArtefatosDaJana';
import type { RegistroLigado } from './motor';

export const MAX_ABAS = 3;

/** O registro numa aba. `naTela`: a pessoa pediu este registro na conversa, e ele abre direto na tela (UC-JUNICA-31). */
export type RegistroAberto = RegistroLigado & {
  naTela?: true;
  /** Só na aba da lista de títulos (UC-JUNICA-97): os ids, na ordem da decisão. */
  itens?: number[];
};

/** `ultima`: a aba que estava à vista antes de esconder, para o celular voltar a ela (UC-JUNICA-40). */
export type AbasDaConversa = { abas: RegistroAberto[]; ativa: string | null; ultima?: string | null };

export const SEM_ABAS: AbasDaConversa = { abas: [], ativa: null };

export const chaveDe = (r: RegistroLigado) => `${r.tipo}-${r.id}`;

/**
 * Abre o registro: se já tem aba, vai para ela; senão entra no fim e a mais antiga sai. Pedido na conversa
 * (`naTela`), a aba que já existia passa a abrir na tela; a lista de títulos passa a ser a de agora.
 */
export function abrirAba(e: AbasDaConversa, r: RegistroAberto): AbasDaConversa {
  const k = chaveDe(r);
  const ja = e.abas.some((a) => chaveDe(a) === k);
  const abas = !ja ? [...e.abas, r].slice(-MAX_ABAS) : r.itens ? e.abas.map((a) => (chaveDe(a) === k ? r : a)) : r.naTela ? e.abas.map((a) => (chaveDe(a) === k ? { ...a, naTela: true as const } : a)) : e.abas;
  return { abas, ativa: k };
}

/** Fecha a aba; se era a que estava à vista, mostra a vizinha. */
export function fecharAba(e: AbasDaConversa, k: string): AbasDaConversa {
  const i = e.abas.findIndex((a) => chaveDe(a) === k);
  if (i < 0) return e;
  const abas = e.abas.filter((_, j) => j !== i);
  if (e.ativa !== k) return { abas, ativa: e.ativa };
  const vizinha = abas[Math.min(i, abas.length - 1)];
  return { abas, ativa: vizinha ? chaveDe(vizinha) : null };
}

/** Tira o registro da vista (voltar, fechar o painel, abrir Tarefas) sem perder as abas. */
export const esconder = (e: AbasDaConversa): AbasDaConversa => ({ ...e, ativa: null, ultima: e.ativa ?? e.ultima ?? null });

/** Volta à tela escondida: a última que estava à vista, ou a mais recente se ela já foi fechada (UC-JUNICA-40). */
export function reabrir(e: AbasDaConversa): AbasDaConversa {
  const ultima = e.abas.find((a) => chaveDe(a) === e.ultima) ?? e.abas[e.abas.length - 1];
  return ultima ? { ...e, ativa: chaveDe(ultima) } : e;
}

export const ativaDe = (e: AbasDaConversa) => e.abas.find((a) => chaveDe(a) === e.ativa) ?? null;

/** A aba de um arquivo de Artefatos (UC-JUNICA-62). Não é registro de módulo: não tem ficha nem rascunho. */
export const TIPO_ARTEFATO = 'artefato';

export const comoAba = (a: ArtefatoDaJana): RegistroLigado => ({ tipo: TIPO_ARTEFATO, id: a.id, rotulo: a.titulo, valor: null, destaque: null });

/** A aba com os títulos de uma decisão (UC-JUNICA-97). É uma lista, não um registro: cada título abre na aba dele. */
export const TIPO_TITULOS = 'titulos';

export const comoTitulos = (titulos: RegistroLigado[]): RegistroAberto | null => {
  const itens = [...new Set(titulos.map((t) => t.id))];
  return itens[0] === undefined ? null : { tipo: TIPO_TITULOS, id: itens[0], rotulo: `${itens.length} títulos`, valor: null, destaque: null, itens };
};

/** Os registros de módulo entre as abas: o que pode ter ficha ou rascunho no servidor. */
export const soRegistros = (abas: RegistroAberto[]) => abas.filter((a) => a.tipo !== TIPO_ARTEFATO && a.tipo !== TIPO_TITULOS);

// Abas guardadas no navegador, por conversa (UC-JUNICA-67): trocar de conversa por uma visita inteira
// (Nova conversa, recarregar, chegar de outra tela) desmonta a página, e o estado da tela some com ela.
// Fica na aba do navegador (sessionStorage): some ao fechá-la, e o rótulo (nome do cliente) não fica no
// computador. Guarda só o que a aba mostra; a ficha e a tela se buscam de novo, pela mesma porta.
const CHAVE_ABAS = 'oimpresso.jana.abas';
const MAX_CONVERSAS = 20;

type Guardada = { abas: { tipo: string; id: number; rotulo: string; naTela?: true; itens?: number[] }[]; ultima: string | null };

function guarda(): Storage | null {
  try {
    return window.sessionStorage;
  } catch {
    return null;
  }
}

const ehAba = (a: unknown): a is Guardada['abas'][number] => {
  const r = a as Record<string, unknown> | null;
  if (!r || typeof r.tipo !== 'string' || !Number.isInteger(r.id) || typeof r.rotulo !== 'string') return false;
  // A lista de títulos só volta com os ids dela.
  return r.tipo !== TIPO_TITULOS || (Array.isArray(r.itens) && r.itens.length > 0 && r.itens.every(Number.isInteger));
};

/** Volta escondidas: a pessoa vê as abas e escolhe; no celular, "Tela" volta à última vista (UC-JUNICA-40). */
export function lerAbasGuardadas(): Record<number, AbasDaConversa> {
  let cru: unknown;
  try {
    cru = JSON.parse(guarda()?.getItem(CHAVE_ABAS) ?? '{}');
  } catch {
    return {};
  }
  const saida: Record<number, AbasDaConversa> = {};
  if (!cru || typeof cru !== 'object') return saida;
  for (const [conversa, g] of Object.entries(cru as Record<string, Guardada>)) {
    const abas = Array.isArray(g?.abas) ? g.abas.filter(ehAba).slice(-MAX_ABAS) : [];
    if (!/^\d+$/.test(conversa) || abas.length === 0) continue;
    saida[Number(conversa)] = {
      abas: abas.map((a) => ({ tipo: a.tipo, id: a.id, rotulo: a.rotulo, valor: null, destaque: null, ...(a.naTela ? { naTela: true as const } : {}), ...(a.tipo === TIPO_TITULOS ? { itens: a.itens } : {}) })),
      ativa: null,
      ultima: typeof g.ultima === 'string' ? g.ultima : null,
    };
  }
  return saida;
}

/** Guarda as abas de cada conversa; as conversas sem aba saem, e só as últimas vinte ficam. */
export function guardarAbas(por: Record<number, AbasDaConversa>) {
  const g = guarda();
  if (!g) return;
  const cheias = Object.entries(por).filter(([, e]) => e.abas.length > 0).slice(-MAX_CONVERSAS);
  const saida: Record<string, Guardada> = {};
  for (const [conversa, e] of cheias) {
    saida[conversa] = {
      abas: e.abas.map((a) => ({ tipo: a.tipo, id: a.id, rotulo: a.rotulo, ...(a.naTela ? { naTela: true as const } : {}), ...(a.itens ? { itens: a.itens } : {}) })),
      ultima: e.ativa ?? e.ultima ?? null,
    };
  }
  try {
    if (cheias.length === 0) g.removeItem(CHAVE_ABAS);
    else g.setItem(CHAVE_ABAS, JSON.stringify(saida));
  } catch {
    // cheio ou bloqueado: segue só na memória desta visita
  }
}
