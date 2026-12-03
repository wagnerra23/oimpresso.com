// @memcofre
//   tela: /juridico/escritorio/plano
//   module: Juridico
//   stories: US-JURIDICO-020 (UC-ESCPLA-00..02)
//   permissao: pacote juridico_escritorio + juridico.access + superadmin.access_package_subscriptions
//
// Plano e cobrança do escritório (PT-03 Detalhe · AdvPerícia, ADR 0468 · protótipo advpericia/Plano.dc.html). A tela
// MOSTRA e ENCAMINHA: os planos são pacotes do Superadmin com o AdvPerícia; trocar e pagar acontecem na tela de
// assinatura, a mesma dos outros módulos pagos. Nenhum valor ligado a caso; nenhum preço calculado aqui.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred } from '@inertiajs/react';
import type { ReactNode } from 'react';
import type { ColumnDef } from '@tanstack/react-table';
import DataTable from '@/Components/shared/DataTable';
import EmptyState from '@/Components/shared/EmptyState';
import KpiCard from '@/Components/shared/KpiCard';
import KpiGrid from '@/Components/shared/KpiGrid';
import PageHeaderTabs from '@/Components/shared/PageHeaderTabs';
import { PageHeader } from '@/Components/PageHeader';
import { Grid, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { fmtDataBr } from '@/Lib/datetime-br';

/** Abas da gestão do escritório (protótipo: Plano e cobrança · Equipe e acessos · Auditoria). */
export const ABAS_DA_GESTAO = [
  { key: 'plano', label: 'Plano e cobrança', href: '/juridico/escritorio/plano' },
  { key: 'equipe', label: 'Equipe e acessos', href: '/juridico/escritorio/equipe' },
  { key: 'auditoria', label: 'Auditoria', href: '/juridico/escritorio/auditoria' },
];

interface Pacote {
  id: number;
  nome: string;
  descricao: string;
  preco: string | null;
  intervalo: string;
  intervalo_count: number;
  usuarios: number;
  trial_dias: number;
  atual: boolean;
  pagar: string;
}

interface LinhaDoHistorico {
  id: number;
  pacote: string;
  inicio: string | null;
  fim: string | null;
  trial_fim: string | null;
  preco: string | null;
  situacao: string;
}

interface Plano {
  ativa: { pacote: string; inicio: string | null; fim: string | null; trial_fim: string | null; preco: string | null; situacao: string; tem_juridico: boolean } | null;
  uso: { usuarios: number; usuarios_limite: number | null; casos: number };
  pacotes: Pacote[];
  historico: LinhaDoHistorico[];
}

interface Props {
  plano?: Plano;
  urls: { assinatura: string };
}

const INTERVALO: Record<string, string> = { days: 'dia', months: 'mês', years: 'ano' };

function porPeriodo(p: Pacote): string {
  const unidade = INTERVALO[p.intervalo] ?? p.intervalo;
  return p.intervalo_count > 1 ? `a cada ${p.intervalo_count} ${unidade === 'mês' ? 'meses' : `${unidade}s`}` : `/${unidade}`;
}

const COLUNAS: ColumnDef<LinhaDoHistorico, unknown>[] = [
  { id: 'pacote', accessorFn: (l) => l.pacote, header: 'Plano' },
  {
    id: 'periodo',
    accessorFn: (l) => l.inicio ?? '',
    header: 'Período',
    cell: ({ row: { original: l } }) => `${fmtDataBr(l.inicio)} a ${fmtDataBr(l.fim)}`,
  },
  { id: 'preco', accessorFn: (l) => l.preco ?? '', header: 'Valor', cell: ({ row: { original: l } }) => l.preco ?? '—' },
  {
    id: 'situacao',
    accessorFn: (l) => l.situacao,
    header: 'Situação',
    cell: ({ row: { original: l } }) => (
      <Badge variant="secondary">
        {l.situacao}
        {l.trial_fim ? ' · teste' : ''}
      </Badge>
    ),
  },
];

function Conteudo({ plano, urls }: { plano: Plano; urls: Props['urls'] }) {
  const { ativa, uso } = plano;

  return (
    <Stack gap={4}>
      <Card data-contract="plano-atual">
        <CardHeader>
          <CardTitle>Plano atual</CardTitle>
          <CardDescription>
            {ativa
              ? `${ativa.pacote} · ${ativa.preco ?? '—'} · ${ativa.situacao}`
              : 'Nenhuma assinatura ativa. O escritório fica só com leitura até assinar; nada é apagado.'}
          </CardDescription>
        </CardHeader>
        <CardContent>
          <Stack gap={3}>
            <p className="text-sm text-muted-foreground">
              Mensalidade fixa, sem ligação com o resultado dos casos.
              {ativa?.trial_fim ? ` Período de teste até ${fmtDataBr(ativa.trial_fim)}.` : ''}
              {ativa?.fim ? ` Vigente até ${fmtDataBr(ativa.fim)}.` : ''}
            </p>
            <KpiGrid cols={2}>
              <KpiCard label="Casos do escritório" value={uso.casos} description="Sem limite por caso" />
              <KpiCard
                label="Usuários"
                value={uso.usuarios_limite ? `${uso.usuarios} de ${uso.usuarios_limite}` : uso.usuarios}
                description={uso.usuarios_limite ? 'Limite do plano' : 'Sem limite no plano'}
                tone={uso.usuarios_limite !== null && uso.usuarios >= uso.usuarios_limite ? 'warning' : 'default'}
              />
            </KpiGrid>
            <div>
              <Button asChild variant="outline">
                <a href={urls.assinatura}>Ver assinatura e faturas</a>
              </Button>
            </div>
          </Stack>
        </CardContent>
      </Card>

      <Card data-contract="planos">
        <CardHeader>
          <CardTitle>Trocar plano</CardTitle>
          <CardDescription>A troca e o pagamento são feitos na tela de assinatura, como nos outros módulos.</CardDescription>
        </CardHeader>
        <CardContent>
          {plano.pacotes.length === 0 ? (
            <p className="text-sm text-muted-foreground">Nenhum plano do AdvPerícia disponível no momento.</p>
          ) : (
            <Grid cols={3} gap={3}>
              {plano.pacotes.map((p) => (
                <Card key={p.id} data-atual={p.atual || undefined}>
                  <CardHeader>
                    <CardTitle>{p.nome}</CardTitle>
                    <CardDescription>
                      {p.preco ?? '—'} {porPeriodo(p)}
                    </CardDescription>
                  </CardHeader>
                  <CardContent>
                    <Stack gap={2}>
                      <span className="text-sm">{p.usuarios > 0 ? `Até ${p.usuarios} usuários` : 'Usuários sem limite'}</span>
                      {p.trial_dias > 0 && <span className="text-sm">{p.trial_dias} dias grátis</span>}
                      {p.descricao && <span className="text-xs text-muted-foreground">{p.descricao}</span>}
                      {p.atual ? (
                        <Badge variant="success">Seu plano</Badge>
                      ) : (
                        <Button asChild size="sm" variant="outline">
                          <a href={p.pagar}>Escolher este plano</a>
                        </Button>
                      )}
                    </Stack>
                  </CardContent>
                </Card>
              ))}
            </Grid>
          )}
        </CardContent>
      </Card>

      <div data-contract="faturas">
        <DataTable<LinhaDoHistorico>
          columns={COLUNAS}
          data={plano.historico}
          caption="Faturas da assinatura"
          rowKey={(l) => l.id}
          emptyMessage="Nenhuma assinatura registrada ainda."
        />
      </div>
    </Stack>
  );
}

export default function JuridicoEscritorioPlano({ plano, urls }: Props) {
  return (
    <div data-screen-label="Plano e cobrança">
      <div data-contract="cabecalho">
        <PageHeader
          title="Plano e cobrança"
          subtitle="Escritório · AdvPerícia"
          actions={<PageHeaderTabs ghosts={ABAS_DA_GESTAO} activeGhostKey="plano" maxVisible={3} />}
        />
      </div>
      <Stack gap={4} className="p-4">
        <Deferred data="plano" fallback={<p className="text-sm text-muted-foreground">Carregando o plano…</p>}>
          {plano ? <Conteudo plano={plano} urls={urls} /> : <EmptyState title="Plano indisponível" />}
        </Deferred>
      </Stack>
    </div>
  );
}

JuridicoEscritorioPlano.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
