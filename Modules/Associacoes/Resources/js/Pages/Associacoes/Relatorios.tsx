// @memcofre
//   tela: /associacoes/relatorios
//   module: Associacoes
//   stories: US-ASSOC-036 (UC-ASSOCR-00..04) · US-ASSOC-014 (UC-ASSOCR-05)
//   permissao: associacoes.access
//
// Relatórios da associação (canvas AssocRelatorios). Um lugar só para achar o relatório que cada tela
// já gera: associadas por situação, inadimplência mensal (planilha), atividades (PDF A4), assembleias
// e atas, e a prestação de contas da Captação. A tela só CONTA o que existe — nenhum valor é
// calculado aqui, nenhum nome de associada e nenhum dado de saúde.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Grid, Inline, Stack, Text } from '@/Components/layout';
import KpiCard from '@/Components/shared/KpiCard';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card } from '@/Components/ui/card';
import { Skeleton } from '@/Components/ui/skeleton';
import DeferredComErro from '@/Components/shared/DeferredComErro';
import AssociacaoHeader from './_components/AssociacaoHeader';
import { trilhaAssociacao } from './_components/trilhaAssociacao';
import PesquisasEParcerias, { type Parceria, type PesquisaResultado } from './_components/PesquisasEParcerias';

interface Relatorio { chave: string; titulo: string; descricao: string; periodo: string; formato: string; href: string; acao: string; pronto: boolean; situacao: string }
interface Painel {
  stats: { associadas: number; em_dia: number | null; atrasadas: number | null; assembleias: number; atividades: number };
  relatorios: Relatorio[];
  checklist: { titulo: string; detalhe: string; ok: boolean; href: string }[];
  /** US-ASSOC-014: onde os pedidos travaram, agrupado por órgão e etapa. Só números. */
  negativas?: { orgao: string; etapa: string; casos: number; cidades: number }[];
}

/** Pedidos negados por órgão e etapa (US-ASSOC-014): só contagem, para levar a ofício. */
function Negativas({ itens }: { itens: NonNullable<Painel['negativas']> }) {
  return (
    <Card className="p-4" data-contract="negativas" role="region" aria-labelledby="rel-negativas">
      <Stack gap={3}>
        <Text weight="semibold" id="rel-negativas">Onde os pedidos travaram</Text>
        {itens.length === 0 ? (
          <Text size="sm" tone="muted">Nenhuma negativa registrada. O associado registra pela área dele; aqui aparecem só os números.</Text>
        ) : (
          <Stack gap={0} divider>
            {itens.map((n) => (
              <Inline key={`${n.orgao}-${n.etapa}`} justify="between" gap={3} className="py-2">
                <Stack gap={0}>
                  <Text size="sm" weight="medium">{n.orgao}</Text>
                  <Text size="xs" tone="muted">{n.etapa}{n.cidades > 1 ? ` · ${n.cidades} cidades` : ''}</Text>
                </Stack>
                <Badge variant="neutral">{n.casos} {n.casos === 1 ? 'caso' : 'casos'}</Badge>
              </Inline>
            ))}
          </Stack>
        )}
        <Text size="xs" tone="muted">Sem nome e sem o que foi dito: só órgão, etapa e quantos casos.</Text>
      </Stack>
    </Card>
  );
}
interface Props { ano: number; painel?: Painel; pode_editar?: boolean; pesquisas?: PesquisaResultado[]; parcerias?: Parceria[] }

/** Abre em nova aba o que é arquivo (PDF/planilha); tela é navegação Inertia. */
const ehArquivo = (r: Relatorio) => r.formato === 'Planilha' || (r.formato === 'PDF' && r.href.includes('/relatorio'));

export default function Relatorios({ ano, painel, pode_editar = false, pesquisas, parcerias }: Props) {
  return (
    <div data-screen-label="Associação · Relatórios">
      <div data-contract="cabecalho">
        <AssociacaoHeader active="relatorios" title="Relatórios da associação" subtitle={`Ano de ${ano} · só números, sem nome de associado e sem dado de saúde`} />
      </div>
      <DeferredComErro data="painel" titulo="Não foi possível carregar os relatórios." className="m-4" fallback={<Stack gap={3} className="p-4" aria-busy="true" aria-label="Carregando relatórios"><Skeleton className="h-20 w-full" /><Skeleton className="h-64 w-full" /></Stack>}>
        <Corpo ano={ano} painel={painel as Painel} />
      </DeferredComErro>
      <PesquisasEParcerias pesquisas={pesquisas} parcerias={parcerias} podeEditar={pode_editar} />
    </div>
  );
}

