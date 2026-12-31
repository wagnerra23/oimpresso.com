// Relatório de ajustes de estoque (stock_adjustment_report) · charter/casos ao lado.
// Não calcula valor: os quatro totais, o total por motivo e a lista chegam prontos do controller (consultaAjustes e
// MotivoDoAjuste, os mesmos da Blade), 25 por página no servidor.
import AppShellV2 from '@/Layouts/AppShellV2';
import { router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Grid, Inline, Stack } from '@/Components/layout';
import { formatDecimalPtBR } from '@/Lib/numberPtBR';
import DetalheAjusteDialog from '@/Pages/StockAdjustment/_components/DetalheAjusteDialog';
import { Paginacao, type PaginacaoInfo } from '../_shared/Paginacao';
import { PeriodoRelatorio } from '../_shared/PeriodoRelatorio';
import { RelatoriosAcoes } from '../_shared/RelatoriosAcoes';
import { RelatoriosBusca } from '../_shared/RelatoriosBusca';
import { SeletorDoFiltro } from '../_shared/SeletorDoFiltro';
import { classeCarregando, useCarregando } from '../_shared/useCarregando';
import { EstadoDaConsulta, LinhaVazia } from '../_shared/EstadoDaConsulta';
import { DicaDeRolagem } from '../_shared/DicaDeRolagem';

type Filtros = { location_id: string; start_date: string; end_date: string; q: string };
type Linha = { id: number; data: string; ref: string; local: string; tipo: string; total: number | null; recuperado: number | null; motivo: string; por: string };
type Props = {
  /** null = quem abre não vê preço de compra. */
  totais: { normal: number; anormal: number; total: number; recuperado: number } | null;
  por_motivo: { nome: string; ajustes: number; pecas: number; total: number | null }[];
  linhas: Linha[];
  /** A lista de ajustes tem permissão própria; os totais seguem a do relatório. */
  ve_lista: boolean;
  abre_ajuste: boolean;
  paginacao: PaginacaoInfo;
  filtros: Filtros;
  locais: { id: number; nome: string }[];
  moeda: { simbolo: string; casas: number };
};

const URL = '/reports/stock-adjustment-report';

