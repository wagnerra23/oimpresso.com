// @docvault
//   tela: /hrm/leave-type
//   module: Essentials
//   status: implementada
//   rules: R-ESSE-001
//   tests: Modules/Essentials/Tests/Feature/HrmTiposIndexTest
//
// Essentials/Tipos — carimbada do PT-01 Lista por criar-tela.mjs (UI-0013).
// A estrutura imita a irmã Essentials/Holidays/Index.tsx (mesmo módulo, mesma
// família de rota /hrm/*): <table> + Card + Deferred. Isso satisfaz a assinatura
// PT-01 por construção (pt-signatures.mjs: `s.list` aceita <table>) sem inventar
// paginação server-side que esta lista — dezenas de tipos, não milhares — não tem.
//
// A coluna "Limite" EXISTE de fato: `essentials_leave_types.max_leave_count`
// (int nullable) + `leave_count_interval` (enum month/year nullable), migration
// 2019_05_17_153306. Quando nula, a tela mostra "sem limite" / "—" — não inventa campo.
//
// RUNBOOK: memory/requisitos/Essentials/RUNBOOK-tipos.md (ADR 0104 F1 PLAN)

import AppShellV2 from '@/Layouts/AppShellV2';
import EssentialsFalhaDeCarga from './_components/EssentialsFalhaDeCarga';
import { Deferred, router } from '@inertiajs/react';
import { useMemo, useState, type FormEvent, type ReactNode } from 'react';
import { toast } from 'sonner';
import { Skeleton } from '@/Components/ui/skeleton';
import { CalendarClock, Pencil, Plus, Search, Trash2 } from 'lucide-react';
import { PageHeader } from '@/Components/PageHeader';
import { FieldError, RequiredMark } from '@/Components/ui/field-state';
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
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import {
  Sheet,
  SheetContent,
  SheetDescription,
  SheetFooter,
  SheetHeader,
  SheetTitle,
} from '@/Components/ui/sheet';
import { Inline, Stack } from '@/Components/layout';
import ModuleTabs from '@/Components/shared/ModuleTabs';

interface LeaveType {
  id: number;
  leave_type: string;
  max_leave_count: number | null;
  leave_count_interval: 'month' | 'year' | null;
  leaves_count: number;
  /** US-PONTO-018: licença aprovada deste tipo abate o saldo de férias da CLT no Ponto. */
  ferias_clt: boolean;
}

interface Props {
  // `tipos` vem via Inertia::defer — undefined no first render.
  tipos?: LeaveType[];
  can_manage: boolean;
}

/** Copy literal do protótipo (hrm-page.jsx, subview "tipos"): `N dias` | "sem limite". */
const limiteLabel = (t: LeaveType) =>
  t.max_leave_count ? `${t.max_leave_count} dias` : 'sem limite';

/** Copy literal do protótipo: "por ano" | "por mês". Sem intervalo declarado, "—". */
const intervaloLabel = (t: LeaveType) => {
  if (t.leave_count_interval === 'year') return 'por ano';
  if (t.leave_count_interval === 'month') return 'por mês';
  return '—';
};

