// Como a lista chama as coisas: "Venda 1001" no lugar de "#V-5" (o 5 é número interno), e plural certo.
// O servidor manda o mapa em `referencias`; aqui só se troca o texto.

/** A contraparte sem a marca da origem: "Padaria · #V-5" vira "Padaria". A marca já aparece na descrição. */
export function semMarcaDaOrigem(contraparte: string, referencias: Record<string, string> | null | undefined): string {
  let texto = contraparte;
  for (const [marca, nome] of Object.entries(referencias ?? {})) {
    if (texto === marca) return nome;
    if (texto.endsWith(` · ${marca}`)) texto = texto.slice(0, -(marca.length + 3));
  }
  return texto;
}

/** Quem paga ou recebe, para mostrar. `contraparte` é o texto gravado, que a gaveta edita: nunca trocar um pelo outro ao salvar. */
export function quemE(l: { contraparte: string; pessoa?: string | null; referencias?: Record<string, string> | null }): string {
  return l.pessoa || semMarcaDaOrigem(l.contraparte, l.referencias);
}

export function titulos(n: number): string {
  return `${n} ${n === 1 ? 'título' : 'títulos'}`;
}

/** Quanto falta de uma conta recebida ou paga em parte; null quando nada entrou ou quando já está quitada. */
export function faltaDaParcial(l: { valor: number; valor_aberto: number; status: string; tem_baixa_ativa?: boolean }): number | null {
  const quitada = l.status === 'recebido' || l.status === 'pago';
  return !quitada && l.tem_baixa_ativa && l.valor_aberto > 0.004 && l.valor_aberto < l.valor - 0.004 ? l.valor_aberto : null;
}
