// Associacoes/Painel — painel da rede (ADR 0451 onda 5 · US-ASSOC-004). Carimbado do PT-04
// Dashboard por criar-tela.mjs (UI-0013): a estrutura vem do arquétipo, o módulo põe o conteúdo.
// Só números e nomes de associação — nenhum dado pessoal de associada (ADR 0451 D5). Exceção da
// ADR 0464 D4: a diretoria da rede vê o nome de quem ACEITOU `visivel_rede`, com celular mascarado.
// Cada associação é uma empresa: os números de associadas e planos vêm do AgregadoDaRede.
import { Deferred } from '@inertiajs/react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import KpiGrid from '@/Components/shared/KpiGrid';
import KpiCard from '@/Components/shared/KpiCard';
import { Badge } from '@/Components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Skeleton } from '@/Components/ui/skeleton';
import { Grid, Inline } from '@/Components/layout';

interface Kpis {
  associacoes: number;
  porSituacao: { em_adesao: number; ativa: number; desligada: number };
  cidades: number;
  associadasAtivas: number;
  planosAtivos: number;
  vinculadas: number;
  pendencias: number;
  atrasadas: number;
}

interface LinhaAssociacao { id: number; nome: string; cidade: string; vinculada: boolean; ativas: number; planosAtivos: number | null }

interface AssociadaVisivel { associacao_id: number; associacao: string; nome: string; celular: string; cidade: string }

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
  alcance: 'rede' | 'associacao';
  prontidao?: Prontidao[];
  documentosProntidao: Record<string, string>;
  prazoAtaDias: number;
  kpis?: Kpis;
  associadasPorAssociacao?: LinhaAssociacao[];
  pendencias?: Pendencia[];
  associadasVisiveis?: AssociadaVisivel[];
}

const ROTULO_PENDENCIA: Record<Pendencia['tipo'], string> = {
  sem_estatuto: 'Sem estatuto',
  sem_ata_diretoria: 'Sem ata da diretoria',
  certidao_vencida: 'Certidão vencida',
  diretoria_mudou: 'Diretoria mudou, falta a ata nova',
};

function SeloPendencia({ p, prazo }: { p: Pendencia; prazo: number }) {
  if (p.situacao === 'atrasada') {
    return <Badge variant="danger">Atrasada há {(p.dias ?? 0) - prazo} dia(s)</Badge>;
  }
  if (p.situacao === 'no_prazo') {
    return <Badge variant="warning">No prazo · {Math.max(prazo - (p.dias ?? 0), 0)} dia(s) restantes</Badge>;
  }
  return <Badge variant="neutral">Pendente</Badge>;
}

const dataBR = (iso: string) => new Date(`${iso}T12:00:00`).toLocaleDateString('pt-BR');

