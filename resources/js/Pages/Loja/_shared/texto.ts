// Textos que as telas da loja escrevem igual.
export const brl = (v: number) => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
export const dia = (iso: string) => iso.slice(0, 10).split('-').reverse().join('/');
export const qtd = (v: number) => v.toLocaleString('pt-BR', { maximumFractionDigits: 4 });
export const primeiroErro = (erros: Record<string, string>) => Object.values(erros)[0] ?? '';
/** Tira o que está vazio, para o endereço ficar curto. */
export const semVazios = (f: Record<string, unknown>) => Object.fromEntries(Object.entries(f).filter(([, v]) => v !== null && v !== undefined && v !== '')) as Record<string, string | number>;
