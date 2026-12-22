// `?new=1` — destino do botão "Nova conversa" do menu Atendimento
// (`DataController::modifyAdminMenu`, `/atendimento?new=1`). Mesmo padrão do `?novo=1`
// de Patrimonio/Bens. UC-CXU-30.

export function pedidoDeNovaConversaNaUrl(): boolean {
  if (typeof window === 'undefined') return false;
  return new URLSearchParams(window.location.search).get('new') === '1';
}

/** Tira só o `new` da URL; os demais filtros (aba, fila, conversa) ficam. */
export function tirarPedidoDeNovaConversaDaUrl(): void {
  if (!pedidoDeNovaConversaNaUrl()) return;
  const url = new URL(window.location.href);
  url.searchParams.delete('new');
  window.history.replaceState(window.history.state, '', url.toString());
}
