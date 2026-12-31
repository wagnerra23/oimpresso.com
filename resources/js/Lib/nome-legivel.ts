// Nome gravado em CAIXA ALTA, legível na tela: "PADARIA CENTRAL LTDA" vira "Padaria Central Ltda". Só muda o que
// se vê: o cadastro e o texto da mensagem ao cliente ficam como estão. Palavra de até 3 letras ("WR2", "OS",
// "ABC"), com número ou sem vogal é tratada como sigla e não muda.

const LIGACAO = new Set(['DE', 'DA', 'DO', 'DAS', 'DOS', 'E', 'EM', 'PARA', 'COM']);

export function nomeLegivel(texto: string): string {
  return texto.replace(/[\p{L}\p{N}]+/gu, (p) => {
    if (p !== p.toUpperCase() || p === p.toLowerCase() || /\p{N}/u.test(p)) return p;
    if (LIGACAO.has(p)) return p.toLowerCase();
    if (p === 'LTDA') return 'Ltda';
    if (p.length <= 3 || !/[AEIOUÁÉÍÓÚÂÊÔÃÕÀ]/.test(p)) return p;
    return p[0] + p.slice(1).toLowerCase();
  });
}
