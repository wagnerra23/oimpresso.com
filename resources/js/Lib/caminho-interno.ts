/** Caminho interno: começa com "/" e não com "//" nem "/\" (que o navegador lê como outro host). */
export function caminhoInterno(valor: string | null | undefined): string | null {
  if (!valor) return null;
  const v = valor.trim();
  if (!v.startsWith('/') || v.startsWith('//') || v.startsWith('/\\')) return null;
  // Quebra de linha e tab no meio do caminho: o navegador as descarta e o resto pode virar outro host.
  if ([...v].some((c) => c.charCodeAt(0) < 32)) return null;
  return v;
}
