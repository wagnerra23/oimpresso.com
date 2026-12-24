// Pedido às rotas das funções por empresa. O servidor decide; aqui só se pede e se mostra o motivo da recusa.

export interface Resposta { ok?: boolean; msg?: string; aviso?: string | null; [chave: string]: unknown }

/** O número do código não ajuda quem está no balcão. */
function motivo(status: number, json: { message?: string; errors?: Record<string, string[]>; limite_ia?: unknown }): string {
  const daRegra = Object.values(json.errors ?? {})[0]?.[0];
  if (daRegra) return daRegra;
  if (status === 419 || status === 401) return 'Sua sessão terminou. Atualize a tela e entre de novo.';
  if (status === 429 && json.limite_ia && json.message) return json.message; // o limite de IA da empresa explica o que fazer
  if (status === 429) return 'Muitos pedidos seguidos. Espere um minuto e tente de novo.';
  if (status >= 500) return 'O servidor não respondeu. Tente de novo em instantes.';
  return json.message || (status === 403 ? 'Você não tem permissão para isto.' : 'Não foi possível concluir.');
}

export async function pedir<T = Resposta>(url: string, metodo: 'GET' | 'POST' | 'PUT' | 'PATCH' = 'GET', corpo?: unknown): Promise<T> {
  let res: Response;
  const arquivo = corpo instanceof FormData; // o navegador escreve o Content-Type com a divisão das partes
  try {
    res = await fetch(url.startsWith('/') ? url : `/oficina-auto/${url}`, {
      method: metodo,
      credentials: 'same-origin',
      headers: {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        ...(metodo === 'GET' ? {} : {
          ...(arquivo ? {} : { 'Content-Type': 'application/json' }),
          'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '',
        }),
      },
      ...(metodo === 'GET' ? {} : { body: arquivo ? corpo : JSON.stringify(corpo ?? {}) }),
    });
  } catch {
    throw new Error('Sem conexão. Confira a internet e tente de novo.');
  }
  const json = await res.json().catch(() => ({}));
  if (!res.ok) throw new Error(motivo(res.status, json));
  return json as T;
}
