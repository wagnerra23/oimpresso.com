// aviso-vencimento.ts — o aviso do topo da gaveta para título vencido ou que vence logo (UC-FUNI-28).
// Conta a receber se cobra; conta a pagar se paga. O texto era "cobrar" nos dois casos.

export interface AvisoVencimento {
  tone: 'neg' | 'warn';
  glyph: string;
  head: string;
  sub: string;
}

/** `dias` = vencimento menos hoje, em dias (negativo = já venceu); null = título sem data. */
export function avisoVencimento(
  kind: 'receivable' | 'payable',
  status: 'atrasado' | 'vencendo',
  dias: number | null,
  contraparte: string | null | undefined,
): AvisoVencimento {
  const pagar = kind === 'payable';
  const n = Math.abs(dias ?? 0);
  const plural = n === 1 ? 'dia' : 'dias';
  if (status === 'atrasado') {
    const acao = pagar ? 'pagar' : 'cobrar';
    return {
      tone: 'neg',
      glyph: '!',
      head: dias != null && dias <= -1 ? `Vencida há ${n} ${plural} — ${acao}.` : `Vencida — ${acao}.`,
      sub: contraparte || (pagar ? 'Pagamento pendente.' : 'Cobrança pendente.'),
    };
  }
  return {
    tone: 'warn',
    glyph: '!',
    head: dias != null && dias > 0 ? `Vence em ${n} ${plural}.` : `Vence hoje — preparar ${pagar ? 'pagamento' : 'cobrança'}.`,
    sub: contraparte || (pagar ? 'Prepare o pagamento.' : 'Prepare a cobrança.'),
  };
}
