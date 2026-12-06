// @memcofre
//   tela: /atendimento/macros/{macro_id}/variants
//   stories: US-WA-049 (A/B testing variants pra macros HSM)
//   gap: P2 #18 em memory/requisitos/Whatsapp/COMPARATIVO-MERCADO-2026-05-12-v2.md
//   pattern: Take Blip (multivariate template testing)
//   permissao: whatsapp.settings.manage
//
// MacroVariant = override do body de uma Macro com weight (distribuição
// ponderada) + active flag. Sorteador `MacroVariantPicker` pega variante
// no apply baseado em weight; métricas response_rate = response/sent
// mostram qual variante performa melhor.

import { router, Link, Deferred } from '@inertiajs/react';
import { useState } from 'react';
import { Plus, Pencil, Trash2, ArrowLeft, Trophy, Beaker, Loader2 } from 'lucide-react';

import AppShellV2 from '@/Layouts/AppShellV2';
import PageHeader from '@/Components/shared/PageHeader';
import { Card, CardContent } from '@/Components/ui/card';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import {
  Dialog,
  DialogContent,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/Components/ui/dialog';
import { useConfirmarAcao } from '../_components/useConfirmarAcao';

interface MacroLite {
  id: number;
  label: string;
  shortcut: string | null;
  body: string;
}

interface Variant {
  id: number;
  macro_id: number;
  label: string;
  body: string;
  weight: number;
  active: boolean;
  sent_count: number;
  response_count: number;
  response_rate: number | null;
  created_at: string | null;
  updated_at: string | null;
}

interface Props {
  macro: MacroLite;
  // D-14 perf — variants deferred
  variants?: Variant[];
}

interface FormState {
  id: number | null;
  label: string;
  body: string;
  weight: number;
  active: boolean;
}

const EMPTY_FORM: FormState = {
  id: null,
  label: '',
  body: '',
  weight: 50,
  active: true,
};

function formatRate(rate: number | null): string {
  if (rate === null) return '—';
  return `${(rate * 100).toFixed(1)}%`;
}

export default function MacroVariants({ macro, variants }: Props) {
  const [open, setOpen] = useState(false);
  const [submitting, setSubmitting] = useState(false);
  const [form, setForm] = useState<FormState>(EMPTY_FORM);
  const [confirmar, dialogoConfirmacao] = useConfirmarAcao();

  function openCreate() {
    setForm(EMPTY_FORM);
    setOpen(true);
  }

  function openEdit(v: Variant) {
    setForm({
      id: v.id,
      label: v.label,
      body: v.body,
      weight: v.weight,
      active: v.active,
    });
    setOpen(true);
  }

  function submit() {
    if (submitting || !form.label.trim() || !form.body.trim()) return;
    setSubmitting(true);

    const payload = {
      label: form.label,
      body: form.body,
      weight: Math.max(0, Math.min(100, form.weight)),
      active: form.active,
    };

    const opts = {
      preserveScroll: true,
      onSuccess: () => {
        setOpen(false);
        setForm(EMPTY_FORM);
      },
      onFinish: () => setSubmitting(false),
    };

    if (form.id) {
      router.put(
        route('atendimento.macros.variants.update', { macro: macro.id, variant: form.id }),
        payload,
        opts,
      );
    } else {
      router.post(
        route('atendimento.macros.variants.store', { macro: macro.id }),
        payload,
        opts,
      );
    }
  }

  async function destroy(v: Variant) {
    const ok = await confirmar({
      titulo: `Remover a variante "${v.label}"?`,
      descricao: 'O histórico de envios e respostas dela é preservado.',
      acao: 'Remover variante',
      perigo: true,
    });
    if (!ok) return;
    router.delete(
      route('atendimento.macros.variants.destroy', { macro: macro.id, variant: v.id }),
      { preserveScroll: true },
    );
  }

  async function markWinner(v: Variant) {
    const ok = await confirmar({
      titulo: `Marcar "${v.label}" como vencedora?`,
      itens: [
        'As outras variantes são desativadas.',
        'A macro passa a enviar só este texto.',
        'O histórico de todas é mantido.',
      ],
      acao: 'Marcar vencedora',
    });
    if (!ok) return;
    router.post(
      route('atendimento.macros.variants.mark_winner', { macro: macro.id, variant: v.id }),
      {},
      { preserveScroll: true },
    );
  }

  // `variants` é deferred (undefined no 1º paint, antes do <Deferred> resolver).
  // Guard contra crash — mirror do pattern Metricas/Index.tsx (aggregated?.series ?? []).
  const safeVariants = variants ?? [];
  const activeCount = safeVariants.filter((v) => v.active).length;
  // Melhor taxa entre as variantes com envio — destaca a líder na tabela.
  const melhorTaxa = safeVariants.reduce<number | null>((max, v) => {
    if (!v.sent_count || v.response_rate == null) return max;
    return max == null || v.response_rate > max ? v.response_rate : max;
  }, null);

  return (
    <div className="space-y-4">
      <PageHeader
        icon="beaker"
        title={`Variantes A/B — ${macro.label}`}
        description="Cada envio sorteia uma variante ativa conforme o peso. Compare a taxa de resposta e marque a vencedora."
        action={
          <div className="flex gap-2">
            <Button asChild variant="outline" size="sm" className="gap-1.5">
              <Link href={route('atendimento.macros.index')}>
                <ArrowLeft size={14} aria-hidden />
                Voltar
              </Link>
            </Button>
            <Button onClick={openCreate} className="gap-1.5">
              <Plus size={14} aria-hidden />
              Nova variante
            </Button>
          </div>
        }
      />

      <Card>
        <CardContent className="py-3 text-xs text-muted-foreground space-y-1">
          <div>
            <strong className="font-mono">Macro:</strong>{' '}
            {macro.shortcut ? <code className="font-mono">/{macro.shortcut}</code> : '—'} ·{' '}
            <span className="line-clamp-1">{macro.body}</span>
          </div>
          <div>
            <strong>Variantes ativas:</strong> {activeCount}/{safeVariants.length}
            {activeCount === 0 && safeVariants.length > 0 && (
              <span className="ml-2 text-warning-fg">
                (sem variantes ativas — a macro envia o texto padrão dela)
              </span>
            )}
          </div>
        </CardContent>
      </Card>

      {/* D-14 perf — variants deferred */}
      <Deferred
        data="variants"
        fallback={(
          <Card>
            <CardContent className="p-4 space-y-2">
              {Array.from({ length: 4 }).map((_, i) => (
                <div key={i} className="flex gap-3 items-center py-2 border-b border-border/30">
                  <div className="h-4 w-24 bg-muted/40 rounded animate-pulse" />
                  <div className="h-4 flex-1 bg-muted/30 rounded animate-pulse" />
                  <div className="h-4 w-12 bg-muted/40 rounded animate-pulse" />
                  <div className="h-4 w-16 bg-muted/30 rounded animate-pulse" />
                </div>
              ))}
              <div className="flex items-center justify-center text-muted-foreground text-xs pt-2">
                <Loader2 size={14} className="animate-spin mr-2" aria-hidden /> Carregando variantes…
              </div>
            </CardContent>
          </Card>
        )}
      >
      {!variants || variants.length === 0 ? (
        <Card>
          <CardContent className="py-10 text-center text-muted-foreground">
            <Beaker size={28} className="mx-auto mb-3 opacity-50" aria-hidden />
            <p className="text-sm">Nenhuma variante cadastrada.</p>
            <p className="text-xs mt-1">
              Sem variantes, a macro sempre envia o texto padrão dela.
            </p>
            <Button onClick={openCreate} variant="outline" className="mt-4 gap-1.5">
              <Plus size={14} aria-hidden />
              Criar primeira variante
            </Button>
          </CardContent>
        </Card>
      ) : (
        <Card>
          <CardContent className="p-0">
            <table className="w-full text-sm">
              <thead className="bg-muted/40 text-xs uppercase text-muted-foreground">
                <tr>
                  <th className="text-left px-3 py-2">Rótulo</th>
                  <th className="text-left px-3 py-2">Texto</th>
                  <th className="text-right px-3 py-2">Peso</th>
                  <th className="text-right px-3 py-2">Envios</th>
                  <th className="text-right px-3 py-2">Respostas</th>
                  <th className="text-right px-3 py-2">Taxa</th>
                  <th className="text-center px-3 py-2">Status</th>
                  <th className="px-3 py-2 w-32">&nbsp;</th>
                </tr>
              </thead>
              <tbody>
                {variants.map((v) => (
                  <tr
                    key={v.id}
                    className={`border-t hover:bg-muted/30 ${v.active && melhorTaxa != null && v.sent_count > 0 && v.response_rate === melhorTaxa ? 'bg-success/5' : ''}`}
                  >
                    <td className="px-3 py-2 font-medium">
                      {v.label}
                      {v.active && melhorTaxa != null && v.sent_count > 0 && v.response_rate === melhorTaxa && (
                        <Badge variant="outline" className="ml-2 text-[10px] text-success-fg">
                          <Trophy size={10} className="mr-1" aria-hidden />
                          melhor taxa
                        </Badge>
                      )}
                    </td>
                    <td className="px-3 py-2">
                      <div className="text-xs text-muted-foreground line-clamp-2 max-w-md">
                        {v.body}
                      </div>
                    </td>
                    <td className="px-3 py-2 text-right tabular-nums">{v.weight}</td>
                    <td className="px-3 py-2 text-right tabular-nums">{v.sent_count}</td>
                    <td className="px-3 py-2 text-right tabular-nums">{v.response_count}</td>
                    <td className="px-3 py-2 text-right tabular-nums font-medium">
                      {formatRate(v.response_rate)}
                    </td>
                    <td className="px-3 py-2 text-center">
                      {v.active ? (
                        <Badge variant="default" className="text-[10px]">
                          ativa
                        </Badge>
                      ) : (
                        <Badge variant="outline" className="text-[10px] text-muted-foreground">
                          inativa
                        </Badge>
                      )}
                    </td>
                    <td className="px-3 py-2 text-right">
                      <div className="flex gap-1 justify-end">
                        <Button
                          size="sm"
                          variant="ghost"
                          onClick={() => markWinner(v)}
                          aria-label={`Marcar ${v.label} como vencedora`}
                          title="Marcar vencedora (desativa as outras)"
                          className="h-7 w-7 p-0 text-warning-fg hover:text-warning"
                          disabled={!v.active}
                        >
                          <Trophy size={13} aria-hidden />
                        </Button>
                        <Button
                          size="sm"
                          variant="ghost"
                          onClick={() => openEdit(v)}
                          aria-label={`Editar ${v.label}`}
                          title="Editar"
                          className="h-7 w-7 p-0"
                        >
                          <Pencil size={13} aria-hidden />
                        </Button>
                        <Button
                          size="sm"
                          variant="ghost"
                          onClick={() => destroy(v)}
                          aria-label={`Remover ${v.label}`}
                          title="Remover"
                          className="h-7 w-7 p-0 text-destructive hover:text-destructive-fg"
                        >
                          <Trash2 size={13} aria-hidden />
                        </Button>
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </CardContent>
        </Card>
      )}
      </Deferred>

      <Dialog open={open} onOpenChange={setOpen}>
        <DialogContent className="max-w-2xl">
          <DialogHeader>
            <DialogTitle>{form.id ? 'Editar variante' : 'Nova variante'}</DialogTitle>
          </DialogHeader>
          <div className="space-y-3">
            <div>
              <Label>Rótulo da variante</Label>
              <Input
                value={form.label}
                onChange={(e) => setForm({ ...form, label: e.target.value })}
                placeholder="Versão A — formal"
                maxLength={80}
              />
            </div>
            <div>
              <Label>Body (corpo da mensagem)</Label>
              <Textarea
                value={form.body}
                onChange={(e) => setForm({ ...form, body: e.target.value })}
                rows={4}
                placeholder="Texto override do body da macro..."
                maxLength={4096}
              />
              <div className="text-[11px] text-muted-foreground mt-1">
                {form.body.length} / 4096 caracteres
              </div>
            </div>
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div>
                <Label>Peso ({form.weight})</Label>
                <Input
                  type="range"
                  min={0}
                  max={100}
                  step={1}
                  value={form.weight}
                  onChange={(e) => setForm({ ...form, weight: Number(e.target.value) || 0 })}
                />
                <div className="text-[11px] text-muted-foreground mt-1">
                  0 = pausada · 50 = 50/50 com outras · 100 = sempre essa
                </div>
              </div>
              <div className="flex items-end">
                <label className="flex items-center gap-2 text-sm">
                  <input
                    type="checkbox"
                    checked={form.active}
                    onChange={(e) => setForm({ ...form, active: e.target.checked })}
                  />
                  Ativa (entra na loteria)
                </label>
              </div>
            </div>
          </div>
          <DialogFooter>
            <Button variant="outline" onClick={() => setOpen(false)} disabled={submitting}>
              Cancelar
            </Button>
            <Button
              onClick={submit}
              disabled={submitting || !form.label.trim() || !form.body.trim()}
            >
              {submitting ? 'Salvando...' : form.id ? 'Salvar' : 'Criar variante'}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
      {dialogoConfirmacao}
    </div>
  );
}

MacroVariants.layout = (page: any) => <AppShellV2>{page}</AppShellV2>;
