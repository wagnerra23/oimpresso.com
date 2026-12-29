/**
 * Nenhuma letra `G X` repetida entre os módulos.
 *
 * O índice de atalhos (`construirIndiceAtalhos`) DESCARTA a sequência que dois
 * itens declaram: ela não navega e não mostra dica. Uma letra repetida apaga o
 * atalho dos DOIS módulos em toda empresa que tem os dois. Até 2026-12-21 era
 * assim com `G C` (CRM e Caixa) e `G F` (Financeiro e Forja). O backend valida
 * o formato item a item, nunca a unicidade, então é aqui que ela é conferida.
 *
 * O teste passa os atalhos declarados pelo MESMO índice que a tela usa, em vez
 * de contar texto: o que importa é se o atalho liga.
 */
import { readdirSync, readFileSync, existsSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it } from 'vitest';

import { construirIndiceAtalhos } from '@/Components/cockpit/useSidebarShortcut';
import type { ShellMenuItem } from '@/Components/cockpit/shared';

const raiz = resolve(__dirname, '../..');

/** Atalho `G X` de entry (não o `N` da ação primária), um por DataController de módulo. */
function atalhosDeclarados(): { modulo: string; atalho: string }[] {
  const saida: { modulo: string; atalho: string }[] = [];
  for (const modulo of readdirSync(resolve(raiz, 'Modules'))) {
    const arq = resolve(raiz, 'Modules', modulo, 'Http/Controllers/DataController.php');
    if (!existsSync(arq)) continue;
    for (const m of readFileSync(arq, 'utf8').matchAll(/'shortcut'\s*=>\s*'(G [A-Z](?: [A-Z])?)'/g)) {
      saida.push({ modulo, atalho: m[1]! });
    }
  }
  return saida;
}

describe('atalhos G X declarados pelos módulos', () => {
  const declarados = atalhosDeclarados();

  it('lê os atalhos de verdade (controle: sem isto, zero atalhos passaria)', () => {
    expect(declarados.length).toBeGreaterThanOrEqual(10);
  });

  it('nenhum é descartado por conflito quando todos os módulos estão ligados', () => {
    const itens: ShellMenuItem[] = declarados.map(({ modulo, atalho }, i) => ({
      label: modulo,
      href: `/${modulo.toLowerCase()}/${i}`,
      group: 'mais',
      shortcut: atalho,
    }));
    const { ambiguas } = construirIndiceAtalhos(itens);
    const quem = ambiguas.map((seq) =>
      `${seq}: ${declarados.filter((d) => d.atalho === `G ${seq}`).map((d) => d.modulo).join(', ')}`,
    );
    expect(quem).toEqual([]);
  });
});
