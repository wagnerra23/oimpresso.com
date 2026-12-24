// Textos que as telas da loja escrevem igual.
export const brl = (v: number) => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
export const dia = (iso: string) => iso.slice(0, 10).split('-').reverse().join('/');
export const qtd = (v: number) => v.toLocaleString('pt-BR', { maximumFractionDigits: 4 });
export const primeiroErro = (erros: Record<string, string>) => Object.values(erros)[0] ?? '';
