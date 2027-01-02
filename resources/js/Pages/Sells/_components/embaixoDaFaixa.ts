/**
 * A faixa vermelha do acesso de suporte fica por cima de tudo. A gaveta começa embaixo dela, como o resto do sistema; sem a
 * faixa a medida é zero e nada muda (`AppShellV2`, `--faixa-do-suporte`).
 */
export const EMBAIXO_DA_FAIXA = 'top-[var(--faixa-do-suporte,0px)] h-[calc(100%-var(--faixa-do-suporte,0px))]';
