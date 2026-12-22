// @memcofre
//   tela: /linha-cuidado
//   module: LinhaCuidado
//   stories: US-LC-001, US-LC-004 (UC-LC-00..03)
//   permissao: linhacuidado.access · criar plano exige linhacuidado.editar · ver todos exige linhacuidado.carteira
//
// Planos de cuidado da linha (PT-01 · ADR 0461 D2/D3). O servidor já entrega só o alcance do
// usuário: com a carteira, todos os planos da empresa; sem ela, só os planos em que ele está na
// equipe. O plano novo nasce com o paciente (e o cuidador, se houver) na equipe.
// Layout só por primitivos (Stack/Inline — ADR 0253).
import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, router, useForm } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { Plus, Search } from 'lucide-react';
import type { ColumnDef } from '@tanstack/react-table';
import DataTable from '@/Components/shared/DataTable';
import LinkDoPaciente from '@/Components/shared/LinkDoPaciente';
import { PageHeader } from '@/Components/PageHeader';
import { Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { RadioGroup, RadioGroupItem } from '@/Components/ui/radio-group';
import { Skeleton } from '@/Components/ui/skeleton';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { SITUACOES_PLANO, VARIANTE_PLANO, dataBR, type LinhaPlano, type Opcao } from './_components/tipos';
import { hojeLocal } from '@/Lib/datetime-br';

interface Props {
  filtros: { q: string };
  linha: { id: number; nome: string };
  pode_editar: boolean;
  ve_carteira: boolean;
  pacientes_disponivel: boolean;
  planos?: LinhaPlano[];
  pacientes?: Opcao[];
}

const COLUNAS: ColumnDef<LinhaPlano, unknown>[] = [
  {
    id: 'paciente',
    accessorFn: (p) => p.paciente,
    header: 'Paciente',
    cell: ({ row: { original: p } }) => (
      <>
        {p.paciente_id
          ? <LinkDoPaciente id={p.paciente_id} padrao={null} className="block font-medium">{p.paciente}</LinkDoPaciente>
          : <span className="block font-medium">{p.paciente}</span>}
        <span className="block text-xs text-muted-foreground">{p.titulo}</span>
      </>
    ),
  },
  { id: 'linha', accessorFn: (p) => p.linha, header: 'Linha' },
  {
    id: 'situacao',
    accessorFn: (p) => p.situacao,
    header: 'Situação',
    cell: ({ row: { original: p } }) => <Badge variant={VARIANTE_PLANO[p.situacao] ?? 'neutral'}>{SITUACOES_PLANO[p.situacao] ?? p.situacao}</Badge>,
  },
  { id: 'inicio', accessorFn: (p) => p.inicio, header: 'Basal', cell: ({ row: { original: p } }) => <span className="font-mono tabular-nums">{dataBR(p.inicio)}</span> },
  { id: 'coordenador', accessorFn: (p) => p.coordenador ?? '', header: 'Coordenador', cell: ({ row: { original: p } }) => p.coordenador ?? 'sem coordenador' },
  { id: 'profissionais', accessorFn: (p) => p.profissionais, header: 'Profissionais', meta: { align: 'right' } },
  { id: 'metas', accessorFn: (p) => p.metas_abertas, header: 'Metas abertas', meta: { align: 'right' } },
];

function Erro({ msg }: { msg?: string }) {
  return msg ? <p className="text-xs text-destructive">{msg}</p> : null;
}

function NovoPlano({ linha, pacientes, onClose }: { linha: Props['linha']; pacientes: Opcao[]; onClose: () => void }) {
  const [busca, setBusca] = useState('');
  const form = useForm({ paciente_id: '' as number | '', titulo: `Plano de cuidado — ${linha.nome}`, inicio: hojeLocal(), cuidador_nome: '' });
  const buscar = (e: FormEvent) => {
    e.preventDefault();
    router.reload({ data: { busca }, only: ['pacientes'] });
  };
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post('/linha-cuidado');
  };

  return (
    <Sheet open onOpenChange={(o) => !o && onClose()}>
      <SheetContent className="overflow-y-auto sm:max-w-lg">
        <SheetHeader>
          <SheetTitle>Novo plano de cuidado</SheetTitle>
          <SheetDescription>O paciente entra na equipe do plano. Depois você inclui os profissionais e as metas.</SheetDescription>
        </SheetHeader>
        <Stack gap={4} className="px-4">
          <Inline gap={2} asChild>
            <form onSubmit={buscar} role="search">
              <Input aria-label="Buscar paciente" placeholder="Nome do paciente" value={busca} onChange={(e) => setBusca(e.target.value)} />
              <Button type="submit" variant="outline"><Search className="size-4" aria-hidden="true" /> Buscar</Button>
            </form>
          </Inline>
          <Stack gap={4} asChild>
            <form onSubmit={enviar}>
              <Stack gap={2} asChild>
                <fieldset>
                  <legend className="text-sm font-medium">Paciente</legend>
                  {pacientes.length === 0 ? (
                    <p className="text-sm text-muted-foreground">Busque o paciente pelo nome.</p>
                  ) : (
                    <RadioGroup
                      aria-label="Paciente"
                      className="max-h-56 overflow-y-auto rounded-lg border border-border p-2"
                      value={form.data.paciente_id === '' ? '' : String(form.data.paciente_id)}
                      onValueChange={(v) => form.setData('paciente_id', Number(v))}
                    >
                      {pacientes.map((p) => (
                        <Inline key={p.id} gap={2} align="center" className="rounded-md px-2 py-1 text-sm hover:bg-muted" asChild>
                          <label htmlFor={`lc-pac-${p.id}`}>
                            <RadioGroupItem id={`lc-pac-${p.id}`} value={String(p.id)} />
                            {p.nome}
                          </label>
                        </Inline>
                      ))}
                    </RadioGroup>
                  )}
                  <Erro msg={form.errors.paciente_id} />
                </fieldset>
              </Stack>
              <Stack gap={1}>
                <Label htmlFor="lc-titulo">Título do plano</Label>
                <Input id="lc-titulo" value={form.data.titulo} onChange={(e) => form.setData('titulo', e.target.value)} />
                <Erro msg={form.errors.titulo} />
              </Stack>
              <Stack gap={1}>
                <Label htmlFor="lc-inicio">Início (marco basal)</Label>
                <Input id="lc-inicio" type="date" value={form.data.inicio} onChange={(e) => form.setData('inicio', e.target.value)} />
                <Erro msg={form.errors.inicio} />
              </Stack>
              <Stack gap={1}>
                <Label htmlFor="lc-cuidador">Cuidador (opcional)</Label>
                <Input id="lc-cuidador" placeholder="Nome de quem cuida do paciente" value={form.data.cuidador_nome} onChange={(e) => form.setData('cuidador_nome', e.target.value)} />
                <Erro msg={form.errors.cuidador_nome} />
              </Stack>
              <Inline justify="end">
                <Button type="submit" disabled={form.processing || form.data.paciente_id === ''}>Criar plano</Button>
              </Inline>
            </form>
          </Stack>
        </Stack>
      </SheetContent>
    </Sheet>
  );
}

