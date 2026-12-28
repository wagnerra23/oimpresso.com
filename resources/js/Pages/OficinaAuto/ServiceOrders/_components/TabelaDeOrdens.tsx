// Tabela da aba Ordens de serviço (.ofm-tabela do protótipo). No celular cada OS vira um bloco.
// Total e contagem vêm do servidor e valem para o filtro inteiro, não só para a página.

import { ChevronLeft, ChevronRight, Clock, TriangleAlert } from 'lucide-react';
import { Inline } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { toneForColor } from './board/boardTone';
import { prazoDoCartao, TOM_TEXTO, type Tom } from './board/patio';
import PlacaVeiculo from './board/PlacaVeiculo';

export interface OrdemDaLista {
  id: number;
  placa: string | null;
  veiculo: string | null;
  servico: string | null;
  cliente: string | null;
  etapa: string | null;
  cor: string | null;
  aberta: boolean;
  expected_completion: string | null;
  is_overdue: boolean;
  /** quando saiu da oficina; só na OS encerrada */
  saida: string | null;
  mecanico: string | null;
  total: number;
  /** retorno em garantia tem item e soma zero: não está "a orçar" */
  tem_itens?: boolean;
}

export interface PaginaDeOrdens {
  data: OrdemDaLista[];
  current_page: number;
  last_page: number;
  total: number;
}

interface Props {
  pagina: PaginaDeOrdens;
  total: number;
  onAbrir: (id: number) => void;
  onPagina: (pagina: number) => void;
}

const brl = (n: number) => n.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

function prazo(o: OrdemDaLista): { txt: string; tom: Tom } {
  if (o.aberta) return prazoDoCartao(o);
  const dia = o.saida ? new Date(o.saida).toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit', year: '2-digit' }) : null;
  return { txt: dia ?? '—', tom: 'neutro' };
}

const TH = 'whitespace-nowrap border-b border-border px-2 pb-2 pt-2.5 text-left text-xs font-medium text-muted-foreground';
const TD = 'h-[46px] px-2 py-2 align-middle max-md:h-auto max-md:py-0.5 max-md:pl-0 max-md:pr-3.5';
// Serviço e cliente dividem o que sobra: com o menu lateral aberto a 1280 px o Total não sai da vista.
const LINHA = 'w-1/2 max-w-0 truncate text-muted-foreground max-md:block max-md:w-auto max-md:max-w-none max-md:whitespace-normal';
// Primeira e última coluna alinham com a borda da caixa.
const PONTAS = '[&>*:first-child]:pl-3 [&>*:last-child]:pr-3 max-md:[&>*:first-child]:pl-0';

export default function TabelaDeOrdens({ pagina, total, onAbrir, onPagina }: Props) {
  const { current_page: atual, last_page: ultima } = pagina;

  return (
    <>
      <div className="overflow-x-auto rounded-lg border border-border bg-card">
        <table className="w-full border-collapse text-[13px] max-md:block">
          <thead className="max-md:hidden">
            <tr className={PONTAS}>
              <th className={TH}>OS</th>
              <th className={TH}>Veículo</th>
              <th className={TH}>Serviço</th>
              <th className={TH}>Cliente</th>
              <th className={TH}>Etapa</th>
              <th className={TH}>Prazo</th>
              <th className={TH}>Mecânico</th>
              <th className={TH + ' !text-right'}>Total</th>
            </tr>
          </thead>
          <tbody className="max-md:block">
            {pagina.data.map((o) => {
              const p = prazo(o);
              const Icone = p.tom === 'neg' ? TriangleAlert : Clock;
              return (
                <tr
                  key={o.id}
                  onClick={() => onAbrir(o.id)}
                  data-testid={`ordem-${o.id}`}
                  className={PONTAS + ' cursor-pointer border-b border-border/60 last:border-b-0 hover:bg-muted/50 max-md:block max-md:p-3'}
                >
                  <td className={TD}>
                    <button
                      type="button"
                      onClick={(e) => { e.stopPropagation(); onAbrir(o.id); }}
                      aria-label={`Abrir OS ${o.id}`}
                      className="rounded font-mono text-xs text-muted-foreground hover:text-foreground"
                    >
                      #{o.id}
                    </button>
                  </td>
                  <td className={TD + ' whitespace-nowrap'}>
                    {o.placa ? <PlacaVeiculo placa={o.placa} /> : null}
                    <b className={'font-semibold text-foreground' + (o.placa ? ' ml-2' : '')}>{o.veiculo ?? (o.placa ? '' : 'Sem veículo')}</b>
                  </td>
                  <td className={TD + ' ' + LINHA} title={o.servico ?? undefined}>{o.servico}</td>
                  <td className={TD + ' ' + LINHA} title={o.cliente ?? undefined}>{o.cliente ?? '—'}</td>
                  <td className={TD + ' whitespace-nowrap'}>
                    <span className={'mr-1.5 inline-block h-2 w-2 rounded-full ' + toneForColor(o.cor).dot} aria-hidden />
                    {o.etapa ?? '—'}
                  </td>
                  <td className={TD + ' whitespace-nowrap ' + TOM_TEXTO[p.tom]}>
                    {o.aberta ? <Icone size={12} className="mr-1 inline-block align-[-1.5px]" aria-hidden /> : null}
                    {p.txt}
                  </td>
                  <td className={TD + ' max-w-[84px] truncate text-muted-foreground max-md:hidden'} title={o.mecanico ?? 'Sem mecânico'}>{o.mecanico ?? '—'}</td>
                  <td className={TD + ' whitespace-nowrap text-right tabular-nums'}>
                    {o.total > 0 || o.tem_itens ? brl(o.total) : <span className="text-muted-foreground">{o.aberta ? 'a orçar' : '—'}</span>}
                  </td>
                </tr>
              );
            })}
          </tbody>
          <tfoot className="max-md:block">
            <tr className={PONTAS + ' border-t border-border font-semibold text-muted-foreground max-md:block max-md:p-3'}>
              <td colSpan={7} className={TD}>{pagina.total} {pagina.total === 1 ? 'ordem' : 'ordens'}</td>
              <td className={TD + ' whitespace-nowrap text-right tabular-nums'} data-testid="ordens-total">{brl(total)}</td>
            </tr>
          </tfoot>
        </table>
      </div>

      {ultima > 1 ? (
        <Inline asChild className="justify-end pt-3 text-[13px] text-muted-foreground">
          <nav aria-label="Páginas">
            <Button variant="outline" size="sm" disabled={atual <= 1} onClick={() => onPagina(atual - 1)} aria-label="Página anterior"><ChevronLeft size={14} aria-hidden /></Button>
            <span className="tabular-nums">Página {atual} de {ultima}</span>
            <Button variant="outline" size="sm" disabled={atual >= ultima} onClick={() => onPagina(atual + 1)} aria-label="Próxima página"><ChevronRight size={14} aria-hidden /></Button>
          </nav>
        </Inline>
      ) : null}
    </>
  );
}
