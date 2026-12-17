// A divisa entre a conversa e o painel ao lado (protótipo jana-tela-unica.html, linhas 186-195 e 732-744).
//
// A largura do painel sai do que ele mostra, não de uma porcentagem fixa: uma lista fica estreita, um
// registro aberto fica mais largo e uma tela ligada toma o espaço todo, deixando 360 px de conversa.
// Quem arrasta guarda a sua parte neste navegador; a tela ligada guarda a sua à parte das outras.

/** O que o painel mostra: lista (Tarefas, Ajustes...), um registro aberto, ou a tela ligada. */
export type TipoDoLado = 'lista' | 'registro' | 'tela';

/** A conversa nunca fica com menos que isto ao lado do painel. */
export const CONVERSA_MINIMA = 360;
/** O painel nunca fica com menos que isto. */
export const LADO_MINIMO = 300;
/** Cada toque de seta move a divisa nesta parte da largura. */
export const PASSO_DO_TECLADO = 0.02;

const CHAVE = 'oimpresso.jana.divisa';
const CHAVE_DA_TELA = 'oimpresso.jana.divisa.tela';

export function chaveDaDivisa(tipo: TipoDoLado): string {
  return tipo === 'tela' ? CHAVE_DA_TELA : CHAVE;
}

/** Lê a parte guardada (entre 0 e 1, sem os extremos); fora disso, não há medida guardada. */
export function parteGuardada(valor: string | null): number | null {
  const v = Number(valor);
  return valor && v > 0 && v < 1 ? v : null;
}

/** Limita a parte do painel ao que deixa a conversa e o painel nos seus mínimos. */
export function limitarParte(parte: number, largura: number): number {
  if (largura <= 0) return parte;
  const minimo = LADO_MINIMO / largura;
  const maximo = Math.max(minimo, 1 - CONVERSA_MINIMA / largura);
  return Math.min(Math.max(parte, minimo), maximo);
}

/**
 * Largura do painel em px, para `largura` px de espaço.
 * Sem medida guardada: lista com 32% entre 300 e 500 px; registro com metade, até 820 px; tela com
 * tudo menos a conversa mínima. Com medida guardada, a parte dela, dentro dos mínimos.
 */
export function larguraDoLado(largura: number, tipo: TipoDoLado, parte: number | null): number {
  const resto = largura - CONVERSA_MINIMA;
  const p = parte ?? (tipo === 'tela' ? 1 : null);
  if (p !== null) return Math.round(limitarParte(p, largura) * largura);
  if (tipo === 'registro') return Math.round(Math.max(0, Math.min(largura * 0.5, 820, resto)));
  return Math.round(Math.min(Math.max(LADO_MINIMO, largura * 0.32), 500));
}
