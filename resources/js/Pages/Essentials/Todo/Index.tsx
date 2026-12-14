// @docvault
//   tela: /essentials/todo
//   module: Essentials
//   status: implementada
//   stories: US-ESSE-001
//   rules: R-ESSE-001
//   adrs: ui/0001
//   tests: Modules/Essentials/Tests/Feature/TodoTest

import AppShellV2 from '@/Layouts/AppShellV2';
import EssentialsFalhaDeCarga from '../_components/EssentialsFalhaDeCarga';
import { Deferred, Link, router, useForm } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { toast } from 'sonner';
import { Skeleton } from '@/Components/ui/skeleton';
import {
  ArrowRight,
  ClipboardList,
  Flag,
  Inbox,
  Pencil,
  Plus,
  Search,
  Trash2,
} from 'lucide-react';
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from '@/Components/ui/alert-dialog';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/Components/ui/dialog';
import { Inline } from '@/Components/layout';
import { PageHeader } from '@/Components/PageHeader';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/Components/ui/select';

interface TodoRow {
  id: number;
  task_id: string | null;
  task: string;
  status: string | null;
  priority: string | null;
  date: string | null;
  end_date: string | null;
  estimated_hours: string | null;
  assigned_by: string | null;
  users: Array<{ id: number; name: string }>;
  created_at_human: string | null;
  created_by: number | null;
}

interface Paginated {
  data: TodoRow[];
  total: number;
  current_page: number;
  last_page: number;
  links: Array<{ url: string | null; label: string; active: boolean }>;
}

interface Option { value: string; label: string; }
interface UserOption { id: number; label: string; }

interface Filters {
  q: string | null;
  ordem: string | null;
  status: string | null;
  priority: string | null;
  user_id: number | null;
  start_date: string | null;
  end_date: string | null;
}

interface Props {
  // todos e assignableUsers vêm via Inertia::defer — undefined no first render
  todos?: Paginated;
  filtros: Filters;
  assignableUsers?: UserOption[];
  statuses: Option[];
  priorities: Option[];
  can: { add: boolean; edit: boolean; delete: boolean; assign: boolean };
}

// Estado e prioridade pelas variantes de ESTADO do DS (par soft tokenizado + dot, AP7 do
// PRE-MERGE-UI) — sem cor crua amber/sky/emerald/rose por tela.
type TomBadge = 'warning' | 'info' | 'danger' | 'success' | 'neutral';
const statusTone: Record<string, TomBadge> = {
  new: 'warning',
  in_progress: 'info',
  on_hold: 'danger',
  completed: 'success',
};

const priorityTone: Record<string, TomBadge> = {
  low: 'neutral',
  medium: 'info',
  high: 'warning',
  urgent: 'danger',
};

