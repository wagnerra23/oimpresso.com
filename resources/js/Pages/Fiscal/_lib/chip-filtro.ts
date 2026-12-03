// Chip de filtro do Fiscal, composto sobre a primitiva <Button> do DS.
//
// POR QUE EXISTE (e por que NÃO é componente novo do DS)
// ------------------------------------------------------
// A Onda 1 tira a classe hand-rolled `fx-chip` (fiscal-cockpit.css) das 7 telas do
// Fiscal. O papel dela é "pill de filtro SINGLE-SELECT" — clicar troca o status da
// lista, só um ativo por vez. Antes de compor, os donos do tema foram consultados
// (`memory/reference/prototipo-ui/REGISTRY_DS_COMPONENTES.md`), e nenhum cobre este papel:
//
//   · `PageFilters` / `FilterChip` (@/Components/shared) — chip de filtro JÁ APLICADO,
//     com botão X pra remover, dentro de um container colapsável de campos. Papel
//     diferente: lá o chip REPRESENTA um filtro ativo; aqui ele SELECIONA.
//   · `SubNav` (@/Components/shared) — troca de SEÇÃO in-page (value/onChange). O
//     registry marca a onda de migração dele como fora do escopo desta. Também não é
//     o caso: os chips não trocam de seção, filtram a mesma lista.
//   · `Segmented` — toggle de 2–3 opções mutuamente exclusivas; os filtros do Fiscal
//     chegam a 5 e carregam contador.
//
// Logo isto é COMPOSIÇÃO de primitiva (o que o DS pede), não componente novo — que
// seria soberania [W] (proibicoes.md §"token/componente novo do DS").
//
// Mora em `_lib/` (dir auxiliar, fora do escopo de trio-de-tela) ao lado de
// `fiscal-helpers.ts`, seguindo o padrão que o módulo já usa.
//
// Refs: ADR 0235 (acento roxo) · ADR UI-0013 · eslint `ds/no-raw-palette-color`.

import { cn } from '@/Lib/utils';

/** Tom semântico do chip. `undefined` = neutro (usa o acento primário quando ativo). */
export type ChipTone = 'danger' | 'warn';

/**
 * Props de `<Button>` que reproduzem o `.fx-chip` do PROTÓTIPO (fiscal-page.css · eixo FORMA,
 * ADR UI-0029). Medido em 2026-12-01 contra o protótipo: pílula de 28px, texto 12,5px peso 400,
 * padding 4px 11px; ATIVO = fundo `--fis-soft`, borda roxa a 40% e texto roxo (não roxo sólido
 * com texto branco); o TOM (danger/warn) pinta SÓ o contador, o rótulo segue neutro.
 *
 * O tom vai em `data-tone` e o contador lê com `group-data-[tone=…]`, assim as telas não
 * precisam passar o tom duas vezes.
 */
export function chipProps(active: boolean, tone?: ChipTone) {
  return {
    variant: 'outline' as const,
    size: 'xs' as const,
    'data-tone': tone,
    className: cn(
      'group h-7 rounded-full px-[11px] text-[12.5px] font-normal shadow-none',
      // `dark:` repetido de propósito: a variante `outline` do Button escreve `dark:bg-input/30` e
      // `dark:border-input`, que vencem o fundo e a borda acima no tema escuro. Medido 2026-12-02 em
      // /fiscal/nfe: no escuro o chip ativo ficava com o MESMO fundo do inativo. O protótipo pinta o
      // ativo com --accent-soft nos dois temas.
      active
        ? 'border-[color-mix(in_oklch,var(--fis)_40%,var(--border))] bg-[var(--fis-soft)] text-[var(--fis)] hover:bg-[var(--fis-soft)] hover:text-[var(--fis)] dark:border-[color-mix(in_oklch,var(--fis)_40%,var(--border))] dark:bg-[var(--fis-soft)] dark:hover:bg-[var(--fis-soft)]'
        : 'bg-[var(--fx-surface)] text-muted-foreground hover:bg-[var(--fx-surface)] hover:text-foreground dark:bg-[var(--fx-surface)] dark:hover:bg-[var(--fx-surface)]',
    ),
  };
}

/**
 * Classe do contador dentro do chip — no protótipo é `.fx-chip b`: fonte mono 10,5px negrito,
 * sem pílula de fundo; roxo quando o chip está ativo, cor do tom quando há tom.
 */
export function chipCount(active: boolean) {
  return cn(
    'ml-0.5 font-mono text-[10.5px] font-bold',
    active
      ? 'text-[var(--fis)]'
      : 'text-muted-foreground group-data-[tone=danger]:text-[var(--bad)] group-data-[tone=warn]:text-[var(--warn)]',
  );
}
