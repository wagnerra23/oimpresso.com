// POST de JSON (ou de arquivo, com FormData) para o próprio servidor, com os erros de validação do Laravel já por campo (o primeiro de cada um).
export type RespostaJson<T> = { ok: true; dados: T; erros: Record<string, never> } | { ok: false; dados: null; erros: Record<string, string> };

const FALHOU = 'Não deu para salvar. Confira a internet e tente de novo.';

export async function enviarJson<T = Record<string, unknown>>(url: string, corpo: Record<string, unknown> | FormData): Promise<RespostaJson<T>> {
  try {
    const r = await fetch(url, {
      method: 'POST',
      headers: {
        // Com arquivo, quem escreve o Content-Type (e a divisa) é o navegador.
        ...(corpo instanceof FormData ? {} : { 'Content-Type': 'application/json' }), Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '',
      },
      credentials: 'same-origin', body: corpo instanceof FormData ? corpo : JSON.stringify(corpo),
    });
    const json = (await r.json().catch(() => null)) as (T & { errors?: Record<string, string[]>; message?: string }) | null;
    if (r.ok) return { ok: true, dados: json as T, erros: {} };
    const erros = Object.fromEntries(Object.entries(json?.errors ?? {}).map(([campo, l]) => [campo, l[0] ?? '']));
    if (Object.keys(erros).length > 0) return { ok: false, dados: null, erros };
    // Mensagem do servidor só quando ele recusou de propósito (4xx com texto); o resto é falha.
    return { ok: false, dados: null, erros: { geral: r.status === 403 ? 'Seu papel não permite fazer isto.' : (r.status < 500 && json?.message) || FALHOU } };
  } catch {
    return { ok: false, dados: null, erros: { geral: FALHOU } };
  }
}