export default function TodoIndex({
  todos,
  filtros,
  assignableUsers,
  statuses,
  priorities,
  can,
}: Props) {
  const rows = todos?.data ?? [];
  const users = assignableUsers ?? [];
  const [deleteTarget, setDeleteTarget] = useState<TodoRow | null>(null);
  const [statusTarget, setStatusTarget] = useState<TodoRow | null>(null);
  const [busca, setBusca] = useState(filtros.q ?? '');
  const campoBusca = useRef<HTMLInputElement>(null);

  const statusForm = useForm({
    only_status: true as boolean,
    status: '' as string,
  });

  const setFilter = useCallback((key: keyof Filters, value: string | number | null) => {
    // D-14: partial reload — só re-busca o que muda com filtro. `assignableUsers`
    // é defer por business no controller: fora do only:, nem roda a query.
    router.get(
      '/essentials/todo',
      {
        ...filtros,
        [key]: value === 'ALL' || value === '' || value === null ? undefined : value,
      },
      {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        only: ['todos', 'filtros'],
      }
    );
  }, [filtros]);

  // A busca do protótipo vai ao SERVIDOR: a lista é paginada (25/pág), então
  // filtrar só a página carregada mostraria "nada encontrado" com resultado na 2.
  useEffect(() => {
    if (busca === (filtros.q ?? '')) return;
    const t = setTimeout(() => setFilter('q', busca || null), 350);
    return () => clearTimeout(t);
  }, [busca, filtros.q, setFilter]);

  // Atalhos do protótipo (`/` busca, `n` novo). Não disparam com foco num campo.
  useEffect(() => {
    const emCampo = (alvo: EventTarget | null) => {
      const el = alvo as HTMLElement | null;
      return !!el && (el.tagName === 'INPUT' || el.tagName === 'TEXTAREA' || el.isContentEditable);
    };
    const onKey = (e: KeyboardEvent) => {
      if (emCampo(e.target) || e.metaKey || e.ctrlKey || e.altKey) return;
      if (e.key === '/') { e.preventDefault(); campoBusca.current?.focus(); }
      if (e.key === 'n' && can.add) { e.preventDefault(); router.visit('/essentials/todo/create'); }
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [can.add]);

  const clearFilters = () => {
    setBusca('');
    // D-14: partial reload — só re-busca o que muda com filtro.
    router.get('/essentials/todo', {}, { preserveScroll: true, only: ['todos', 'filtros'] });
  };

  const openStatus = (row: TodoRow) => {
    statusForm.setData({ only_status: true, status: row.status ?? 'new' });
    setStatusTarget(row);
  };

  const submitStatus = (e: FormEvent) => {
    e.preventDefault();
    if (!statusTarget) return;
    statusForm.put(`/essentials/todo/${statusTarget.id}`, {
      preserveScroll: true,
      onSuccess: () => {
        toast.success('Status atualizado.');
        setStatusTarget(null);
      },
      onError: () => toast.error('Falha ao atualizar status.'),
    });
  };

  const confirmDelete = () => {
    if (!deleteTarget) return;
    router.delete(`/essentials/todo/${deleteTarget.id}`, {
      preserveScroll: true,
      onSuccess: () => {
        toast.success('Tarefa removida.');
        setDeleteTarget(null);
      },
      onError: () => toast.error('Falha ao remover.'),
    });
  };

  // `atrasada` do protótipo (essenciais-extras.jsx:14): sem prazo ou concluída, nunca atrasa.
  const estaAtrasada = (t: TodoRow) =>
    t.status !== 'completed' && !!t.end_date && new Date(t.end_date.replace(' ', 'T')) < new Date();

  const activeFilters =
    !!filtros.q ||
    !!filtros.status ||
    !!filtros.priority ||
    !!filtros.user_id ||
    !!filtros.start_date ||
    !!filtros.end_date;

  const labelFor = (opts: Option[], value: string | null) =>
    value ? opts.find((o) => o.value === value)?.label ?? value : '—';

  return (
    <>
      <div className="mx-auto max-w-7xl p-6 space-y-4">
        <PageHeader
          leading={<ClipboardList size={18} aria-hidden />}
          title="Tarefas"
          subtitle="Organize e acompanhe tarefas atribuídas a você ou à equipe"
          actions={
            can.add ? (
              <Button asChild title="Nova tarefa (n)" aria-keyshortcuts="n">
                <Link href="/essentials/todo/create">
                  <Plus size={14} aria-hidden /> Adicionar
                  <kbd className="ml-1 hidden rounded border border-current/30 px-1 text-[10px] opacity-70 sm:inline">N</kbd>
                </Link>
              </Button>
            ) : undefined
          }
        />

        {/* ── toolbar (contrato: `toolbar`) — o protótipo põe busca, recortes e a ação
             numa linha só (hrm-toolbar, essenciais-page.jsx:165-181); o card de filtros
             em grid que estava aqui não existe no protótipo. ── */}
        <Card>
          <CardContent className="py-3" data-contract="toolbar">
            <Inline gap={2} align="center" wrap>
              <div className="relative min-w-56 flex-1">
                <Search size={14} aria-hidden="true" className="absolute left-2.5 top-1/2 -translate-y-1/2 text-muted-foreground" />
                <Input
                  ref={campoBusca}
                  value={busca}
                  onChange={(e) => setBusca(e.target.value)}
                  placeholder="Buscar tarefa ou ID"
                  aria-label="Buscar tarefa ou ID"
                  className="pl-8"
                />
              </div>

              <Select value={filtros.status ?? 'ALL'} onValueChange={(v) => setFilter('status', v)}>
                <SelectTrigger className="w-44" aria-label="Situação"><SelectValue /></SelectTrigger>
                <SelectContent>
                  <SelectItem value="ALL">Situação: todas</SelectItem>
                  {statuses.map((s) => (
                    <SelectItem key={s.value} value={s.value}>{s.label}</SelectItem>
                  ))}
                </SelectContent>
              </Select>

              <Select value={filtros.priority ?? 'ALL'} onValueChange={(v) => setFilter('priority', v)}>
                <SelectTrigger className="w-44" aria-label="Prioridade"><SelectValue /></SelectTrigger>
                <SelectContent>
                  <SelectItem value="ALL">Prioridade: todas</SelectItem>
                  {priorities.map((pr) => (
                    <SelectItem key={pr.value} value={pr.value}>{pr.label}</SelectItem>
                  ))}
                </SelectContent>
              </Select>

              {/* Esconder é conveniência: quem recorta de verdade é o controller. */}
              {can.assign && users.length > 0 && (
                <Select
                  value={filtros.user_id ? String(filtros.user_id) : 'ALL'}
                  onValueChange={(v) => setFilter('user_id', v === 'ALL' ? null : Number(v))}
                >
                  <SelectTrigger className="w-48" aria-label="Atribuído a"><SelectValue /></SelectTrigger>
                  <SelectContent>
                    <SelectItem value="ALL">Atribuído a: todos</SelectItem>
                    {users.map((u) => (
                      <SelectItem key={u.id} value={String(u.id)}>{u.label}</SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              )}

              <span className="ml-auto hidden items-center gap-2 text-xs text-muted-foreground lg:inline-flex">
                <kbd className="rounded border border-border px-1.5 py-0.5">/</kbd> buscar
                {can.add && (<><kbd className="rounded border border-border px-1.5 py-0.5">n</kbd> novo</>)}
              </span>
            </Inline>
          </CardContent>
        </Card>

        {/* ── 2ª toolbar (contrato: `filtros-periodo`) — essenciais-page.jsx:182-196 ── */}
        <Card>
          <CardContent className="py-3" data-contract="filtros-periodo">
            <Inline gap={2} align="center" wrap>
              <span className="text-xs text-muted-foreground">Período de início</span>
              <Input
                type="date"
                className="w-40"
                value={filtros.start_date ?? ''}
                aria-label="De"
                onChange={(e) => setFilter('start_date', e.target.value || null)}
              />
              <span className="text-xs text-muted-foreground">até</span>
              <Input
                type="date"
                className="w-40"
                value={filtros.end_date ?? ''}
                aria-label="Até"
                onChange={(e) => setFilter('end_date', e.target.value || null)}
              />
              {(filtros.start_date || filtros.end_date) && (
                <Button
                  variant="ghost"
                  size="sm"
                  onClick={() => router.get('/essentials/todo',
                    { ...filtros, start_date: undefined, end_date: undefined },
                    { preserveScroll: true, replace: true, only: ['todos', 'filtros'] })}
                >
                  Limpar período
                </Button>
              )}

              <Select
                value={filtros.ordem ?? 'recentes'}
                onValueChange={(v) => setFilter('ordem', v === 'recentes' ? null : v)}
              >
                <SelectTrigger className="ml-auto w-52" aria-label="Ordenar por"><SelectValue /></SelectTrigger>
                <SelectContent>
                  <SelectItem value="recentes">Mais recentes</SelectItem>
                  <SelectItem value="prazo">Prazo mais próximo</SelectItem>
                  <SelectItem value="prioridade">Prioridade</SelectItem>
                  <SelectItem value="horas">Maior esforço</SelectItem>
                </SelectContent>
              </Select>

              {activeFilters && (
                <Button variant="ghost" size="sm" onClick={clearFilters}>Limpar tudo</Button>
              )}
            </Inline>
          </CardContent>
        </Card>

        <EssentialsFalhaDeCarga titulo="Não foi possível carregar as tarefas." data="todos" fallback={<Skeleton className="h-64 w-full" />}>
        <Deferred data="todos" fallback={<Skeleton className="h-64 w-full" />}>
        <Card>
          <CardContent className="p-0">
            {rows.length === 0 ? (
              // Dois estados, não um: o protótipo distingue "primeira vez" de "filtro sem
              // resultado" (essenciais-page.jsx:200-207). O vivo mostrava a frase de filtro
              // mesmo em lista que nunca teve tarefa.
              <div className="p-12 text-center" data-contract="vazio">
                <Inbox size={32} aria-hidden="true" className="mx-auto mb-2 opacity-50" />
                <p className="text-sm font-medium">
                  {activeFilters ? 'Nada com esses filtros' : 'Nenhuma tarefa por aqui'}
                </p>
                <p className="mt-1 text-sm text-muted-foreground">
                  {activeFilters
                    ? 'Combinação de responsável, prioridade, situação e período sem resultado. Limpe um filtro pra ver mais.'
                    : 'A lista de afazeres é do escritório inteiro: quem atribui usa a permissão essentials.assign_todos; quem só executa vê as suas. Crie a primeira em Adicionar.'}
                </p>
                {activeFilters ? (
                  <Button variant="outline" size="sm" className="mt-4" onClick={clearFilters}>
                    Limpar busca e filtros
                  </Button>
                ) : can.add ? (
                  <Button size="sm" className="mt-4" asChild>
                    <Link href="/essentials/todo/create">
                      <Plus size={14} className="mr-1.5" /> Adicionar
                    </Link>
                  </Button>
                ) : null}
              </div>
            ) : (
              <div className="overflow-x-auto" data-contract="tabela">
                <table className="w-full text-sm">
                  <caption className="sr-only">Tarefas, com situação, prioridade, datas e responsáveis</caption>
                  <thead className="border-b border-border bg-muted/30 text-xs text-muted-foreground">
                    <tr>
                      <th className="text-left p-3 font-medium" scope="col">Criado em</th>
                      <th className="text-left p-3 font-medium" scope="col">ID da tarefa</th>
                      <th className="text-left p-3 font-medium" scope="col">Tarefa</th>
                      <th className="text-left p-3 font-medium" scope="col">Situação</th>
                      <th className="text-left p-3 font-medium" scope="col">Prioridade</th>
                      <th className="text-left p-3 font-medium" scope="col">Início</th>
                      <th className="text-left p-3 font-medium" scope="col">Fim</th>
                      <th className="text-right p-3 font-medium" scope="col">Horas est.</th>
                      <th className="text-left p-3 font-medium" scope="col">Atribuído por</th>
                      <th className="text-left p-3 font-medium" scope="col">Atribuído a</th>
                      <th className="text-right p-3 font-medium" scope="col">Ações</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {rows.map((t) => (
                      <tr key={t.id} className="hover:bg-accent/30">
                        <td className="p-3 text-xs text-muted-foreground">{t.created_at_human ?? '—'}</td>
                        <td className="p-3 font-mono text-xs">{t.task_id ?? '—'}</td>
                        <td className="p-3">
                          <Link href={`/essentials/todo/${t.id}`} className="font-medium hover:underline">
                            {t.task}
                          </Link>
                        </td>
                        <td className="p-3">
                          {t.status ? (
                            <Badge asChild dot variant={statusTone[t.status] ?? 'neutral'}>
                              <button
                                type="button"
                                onClick={() => openStatus(t)}
                                className="cursor-pointer hover:opacity-80"
                                aria-label={`Status ${labelFor(statuses, t.status)} — trocar status de ${t.task}`}
                                title="Trocar status"
                              >
                                {labelFor(statuses, t.status)}
                              </button>
                            </Badge>
                          ) : (
                            <span className="text-muted-foreground text-xs">—</span>
                          )}
                          {estaAtrasada(t) && (
                            <Badge variant="danger" dot className="ml-1.5">Atrasada</Badge>
                          )}
                        </td>
                        <td className="p-3">
                          {t.priority ? (
                            <Badge variant={priorityTone[t.priority] ?? 'neutral'}>
                              <Flag size={10} aria-hidden /> {labelFor(priorities, t.priority)}
                            </Badge>
                          ) : (
                            <span className="text-muted-foreground text-xs">—</span>
                          )}
                        </td>
                        <td className="p-3 text-xs">{t.date ?? '—'}</td>
                        <td className={`p-3 text-xs ${estaAtrasada(t) ? 'font-medium text-destructive' : ''}`}>
                          {t.end_date ?? '—'}
                        </td>
                        <td className="p-3 text-xs text-right tabular-nums">{t.estimated_hours ?? '—'}</td>
                        <td className="p-3 text-xs">{t.assigned_by ?? '—'}</td>
                        <td className="p-3 text-xs">
                          {t.users.length === 0 ? (
                            <span className="text-muted-foreground">—</span>
                          ) : (
                            <div className="flex flex-wrap gap-1">
                              {t.users.slice(0, 2).map((u) => (
                                <Badge key={u.id} variant="secondary" className="text-[10px]">{u.name}</Badge>
                              ))}
                              {t.users.length > 2 && (
                                <Badge variant="outline" className="text-[10px]">+{t.users.length - 2}</Badge>
                              )}
                            </div>
                          )}
                        </td>
                        <td className="p-3 text-right">
                          <div className="flex justify-end gap-1">
                            {can.edit && (
                              <Button size="icon-sm" variant="ghost" asChild>
                                <Link href={`/essentials/todo/${t.id}/edit`} aria-label={`Editar ${t.task}`} title="Editar">
                                  <Pencil size={14} aria-hidden />
                                </Link>
                              </Button>
                            )}
                            <Button size="sm" variant="outline" asChild>
                              <Link href={`/essentials/todo/${t.id}`} className="text-xs gap-1">
                                Ver <ArrowRight size={12} aria-hidden />
                              </Link>
                            </Button>
                            {can.delete && (
                              <Button
                                size="icon-sm"
                                variant="ghost"
                                className="text-destructive hover:text-destructive"
                                aria-label={`Excluir ${t.task}`}
                                title="Excluir"
                                onClick={() => setDeleteTarget(t)}
                              >
                                <Trash2 size={14} aria-hidden />
                              </Button>
                            )}
                          </div>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
            {todos && todos.last_page > 1 && (
              <div className="flex items-center justify-between border-t border-border p-3 text-xs">
                <span className="text-muted-foreground">
                  Página {todos.current_page} de {todos.last_page} · {todos.total} item(s)
                </span>
                <div className="flex gap-1">
                  {todos.links.map((link, i) => (
                    <Button
                      key={i}
                      variant={link.active ? 'default' : 'outline'}
                      size="sm"
                      className="h-7 min-w-8 px-2 text-xs"
                      disabled={!link.url}
                      // D-14: partial reload — paginação só re-busca a lista (todos inclui a paginação)
                      onClick={() => link.url && router.get(link.url, {}, { preserveScroll: true, only: ['todos', 'filtros'] })}
                    >
                      <span dangerouslySetInnerHTML={{ __html: link.label }} />
                    </Button>
                  ))}
                </div>
              </div>
            )}
          </CardContent>
        </Card>
        </Deferred>
        </EssentialsFalhaDeCarga>
      </div>

      {/* Modal: troca rápida de status */}
      <Dialog open={statusTarget !== null} onOpenChange={(open) => !open && setStatusTarget(null)}>
        <DialogContent>
          <form onSubmit={submitStatus}>
            <DialogHeader>
              <DialogTitle>Atualizar status</DialogTitle>
              <DialogDescription>
                Tarefa <strong>{statusTarget?.task_id ?? '#' + statusTarget?.id}</strong> · {statusTarget?.task}
              </DialogDescription>
            </DialogHeader>
            <div className="py-4 space-y-2">
              <Label htmlFor="new_status">Novo status</Label>
              <Select
                value={statusForm.data.status}
                onValueChange={(v) => statusForm.setData('status', v)}
              >
                <SelectTrigger id="new_status">
                  <SelectValue placeholder="Selecione o status" />
                </SelectTrigger>
                <SelectContent>
                  {statuses.map((s) => (
                    <SelectItem key={s.value} value={s.value}>{s.label}</SelectItem>
                  ))}
                </SelectContent>
              </Select>
              {statusForm.errors.status && (
                <p className="text-xs text-destructive">{statusForm.errors.status}</p>
              )}
            </div>
            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setStatusTarget(null)}>
                Cancelar
              </Button>
              <Button type="submit" disabled={statusForm.processing}>
                Salvar
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      {/* Confirm delete */}
      <AlertDialog open={deleteTarget !== null} onOpenChange={(open) => !open && setDeleteTarget(null)}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Remover tarefa?</AlertDialogTitle>
            <AlertDialogDescription>
              A tarefa <strong>{deleteTarget?.task_id ?? '#' + deleteTarget?.id}</strong> —
              "{deleteTarget?.task}" será excluída definitivamente, junto com seus comentários e anexos.
              Essa ação não pode ser desfeita.
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>Cancelar</AlertDialogCancel>
            <AlertDialogAction
              onClick={confirmDelete}
              className="bg-destructive text-destructive-foreground hover:bg-destructive/90"
            >
              Remover
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </>
  );
}

TodoIndex.layout = (page: ReactNode) => (
  <AppShellV2 title="Tarefas" breadcrumbItems={[{ label: 'Essentials' }, { label: 'Tarefas' }]}>
    {page}
  </AppShellV2>
);
