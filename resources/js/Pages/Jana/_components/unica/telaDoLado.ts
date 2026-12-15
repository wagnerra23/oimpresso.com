// A tela de verdade do registro, ao lado da conversa (UC-JUNICA-32): a mesma rota do módulo, com `lado=1`,
// que o servidor serve sem o menu do sistema (MolduraAoLado, UC-SHELL-09). Só endereço interno: um link que
// sai do sistema (`//outro`, `https:`, `javascript:`) não vira quadro.

const BASE = 'http://lado.invalid';

export function enderecoDoLado(href: string): string | null {
  if (!href.startsWith('/') || href.startsWith('//') || href.startsWith('/\\')) return null;
  let url: URL;
  try {
    url = new URL(href, BASE);
  } catch {
    return null;
  }
  if (url.origin !== BASE) return null;
  url.searchParams.set('lado', '1');
  return `${url.pathname}${url.search}${url.hash}`;
}
