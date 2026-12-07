// Estado inicial do painel de filtros da lista de produtos (UC-PIDX-55). Fica fora de
// `FiltrosLista.tsx` porque arquivo de componente só exporta componente (react-refresh).

/** Onde fica a escolha "Recolher"/"Expandir" da pessoa (UC-PIDX-55). */
export const CHAVE_FILTROS_ABERTOS = 'oimpresso.produto.lista.filtros.aberto';

/**
 * Altura de janela a partir da qual o painel nasce aberto (UC-PIDX-55). Medido em produção em
 * 2026-12-04 (1280×800, empresa 1): com o painel aberto, a lista começava em 740px e nenhum produto
 * aparecia sem rolar. Com 1100px de altura cabem umas 6 linhas da lista abaixo do painel aberto.
 */
export const ALTURA_PARA_FILTROS_ABERTOS = 1100;

/** Estado inicial do painel: a escolha guardada vale; sem ela, abre só em janela alta. */
export function filtrosAbertosAoEntrar(adaptarAltura: boolean): boolean {
  if (!adaptarAltura) return true;
  try {
    const guardado = window.localStorage.getItem(CHAVE_FILTROS_ABERTOS);
    if (guardado === '1') return true;
    if (guardado === '0') return false;
  } catch {
    // Navegador sem localStorage (modo privado, bloqueado): segue pela altura.
  }
  return window.innerHeight >= ALTURA_PARA_FILTROS_ABERTOS;
}
