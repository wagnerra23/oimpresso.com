// Paginação dos relatórios com tabela paginada no servidor (playbook sistema/07).
// Recebe o que o paginator do Laravel devolve e só navega: quem pagina é o servidor.
//
// Desenho = `Pagination` do Design System (prototipo-ui/design-system/components/Pagination):
// "Anterior"/"Próximo" com seta, números de página com reticências, a página atual em destaque,
// e o resumo "N–M de T". Botões de 28 px, texto de 12,5 px (2026-12-03 · Wagner: vale o DS).
import { Inline } from '@/Components/layout';

export type PaginacaoInfo = { atual: number; ultima: number; total: number; por_pagina?: number };

type Item = number | '…';

/** Mesma regra do DS: até 7 páginas mostra todas; acima disso, 1 … vizinhas … última. */
export function paginasVisiveis(atual: number, ultima: number): Item[] {
  if (ultima <= 7) return Array.from({ length: ultima }, (_, i) => i + 1);
  const itens: Item[] = [1];
  const de = Math.max(2, atual - 1);
  const ate = Math.min(ultima - 1, atual + 1);
  if (de > 2) itens.push('…');
  for (let p = de; p <= ate; p++) itens.push(p);
  if (ate < ultima - 1) itens.push('…');
  itens.push(ultima);
  return itens;
}

function Seta({ lado }: { lado: 'esquerda' | 'direita' }) {
  return (
    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.4"
      strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" className="block flex-none">
      <polyline points={lado === 'esquerda' ? '15 18 9 12 15 6' : '9 18 15 12 9 6'} />
    </svg>
  );
}

const borda =
  'inline-flex h-7 items-center justify-center gap-[5px] rounded-[var(--radius-md,6px)] border border-[var(--border)] bg-transparent text-[12.5px] font-medium leading-none';

export function Paginacao({ info, irPara }: { info: PaginacaoInfo; irPara: (pagina: number) => void }) {
  if (info.ultima <= 1) {
    return <p className="text-xs text-muted-foreground">{info.total} {info.total === 1 ? 'registro' : 'registros'}</p>;
  }

  const ir = (p: number) => {
    if (p >= 1 && p <= info.ultima && p !== info.atual) irPara(p);
  };
  const porPagina = info.por_pagina && info.por_pagina > 0 ? info.por_pagina : null;
  const de = porPagina ? Math.min((info.atual - 1) * porPagina + 1, info.total) : null;
  const ate = porPagina ? Math.min(info.atual * porPagina, info.total) : null;

  const extremo = (lado: 'esquerda' | 'direita', rotulo: string, desabilitado: boolean, destino: number) => (
    <button
      type="button"
      aria-label={rotulo}
      disabled={desabilitado}
      onClick={() => ir(destino)}
      className={`${borda} px-[11px] text-[var(--text)] transition-colors enabled:hover:border-[var(--accent)] enabled:hover:text-[var(--accent)] disabled:cursor-not-allowed disabled:text-[var(--text-mute)] disabled:opacity-45`}
    >
      {lado === 'esquerda' ? <Seta lado="esquerda" /> : null}
      {rotulo}
      {lado === 'direita' ? <Seta lado="direita" /> : null}
    </button>
  );

  return (
    <Inline data-contract="paginacao" justify="end" gap={2}>
      <nav aria-label="Paginação" className="inline-flex items-center gap-2">
        <div className="inline-flex items-center gap-1">
          {extremo('esquerda', 'Anterior', info.atual <= 1, info.atual - 1)}
          {paginasVisiveis(info.atual, info.ultima).map((p, i) =>
            p === '…' ? (
              <span key={`r${i}`} className="select-none px-1 text-[var(--text-mute)]">…</span>
            ) : (
              <button
                key={p}
                type="button"
                onClick={() => ir(p)}
                aria-current={p === info.atual ? 'page' : undefined}
                className={
                  p === info.atual
                    ? `${borda} min-w-7 border-transparent bg-[var(--accent)] px-2 font-semibold tabular-nums text-[var(--accent-fg)]`
                    : `${borda} min-w-7 px-2 tabular-nums text-[var(--text-dim)] transition-colors hover:bg-[var(--bg-2)] hover:text-[var(--text)]`
                }
              >
                {p}
              </button>
            ),
          )}
          {extremo('direita', 'Próximo', info.atual >= info.ultima, info.atual + 1)}
        </div>
        <span aria-live="polite" className="ml-1 border-l border-[var(--border)] pl-3 text-[11.5px] leading-none tabular-nums text-[var(--text-mute)]">
          {de !== null && ate !== null ? (
            <>
              <b className="font-semibold text-[var(--text-dim)]">{de}–{ate}</b> de {info.total}
            </>
          ) : (
            <>Página {info.atual} de {info.ultima} · {info.total} registros</>
          )}
        </span>
      </nav>
    </Inline>
  );
}
