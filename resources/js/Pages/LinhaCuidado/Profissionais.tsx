// @memcofre
//   tela: /linha-cuidado/profissionais
//   module: LinhaCuidado
//   stories: US-LC-016, US-LC-017 (UC-LCPR-00..05)
//   permissao: linhacuidado.profissionais (no pacote linhacuidado_module)
//
// Profissionais da associação (PT-01 · ADR 0472). Duas listas: o registro de cada profissional no
// conselho, com a conferência na consulta pública (sem ela, o profissional lê e não escreve), e os
// profissionais de outras associações convidados para atender aqui (um login, várias associações).
// Layout só por primitivos (Stack/Inline — ADR 0253).
import AppShellV2 from '@/Layouts/AppShellV2';
import { router, useForm } from '@inertiajs/react';
import { useMemo, useState, type FormEvent, type ReactNode } from 'react';
import { ExternalLink, Plus, Search, UserPlus } from 'lucide-react';
import type { ColumnDef } from '@tanstack/react-table';
import DataTable from '@/Components/shared/DataTable';
import { PageHeader } from '@/Components/PageHeader';
import { Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { dataBR, type Variante } from './_components/tipos';

interface Registro {
  id: number;
  profissional: string;
  conselho: string;
  numero: string;
  uf: string;
  situacao: string;
  situacao_rotulo: string;
  conferido_em: string | null;
  fonte: string | null;
  via: string | null;
  escreve: boolean;
}

interface Vinculo {
  id: number;
  profissional: string;
  usuario_id: number;
  situacao: 'convidado' | 'ativo' | 'removido';
  desde: string | null;
}

interface Props {
  registros: Registro[];
  vinculos: Vinculo[];
  usuarios: { id: number; nome: string }[];
  conselhos: string[];
  situacoes: { valor: string; rotulo: string }[];
  consultas_publicas: Record<string, string>;
}

const VARIANTE_SITUACAO: Record<string, Variante> = {
  pendente: 'warning',
  ativo: 'success',
  suspenso: 'danger',
  cancelado: 'danger',
  nao_encontrado: 'danger',
};

const ROTULO_VINCULO: Record<Vinculo['situacao'], string> = { convidado: 'Convidado', ativo: 'Atendendo', removido: 'Removido' };
const VARIANTE_VINCULO: Record<Vinculo['situacao'], Variante> = { convidado: 'info', ativo: 'success', removido: 'neutral' };

function Erro({ msg }: { msg?: string }) {
  return msg ? <p className="text-xs text-destructive">{msg}</p> : null;
}

function Campo({ id, rotulo, erro, children }: { id: string; rotulo: string; erro?: string; children: ReactNode }) {
  return (
    <Stack gap={1}>
      <Label htmlFor={id}>{rotulo}</Label>
      {children}
      <Erro msg={erro} />
    </Stack>
  );
}

function Gaveta({ titulo, descricao, onClose, children }: { titulo: string; descricao: string; onClose: () => void; children: ReactNode }) {
  return (
    <Sheet open onOpenChange={(o) => !o && onClose()}>
      <SheetContent className="overflow-y-auto sm:max-w-lg">
        <SheetHeader>
          <SheetTitle>{titulo}</SheetTitle>
          <SheetDescription>{descricao}</SheetDescription>
        </SheetHeader>
        {children}
      </SheetContent>
    </Sheet>
  );
}

function Convidar({ onClose }: { onClose: () => void }) {
  const form = useForm({ login: '' });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post('/linha-cuidado/profissionais/vinculos', { onSuccess: onClose });
  };
  return (
    <Gaveta titulo="Convidar profissional de outra associação" descricao="Ele continua entrando com o login de sempre e escolhe esta associação no seletor de empresa. Aqui ele ganha um usuário novo, sem acesso a conta de ninguém." onClose={onClose}>
      <Stack gap={4} className="px-4" asChild>
        <form onSubmit={enviar}>
          <Campo id="lcpr-login" rotulo="Usuário do profissional (o login dele)" erro={form.errors.login}>
            <Input id="lcpr-login" autoComplete="off" value={form.data.login} onChange={(e) => form.setData('login', e.target.value)} />
          </Campo>
          <Inline justify="end">
            <Button type="submit" disabled={form.processing || form.data.login.trim() === ''}>Convidar</Button>
          </Inline>
        </form>
      </Stack>
    </Gaveta>
  );
}
function NovoRegistro({ usuarios, conselhos, onClose }: { usuarios: Props['usuarios']; conselhos: string[]; onClose: () => void }) {
  const form = useForm({ user_id: '', conselho: '', numero: '', uf: '' });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post('/linha-cuidado/profissionais/registros', { onSuccess: onClose });
  };
  return (
    <Gaveta titulo="Registro no conselho" descricao="Depois de cadastrar, confira na consulta pública do conselho. Sem conferência, o profissional lê e não escreve no prontuário." onClose={onClose}>
      <Stack gap={4} className="px-4" asChild>
        <form onSubmit={enviar}>
          <Campo id="lcpr-user" rotulo="Profissional" erro={form.errors.user_id}>
            <Select value={form.data.user_id} onValueChange={(v) => form.setData('user_id', v)}>
              <SelectTrigger id="lcpr-user"><SelectValue placeholder="Escolha o usuário" /></SelectTrigger>
              <SelectContent>
                {usuarios.map((u) => <SelectItem key={u.id} value={String(u.id)}>{u.nome}</SelectItem>)}
              </SelectContent>
            </Select>
          </Campo>
          <Campo id="lcpr-conselho" rotulo="Conselho" erro={form.errors.conselho}>
            <Select value={form.data.conselho} onValueChange={(v) => form.setData('conselho', v)}>
              <SelectTrigger id="lcpr-conselho"><SelectValue placeholder="Escolha o conselho" /></SelectTrigger>
              <SelectContent>
                {conselhos.map((c) => <SelectItem key={c} value={c}>{c}</SelectItem>)}
              </SelectContent>
            </Select>
          </Campo>
          <Inline gap={3}>
            <Campo id="lcpr-numero" rotulo="Número do registro" erro={form.errors.numero}>
              <Input id="lcpr-numero" value={form.data.numero} onChange={(e) => form.setData('numero', e.target.value)} />
            </Campo>
            <Campo id="lcpr-uf" rotulo="UF" erro={form.errors.uf}>
              <Input id="lcpr-uf" className="w-20" maxLength={2} value={form.data.uf} onChange={(e) => form.setData('uf', e.target.value.toUpperCase())} />
            </Campo>
          </Inline>
          <Inline justify="end">
            <Button type="submit" disabled={form.processing}>Cadastrar</Button>
          </Inline>
        </form>
      </Stack>
    </Gaveta>
  );
}

