// @memcofre
//   tela: /fisio/pacientes
//   module: Fisio
//   stories: US-FISIO-005 (UC-FPI-01..07)
//   permissao: fisio.access · cadastrar exige fisio.editar
//
// Lista de pacientes (PT-01). O paciente é um contato da empresa (ADR 0437 §4): o cadastro
// busca um contato existente no servidor, ou cria um contato novo (UC-FPI-06/07), e acrescenta
// só o perfil clínico. Nome e telefone vêm do contato.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, Link, router, useForm } from '@inertiajs/react';
import { useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { Plus, Search } from 'lucide-react';
import type { ColumnDef } from '@tanstack/react-table';
import DataTable from '@/Components/shared/DataTable';
import Paginas, { type PaginaAtual } from '@/Components/shared/Paginas';
import LinkDoPaciente from '@/Components/shared/LinkDoPaciente';
import FisioAreaHeader from '../_components/FisioAreaHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { useConfirmarAcao } from '@/Hooks/useConfirmarAcao';
import { Skeleton } from '@/Components/ui/skeleton';
import PerfilClinicoCampos, { type PerfilClinico } from '../_components/PerfilClinicoCampos';
import OrigemContato, { type NovoContato, type Origem } from './_components/OrigemContato';
import { limparObjetivos, rotuloCondicao } from '../_components/condicoes';
import FiltroResponsavel from '../_components/FiltroResponsavel';
import type { Profissional } from '../_components/ResponsavelPaciente';
import { faltaParaCadastrar } from '../_components/novoPaciente';

interface Paciente {
  id: number;
  nome: string | null;
  telefone: string | null;
  main_complaint: string | null;
  sessions_per_week: number;
  condition_flags: string[];
  responsavel: { id: number; nome: string } | null;
}
interface Props {
  filtros: { q: string; responsavel: string };
  condicoes: string[];
  pode_editar: boolean;
  pacientes?: Paciente[];
  paginacao?: PaginaAtual;
  profissionais?: Profissional[];
  /** US-FISIO-025: uso do plano grátis; null fora dele. */
  plano_gratis?: { limite: number; ativos: number } | null;
  /** Dossiê do paciente (LinhaCuidado · ADR 0466 lote N3) liberado para este usuário. */
  dossie?: boolean;
}

// Colunas do PT-01 (Lista): a tabela do DS (`shared/DataTable`), não uma `<ul>` montada à mão.
// O nome é um link de verdade (abre em nova aba, Enter pelo teclado); a linha não vira botão.
const COLUNAS: ColumnDef<Paciente, unknown>[] = [
  {
    id: 'nome',
    accessorFn: (p) => p.nome ?? '',
    header: 'Paciente',
    cell: ({ row: { original: p } }) => (
      <>
        <LinkDoPaciente id={p.id} padrao={`/fisio/pacientes/${p.id}`} className="block font-medium hover:underline">
          {p.nome ?? 'Contato sem nome'}
        </LinkDoPaciente>
        <span className="block truncate text-xs text-muted-foreground">{p.main_complaint || 'Sem queixa registrada'}</span>
      </>
    ),
  },
  {
    id: 'condicoes',
    accessorFn: (p) => p.condition_flags.join(', '),
    header: 'Condições',
    cell: ({ row: { original: p } }) => (
      <span className="flex flex-wrap gap-1">
        {p.condition_flags.map((c) => <Badge key={c} variant="outline">{rotuloCondicao(c)}</Badge>)}
      </span>
    ),
  },
  {
    id: 'responsavel',
    accessorFn: (p) => p.responsavel?.nome ?? '',
    header: 'Responsável',
    cell: ({ row: { original: p } }) => (
      <span data-contract="fisio-paciente-responsavel">{p.responsavel?.nome ?? 'sem responsável'}</span>
    ),
  },
  {
    id: 'sessoes',
    accessorFn: (p) => p.sessions_per_week,
    header: 'Por semana',
    meta: { align: 'right' },
    cell: ({ row: { original: p } }) => `${p.sessions_per_week}×`,
  },
];

// Coluna do Dossiê do paciente (ADR 0466 lote N3): só quando o LinhaCuidado está liberado.
const COLUNA_DOSSIE: ColumnDef<Paciente, unknown> = {
  id: 'dossie',
  header: 'Dossiê',
  enableSorting: false,
  cell: ({ row: { original: p } }) => (
    <Link href={`/linha-cuidado/pacientes/${p.id}`} className="text-sm font-medium text-primary hover:underline" data-contract="fisio-paciente-dossie">
      Dossiê
    </Link>
  ),
};

function Lista({ pacientes, q, dossie }: { pacientes: Paciente[]; q: string; dossie: boolean }) {
  return (
    <div data-contract="fisio-pacientes-lista">
      <DataTable<Paciente>
        columns={dossie ? [...COLUNAS, COLUNA_DOSSIE] : COLUNAS}
        data={pacientes}
        caption="Pacientes"
        rowKey={(p) => p.id}
        emptyMessage={q ? `Nenhum paciente ativo com "${q}" no nome.` : 'Nenhum paciente cadastrado ainda.'}
      />
    </div>
  );
}

function NovoPaciente({ condicoes, onClose }: { condicoes: string[]; onClose: () => void }) {
  const [origem, setOrigem] = useState<Origem>('existente');
  const form = useForm<PerfilClinico & { contact_id: number | null; novo_contato: NovoContato }>({
    contact_id: null, novo_contato: { nome: '', telefone: '' },
    main_complaint: '', goals: [], sessions_per_week: 3, condition_flags: [],
  });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.transform((d) => ({
      ...d,
      contact_id: origem === 'existente' ? d.contact_id : null,
      novo_contato: origem === 'novo' ? d.novo_contato : null,
      goals: limparObjetivos(d.goals),
    }));
    form.post('/fisio/pacientes', { onSuccess: onClose });
  };
  // Diz o que falta em vez de só deixar o botão cinza (UC-FPI-21); o botão segue a mesma regra.
  const falta = faltaParaCadastrar(origem, form.data.contact_id, form.data.novo_contato.nome, form.data.novo_contato.telefone);
  const pronto = falta === null;
  // Fechar com dados digitados pede confirmação antes de descartar.
  const { pedir, dialogo } = useConfirmarAcao();
  const fechar = () => {
    if (!form.isDirty) { onClose(); return; }
    pedir({
      titulo: 'Descartar o cadastro?',
      descricao: 'O paciente ainda não foi cadastrado. Se fechar agora, o que você preencheu se perde.',
      rotuloConfirmar: 'Descartar',
      perigo: true,
      onConfirmar: onClose,
    });
  };

  return (
    <>
    {dialogo}
    <Sheet open onOpenChange={(aberto) => !aberto && fechar()}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-lg">
        <form onSubmit={enviar} className="flex flex-col gap-4">
          <SheetHeader>
            <SheetTitle>Novo paciente</SheetTitle>
            <SheetDescription>Escolha o contato ou cadastre um novo. Nome e telefone ficam no cadastro do contato.</SheetDescription>
          </SheetHeader>
          <Secao titulo="1 · Contato">
            <OrigemContato
              origem={origem}
              onOrigem={setOrigem}
              contatoId={form.data.contact_id}
              onContato={(c) => form.setData('contact_id', c?.id ?? null)}
              novo={form.data.novo_contato}
              onNovo={(n) => form.setData('novo_contato', n)}
              erros={form.errors as Record<string, string>}
            />
          </Secao>
          <Secao titulo="2 · Primeiro atendimento">
            <PerfilClinicoCampos
              dados={form.data}
              condicoes={condicoes}
              erros={form.errors as Record<string, string>}
              onChange={(campo, valor) => form.setData(campo, valor as never)}
            />
          </Secao>
          <SheetFooter className="flex-col items-stretch gap-2">
            {falta && <p id="novo-paciente-falta" className="text-sm text-muted-foreground" data-contract="fisio-novo-paciente-falta">{falta}</p>}
            <Button type="submit" disabled={form.processing || !pronto} aria-describedby={falta ? 'novo-paciente-falta' : undefined}>Cadastrar paciente</Button>
          </SheetFooter>
        </form>
      </SheetContent>
    </Sheet>
    </>
  );
}

