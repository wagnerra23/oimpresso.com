// Chamadas JSON das telas da clínica (mesmo padrão do portal do associado): CSRF do <meta>, sessão do navegador.
const csrf = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

export async function chamar<T = Record<string, unknown>>(metodo: 'POST' | 'PUT' | 'PATCH' | 'DELETE', url: string, corpo?: unknown): Promise<{ ok: boolean; status: number; json: T & { erro?: string; message?: string; errors?: Record<string, string[]> } }> {
  const res = await fetch(url, {
    method: metodo,
    credentials: 'same-origin',
    headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
    body: corpo === undefined ? undefined : JSON.stringify(corpo),
  });
  const json = (await res.json().catch(() => ({}))) as T & { erro?: string; message?: string; errors?: Record<string, string[]> };
  return { ok: res.ok, status: res.status, json };
}

/** Primeira mensagem de erro legível da resposta (validação, 403 com motivo, ou genérica). */
export function mensagemDeErro(json: { erro?: string; message?: string; errors?: Record<string, string[]> }): string {
  const primeiro = json.errors ? Object.values(json.errors)[0]?.[0] : undefined;
  return primeiro ?? json.erro ?? 'Não deu certo agora. Tente de novo em instantes.';
}

export const dataBr = (iso: string | null | undefined) => (iso ? iso.slice(0, 10).split('-').reverse().join('/') : '—');