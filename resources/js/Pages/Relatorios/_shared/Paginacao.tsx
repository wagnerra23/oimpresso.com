// Paginação dos relatórios com tabela paginada no servidor (playbook sistema/07).
// Recebe o que o paginator do Laravel devolve e só navega: quem pagina é o servidor.
//
// Desenho = `Pagination` do Design System (prototipo-ui/design-system/components/Pagination):
// "Anterior"/"Próximo" com seta, números de página com reticências, a página atual em destaque,
// e o resumo "N–M de T". Botões de 28 px, texto de 12,5 px (2026-12-03 · Wagner: vale o DS).
//
// Fundo e cor de borda ficam em cada estado, nunca na classe-base: com `bg-transparent` na base e
// `bg-[var(--accent)]` no botão da página atual, o CSS gerado deixava o transparente vencer e a
// página atual ficava com texto branco sobre fundo nenhum (medido em produção em 2026-12-03).
import { Inline } from '@/Components/layout';
import { paginasVisiveis } from './paginasVisiveis';

export type PaginacaoInfo = { atual: number; ultima: number; total: number; por_pagina?: number };

function Seta({ lado }: { lado: 'esquerda' | 'direita' }) {
  return (
    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.4"
      strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" className="block flex-none">
      <polyline points={lado === 'esquerda' ? '15 18 9 12 15 6' : '9 18 15 12 9 6'} />
    </svg>
  );
}

const borda =
  'inline-flex h-7 items-center justify-center gap-[5px] rounded-[var(--radius-md,6px)] border text-[12.5px] font-medium leading-none';

/** `arquivo`: a tela tem Exportar CSV, que traz a lista inteira. */
export function Paginacao({ info, irPara, arquivo = true }: { info: PaginacaoInfo; irPara: (pagina: number) => void; arquivo?: boolean }) {
  if (info.ultima <= 1) {
    // Na folha a lista está inteira: contar as linhas só abriria outra folha para uma frase.
    return <p className="text-xs text-muted-foreground print:hidden">{info.total} {info.total === 1 ? 'registro' : 'registros'}</p>;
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
      className={`${borda} border-[var(--border)] bg-transparent px-[11px] text-[var(--text)] transition-colors enabled:hover:border-[var(--accent)] enabled:hover:text-[var(--accent)] disabled:cursor-not-allowed disabled:text-[var(--text-mute)] disabled:opacity-45`}
    >
      {lado === 'esquerda' ? <Seta lado="esquerda" /> : null}
      <span className="max-sm:sr-only">{rotulo}</span>
      {lado === 'direita' ? <Seta lado="direita" /> : null}
    </button>
  );

  // No papel vai para o alto da lista, dizendo que ali está só uma parte dela.
  return (
    <Inline data-contract="paginacao" justify="end" gap={2} className="print:order-first print:justify-start">
      <p data-contract="parte-da-lista" className="hidden text-[9pt] font-semibold print:block">
        {de !== null && ate !== null ? `Parte da lista: registros ${de} a ${ate} de ${info.total}` : `Parte da lista: página ${info.atual} de ${info.ultima}`}, a página que estava aberta.{arquivo ? ' A lista inteira sai em Exportar CSV.' : ''}
      </p>
      <Inline asChild wrap justify="end" gap={2} className="min-w-0 print:hidden">
        <nav aria-label="Paginação">
          <Inline wrap gap={1}>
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
                      : `${borda} min-w-7 border-[var(--border)] bg-transparent px-2 tabular-nums text-[var(--text-dim)] transition-colors hover:bg-[var(--bg-2)] hover:text-[var(--text)]`
                  }
                >
                  {p}
                </button>
              ),
            )}
            {extremo('direita', 'Próximo', info.atual >= info.ultima, info.atual + 1)}
          </Inline>
          <span aria-live="polite" className="ml-1 border-l border-[var(--border)] pl-3 text-[11.5px] leading-none whitespace-nowrap tabular-nums max-[23.75rem]:border-l-0 max-[23.75rem]:pl-0 text-[var(--text-mute)]">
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
    </Inline>
  );
}
