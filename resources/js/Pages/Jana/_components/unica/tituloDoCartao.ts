// Título do cartão de cobrança sem o valor ([W] 2026-12-18, "tirar valor duplicado"; âncora
// `jana-unica-page.jsx`, `dec`: "Cobrar a Padaria Central" com o valor só ao lado).
// Desde então o motor grava só "Cobrar <cliente>". Os cartões criados antes ficam no banco até
// expirarem com o título antigo, "Cobrar <cliente>: R$ 9.300,60 em 6 títulos vencidos"; aqui o
// valor e a contagem saem desse formato, e só dele. Qualquer outro título passa igual.
const ANTIGO = /^(Cobrar .+?): R\$\s?[\d.]+,\d{2} em \d+ títulos? vencidos?$/;

export function tituloSemValor(titulo: string): string {
  return titulo.match(ANTIGO)?.[1] ?? titulo;
}

/** "6 parcelas vencidas", vindo do detalhe do cartão: a cobrança é sempre em parcelas mensais iguais ([W] 2026-12-18). */
export function quantasParcelas(quantidade: number | null | undefined): string | null {
  if (!quantidade || quantidade < 1) return null;
  return quantidade === 1 ? '1 parcela vencida' : `${quantidade} parcelas vencidas`;
}
