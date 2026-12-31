// O estilo do menu para dentro do shadow root da tela antiga (ADR 0511, UC-SHELL-26).

/**
 * O navegador só lê variável registrada (`@property`) fora do shadow root, e registrar na página muda a tela antiga: o
 * estilo dela usa os mesmos nomes (`--tw-gradient-from`) com outro formato, e o botão "Adicionar" ficava sem fundo.
 * Aqui cada registro vira valor de partida, só dentro do menu e na camada mais fraca. E `:root`, que é a página, vira a
 * caixa que abriga o menu.
 */
export function estiloIsolado(estilo: string): string {
  const partida: string[] = [];
  const resto = estilo.replace(/@property\s+(--[\w-]+)\s*\{([^}]*)\}/g, (_, nome: string, corpo: string) => {
    partida.push(`${nome}:${/initial-value:\s*([^;]+)/.exec(corpo)?.[1]?.trim() ?? 'initial'}`);
    return '';
  });
  return `@layer properties{*,::before,::after,::backdrop{${partida.join(';')}}}${resto.replaceAll(':root', ':host')}`;
}
