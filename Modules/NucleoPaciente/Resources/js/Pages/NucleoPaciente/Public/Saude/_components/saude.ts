// Utilitários das telas de saúde do app (US-ASSOC-040 a 043): POST com CSRF, recado de erro e data curta.
// Fora do componente para o Fast Refresh (react-refresh/only-export-components).

export const csrf = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

/** POST no app (JSON ou multipart). Devolve o status e o corpo; quem chama decide o recado. */
export async function enviar(url: string, corpo: FormData | Record<string, unknown>): Promise<{ status: number; dados: Record<string, unknown> }> {
  const multipart = corpo instanceof FormData;
  const r = await fetch(url, {
    method: 'POST',
    credentials: 'same-origin',
    headers: {
      'X-CSRF-TOKEN': csrf(),
      Accept: 'application/json',
      ...(multipart ? {} : { 'Content-Type': 'application/json' }),
    },
    body: multipart ? corpo : JSON.stringify(corpo),
  });
  const dados = (await r.json().catch(() => ({}))) as Record<string, unknown>;

  return { status: r.status, dados };
}

/** Primeira mensagem de validação (422) ou um recado simples. */
export function recado(dados: Record<string, unknown>, padrao = 'Não deu certo. Tente de novo.'): string {
  const erros = dados.errors as Record<string, string[]> | undefined;
  const primeiro = erros ? Object.values(erros)[0]?.[0] : undefined;

  return primeiro ?? padrao;
}

export const dataCurta = (iso: string) =>
  new Intl.DateTimeFormat('pt-BR', { day: '2-digit', month: '2-digit', year: 'numeric' }).format(new Date(iso.length === 10 ? `${iso}T12:00:00` : iso));
