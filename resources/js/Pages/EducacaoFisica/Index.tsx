// @memcofre
//   tela: /educacao-fisica
//   module: EducacaoFisica
//   stories: US-EF-001, US-EF-002, US-EF-003 (UC-EF-00..01)
//   permissao: educacaofisica.access + ser educador físico (ou fisio do pilates) ativo na equipe do plano (LinhaCuidado)
//
// Pacientes do educador físico (PT-01 · ADR 0461). O servidor entrega só os planos de cuidado em que o
// usuário é educador físico ou fisioterapeuta do pilates na equipe. Mostra se a passagem da fisio já
// chegou e a dose em vigor. Layout só por primitivos (ADR 0253).
import AppShellV2 from '@/Layouts/AppShellV2';
import { router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import type { ColumnDef } from '@tanstack/react-table';
import DataTable from '@/Components/shared/DataTable';
import { PageHeader } from '@/Components/PageHeader';
import { Inline, Stack } from '@/Components/layout';
import { Input } from '@/Components/ui/input';
import { Badge } from '@/Components/ui/badge';
import { dataBR, rotuloModalidade, type Modalidade, type PacienteEf } from './_components/tipos';

interface Props {
  pacientes: PacienteEf[];
  modalidades: Modalidade[];
}

export default function EducacaoFisicaIndex({ pacientes, modalidades }: Props) {
  const [q, setQ] = useState('');
  const termo = q.trim().toLocaleLowerCase('pt-BR');
  const lista = termo === '' ? pacientes : pacientes.filter((p) => p.paciente.toLocaleLowerCase('pt-BR').includes(termo));

  const colunas: ColumnDef<PacienteEf, unknown>[] = [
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
      id: 'passagem',
      accessorFn: (p) => (p.passagem ? 1 : 0),
      header: 'Passagem da fisio',
      cell: ({ row: { original: p } }) => <Badge variant={p.passagem ? 'success' : 'warning'}>{p.passagem ? 'Recebida' : 'Aguardando'}</Badge>,
    },
    { id: 'modalidade', accessorFn: (p) => rotuloModalidade(modalidades, p.modalidade), header: 'Modalidade' },
    {
      id: 'dose',
      accessorFn: (p) => p.volume_min ?? 0,
      header: 'Dose em vigor',
      meta: { align: 'right' },
      cell: ({ row: { original: p } }) => (
        <span className="font-mono tabular-nums">{p.volume_min === null ? '—' : `${p.volume_min} min · nível ${p.nivel}`}</span>
      ),
    },
    {
      id: 'validade',
      accessorFn: (p) => p.valido_ate ?? '',
      header: 'Plano a distância',
      cell: ({ row: { original: p } }) =>
        p.valido_ate === null ? (
          <span className="text-muted-foreground">—</span>
        ) : (
          <Badge variant={p.vencido ? 'danger' : 'neutral'}>{p.vencido ? `Venceu em ${dataBR(p.valido_ate)}` : `Até ${dataBR(p.valido_ate)}`}</Badge>
        ),
    },
  ];

  return (
    <div data-screen-label="Educação física">
      <div data-contract="cabecalho">
        <PageHeader title="Educação física" subtitle="Pacientes da linha de cuidado em que você prescreve o exercício" />
      </div>
      <Stack gap={4} className="p-4">
        <div data-contract="filtros">
          <Inline gap={2} className="max-w-md">
            <Input type="search" aria-label="Buscar paciente" placeholder="Nome do paciente" value={q} onChange={(e) => setQ(e.target.value)} />
          </Inline>
        </div>
        <div data-contract="lista">
          <DataTable<PacienteEf>
            columns={colunas}
            data={lista}
            caption="Pacientes do educador físico"
            rowKey={(p) => p.plano_id}
            onRowClick={(p) => router.visit(`/educacao-fisica/planos/${p.plano_id}`)}
            emptyMessage={
              termo
                ? `Nenhum paciente com "${q}".`
                : 'Nenhum paciente ainda. Peça ao coordenador do caso para incluir você como profissional de educação física na equipe do plano de cuidado.'
            }
          />
        </div>
      </Stack>
    </div>
  );
}

EducacaoFisicaIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
