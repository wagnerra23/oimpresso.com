// Regra da confirmação da baixa em lote (UC-FUNI-13). Fica fora do componente
// `FinBaixaLoteConfirm` para o Fast Refresh (react-refresh/only-export-components).

export interface LancamentoParaBaixaLote {
  id: number;
  status: string;
  kind?: string;
  aprovacao_status?: string | null;
}

/** Título a pagar que espera o sim ou foi rejeitado — mesma regra de `Titulo::bloqueioDePagamento`. */
export function semAprovacaoParaPagar(l: Pick<LancamentoParaBaixaLote, 'kind' | 'aprovacao_status'>): boolean {
  return l.kind === 'payable' && (l.aprovacao_status === 'pendente' || l.aprovacao_status === 'rejeitado');
}

/** Liquidado (recebido/pago) fica de fora — mesma regra do servidor (quitado é pulado). */
export function separarParaBaixaLote<T extends LancamentoParaBaixaLote>(selecionados: T[]) {
  const liquidados = selecionados.filter((l) => l.status === 'recebido' || l.status === 'pago');
  const abertos = selecionados.filter((l) => l.status !== 'recebido' && l.status !== 'pago');
  const semAprovacao = abertos.filter(semAprovacaoParaPagar);
  const elegiveis = abertos.filter((l) => !semAprovacaoParaPagar(l));
  return { elegiveis, liquidados, semAprovacao };
}
