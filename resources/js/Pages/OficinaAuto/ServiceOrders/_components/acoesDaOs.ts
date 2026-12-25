// As duas escritas que mais de uma tela da oficina pede: mudar a etapa e enviar o link de
// aprovação. O servidor decide; aqui só se pede e se mostra a resposta.

import { router } from '@inertiajs/react';
import { toast } from 'sonner';
import { pedir } from '../../_components/recursos/api';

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

export interface AprovacaoEmMaos { os: number; link: string; codigo: string; motivo: string; celular: string | null }

/**
 * Pede a aprovação do cliente. ok = o pedido foi aceito; `emMaos` traz o link e o código quando o
 * WhatsApp não manda, para a pessoa mandar. O servidor diz o que houve, e o aviso dele é mostrado aqui.
 */
export async function enviarLinkDeAprovacao(osId: number, only?: string[]): Promise<{ ok: boolean; emMaos: AprovacaoEmMaos | null }> {
  try {
    const r = await pedir<{ ok: boolean; msg: string; em_maos: AprovacaoEmMaos | null }>(`ordens-servico/${osId}/enviar-aprovacao`, 'POST');
    if (r.ok) toast.success(r.msg);
    else toast.error(r.msg);
    if (only) router.reload({ only });
    return { ok: r.ok, emMaos: r.em_maos };
  } catch (e) {
    toast.error(e instanceof Error ? e.message : 'Não foi possível enviar o pedido de aprovação.');
    return { ok: false, emMaos: null };
  }
}
