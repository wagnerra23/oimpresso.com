// As abas do que está aberto ao lado (UC-JUNICA-23): cada conversa guarda as suas, como cada sessão no
// Claude Code. Até três; a quarta fecha a mais antiga. Só estado de tela, nada vai ao servidor.

import type { RegistroLigado } from './motor';

export const MAX_ABAS = 3;

/** O registro numa aba. `naTela`: a pessoa pediu este registro na conversa, e ele abre direto na tela (UC-JUNICA-31). */
export type RegistroAberto = RegistroLigado & { naTela?: true };

export type AbasDaConversa = { abas: RegistroAberto[]; ativa: string | null };

export const SEM_ABAS: AbasDaConversa = { abas: [], ativa: null };

export const chaveDe = (r: RegistroLigado) => `${r.tipo}-${r.id}`;

/**
 * Abre o registro: se já tem aba, vai para ela; senão entra no fim e a mais antiga sai. Pedido na conversa
 * (`naTela`), a aba que já existia passa a abrir na tela.
 */
export function abrirAba(e: AbasDaConversa, r: RegistroAberto): AbasDaConversa {
  const k = chaveDe(r);
  const ja = e.abas.some((a) => chaveDe(a) === k);
  const abas = !ja ? [...e.abas, r].slice(-MAX_ABAS) : r.naTela ? e.abas.map((a) => (chaveDe(a) === k ? { ...a, naTela: true as const } : a)) : e.abas;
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
export const esconder = (e: AbasDaConversa): AbasDaConversa => ({ ...e, ativa: null });

export const ativaDe = (e: AbasDaConversa) => e.abas.find((a) => chaveDe(a) === e.ativa) ?? null;
