// Os filtros da lista de Compras (UC-CMP-18) e como eles vão para a URL.
export interface FiltrosDeCompras {
  q: string;
  stage: string;
  location_id?: number | null;
  supplier_id?: number | null;
  payment_status?: string;
  start_date?: string;
  end_date?: string;
}
export type MudancaDeFiltro = Partial<Record<keyof FiltrosDeCompras, string>>;

/** Só o que está ligado, para a URL. `all` é o "todas" que o servidor devolve em `stage`. */
export function filtrosNaUrl(f: FiltrosDeCompras): Record<string, string | number> {
  const { q, stage, location_id, supplier_id, payment_status, start_date, end_date } = f;
  const campos = { q, stage: stage === 'all' ? '' : stage, location_id, supplier_id, payment_status, start_date, end_date };
  return Object.fromEntries(Object.entries(campos).filter(([, v]) => v !== undefined && v !== null && v !== '')) as Record<string, string | number>;
}
