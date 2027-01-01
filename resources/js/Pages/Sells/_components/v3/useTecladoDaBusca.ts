/**
 * Teclado da busca de produto da Venda V3 (UC-V461): seta escolhe, Enter abre o lançamento, Esc limpa.
 *
 * O leitor de código de barras digita e manda Enter antes de a busca responder: o Enter fica
 * guardado e só abre sozinho o produto de código igual ao lido, ou o único achado. Com vários, a
 * lista aparece e a pessoa escolhe — abrir o primeiro de uma lista que ela não viu é erro de item.
 */
import { useEffect, useState, type KeyboardEvent } from 'react';

export type AchadoDaBusca = { sku: string; ean?: string | null; fabrica?: string | null };

/** Posição do produto cujo SKU, EAN ou código de fábrica é o texto digitado; -1 quando não há. */
export function posicaoDoCodigo(achados: AchadoDaBusca[], busca: string): number {
  const alvo = busca.trim().toLowerCase();
  if (!alvo) return -1;
  return achados.findIndex((p) => [p.sku, p.ean, p.fabrica].some((c) => c?.trim().toLowerCase() === alvo));
}

export function useTecladoDaBusca<T extends AchadoDaBusca>({
  busca,
  achados,
  buscando,
  aoEscolher,
  aoLimpar,
}: {
  busca: string;
  achados: T[];
  buscando: boolean;
  aoEscolher: (p: T) => void;
  aoLimpar: () => void;
}) {
  const [destacado, setDestacado] = useState(0);
  const [enterGuardado, setEnterGuardado] = useState(false);

  useEffect(() => {
    setDestacado(0);
    setEnterGuardado(false);
  }, [busca]);

  /* Decide na primeira passada depois da resposta. */
  useEffect(() => {
    if (!enterGuardado || buscando) return;
    setEnterGuardado(false);
    const pos = posicaoDoCodigo(achados, busca);
    const p = achados[pos >= 0 ? pos : achados.length === 1 ? 0 : -1];
    if (p) aoEscolher(p);
  }, [enterGuardado, buscando, achados, busca, aoEscolher]);

  const aoTeclar = (e: KeyboardEvent<HTMLInputElement>) => {
    if (e.nativeEvent.isComposing || e.ctrlKey || e.metaKey) return;
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      if (achados.length === 0) return;
      e.preventDefault();
      const passo = e.key === 'ArrowDown' ? 1 : -1;
      setDestacado((d) => (Math.min(d, achados.length - 1) + passo + achados.length) % achados.length);
    } else if (e.key === 'Enter') {
      if (!busca.trim()) return;
      e.preventDefault();
      if (buscando) {
        setEnterGuardado(true);
        return;
      }
      /* Seta usada vale a escolha dela; sem seta, código exato vence o primeiro da lista. */
      const pos = destacado === 0 ? posicaoDoCodigo(achados, busca) : -1;
      const p = achados[pos >= 0 ? pos : destacado];
      if (p) aoEscolher(p);
    } else if (e.key === 'Escape' && busca) {
      e.preventDefault();
      aoLimpar();
    }
  };

  return { destacado: Math.min(destacado, Math.max(achados.length - 1, 0)), aoTeclar };
}
