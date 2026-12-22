// @docvault
//   tela: /hrm/holiday
//   module: Essentials
//   status: implementada
//   rules: R-ESSE-001
//   tests: Modules/Essentials/Tests/Feature/HolidaysIndexTest

import AppShellV2 from '@/Layouts/AppShellV2';
import EssentialsFalhaDeCarga from '../_components/EssentialsFalhaDeCarga';
import { Deferred, router, useForm } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { toast } from 'sonner';
import { Skeleton } from '@/Components/ui/skeleton';
import {
  CalendarDays,
  Edit,
  Filter,
  MapPin,
  Plus,
  RefreshCw,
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
import { PageHeader } from '@/Components/PageHeader';
import { Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import {
  Dialog,
  DialogContent,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/Components/ui/select';
import { Textarea } from '@/Components/ui/textarea';
import { hojeLocal } from '@/Lib/datetime-br';

interface Holiday {
  id: number;
  name: string;
  start_date: string;
  end_date: string;
  days: number;
  location_id: number | null;
  location_name: string | null;
  note: string | null;
}

interface LocationOption { id: number; label: string; }

interface Filters {
  location_id: number | null;
  start_date: string | null;
  end_date: string | null;
}

interface Props {
  // holidays e locations vêm via Inertia::defer — undefined no first render
  holidays?: Holiday[];
  locations?: LocationOption[];
  filtros: Filters;
  can_manage: boolean;
}

type FormData = {
  name: string;
  start_date: string;
  end_date: string;
  location_id: number | null;
  note: string;
};

// Função, e não constante: a aba aberta de um dia para o outro sugeriria a data de ontem.
const emptyForm = (): FormData => ({
  name: '',
  start_date: hojeLocal(),
  end_date: hojeLocal(),
  location_id: null,
  note: '',
});

/** 'YYYY-MM-DD' (como o controller grava) → 'dd/mm/aaaa'. Outro formato passa intacto. */
const dataBr = (d: string) => {
  const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(d));
  return m ? `${m[3]}/${m[2]}/${m[1]}` : d;
};

export default function HolidaysIndex({ holidays, locations, filtros, can_manage }: Props) {
  const rows = holidays ?? [];
  const locs = locations ?? [];
  const [dialogOpen, setDialogOpen] = useState(false);
  const [editTarget, setEditTarget] = useState<Holiday | null>(null);
  const [deleteTarget, setDeleteTarget] = useState<Holiday | null>(null);

  const form = useForm<FormData>(emptyForm());

  const setFilter = (key: keyof Filters, value: string | number | null) => {
    // D-14: partial reload — só re-busca o que muda com filtro. `locations` é
    // defer por business no controller: fora do only:, nem roda a query.
    router.get('/hrm/holiday', {
      ...filtros,
      [key]: value === '' || value === null || value === 'ALL' ? undefined : value,
    }, {
      preserveState: true,
      preserveScroll: true,
      replace: true,
      only: ['holidays', 'filtros'],
    });
  };

  // D-14: partial reload — só re-busca o que muda com filtro.
  const clearFilters = () =>
    router.get('/hrm/holiday', {}, { preserveScroll: true, only: ['holidays', 'filtros'] });

  const openCreate = () => {
    form.clearErrors();
    form.setData(emptyForm());
    setEditTarget(null);
    setDialogOpen(true);
  };

  const openEdit = (h: Holiday) => {
    form.setData({
      name: h.name,
      start_date: h.start_date,
      end_date: h.end_date,
      location_id: h.location_id,
      note: h.note ?? '',
    });
    form.clearErrors();
    setEditTarget(h);
    setDialogOpen(true);
  };

  const submit = (e: FormEvent) => {
    e.preventDefault();
    const url = editTarget ? `/hrm/holiday/${editTarget.id}` : '/hrm/holiday';
    const method = editTarget ? 'put' : 'post';
    form[method](url, {
      preserveScroll: true,
      onSuccess: () => {
        toast.success(editTarget ? 'Feriado atualizado.' : 'Feriado criado.');
        setDialogOpen(false);
      },
      onError: () => toast.error('Não salvou: revise os campos marcados em vermelho.'),
    });
  };

  const confirmDelete = () => {
    if (!deleteTarget) return;
    router.delete(`/hrm/holiday/${deleteTarget.id}`, {
      preserveScroll: true,
      onSuccess: () => {
        toast.success('Feriado removido.');
        setDeleteTarget(null);
      },
      onError: () => toast.error('Não foi possível remover o feriado. Tente de novo.'),
    });
  };

  const activeFilters =
    !!filtros.location_id || !!filtros.start_date || !!filtros.end_date;
  // O controller só filtra por período com as DUAS datas (EssentialsHolidayController:58).
  const periodoIncompleto = !!filtros.start_date !== !!filtros.end_date;
  const fimAntesDoInicio =
    !!form.data.start_date && !!form.data.end_date && form.data.end_date < form.data.start_date;

  return (
    <>
      <div className="mx-auto max-w-6xl p-6 space-y-4">
        <PageHeader
          leading={<CalendarDays size={18} aria-hidden />}
          title="Feriados"
          subtitle="Feriados do negócio — de todas as localidades ou só de uma."
          actions={
            can_manage ? (
              <Button onClick={openCreate}>
                <Plus size={14} aria-hidden /> Novo feriado
              </Button>
            ) : undefined
          }
        />

        <Card>
          <CardContent className="pt-4">
            <div className="flex items-center gap-2 mb-3 text-sm text-muted-foreground">
              <Filter size={14} aria-hidden />
              <span>Filtros</span>
              {activeFilters && (
                <Button variant="ghost" size="sm" className="h-7 px-2 ml-auto" onClick={clearFilters}>
                  <RefreshCw size={12} aria-hidden /> Limpar filtros
                </Button>
              )}
            </div>
            <div className="grid grid-cols-1 md:grid-cols-3 gap-3">
              {locs.length > 0 && (
                <Select
                  value={filtros.location_id ? String(filtros.location_id) : 'ALL'}
                  onValueChange={(v) => setFilter('location_id', v === 'ALL' ? null : Number(v))}
                >
                  <SelectTrigger aria-label="Filtrar por localidade" className="self-end"><SelectValue placeholder="Localidade" /></SelectTrigger>
                  <SelectContent>
                    <SelectItem value="ALL">Todas as localidades</SelectItem>
                    {locs.map((l) => (
                      <SelectItem key={l.id} value={String(l.id)}>{l.label}</SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              )}
              <div className="space-y-1">
                <Label htmlFor="f-start" className="text-xs text-muted-foreground">De</Label>
                <Input
                  id="f-start"
                  type="date"
                  value={filtros.start_date ?? ''}
                  onChange={(e) => setFilter('start_date', e.target.value || null)}
                />
              </div>
              <div className="space-y-1">
                <Label htmlFor="f-end" className="text-xs text-muted-foreground">Até</Label>
                <Input
                  id="f-end"
                  type="date"
                  value={filtros.end_date ?? ''}
                  onChange={(e) => setFilter('end_date', e.target.value || null)}
                />
              </div>
            </div>
            {periodoIncompleto && (
              <p className="mt-2 text-xs text-muted-foreground" role="status">
                Preencha <strong>De</strong> e <strong>Até</strong> para filtrar por período.
              </p>
            )}
          </CardContent>
        </Card>

        <EssentialsFalhaDeCarga titulo="Não foi possível carregar os feriados." data="holidays" fallback={<Skeleton className="h-64 w-full" />}>
        <Deferred data="holidays" fallback={<Skeleton className="h-64 w-full" />}>
        <Card>
          <CardContent className="p-0">
            {rows.length === 0 ? (
              <Stack gap={3} align="center" className="p-12 text-center text-sm text-muted-foreground">
                <CalendarDays size={32} className="opacity-50" aria-hidden />
                {activeFilters ? (
                  <>
                    <p>Nenhum feriado neste filtro.</p>
                    <Button variant="outline" size="sm" onClick={clearFilters}>Limpar filtros</Button>
                  </>
                ) : (
                  <>
                    <p>
                      Nenhum feriado cadastrado. Cadastre os feriados do ano para a equipe saber quando a loja
                      fecha{can_manage ? '.' : ' — peça a quem administra o RH.'}
                    </p>
                    {can_manage && (
                      <Button size="sm" onClick={openCreate}>
                        <Plus size={14} aria-hidden /> Cadastrar o primeiro feriado
                      </Button>
                    )}
                  </>
                )}
              </Stack>
            ) : (
              <>
              {/* Abaixo de 640px a tabela vira lista de cartões (sem rolagem lateral). */}
              <ul className="divide-y divide-border sm:hidden" aria-label="Feriados">
                {rows.map((h) => (
                  <Inline key={h.id} asChild gap={3} align="start">
                  <li className="p-3">
                    <div className="min-w-0 flex-1 space-y-1">
                      <p className="font-medium">{h.name}</p>
                      <p className="text-xs tabular-nums">
                        {dataBr(h.start_date)}{h.end_date !== h.start_date && ` – ${dataBr(h.end_date)}`}
                        {' · '}{h.days} {h.days === 1 ? 'dia' : 'dias'}
                      </p>
                      <p className="text-xs text-muted-foreground">
                        {h.location_name ?? 'Todas as localidades'}{h.note ? ` · ${h.note}` : ''}
                      </p>
                    </div>
                    {can_manage && (
                      <Inline gap={1} className="shrink-0">
                        <Button size="icon-sm" variant="ghost" aria-label={`Editar ${h.name}`} onClick={() => openEdit(h)}>
                          <Edit size={14} aria-hidden />
                        </Button>
                        <Button size="icon-sm" variant="ghost" className="text-destructive" aria-label={`Remover ${h.name}`} onClick={() => setDeleteTarget(h)}>
                          <Trash2 size={14} aria-hidden />
                        </Button>
                      </Inline>
                    )}
                  </li>
                  </Inline>
                ))}
              </ul>
              <div className="hidden overflow-x-auto sm:block">
                <table className="w-full text-sm">
                  <caption className="sr-only">Feriados cadastrados, do mais recente para o mais antigo</caption>
                  <thead className="border-b border-border bg-muted/30 text-xs text-muted-foreground">
                    <tr>
                      <th scope="col" className="text-left p-3 font-medium">Nome</th>
                      <th scope="col" className="text-left p-3 font-medium">Período</th>
                      <th scope="col" className="text-left p-3 font-medium">Localidade</th>
                      <th scope="col" className="text-left p-3 font-medium">Nota</th>
                      {can_manage && <th scope="col" className="text-right p-3 font-medium">Ações</th>}
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border">
                    {rows.map((h) => (
                      <tr key={h.id} className="hover:bg-accent/30">
                        <td className="p-3 font-medium">{h.name}</td>
                        <td className="p-3 text-xs">
                          <div className="tabular-nums">
                            {dataBr(h.start_date)}{h.end_date !== h.start_date && ` – ${dataBr(h.end_date)}`}
                          </div>
                          <Badge variant="secondary" className="text-[10px] mt-0.5">
                            {h.days} {h.days === 1 ? 'dia' : 'dias'}
                          </Badge>
                        </td>
                        <td className="p-3 text-xs">
                          {h.location_name ? (
                            <span className="inline-flex items-center gap-1">
                              <MapPin size={12} aria-hidden /> {h.location_name}
                            </span>
                          ) : (
                            <span className="text-muted-foreground">Todas as localidades</span>
                          )}
                        </td>
                        <td className="p-3 text-xs text-muted-foreground max-w-xs truncate" title={h.note ?? undefined}>
                          {h.note ?? '—'}
                        </td>
                        {can_manage && (
                          <td className="p-3 text-right">
                            <div className="flex justify-end gap-1">
                              <Button size="icon-sm" variant="ghost" aria-label={`Editar ${h.name}`} onClick={() => openEdit(h)}>
                                <Edit size={14} aria-hidden />
                              </Button>
                              <Button size="icon-sm" variant="ghost" className="text-destructive" aria-label={`Remover ${h.name}`} onClick={() => setDeleteTarget(h)}>
                                <Trash2 size={14} aria-hidden />
                              </Button>
                            </div>
                          </td>
                        )}
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
              </>
            )}
          </CardContent>
        </Card>
        </Deferred>
        </EssentialsFalhaDeCarga>
      </div>

      <Dialog open={dialogOpen} onOpenChange={setDialogOpen}>
        <DialogContent>
          <form onSubmit={submit}>
            <DialogHeader>
              <DialogTitle>{editTarget ? 'Editar feriado' : 'Novo feriado'}</DialogTitle>
            </DialogHeader>
            <div className="py-4 space-y-3">
              <div className="space-y-1">
                <Label htmlFor="h-name">Nome *</Label>
                <Input
                  id="h-name"
                  value={form.data.name}
                  onChange={(e) => form.setData('name', e.target.value)}
                  required
                  autoFocus
                />
                {form.errors.name && <p className="text-xs text-destructive">{form.errors.name}</p>}
              </div>
              <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
                <div className="space-y-1">
                  <Label htmlFor="h-start">Início *</Label>
                  <Input
                    id="h-start"
                    type="date"
                    value={form.data.start_date}
                    onChange={(e) => form.setData('start_date', e.target.value)}
                    required
                  />
                  {form.errors.start_date && <p className="text-xs text-destructive">{form.errors.start_date}</p>}
                </div>
                <div className="space-y-1">
                  <Label htmlFor="h-end">Fim *</Label>
                  <Input
                    id="h-end"
                    type="date"
                    value={form.data.end_date}
                    onChange={(e) => form.setData('end_date', e.target.value)}
                    required
                    aria-invalid={fimAntesDoInicio || undefined}
                    aria-describedby={fimAntesDoInicio ? 'h-end-aviso' : undefined}
                  />
                  {form.errors.end_date && <p className="text-xs text-destructive">{form.errors.end_date}</p>}
                </div>
              </div>
              {fimAntesDoInicio && (
                <p id="h-end-aviso" className="text-xs text-destructive" role="alert">
                  O fim está antes do início. Feriado de um dia só: use a mesma data nos dois campos.
                </p>
              )}
              {locs.length > 0 && (
                <div className="space-y-1">
                  <Label htmlFor="h-loc">Localidade</Label>
                  <Select
                    value={form.data.location_id ? String(form.data.location_id) : 'ALL'}
                    onValueChange={(v) => form.setData('location_id', v === 'ALL' ? null : Number(v))}
                  >
                    <SelectTrigger id="h-loc">
                      <SelectValue placeholder="Todas as localidades" />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value="ALL">Todas as localidades</SelectItem>
                      {locs.map((l) => (
                        <SelectItem key={l.id} value={String(l.id)}>{l.label}</SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                  <p className="text-xs text-muted-foreground">
                    Sem localidade, o feriado vale para todas as lojas.
                  </p>
                </div>
              )}
              <div className="space-y-1">
                <Label htmlFor="h-note">Nota (opcional)</Label>
                <Textarea
                  id="h-note"
                  rows={3}
                  value={form.data.note}
                  onChange={(e) => form.setData('note', e.target.value)}
                />
              </div>
            </div>
            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setDialogOpen(false)}>
                Cancelar
              </Button>
              <Button type="submit" disabled={form.processing || fimAntesDoInicio}>
                {form.processing ? 'Salvando…' : 'Salvar'}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      <AlertDialog open={deleteTarget !== null} onOpenChange={(open) => !open && setDeleteTarget(null)}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Remover feriado?</AlertDialogTitle>
            <AlertDialogDescription>
              "{deleteTarget?.name}" será apagado permanentemente.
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

HolidaysIndex.layout = (page: ReactNode) => (
  <AppShellV2 title="Feriados" breadcrumbItems={[{ label: 'HRM' }, { label: 'Feriados' }]}>
    {page}
  </AppShellV2>
);
