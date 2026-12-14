// Botão "Exportar CSV" dos relatórios (onda F-backend, 2026-12-14): baixa o arquivo pela MESMA URL da
// tela, com os filtros e a ordem que estão na tela, e `formato=csv`. O servidor confere a permissão e o
// negócio como na tela e manda todas as linhas do filtro (não só a página).
import { Download } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { urlDoCsv } from './urlDoCsv';

type Props = { url: string; filtros: Record<string, string | number | null | undefined> };

export function RelatoriosExportarCsv({ url, filtros }: Props) {
  return (
    <Button asChild size="sm" variant="outline">
      <a href={urlDoCsv(url, filtros)} data-contract="exportar-csv" download>
        <Download className="size-3.5" aria-hidden />
        Exportar CSV
      </a>
    </Button>
  );
}
