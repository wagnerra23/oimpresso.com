// Dinheiro e número pt-BR da Venda V3 — funções PURAS, sem React.
//
// POR QUE ARQUIVO SEPARADO
// Estas funções moravam no `primitivos.tsx` junto dos componentes. Misturar
// helper com componente quebra o Fast Refresh do Vite (`react-refresh/
// only-export-components`): editar uma função forçava remount da árvore toda.
// Módulo sem JSX resolve, e de quebra deixa o guard testável sem montar React.
//
// POR QUE SÃO LOCAIS (e não em @/Lib)
// A regra dura da V3 é não tocar em nada que `Sells/Create.tsx` consome — a tela
// que a ROTA LIVRE opera. Utilitário compartilhado editado vazaria pra ela pelo
// import. A variação nasce aqui; o original fica intacto.

/**
 * Lê número digitado em pt-BR (`1.234,56`) sem confundir milhar com decimal.
 *
 * Portado LITERAL do handoff (§9). Não é utilitário genérico: é o guard do
 * incidente de 2026-06-05, em que `Util::num_uf` leu o ponto decimal como
 * separador de milhar e inflou `final_total` em ~×100.000 em 16 vendas do biz=4.
 * Separador de milhar tem SEMPRE 3 dígitos — é isso que o lookahead exige, e é
 * por isso que `204.99605` NÃO vira `20499605`.
 */
export const parseBR = (s: string | number): number => {
  if (typeof s === 'number') return s;
  const t = String(s ?? '')
    .replace(/\.(?=\d{3}(\D|$))/g, '')
    .replace(',', '.');
  const v = parseFloat(t);
  return isNaN(v) ? 0 : v;
};

/** O que o front PODE mandar: 2 casas, sem ambiguidade de locale (handoff §9). */
export const submitSafe = (n: number): number =>
  Math.round((Number(n) + Number.EPSILON) * 100) / 100;

/**
 * Arredonda meio para cima na casa pedida, olhando o número como ele se escreve e não o float:
 * `1.005 * 100` dá 100,49999999999999, e o `Math.round` cru baixaria um centavo que a nota sobe.
 * As 15 casas significativas são as que o `round` do PHP usa, então tela e servidor caem no mesmo lado (UC-V465).
 */
export const meioParaCima = (n: number, casas: number): number => {
  const f = 10 ** casas;
  return (Math.sign(n) * Math.round(Number((Math.abs(n) * f).toPrecision(15)))) / f || 0;
};

/* ── FORMATAÇÃO: delega ao canon, não recria ───────────────────────────────
   A primeira versão daqui reimplementava `toLocaleString('pt-BR', …)`, e o
   `reuse:duplicates` acusou com razão: `formatDecimalPtBR` já é o formatador
   canônico do projeto. Reusar é seguro porque formatação é SAÍDA — ela não
   decide valor.

   O que NÃO delega, e é deliberado: `parseBR` e `submitSafe` acima. Eles são a
   ENTRADA (texto do usuário → número) e vieram literais do handoff §9 como o
   guard do incidente `num_uf`. Trocar parser de valor é território `[V0]`
   (REGRA MESTRE, `memory/proibicoes.md`) — exige provar equivalência por dois
   caminhos e aprovação, não é higiene de duplicata. */
export { formatDecimalPtBR as num } from '@/Lib/numberPtBR';

import { formatDecimalPtBR } from '@/Lib/numberPtBR';

/** Atalho de 2 casas — a precisão default do canon, nomeada aqui por leitura. */
export const fmtBR = (n: number): string => formatDecimalPtBR(n, 2);

/** `brl` é local: o fallback `—` para vazio é decisão desta tela, não do canon. */
export const brl = (n: number | null | undefined): string =>
  n || n === 0 ? `R$ ${fmtBR(Number(n))}` : '—';

/**
 * Formata QUANTIDADE — 2 casas, exceto quando 2 casas mentiriam.
 *
 * Dinheiro tem 2 casas sempre; medida não. Uma tira de 0,50 × 0,004 m dá
 * 0,002 m², e `fmtBR` exibe isso como `0,00` — a tela ficaria mostrando uma
 * quantidade zerada ao lado de um total cobrado, que é aritmética visivelmente
 * falsa pra quem opera e o tipo de coisa que vira chamado de "a venda está
 * errada". Medido no harness antes de existir esta função.
 *
 * Regra: 2 casas por padrão (não mexe em nada do caso normal — 0,05 segue
 * `0,05`, 12,5 segue `12,50`); expande até 4 SÓ quando o valor não é zero mas
 * arredondaria pra zero. Exibir mais casas é decisão de LEITURA — o cálculo
 * continua sendo `quantidadeFaturada`, e não muda por causa disto.
 */
export const fmtQtd = (n: number, casas = 2): string => {
  const v = Number(n);
  const c = Math.max(0, Math.min(4, Math.trunc(casas)));
  if (v !== 0 && Math.abs(v) < 0.5 * 10 ** -c) return formatDecimalPtBR(v, 4);
  return formatDecimalPtBR(v, c);
};

/**
 * Casas decimais da empresa (UC-V425): quantidade 0 a 4 (`quantity_precision`) e preço
 * unitário 2 a 10 (`unit_price_precision`). O banco guarda até 4 e 10 (UC-V424); o ajuste
 * decide o que se digita e o que se mostra. Totais são dinheiro: seguem com 2 casas.
 */
export type Casas = { quantidade: number; unitario: number };

/** Sem configuração da empresa (tela de cena): o que a V3 sempre fez. */
export const CASAS_PADRAO: Casas = { quantidade: 2, unitario: 2 };

/**
 * Formata o PREÇO UNITÁRIO nas casas da empresa: arredonda nelas e mostra ao menos 2,
 * sem zeros à direita depois da 2ª (10 casas não viram `5,0000000000`). Com 2 casas é
 * igual ao `fmtBR` de antes.
 */
export const fmtUnit = (n: number, casas = 2): string => {
  const c = Math.max(2, Math.min(10, Math.trunc(casas)));
  const cheio = formatDecimalPtBR(Number(n), c);
  if (c === 2) return cheio;
  const [inteiro, dec = ''] = cheio.split(',');
  const aparado = dec.replace(/0+$/, '').padEnd(2, '0');
  return `${inteiro},${aparado}`;
};