/** O que a associação já pode pedir e o que falta (Lei 13.019/2014, arts. 33 e 34). */
function CartaoProntidao({ p, docs }: { p: Prontidao; docs: Record<string, string> }) {
  const podem = p.oportunidades.filter((o) => o.pode).length;
  return (
    <Card>
      <CardHeader>
        <Inline justify="between" gap={3}>
          <CardTitle>{p.associacao}</CardTitle>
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
                  <Badge variant="warning">Faltam {o.falta.length}</Badge>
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

export default function PainelDaRede({ alcance, prazoAtaDias, kpis, associadasPorAssociacao, pendencias, prontidao, documentosProntidao, associadasVisiveis }: Props) {
  const subtitulo = alcance === 'rede'
    ? 'Números da rede inteira e pendências de documentação'
    : 'Números da sua associação e pendências de documentação';

  return (
    <AppShellV2>
      {/* `data-contract` = âncora do contrato de tela (governance/design/contracts/). NÃO remova o
          atributo sem tirar a seção do .contract.json — o gate contrato-de-tela cobra os dois. */}
      <div data-contract="cabecalho">
        <PageHeader title="Painel da rede" subtitle={subtitulo} />
      </div>
      <div data-contract="kpis">
        <Deferred data="kpis" fallback={<Skeleton className="h-28 w-full rounded-lg" />}>
          <KpiGrid cols={4}>
            <KpiCard
              label="Associações"
              value={kpis?.associacoes ?? 0}
              icon="building"
              description={`${kpis?.porSituacao.ativa ?? 0} ativas · ${kpis?.porSituacao.em_adesao ?? 0} em adesão · ${kpis?.porSituacao.desligada ?? 0} desligadas`}
            />
            <KpiCard label="Cidades" value={kpis?.cidades ?? 0} icon="map-pin" />
            <KpiCard
              label="Associadas ativas"
              value={kpis?.associadasAtivas ?? 0}
              icon="users"
              tone="success"
              description={`${kpis?.planosAtivos ?? 0} plano(s) de cuidado ativo(s) · ${kpis?.vinculadas ?? 0} com empresa própria`}
            />
            <KpiCard
              label="Pendências de documentação"
              value={kpis?.pendencias ?? 0}
              icon="file-warning"
              tone={(kpis?.atrasadas ?? 0) > 0 ? 'danger' : (kpis?.pendencias ?? 0) > 0 ? 'warning' : 'default'}
              description={`${kpis?.atrasadas ?? 0} atrasada(s)`}
            />
          </KpiGrid>
        </Deferred>
      </div>

      <Grid fit="lg" gap={6} className="mt-6">
        <Card>
          <CardHeader><CardTitle>Associadas ativas por associação</CardTitle></CardHeader>
          <CardContent>
            <Deferred data="associadasPorAssociacao" fallback={<Skeleton className="h-40 w-full" />}>
              {(associadasPorAssociacao ?? []).length === 0 ? (
                <p className="text-sm text-muted-foreground">Nenhuma associação ativa no seu alcance.</p>
              ) : (
                <table className="w-full text-sm">
                  <thead>
                    <tr className="text-left text-muted-foreground">
                      <th className="py-2 font-medium">Associação</th>
                      <th className="py-2 font-medium">Cidade</th>
                      <th className="py-2 text-right font-medium">Ativas</th>
                      <th className="py-2 text-right font-medium">Planos ativos</th>
                    </tr>
                  </thead>
                  <tbody>
                    {(associadasPorAssociacao ?? []).map((a) => (
                      <tr key={a.id} className="border-t border-border">
                        <td className="py-2">
                          <Inline gap={2}>
                            <span>{a.nome}</span>
                            {!a.vinculada && <Badge variant="neutral">Sem empresa própria</Badge>}
                          </Inline>
                        </td>
                        <td className="py-2 text-muted-foreground">{a.cidade}</td>
                        <td className="py-2 text-right tabular-nums">{a.ativas}</td>
                        <td className="py-2 text-right tabular-nums">{a.planosAtivos ?? '—'}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              )}
            </Deferred>
          </CardContent>
        </Card>

        <Card>
          <CardHeader><CardTitle>Pendências de documentação</CardTitle></CardHeader>
          <CardContent>
            <Deferred data="pendencias" fallback={<Skeleton className="h-40 w-full" />}>
              {(pendencias ?? []).length === 0 ? (
                <p className="text-sm text-muted-foreground">Nenhuma pendência de documentação.</p>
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
            </Deferred>
          </CardContent>
        </Card>
      </Grid>

      {alcance === 'rede' && (
        <Card className="mt-6">
          <CardHeader><CardTitle>Associadas que aceitaram aparecer para a rede</CardTitle></CardHeader>
          <CardContent>
            <p className="mb-3 text-sm text-muted-foreground">
              Só quem deu o aceite &quot;Aparecer para a diretoria da rede&quot;. As outras ficam só com a associação delas.
            </p>
            <Deferred data="associadasVisiveis" fallback={<Skeleton className="h-24 w-full" />}>
              {(associadasVisiveis ?? []).length === 0 ? (
                <p className="text-sm text-muted-foreground">Nenhuma associada deu esse aceite ainda.</p>
              ) : (
                <table className="w-full text-sm">
                  <thead>
                    <tr className="text-left text-muted-foreground">
                      <th className="py-2 font-medium">Nome</th>
                      <th className="py-2 font-medium">Associação</th>
                      <th className="py-2 font-medium">Cidade</th>
                      <th className="py-2 font-medium">Celular</th>
                    </tr>
                  </thead>
                  <tbody>
                    {(associadasVisiveis ?? []).map((a, i) => (
                      <tr key={`${a.associacao_id}-${i}`} className="border-t border-border">
                        <td className="py-2">{a.nome}</td>
                        <td className="py-2 text-muted-foreground">{a.associacao}</td>
                        <td className="py-2 text-muted-foreground">{a.cidade}</td>
                        <td className="py-2 tabular-nums text-muted-foreground">{a.celular}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              )}
            </Deferred>
          </CardContent>
        </Card>
      )}

      <section data-contract="prontidao" className="mt-8">
        <h2 className="text-lg font-semibold">Prontidão para as oportunidades</h2>
        <p className="mb-4 text-sm text-muted-foreground">
          O que cada associação já pode pedir e o que falta. Os documentos entram pela ficha da associação.
        </p>
        <Deferred data="prontidao" fallback={<Skeleton className="h-40 w-full" />}>
          {(prontidao ?? []).length === 0 ? (
            <p className="text-sm text-muted-foreground">Nenhuma associação ativa no seu alcance.</p>
          ) : (
            <Grid fit="lg" gap={6}>
              {(prontidao ?? []).map((p) => <CartaoProntidao key={p.associacao_id} p={p} docs={documentosProntidao} />)}
            </Grid>
          )}
        </Deferred>
      </section>
    </AppShellV2>
  );
}
