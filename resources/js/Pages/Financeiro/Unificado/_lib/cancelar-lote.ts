// Regra da trava de cancelamento em lote (UC-FCAN-01..06, decisão [W] 2026-12-10).
// Fica fora do componente `FinCancelarLoteSheet` para o Fast Refresh
// (react-refresh/only-export-components): arquivo de componente só exporta componente.

// 2026-12-11: o texto pedia "Estorne o pagamento antes de cancelar", mas esta tela não tem como
// estornar — a pessoa ficava procurando um botão que não existe. Agora diz só o que acontece.
// (O servidor segue com a mensagem antiga em `Titulo::MSG_CANCELAR_COM_BAIXA`, fora do escopo daqui.)
export const MSG_CANCELAR_COM_PAGAMENTO = 'Este título já tem pagamento registrado e não pode ser cancelado.';

export interface LancamentoParaCancelar {
  id: number;
  kind?: string;
  status: string;
  valor: number;
  valor_aberto: number | null;
  tem_baixa_ativa?: boolean;
}

export interface SeparacaoCancelamento<T extends LancamentoParaCancelar> {
  elegiveis: T[];
  comPagamento: T[];
  liquidados: T[];
  total: number;
}

/** Mesma separação do servidor: liquidado é pulado; com pagamento ativo também. */
export function separarParaCancelar<T extends LancamentoParaCancelar>(selecionados: T[]): SeparacaoCancelamento<T> {
  const liquidados = selecionados.filter((l) => l.status === 'recebido' || l.status === 'pago');
  const resto = selecionados.filter((l) => l.status !== 'recebido' && l.status !== 'pago');
  const comPagamento = resto.filter((l) => l.tem_baixa_ativa === true);
  const elegiveis = resto.filter((l) => l.tem_baixa_ativa !== true);
  const total = elegiveis.reduce((s, l) => s + (l.valor_aberto ?? l.valor ?? 0), 0);

  return { elegiveis, comPagamento, liquidados, total };
}
