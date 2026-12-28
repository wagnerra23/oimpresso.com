// O servidor guarda o tanque em % (0 a 100); no balcão se lê o ponteiro.
export const NIVEIS: ReadonlyArray<{ valor: string; nome: string }> = [
  { valor: '10', nome: 'Reserva' },
  { valor: '25', nome: '1/4' },
  { valor: '50', nome: '1/2' },
  { valor: '75', nome: '3/4' },
  { valor: '100', nome: 'Cheio' },
];

/** As cinco leituras e, se a OS antiga tem outra porcentagem, ela também: salvar não pode arredondar. */
export function niveisPara(atual: string): ReadonlyArray<{ valor: string; nome: string }> {
  return atual === '' || NIVEIS.some((n) => n.valor === atual) ? NIVEIS : [...NIVEIS, { valor: atual, nome: `${atual}%` }];
}
