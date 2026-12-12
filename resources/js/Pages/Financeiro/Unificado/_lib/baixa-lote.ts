// Regra da confirmação da baixa em lote (UC-FUNI-13). Fica fora do componente
// `FinBaixaLoteConfirm` para o Fast Refresh (react-refresh/only-export-components).

export interface LancamentoParaBaixaLote {
  id: number;
  status: string;
}

/** Liquidado (recebido/pago) fica de fora — mesma regra do servidor (quitado é pulado). */
export function separarParaBaixaLote<T extends LancamentoParaBaixaLote>(selecionados: T[]) {
  const liquidados = selecionados.filter((l) => l.status === 'recebido' || l.status === 'pago');
  const elegiveis = selecionados.filter((l) => l.status !== 'recebido' && l.status !== 'pago');
  return { elegiveis, liquidados };
}
