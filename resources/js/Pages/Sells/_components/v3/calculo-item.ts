// Regras de cálculo do ITEM da venda — funções PURAS, sem React.
//
// POR QUE ARQUIVO SEPARADO (duas razões, e a segunda é a que importa)
// 1. Misturar helper com componente quebra o Fast Refresh do Vite
//    (`react-refresh/only-export-components`) — mesma razão do `numeros.ts`.
// 2. Estas são as fórmulas de VALOR e QUANTIDADE do lançamento — território
//    `[V0]` da REGRA MESTRE (memory/proibicoes.md). Num módulo sem JSX elas
//    podem ser exercidas sem montar árvore React, que é o que permite provar o
//    número por um caminho independente da tela.
//
// SEPARAÇÃO DE PAPÉIS
// `numeros.ts` = LOCALE (texto pt-BR ↔ número). Aqui = REGRA DE NEGÓCIO do
// item. Quem lê `parseBR`/`submitSafe` lá; quem lê área/preço lê aqui.

import { meioParaCima, num, submitSafe } from './numeros';

/**
 * Unidade do cadastro na forma que o cálculo entende.
 *
 * O catálogo real manda a sigla como foi cadastrada (`M2`, `m2`, `M²`, `M3`,
 * `M`), enquanto as regras daqui comparam com `m²`/`m³`/`m`. Sem normalizar,
 * um produto em `M2` era tratado como quantidade digitada: o lançamento
 * escondia peças × altura × largura e faturava 1 m² fixo.
 * Qualquer outra sigla volta como veio.
 */
export function unidadeDeMedida(un: string): string {
  const u = un.trim().toLowerCase().replace('²', '2').replace('³', '3');
  if (u === 'm2') return 'm²';
  if (u === 'm3') return 'm³';
  if (u === 'm') return 'm';
  return un;
}

/**
 * Área de UMA peça, decidida pela UNIDADE do cadastro.
 *
 * A unidade é o que define se a quantidade é derivada ou digitada — não um
 * checkbox de tela. `m²` = altura × largura · `m³` acrescenta a espessura ·
 * `m` (metro linear) usa só a largura · qualquer outra unidade devolve 1,
 * porque aí a quantidade é digitada direto e não há área a compor.
 *
 * ⚠️ NÃO passa por `submitSafe`, e essa é a única divergência consciente do
 * handoff. Lá a área é arredondada a 2 casas — mas `submitSafe` é o guard de
 * DINHEIRO (o que o front pode submeter), não de MEDIDA. Aplicado aqui, ele
 * zera toda peça menor que 0,005: uma placa de 0,50 × 0,10 × 0,02 m dá
 * 0,001 m³, que virava **0**, e com quantidade 0 o botão "Adicionar à venda"
 * fica desabilitado — o item simplesmente não entra na venda.
 *
 * O próprio handoff se denuncia ao exibir a área com `num(areaUn, 3)`: pede
 * 3 casas de um número que ele arredondou a 2. Achado pela prova de dois
 * caminhos (aritmética à mão × função real), não por leitura.
 *
 * O arredondamento continua existindo — mas no fim, sobre a quantidade
 * faturada, que é o número que vira valor.
 */
export function areaUnitaria(un: string, altura: number, largura: number, esp: number): number {
  un = unidadeDeMedida(un);
  if (un === 'm²') return altura * largura;
  if (un === 'm³') return altura * largura * esp;
  if (un === 'm') return largura;
  return 1;
}

/** Metro e área como se fala: 2 casas, e 3 só quando a terceira não é zero (0,73 · 0,155 · 5,19). */
export const medidaCurta = (n: number): string => num(n, Math.round(n * 1000) % 10 === 0 ? 2 : 3);

/** "3 peças de 0,73 × 2,37 m": a medida da linha por extenso. O servidor escreve igual ao reabrir (`SellsV3Controller::medidaPorExtenso`). */
export function medidaPorExtenso(pecas: number, lados: number[]): string {
  return `${num(pecas, 0)} ${pecas === 1 ? 'peça' : 'peças'} de ${lados.map(medidaCurta).join(' × ')} m`;
}

/**
 * Casas da quantidade que sai das medidas (≠ casas de dinheiro).
 *
 * m² tem 3: é o que o orçamento da gráfica cobra (`OrcamentoCalculator`, meio para cima) e o que sai no
 * papel. Com 4, a mesma peça custava mais na venda digitada do que no orçamento: 3 × 0,73 × 2,37 a
 * R$ 50,00 dava 259,52 aqui e 259,50 lá (UC-V464). m³ e metro linear seguem com 4, o que o banco guarda:
 * o orçamento não os calcula, e em m³ a terceira casa já é um litro.
 */
