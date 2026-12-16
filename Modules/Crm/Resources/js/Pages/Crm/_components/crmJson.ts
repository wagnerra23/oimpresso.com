// Chamada JSON das gavetas e ações de linha do CRM (onda F-backend, 2026-12-14).
// Manda o CSRF da meta e `X-Requested-With` (os controllers legados decidem por `ajax()`).
// Erro de validação (422) volta em `erros`, um texto por campo, para ligar ao campo da gaveta.

export interface CrmJsonResposta<T> {
  ok: boolean;
  status: number;
  dados: T | null;
  msg: string | null;
  erros: Record<string, string>;
}

const csrf = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

export async function crmJson<T = Record<string, unknown>>(
  url: string,
  metodo: 'GET' | 'POST' | 'PATCH' | 'DELETE' = 'GET',
  corpo?: unknown,
): Promise<CrmJsonResposta<T>> {
  try {
    const res = await fetch(url, {
      method: metodo,
      credentials: 'same-origin',
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': csrf(),
        'X-Requested-With': 'XMLHttpRequest',
      },
      body: corpo === undefined ? undefined : JSON.stringify(corpo),
    });
    const json = (await res.json().catch(() => null)) as (T & { msg?: string; message?: string; errors?: Record<string, string[]> }) | null;
    const erros: Record<string, string> = {};
    Object.entries(json?.errors ?? {}).forEach(([campo, lista]) => { erros[campo] = lista[0] ?? ''; });
    const ok = res.ok && (json as { success?: boolean } | null)?.success !== false;
    return { ok, status: res.status, dados: json, msg: json?.msg ?? (res.status === 403 ? 'Você não tem permissão para isso.' : null), erros };
  } catch {
    return { ok: false, status: 0, dados: null, msg: 'Sem conexão. Tente de novo.', erros: {} };
  }
}
