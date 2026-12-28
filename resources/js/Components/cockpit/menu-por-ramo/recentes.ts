// As últimas telas abertas pelo menu por ramo, para a busca oferecer antes de a pessoa digitar. Fica no navegador dela, e a
// busca só mostra a que continua no menu: endereço de tela que saiu, ou de outra empresa, some sozinho.
import type { OndeEstou } from './menu';

const CHAVE = 'oimpresso.menu.recentes';
const TETO = 8;

export function telasRecentes(): string[] {
  try {
    const lido: unknown = JSON.parse(window.localStorage.getItem(CHAVE) ?? '[]');
    return Array.isArray(lido) ? lido.filter((h): h is string => typeof h === 'string') : [];
  } catch {
    return [];
  }
}

export function lembrarTela(onde: OndeEstou | null): void {
  const href = (onde?.filha ?? onde?.aba)?.href;
  if (!href) return;
  try {
    window.localStorage.setItem(CHAVE, JSON.stringify([href, ...telasRecentes().filter((h) => h !== href)].slice(0, TETO)));
  } catch {
    /* sem storage a busca oferece só as ações */
  }
}
