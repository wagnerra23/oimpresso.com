// @memcofre
//   tela: /terapia-ocupacional
//   module: TerapiaOcupacional
//   stories: US-TO-001 (UC-TO-00..01)
//   permissao: terapiaocupacional.access + ser terapeuta ocupacional ativo na equipe do plano (LinhaCuidado)
//
// Pacientes da terapeuta ocupacional (PT-01 · ADR 0461 D4). O servidor entrega só os planos de cuidado em
// que o usuário é TO da equipe: o prontuário de TO é sigiloso do conselho; nem a carteira do LinhaCuidado
// nem outra profissão (o fisioterapeuta inclusive) o veem. Layout só por primitivos (ADR 0253).
import AppShellV2 from '@/Layouts/AppShellV2';
import { router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import type { ColumnDef } from '@tanstack/react-table';
import DataTable from '@/Components/shared/DataTable';
import { PageHeader } from '@/Components/PageHeader';
import { Inline, Stack } from '@/Components/layout';
import { Input } from '@/Components/ui/input';
import { Badge } from '@/Components/ui/badge';
import { dataBR, pct, type PacienteTo } from './_components/tipos';

interface Props {
  pacientes: PacienteTo[];
}

const COLUNAS: ColumnDef<PacienteTo, unknown>[] = [
  {
    id: 'paciente',
    accessorFn: (p) => p.paciente,
    header: 'Paciente',
    cell: ({ row: { original: p } }) => (
      <>
        <span className="block font-medium">{p.paciente}</span>
        <span className="block text-xs text-muted-foreground">{p.linha}</span>
      </>
    ),
  },
  {
    id: 'situacao',
    accessorFn: (p) => p.situacao,
    header: 'Plano',
    cell: ({ row: { original: p } }) => <Badge variant={p.situacao === 'ativo' ? 'success' : 'neutral'}>{p.situacao === 'ativo' ? 'Ativo' : p.situacao}</Badge>,
  },
  { id: 'registros', accessorFn: (p) => p.registros, header: 'Registros', meta: { align: 'right' } },
  { id: 'ultimo', accessorFn: (p) => p.ultimo_registro ?? '', header: 'Último registro', cell: ({ row: { original: p } }) => <span className="font-mono tabular-nums">{dataBR(p.ultimo_registro)}</span> },
  { id: 'aplicacoes', accessorFn: (p) => p.aplicacoes, header: 'Aplicações', meta: { align: 'right' } },
  {
    id: 'whodas',
    accessorFn: (p) => p.whodas_percentual ?? -1,
    header: 'WHODAS (último)',
    meta: { align: 'right' },
    cell: ({ row: { original: p } }) => (
      <span className="font-mono tabular-nums" title={p.whodas_em ? `em ${dataBR(p.whodas_em)}` : undefined}>{pct(p.whodas_percentual)}</span>
    ),
  },
];

export default function TerapiaOcupacionalIndex({ pacientes }: Props) {
  const [q, setQ] = useState('');
  const termo = q.trim().toLocaleLowerCase('pt-BR');
  const lista = termo === '' ? pacientes : pacientes.filter((p) => p.paciente.toLocaleLowerCase('pt-BR').includes(termo));

  return (
    <div data-screen-label="Terapia ocupacional">
      <div data-contract="cabecalho">
        <PageHeader title="Terapia ocupacional" subtitle="Pacientes da linha de cuidado em que você é a terapeuta ocupacional da equipe" />
      </div>
      <Stack gap={4} className="p-4">
        <div data-contract="filtros">
          <Inline gap={2} className="max-w-md">
            <Input type="search" aria-label="Buscar paciente" placeholder="Nome do paciente" value={q} onChange={(e) => setQ(e.target.value)} />
          </Inline>
        </div>
        <div data-contract="lista">
          <DataTable<PacienteTo>
            columns={COLUNAS}
            data={lista}
            caption="Pacientes da terapia ocupacional"
            rowKey={(p) => p.plano_id}
            onRowClick={(p) => router.visit(`/terapia-ocupacional/planos/${p.plano_id}`)}
            emptyMessage={termo ? `Nenhum paciente com "${q}".` : 'Nenhum paciente ainda. Peça ao coordenador do caso para incluir você como terapeuta ocupacional na equipe do plano de cuidado.'}
          />
        </div>
      </Stack>
    </div>
  );
}

TerapiaOcupacionalIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;