// Métodos oferecidos no atalho "Pagar o restante em" (UC-S09, Sells/Create.casos.md):
// dinheiro, cartão e o que a empresa chamar de PIX — na ordem, até 4, só entre os métodos dela.
import { dropdownEntries } from './dropdownEntries';

export function metodosRapidos(paymentTypes: Record<string, string> | null | undefined): Array<[string, string]> {
  const entradas = dropdownEntries(paymentTypes);
  const escolhidos: Array<[string, string]> = [];
  const pegar = (pred: (e: [string, string]) => boolean) => {
    for (const e of entradas) {
      if (escolhidos.length >= 4) return;
      if (pred(e) && !escolhidos.some(([k]) => k === e[0])) escolhidos.push(e);
    }
  };
  pegar(([k]) => k === 'cash');
  pegar(([k]) => k === 'card');
  pegar(([, l]) => /\bpix\b/i.test(l));
  return escolhidos;
}
