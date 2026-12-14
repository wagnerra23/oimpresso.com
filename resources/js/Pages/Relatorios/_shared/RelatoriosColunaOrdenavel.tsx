// Cabeçalho de coluna que ordena a tabela no servidor (onda F-backend, 2026-12-14). A ordem vale em
// todas as páginas porque o ReportController ordena a consulta antes de paginar; a coluna só é
// ordenável se estiver na whitelist do controller (`ordemPedida`). Clicar de novo inverte a direção.
import { ArrowDown, ArrowUp, ArrowUpDown } from 'lucide-react';

export type DirecaoDaOrdem = 'asc' | 'desc';

type Props = {
  rotulo: string;
  coluna: string;
  ordem: string;
  direcao: DirecaoDaOrdem;
  onOrdenar: (coluna: string, direcao: DirecaoDaOrdem) => void;
  alinhar?: 'left' | 'right';
  /** Direção do primeiro clique: valor e data começam do maior, texto do A. */
  primeira?: DirecaoDaOrdem;
};

export function RelatoriosColunaOrdenavel({ rotulo, coluna, ordem, direcao, onOrdenar, alinhar = 'left', primeira = 'asc' }: Props) {
  const ativa = ordem === coluna;
  const proxima: DirecaoDaOrdem = ativa ? (direcao === 'asc' ? 'desc' : 'asc') : primeira;
  const Icone = !ativa ? ArrowUpDown : direcao === 'asc' ? ArrowUp : ArrowDown;
  const sentido = direcao === 'asc' ? 'crescente' : 'decrescente';

  return (
    <th
      scope="col"
      aria-sort={ativa ? (direcao === 'asc' ? 'ascending' : 'descending') : 'none'}
      className={`px-[10px] py-[7px] font-semibold ${alinhar === 'right' ? 'text-right' : 'text-left'}`}
    >
      <button
        type="button"
        onClick={() => onOrdenar(coluna, proxima)}
        className="inline-flex items-center gap-1 uppercase hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
        title={ativa ? `Ordenado por ${rotulo.toLowerCase()}, ${sentido}. Clique para inverter.` : `Ordenar por ${rotulo.toLowerCase()}`}
      >
        {rotulo}
        <Icone className="size-3" aria-hidden />
      </button>
    </th>
  );
}
