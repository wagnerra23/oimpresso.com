// @memcofre tela=/oficina-auto/veiculos/{id} module=OficinaAuto
// Ficha do veículo: o que já foi feito nele aqui, a próxima revisão, o dono e os dados do cadastro.
// Forma: prototipo-ui/cowork/Wagner/oficina-page.jsx §VeiculoFicha, aprovado [W] 2026-12-22.
// Contrato em Show.charter.md + Show.casos.md. RUNBOOK: memory/requisitos/OficinaAuto/RUNBOOK-show.md

import { useCallback, useState, type ReactNode } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { Grid, Inline, Stack } from '@/Components/layout';
import { PageHeader } from '@/Components/PageHeader';
import ModuleTabs from '@/Components/shared/ModuleTabs';
import { Button } from '@/Components/ui/button';
import { cn } from '@/Lib/utils';
import ServiceOrderRichSheet from '../ProducaoOficina/_components/ServiceOrderRichSheet';
import { toneForColor } from '../ServiceOrders/_components/board/boardTone';
import PlacaVeiculo from '../ServiceOrders/_components/board/PlacaVeiculo';
import Secao from '../ServiceOrders/_components/detalhe/Secao';
import { reais } from '../ServiceOrders/_components/detalhe/tipos';
import { alvoDaRevisao, detalheDaRevisao, kmBr, type Revisao } from './_components/revisao';

interface OsDoVeiculo {
  id: number;
  servico: string | null;
  etapa: string | null;
  cor: string | null;
  aberta: boolean;
  entrada: string | null;
  km: number | null;
  /** null = a pessoa não vê ordens de serviço */
  total: number | null;
  tem_itens?: boolean;
}

interface Ficha {
  id: number;
  placa: string;
  placa2: string | null;
  nome: string | null;
  tipo: string | null;
  ano: string | null;
  km: number | null;
  motor: string | null;
  combustivel: string | null;
  cor: string | null;
  chassi: string | null;
  chassi2: string | null;
  renavam: string | null;
  observacoes: string | null;
  codigo_antigo: string | null;
  revisao: Revisao | null;
  dono: { nome: string | null; fone: string | null } | null;
  historico: OsDoVeiculo[];
}

interface Props {
  veiculo: Ficha;
  pode: { editar: boolean; ver_os: boolean; abrir_os: boolean };
}

/** Quantas OS o histórico mostra antes do "Ver todas". */
const HISTORICO_INICIAL = 8;

const Etapa = ({ os }: { os: Pick<OsDoVeiculo, 'etapa' | 'cor'> }) => (
  <span className="whitespace-nowrap text-[13px] text-foreground">
    <span className={cn('mr-1.5 inline-block h-2 w-2 rounded-full', toneForColor(os.cor).dot)} aria-hidden />
    {os.etapa ?? 'Sem etapa'}
  </span>
);

function Dado({ rotulo, valor }: { rotulo: string; valor: string | null | undefined }) {
  return (
    <Inline asChild justify="between" align="start" gap={3} className="py-1">
      <div>
        <dt className="flex-none text-muted-foreground">{rotulo}</dt>
        <dd className={cn('min-w-0 text-right [overflow-wrap:anywhere]', valor ? 'text-foreground' : 'text-muted-foreground')}>{valor || 'Não informado'}</dd>
      </div>
    </Inline>
  );
}

function LinhaDoHistorico({ os, onAbrir }: { os: OsDoVeiculo; onAbrir?: () => void }) {
  const detalhe = [
    `OS #${os.id}`,
    os.entrada ? `aberta em ${new Date(os.entrada).toLocaleDateString('pt-BR')}` : null,
    os.km !== null ? kmBr(os.km) : null,
  ].filter(Boolean).join(' · ');
  const corpo = (
    <>
      <span className="min-w-0 max-sm:col-span-2">
        <b className={cn('line-clamp-2 font-semibold text-foreground', onAbrir && 'group-hover:underline group-hover:underline-offset-2')}>{os.servico || 'Serviço não descrito'}</b>
        <small className="mt-0.5 block text-xs text-muted-foreground">{detalhe}</small>
      </span>
      <Etapa os={os} />
      <span className="text-right text-sm font-semibold tabular-nums text-foreground">
        {os.total === null ? null : os.total > 0 || os.tem_itens ? reais(os.total) : <span className="text-[13px] font-normal text-muted-foreground">{os.aberta ? 'a orçar' : '—'}</span>}
      </span>
    </>
  );

  return (
    <Grid
      asChild
      gap={0}
      className={cn(
        'group w-full grid-cols-[minmax(0,1fr)_auto_100px] items-center gap-3.5 p-3 text-left text-[13px] max-sm:grid-cols-[1fr_auto] max-sm:gap-y-1.5',
        onAbrir && 'rounded-md hover:bg-muted/50',
      )}
    >
      {onAbrir ? <button type="button" onClick={onAbrir}>{corpo}</button> : <div>{corpo}</div>}
    </Grid>
  );
}

