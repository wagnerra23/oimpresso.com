// Ações do relatório: exportar e imprimir. A impressão sem menu está em `resources/css/cockpit.css`.
// Sem link para a versão antiga ([W] 2027-01-01).
import type { ReactNode } from 'react';
import { Printer } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Inline } from '@/Components/layout';
import { RelatoriosExportarCsv } from './RelatoriosExportarCsv';

type Props = {
  url: string;
  /** Sem filtros, sem botão de CSV. */
  filtros?: Record<string, string | number | null | undefined>;
  children?: ReactNode;
};

export function RelatoriosAcoes({ url, filtros, children }: Props) {
  return (
    <Inline data-contract="acoes-do-relatorio" wrap gap={2} className="print:hidden">
      {children}
      {filtros ? <RelatoriosExportarCsv url={url} filtros={filtros} /> : null}
      <Button type="button" size="sm" variant="outline" onClick={() => window.print()}>
        <Printer className="size-3.5" aria-hidden />
        Imprimir
      </Button>
    </Inline>
  );
}