function Conferencia({ registro, situacoes, consulta, onClose }: { registro: Registro; situacoes: Props['situacoes']; consulta?: string; onClose: () => void }) {
  const form = useForm({ situacao: '', fonte: consulta ?? '' });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/linha-cuidado/profissionais/registros/${registro.id}/conferencia`, { onSuccess: onClose });
  };
  return (
    <Gaveta titulo={`Conferir ${registro.conselho} ${registro.numero}/${registro.uf}`} descricao={`${registro.profissional}. Abra a consulta pública, procure o registro e anote a situação encontrada.`} onClose={onClose}>
      <Stack gap={4} className="px-4" asChild>
        <form onSubmit={enviar}>
          {consulta && (
            <a className="inline-flex items-center gap-1 text-sm text-primary underline" href={consulta} target="_blank" rel="noreferrer noopener">
              <ExternalLink className="size-4" aria-hidden="true" /> Abrir a consulta pública do {registro.conselho}
            </a>
          )}
          <Campo id="lcpr-situacao" rotulo="Situação encontrada" erro={form.errors.situacao}>
            <Select value={form.data.situacao} onValueChange={(v) => form.setData('situacao', v)}>
              <SelectTrigger id="lcpr-situacao"><SelectValue placeholder="Escolha a situação" /></SelectTrigger>
              <SelectContent>
                {situacoes.map((s) => <SelectItem key={s.valor} value={s.valor}>{s.rotulo}</SelectItem>)}
              </SelectContent>
            </Select>
          </Campo>
          <Campo id="lcpr-fonte" rotulo="Endereço da consulta usada" erro={form.errors.fonte}>
            <Input id="lcpr-fonte" type="url" value={form.data.fonte} onChange={(e) => form.setData('fonte', e.target.value)} />
          </Campo>
          <Inline justify="end">
            <Button type="submit" disabled={form.processing || form.data.situacao === ''}>Registrar conferência</Button>
          </Inline>
        </form>
      </Stack>
    </Gaveta>
  );
}
export default function LinhaCuidadoProfissionais({ registros, vinculos, usuarios, conselhos, situacoes, consultas_publicas }: Props) {
  const [q, setQ] = useState('');
  const [gaveta, setGaveta] = useState<'convidar' | 'registro' | null>(null);
  const [conferindo, setConferindo] = useState<Registro | null>(null);

  const termo = q.trim().toLowerCase();
  const registrosFiltrados = useMemo(() => registros.filter((r) => termo === '' || r.profissional.toLowerCase().includes(termo)), [registros, termo]);
  const vinculosFiltrados = useMemo(() => vinculos.filter((v) => termo === '' || v.profissional.toLowerCase().includes(termo)), [vinculos, termo]);

  const colunasRegistros: ColumnDef<Registro, unknown>[] = [
    { id: 'profissional', accessorFn: (r) => r.profissional, header: 'Profissional', cell: ({ row: { original: r } }) => <span className="font-medium">{r.profissional}</span> },
    { id: 'registro', accessorFn: (r) => `${r.conselho} ${r.numero}/${r.uf}`, header: 'Registro', cell: ({ row: { original: r } }) => <span className="font-mono tabular-nums">{`${r.conselho} ${r.numero}/${r.uf}`}</span> },
    { id: 'situacao', accessorFn: (r) => r.situacao, header: 'Situação', cell: ({ row: { original: r } }) => <Badge variant={VARIANTE_SITUACAO[r.situacao] ?? 'neutral'}>{r.situacao_rotulo}</Badge> },
    { id: 'conferido', accessorFn: (r) => r.conferido_em ?? '', header: 'Conferido em', cell: ({ row: { original: r } }) => (r.conferido_em ? <span className="font-mono tabular-nums">{dataBR(r.conferido_em)}</span> : 'não conferido') },
    { id: 'escreve', accessorFn: (r) => (r.escreve ? 1 : 0), header: 'Escreve no prontuário', cell: ({ row: { original: r } }) => (r.escreve ? 'Sim' : 'Não, só lê') },
    { id: 'acoes', header: '', cell: ({ row: { original: r } }) => <Button size="sm" variant="outline" onClick={() => setConferindo(r)}>Conferir</Button> },
  ];

  const colunasVinculos: ColumnDef<Vinculo, unknown>[] = [
    { id: 'profissional', accessorFn: (v) => v.profissional, header: 'Profissional de outra associação', cell: ({ row: { original: v } }) => <span className="font-medium">{v.profissional}</span> },
    { id: 'situacao', accessorFn: (v) => v.situacao, header: 'Situação', cell: ({ row: { original: v } }) => <Badge variant={VARIANTE_VINCULO[v.situacao]}>{ROTULO_VINCULO[v.situacao]}</Badge> },
    { id: 'desde', accessorFn: (v) => v.desde ?? '', header: 'Desde', cell: ({ row: { original: v } }) => (v.desde ? <span className="font-mono tabular-nums">{dataBR(v.desde)}</span> : '') },
    {
      id: 'acoes',
      header: '',
      cell: ({ row: { original: v } }) =>
        v.situacao === 'removido' ? null : (
          <Button size="sm" variant="outline" onClick={() => router.post(`/linha-cuidado/profissionais/vinculos/${v.id}/remocao`)}>Remover acesso</Button>
        ),
    },
  ];

  const buscar = (e: FormEvent) => e.preventDefault();

  return (
    <div data-screen-label="Profissionais da associação">
      <div data-contract="cabecalho">
        <PageHeader
          title="Profissionais"
          subtitle="Registro no conselho conferido e profissionais de outras associações que atendem aqui"
          actions={
            <Inline gap={2}>
              <Button variant="outline" onClick={() => setGaveta('convidar')}><UserPlus className="size-4" aria-hidden="true" /> Convidar profissional</Button>
              <Button onClick={() => setGaveta('registro')}><Plus className="size-4" aria-hidden="true" /> Registro no conselho</Button>
            </Inline>
          }
        />
      </div>
      <Stack gap={4} className="p-4">
        <div data-contract="filtros">
          <Inline gap={2} className="max-w-md" asChild>
            <form onSubmit={buscar} role="search">
              <Input aria-label="Buscar profissional" placeholder="Nome do profissional" value={q} onChange={(e) => setQ(e.target.value)} />
              <Button type="submit" variant="outline"><Search className="size-4" aria-hidden="true" /> Buscar</Button>
            </form>
          </Inline>
        </div>
        <div data-contract="lista">
          <Stack gap={6}>
            <DataTable<Registro>
              columns={colunasRegistros}
              data={registrosFiltrados}
              caption="Registro no conselho"
              rowKey={(r) => r.id}
              emptyMessage="Nenhum registro de conselho cadastrado. Sem registro conferido, o profissional lê e não escreve no prontuário."
            />
            <DataTable<Vinculo>
              columns={colunasVinculos}
              data={vinculosFiltrados}
              caption="Profissionais de outras associações"
              rowKey={(v) => v.id}
              emptyMessage="Nenhum profissional de outra associação convidado."
            />
          </Stack>
        </div>
      </Stack>
      {gaveta === 'convidar' && <Convidar onClose={() => setGaveta(null)} />}
      {gaveta === 'registro' && <NovoRegistro usuarios={usuarios} conselhos={conselhos} onClose={() => setGaveta(null)} />}
      {conferindo && (
        <Conferencia registro={conferindo} situacoes={situacoes} consulta={consultas_publicas[conferindo.conselho]} onClose={() => setConferindo(null)} />
      )}
    </div>
  );
}

LinhaCuidadoProfissionais.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;