export default function VehiclesShow({ veiculo: v, pode }: Props) {
  const [verTodas, setVerTodas] = useState(false);
  const [osAberta, setOsAberta] = useState<number | null>(null);
  const recarregar = useCallback(() => { router.reload({ only: ['veiculo'] }); }, []);

  const visiveis = verTodas ? v.historico : v.historico.slice(0, HISTORICO_INICIAL);
  const naOficina = v.historico.find((o) => o.aberta);
  const r = v.revisao;

  return (
    <>
      <Head title={`${v.placa} · Oficina Auto`} />
      <Stack className="min-h-0 flex-1 bg-background">
        <PageHeader title="Oficina Auto" below={<ModuleTabs modulo="Oficina Auto" />} />

        <div className="min-h-0 flex-1 overflow-y-auto px-6 pb-8 pt-5 max-md:px-4">
          <Link href="/oficina-auto/veiculos" className="mb-2 inline-block text-[13px] text-muted-foreground underline-offset-2 hover:text-foreground hover:underline">
            ‹ Veículos
          </Link>
          <Inline wrap justify="between" gap={3}>
            <Inline wrap className="min-w-0 gap-x-3">
              <PlacaVeiculo placa={v.placa} />
              {v.placa2 ? <PlacaVeiculo placa={v.placa2} /> : null}
              <h2 className="text-xl font-semibold leading-tight tracking-tight text-foreground">{v.nome ?? 'Veículo'}</h2>
              {naOficina ? <Etapa os={naOficina} /> : null}
            </Inline>
            <Inline className="flex-none">
              {pode.editar ? (
                <Button variant="outline" size="sm" asChild><Link href={`/oficina-auto/veiculos/${v.id}/edit`}>Editar</Link></Button>
              ) : null}
              {naOficina && pode.ver_os ? (
                <Button size="sm" asChild><Link href={`/oficina-auto/ordens-servico/${naOficina.id}`}>Ver OS #{naOficina.id}</Link></Button>
              ) : null}
              {!naOficina && pode.abrir_os ? (
                <Button size="sm" asChild><Link href={`/oficina-auto/ordens-servico/create?vehicle=${v.id}`}>Abrir OS</Link></Button>
              ) : null}
            </Inline>
          </Inline>

          <Grid gap={0} className="mt-6 grid-cols-[minmax(0,1fr)_300px] items-start gap-7 max-lg:grid-cols-1 max-lg:gap-4">
            <section>
              <h3 className="mb-2.5 text-[15px] font-semibold tracking-tight text-foreground">
                Serviços feitos aqui <span className="ml-1 font-normal text-muted-foreground">{v.historico.length}</span>
              </h3>
              {v.historico.length === 0 ? (
                <div className="space-y-1 rounded-lg border border-border bg-card py-12 text-center">
                  <p className="text-sm font-semibold text-foreground">Nenhum serviço ainda</p>
                  <p className="text-[13px] text-muted-foreground">A primeira OS deste veículo aparece aqui.</p>
                </div>
              ) : (
                <ul className="divide-y divide-border/60 rounded-lg border border-border bg-card" data-testid="historico-os">
                  {visiveis.map((os) => (
                    <li key={os.id}><LinhaDoHistorico os={os} onAbrir={pode.ver_os ? () => setOsAberta(os.id) : undefined} /></li>
                  ))}
                </ul>
              )}
              {v.historico.length > HISTORICO_INICIAL ? (
                <Button type="button" variant="ghost" size="sm" className="mt-2" aria-expanded={verTodas} onClick={() => setVerTodas((x) => !x)}>
                  {verTodas ? 'Mostrar só as recentes' : `Ver todas as ${v.historico.length} OS`}
                </Button>
              ) : null}
            </section>

            <aside aria-label="Dados do veículo" className="[&>section:first-child]:pt-0">
              <Secao titulo="Próxima revisão">
                {r ? (
                  <>
                    <p className={cn('text-xl font-semibold tracking-tight', r.situacao === 'vencida' ? 'text-destructive-fg' : 'text-foreground')}>{alvoDaRevisao(r)}</p>
                    <p className="mt-0.5 text-muted-foreground">{detalheDaRevisao(r)}</p>
                  </>
                ) : <p className="text-muted-foreground">Defina os quilômetros ou a data da próxima revisão ao editar o veículo.</p>}
              </Secao>
              <Secao titulo="Dono">
                <dl>
                  <Dado rotulo="Cliente" valor={v.dono?.nome} />
                  <Dado rotulo="Telefone" valor={v.dono?.fone} />
                </dl>
              </Secao>
              <Secao titulo="Veículo">
                <dl>
                  <Dado rotulo="Km atual" valor={v.km?.toLocaleString('pt-BR')} />
                  <Dado rotulo="Tipo" valor={v.tipo} />
                  <Dado rotulo="Ano" valor={v.ano} />
                  <Dado rotulo="Motor" valor={v.motor} />
                  <Dado rotulo="Combustível" valor={v.combustivel} />
                  <Dado rotulo="Cor" valor={v.cor} />
                  <Dado rotulo="Chassi" valor={v.chassi} />
                  <Dado rotulo="Renavam" valor={v.renavam} />
                  {v.chassi2 ? <Dado rotulo="Segundo chassi" valor={v.chassi2} /> : null}
                  {v.codigo_antigo ? <Dado rotulo="Código no sistema antigo" valor={v.codigo_antigo} /> : null}
                </dl>
              </Secao>
              {v.observacoes ? (
                <Secao titulo="Observações"><p className="whitespace-pre-wrap text-muted-foreground">{v.observacoes}</p></Secao>
              ) : null}
            </aside>
          </Grid>
        </div>
      </Stack>

      <ServiceOrderRichSheet
        serviceOrderId={osAberta}
        open={osAberta !== null}
        onOpenChange={(aberta) => { if (!aberta) setOsAberta(null); }}
        onOrderChanged={recarregar}
      />
    </>
  );
}

// Layout persistente: o menu fica montado entre as telas (UC-SHELL-13).
VehiclesShow.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
