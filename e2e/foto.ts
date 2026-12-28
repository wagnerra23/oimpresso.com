import { mkdirSync } from 'node:fs';
import { dirname } from 'node:path';
import type { Page } from '@playwright/test';

/**
 * Foto da tela inteira para conferir a aparência. O corpo do sistema rola por dentro e o aviso de cookies cobre o rodapé:
 * sem isto a foto mostra só o começo da tela. O tamanho volta ao que era depois da foto.
 */
export async function foto(page: Page, caminho: string): Promise<void> {
  mkdirSync(dirname(caminho), { recursive: true });
  const cookies = page.getByRole('button', { name: 'Só essenciais' });
  // Com uma janela aberta o clique fora dela a fecharia: nesse caso o aviso fica na foto.
  if (await page.getByRole('dialog').count() === 0 && await cookies.isVisible()) {
    await cookies.click();
    await cookies.waitFor({ state: 'hidden' });
  }
  await page.waitForFunction(() => !document.querySelector('.main-body .animate-pulse'), undefined, { timeout: 8000 }).catch(() => undefined);
  const antes = page.viewportSize() ?? { width: 1280, height: 800 };
  const altura = await page.evaluate(() => {
    const corpo = document.querySelector('.main-body');
    return Math.ceil(corpo ? corpo.getBoundingClientRect().top + corpo.scrollHeight : document.documentElement.scrollHeight);
  });
  await page.setViewportSize({ width: antes.width, height: Math.min(4000, Math.max(antes.height, altura)) });
  await page.screenshot({ path: caminho });
  await page.setViewportSize(antes);
}
