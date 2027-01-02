// A conta da devolução ao centavo (UC-DVREG-34), a mesma de CentavosDaDevolucao no servidor.

/** Meio centavo sobe, sem o resto binário: 2,025 é 2,03. */
export function centavos(n: number): number {
  return Math.sign(n) * (Math.round(Number((Math.abs(n) * 100).toFixed(4))) / 100) || 0;
}

/** Cada parte ao centavo antes da soma. O acerto de um centavo sai do desconto; maior, do valor dos itens. */
export function aoCentavo(antes: number, desconto: number, imposto: number, acerto = 0) {
  const d = centavos(desconto);
  const noDesconto = d > 0 && Math.abs(acerto) < 0.011;
  const partes = { antes: centavos(centavos(antes) + (noDesconto ? 0 : acerto)), desconto: centavos(d - (noDesconto ? acerto : 0)), imposto: centavos(imposto) };
  return { ...partes, devolucao: centavos(partes.antes - partes.desconto + partes.imposto) };
}
