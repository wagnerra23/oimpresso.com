// As abas do que está aberto ao lado (UC-JUNICA-23): cada conversa guarda as suas, como cada sessão no
// Claude Code. Até três; a quarta fecha a mais antiga. Só estado de tela, nada vai ao servidor.

import type { RegistroLigado } from './motor';

export const MAX_ABAS = 3;

/** `ultima`: a aba que estava à vista antes de esconder, para o celular voltar a ela (UC-JUNICA-40). */
export type AbasDaConversa = { abas: RegistroLigado[]; ativa: string | null; ultima?: string | null };

export const SEM_ABAS: AbasDaConversa = { abas: [], ativa: null };

export const chaveDe = (r: RegistroLigado) => `${r.tipo}-${r.id}`;

/** Abre o registro: se já tem aba, vai para ela; senão entra no fim e a mais antiga sai. */
export function abrirAba(e: AbasDaConversa, r: RegistroLigado): AbasDaConversa {
  const k = chaveDe(r);
  const abas = e.abas.some((a) => chaveDe(a) === k) ? e.abas : [...e.abas, r].slice(-MAX_ABAS);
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
