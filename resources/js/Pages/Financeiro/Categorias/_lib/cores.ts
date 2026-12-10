// Cores da etiqueta de categoria — DADO escolhido pelo usuário e gravado em `fin_categorias.cor`,
// não cor de interface (essa vem dos tokens do DS). Moram aqui, fora do .tsx, porque são valores
// de domínio: a paleta sugerida e a cor que a categoria nova recebe por padrão.

export const COR_PADRAO = '#3B82F6';

/** [hex, nome em PT-BR para o leitor de tela]. */
export const COR_PRESETS: [string, string][] = [
  ['#EF4444', 'vermelho'], ['#F97316', 'laranja'], ['#F59E0B', 'âmbar'], ['#84CC16', 'verde-limão'],
  ['#22C55E', 'verde'], ['#10B981', 'esmeralda'], ['#06B6D4', 'ciano'], ['#3B82F6', 'azul'],
  ['#6366F1', 'anil'], ['#8B5CF6', 'violeta'], ['#A855F7', 'roxo'], ['#EC4899', 'rosa'],
];
