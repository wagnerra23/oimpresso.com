// No celular (até 639 px) cada item da venda e da compra vira um quadro: a tabela pedia rolar para o lado e escondia o
// subtotal. O rótulo do cabeçalho vai para a frente de cada campo. No computador segue a tabela. Mesmo desenho da devolução.
const ROTULO = 'max-sm:before:text-xs max-sm:before:font-medium max-sm:before:text-muted-foreground';
const CAMPO = `max-sm:p-0 max-sm:text-left max-sm:before:mb-1 max-sm:before:block ${ROTULO}`;

export const itensNoCelular = {
  tabela: 'max-sm:block',
  cabecalho: 'max-sm:hidden',
  corpo: 'max-sm:block',
  linha: 'max-sm:relative max-sm:grid max-sm:h-auto max-sm:grid-cols-2 max-sm:gap-3 max-sm:p-3',
  /** O produto ocupa a linha toda e deixa o canto para a lixeira. */
  produto: 'max-sm:col-span-2 max-sm:py-0 max-sm:pl-0 max-sm:pr-12',
  quantidade: `max-sm:before:content-['Quantidade'] ${CAMPO}`,
  preco: `max-sm:before:content-['Preço_unitário'] ${CAMPO}`,
  custo: `max-sm:before:content-['Custo_unitário'] ${CAMPO}`,
  desconto: `max-sm:before:content-['Desconto'] ${CAMPO}`,
  descontoPct: `max-sm:before:content-['Desconto_%'] ${CAMPO}`,
  subtotal: `max-sm:col-span-2 max-sm:flex max-sm:items-baseline max-sm:justify-between max-sm:p-0 max-sm:before:content-['Subtotal'] ${ROTULO}`,
  remover: 'max-sm:absolute max-sm:right-1 max-sm:top-1.5 max-sm:p-0',
  rodape: 'max-sm:block',
  linhaDoRodape: 'max-sm:flex max-sm:items-baseline max-sm:gap-3 max-sm:[&>td:nth-child(2)]:ml-auto max-sm:[&>td:last-child]:hidden',
} as const;
