// Chamada à API da gráfica: a recusa do servidor vira erro com a mensagem dele.
const API = '/comunicacao-visual/api';

export type AgirNoPainel = (fn: () => Promise<unknown>, recarregar?: string[]) => void;

export async function chamar(metodo: string, url: string, corpo?: unknown): Promise<unknown> {
  const csrf = (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';
  const res = await fetch(`${API}/${url}`, {
    method: metodo,
    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
    ...(corpo === undefined ? {} : { body: JSON.stringify(corpo) }),
  });
  const data = await res.json().catch(() => null);
  if (!res.ok) {
    const campo = data?.errors ? (Object.values(data.errors)[0] as string[] | undefined)?.[0] : undefined;
    throw new Error(campo || data?.message || `Não deu certo agora (erro ${res.status}).`);
  }
  return data;
}
