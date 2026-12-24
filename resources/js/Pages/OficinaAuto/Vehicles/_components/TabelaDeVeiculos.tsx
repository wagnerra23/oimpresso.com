// Tabela da aba Veículos (.ofm-tabela do protótipo). No celular cada veículo vira um bloco.

import { Link, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { Inline } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { cn } from '@/Lib/utils';
import { toneForColor } from '../../ServiceOrders/_components/board/boardTone';
import { TOM_TEXTO } from '../../ServiceOrders/_components/board/patio';
import PlacaVeiculo from '../../ServiceOrders/_components/board/PlacaVeiculo';
import { alvoDaRevisao, TOM_DA_REVISAO, type Revisao } from './revisao';

export interface VeiculoDaLista {
  id: number;
  placa: string;
  placa2: string | null;
  veiculo: string | null;
  cliente: string | null;
  km: number | null;
  ultima_visita: string | null;
  revisao: Revisao | null;
  /** a OS aberta; null = fora da oficina */
  agora: { id: number; etapa: string | null; cor: string | null } | null;
}

export interface PaginaDeVeiculos {
  data: VeiculoDaLista[];
  current_page: number;
  last_page: number;
  total: number;
}

const TH = 'whitespace-nowrap border-b border-border px-2 pb-2 pt-2.5 text-left text-xs font-medium text-muted-foreground';
const TD = 'h-[46px] whitespace-nowrap px-2 py-2 align-middle max-md:mr-3.5 max-md:inline-block max-md:h-auto max-md:p-0 max-md:py-0.5';
// Veículo e cliente dividem o que sobra: a 1280 px, com o menu aberto, a coluna Agora não sai da vista.
const LINHA = 'w-1/2 max-w-0 truncate max-md:mr-0 max-md:block max-md:w-auto max-md:max-w-none max-md:whitespace-normal';
const PONTAS = '[&>*:first-child]:pl-3 [&>*:last-child]:pr-3 max-md:[&>*:first-child]:pl-0';

export default function TabelaDeVeiculos({ pagina, onPagina }: { pagina: PaginaDeVeiculos; onPagina: (pagina: number) => void }) {
  const { current_page: atual, last_page: ultima } = pagina;

  return (
    <>
      <div className="overflow-x-auto rounded-lg border border-border bg-card">
        <table className="w-full border-collapse text-[13px] max-md:block">
          <thead className="max-md:hidden">
            <tr className={PONTAS}>
              <th className={TH}>Placa</th>
              <th className={TH}>Veículo</th>
              <th className={TH}>Cliente</th>
              <th className={cn(TH, 'text-right')}>Km</th>
              <th className={TH}>Última visita</th>
              <th className={TH}>Próxima revisão</th>
              <th className={TH}>Agora</th>
            </tr>
          </thead>
          <tbody className="max-md:block">
            {pagina.data.map((v) => {
              const ficha = `/oficina-auto/veiculos/${v.id}`;
              const tom = v.revisao ? TOM_DA_REVISAO[v.revisao.situacao] : 'neutro';
              return (
                <tr
                  key={v.id}
                  onClick={(e) => { if (!(e.target as HTMLElement).closest('a')) router.visit(ficha); }}
                  data-testid={`veiculo-${v.id}`}
                  className={cn(PONTAS, 'cursor-pointer border-b border-border/60 last:border-b-0 hover:bg-muted/50 max-md:block max-md:p-3')}
                >
                  <td className={TD}>
                    <Link href={ficha} aria-label={`Abrir a ficha do veículo ${v.placa}`} className="rounded">
                      <Inline gap={1} className="inline-flex">
                        <PlacaVeiculo placa={v.placa} />
                        {v.placa2 ? <PlacaVeiculo placa={v.placa2} /> : null}
                      </Inline>
                    </Link>
                  </td>
                  <td className={cn(TD, LINHA, 'font-semibold text-foreground')} title={v.veiculo ?? undefined}>{v.veiculo ?? 'Veículo'}</td>
                  <td className={cn(TD, LINHA, 'text-muted-foreground')} title={v.cliente ?? undefined}>{v.cliente ?? 'Sem cliente'}</td>
                  <td className={cn(TD, 'text-right tabular-nums text-muted-foreground max-md:hidden')}>{v.km !== null ? v.km.toLocaleString('pt-BR') : '—'}</td>
                  <td className={cn(TD, 'tabular-nums text-muted-foreground max-md:hidden')}>
                    {v.ultima_visita ? new Date(v.ultima_visita).toLocaleDateString('pt-BR') : '—'}
                  </td>
                  <td className={cn(TD, TOM_TEXTO[tom], tom === 'neg' && 'font-semibold')}>
                    {v.revisao ? alvoDaRevisao(v.revisao) : 'Não definida'}{tom === 'neg' ? ' · vencida' : ''}
                  </td>
                  <td className={TD}>
                    {v.agora ? (
                      <>
                        <span className={cn('mr-1.5 inline-block h-2 w-2 rounded-full', toneForColor(v.agora.cor).dot)} aria-hidden />
                        {v.agora.etapa ?? 'Na oficina'}
                      </>
                    ) : <span className="text-muted-foreground">Fora da oficina</span>}
                  </td>
                </tr>
              );
            })}
          </tbody>
        </table>
      </div>

      <Inline justify="between" className="pt-3 text-[13px] text-muted-foreground">
        <span>{pagina.total} {pagina.total === 1 ? 'veículo' : 'veículos'}</span>
        {ultima > 1 ? (
          <Inline asChild>
            <nav aria-label="Páginas">
              <Button variant="outline" size="sm" disabled={atual <= 1} onClick={() => onPagina(atual - 1)} aria-label="Página anterior"><ChevronLeft size={14} aria-hidden /></Button>
              <span className="tabular-nums">Página {atual} de {ultima}</span>
              <Button variant="outline" size="sm" disabled={atual >= ultima} onClick={() => onPagina(atual + 1)} aria-label="Próxima página"><ChevronRight size={14} aria-hidden /></Button>
            </nav>
          </Inline>
        ) : null}
      </Inline>
    </>
  );
}
