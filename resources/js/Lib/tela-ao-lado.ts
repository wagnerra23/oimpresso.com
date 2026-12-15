// A tela do módulo aberta num quadro ao lado da conversa da Jana avisa o painel quando terminou uma
// visita Inertia (salvou e recarregou, ou mudou de dado). O painel relê o registro e conta à conversa o que
// mudou (UC-JUNICA-33). Só para a mesma origem: o painel confere `origin` e `source` antes de acreditar.

export const TELA_AO_LADO_ATUALIZOU = 'oimpresso:tela-ao-lado:atualizou';

export function avisarQueAtualizou(janela: Window = window): void {
  if (janela.parent === janela) return;
  janela.parent.postMessage({ tipo: TELA_AO_LADO_ATUALIZOU }, janela.location.origin);
}

export function ehAvisoDaTela(e: MessageEvent, quadro: Window | null | undefined, origem: string = window.location.origin): boolean {
  return (
    e.origin === origem &&
    quadro != null &&
    e.source === quadro &&
    typeof e.data === 'object' &&
    e.data !== null &&
    (e.data as { tipo?: unknown }).tipo === TELA_AO_LADO_ATUALIZOU
  );
}
