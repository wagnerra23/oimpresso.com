// Ações do relatório (2026-12-25): exportar, imprimir e a volta para a versão clássica (`?classico=1`), que
// fica à vista enquanto a Blade existir. A impressão sem menu está em `resources/css/cockpit.css`.
import type { ReactNode } from 'react';
import { Printer } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Inline } from '@/Components/layout';
import { RelatoriosExportarCsv } from './RelatoriosExportarCsv';

type Props = {
  url: string;
  /** Endereço da versão clássica, quando não é o mesmo da tela; null = a tela não tem clássica. */
  classica?: string | null;
  /** Sem filtros, sem botão de CSV. */
  filtros?: Record<string, string | number | null | undefined>;
  children?: ReactNode;
};

export function RelatoriosAcoes({ url, classica = url, filtros, children }: Props) {
  return (
    <Inline data-contract="acoes-do-relatorio" wrap gap={2} className="print:hidden">
      {children}
      {filtros ? <RelatoriosExportarCsv url={url} filtros={filtros} /> : null}
      <Button type="button" size="sm" variant="outline" onClick={() => window.print()}>
        <Printer className="size-3.5" aria-hidden />
        Imprimir
      </Button>
      {classica ? (
        <a href={`${classica}?classico=1`} data-contract="abrir-classica" className="text-xs text-muted-foreground underline underline-offset-2 hover:text-foreground">
          Abrir a versão clássica
        </a>
      ) : null}
    </Inline>
  );
}
