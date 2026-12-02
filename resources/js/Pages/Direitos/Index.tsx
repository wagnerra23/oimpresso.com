// @memcofre
//   tela: /meus-direitos
//   module: Direitos
//   stories: US-DIREITOS-003, US-DIREITOS-006 (UC-DR-00..03)
//   permissao: direitos.access + pacotes direitos_module e linhacuidado_module · alcance de planos do LinhaCuidado
//
// Dossiês de direitos (PT-01 · ADR 0461). O servidor entrega só os planos de cuidado do alcance do usuário
// (equipe do plano; carteira vê todos) e os próximos prazos: perícias marcadas e prazos de recurso.
// Layout só por primitivos (ADR 0253).
import AppShellV2 from '@/Layouts/AppShellV2';
import { Link, router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import type { ColumnDef } from '@tanstack/react-table';
import { BookOpen, Calculator } from 'lucide-react';
import DataTable from '@/Components/shared/DataTable';
import { PageHeader } from '@/Components/PageHeader';
import { Inline, Stack } from '@/Components/layout';
import { Input } from '@/Components/ui/input';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { dataBR, dataHoraBR, type PacienteDireitos, type Prazo } from './_components/tipos';

interface Props {
  pacientes: PacienteDireitos[];
  prazos: Prazo[];
}

const ROTULO = 'text-xs font-semibold uppercase tracking-[0.04em] text-muted-foreground';

const COLUNAS: ColumnDef<PacienteDireitos, unknown>[] = [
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
  { id: 'pedidos', accessorFn: (p) => p.pedidos, header: 'Pedidos', meta: { align: 'right' } },
  { id: 'abertos', accessorFn: (p) => p.abertos, header: 'Em andamento', meta: { align: 'right' } },
];

export default function DireitosIndex({ pacientes, prazos }: Props) {
  const [q, setQ] = useState('');
  const termo = q.trim().toLocaleLowerCase('pt-BR');
  const lista = termo === '' ? pacientes : pacientes.filter((p) => p.paciente.toLocaleLowerCase('pt-BR').includes(termo));

  return (
    <div data-screen-label="Direitos">
      <div data-contract="cabecalho">
        <PageHeader
          title="Direitos"
          subtitle="Dossiê de cada paciente: pedidos, prazos e documentos. Conteúdo educativo, não é parecer jurídico."
          actions={
            <Inline gap={2}>
              <Button asChild variant="outline"><Link href="/meus-direitos/guia"><BookOpen className="size-4" aria-hidden /> Guia gratuito</Link></Button>
              <Button asChild variant="outline"><Link href="/meus-direitos/simulador"><Calculator className="size-4" aria-hidden /> Simulador LC 142</Link></Button>
            </Inline>
          }
        />
      </div>
      <Stack gap={4} className="p-4">
        <section data-contract="prazos" aria-labelledby="prazos-titulo" className="rounded-lg border border-border bg-card p-4">
          <h2 id="prazos-titulo" className={ROTULO}>Próximos prazos</h2>
          {prazos.length === 0 ? (
            <p className="mt-2 text-sm text-muted-foreground">Nenhuma perícia marcada nem prazo de recurso em aberto.</p>
          ) : (
            <ul className="mt-2 divide-y divide-border">
              {prazos.map((p) => (
                <Inline key={`${p.pedido_id}-${p.o_que}`} gap={2} wrap align="center" justify="between" className="py-2 text-sm" asChild><li>
                  <span>
                    <Badge variant={p.o_que === 'Perícia' ? 'warning' : 'danger'}>{p.o_que}</Badge>{' '}
                    <span className="font-medium">{p.paciente}</span> · {p.tipo}
                  </span>
                  <span className="font-mono tabular-nums">{p.quando.includes(' ') ? dataHoraBR(p.quando) : dataBR(p.quando)}</span>
                  <Link href={`/meus-direitos/planos/${p.plano_id}`} className="text-primary underline">Abrir dossiê</Link>
                </li></Inline>
              ))}
            </ul>
          )}
        </section>
        <div data-contract="filtros">
          <Inline gap={2} className="max-w-md">
            <Input type="search" aria-label="Buscar paciente" placeholder="Nome do paciente" value={q} onChange={(e) => setQ(e.target.value)} />
          </Inline>
        </div>
        <div data-contract="lista">
          <DataTable<PacienteDireitos>
            columns={COLUNAS}
            data={lista}
            caption="Dossiês de direitos"
            rowKey={(p) => p.plano_id}
            onRowClick={(p) => router.visit(`/meus-direitos/planos/${p.plano_id}`)}
            emptyMessage={termo ? `Nenhum paciente com "${q}".` : 'Nenhum paciente no seu alcance. O dossiê nasce do plano de cuidado: peça ao coordenador do caso para incluir você na equipe.'}
          />
        </div>
      </Stack>
    </div>
  );
}

DireitosIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