function AjustesIndex({ totais, por_motivo, linhas, ve_lista, abre_ajuste, paginacao, filtros, locais, moeda }: Props) {
  const consulta = useCarregando();
  const [aberto, setAberto] = useState<number | null>(null);
  const dinheiro = (v: number | null) => (v === null ? '—' : `${moeda.simbolo} ${formatDecimalPtBR(Number(v), moeda.casas)}`);

  const navegar = (mudanca: Partial<Filtros> & { page?: number }) =>
    router.get(URL, { tela: 'nova', ...filtros, page: 1, ...mudanca }, {
      preserveState: true, preserveScroll: true, replace: true, only: ['totais', 'por_motivo', 'linhas', 'paginacao', 'filtros'],
    });

  const th = 'px-[10px] py-[7px] font-semibold max-sm:px-1.5';
  const td = 'px-[10px] py-[5px] max-sm:px-1.5';
  const num = `${td} text-right font-mono text-xs tabular-nums whitespace-nowrap`;
  const cabecalho = 'bg-muted text-[10px] leading-[1.2] uppercase tracking-[.05em] text-muted-foreground';
  const colunas = totais ? 8 : 6;
  const numeros: [string, number, string][] = totais ? [
    ['Total ajustado', totais.total, 'total'], ['Ajuste normal', totais.normal, 'normal'], ['Ajuste anormal', totais.anormal, 'anormal'], ['Valor recuperado', totais.recuperado, 'recuperado'],
  ] : [];

  return (
    <>
      <div data-contract="header">
        <PageHeader title="Ajustes de estoque" subtitle="Quanto saiu do estoque por ajuste, por motivo e por documento" />
      </div>
      <Stack gap={4} className="px-6 pt-4">
        <Inline data-contract="filtros" wrap gap={null} align="start" className="gap-x-2 gap-y-3">
          <SeletorDoFiltro rotulo="Local" todos="Todos os locais" opcoes={locais} valor={filtros.location_id} escolher={location_id => navegar({ location_id })} />
          <PeriodoRelatorio inicio={filtros.start_date} fim={filtros.end_date} onChange={(start_date, end_date) => navegar({ start_date, end_date })} />
          {ve_lista ? <RelatoriosBusca rotulo="Buscar na lista" dica="Ref., observação ou local" valor={filtros.q} buscar={q => navegar({ q })} /> : null}
        </Inline>

        <Inline justify="end">
          <RelatoriosAcoes url={URL} filtros={ve_lista ? filtros : undefined} />
        </Inline>

        <EstadoDaConsulta {...consulta} />

        {totais ? (
          <Grid asChild cols={2} gap={3} className="lg:grid-cols-4 print:grid-cols-4">
            <dl data-contract="totais">
              {numeros.map(([rotulo, valor, id]) => (
                <div key={id} className="rounded-lg border bg-card px-4 py-2.5">
                  <dt className="text-[10.5px] font-semibold uppercase tracking-[.04em] text-[var(--text-mute)]">{rotulo}</dt>
                  <dd className="font-mono text-base font-semibold tabular-nums whitespace-nowrap" data-testid={`raj-${id}`}>{dinheiro(valor)}</dd>
                </div>
              ))}
            </dl>
          </Grid>
        ) : (
          <p data-contract="nota-do-custo" className="text-xs text-muted-foreground">Os valores aparecem para quem tem a permissão de ver preço de compra.</p>
        )}

        <section data-contract="por-motivo" className={`overflow-x-auto rounded-lg border bg-card ${classeCarregando(consulta.carregando)}`}>
          <h2 className="px-[10px] py-2 text-[13px] font-semibold max-sm:px-1.5">Total por motivo</h2>
          <table className="w-full border-t text-[12.5px]">
            <thead className={cabecalho}>
              <tr>
                <th scope="col" className={`${th} text-left`}>Motivo</th>
                <th scope="col" className={`${th} text-right`}>Ajustes</th>
                <th scope="col" className={`${th} text-right`}>Peças</th>
                {totais ? <th scope="col" className={`${th} text-right`}>Total</th> : null}
              </tr>
            </thead>
            <tbody>
              {por_motivo.length === 0 ? (
                <LinhaVazia colSpan={totais ? 4 : 3} texto="Nenhum ajuste no período." />
              ) : por_motivo.map(m => (
                <tr key={m.nome} className="border-t">
                  <td className={td}>{m.nome}</td>
                  <td className={num}>{m.ajustes}</td>
                  <td className={num}>{formatDecimalPtBR(m.pecas, 2)}</td>
                  {totais ? <td className={num}>{dinheiro(m.total)}</td> : null}
                </tr>
              ))}
            </tbody>
          </table>
        </section>

        {ve_lista ? (
          <>
            <DicaDeRolagem />
            <div data-contract="tabela" aria-busy={consulta.carregando} className={`overflow-x-auto rounded-lg border bg-card ${classeCarregando(consulta.carregando)}`}>
              <table className="w-full text-[12.5px]">
                <caption className="sr-only">Ajustes de estoque, página {paginacao.atual}</caption>
                <thead className={cabecalho}>
                  <tr>
                    <th scope="col" className={`${th} text-left`}>Data</th>
                    <th scope="col" className={`${th} text-left`}>Ref.</th>
                    {totais ? <th scope="col" className={`${th} text-right sm:hidden`}>Total</th> : null}
                    <th scope="col" className={`${th} text-left`}>Local</th>
                    <th scope="col" className={`${th} text-left`}>Tipo</th>
                    {totais ? <th scope="col" className={`${th} text-right max-sm:hidden`}>Total</th> : null}
                    {totais ? <th scope="col" className={`${th} text-right`}>Recuperado</th> : null}
                    <th scope="col" className={`${th} text-left`}>Motivo</th>
                    <th scope="col" className={`${th} text-left`}>Lançado por</th>
                  </tr>
                </thead>
                <tbody>
                  {linhas.length === 0 ? (
                    <LinhaVazia colSpan={colunas} texto="Nenhum ajuste na lista." />
                  ) : linhas.map(l => (
                    <tr key={l.id} className="border-t">
                      <td className={`${td} whitespace-nowrap`}>{l.data}</td>
                      <td className={`${td} whitespace-nowrap`}>
                        {abre_ajuste
                          ? <button type="button" className="text-primary underline-offset-2 hover:underline" title={`Ver o ajuste ${l.ref}`} onClick={() => setAberto(l.id)}>{l.ref || 'Ver'}</button>
                          : l.ref}
                      </td>
                      {/* No celular o total vem junto do documento; no computador, depois do tipo. */}
                      {totais ? <td className={`${num} sm:hidden`}>{dinheiro(l.total)}</td> : null}
                      <td className={`${td} min-w-24`}>{l.local}</td>
                      <td className={td}>{l.tipo}</td>
                      {totais ? <td className={`${num} max-sm:hidden`}>{dinheiro(l.total)}</td> : null}
                      {totais ? <td className={num}>{dinheiro(l.recuperado)}</td> : null}
                      <td className={`${td} min-w-64`}>{l.motivo}</td>
                      <td className={`${td} min-w-32`}>{l.por}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <Paginacao info={paginacao} irPara={p => navegar({ page: p })} />
          </>
        ) : (
          <p data-contract="sem-lista" className="text-xs text-muted-foreground">A lista de documentos aparece para quem pode ver compras.</p>
        )}
      </Stack>
      <DetalheAjusteDialog id={aberto} onClose={() => setAberto(null)} />
    </>
  );
}

AjustesIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;

export default AjustesIndex;