function Corpo({ ano, painel }: { ano: number; painel: Painel }) {
  const prontos = painel.checklist.filter((c) => c.ok).length;
  return (
    <Stack gap={4} className="p-3 sm:p-4">
      <Grid fit="sm" gap={3} data-contract="kpis" role="region" aria-label="Números do ano">
        <KpiCard label="Associados" value={String(painel.stats.associadas)} description="ativos" />
        {painel.stats.em_dia !== null && <KpiCard label="Em dia" value={String(painel.stats.em_dia)} description={painel.stats.atrasadas ? `${painel.stats.atrasadas} em atraso` : undefined} tone="success" />}
        <KpiCard label="Assembleias" value={String(painel.stats.assembleias)} description={`em ${ano}`} />
        <KpiCard label="Atividades" value={String(painel.stats.atividades)} description={`em ${ano}`} />
      </Grid>

      <Grid gap={4} className="lg:grid-cols-[1fr_320px]">
        <Card className="p-0" data-contract="lista">
          <div className="overflow-x-auto">
            <table className="w-full text-sm">
              <caption className="sr-only">Relatórios da associação</caption>
              <thead className="border-b border-border text-left text-xs text-muted-foreground">
                <tr><th scope="col" className="p-3">Relatório</th><th scope="col" className="hidden p-3 sm:table-cell">Período</th><th scope="col" className="hidden p-3 sm:table-cell">Formato</th><th scope="col" className="p-3">Situação</th><th scope="col" className="p-3"><span className="sr-only">Ação</span></th></tr>
              </thead>
              <tbody>
                {painel.relatorios.map((r) => (
                  <tr key={r.chave} className="border-b border-border" data-relatorio={r.chave}>
                    <th scope="row" className="p-3 text-left font-normal">
                      <span className="font-semibold">{r.titulo}</span>
                      <span className="block text-xs text-muted-foreground">{r.descricao}</span>
                      {/* No celular, período e formato descem para baixo do título (as colunas somem). */}
                      <span className="block text-xs text-muted-foreground sm:hidden">{r.periodo} · {r.formato}</span>
                    </th>
                    <td className="hidden p-3 sm:table-cell">{r.periodo}</td>
                    <td className="hidden p-3 sm:table-cell">{r.formato}</td>
                    <td className="p-3"><Badge variant={r.pronto ? 'success' : 'warning'}>{r.situacao}</Badge></td>
                    <td className="p-3 text-right">
                      <Button variant="ghost" size="sm" className="min-h-11 sm:min-h-0" asChild>
                        {ehArquivo(r)
                          ? <a href={r.href} target="_blank" rel="noreferrer" aria-label={`${r.acao}: ${r.titulo} (abre em nova aba)`}>{r.acao}</a>
                          : <Link href={r.href} aria-label={`${r.acao}: ${r.titulo}`}>{r.acao}</Link>}
                      </Button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </Card>
        <Card className="p-4" data-contract="antes-de-gerar" role="region" aria-labelledby="rel-checklist">
          <Stack gap={3}>
            <Inline justify="between" align="center" gap={2} wrap>
              <Text weight="semibold" id="rel-checklist">Antes do relatório do ano</Text>
              <Badge variant={prontos === painel.checklist.length ? 'success' : 'warning'}>{prontos} de {painel.checklist.length} prontos</Badge>
            </Inline>
            {painel.checklist.map((c) => (
              <Inline key={c.titulo} justify="between" align="start" gap={3} wrap>
                <Stack gap={0}>
                  <Link href={c.href} className="text-sm font-medium underline-offset-4 hover:underline">{c.titulo}</Link>
                  <Text size="xs" tone="muted">{c.detalhe}</Text>
                </Stack>
                <Badge variant={c.ok ? 'success' : 'warning'}>{c.ok ? 'Ok' : 'Em aberto'}</Badge>
              </Inline>
            ))}
            <Text size="xs" tone="muted">Para conselho e prefeitura, só números. Lista com nome de associado fica para uso interno da diretoria, e nenhum relatório traz CID, dor ou laudo.</Text>
          </Stack>
        </Card>
      </Grid>
      <Negativas itens={painel.negativas ?? []} />
    </Stack>
  );
}

Relatorios.layout = (page: ReactNode) => <AppShellV2 breadcrumbItems={trilhaAssociacao('Relatórios')}>{page}</AppShellV2>;