export function casasDaMedida(un: string): number {
  return unidadeDeMedida(un) === 'm²' ? 3 : 4;
}

/**
 * Casas para escrever a quantidade que saiu das medidas: as da empresa, ou mais quando a medida usa mais.
 * Quem escolheu 2 casas para vender peça não pode perder o milímetro da chapa: 1,234 m² gravaria 1,23.
 */
export function casasDaQuantidadeMedida(qtd: number, un: string, casasDaEmpresa: number): number {
  const decimais = (meioParaCima(qtd, casasDaMedida(un)).toFixed(casasDaMedida(un)).split('.')[1] ?? '').replace(/0+$/, '');
  return Math.max(casasDaEmpresa, decimais.length);
}

/**
 * Quantidade FATURADA do item.
 *
 * Dimensional: peças × área da peça, nas casas da unidade. Não-dimensional: o que foi digitado, até 4 casas.
 * `pecas` negativo é tratado como 0 — quantidade negativa viraria total
 * negativo e, no dia em que isto gravar, estoque somando em vez de baixar.
 *
 * ⚠️ Arredonda por MEDIDA, não por dinheiro — o handoff usava `submitSafe`
 * aqui e zerava item fino (medido no harness: placa de 2 mm ficava com
 * `0,00 m²`, total zerado e o botão "Adicionar à venda" desabilitado).
 */
export function quantidadeFaturada(
  ehDimensional: boolean,
  pecas: number,
  areaPorPeca: number,
  qtdDigitada: number,
  un = '',
): number {
  if (!ehDimensional) return meioParaCima(qtdDigitada, 4);
  return meioParaCima(Math.max(pecas, 0) * areaPorPeca, casasDaMedida(un));
}

/**
 * Unitário líquido — desconto e acréscimo incidem sobre o PREÇO, nunca sobre o
 * total. A ordem importa: aplicar sobre o total daria outro número quando a
 * quantidade é fracionada, que é o caso normal em item dimensional.
 */
export function unitarioLiquido(preco: number, descPct: number, acrPct: number, tipo: TipoDescontoLinha = 'percentual'): number {
  return submitSafe(precoComDescontoDaLinha(preco, descPct, tipo) * (1 + acrPct / 100));
}

/**
 * Como o desconto da LINHA é lido (UC-V441). `percentual` = % sobre o preço; `fixo` = R$ por
 * UNIDADE, a regra do servidor (`TransactionUtil`: unit_price = preço antes do desconto − valor) e
 * do PDV Blade. Ausente = percentual, o que a V3 sempre gravou.
 */
export type TipoDescontoLinha = 'percentual' | 'fixo';

/** Preço da unidade depois do desconto da linha, sem arredondar (quem arredonda é o total). */
export function precoComDescontoDaLinha(preco: number, desc: number, tipo: TipoDescontoLinha = 'percentual'): number {
  return tipo === 'fixo' ? preco - desc : preco * (1 - desc / 100);
}

/**
 * Total da linha da venda, em centavos fechados: é a MESMA conta no lançamento, na tabela, no total que
 * grava e na nota (que arredonda item a item). A soma das linhas que a pessoa vê é o total da venda (UC-V465).
 * O desconto incide sobre o preço cheio, sem arredondar o unitário no meio; em R$ é por unidade (UC-V441).
 */
export function totalDaLinha(qtd: number, preco: number, desc: number, tipo: TipoDescontoLinha = 'percentual', acrPct = 0): number {
  const bruto = qtd * preco;
  const liquido = tipo === 'fixo' ? bruto - qtd * desc : bruto - (bruto * desc) / 100;
  return meioParaCima(Math.max(liquido * (1 + acrPct / 100), 0), 2);
}

/**
 * Abaixo do piso da tabela: o handoff trava em 15% de folga, então preço menor
 * que 85% da tabela sai da alçada do vendedor e exige liberação.
 *
 * No limite EXATO o resultado depende de precisão binária — `68,90 × 0,85` dá
 * `58.565000000000005`, então digitar `58,565` cai como "abaixo". Fica assim
 * de propósito: no empate o erro é pedir liberação a mais, nunca deixar passar
 * preço baixo demais. Mexer nisso (tolerância epsilon) mudaria a semântica de
 * ALÇADA sem ninguém ter pedido — é decisão de negócio, não de precisão.
 */
export const PISO_DA_TABELA = 0.85;

export function abaixoDoPiso(precoDigitado: number, precoTabela: number, fator: number = PISO_DA_TABELA): boolean {
  return precoDigitado < precoTabela * fator;
}
