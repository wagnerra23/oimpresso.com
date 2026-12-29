// Chamada aos endpoints JSON da Blade das mesas (POST/PUT/DELETE /modules/tables), fora do arquivo do
// componente para o Fast Refresh (react-refresh/only-export-components).
export interface Local { id: number; nome: string }
export type Erros = Partial<Record<'name' | 'description' | 'location_id' | 'geral', string>>;

const csrf = () => (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';

/** Chama um endpoint JSON da Blade e devolve os erros por campo (vazio = gravou). */
export async function chamarMesa(url: string, method: 'POST' | 'PUT' | 'DELETE', corpo?: object): Promise<Erros> {
  const r = await fetch(url, {
    method, credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
    body: corpo ? JSON.stringify(corpo) : undefined,
  }).catch(() => null);
  const json = (await r?.json().catch(() => null)) as { success?: boolean; msg?: string; errors?: Record<string, string[]> } | null;
  if (r?.status === 422 && json?.errors) {
    return Object.fromEntries(Object.entries(json.errors).map(([k, v]) => [k, v[0]])) as Erros;
  }
  if (!r?.ok || !json?.success) return { geral: json?.msg ?? 'Não foi possível salvar a mesa.' };
  return {};
}
