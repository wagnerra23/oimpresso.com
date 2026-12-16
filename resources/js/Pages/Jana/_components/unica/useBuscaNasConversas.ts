// "Procurar conversas" da tela única (UC-JUNICA-21): além do título, o servidor procura no que
// a pessoa e a Jana escreveram. Devolve id → trecho; null enquanto não há o que procurar.
import { useEffect, useState } from 'react';

export const MINIMO_BUSCA = 2;

export type Achados = Map<string, string | null>;

export function useBuscaNasConversas(url: string | undefined, termo: string, espera = 300): Achados | null {
  // Guarda o termo junto: resposta de uma busca antiga não vale para a nova.
  const [resposta, setResposta] = useState<{ q: string; achados: Achados } | null>(null);
  const q = termo.trim();

  useEffect(() => {
    if (!url || q.length < MINIMO_BUSCA) return;
    const ctl = new AbortController();
    const t = setTimeout(async () => {
      try {
        const r = await fetch(`${url}?q=${encodeURIComponent(q)}`, {
          headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
          signal: ctl.signal,
        });
        if (!r.ok) return;
        const j = (await r.json()) as { conversas?: { id: string; trecho: string | null }[] };
        setResposta({ q, achados: new Map((j.conversas ?? []).map((c) => [String(c.id), c.trecho ?? null])) });
      } catch {
        // Sem resposta, fica a busca pelo título, que roda no navegador.
      }
    }, espera);
    return () => {
      clearTimeout(t);
      ctl.abort();
    };
  }, [url, q, espera]);

  return url && q.length >= MINIMO_BUSCA && resposta?.q === q ? resposta.achados : null;
}