export default function LinhaCuidadoIndex({ filtros, linha, pode_editar, ve_carteira, pacientes_disponivel, planos, pacientes }: Props) {
  const [q, setQ] = useState(filtros.q);
  const [novo, setNovo] = useState(false);

  const buscar = (e: FormEvent) => {
    e.preventDefault();
    router.get('/linha-cuidado', q ? { q } : {}, { preserveState: true, replace: true });
  };
  const abrirNovo = () => router.reload({ only: ['pacientes'], onSuccess: () => setNovo(true) });

  return (
    <div data-screen-label="Linha de cuidado">
      <div data-contract="cabecalho">
        <PageHeader
          title="Linha de cuidado"
          subtitle={ve_carteira ? `Todos os planos de cuidado da empresa · ${linha.nome}` : `Planos em que você está na equipe · ${linha.nome}`}
          actions={pode_editar && pacientes_disponivel ? <Button onClick={abrirNovo}><Plus className="size-4" aria-hidden="true" /> Novo plano</Button> : undefined}
        />
      </div>
      <Stack gap={4} className="p-4">
        {!pacientes_disponivel && (
          <p className="rounded-lg border border-border bg-muted p-3 text-sm text-muted-foreground">
            O cadastro de pacientes vem do módulo Fisio. Instale-o para criar planos de cuidado.
          </p>
        )}
        <div data-contract="filtros">
          <Inline gap={2} className="max-w-md" asChild>
            <form onSubmit={buscar} role="search">
              <Input aria-label="Buscar plano" placeholder="Paciente ou título do plano" value={q} onChange={(e) => setQ(e.target.value)} />
              <Button type="submit" variant="outline"><Search className="size-4" aria-hidden="true" /> Buscar</Button>
            </form>
          </Inline>
        </div>
        <div data-contract="lista">
          <Deferred data="planos" fallback={<Skeleton className="h-40 w-full" />}>
            <DataTable<LinhaPlano>
              columns={COLUNAS}
              data={planos ?? []}
              caption="Planos de cuidado"
              rowKey={(p) => p.id}
              onRowClick={(p) => router.visit(`/linha-cuidado/planos/${p.id}`)}
              emptyMessage={filtros.q ? `Nenhum plano com "${filtros.q}".` : 'Nenhum plano de cuidado ao seu alcance ainda.'}
            />
          </Deferred>
        </div>
      </Stack>
      {novo && <NovoPlano linha={linha} pacientes={pacientes ?? []} onClose={() => setNovo(false)} />}
    </div>
  );
}

LinhaCuidadoIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
