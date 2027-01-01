import type { Acao } from './AcaoDaRecusa';

export interface PreviaDoServidor<R = unknown> {
  xml: string | null;
  avisos: string[];
  message?: string;
  acao?: Acao | null;
  resumo?: R | null;
  /** A prévia não chegou por um problema do caminho, não da nota: vale pedir outra vez. */
  deNovo?: boolean;
}

const NADA = 'Nada foi enviado.';

/** Pede a prévia e, quando ela não vem, diz o que houve. */
export async function pedirPrevia<R>(url: string): Promise<PreviaDoServidor<R>> {
  const falhou = (message: string): PreviaDoServidor<R> => ({ xml: null, avisos: [], message: `${message} ${NADA}`, deNovo: true });
  const res = await fetch(url, {
    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
    credentials: 'same-origin',
  }).catch(() => null);
  if (!res) return falhou('A prévia não veio: o computador ou o celular ficou sem conexão com o sistema.');
  if (res.status === 401 || res.status === 419) return falhou('A sua entrada no sistema venceu. Atualize a página e entre de novo.');
  if (res.status === 403) return falhou('O seu usuário não tem permissão para ver esta nota.');
  if (res.status === 404) return falhou('Esta venda não foi encontrada, ou o seu usuário não a alcança.');

  const json = (await res.json().catch(() => null)) as (Partial<PreviaDoServidor<R>> & { message?: string }) | null;
  // Página da hospedagem no lugar da resposta (conferência do navegador, manutenção): passa em instantes.
  if (!json) return falhou(`O servidor respondeu outra página no lugar da prévia (código ${res.status}). Espere alguns segundos.`);
  if (!json.xml && !json.message) return falhou(`O servidor não montou a prévia e não disse o motivo (código ${res.status}).`);
  return { xml: json.xml ?? null, avisos: json.avisos ?? [], message: json.message, acao: json.acao ?? null, resumo: json.resumo ?? null, deNovo: res.status >= 500 };
}
