// Tabela do painel do Conector: a `.os-table` do protótipo (`prototipo-ui/cowork/Wagner/styles.css`),
// medida nas abas API clients, Webhooks e Documentação em 2026-12-28, nos dois temas:
// cabeçalho 600 · 11px · .04em · maiúsculas; célula 13px com 10×12 de respiro; moldura com borda.
// A moldura tem rolagem própria: em tela estreita a tabela rola dentro dela, não a página.
export const MOLDURA = 'overflow-x-auto rounded-lg border border-[var(--border)] bg-card';

export const TABELA = [
  'w-full text-[13px]',
  '[&_th]:border-b [&_th]:border-[var(--border)] [&_th]:bg-[var(--bg-2)] [&_th]:px-3 [&_th]:py-2.5 [&_th]:text-left',
  '[&_th]:text-[11px] [&_th]:font-semibold [&_th]:uppercase [&_th]:tracking-[.04em] [&_th]:text-[var(--text-dim)]',
  '[&_td]:border-b [&_td]:border-[var(--border-2)] [&_td]:px-3 [&_td]:py-2.5 [&_td]:align-top',
  '[&_tbody_tr:last-child_td]:border-b-0',
].join(' ');
