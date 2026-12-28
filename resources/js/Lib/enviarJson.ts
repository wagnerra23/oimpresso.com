import { novaChaveDeEnvio } from '@/Lib/chave-de-envio';

// POST de JSON (ou de arquivo, com FormData) para o próprio servidor, com os erros de validação do Laravel já por campo (o primeiro de cada um).
export type RespostaJson<T> = { ok: true; dados: T; erros: Record<string, never> } | { ok: false; dados: null; erros: Record<string, string> };

const FALHOU = 'Não deu para salvar. Confira a internet e tente de novo.';
/** Durante a publicação de uma versão o servidor responde 503: nada foi gravado, e a internet da loja está boa. */
export const ATUALIZANDO = 'O sistema está sendo atualizado, tente de novo em instantes.';

/**
 * Clique duplo e reenvio. Enquanto um envio está no caminho, outro igual espera a mesma resposta. Se a rede caiu ou o
 * servidor falhou, não se sabe se gravou: a próxima tentativa igual leva a mesma chave, e o servidor
 * (App\\Services\\Loja\\EnvioUnico) grava uma vez só. Depois de uma resposta clara, a chave é outra.
 */
const noCaminho = new Map<string, Promise<RespostaJson<unknown>>>();
const emDuvida = new Map<string, string>();

export function enviarJson<T = Record<string, unknown>>(url: string, corpo: Record<string, unknown> | FormData): Promise<RespostaJson<T>> {
  if (corpo instanceof FormData) return enviar<T>(url, corpo, novaChaveDeEnvio()).then(([r]) => r);
  const envio = `${url}|${JSON.stringify(corpo)}`;
  const igual = noCaminho.get(envio);
  if (igual) return igual as Promise<RespostaJson<T>>;
  const chave = emDuvida.get(envio) ?? novaChaveDeEnvio();
  const promessa = enviar<T>(url, corpo, chave).then(([r, claro]) => {
    if (claro) emDuvida.delete(envio);
    else emDuvida.set(envio, chave);
    noCaminho.delete(envio);
    return r;
  });
  noCaminho.set(envio, promessa as Promise<RespostaJson<unknown>>);
  return promessa;
}

/** A resposta, e se ela diz com certeza se gravou ou não. */
async function enviar<T>(url: string, corpo: Record<string, unknown> | FormData, chave: string): Promise<[RespostaJson<T>, boolean]> {
  try {
    const r = await fetch(url, {
      method: 'POST',
      headers: {
        // Com arquivo, quem escreve o Content-Type (e a divisa) é o navegador.
        ...(corpo instanceof FormData ? {} : { 'Content-Type': 'application/json' }), Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest',
        'X-Chave-De-Envio': chave,
        'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '',
      },
      credentials: 'same-origin', body: corpo instanceof FormData ? corpo : JSON.stringify(corpo),
    });
    const json = (await r.json().catch(() => null)) as (T & { errors?: Record<string, string[]>; message?: string }) | null;
    if (r.ok) return [{ ok: true, dados: json as T, erros: {} }, true];
    if (r.status === 503 && !json?.errors) return [{ ok: false, dados: null, erros: { geral: ATUALIZANDO } }, false];
    const erros = Object.fromEntries(Object.entries(json?.errors ?? {}).map(([campo, l]) => [campo, l[0] ?? '']));
    if (Object.keys(erros).length > 0) return [{ ok: false, dados: null, erros }, r.status < 500];
    // Mensagem do servidor só quando ele recusou de propósito (4xx com texto); o resto é falha.
    return [{ ok: false, dados: null, erros: { geral: r.status === 403 ? 'Seu papel não permite fazer isto.' : (r.status < 500 && json?.message) || FALHOU } }, r.status < 500];
  } catch {
    return [{ ok: false, dados: null, erros: { geral: FALHOU } }, false];
  }
}
