// Tipos e textos do painel "Não é devolução?" (onda 9 do roteiro Devolução V3.2) — paridade
// App\Domain\Devolucao\Services\DesviosDaDevolucao. Fora do desvios.tsx para o arquivo de
// componentes só exportar componentes (react-refresh).

export type DesvioEscolhido = 'garantia' | 'retorno';

export interface LinhaRetorno {
  chave: string;
  operacao: string;
  cfops: string;
  onde: string;
  /** Tela que já existe e que a pessoa pode abrir; null = botão cinza com o aviso. */
  href: string | null;
  aviso: string | null;
}

export interface Desvios {
  modo: 'venda' | 'compra';
  garantia: { titulo: string; texto: string; itens: { rotulo: string; valor: string }[]; aviso: string };
  retornos: LinhaRetorno[];
}

/** Subtítulo da seção 1 com o painel aberto. */
export const subDoDesvio = (d: Desvios) =>
  `Esta operação não é devolução: o bem volta sem desfazer a ${d.modo === 'compra' ? 'compra' : 'venda'}.`;

/** Título da lateral com o painel aberto. */
export const tituloDoAside = (escolhido: DesvioEscolhido) => (escolhido === 'garantia' ? 'Garantia' : 'Remessa e retorno');
