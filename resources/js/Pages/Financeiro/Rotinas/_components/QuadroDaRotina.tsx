// O quadro que o servidor montou: colunas, linhas e resumo (US-FIN-100). Usado nas rotinas e no portal do contador.

import { Inline } from '@/Components/layout';
import type { Quadro } from '../_lib/planilha';

export function QuadroDaRotina({ quadro }: { quadro: Quadro }) {
  return (
    <>
      <div className="overflow-x-auto">
        <table className="w-full text-sm">
          <thead className="border-b border-border text-left text-xs text-muted-foreground">
            <tr>{quadro.colunas.map((c) => <th key={c} scope="col" className="px-2 py-2 font-medium">{c}</th>)}</tr>
          </thead>
          <tbody>
            {quadro.linhas.map((l, i) => (
              <tr key={i} className="border-b border-border">{l.map((v, j) => <td key={j} className="px-2 py-2 tabular-nums">{v}</td>)}</tr>
            ))}
            {quadro.linhas.length === 0 && <tr><td colSpan={quadro.colunas.length} className="px-2 py-4 text-muted-foreground">Nada a mostrar.</td></tr>}
          </tbody>
        </table>
      </div>
      {quadro.resumo.map(([rotulo, valor]) => (
        <Inline key={rotulo} justify="between" className="border-b border-border pb-1 text-sm">
          <span className="text-muted-foreground">{rotulo}</span><b className="tabular-nums">{valor}</b>
        </Inline>
      ))}
    </>
  );
}
