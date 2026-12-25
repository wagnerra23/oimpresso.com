/** O `state` que o servidor manda na linha que já venceu. */
export const GRADE_VENCIDA = 'urgent';

/** `due` é só "falta pagar", mesmo com o vencimento à frente (UC-VLOJ-795): a linha só diz "Vencido" depois da data. */
export const situacaoDoTitulo = (situacao: string, estado: string | null | undefined): string =>
  situacao === 'due' && estado !== GRADE_VENCIDA ? 'a_vencer' : situacao;
