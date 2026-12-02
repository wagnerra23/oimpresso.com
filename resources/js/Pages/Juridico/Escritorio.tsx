// @memcofre
//   tela: /juridico/escritorio
//   module: Juridico
//   stories: US-JURIDICO-013, US-JURIDICO-014 (UC-ESCRIT-00..02)
//   permissao: pacote juridico_escritorio + juridico.access · só casos do escritório da empresa da sessão
//
// Caixa de casos do escritório (PT-01 · AdvPerícia, ADR 0468). O servidor entrega só `origem = escritorio`; o caso
// da associação (J1) nunca aparece aqui. Sem vitrine, nota ou indicação (OAB). Layout só por primitivos (ADR 0253).
import AppShellV2 from '@/Layouts/AppShellV2';
import { router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import type { ColumnDef } from '@tanstack/react-table';
import DataTable from '@/Components/shared/DataTable';
import { PageHeader } from '@/Components/PageHeader';
import { Inline, Stack } from '@/Components/layout';
import { Input } from '@/Components/ui/input';
import { Badge } from '@/Components/ui/badge';
import { fmtDataBr } from '@/Lib/datetime-br';

interface CasoDoEscritorio {
  id: number;
  cliente: string;
  beneficio: string;
  situacao: string;
  aberto_em: string | null;
}

interface Props {
  aviso: string;
  casos: CasoDoEscritorio[];
}

const COLUNAS: ColumnDef<CasoDoEscritorio, unknown>[] = [
  {
    id: 'cliente',
    accessorFn: (c) => c.cliente,
    header: 'Cliente e benefício',
    cell: ({ row: { original: c } }) => (
      <>
        <span className="block font-medium">{c.cliente}</span>
        <span className="block text-xs text-muted-foreground">{c.beneficio}</span>
      </>
    ),
  },
  {
    id: 'situacao',
    accessorFn: (c) => c.situacao,
    header: 'Situação',
    cell: ({ row: { original: c } }) => <Badge variant="secondary">{c.situacao}</Badge>,
  },
  {
    id: 'aberto_em',
    accessorFn: (c) => c.aberto_em ?? '',
    header: 'Aberto em',
    cell: ({ row: { original: c } }) => (c.aberto_em ? fmtDataBr(c.aberto_em) : '—'),
  },
];

export default function JuridicoEscritorio({ aviso, casos }: Props) {
  const [q, setQ] = useState('');
  const termo = q.trim().toLocaleLowerCase('pt-BR');
  const lista = termo === '' ? casos : casos.filter((c) => c.cliente.toLocaleLowerCase('pt-BR').includes(termo));

  return (
    <div data-screen-label="Casos do escritório">
      <div data-contract="cabecalho">
        <PageHeader title="Casos" subtitle="Casos do escritório · AdvPerícia" />
      </div>
      <Stack gap={4} className="p-4">
        <p className="text-xs text-muted-foreground">{aviso}</p>
        <div data-contract="filtros">
          <Inline gap={2} className="max-w-md">
            <Input type="search" aria-label="Buscar cliente" placeholder="Nome do cliente" value={q} onChange={(e) => setQ(e.target.value)} />
          </Inline>
        </div>
        <div data-contract="lista">
          <DataTable<CasoDoEscritorio>
            columns={COLUNAS}
            data={lista}
            caption="Casos do escritório"
            rowKey={(c) => c.id}
            onRowClick={(c) => router.visit(`/juridico/escritorio/casos/${c.id}`)}
            emptyMessage={termo ? `Nenhum caso de "${q}".` : 'Nenhum caso ainda. O caso aparece aqui quando o escritório abre o caso do cliente.'}
          />
        </div>
      </Stack>
    </div>
  );
}

JuridicoEscritorio.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
