// As abas do que está aberto ao lado (UC-JUNICA-23): cada conversa guarda as suas, como cada sessão no
// Claude Code. Até três; a quarta fecha a mais antiga. Só estado de tela, nada vai ao servidor.

import type { ArtefatoDaJana } from './ArtefatosDaJana';
import type { RegistroLigado } from './motor';

export const MAX_ABAS = 3;

/** O registro numa aba. `naTela`: a pessoa pediu este registro na conversa, e ele abre direto na tela (UC-JUNICA-31). */
export type RegistroAberto = RegistroLigado & { naTela?: true };

/** `ultima`: a aba que estava à vista antes de esconder, para o celular voltar a ela (UC-JUNICA-40). */
export type AbasDaConversa = { abas: RegistroAberto[]; ativa: string | null; ultima?: string | null };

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

/** Os registros de módulo entre as abas: o que pode ter ficha ou rascunho no servidor. */
export const soRegistros = (abas: RegistroAberto[]) => abas.filter((a) => a.tipo !== TIPO_ARTEFATO);
