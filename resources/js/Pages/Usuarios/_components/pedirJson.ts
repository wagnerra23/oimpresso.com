// JSON da tela Usuários: mesmo cabeçalho que o excluir já usava (XSRF + X-Requested-With).

function xsrf(): string {
  return decodeURIComponent(document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
}

export async function pedirJson<T>(url: string, metodo = 'GET', corpo?: unknown): Promise<{ ok: boolean; status: number; dados: T | null }> {
  const r = await fetch(url, {
    method: metodo,
    credentials: 'same-origin',
    headers: {
      Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': xsrf(),
      ...(corpo !== undefined ? { 'Content-Type': 'application/json' } : {}),
    },
    body: corpo !== undefined ? JSON.stringify(corpo) : undefined,
  });
  const dados = (await r.json().catch(() => null)) as T | null;
  return { ok: r.ok, status: r.status, dados };
}
