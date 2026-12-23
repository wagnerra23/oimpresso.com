// As duas escritas que mais de uma tela da oficina pede: mudar a etapa e enviar o link de
// aprovação. O servidor decide; aqui só se pede e se mostra a resposta.

import { router } from '@inertiajs/react';
import { toast } from 'sonner';

/** Pede a ação do fluxo (ADR 0143). false = recusada, com o motivo já mostrado. */
export async function mudarEtapa(osId: number, actionKey: string): Promise<boolean> {
  try {
    const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content;
    const res = await fetch(`/oficina-auto/service-orders/${osId}/fsm/execute`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        ...(csrf ? { 'X-CSRF-TOKEN': csrf } : {}),
      },
      credentials: 'same-origin',
      body: JSON.stringify({ action_key: actionKey }),
    });
    if (res.ok) return true;
    const json = await res.json().catch(() => ({}));
    toast.error(json?.error ?? `Falha HTTP ${res.status}`);
  } catch (e) {
    toast.error(e instanceof Error ? e.message : 'Erro ao mudar a etapa');
  }
  return false;
}

/**
 * Envia (ou reenvia) o link + PIN por WhatsApp. true = o link entrou na fila de envio. O servidor
 * pode gravar o pedido e o link não sair (cliente sem celular, por exemplo): quem conta o que houve
 * é o aviso dele, mostrado pelo app.tsx a partir do flash. Por isso aqui não há aviso de sucesso.
 */
export function enviarLinkDeAprovacao(osId: number, only?: string[]): Promise<boolean> {
  return new Promise((resolve) => {
    let ok = false;
    router.post(`/oficina-auto/ordens-servico/${osId}/enviar-aprovacao`, {}, {
      preserveScroll: true,
      preserveState: true,
      ...(only ? { only: [...only, 'flash', 'errors'] } : {}),
      onSuccess: (pagina) => { ok = !(pagina.props.flash as { error?: string | null } | undefined)?.error; },
      onError: () => { toast.error('Não foi possível enviar o pedido de aprovação.'); },
      onFinish: () => resolve(ok),
    });
  });
}
