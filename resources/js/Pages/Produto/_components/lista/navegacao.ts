// Para onde a lista de produtos leva cada ação, e de que jeito.
//
// As telas React de Novo produto, Preços por tabela e Histórico de estoque respondem a uma visita
// Inertia (`X-Inertia`); por GET de página inteira o servidor ainda serve o Blade. Por isso a lista
// só navega por Inertia quando a empresa tem a chave `useV2ProdutoCadastro` ligada
// (`contexto.telas_react`). Chave desligada: página inteira, e cada empresa segue no Blade como antes.
// Desde 2026-12-17, Preços por tabela e Histórico de estoque abrem o React também por GET de página
// inteira; a Blade deles só responde com `?classico=1`.
//
// Editar produto também abre a tela React (decisão [W] 2026-11-24, para todos os tipos). Até
// 2026-11-24 ficava de fora porque a edição React não tinha preço; o preço do produto simples
// chegou no UC-PEDIT-16. Variações e composição ainda não se editam na tela React: o [W] aceitou
// esse buraco em troca de a lista não mandar mais ninguém ao Blade.

import { router } from '@inertiajs/react';

const TELAS_REACT: RegExp[] = [
  /^\/products\/create(\?.*)?$/,
  /^\/products\/\d+\/edit(\?.*)?$/,
  /^\/products\/stock-history\/\d+(\?.*)?$/,
  /^\/products\/add-selling-prices\/\d+(\?.*)?$/,
];

/** UC-PIDX-61: o produto do `/products?estoque_inicial={id}`, para onde o "salvar e adicionar estoque inicial" leva. */
export function estoqueInicialDoEndereco(busca: string): number | null {
  const id = Number(new URLSearchParams(busca).get('estoque_inicial'));
  return Number.isInteger(id) && id > 0 ? id : null;
}

/** O endereço sem o `estoque_inicial`: recarregar ou voltar não abre a janela de novo. */
export function semEstoqueInicial(endereco: string): string {
  const [caminho = '', busca = ''] = endereco.split('?');
  const p = new URLSearchParams(busca);
  p.delete('estoque_inicial');
  const resto = p.toString();
  return resto === '' ? caminho : `${caminho}?${resto}`;
}

/** A URL abre uma tela React pronta da lista de produtos? */
export function abreTelaReact(url: string): boolean {
  return TELAS_REACT.some((r) => r.test(url));
}

/** Decide o modo de navegar: `inertia` só com a chave ligada e para uma tela React pronta. */
export function modoDeNavegar(url: string, telasReact: boolean): 'inertia' | 'pagina' {
  return telasReact && abreTelaReact(url) ? 'inertia' : 'pagina';
}

/** POST de formulário de página inteira — como os formulários da lista Blade. */
export function enviarFormulario(url: string, campos: Record<string, string>) {
  const form = document.createElement('form');
  form.method = 'POST';
  form.action = url;
  const todos: Record<string, string> = { _token: document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '', ...campos };
  for (const [k, v] of Object.entries(todos)) {
    const input = document.createElement('input');
    input.type = 'hidden';
    input.name = k;
    input.value = v;
    form.appendChild(input);
  }
  document.body.appendChild(form);
  form.submit();
}

/** UC-PBULK-14: com a chave ligada na empresa, a edição em massa abre a tela React; desligada, a antiga, como antes. */
export function abrirEdicaoEmMassa(ids: string, telasReact: boolean) {
  if (telasReact) router.post('/products/bulk-edit', { selected_products: ids });
  else enviarFormulario('/products/bulk-edit', { selected_products: ids });
}
