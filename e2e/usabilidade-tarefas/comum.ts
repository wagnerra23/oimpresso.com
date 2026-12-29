import { execFileSync } from 'node:child_process';
import { expect, type Locator, type Page } from '@playwright/test';
import type { Medidor } from './medidor';

// Ajudantes das tarefas de usabilidade (T1–T28), usados por tarefas.spec.ts e pelos tarefas2-*.spec.ts.
// Moradia única: o spec novo importa daqui em vez de copiar.

export const USER_98 = 98;

/** Alguém do financeiro da empresa 98 que NÃO é o dono (VisregUsabilidadeTarefasSeeder::USER_FINANCEIRO). */
export const USER_FINANCEIRO_98 = 98002;

export async function entrar(page: Page, destino: string, usuario: number = USER_98): Promise<void> {
  await page.goto(`/_visreg-login/${usuario}?to=${encodeURIComponent(destino)}`);
  await page.waitForLoadState('networkidle').catch(() => {});
  // Aviso de cookies do 1º acesso: fechado ANTES de começar a contar (aparece uma vez por navegador).
  const cookies = page.getByRole('button', { name: 'Só essenciais' });
  if (await cookies.isVisible().catch(() => false)) await cookies.click();
}

export async function finalizar(m: Medidor): Promise<void> {
  m.concluir();
  const r = m.gravar();
  expect(r.concluiu, `${m.id} travou em "${m.travouEm}": ${m.erro}`).toBe(true);
}

/** CPF fictício gerado com dígitos verificadores válidos (nenhum literal de documento no código). */
export function cpfFicticio(base = '123456789'): string {
  const dv = (s: string) => {
    const soma = s.split('').reduce((t, d, i) => t + Number(d) * (s.length + 1 - i), 0);
    const r = soma % 11;
    return r < 2 ? 0 : 11 - r;
  };
  const d1 = dv(base);
  const d2 = dv(base + d1);
  return `${base}${d1}${d2}`;
}

/**
 * Espera REAL por um elemento e devolve se ele apareceu. `locator.isVisible({ timeout })` NÃO espera:
 * o Playwright ignora esse timeout e lê a tela na hora (foi assim que a T6 leu a lista antes do
 * `fetch('/sells-list-json')` voltar). Use isto sempre que a decisão do teste depender de algo que
 * carrega depois do clique.
 */
export async function apareceu(alvo: Locator, timeout = 8_000): Promise<boolean> {
  return expect(alvo).toBeVisible({ timeout }).then(
    () => true,
    () => false,
  );
}

export const brl = (s: string | null) =>Number((s ?? '').replace(/[^\d,]/g, '').replace(',', '.'));

/** Lê o banco do runner (php artisan tinker), como o e2e do portal da associada. Só leitura. */
export function banco<T = unknown>(php: string): T {
  const saida = execFileSync('php', ['artisan', 'tinker', `--execute=echo json_encode(${php});`], { encoding: 'utf8' });
  return JSON.parse(saida.trim().split('\n').pop() ?? 'null') as T;
}
