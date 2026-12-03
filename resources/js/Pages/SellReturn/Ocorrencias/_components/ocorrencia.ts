// Peças comuns das telas de ocorrências de devolução de venda (ADR 0465, onda 1, passo 3).

/** Rótulo e tom (StatusBadge do DS) de cada estado — protótipo Devolução V3.2, `.pill`. */
export const ESTADOS: Record<string, { rotulo: string; tom: 'outline' | 'warning' | 'success' | 'info' | 'danger' }> = {
  rascunho: { rotulo: 'Rascunho', tom: 'outline' },
  aguardando_recebimento: { rotulo: 'Aguardando recebimento', tom: 'warning' },
  nota_autorizada: { rotulo: 'Nota autorizada', tom: 'success' },
  financeiro_pendente: { rotulo: 'Financeiro pendente', tom: 'warning' },
  em_producao: { rotulo: 'Em produção', tom: 'warning' },
  concluida: { rotulo: 'Concluída', tom: 'success' },
  cancelada: { rotulo: 'Cancelada', tom: 'outline' },
};

export const fmtBRL = (n: number): string =>
  new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(n || 0);

export const fmtQtd = (n: number): string => new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 4 }).format(n || 0);

/** "2026-12-03 10:15:00" → "03/12/2026". */
export const fmtData = (valor: string | null): string => {
  const partes = (String(valor || '').split(/[ T]/)[0] ?? '').split('-');
  return partes.length === 3 ? `${partes[2]}/${partes[1]}/${partes[0]}` : String(valor ?? '');
};

/** Texto pt-BR ("1.234,5") → número. Vazio = 0. */
export const numBR = (texto: string): number => {
  const t = String(texto ?? '').trim();
  if (t === '') return 0;
  const n = Number(t.replace(/\./g, '').replace(',', '.'));
  return Number.isFinite(n) ? n : NaN;
};

function csrf(): string {
  return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
}

export interface Resposta<T = unknown> {
  ok: boolean;
  status: number;
  mensagem: string;
  dados: T | null;
}

/** Chamada JSON às rotas de devolução. 422 traz `mensagem` (regra do serviço) ou `errors` (validação). */
export async function enviar<T = unknown>(url: string, metodo: 'POST' | 'PUT' | 'DELETE', corpo?: unknown): Promise<Resposta<T>> {
  try {
    const res = await fetch(url, {
      method: metodo,
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': csrf(),
      },
      body: corpo === undefined ? undefined : JSON.stringify(corpo),
    });
    const json = await res.json().catch(() => null);
    const erros = json?.errors ? Object.values(json.errors as Record<string, string[]>).flat() : [];
    const mensagem = json?.mensagem ?? erros[0] ?? (res.ok ? 'Feito.' : `Não foi possível concluir (HTTP ${res.status}).`);
    return { ok: res.ok, status: res.status, mensagem: String(mensagem), dados: res.ok ? (json as T) : null };
  } catch {
    return { ok: false, status: 0, mensagem: 'Erro de rede. Tente de novo.', dados: null };
  }
}
