/** O número da OS já nasce como "OS-2026-00001": o rótulo não repete "OS". */
export const comPrefixo = (numero: string | null | undefined): string => (/^OS\b/i.test(numero ?? '') ? String(numero) : `OS ${numero ?? ''}`.trim());

const CATEGORIAS: Record<string, string> = { plotter_vinil: 'Vinil de recorte', vinil_adesivo: 'Vinil adesivo', acm: 'ACM', pvc: 'PVC', mdf: 'MDF' };

/** Categoria do material como a pessoa lê; a que ela mesma digitou fica igual. */
export const rotuloDaCategoria = (c: string): string =>
  CATEGORIAS[c.toLowerCase()] ?? (c.includes('_') || c === c.toLowerCase() ? (c.charAt(0).toUpperCase() + c.slice(1)).replace(/_/g, ' ') : c);