const csrfToken = () =>
  (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';

/** Sem intervalo no Select: o Radix não aceita valor vazio, então "nenhum" tem sentinela. */
const SEM_INTERVALO = 'none';

interface PainelProps {
  /** `null` fechado · `'novo'` criando · tipo = editando. */
  alvo: LeaveType | 'novo' | null;
  onClose: () => void;
}

/**
 * Painel lateral de criar/editar tipo (PT-02). Substitui o `create` Blade, que dava 500
 * (view inexistente), e o fragmento de modal do `edit`, que abria sem layout.
 *
 * POST/PUT por `fetch`, não `router.post`: o store/update devolvem JSON `{success,msg}`
 * e a validação devolve 422 com `errors` — mesmo motivo da exclusão (ver confirmDelete).
 */
function TipoPainel({ alvo, onClose }: PainelProps) {
  const editando = alvo !== null && alvo !== 'novo' ? alvo : null;
  const [nome, setNome] = useState('');
  const [limite, setLimite] = useState('');
  const [intervalo, setIntervalo] = useState<string>(SEM_INTERVALO);
  const [feriasClt, setFeriasClt] = useState(false);
  const [erros, setErros] = useState<Record<string, string>>({});
  const [salvando, setSalvando] = useState(false);
  const [abertoPara, setAbertoPara] = useState<LeaveType | 'novo' | null>(null);

  // Preenche ao abrir (ou ao trocar de linha), sem effect: estado derivado do alvo.
  if (alvo !== abertoPara) {
    setAbertoPara(alvo);
    setNome(editando?.leave_type ?? '');
    setLimite(editando?.max_leave_count ? String(editando.max_leave_count) : '');
    setIntervalo(editando?.leave_count_interval ?? SEM_INTERVALO);
    setFeriasClt(editando?.ferias_clt ?? false);
    setErros({});
  }

  const salvar = async (e: FormEvent) => {
    e.preventDefault();
    setSalvando(true);
    setErros({});
    const corpo: Record<string, unknown> = {
      leave_type: nome,
      max_leave_count: limite.trim() === '' ? null : Number(limite),
      leave_count_interval: limite.trim() === '' || intervalo === SEM_INTERVALO ? null : intervalo,
    };
    // Desmarcado não vai no corpo: o servidor lê `boolean()` e grava false (UC-TIPOS-10).
    if (feriasClt) corpo.ferias_clt = 1;

    try {
      const r = await fetch(editando ? `/hrm/leave-type/${editando.id}` : '/hrm/leave-type', {
        method: editando ? 'PUT' : 'POST',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': csrfToken(),
          'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify(corpo),
      });
      const json = await r.json().catch(() => ({ success: false }));

      if (r.status === 422 && json?.errors) {
        const porCampo: Record<string, string> = {};
        for (const [campo, msgs] of Object.entries(json.errors as Record<string, string[]>)) {
          if (msgs[0]) porCampo[campo] = msgs[0];
        }
        setErros(porCampo);
        return;
      }
      if (!r.ok || !json?.success) {
        toast.error(json?.msg || 'Não foi possível salvar o tipo de licença.');
        return;
      }
      toast.success(editando ? 'Tipo de licença atualizado.' : 'Tipo de licença criado.');
      onClose();
      router.reload({ only: ['tipos'] });
    } catch {
      toast.error('Falha de rede ao salvar o tipo de licença.');
    } finally {
      setSalvando(false);
    }
  };

  const semLimite = limite.trim() === '';

  return (
    <Sheet open={alvo !== null} onOpenChange={(o) => !o && onClose()}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-md" data-contract="drawer">
        <Stack asChild gap={0} className="h-full">
        <form onSubmit={salvar}>
          <SheetHeader>
            <SheetTitle>{editando ? 'Editar tipo de licença' : 'Novo tipo de licença'}</SheetTitle>
            <SheetDescription>
              O limite é informativo hoje: o pedido de licença ainda não o confere.
            </SheetDescription>
          </SheetHeader>

          <div className="space-y-4 px-4">
            <div className="space-y-1">
              <Label htmlFor="tipo-nome">Nome <RequiredMark /></Label>
              <Input
                id="tipo-nome"
                value={nome}
                onChange={(e) => setNome(e.target.value)}
                maxLength={191}
                required
                aria-required
                autoFocus
                placeholder="Ex: Férias, Licença médica"
                aria-invalid={erros.leave_type ? true : undefined}
                aria-describedby="tipo-nome-erro"
              />
              <FieldError id="tipo-nome-erro">{erros.leave_type}</FieldError>
            </div>

            <div className="space-y-1">
              <Label htmlFor="tipo-limite">Limite em dias</Label>
              <Input
                id="tipo-limite"
                type="number"
                inputMode="numeric"
                min={1}
                max={366}
                step={1}
                placeholder="sem limite"
                value={limite}
                onChange={(e) => setLimite(e.target.value)}
                aria-invalid={erros.max_leave_count ? true : undefined}
                aria-describedby="tipo-limite-ajuda"
              />
              {erros.max_leave_count ? (
                <FieldError id="tipo-limite-ajuda">{erros.max_leave_count}</FieldError>
              ) : (
                <p id="tipo-limite-ajuda" className="text-xs text-muted-foreground">
                  De 1 a 366. Deixe vazio para &quot;sem limite&quot; — vazio não vira zero.
                </p>
              )}
            </div>

            <div className="space-y-1">
              <Label htmlFor="tipo-intervalo">Intervalo</Label>
              <Select value={semLimite ? SEM_INTERVALO : intervalo} onValueChange={setIntervalo} disabled={semLimite}>
                <SelectTrigger id="tipo-intervalo">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SafeSelectItem value={SEM_INTERVALO}>—</SafeSelectItem>
                  <SafeSelectItem value="month">por mês</SafeSelectItem>
                  <SafeSelectItem value="year">por ano</SafeSelectItem>
                </SelectContent>
              </Select>
              {erros.leave_count_interval ? (
                <FieldError>{erros.leave_count_interval}</FieldError>
              ) : semLimite ? (
                <p className="text-xs text-muted-foreground">Informe o limite para escolher o intervalo.</p>
              ) : null}
            </div>

            <Inline align="center" gap={2}>
              <Checkbox
                id="tipo-ferias"
                checked={feriasClt}
                onCheckedChange={(v) => setFeriasClt(v === true)}
              />
              <Label htmlFor="tipo-ferias">Conta como férias (CLT)</Label>
            </Inline>
          </div>

          <SheetFooter>
            <Button type="submit" disabled={salvando || nome.trim() === ''}>
              {salvando ? 'Salvando…' : editando ? 'Salvar alterações' : 'Criar tipo'}
            </Button>
            <Button type="button" variant="outline" onClick={onClose}>
              Cancelar
            </Button>
          </SheetFooter>
        </form>
        </Stack>
      </SheetContent>
    </Sheet>
  );
}

export default function TiposIndex({ tipos, can_manage }: Props) {
  const todos = useMemo(() => tipos ?? [], [tipos]);
  const [busca, setBusca] = useState('');
  const rows = useMemo(() => {
    const q = busca.trim().toLocaleLowerCase('pt-BR');
    return q ? todos.filter((t) => t.leave_type.toLocaleLowerCase('pt-BR').includes(q)) : todos;
  }, [busca, todos]);
  const [deleteTarget, setDeleteTarget] = useState<LeaveType | null>(null);
  const [painel, setPainel] = useState<LeaveType | 'novo' | null>(null);
  // Motivo do 422 vindo do servidor. Mantém o diálogo ABERTO com a explicação —
  // um toast sozinho some, e o usuário fica sem saber por que a exclusão não passou.
  const [blocked, setBlocked] = useState<{ msg: string; leaves: number } | null>(null);
  const [deleting, setDeleting] = useState(false);

  const closeDelete = () => {
    setDeleteTarget(null);
    setBlocked(null);
  };

  /**
   * DELETE por `fetch`, não por `router.delete`: o contrato do servidor
   * (EssentialsLeaveTypeController::destroy, PR #6789) responde 422 com JSON
   * `{success:false, msg, blocked_by:{leaves:N}}`. O Inertia interpreta 422 como
   * erro de VALIDAÇÃO e só expõe a chave `errors` — `msg` e `blocked_by` se perdem
   * no caminho, e o usuário veria um "erro" genérico. `fetch` lê o corpo real.
   * Mesmo padrão de Cliente/Index.tsx (contato com vendas → success:false + msg).
   */
  const confirmDelete = async () => {
    if (!deleteTarget) return;
    setDeleting(true);
    setBlocked(null);
    try {
      const csrf =
        (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';
      const r = await fetch(`/hrm/leave-type/${deleteTarget.id}`, {
        method: 'DELETE',
        headers: {
          Accept: 'application/json',
          'X-CSRF-TOKEN': csrf,
          'X-Requested-With': 'XMLHttpRequest',
        },
      });
      const json = await r.json().catch(() => ({ success: false }));

      if (r.ok && json?.success) {
        toast.success(json.msg || 'Tipo de licença excluído.');
        closeDelete();
        // `reload` recebe ReloadOptions — não aceita `preserveScroll` (isso é de VisitOptions,
        // o que a irmã Holidays usa no `router.delete`). Partial reload só de `tipos`.
        router.reload({ only: ['tipos'] });
        return;
      }

      if (r.status === 422 && json?.blocked_by) {
        // O motivo É o conteúdo do erro: quantas licenças travam a exclusão.
        setBlocked({
          msg: json.msg || 'Este tipo de licença está em uso.',
          leaves: Number(json.blocked_by.leaves ?? 0),
        });
        return;
      }

      toast.error(json?.msg || 'Não foi possível excluir este tipo de licença.');
    } catch {
      toast.error('Falha de rede ao excluir o tipo de licença.');
    } finally {
      setDeleting(false);
    }
  };

  return (
    <>
      {/* `data-contract` = âncora do contrato de tela (governance/design/contracts/). NÃO remova o
          atributo sem tirar a seção do .contract.json — o gate contrato-de-tela cobra os dois. */}
      <div data-contract="cabecalho">
        <PageHeader
          leading={<CalendarClock size={18} aria-hidden />}
          title="Tipos de licença"
          subtitle="Sem tipo não dá para pedir licença. O limite é informativo hoje."
          below={<ModuleTabs modulo="HRM" />}
        />
      </div>

      <Stack gap={4}>
        <Inline align="center" gap={2} data-contract="toolbar">
          <div className="relative w-full max-w-xs">
            <Search size={14} aria-hidden className="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-muted-foreground" />
            <Input
              type="search"
              value={busca}
              onChange={(e) => setBusca(e.target.value)}
              placeholder="Buscar tipo…"
              aria-label="Buscar tipo de licença pelo nome"
              className="pl-8"
            />
          </div>
          <Deferred
            data="tipos"
            fallback={<span className="text-sm text-muted-foreground">Carregando…</span>}
          >
            <span className="text-sm text-muted-foreground" role="status" aria-live="polite">
              {busca ? `${rows.length} de ${todos.length}` : rows.length} {rows.length === 1 ? 'tipo' : 'tipos'}
            </span>
          </Deferred>
          <span className="flex-1" />
          {can_manage && (
            <Button onClick={() => setPainel('novo')}>
              <Plus size={14} aria-hidden /> Novo tipo
            </Button>
          )}
        </Inline>

        <EssentialsFalhaDeCarga titulo="Não foi possível carregar os tipos de licença." data="tipos" fallback={<Skeleton className="h-64 w-full" />}>
        <Deferred data="tipos" fallback={<Skeleton className="h-64 w-full" />}>
          <Card data-contract="lista">
            <CardContent className="p-0">
              {todos.length === 0 ? (
                <div className="p-12 text-center text-sm text-muted-foreground">
                  <CalendarClock size={32} aria-hidden className="mx-auto mb-2 opacity-50" />
                  <p className="font-medium text-foreground">Nenhum tipo de licença cadastrado</p>
                  <p className="mt-1">
                    Sem tipo não dá para pedir licença — comece por Férias (30 dias/ano) e Licença
                    médica.
                  </p>
                  {can_manage && (
                    <Button className="mt-4" onClick={() => setPainel('novo')}>
                      <Plus size={14} aria-hidden /> Cadastrar o primeiro tipo
                    </Button>
                  )}
                </div>
              ) : rows.length === 0 ? (
                <div className="p-10 text-center text-sm text-muted-foreground">
                  <p>Nenhum tipo com &quot;{busca}&quot;.</p>
                  <Button variant="link" size="sm" onClick={() => setBusca('')}>Limpar a busca</Button>
                </div>
              ) : (
                <div className="overflow-x-auto">
                  <table className="w-full text-sm">
                    <caption className="sr-only">Tipos de licença cadastrados, com limite, intervalo e pedidos no ano</caption>
                    <thead className="border-b border-border bg-muted/30 text-xs text-muted-foreground">
                      <tr>
                        <th className="text-left p-3 font-medium" scope="col">Tipo</th>
                        <th className="text-right p-3 font-medium" scope="col">Limite</th>
                        <th className="text-left p-3 font-medium" scope="col">Intervalo</th>
                        <th className="text-right p-3 font-medium" scope="col">Pedidos no ano</th>
                        {can_manage && <th className="text-right p-3 font-medium" scope="col">Ações</th>}
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                      {rows.map((t) => (
                        <tr key={t.id} className="hover:bg-accent/30">
                          <td className="p-3 font-medium">
                            {t.leave_type}
                            {t.ferias_clt && (
                              <Badge variant="secondary" className="ml-2" data-contract="ferias-clt">
                                férias CLT
                              </Badge>
                            )}
                          </td>
                          <td className="p-3 text-right tabular-nums">{limiteLabel(t)}</td>
                          <td className="p-3 text-xs">{intervaloLabel(t)}</td>
                          <td className="p-3 text-right tabular-nums">{t.leaves_count}</td>
                          {can_manage && (
                            <td className="p-3 text-right">
                              <Inline justify="end" gap={1}>
                                <Button
                                  size="icon-sm"
                                  variant="ghost"
                                  aria-label={`Editar ${t.leave_type}`}
                                  title="Editar"
                                  onClick={() => setPainel(t)}
                                >
                                  <Pencil size={14} aria-hidden />
                                </Button>
                                <Button
                                  size="icon-sm"
                                  variant="ghost"
                                  className="text-destructive"
                                  title="Excluir"
                                  aria-label={`Excluir ${t.leave_type}`}
                                  onClick={() => {
                                    setBlocked(null);
                                    setDeleteTarget(t);
                                  }}
                                >
                                  <Trash2 size={14} aria-hidden />
                                </Button>
                              </Inline>
                            </td>
                          )}
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}
            </CardContent>
          </Card>
        </Deferred>
        </EssentialsFalhaDeCarga>
      </Stack>

      {can_manage && <TipoPainel alvo={painel} onClose={() => setPainel(null)} />}

      <AlertDialog open={deleteTarget !== null} onOpenChange={(open) => !open && closeDelete()}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>
              {blocked ? 'Não dá para excluir este tipo' : 'Excluir tipo de licença?'}
            </AlertDialogTitle>
            <AlertDialogDescription>
              {blocked ? (
                <span data-testid="tipo-bloqueado">{blocked.msg}</span>
              ) : (
                <>&quot;{deleteTarget?.leave_type}&quot; será apagado permanentemente.</>
              )}
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>{blocked ? 'Fechar' : 'Cancelar'}</AlertDialogCancel>
            {!blocked && (
              <AlertDialogAction
                onClick={(e) => {
                  e.preventDefault();
                  void confirmDelete();
                }}
                disabled={deleting}
                className="bg-destructive text-destructive-foreground hover:bg-destructive/90"
              >
                Excluir
              </AlertDialogAction>
            )}
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </>
  );
}

TiposIndex.layout = (page: ReactNode) => (
  <AppShellV2
    title="Tipos de licença"
    breadcrumbItems={[{ label: 'Pessoas' }, { label: 'Tipos de licença' }]}
  >
    {page}
  </AppShellV2>
);
