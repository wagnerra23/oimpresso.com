// Pedido em JSON às rotas da conversa, com a mensagem de erro que o servidor escreveu para a pessoa.
export async function pedir<T = { ok: boolean }>(url: string, metodo: 'GET' | 'POST' | 'DELETE' = 'GET', corpo?: unknown): Promise<T> {
  const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
  let r: Response;
  try {
    r = await fetch(url, {
      method: metodo,
      credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', ...(metodo === 'GET' ? {} : { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf }) },
      body: corpo === undefined ? undefined : JSON.stringify(corpo),
    });
  } catch {
    throw new Error('Sem conexão com o servidor. Confira a internet e tente de novo.');
  }
  const dados = await r.json().catch(() => ({}));
  if (!r.ok) {
    const primeiro = dados?.errors ? Object.values(dados.errors as Record<string, string[]>)[0]?.[0] : undefined;
    throw new Error(primeiro ?? dados?.message ?? dados?.error ?? 'Não deu certo agora. Tente de novo.');
  }
  return dados as T;
}

/** "2026-12-24 14:05:00" (hora da empresa) → "24/12 14:05". Sem passar por Date: o fuso do navegador não muda a hora. */
export function horaCurta(gravada: string | null | undefined): string {
  const m = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/.exec(gravada ?? '');
  return m ? `${m[3]}/${m[2]} ${m[4]}:${m[5]}` : '';
}

export function duracao(segundos: number | null | undefined): string {
  if (segundos === null || segundos === undefined) return '—';
  const min = Math.round(segundos / 60);
  if (min < 60) return `${min} min`;
  const h = Math.floor(min / 60);
  return h < 48 ? `${h}h${String(min % 60).padStart(2, '0')}` : `${Math.floor(h / 24)} dias`;
}
