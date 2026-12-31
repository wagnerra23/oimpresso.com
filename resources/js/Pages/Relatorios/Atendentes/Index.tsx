// Relatório de atendentes, leitura "Pedidos" (service_staff_report) · charter/casos ao lado.
// Não calcula valor: desconto, rodapé e total por atendente chegam prontos do controller (telaAtendentes, as mesmas
// vendas que a Blade pede a /sells), 25 por página no servidor.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Skeleton } from '@/Components/ui/skeleton';
import { Inline, Stack } from '@/Components/layout';
import { formatDecimalPtBR } from '@/Lib/numberPtBR';
import { Paginacao, type PaginacaoInfo } from '../_shared/Paginacao';
import { LinkDaVenda } from '../_shared/LinkDaVenda';
import { PeriodoRelatorio } from '../_shared/PeriodoRelatorio';
import { RelatoriosAcoes } from '../_shared/RelatoriosAcoes';
import { SeletorDoFiltro } from '../_shared/SeletorDoFiltro';
import { VariantesAtendentes } from '../_shared/VariantesAtendentes';
import { classeCarregando, useCarregando } from '../_shared/useCarregando';
import { EstadoDaConsulta, LinhaVazia } from '../_shared/EstadoDaConsulta';
import { DicaDeRolagem } from '../_shared/DicaDeRolagem';

type Opcao = { id: number; nome: string };
type Filtros = { service_staff_id: string; location_id: string; start_date: string; end_date: string };
type Valores = { subtotal: number; desconto: number; imposto: number; total: number };
type Props = {
  /** Sem nenhuma permissão de venda, a lista de Vendas não abre, e estas vendas também não. */
  ve_lista: boolean;
  linhas: (Valores & { id: number; data: string; venda: string; atendente: string; local: string })[];
  rodape: Valores;
  por_atendente?: { id: number; nome: string; vendas: number; total: number }[];
  paginacao: PaginacaoInfo;
  filtros: Filtros;
  atendentes: Opcao[];
  locais: Opcao[];
  moeda: { simbolo: string; casas: number };
};

const URL = '/reports/service-staff-report';
const VALORES = ['subtotal', 'desconto', 'imposto', 'total'] as const;

