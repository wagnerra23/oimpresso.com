// Agrupa a lista de descontos por parceiro (US-ASSOC-051), na ordem em que o servidor manda (já
// ordenada por parceiro). Mesmo parceiro escrito com maiúsculas ou espaços diferentes cai no mesmo grupo;
// o nome mostrado é o do primeiro item.
export interface GrupoDoParceiro<T> { parceiro: string; itens: T[] }

export function porParceiro<T extends { parceiro: string }>(lista: T[]): GrupoDoParceiro<T>[] {
  const grupos = new Map<string, GrupoDoParceiro<T>>();
  for (const item of lista) {
    const chave = item.parceiro.trim().toLocaleLowerCase('pt-BR');
    const g = grupos.get(chave);
    if (g) g.itens.push(item);
    else grupos.set(chave, { parceiro: item.parceiro.trim(), itens: [item] });
  }
  return [...grupos.values()];
}
