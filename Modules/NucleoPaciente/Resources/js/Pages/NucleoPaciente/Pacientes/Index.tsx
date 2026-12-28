// @memcofre
//   tela: /pacientes
//   module: NucleoPaciente
//   stories: US-NP-017 (UC-NPL-01..05)
//   permissao: alcance do LinhaCuidado (linhacuidado.access; carteira vê todos)
//
// Lista "Pacientes" da SAÚDE (ADR 0466 item 5 · ADR 0485 D1): o cadastro único do NucleoPaciente.
// Carimbada do PT-01 Lista por criar-tela.mjs (UI-0013). Cada linha abre o Dossiê do paciente.
import AppShellV2 from '@/Layouts/AppShellV2';
import type { ReactNode } from 'react';
import { Deferred, router } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { PageHeader } from '@/Components/PageHeader';
import DataTable from '@/Components/shared/DataTable';
import { Stack, Inline } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Skeleton } from '@/Components/ui/skeleton';
import { formatPhone } from '@/Lib/format-br';

interface Row {
  id: number;
  nome: string;
  celular: string | null;
  situacao: 'ativo' | 'bloqueado';
  desde: string | null;
  href: string;
}
type Situacao = 'ativos' | 'bloqueados' | 'todos';
interface Props {
  filtros: { q: string; situacao: Situacao };
  paginator?: { data: Row[] } & Record<string, unknown>;
}

const SITUACOES: { valor: Situacao; rotulo: string }[] = [
  { valor: 'ativos', rotulo: 'Ativos' },
  { valor: 'bloqueados', rotulo: 'Bloqueados' },
  { valor: 'todos', rotulo: 'Todos' },
];

const dataBR = (iso: string | null) => (iso ? new Date(`${iso}T12:00:00`).toLocaleDateString('pt-BR') : '—');

// Máscara só quando o número tem 10 ou 11 dígitos (fixo ou celular com DDD). Fora disso o cadastro
// está torto (ex.: 12 dígitos) e mascarar cortaria um dígito: mostra como foi salvo.
const celularBR = (valor: string | null) => {
  if (!valor) return '—';
  const digitos = valor.replace(/\D/g, '');
  return digitos.length === 10 || digitos.length === 11 ? formatPhone(digitos) : valor;
};

export default function Pacientes({ filtros, paginator }: Props) {
  const columns: ColumnDef<Row>[] = [
    {
      accessorKey: 'nome',
      header: 'Paciente',
      cell: ({ row }) => <a href={row.original.href} className="font-medium underline-offset-4 hover:underline">{row.original.nome}</a>,
    },
    { accessorKey: 'celular', header: 'Celular', meta: { mono: true, width: 170 }, cell: ({ row }) => celularBR(row.original.celular) },
    {
      accessorKey: 'situacao',
      header: 'Situação',
      meta: { width: 120 },
      cell: ({ row }) => (row.original.situacao === 'bloqueado' ? <Badge variant="outline">Bloqueado</Badge> : <Badge variant="secondary">Ativo</Badge>),
    },
    { accessorKey: 'desde', header: 'Cadastrado em', meta: { mono: true, width: 140 }, cell: ({ row }) => dataBR(row.original.desde) },
    {
      id: 'acoes',
      header: '',
      meta: { align: 'right', width: 140 },
      cell: ({ row }) => (
        <Button asChild size="sm" variant="ghost">
          <a href={row.original.href}>Abrir dossiê</a>
        </Button>
      ),
    },
  ];

  const filtrar = (situacao: Situacao) =>
    router.get('/pacientes', { q: filtros.q || undefined, situacao }, { preserveState: true, preserveScroll: true });

  return (
    <>
      {/* `data-contract` = âncora do contrato de tela (governance/design/contracts/). NÃO remova o
          atributo sem tirar a seção do .contract.json — o gate contrato-de-tela cobra os dois. */}
      <div data-contract="cabecalho">
        <PageHeader title="Pacientes" subtitle="Todos os pacientes da clínica, de qualquer profissão. Abra o dossiê para ver o cuidado inteiro." />
      </div>
      <Stack className="gap-4">
        <div data-contract="filtros">
          <Inline className="gap-2" role="group" aria-label="Situação">
            {SITUACOES.map((s) => (
              <Button key={s.valor} type="button" size="sm" variant={filtros.situacao === s.valor ? 'default' : 'outline'}
                aria-pressed={filtros.situacao === s.valor} onClick={() => filtrar(s.valor)}>
                {s.rotulo}
              </Button>
            ))}
          </Inline>
        </div>
        <div data-contract="lista">
          <Deferred data="paginator" fallback={<Skeleton className="h-64 w-full" />}>
            <DataTable
              columns={columns}
              data={paginator?.data ?? []}
              pagination={paginator as never}
              endpoint="/pacientes"
              filters={{ situacao: filtros.situacao }}
              showSearch
              initialSearch={filtros.q}
              searchPlaceholder="Buscar pelo nome"
              caption="Pacientes da clínica"
              emptyMessage="Nenhum paciente para mostrar."
              rowKey={(r) => r.id}
            />
          </Deferred>
        </div>
      </Stack>
    </>
  );
}

// Layout persistente: o menu fica montado entre as telas (UC-SHELL-13).
Pacientes.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
