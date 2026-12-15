// As abas do que está aberto ao lado (UC-JUNICA-23): cada conversa guarda as suas, como cada sessão no
// Claude Code. Até três; a quarta fecha a mais antiga. Só estado de tela, nada vai ao servidor.

import type { RegistroLigado } from '../../../../../../Modules/Forja/Resources/js/Pages/Forja/Motor/_components/tipos';

export const MAX_ABAS = 3;

export type AbasDaConversa = { abas: RegistroLigado[]; ativa: string | null };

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
export const esconder = (e: AbasDaConversa): AbasDaConversa => ({ ...e, ativa: null });

export const ativaDe = (e: AbasDaConversa) => e.abas.find((a) => chaveDe(a) === e.ativa) ?? null;
