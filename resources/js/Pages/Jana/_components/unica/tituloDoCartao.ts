// Título do cartão de cobrança sem o valor ([W] 2026-12-18, "tirar valor duplicado"; âncora
// `jana-unica-page.jsx`, `dec`: "Cobrar a Padaria Central" com o valor só ao lado).
// Desde então o motor grava só "Cobrar <cliente>". Os cartões criados antes ficam no banco até
// expirarem com o título antigo, "Cobrar <cliente>: R$ 9.300,60 em 6 títulos vencidos"; aqui o
// valor e a contagem saem desse formato.
// Nos outros títulos ("furo de R$ 1.000,00 previsto…", "…há 9 dias, R$ 500,00") o valor sai só quando é o mesmo
// que a linha já mostra ao lado, e só onde a frase continua inteira sem ele. "R$ 0,00" sai sempre: não diz nada.
const ANTIGO = /^(Cobrar .+?): R\$\s?[\d.]+,\d{2} em \d+ títulos? vencidos?$/;

function tirar(titulo: string, valor: number): string {
  const v = `R\\$\\s?${valor.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).replace(/\./g, '\\.')}`;
  return titulo
    .replace(new RegExp(`(?:,|:| de) ${v}(?=$|,)`), '')
    // "R$ 300,00 de prejuízo" e "R$ 300,00 em vendas" perderiam o sentido sem o número: ficam.
    .replace(new RegExp(`(:| de) ${v} (?!de |em |ainda )(?=\\p{L})`, 'u'), (_, antes: string) => (antes === ':' ? ': ' : ' '));
}

/** `valorAoLado`: o valor que a mesma linha já mostra. Sem ele, o título guarda o seu. */
export function tituloSemValor(titulo: string, valorAoLado?: number | null): string {
  const antigo = titulo.match(ANTIGO)?.[1];
  if (antigo) return antigo;
  const semZero = tirar(titulo, 0);
  return valorAoLado && valorAoLado > 0 ? tirar(semZero, valorAoLado) : semZero;
}

/** "6 parcelas vencidas", vindo do detalhe do cartão: a cobrança é sempre em parcelas mensais iguais ([W] 2026-12-18). */
export function quantasParcelas(quantidade: number | null | undefined): string | null {
  if (!quantidade || quantidade < 1) return null;
  return quantidade === 1 ? '1 parcela vencida' : `${quantidade} parcelas vencidas`;
}
