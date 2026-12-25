// O que o terminal conversa com o servidor. Ele manda o código da peça e recebe a sacola pronta; não faz conta de dinheiro.
export interface ItemDaSacola { id: number; variation_id: number; nome: string; quantidade: number; preco: number; cheio: number; total: number; tirar: boolean }
export interface Estado {
  situacao: 'vazio' | 'montando' | 'aguardando' | 'pago' | 'cancelado' | 'expirado' | 'abandonado';
  itens: ItemDaSacola[]; pecas: number; total: number; codigo?: string | null; conferir?: boolean; motivo?: string | null; chamou: boolean;
  sacola: { variation_id: number; nome: string; preco: number } | null;
}
export type Resposta<T> = { ok: true; dados: T } | { ok: false; mensagem: string };

const SEM_REDE = 'Sem conexão agora. Espere um pouco ou chame a atendente.';

/** Aparelho que fica dias ligado: se a página venceu (419) ou o terminal foi desligado (401), recarrega em vez de travar. */
export async function pedir<T = Estado>(rota: string, corpo?: Record<string, unknown>): Promise<Resposta<T>> {
  try {
    const r = await fetch(`/loja/autoatendimento/${rota}`, {
      method: corpo ? 'POST' : 'GET', credentials: 'same-origin', ...(corpo ? { body: JSON.stringify(corpo) } : {}),
      headers: { ...(corpo ? { 'Content-Type': 'application/json' } : {}), Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '' },
    });
    const j = (await r.json().catch(() => null)) as (T & { message?: string; errors?: Record<string, string[]> }) | null;
    if (r.ok && j) return { ok: true, dados: j };
    if (r.status === 401 || r.status === 419) window.location.reload();
    return { ok: false, mensagem: (r.status < 500 && (Object.values(j?.errors ?? {})[0]?.[0] ?? j?.message)) || SEM_REDE };
  } catch {
    return { ok: false, mensagem: SEM_REDE };
  }
}

/** O total com as sacolas que o cliente escolheu, em centavos inteiros: o servidor confere e recusa se não bater. */
export const totalComSacolas = (e: Pick<Estado, 'total' | 'sacola'>, sacolas: number) => (Math.round(e.total * 100) + Math.round((e.sacola?.preco ?? 0) * 100) * sacolas) / 100;
