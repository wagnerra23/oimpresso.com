// Onda F backend (2026-12-14) · baixa um relatório do Ponto e DEVOLVE o desfecho para a tela, em vez de
// navegar até o arquivo (onde erro e demora ficavam invisíveis). Só leitura: o endpoint é o GET
// `/ponto/relatorios/{chave}`, que não grava nada.
//
// Erro: o servidor responde JSON quando o pedido diz `Accept: application/json` — 422 traz a mensagem do
// gerador ("AFD indisponível: …"), a validação traz `errors`, 404/501 têm frase fixa aqui. Tempo esgotado:
// passado o limite, o pedido é cancelado (AbortController) e a tela diz isso.

export const LIMITE_RELATORIO_MS = 60_000;

export type ResultadoRelatorio = { ok: true; nome: string } | { ok: false; erro: string };

const FRASE_POR_STATUS: Record<number, string> = {
  403: 'Você não tem permissão para gerar este relatório.',
  404: 'Colaborador não encontrado nesta empresa.',
  419: 'A sessão expirou. Recarregue a página e tente de novo.',
  501: 'O sistema ainda não gera este relatório.',
};

/** Nome do arquivo do `Content-Disposition` (`filename="…"` ou `filename*=UTF-8''…`). */
export function nomeDoArquivo(disposicao: string | null): string | null {
  if (!disposicao) return null;
  const estrela = /filename\*=UTF-8''([^;]+)/i.exec(disposicao);
  if (estrela?.[1]) {
    try { return decodeURIComponent(estrela[1].trim()); } catch { /* cai no filename simples */ }
  }
  const simples = /filename="?([^";]+)"?/i.exec(disposicao);
  return simples?.[1]?.trim() || null;
}

async function mensagemDoErro(res: Response): Promise<string> {
  let corpo: { message?: unknown; errors?: Record<string, unknown> } | null = null;
  try { corpo = await res.json(); } catch { corpo = null; }
  const primeiroErro = corpo?.errors ? Object.values(corpo.errors).flat()[0] : null;
  if (typeof primeiroErro === 'string' && primeiroErro) return primeiroErro;
  if (res.status === 422 && typeof corpo?.message === 'string' && corpo.message) return corpo.message;
  return FRASE_POR_STATUS[res.status]
    ?? 'Não foi possível gerar o relatório agora. Nada foi alterado — tente de novo em instantes.';
}

export async function baixarRelatorio(
  url: string,
  nomePadrao: string,
  limiteMs: number = LIMITE_RELATORIO_MS,
): Promise<ResultadoRelatorio> {
  const ctrl = new AbortController();
  const relogio = setTimeout(() => ctrl.abort(), limiteMs);
  try {
    const res = await fetch(url, {
      credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      signal: ctrl.signal,
    });
    if (!res.ok) return { ok: false, erro: await mensagemDoErro(res) };

    const nome = nomeDoArquivo(res.headers.get('Content-Disposition')) ?? nomePadrao;
    const blob = await res.blob();
    const href = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = href;
    a.download = nome;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(href), 1_000);
    return { ok: true, nome };
  } catch {
    if (ctrl.signal.aborted) {
      return {
        ok: false,
        erro: `O relatório demorou mais de ${Math.round(limiteMs / 1000)} segundos e foi cancelado. Tente de novo ou escolha um período menor.`,
      };
    }
    return { ok: false, erro: 'Sem conexão com o servidor. Confira a internet e tente de novo.' };
  } finally {
    clearTimeout(relogio);
  }
}
