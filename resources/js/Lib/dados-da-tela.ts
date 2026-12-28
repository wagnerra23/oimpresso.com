import { isValidElement, type ReactNode } from 'react';

/**
 * Os dados da tela dentro de `Tela.layout`, para título e trilha que dependem deles.
 *
 * O Inertia 3 chama o `layout` duas vezes: primeiro com as props puras (para descobrir o que ele
 * devolve) e depois com a tela montada, que é um elemento. Ler `page.props` direto quebra na primeira.
 */
export function dadosDaTela<P>(page: ReactNode): P {
  return (isValidElement(page) ? page.props : page) as P;
}
