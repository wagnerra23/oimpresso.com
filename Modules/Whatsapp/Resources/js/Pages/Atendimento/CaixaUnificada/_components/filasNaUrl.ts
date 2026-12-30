// `?filas=1` — destino da aba Configurar › Filas do Atendimento (`config/menu_novo.php`).
// As filas são uma gaveta desta tela; o endereço abre a tela com ela aberta. UC-CXU-97.
import { router } from '@inertiajs/react';

export function pedidoDeFilasNaUrl(): boolean {
  if (typeof window === 'undefined') return false;
  return new URLSearchParams(window.location.search).get('filas') === '1';
}

/**
 * Tira só o `filas` da URL; os demais filtros ficam. Pelo Inertia quando dá, para a barra de abas
 * voltar a marcar Conversas (ela lê o endereço da página do Inertia, não o do navegador).
 */
export function tirarPedidoDeFilasDaUrl(): void {
  if (!pedidoDeFilasNaUrl()) return;
  const url = new URL(window.location.href);
  url.searchParams.delete('filas');
  const destino = url.pathname + url.search;
  const trocar = (router as unknown as { replace?: (o: { url: string; preserveState: boolean; preserveScroll: boolean }) => void }).replace;
  if (typeof trocar === 'function') trocar.call(router, { url: destino, preserveState: true, preserveScroll: true });
  else window.history.replaceState(window.history.state, '', destino);
}
