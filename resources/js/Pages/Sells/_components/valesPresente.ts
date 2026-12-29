// Vale-presente como pagamento da venda (chave `vale_presente`, UC-VLOJ-221). O saldo é do servidor, que confere de novo ao gravar.
export interface ValeNaVenda { codigo: string; saldo: number }

/** Quanto cada vale paga: um depois do outro, até fechar o que falta. Em centavos, para não sobrar resto de divisão. */
export function pagoComVales(vales: ValeNaVenda[], aPagar: number): number[] {
  let falta = Math.max(0, Math.round(aPagar * 100));
  return vales.map((v) => {
    const usa = Math.min(Math.round(v.saldo * 100), falta);
    falta -= usa;
    return usa / 100;
  });
}

/** Os campos que vão com a venda; sem vale, nada. */
export function camposDosVales(vales: ValeNaVenda[], pagos: number[]): Record<string, unknown> {
  const usados = vales.map((v, i) => ({ codigo: v.codigo, valor: pagos[i] ?? 0 })).filter((v) => v.valor > 0);
  return usados.length > 0 ? { vales_presente: usados } : {};
}
