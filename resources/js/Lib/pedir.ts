// Chamada JSON ao servidor com a mensagem de erro que a pessoa lê. Usada pela nota do fornecedor (US-COM-003), pela
// contagem (US-ESTOQUE-008) e pela cotação (US-COM-031).

const csrf = () => document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';

/** Chama o servidor e devolve o corpo, ou lança com a mensagem que a pessoa lê. */
export async function pedir<T>(url: string, corpo?: FormData | Record<string, unknown>): Promise<T> {
  const arquivo = corpo instanceof FormData;
  const r = await fetch(url, {
    method: corpo ? 'POST' : 'GET',
    credentials: 'same-origin',
    headers: {
      Accept: 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
      ...(corpo ? { 'X-CSRF-TOKEN': csrf() } : {}),
      ...(corpo && !arquivo ? { 'Content-Type': 'application/json' } : {}),
    },
    ...(corpo ? { body: arquivo ? corpo : JSON.stringify(corpo) } : {}),
  }).catch(() => null);
  const json = (await r?.json().catch(() => null)) as (T & { message?: string }) | null;
  if (!r?.ok || !json) {
    throw new Error(r?.status === 403 ? 'Você não tem permissão para isso.' : (r?.status === 422 && json?.message) || 'Não foi possível falar com o servidor. Tente de novo.');
  }
  return json;
}
