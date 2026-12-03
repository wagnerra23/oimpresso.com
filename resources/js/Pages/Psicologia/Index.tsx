// @memcofre
//   tela: /psicologia
//   module: Psicologia
//   stories: US-PSI-001 (UC-PSI-00..01)
//   permissao: psicologia.access · ler registro privado exige perfil CRP e ser o autor (ou autorizado por ele)
//
// Painel do psicólogo (PT-01 · ADR 0461 D4). Sem perfil CRP, a tela pede o perfil antes de tudo.
// Com perfil, lista os pacientes em que ele é psicólogo da equipe no LinhaCuidado e os que outro
// autor liberou para ele. A lista nunca traz conteúdo do registro: só datas e contagens.
// Layout só por primitivos (Stack/Inline — ADR 0253).
import AppShellV2 from '@/Layouts/AppShellV2';
import { router, useForm } from '@inertiajs/react';
import { useMemo, useState, type FormEvent, type ReactNode } from 'react';
import { Lock, Search } from 'lucide-react';
import type { ColumnDef } from '@tanstack/react-table';
import DataTable from '@/Components/shared/DataTable';
import { PageHeader } from '@/Components/PageHeader';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { dataBR, type CasoLinha, type Perfil } from './_components/tipos';

interface Props {
  perfil: Perfil | null;
  casos: CasoLinha[];
}

// Cartão do canvas premium do Fisio: rótulo 12px/600 caixa-alta, borda e raio do DS.
const CARTAO = 'rounded-lg border border-border bg-card p-4';
const ROTULO = 'text-xs font-semibold uppercase tracking-[0.04em] text-muted-foreground';

const COLUNAS: ColumnDef<CasoLinha, unknown>[] = [
  {
    id: 'paciente',
    accessorFn: (c) => c.paciente,
    header: 'Paciente',
    cell: ({ row: { original: c } }) => (
      <>
        <span className="block font-medium">{c.paciente}</span>
        <span className="block text-xs text-muted-foreground">{c.titulo}</span>
      </>
    ),
  },
  {
    id: 'vinculo',
    accessorFn: (c) => c.vinculo,
    header: 'Vínculo',
    cell: ({ row: { original: c } }) =>
      c.vinculo === 'equipe' ? <Badge variant="info">na equipe</Badge> : <Badge variant="neutral">leitura autorizada</Badge>,
  },
  { id: 'registros', accessorFn: (c) => c.meus_registros, header: 'Meus registros', meta: { align: 'right' } },
  {
    id: 'ultimo',
    accessorFn: (c) => c.ultimo_atendimento ?? '',
    header: 'Último atendimento',
    cell: ({ row: { original: c } }) => <span className="font-mono tabular-nums">{dataBR(c.ultimo_atendimento)}</span>,
  },
];

function Erro({ msg }: { msg?: string }) {
  return msg ? <p className="text-xs text-destructive">{msg}</p> : null;
}

function PerfilCrp({ perfil }: { perfil: Perfil | null }) {
  const [editando, setEditando] = useState(perfil === null);
  const form = useForm({ crp: perfil?.crp ?? '', uf: perfil?.uf ?? '' });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post('/psicologia/perfil', { preserveScroll: true, onSuccess: () => setEditando(false) });
  };

  return (
    <Stack gap={3} className={CARTAO} data-contract="psi-perfil" aria-labelledby="psi-perfil-titulo" asChild>
      <section>
        <h2 id="psi-perfil-titulo" className={ROTULO}>Seu perfil CRP</h2>
        {!editando && perfil ? (
          <Inline gap={2} align="center" justify="between" wrap>
            <span className="text-sm">
              {perfil.nome} · <span className="font-mono tabular-nums">CRP {perfil.crp} · {perfil.uf}</span>
            </span>
            <Button size="sm" variant="outline" onClick={() => setEditando(true)}>Alterar</Button>
          </Inline>
        ) : (
          <Stack gap={3} asChild>
            <form onSubmit={enviar}>
              <p className="text-sm text-muted-foreground">
                O registro privado só é escrito e lido com o perfil CRP. Ninguém da empresa, nem o administrador, lê os seus registros.
              </p>
              <Grid gap={3} className="grid-cols-[1fr_96px] sm:max-w-sm">
                <Stack gap={1}>
                  <Label htmlFor="psi-crp">Inscrição no CRP</Label>
                  <Input id="psi-crp" placeholder="12/34567" value={form.data.crp} onChange={(e) => form.setData('crp', e.target.value)} />
                  <Erro msg={form.errors.crp} />
                </Stack>
                <Stack gap={1}>
                  <Label htmlFor="psi-uf">UF</Label>
                  <Input id="psi-uf" maxLength={2} value={form.data.uf} onChange={(e) => form.setData('uf', e.target.value.toUpperCase())} />
                  <Erro msg={form.errors.uf} />
                </Stack>
              </Grid>
              <Inline justify="end">
                <Button type="submit" disabled={form.processing}>Salvar perfil</Button>
              </Inline>
            </form>
          </Stack>
        )}
      </section>
    </Stack>
  );
}

export default function PsicologiaIndex({ perfil, casos }: Props) {
  const [q, setQ] = useState('');
  const filtrados = useMemo(() => {
    const t = q.trim().toLowerCase();
    return t === '' ? casos : casos.filter((c) => `${c.paciente} ${c.titulo}`.toLowerCase().includes(t));
  }, [q, casos]);

  return (
    <div data-screen-label="Psicologia">
      <div data-contract="cabecalho">
        <PageHeader title="Psicologia" subtitle="Seus pacientes da linha de cuidado · registro privado só seu" />
      </div>
      <Stack gap={4} className="p-4">
        <PerfilCrp perfil={perfil} />
        {perfil && (
          <>
            <div data-contract="filtros">
              <Inline gap={2} className="max-w-md" asChild>
                <form onSubmit={(e) => e.preventDefault()} role="search">
                  <Input aria-label="Buscar paciente" placeholder="Paciente ou plano" value={q} onChange={(e) => setQ(e.target.value)} />
                  <Button type="submit" variant="outline"><Search className="size-4" aria-hidden="true" /> Buscar</Button>
                </form>
              </Inline>
            </div>
            <div data-contract="lista">
              <DataTable<CasoLinha>
                columns={COLUNAS}
                data={filtrados}
                caption="Pacientes do psicólogo"
                rowKey={(c) => c.plano_id}
                onRowClick={(c) => router.visit(`/psicologia/planos/${c.plano_id}`)}
                emptyMessage="Nenhum paciente ainda. Você aparece aqui quando o coordenador o inclui como psicólogo na equipe de um plano da Linha de cuidado."
              />
            </div>
            <Inline gap={2} align="center" className="text-xs text-muted-foreground">
              <Lock className="size-4" aria-hidden="true" /> Todo acesso ao prontuário psicológico fica registrado.
            </Inline>
          </>
        )}
      </Stack>
    </div>
  );
}

PsicologiaIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;