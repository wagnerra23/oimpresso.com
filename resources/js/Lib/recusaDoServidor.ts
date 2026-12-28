/**
 * O motivo de uma recusa que veio em JSON numa visita Inertia: `{ success: 0, msg }`, como a venda que não abre para edição
 * (prazo vencido, devolução, cancelada). Sem isto o Inertia abria a janela de erro do sistema com o JSON cru (UC-VLOJ-602).
 * null = não é uma recusa com motivo; segue o tratamento de sempre.
 */
export function motivoDaRecusa(resposta: { status?: number; data?: unknown } | undefined): string | null {
  if (!resposta || (resposta.status !== 422 && resposta.status !== 200)) return null;
  let corpo: unknown = resposta.data;
  if (typeof corpo === 'string') {
    try {
      corpo = JSON.parse(corpo);
    } catch {
      return null;
    }
  }
  if (typeof corpo !== 'object' || corpo === null) return null;
  const { success, msg } = corpo as { success?: unknown; msg?: unknown };
  return (success === 0 || success === false) && typeof msg === 'string' && msg.trim() !== '' ? msg : null;
}
