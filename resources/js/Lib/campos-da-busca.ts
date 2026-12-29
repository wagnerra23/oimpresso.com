// Em quais campos a busca de produto da venda procura (UC-V456): a escolha do operador, guardada no
// navegador dele. É o "Configurar busca" do sistema antigo (configure_search_modal.blade.php), usado
// pela Venda V3 e pela busca das outras telas (Sells/_components/ProductSearchAutocomplete).

export const ALL_SEARCH_FIELDS = [
  { key: 'name', label: 'Nome do produto' },
  { key: 'sku', label: 'SKU' },
  { key: 'ean', label: 'EAN (código de barras)' },
  { key: 'lot', label: 'Lote' },
  { key: 'product_custom_field1', label: 'Campo personalizado 1' },
  { key: 'product_custom_field2', label: 'Campo personalizado 2' },
  { key: 'product_custom_field3', label: 'Campo personalizado 3' },
  { key: 'product_custom_field4', label: 'Campo personalizado 4' },
] as const;

/** Nomes que a empresa deu aos campos personalizados do produto: `{ 1: 'Referência' }`. */
export type NomesDosCampos = Partial<Record<string, string>>;

export const DEFAULT_SEARCH_FIELDS = ['name', 'sku', 'ean', 'lot'] as const;

/** Escolha feita antes de o EAN ser uma opção à parte (até 2026-12-29). Só é lida, nunca regravada. */
const CHAVE_ANTIGA = 'oimpresso.sells.product_search_fields';
export const SEARCH_FIELDS_STORAGE_KEY = 'oimpresso.sells.product_search_fields.v2';

function lerChave(chave: string): string[] | null {
  const raw = window.localStorage.getItem(chave);
  if (!raw) return null;
  const parsed: unknown = JSON.parse(raw);
  if (!Array.isArray(parsed)) return null;
  const validos = new Set<string>(ALL_SEARCH_FIELDS.map((f) => f.key));
  const campos = parsed.filter((k): k is string => typeof k === 'string' && validos.has(k));
  // Nenhum campo cairia no padrão do servidor (nome e SKU), que não é o que a tela mostra marcado.
  return campos.length > 0 ? campos : null;
}

export function loadSearchFields(): string[] {
  if (typeof window === 'undefined') return [...DEFAULT_SEARCH_FIELDS];
  try {
    const nova = lerChave(SEARCH_FIELDS_STORAGE_KEY);
    if (nova) return nova;
    const antiga = lerChave(CHAVE_ANTIGA);
    // Quem procurava pelo SKU já achava pelo EAN: a escolha antiga entra com os dois marcados.
    if (antiga) return antiga.includes('sku') ? [...antiga, 'ean'] : antiga;
  } catch {
    // Conteúdo inválido ou armazenamento bloqueado: vale o padrão.
  }
  return [...DEFAULT_SEARCH_FIELDS];
}

export function saveSearchFields(fields: string[]): void {
  if (typeof window === 'undefined') return;
  try {
    window.localStorage.setItem(SEARCH_FIELDS_STORAGE_KEY, JSON.stringify(fields));
  } catch {
    // Sem espaço ou aba privada: a escolha vale só até fechar a tela.
  }
}

/** Marca ou desmarca um campo. Desmarcar o último volta para o nome: a busca nunca fica sem campo. */
export function alternarCampo(atuais: string[], key: string): string[] {
  const next = atuais.includes(key) ? atuais.filter((k) => k !== key) : [...atuais, key];
  return next.length > 0 ? next : ['name'];
}

/**
 * Põe a escolha nos parâmetros de `/products/list`. No servidor o SKU leva o EAN junto, porque as
 * telas que só mandam `sku` já achavam pelos dois; `sem_ean` é quem desmarcou o EAN.
 */
export function juntarCamposDaBusca(q: URLSearchParams, campos: string[]): URLSearchParams {
  campos.forEach((c) => q.append('search_fields[]', c));
  if (campos.includes('sku') && !campos.includes('ean')) q.append('search_fields[]', 'sem_ean');
  return q;
}

export function rotuloDoCampo(campo: (typeof ALL_SEARCH_FIELDS)[number], nomes?: NomesDosCampos | null): string {
  const numero = /^product_custom_field(\d)$/.exec(campo.key)?.[1];
  return (numero && nomes?.[numero]?.trim()) || campo.label;
}