// Bloco numerado do cadastro (canvas Prescreve Pro · PacienteNovo): 12px/600 caixa-alta, borda r12 (rounded-lg = 12px no DS), 16px.
function Secao({ titulo, children }: { titulo: string; children: ReactNode }) {
  return (
    <section className="mx-4 flex flex-col gap-3 rounded-lg border border-border p-4">
      <h3 className="text-xs font-semibold uppercase tracking-[0.04em] text-muted-foreground">{titulo}</h3>
      {children}
    </section>
  );
}

export default function PacientesIndex({ filtros, condicoes, pode_editar, pacientes, paginacao, profissionais, plano_gratis, dossie }: Props) {
  const noLimite = plano_gratis != null && plano_gratis.ativos >= plano_gratis.limite;
  const [q, setQ] = useState(filtros.q);
  // ?novo=1 vem do atalho "Novo paciente" do menu do Fisio (primary do DataController).
  const [criando, setCriando] = useState(() => typeof window !== 'undefined' && new URLSearchParams(window.location.search).has('novo'));
  const visitar = (busca: string, responsavel: string) =>
    router.get('/fisio/pacientes', { ...(busca ? { q: busca } : {}), ...(responsavel ? { responsavel } : {}) }, { preserveState: true, replace: true });
  const buscar = (e: FormEvent) => {
    e.preventDefault();
    visitar(q, filtros.responsavel);
  };
  // Busca ao digitar (350 ms depois da última tecla), mantendo ?q= na URL; Enter e o botão seguem valendo.
  const primeira = useRef(true);
  useEffect(() => {
    if (primeira.current) { primeira.current = false; return; }
    if (q.trim() === filtros.q) return;
    const t = window.setTimeout(() => visitar(q.trim(), filtros.responsavel), 350);
    return () => window.clearTimeout(t);
  }, [q]); // eslint-disable-line react-hooks/exhaustive-deps

  return (
    <div data-screen-label="Fisio · Pacientes">
      <FisioAreaHeader
        title="Pacientes"
        actions={pode_editar ? <Button disabled={noLimite} aria-describedby={noLimite ? 'fisio-plano-aviso' : undefined} title={noLimite ? 'Limite do plano grátis atingido' : undefined} onClick={() => setCriando(true)}><Plus className="size-4" aria-hidden="true" /> Novo paciente</Button> : undefined}
      />
      <div className="flex flex-col gap-4 p-4">
        {plano_gratis && (
          <p id="fisio-plano-aviso" data-contract="fisio-plano-gratis" className={`rounded-lg border p-3 text-sm ${noLimite ? 'border-warning/40 bg-warning/10' : 'border-border bg-muted/40 text-muted-foreground'}`}>
            Plano grátis: <strong className="tabular-nums">{plano_gratis.ativos} de {plano_gratis.limite}</strong> pacientes ativos.
            {noLimite ? ' Para cadastrar mais, passe para o plano Profissional.' : ' O lembrete diário sai pelo seu próprio WhatsApp.'}
          </p>
        )}
        <form onSubmit={buscar} className="flex max-w-md gap-2" role="search">
          <Input aria-label="Buscar paciente pelo nome" placeholder="Buscar pelo nome" value={q} onChange={(e) => setQ(e.target.value)} />
          <Button type="submit" variant="outline"><Search className="size-4" aria-hidden="true" /> Buscar</Button>
        </form>
        <Deferred data="profissionais" fallback={null}>
          <FiltroResponsavel valor={filtros.responsavel} profissionais={profissionais ?? []} onChange={(v) => visitar(filtros.q, v)} />
        </Deferred>
        <Deferred data="pacientes" fallback={<Skeleton className="h-40 w-full" />}>
          <Lista pacientes={pacientes ?? []} q={filtros.q} dossie={dossie ?? false} />
          <Paginas de={paginacao} rotulo="pacientes" />
        </Deferred>
      </div>
      {criando && <NovoPaciente condicoes={condicoes} onClose={() => setCriando(false)} />}
    </div>
  );
}

PacientesIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
