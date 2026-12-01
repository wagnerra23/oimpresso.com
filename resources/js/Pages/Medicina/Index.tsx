// @memcofre
//   tela: /medicina
//   module: Medicina
//   stories: US-MED-001, US-MED-005 (UC-MED-00..02)
//   permissao: medicina.access (+ pacotes medicina_module e linhacuidado_module) · cadastrar médico exige medicina.gerir
//
// Entrada do Medicina (PT-01 · ADR 0461). A lista é dos pacientes da linha de cuidado no alcance
// do usuário — o alcance é o do LinhaCuidado (carteira × equipe), entregue pronto pelo servidor.
// A gestão cadastra o perfil do médico (CRM): o médico não se declara sozinho.
// Layout só por primitivos (Stack/Inline/Grid — ADR 0253).
import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, router, useForm } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { Search, Stethoscope, UserPlus } from 'lucide-react';
import type { ColumnDef } from '@tanstack/react-table';
import DataTable from '@/Components/shared/DataTable';
import { PageHeader } from '@/Components/PageHeader';
import { Grid, Inline, Stack } from '@/Components/layout';
import { fmtDataBr } from '@/Lib/datetime-br';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Skeleton } from '@/Components/ui/skeleton';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { type LinhaPaciente, type MedicoPerfil, type Opcao } from './_components/tipos';

interface Props {
  filtros: { q: string };
  eu: MedicoPerfil | null;
  pode_ler: boolean;
  pode_gerir: boolean;
  especialidades: Record<string, string>;
  planos?: LinhaPaciente[];
  medicos: MedicoPerfil[];
  usuarios: Opcao[];
}

const CARTAO = 'rounded-lg border border-border bg-card p-4';
const ROTULO = 'text-xs font-semibold uppercase tracking-[0.04em] text-muted-foreground';
const UFS = ['AC', 'AL', 'AP', 'AM', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MT', 'MS', 'MG', 'PA', 'PB', 'PR', 'PE', 'PI', 'RJ', 'RN', 'RS', 'RO', 'RR', 'SC', 'SP', 'SE', 'TO'];

const COLUNAS: ColumnDef<LinhaPaciente, unknown>[] = [
  {
    id: 'paciente',
    accessorFn: (p) => p.paciente,
    header: 'Paciente',
    cell: ({ row: { original: p } }) => (
      <>
        <span className="block font-medium">{p.paciente}</span>
        <span className="block text-xs text-muted-foreground">{p.titulo}</span>
      </>
    ),
  },
  {
    id: 'equipe',
    accessorFn: (p) => (p.medico_da_equipe ? 1 : 0),
    header: 'Você na equipe',
    cell: ({ row: { original: p } }) => (p.medico_da_equipe ? <Badge variant="info">médico do plano</Badge> : <span className="text-muted-foreground">—</span>),
  },
  {
    id: 'ultimo',
    accessorFn: (p) => p.ultimo_registro ?? '',
    header: 'Último registro',
    cell: ({ row: { original: p } }) => <span className="font-mono tabular-nums">{fmtDataBr(p.ultimo_registro)}</span>,
  },
];

function Erro({ msg }: { msg?: string }) {
  return msg ? <p className="text-xs text-destructive">{msg}</p> : null;
}

function NovoMedico({ usuarios, especialidades, onClose }: { usuarios: Opcao[]; especialidades: Record<string, string>; onClose: () => void }) {
  const form = useForm({ user_id: '', crm_numero: '', crm_uf: '', especialidade: '', rqe: '' });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post('/medicina/medicos', { preserveScroll: true, onSuccess: onClose });
  };

  return (
    <Sheet open onOpenChange={(o) => !o && onClose()}>
      <SheetContent className="overflow-y-auto sm:max-w-lg">
        <SheetHeader>
          <SheetTitle>Cadastrar médico</SheetTitle>
          <SheetDescription>Só médico com CRM cadastrado escreve no prontuário. Para atender um paciente, ele também precisa estar na equipe do plano como médico.</SheetDescription>
        </SheetHeader>
        <Stack gap={4} className="px-4" asChild>
          <form onSubmit={enviar}>
            <Stack gap={1}>
              <Label htmlFor="med-user">Usuário do sistema</Label>
              <Select value={form.data.user_id} onValueChange={(v) => form.setData('user_id', v)}>
                <SelectTrigger id="med-user"><SelectValue placeholder="Escolha o usuário" /></SelectTrigger>
                <SelectContent>
                  {usuarios.map((u) => <SelectItem key={u.id} value={String(u.id)}>{u.nome}</SelectItem>)}
                </SelectContent>
              </Select>
              <Erro msg={form.errors.user_id} />
            </Stack>
            <Grid gap={3} className="grid-cols-[1fr_96px]">
              <Stack gap={1}>
                <Label htmlFor="med-crm">CRM</Label>
                <Input id="med-crm" inputMode="numeric" value={form.data.crm_numero} onChange={(e) => form.setData('crm_numero', e.target.value.replace(/\D/g, ''))} />
                <Erro msg={form.errors.crm_numero} />
              </Stack>
              <Stack gap={1}>
                <Label htmlFor="med-uf">UF</Label>
                <Select value={form.data.crm_uf} onValueChange={(v) => form.setData('crm_uf', v)}>
                  <SelectTrigger id="med-uf"><SelectValue placeholder="UF" /></SelectTrigger>
                  <SelectContent>
                    {UFS.map((u) => <SelectItem key={u} value={u}>{u}</SelectItem>)}
                  </SelectContent>
                </Select>
                <Erro msg={form.errors.crm_uf} />
              </Stack>
            </Grid>
            <Stack gap={1}>
              <Label htmlFor="med-esp">Especialidade</Label>
              <Select value={form.data.especialidade} onValueChange={(v) => form.setData('especialidade', v)}>
                <SelectTrigger id="med-esp"><SelectValue placeholder="Escolha a especialidade" /></SelectTrigger>
                <SelectContent>
                  {Object.entries(especialidades).map(([v, r]) => <SelectItem key={v} value={v}>{r}</SelectItem>)}
                </SelectContent>
              </Select>
              <Erro msg={form.errors.especialidade} />
            </Stack>
            <Stack gap={1}>
              <Label htmlFor="med-rqe">RQE (opcional)</Label>
              <Input id="med-rqe" inputMode="numeric" value={form.data.rqe} onChange={(e) => form.setData('rqe', e.target.value.replace(/\D/g, ''))} />
              <Erro msg={form.errors.rqe} />
            </Stack>
            <Inline justify="end">
              <Button type="submit" disabled={form.processing || form.data.user_id === ''}>Cadastrar</Button>
            </Inline>
          </form>
        </Stack>
      </SheetContent>
    </Sheet>
  );
}

