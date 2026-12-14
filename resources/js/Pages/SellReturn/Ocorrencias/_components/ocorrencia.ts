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
  // Devolução gravada antes das ocorrências (aba "Anteriores"): só consulta.
  anterior: { rotulo: 'Anterior', tom: 'outline' },
};

/** Situação do pagamento da devolução ao cliente (payment_status do sell_return), como na lista antiga. */
export const SITUACAO_PAGAMENTO: Record<string, { rotulo: string; tom: 'success' | 'warning' | 'danger' }> = {
  paid: { rotulo: 'Pago', tom: 'success' },
  partial: { rotulo: 'Parcial', tom: 'warning' },
  due: { rotulo: 'A pagar', tom: 'danger' },
};

export const fmtBRL = (n: number): string =>
  new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(n || 0);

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

/** Leitura JSON (GET) das rotas de devolução, com a mesma resposta de `enviar`. */
export async function buscar<T = unknown>(url: string): Promise<Resposta<T>> {
  try {
    const res = await fetch(url, {
      method: 'GET',
      credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
    });
    const json = await res.json().catch(() => null);
    const mensagem = json?.mensagem ?? (res.ok ? 'Feito.' : `Não foi possível concluir (HTTP ${res.status}).`);
    return { ok: res.ok, status: res.status, mensagem: String(mensagem), dados: res.ok ? (json as T) : null };
  } catch {
    return { ok: false, status: 0, mensagem: 'Erro de rede. Tente de novo.', dados: null };
  }
}
