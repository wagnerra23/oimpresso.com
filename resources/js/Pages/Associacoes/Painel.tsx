// Associacoes/Painel — painel da associação e da plataforma (ADR 0451 onda 5 · US-ASSOC-004 ·
// ADR 0469 · US-ASSOC-026). Carimbado do PT-04 Dashboard por criar-tela.mjs (UI-0013): a estrutura
// vem do arquétipo, o módulo põe o conteúdo.
// Só números e nomes de associação — nenhum dado pessoal de associada, nenhum dado clínico. Não
// existe mais "rede" nem nome com aceite: o alcance `plataforma` (só superadmin) vê número, plano e
// módulos ligados por associação, pelo AgregadoDaPlataforma; o detalhe só entrando na empresa dela.
import { Link } from '@inertiajs/react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { dadosDaTela } from '@/Lib/dados-da-tela';
import type { ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import KpiGrid from '@/Components/shared/KpiGrid';
import KpiCard from '@/Components/shared/KpiCard';
import { Badge } from '@/Components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Skeleton } from '@/Components/ui/skeleton';
import { Grid, Inline } from '@/Components/layout';
import DeferredComErro from '@/Components/shared/DeferredComErro';
import PainelDaAssociacao, { type FichaPainel } from '../../../../Modules/Associacoes/Resources/js/Pages/Associacoes/_components/PainelDaAssociacao';

/** "1 plano de cuidado ativo" / "3 planos de cuidado ativos" — sem o "(s)". */
const planosDeCuidado = (n: number): string =>
  n === 1 ? '1 plano de cuidado ativo' : `${n} planos de cuidado ativos`;

interface Kpis {
  associacoes: number;
  porSituacao: { em_adesao: number; ativa: number; desligada: number };
  cidades: number;
  associadasAtivas: number;
  planosAtivos: number;
  vinculadas: number;
  premium: number;
  pendencias: number;
  atrasadas: number;
}

interface LinhaAssociacao {
  id: number;
  nome: string;
  cidade: string;
  plano: string | null;
  vinculada: boolean;
  ativas: number;
  planosAtivos: number | null;
  modulos: string[];
  pendencias: number;
}

/** "1 dia" / "3 dias" — sem o "(s)" (microcopy). Só formata; a conta dos dias fica onde estava. */
const dias = (n: number): string => (n === 1 ? '1 dia' : `${n} dias`);

/** Carregando: o leitor de tela ouve o que está chegando, não um bloco cinza mudo. */
const Carregando = ({ rotulo, className = 'h-40 w-full' }: { rotulo: string; className?: string }) => (
  <Skeleton className={className} role="status" aria-busy="true" aria-label={`Carregando ${rotulo}`} />
);

const ROTULO_PLANO: Record<string, string> = { associacao: 'Associação', premium: 'Premium' };

interface Pendencia {
  associacao_id: number;
  associacao: string;
  tipo: 'sem_estatuto' | 'sem_ata_diretoria' | 'certidao_vencida' | 'diretoria_mudou';
  situacao: 'pendente' | 'no_prazo' | 'atrasada';
  dias: number | null;
}

interface OportunidadeProntidao { chave: string; titulo: string; pode: boolean; falta: string[]; a_partir_de: string | null }

interface Prontidao { associacao_id: number; associacao: string; tem: string[]; oportunidades: OportunidadeProntidao[] }

interface Props {
  alcance: 'plataforma' | 'associacao';
  ficha?: FichaPainel | null;
  pode_editar?: boolean;
  prontidao?: Prontidao[];
  documentosProntidao: Record<string, string>;
  prazoAtaDias: number;
  kpis?: Kpis;
  associadasPorAssociacao?: LinhaAssociacao[];
  pendencias?: Pendencia[];
}

const ROTULO_PENDENCIA: Record<Pendencia['tipo'], string> = {
  sem_estatuto: 'Sem estatuto',
  sem_ata_diretoria: 'Sem ata da diretoria',
  certidao_vencida: 'Certidão vencida',
  diretoria_mudou: 'Diretoria mudou, falta a ata nova',
};

function SeloPendencia({ p, prazo }: { p: Pendencia; prazo: number }) {
  if (p.situacao === 'atrasada') {
    return <Badge variant="danger">Atrasada há {dias((p.dias ?? 0) - prazo)}</Badge>;
  }
  if (p.situacao === 'no_prazo') {
    return <Badge variant="warning">No prazo · faltam {dias(Math.max(prazo - (p.dias ?? 0), 0))}</Badge>;
  }
  return <Badge variant="neutral">Pendente</Badge>;
}

const dataBR = (iso: string) => new Date(`${iso}T12:00:00`).toLocaleDateString('pt-BR');

/** O que a associação já pode pedir e o que falta (Lei 13.019/2014, arts. 33 e 34). */
function CartaoProntidao({ p, docs }: { p: Prontidao; docs: Record<string, string> }) {
  const podem = p.oportunidades.filter((o) => o.pode).length;
  return (
    <Card role="region" aria-labelledby={`pront-${p.associacao_id}`}>
      <CardHeader>
        <Inline justify="between" gap={3}>
          <CardTitle id={`pront-${p.associacao_id}`}>{p.associacao}</CardTitle>
          <Badge variant={podem > 0 ? 'success' : 'neutral'}>{podem} de {p.oportunidades.length} prontas</Badge>
        </Inline>
      </CardHeader>
      <CardContent>
        <ul className="divide-y divide-border">
          {p.oportunidades.map((o) => (
            <li key={o.chave} className="py-2 text-sm">
              <Inline justify="between" gap={3}>
                <span className="font-medium">{o.titulo}</span>
                {o.pode ? (
                  <Badge variant="success">Pode pedir</Badge>
                ) : o.falta.length === 0 && o.a_partir_de ? (
                  <Badge variant="info">A partir de {dataBR(o.a_partir_de)}</Badge>
                ) : (
                  <Badge variant="warning">{o.falta.length === 1 ? 'Falta 1' : `Faltam ${o.falta.length}`}</Badge>
                )}
              </Inline>
              {!o.pode && o.falta.length > 0 && (
                <p className="mt-1 text-xs text-muted-foreground">
                  Falta: {o.falta.map((f) => docs[f] ?? f).join(' · ')}
                  {o.a_partir_de ? ` · tempo de CNPJ a partir de ${dataBR(o.a_partir_de)}` : ''}
                </p>
              )}
            </li>
          ))}
        </ul>
      </CardContent>
    </Card>
  );
}

export default function PainelDasAssociacoes({ alcance, prazoAtaDias, kpis, associadasPorAssociacao, pendencias, prontidao, documentosProntidao, ficha, pode_editar }: Props) {
  const plataforma = alcance === 'plataforma';
  // ADR 0470: cada associação é uma empresa — o painel dela é o do canvas AssocFicha.
  if (!plataforma) {
    return (
      <PainelDaAssociacao ficha={ficha} podeEditar={Boolean(pode_editar)} prontidao={prontidao} documentosProntidao={documentosProntidao} />
    );
  }
  const titulo = plataforma ? 'Painel da plataforma' : 'Painel da associação';
  const subtitulo = plataforma
    ? 'Números de cada associação, sem nome de pessoa nem dado de saúde. O detalhe se vê entrando na empresa dela.'
    : 'Números da sua associação e pendências de documentação';

  return (
    <>
      {/* `data-contract` = âncora do contrato de tela (governance/design/contracts/). NÃO remova o
          atributo sem tirar a seção do .contract.json — o gate contrato-de-tela cobra os dois. */}
      <div data-contract="cabecalho">
        <PageHeader title={titulo} subtitle={subtitulo} />
      </div>
      <div data-contract="kpis">
        <DeferredComErro data="kpis" titulo="Não foi possível carregar os números." fallback={<Carregando rotulo="os números" className="h-28 w-full rounded-lg" />}>
          <KpiGrid cols={4}>
            <KpiCard
              label="Associações"
              value={kpis?.associacoes ?? 0}
              icon="building"
              description={`${kpis?.porSituacao.ativa ?? 0} ativas · ${kpis?.porSituacao.em_adesao ?? 0} em adesão · ${kpis?.porSituacao.desligada ?? 0} desligadas`}
            />
            <KpiCard label="Cidades" value={kpis?.cidades ?? 0} icon="map-pin" />
            <KpiCard
              label="Associados ativos"
              value={kpis?.associadasAtivas ?? 0}
              icon="users"
              tone="success"
              description={plataforma
                ? `${planosDeCuidado(kpis?.planosAtivos ?? 0)} · ${kpis?.vinculadas ?? 0} com empresa própria · ${kpis?.premium ?? 0} Premium`
                : planosDeCuidado(kpis?.planosAtivos ?? 0)}
            />
            <KpiCard
              label="Pendências de documentação"
              value={kpis?.pendencias ?? 0}
              icon="file-warning"
              tone={(kpis?.atrasadas ?? 0) > 0 ? 'danger' : (kpis?.pendencias ?? 0) > 0 ? 'warning' : 'default'}
              description={(kpis?.atrasadas ?? 0) === 1 ? '1 atrasada' : `${kpis?.atrasadas ?? 0} atrasadas`}
            />
          </KpiGrid>
        </DeferredComErro>
      </div>

      <Grid fit="lg" gap={6} className="mt-6">
        <Card role="region" aria-labelledby="painel-ativas">
          <CardHeader><CardTitle id="painel-ativas">Associados ativos por associação</CardTitle></CardHeader>
          <CardContent>
            <DeferredComErro data="associadasPorAssociacao" titulo="Não foi possível carregar os associados por associação." fallback={<Carregando rotulo="os associados por associação" />}>
              {(associadasPorAssociacao ?? []).length === 0 ? (
                <p className="text-sm text-muted-foreground">
                  Nenhuma associação ativa no seu alcance.{' '}
                  <Link href="/associacoes/lista" className="font-medium text-primary underline-offset-4 hover:underline">Abrir a lista de associações</Link>
                </p>
              ) : (
                <div className="overflow-x-auto">
                <table className="w-full text-sm">
                  <caption className="sr-only">Associados ativos, planos de cuidado{plataforma ? ', plano, módulos e pendências' : ''} por associação</caption>
                  <thead>
                    <tr className="text-left text-muted-foreground">
                      <th scope="col" className="py-2 font-medium">Associação</th>
                      <th scope="col" className="py-2 font-medium">Cidade</th>
                      <th scope="col" className="py-2 text-right font-medium">Ativas</th>
                      <th scope="col" className="py-2 pr-4 text-right font-medium">Planos ativos</th>
                      {plataforma && <th scope="col" className="py-2 pl-4 pr-4 font-medium">Plano</th>}
                      {plataforma && <th scope="col" className="py-2 font-medium">Módulos ligados</th>}
                      {plataforma && <th scope="col" className="py-2 text-right font-medium">Pendências</th>}
                    </tr>
                  </thead>
                  <tbody>
                    {(associadasPorAssociacao ?? []).map((a) => (
                      <tr key={a.id} className="border-t border-border">
                        <th scope="row" className="py-2 text-left font-normal">
                          <Inline gap={2}>
                            <span>{a.nome}</span>
                            {!a.vinculada && <Badge variant="neutral">Sem empresa própria</Badge>}
                          </Inline>
                        </th>
                        <td className="py-2 text-muted-foreground">{a.cidade}</td>
                        <td className="py-2 text-right tabular-nums">{a.ativas}</td>
                        <td className="py-2 pr-4 text-right tabular-nums">{a.planosAtivos ?? <span className="text-muted-foreground">—</span>}</td>
                        {plataforma && <td className="py-2 pl-4 pr-4">{a.plano ? ROTULO_PLANO[a.plano] ?? a.plano : <span className="text-muted-foreground">—</span>}</td>}
                        {plataforma && <td className="py-2 text-muted-foreground">{a.modulos.length > 0 ? a.modulos.join(' · ') : '—'}</td>}
                        {plataforma && <td className="py-2 text-right tabular-nums">{a.pendencias}</td>}
                      </tr>
                    ))}
                  </tbody>
                </table>
                </div>
              )}
            </DeferredComErro>
          </CardContent>
        </Card>

        <Card role="region" aria-labelledby="painel-pendencias">
          <CardHeader><CardTitle id="painel-pendencias">Pendências de documentação</CardTitle></CardHeader>
          <CardContent>
            <DeferredComErro data="pendencias" titulo="Não foi possível carregar as pendências." fallback={<Carregando rotulo="as pendências" />}>
              {(pendencias ?? []).length === 0 ? (
                <p className="text-sm text-muted-foreground">Nenhuma pendência de documentação. Estatuto, ata e certidões estão em dia.</p>
              ) : (
                <ul className="divide-y divide-border">
                  {(pendencias ?? []).map((p) => (
                    <Inline asChild key={`${p.associacao_id}-${p.tipo}`} gap={3} justify="between" className="py-2 text-sm">
                      <li>
                        <span>
                          <span className="font-medium">{p.associacao}</span>
                          <span className="text-muted-foreground"> · {ROTULO_PENDENCIA[p.tipo]}</span>
                        </span>
                        <SeloPendencia p={p} prazo={prazoAtaDias} />
                      </li>
                    </Inline>
                  ))}
                </ul>
              )}
            </DeferredComErro>
          </CardContent>
        </Card>
      </Grid>

      <section data-contract="prontidao" className="mt-8" aria-labelledby="painel-prontidao">
        <h2 id="painel-prontidao" className="text-lg font-semibold">Prontidão para as oportunidades</h2>
        <p className="mb-4 text-sm text-muted-foreground">
          O que cada associação já pode pedir e o que falta. Os documentos entram pela ficha da associação.
        </p>
        <DeferredComErro data="prontidao" titulo="Não foi possível carregar a prontidão." fallback={<Carregando rotulo="a prontidão" />}>
          {(prontidao ?? []).length === 0 ? (
            <p className="text-sm text-muted-foreground">
              Nenhuma associação ativa no seu alcance.{' '}
              <Link href="/associacoes/lista" className="font-medium text-primary underline-offset-4 hover:underline">Abrir a lista de associações</Link>
            </p>
          ) : (
            <Grid fit="lg" gap={6}>
              {(prontidao ?? []).map((p) => <CartaoProntidao key={p.associacao_id} p={p} docs={documentosProntidao} />)}
            </Grid>
          )}
        </DeferredComErro>
      </section>
    </>
  );
}

// Layout persistente: o menu fica montado entre as telas (UC-SHELL-13).
PainelDasAssociacoes.layout = (page: ReactNode) => {
  const daPlataforma = dadosDaTela<Props>(page).alcance === 'plataforma';
  return (
    <AppShellV2 breadcrumbItems={daPlataforma ? undefined : [{ label: 'Associação', href: '/associacoes' }, { label: 'Painel' }]}>
      {page}
    </AppShellV2>
  );
};