export default function MedicinaIndex({ filtros, eu, pode_ler, pode_gerir, especialidades, planos, medicos, usuarios }: Props) {
  const [q, setQ] = useState(filtros.q);
  const [novo, setNovo] = useState(false);
  const buscar = (e: FormEvent) => {
    e.preventDefault();
    router.get('/medicina', q ? { q } : {}, { preserveState: true, replace: true });
  };

  return (
    <div data-screen-label="Medicina">
      <div data-contract="cabecalho">
        <PageHeader
          title="Medicina"
          subtitle={eu ? `${eu.nome} · ${eu.crm} · ${eu.especialidade}` : 'Prontuário médico da linha de cuidado'}
          actions={pode_gerir ? <Button onClick={() => setNovo(true)}><UserPlus className="size-4" aria-hidden="true" /> Cadastrar médico</Button> : undefined}
        />
      </div>
      <Grid gap={4} className="p-4 lg:grid-cols-[1fr_320px]">
        <Stack gap={4}>
          {!pode_ler && (
            <p className="rounded-lg border border-border bg-muted p-3 text-sm text-muted-foreground">
              O prontuário médico é lido só por médicos com CRM cadastrado e por quem tem a permissão de leitura.
            </p>
          )}
          <div data-contract="filtros">
            <Inline gap={2} className="max-w-md" asChild>
              <form onSubmit={buscar} role="search">
                <Input aria-label="Buscar paciente" placeholder="Paciente ou título do plano" value={q} onChange={(e) => setQ(e.target.value)} />
                <Button type="submit" variant="outline"><Search className="size-4" aria-hidden="true" /> Buscar</Button>
              </form>
            </Inline>
          </div>
          <div data-contract="lista">
            <Deferred data="planos" fallback={<Skeleton className="h-40 w-full" />}>
              <DataTable<LinhaPaciente>
                columns={COLUNAS}
                data={planos ?? []}
                caption="Pacientes da linha de cuidado"
                rowKey={(p) => p.id}
                onRowClick={pode_ler ? (p) => router.visit(`/medicina/planos/${p.id}`) : undefined}
                emptyMessage={filtros.q ? `Nenhum paciente com "${filtros.q}".` : 'Nenhum paciente da linha de cuidado ao seu alcance ainda.'}
              />
            </Deferred>
          </div>
        </Stack>
        {pode_gerir && (
          <Stack gap={3} className={CARTAO} data-contract="med-medicos" aria-labelledby="med-medicos-titulo" asChild>
            <aside>
              <h2 id="med-medicos-titulo" className={ROTULO}>Médicos com CRM</h2>
              {medicos.length === 0 ? (
                <p className="text-sm text-muted-foreground">Nenhum médico cadastrado ainda.</p>
              ) : (
                <Stack gap={0} divider asChild>
                  <ul>
                    {medicos.map((m) => (
                      <Inline key={m.id} gap={2} align="center" justify="between" className="py-2" asChild>
                        <li>
                          <Stack gap={0}>
                            <Inline gap={2} align="center" className="text-sm font-medium">
                              <Stethoscope className="size-4 text-muted-foreground" aria-hidden="true" />
                              {m.nome}
                            </Inline>
                            <span className="font-mono text-xs tabular-nums text-muted-foreground">{m.crm} · {m.especialidade}</span>
                          </Stack>
                          {m.ativo ? (
                            <Button size="sm" variant="ghost" onClick={() => router.post(`/medicina/medicos/${m.id}/desativar`, {}, { preserveScroll: true })}>Desativar</Button>
                          ) : (
                            <Badge variant="neutral">inativo</Badge>
                          )}
                        </li>
                      </Inline>
                    ))}
                  </ul>
                </Stack>
              )}
            </aside>
          </Stack>
        )}
      </Grid>
      {novo && <NovoMedico usuarios={usuarios} especialidades={especialidades} onClose={() => setNovo(false)} />}
    </div>
  );
}

MedicinaIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
