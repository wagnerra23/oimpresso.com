// @memcofre
//   tela: /juridico/escritorio/equipe
//   module: Juridico
//   stories: US-JURIDICO-020 (UC-ESCEQP-00..02)
//   permissao: pacote juridico_escritorio + juridico.access + user.view
//
// Equipe e acessos do escritório (PT-01 Lista · AdvPerícia, ADR 0468 · protótipo advpericia/Equipe.dc.html). Usa os
// usuários e papéis da própria empresa (Spatie, papéis `Nome#biz`), sem tabela nova. Convidar, editar e mudar o papel
// acontecem na tela de usuários e na de papéis.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred } from '@inertiajs/react';
import type { ReactNode } from 'react';
import type { ColumnDef } from '@tanstack/react-table';
import DataTable from '@/Components/shared/DataTable';
import PageHeaderTabs from '@/Components/shared/PageHeaderTabs';
import { PageHeader } from '@/Components/PageHeader';
import { Inline, Stack } from '@/Components/layout';
import { Alert, AlertDescription } from '@/Components/ui/alert';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { fmtDataHoraBr } from '@/Lib/datetime-br';
import { ABAS_DA_GESTAO } from './_components/gestao';

interface Pessoa {
  id: number;
  nome: string;
  email: string;
  papel: string | null;
  juridico: boolean;
  casos: number;
  oab: string | null;
  ativo: boolean;
  ultimo_acesso: string | null;
  voce: boolean;
}

interface Props {
  pessoas?: Pessoa[];
  limite: { usuarios: number; limite: number | null; pacote: string | null };
  pode: { convidar: boolean; editar: boolean; papeis: boolean };
  urls: { convidar: string; usuarios: string; papeis: string };
}

export default function JuridicoEscritorioEquipe({ pessoas, limite, pode, urls }: Props) {
  const cheio = limite.limite !== null && limite.usuarios >= limite.limite;
  const colunas: ColumnDef<Pessoa, unknown>[] = [
    {
      id: 'nome',
      accessorFn: (p) => p.nome,
      header: 'Pessoa',
      cell: ({ row: { original: p } }) => (
        <>
          <span className="block font-medium">
            {p.nome}
            {p.voce ? ' (você)' : ''}
          </span>
          <span className="block text-xs text-muted-foreground">{p.email}</span>
        </>
      ),
    },
    {
      id: 'papel',
      accessorFn: (p) => p.papel ?? '',
      header: 'Papel',
      cell: ({ row: { original: p } }) => (
        <>
          <span className="block">{p.papel ?? '—'}</span>
          {p.oab && <span className="block text-xs text-muted-foreground">{p.oab}</span>}
        </>
      ),
    },
    {
      id: 'casos',
      accessorFn: (p) => p.casos,
      header: 'Casos que acessa',
      cell: ({ row: { original: p } }) =>
        p.juridico ? `Todos os casos (${p.casos})` : <span className="text-muted-foreground">Sem acesso ao Jurídico</span>,
    },
    {
      id: 'ativo',
      accessorFn: (p) => (p.ativo ? 1 : 0),
      header: 'Situação',
      cell: ({ row: { original: p } }) => <Badge variant={p.ativo ? 'success' : 'neutral'}>{p.ativo ? 'Ativa' : 'Inativa'}</Badge>,
    },
    {
      id: 'ultimo_acesso',
      accessorFn: (p) => p.ultimo_acesso ?? '',
      header: 'Último acesso ao Jurídico',
      cell: ({ row: { original: p } }) => fmtDataHoraBr(p.ultimo_acesso),
    },
    ...(pode.editar
      ? [
          {
            id: 'editar',
            header: '',
            cell: ({ row: { original: p } }: { row: { original: Pessoa } }) => (
              <a className="text-sm text-primary underline-offset-4 hover:underline" href={`${urls.usuarios}?editar=${p.id}`}>
                Editar
              </a>
            ),
          } as ColumnDef<Pessoa, unknown>,
        ]
      : []),
  ];

  return (
    <div data-screen-label="Equipe e acessos">
      <div data-contract="cabecalho">
        <PageHeader
          title="Equipe e acessos"
          subtitle={limite.limite !== null ? `${limite.usuarios} de ${limite.limite} usuários` : `${limite.usuarios} usuários`}
          actions={
            <Inline gap={2}>
              <PageHeaderTabs ghosts={ABAS_DA_GESTAO} activeGhostKey="equipe" maxVisible={3} />
              {pode.convidar && !cheio && (
                <Button asChild>
                  <a href={urls.convidar}>+ Convidar pessoa</a>
                </Button>
              )}
            </Inline>
          }
        />
      </div>
      <Stack gap={4} className="p-4">
        {cheio && (
          <Alert>
            <AlertDescription>
              O plano {limite.pacote ?? 'atual'} tem {limite.limite} usuários. Para convidar mais alguém, mude de plano em Plano e cobrança.
            </AlertDescription>
          </Alert>
        )}
        <div data-contract="lista">
          <Deferred data="pessoas" fallback={<p className="text-sm text-muted-foreground">Carregando a equipe…</p>}>
            <DataTable<Pessoa> columns={colunas} data={pessoas ?? []} caption="Pessoas do escritório" rowKey={(p) => p.id} emptyMessage="Nenhuma pessoa cadastrada." />
          </Deferred>
        </div>
        <Card data-contract="papeis">
          <CardHeader>
            <CardTitle>O que cada acesso pode</CardTitle>
          </CardHeader>
          <CardContent>
            <Stack gap={2} className="text-sm">
              <span>
                <b>Com o Jurídico</b> (permissão “Juridico: advogado”): vê os casos do escritório, vê dado de saúde e gera dossiê. Abrir caso exige o
                registro na OAB.
              </span>
              <span>
                <b>Sem o Jurídico</b>: não abre caso, prova nem dossiê.
              </span>
              {pode.papeis && (
                <a className="text-primary underline-offset-4 hover:underline" href={urls.papeis}>
                  Ajustar papéis e permissões
                </a>
              )}
            </Stack>
          </CardContent>
        </Card>
      </Stack>
    </div>
  );
}

JuridicoEscritorioEquipe.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
