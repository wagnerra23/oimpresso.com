// reconnectState — contrato de "sessão já ativa" do fluxo Reconectar (Camada 1).
//
// Bug 2026-06-18 (verificado ao vivo no daemon CT 100: canal logado + recebendo
// mensagens, webhook 200): o endpoint `connect` sinaliza canal já ativo com
// `state:'paired'` (+ `paired:true`), enquanto o `status` usa `state:'connected'`.
// O ReconnectModal só reconhecia 'connected' → a verdade "Canal já pareado —
// sessão ativa" caía no ramo de ERRO (texto vermelho `destructive-fg`) com o botão
// "Já escaneei" fantasma. Aqui os dois vocabulários ficam unificados num único
// predicado puro, testável e travado por vitest (a catraca que faltou no #2974).

export interface ReconnectResponse {
  ok?: boolean;
  state?: string | null;
  paired?: boolean;
}

/**
 * true quando a sessão já está ativa/logada — é SUCESSO, não erro.
 *
 * Aceita os dois vocabulários do backend de propósito:
 *   - `connect` (ChannelsController::whatsmeowPairedResponse) → `state:'paired'` + `paired:true`
 *   - `status`  (ChannelsController::statusWhatsmeow)          → `state:'connected'`
 */
export function isSessionActive(data: ReconnectResponse | null | undefined): boolean {
  if (!data) return false;
  return data.paired === true || data.state === 'paired' || data.state === 'connected';
}

/**
 * Canais que a faixa "reconectar" mostra (UC-CXU-25).
 *
 * Bug 2026-12-10 ([W]: "depois que conectou não desapareceu a mensagem para
 * reconectar da página fixa"): quando o `connect` responde "já pareado", o modal
 * mostrava "Canal reconectado!" e fechava sem recarregar `unhealthyChannels`, e a
 * prop seguia velha até recarregar a página. Agora o modal avisa a faixa e ela tira
 * o canal na hora; a recarga parcial traz a verdade do servidor em seguida.
 */
export function canaisVisiveis<T extends { id: number }>(channels: T[], reconectados: ReadonlySet<number>): T[] {
  return channels.filter((c) => !reconectados.has(c.id));
}

/**
 * Esquece os canais reconectados que o servidor já tirou da lista: se um deles cair
 * de novo depois, a faixa volta a aparecer.
 */
export function podarReconectados(reconectados: ReadonlySet<number>, channels: { id: number }[]): Set<number> {
  const ids = new Set(channels.map((c) => c.id));
  return new Set([...reconectados].filter((id) => ids.has(id)));
}