function AtendentesIndex({ ve_lista = true, linhas, rodape, por_atendente, paginacao, filtros, atendentes, locais, moeda }: Props) {
  const consulta = useCarregando();
  const dinheiro = (v: number) => `${moeda.simbolo} ${formatDecimalPtBR(Number(v), moeda.casas)}`;

  const navegar = (mudanca: Partial<Filtros> & { page?: number }) =>
    router.get(URL, { tela: 'nova', ...filtros, page: 1, ...mudanca }, {
      preserveState: true, preserveScroll: true, replace: true, only: ['linhas', 'rodape', 'por_atendente', 'paginacao', 'filtros'],
    });

  const th = 'px-[10px] py-[7px] font-semibold max-sm:px-1.5';
  const td = 'px-[10px] py-[5px] max-sm:px-1.5';
  const num = `${td} text-right font-mono text-xs tabular-nums whitespace-nowrap`;
  const cabecalho = 'bg-muted text-[10px] leading-[1.2] uppercase tracking-[.05em] text-muted-foreground';

  return (
    <>
      <div data-contract="header">
        <PageHeader title="Atendentes" subtitle="Quanto cada atendente vendeu no período, pedido a pedido" />
      </div>
      <Stack gap={4} className="px-6 pt-4">
        <VariantesAtendentes atual="pedidos" filtros={filtros} />
        <Inline data-contract="filtros" wrap gap={null} align="start" className="gap-x-2 gap-y-3">
          <SeletorDoFiltro rotulo="Atendente" todos="Todos os atendentes" opcoes={atendentes} valor={filtros.service_staff_id} escolher={service_staff_id => navegar({ service_staff_id })} />
          <SeletorDoFiltro rotulo="Local" todos="Todos os locais" opcoes={locais} valor={filtros.location_id} escolher={location_id => navegar({ location_id })} />
          <PeriodoRelatorio inicio={filtros.start_date} fim={filtros.end_date} onChange={(start_date, end_date) => navegar({ start_date, end_date })} />
        </Inline>

        <Inline justify="end">
          <RelatoriosAcoes url={URL} filtros={ve_lista ? filtros : undefined} />
        </Inline>

        <EstadoDaConsulta {...consulta} />

        {!ve_lista ? (
          <p data-contract="sem-acesso" className="rounded-lg border border-dashed bg-card px-4 py-6 text-center text-sm text-muted-foreground">Seu acesso não inclui as vendas. Quem administra os acessos da empresa pode liberar.</p>
        ) : (
          <>
            <Deferred data="por_atendente" fallback={<Skeleton className="h-24 w-full" aria-label="Somando por atendente" />}>
              {por_atendente && por_atendente.length > 0 ? (
                <section data-contract="por-atendente" className="overflow-x-auto rounded-lg border bg-card">
                  <h2 className="px-[10px] py-2 text-[13px] font-semibold max-sm:px-1.5">Total por atendente</h2>
                  <table className="w-full border-t text-[12.5px]">
                    <thead className={cabecalho}>
                      <tr>
                        <th scope="col" className={`${th} text-left`}>Atendente</th>
                        <th scope="col" className={`${th} text-right`}>Vendas</th>
                        <th scope="col" className={`${th} text-right`}>Total</th>
                      </tr>
                    </thead>
                    <tbody>
                      {por_atendente.map(a => (
                        <tr key={a.id} className="border-t">
                          <td className={td}>{a.nome}</td>
                          <td className={num}>{a.vendas}</td>
                          <td className={num}>{dinheiro(a.total)}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </section>
              ) : <></>}
            </Deferred>

            <DicaDeRolagem />
            <div data-contract="tabela" aria-busy={consulta.carregando} className={`overflow-x-auto rounded-lg border bg-card ${classeCarregando(consulta.carregando)}`}>
              <table className="w-full text-[12.5px]">
                <caption className="sr-only">Pedidos por atendente, página {paginacao.atual}</caption>
                <thead className={cabecalho}>
                  <tr>
                    <th scope="col" className={`${th} text-left`}>Data</th>
                    <th scope="col" className={`${th} text-left`}>Venda</th>
                    <th scope="col" className={`${th} text-left`}>Atendente</th>
                    <th scope="col" className={`${th} text-right sm:hidden`}>Total</th>
                    <th scope="col" className={`${th} text-left`}>Local</th>
                    <th scope="col" className={`${th} text-right`}>Subtotal</th>
                    <th scope="col" className={`${th} text-right`}>Desconto</th>
                    <th scope="col" className={`${th} text-right`}>Imposto</th>
                    <th scope="col" className={`${th} text-right max-sm:hidden`}>Total</th>
                  </tr>
                </thead>
                <tbody>
                  {linhas.length === 0 ? (
                    <LinhaVazia colSpan={9} texto="Nenhuma venda com atendente no período." />
                  ) : linhas.map(l => (
                    <tr key={l.id} className="border-t">
                      <td className={`${td} whitespace-nowrap max-sm:whitespace-normal`}>{l.data}</td>
                      <td className={`${td} whitespace-nowrap`}><LinkDaVenda id={l.id} numero={l.venda} /></td>
                      <td className={`${td} min-w-28 max-sm:min-w-20`}>{l.atendente}</td>
                      {/* No celular o total vem junto do nome; no computador, no fim da conta. */}
                      <td className={`${num} sm:hidden`}>{dinheiro(l.total)}</td>
                      <td className={`${td} min-w-24`}>{l.local}</td>
                      {VALORES.map(c => <td key={c} className={c === 'total' ? `${num} max-sm:hidden` : num}>{dinheiro(l[c])}</td>)}
                    </tr>
                  ))}
                </tbody>
                <tfoot className="border-t bg-muted font-semibold">
                  <tr>
                    <th scope="row" colSpan={3} className={`${th} text-left`}>Total desta página</th>
                    <td className={`${num} sm:hidden`}>{dinheiro(rodape.total)}</td>
                    <td />
                    {VALORES.map(c => <td key={c} className={c === 'total' ? `${num} max-sm:hidden` : num} data-testid={`rat-rodape-${c}`}>{dinheiro(rodape[c])}</td>)}
                  </tr>
                </tfoot>
              </table>
            </div>

            <Paginacao info={paginacao} irPara={p => navegar({ page: p })} />
          </>
        )}
      </Stack>
    </>
  );
}

AtendentesIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;

export default AtendentesIndex;
