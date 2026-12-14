// @docvault
//   tela: /ponto/aprovacoes
//   module: PontoWr2
//   status: implementada
//   stories: US-PONT-001
//   rules: R-PONT-001, R-PONT-004
//   adrs: arq/0001
//   tests: Modules/PontoWr2/Tests/Feature/AprovacoesIndexTest

import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, Link, router } from '@inertiajs/react';
import { useState, type FormEvent, type MouseEvent, type ReactNode } from 'react';
import { toast } from 'sonner';
import { Check, CheckCheck, ShieldCheck, X } from 'lucide-react';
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
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Checkbox } from '@/Components/ui/checkbox';
import { Skeleton } from '@/Components/ui/skeleton';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/Components/ui/dialog';
import { Label } from '@/Components/ui/label';
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/Components/ui/select';
import { Textarea } from '@/Components/ui/textarea';

import PontoAreaHeader from '@/Pages/Ponto/_shared/PontoAreaHeader';
import KpiGrid from '@/Components/shared/KpiGrid';
import KpiCard from '@/Components/shared/KpiCard';
import PageFilters from '@/Components/shared/PageFilters';
import StatusBadge from '@/Components/shared/StatusBadge';
import EmptyState from '@/Components/shared/EmptyState';
import BulkActionBar from '@/Components/shared/BulkActionBar';
import { Inline } from '@/Components/layout/inline';
import FilaMobile, { type MarcacaoMobile } from './_components/FilaMobile';
import ErroAoCarregar from '@/Pages/Ponto/_shared/ErroAoCarregar';
import { useFalhaDoDeferido } from '@/Pages/Ponto/_shared/falhaDoDeferido';

interface Aprovacao {
  id: number | string;
  codigo: string;
  tipo: string;
  estado: string;
  prioridade: string;
  data: string | null;
  dia_todo: boolean;
  intervalo_inicio: string | null;
  intervalo_fim: string | null;
  justificativa: string;
  impacta_apuracao: boolean;
  descontar_banco_horas: boolean;
  created_at_human: string | null;
  created_at: string | null;
  colaborador: { id: number | null; matricula: string | null; nome: string };
  solicitante: { nome: string };
}

interface PaginatedAprovacoes {
  data: Aprovacao[];
  total: number;
  per_page: number;
  current_page: number;
  last_page: number;
  links: Array<{ url: string | null; label: string; active: boolean }>;
}

interface Props {
  // aprovacoes e contagens vêm via Inertia::defer — undefined no first render
  aprovacoes?: PaginatedAprovacoes;
  filtros: { estado: string | null; tipo: string | null; prioridade: string | null };
  contagens?: Record<string, number>;
  mobile?: MarcacaoMobile[]; // Inertia::defer — fila do gestor do REP-P (thread 06)
  pode_recusar_mobile: boolean; // `ponto.aprovacoes.manage` — a rota é quem barra
  tipos: Array<{ value: string; label: string }>;
}

// Célula da tabela densa — as MESMAS strings do `density="dense"` de shared/DataTable
// (CLASSE_DENSIDADE, playbook ds-atomos 04). A fila é tabela própria porque pagina com
// partial reload (D-14); copiar a string, e não inventar outra, mantém os números do alvo.
const TH = 'px-2.5 py-2 text-left text-[11px] uppercase tracking-[.07em] font-semibold whitespace-nowrap';
const TD = 'px-2.5 py-[7px] text-[12.5px] align-top';

const estadoOrder = ['PENDENTE', 'APROVADA', 'REJEITADA', 'APLICADA', 'RASCUNHO', 'CANCELADA'] as const;

const estadoIconMap: Record<string, string> = {
  PENDENTE:  'clock',
  APROVADA:  'check',
  REJEITADA: 'x',
  APLICADA:  'check-check',
  RASCUNHO:  'file-edit',
  CANCELADA: 'x-circle',
};

// KPI-filtro do protótipo (`ponto-telas.jsx` Aprovacoes :25 `TOM` → `ponto-ui.jsx` :17
// `TOM_KPI_FILTRO`): warn→amber · ok→emerald · neg→rose · acc→violet · sem tom→primary.
const estadoFilterToneMap: Record<string, 'primary' | 'amber' | 'rose' | 'emerald' | 'violet'> = {
  PENDENTE:  'amber',
  APROVADA:  'emerald',
  REJEITADA: 'rose',
  APLICADA:  'violet',
  RASCUNHO:  'primary',
  CANCELADA: 'primary',
};

const estadoLabelMap: Record<string, string> = {
  PENDENTE:  'Pendente',
  APROVADA:  'Aprovada',
  REJEITADA: 'Rejeitada',
  APLICADA:  'Aplicada',
  RASCUNHO:  'Rascunho',
  CANCELADA: 'Cancelada',
};

export default function AprovacoesIndex({ aprovacoes, filtros, contagens, tipos, mobile, pode_recusar_mobile }: Props) {
  const [approveTarget, setApproveTarget] = useState<Aprovacao | null>(null);
  const [rejectTarget, setRejectTarget] = useState<Aprovacao | null>(null);
  const [rejectMotivo, setRejectMotivo] = useState('');
  const [processing, setProcessing] = useState(false);
  const [selectedIds, setSelectedIds] = useState<Array<number | string>>([]);
  const [bulkOpen, setBulkOpen] = useState(false);

  // Guardas defensivas (defesa dupla com o <Deferred>): props deferidas são
  // undefined no first render.
  const rows = aprovacoes?.data ?? [];
  const { falhou, tentarDeNovo } = useFalhaDoDeferido('aprovacoes', aprovacoes === undefined);
  const cont = contagens ?? {};

  const filterChange = (key: string, value: string) => {
    const params: Record<string, string> = {};
    // O controller cai em PENDENTE quando `estado` NÃO vem na query; "Todos" é `estado=` vazio,
    // que chega como null e não filtra. Por isso o vazio é enviado explicitamente — senão
    // escolher "Todos" (ou mexer em Tipo com "Todos" ativo) voltaria a mostrar só pendentes.
    params.estado = key === 'estado' ? value : (filtros.estado ?? '');
    if (filtros.tipo && key !== 'tipo') params.tipo = filtros.tipo;
    if (filtros.prioridade && key !== 'prioridade') params.prioridade = filtros.prioridade;
    if (value && key !== 'estado') params[key] = value;
    // D-14: partial reload — só re-busca o que muda com filtro. `contagens` (agregado
    // por business) e `tipos` (enum static) ficam fora → defer/props nem rodam no server.
    router.get('/ponto/aprovacoes', params, {
      preserveState: true,
      preserveScroll: true,
      only: ['aprovacoes', 'filtros'],
    });
  };

  const resetFilters = () => {
    // D-14: partial reload — só re-busca o que muda com filtro.
    router.get('/ponto/aprovacoes', {}, { preserveScroll: true, only: ['aprovacoes', 'filtros'] });
  };

  const activeChips = [
    ...(filtros.tipo
      ? [{
          label: `Tipo: ${tipoLabel(filtros.tipo, tipos)}`,
          onRemove: () => filterChange('tipo', ''),
        }]
      : []),
    ...(filtros.prioridade
      ? [{
          label: `Prioridade: ${filtros.prioridade === 'URGENTE' ? 'Urgente' : 'Normal'}`,
          onRemove: () => filterChange('prioridade', ''),
        }]
      : []),
    ...(filtros.estado
      ? [{
          label: `Estado: ${estadoLabelMap[filtros.estado] ?? filtros.estado}`,
          onRemove: () => filterChange('estado', ''),
        }]
      : []),
  ];

  const handleAprovar = () => {
    if (!approveTarget) return;
    setProcessing(true);
    router.post(
      `/ponto/aprovacoes/${approveTarget.id}/aprovar`,
      {},
      {
        preserveScroll: true,
        onSuccess: () => {
          toast.success(`Intercorrência ${approveTarget.codigo} aprovada.`);
          setApproveTarget(null);
        },
        onError: () => toast.error('Falha ao aprovar.'),
        onFinish: () => setProcessing(false),
      },
    );
  };

  const handleRejeitar = (e: FormEvent) => {
    e.preventDefault();
    if (!rejectTarget) return;
    if (rejectMotivo.trim().length < 5) {
      toast.error('Digite um motivo (min 5 caracteres).');
      return;
    }
    setProcessing(true);
    router.post(
      `/ponto/aprovacoes/${rejectTarget.id}/rejeitar`,
      { motivo: rejectMotivo },
      {
        preserveScroll: true,
        onSuccess: () => {
          toast.success(`Intercorrência ${rejectTarget.codigo} rejeitada.`);
          setRejectTarget(null);
          setRejectMotivo('');
        },
        onError: () => toast.error('Falha ao rejeitar.'),
        onFinish: () => setProcessing(false),
      },
    );
  };

  // Confirmação no diálogo do DS, não no `confirm` nativo (ata Ponto 2026-09-14, R3).
  const handleBulkApprove = (ev: MouseEvent) => {
    // O Action do Radix fecha o diálogo no clique; segurar aberto até a resposta mantém o botão
    // desabilitado ("Aprovando…") e evita reenviar o lote.
    ev.preventDefault();
    if (selectedIds.length === 0) return;
    setProcessing(true);
    router.post(
      '/ponto/aprovacoes/lote',
      { ids: selectedIds },
      {
        preserveScroll: true,
        onSuccess: () => {
          toast.success(`${selectedIds.length} intercorrência(s) aprovadas em lote.`);
          setSelectedIds([]);
          setBulkOpen(false);
        },
        onError: () => toast.error('Falha no lote.'),
        onFinish: () => setProcessing(false),
      },
    );
  };

  const pendentes = rows.filter((a) => a.estado === 'PENDENTE');
  const allPendentesSelected =
    pendentes.length > 0 && pendentes.every((a) => selectedIds.includes(a.id));
  const toggleAllPendentes = () => {
    if (allPendentesSelected) {
      setSelectedIds((prev) => prev.filter((id) => !pendentes.some((p) => p.id === id)));
    } else {
      setSelectedIds((prev) => [
        ...prev,
        ...pendentes.map((p) => p.id).filter((id) => !prev.includes(id)),
      ]);
    }
  };

  return (
    <>
      {/* `ponto-root` e `pt-body` são ganchos de medição — os seletores do ALVO em
          governance/design/targets/ponto--aprovacoes--index.secoes.json. Não têm CSS próprio. */}
      <div className="ponto-root mx-auto max-w-7xl p-6 space-y-4">
        {/* ADR 0182 PageHeader canon — Wave Ponto 2026-05-22 */}
        <PontoAreaHeader active="aprovacoes" />

        <div className="pt-body space-y-4">
        {/* KPIs por estado — KPI-filtro do protótipo (`.pt-kpis`): 6 numa linha, gap 10px.
            `lg:grid-cols-6` porque os rótulos daqui são curtos (≤ "Cancelada") e cabem a 1280;
            o `KpiGrid` só sobe pra 6 em 2xl por causa de rótulo longo de outra tela. */}
        <KpiGrid cols={6} data-contract="aprovacoes-kpis-estado" className="gap-2.5 lg:grid-cols-6">
          {estadoOrder.map((estado) => {
            const active = filtros.estado === estado;
            return (
              <KpiCard
                key={estado}
                label={estadoLabelMap[estado]}
                value={cont[estado] ?? 0}
                icon={estadoIconMap[estado]}
                variant="filter"
                filterTone={estadoFilterToneMap[estado]}
                selected={active}
                onClick={() => filterChange('estado', active ? '' : estado)}
              />
            );
          })}
        </KpiGrid>

        {/* Barra do protótipo: Estado · Tipo · Prioridade. O `Toolbar` do protótipo NÃO entra —
            aqui o lugar dele é o `PageFilters`, que fica (thread 15, PARAR SE: as duas peças
            disputariam a mesma faixa). */}
        <PageFilters activeChips={activeChips} onReset={activeChips.length > 0 ? resetFilters : undefined} cols={3}>
          <div>
            <label htmlFor="filtro-estado" className="text-xs font-medium text-muted-foreground mb-1 block">Estado</label>
            <Select
              value={filtros.estado ?? 'ALL'}
              onValueChange={(v) => filterChange('estado', v === 'ALL' ? '' : v)}
            >
              <SelectTrigger id="filtro-estado">
                <SelectValue placeholder="Estado" />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="ALL">Todos</SelectItem>
                {estadoOrder.map((e) => (
                  <SelectItem key={e} value={e}>
                    {estadoLabelMap[e]}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>
          <div>
            {/* htmlFor/id: o SelectTrigger do Radix é um <button role="combobox"> cujo texto
                interno o axe não conta como nome acessível — sem a associação explícita ele
                acusa `button-name` CRITICAL. Só atributo, zero pixel. */}
            <label htmlFor="filtro-tipo" className="text-xs font-medium text-muted-foreground mb-1 block">Tipo</label>
            <Select
              value={filtros.tipo ?? 'ALL'}
              onValueChange={(v) => filterChange('tipo', v === 'ALL' ? '' : v)}
            >
              <SelectTrigger id="filtro-tipo">
                <SelectValue placeholder="Tipo" />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="ALL">Todos</SelectItem>
                {tipos.map((t) => (
                  <SelectItem key={t.value} value={t.value}>
                    {t.label}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>
          <div>
            <label htmlFor="filtro-prioridade" className="text-xs font-medium text-muted-foreground mb-1 block">Prioridade</label>
            <Select
              value={filtros.prioridade ?? 'ALL'}
              onValueChange={(v) => filterChange('prioridade', v === 'ALL' ? '' : v)}
            >
              <SelectTrigger id="filtro-prioridade">
                <SelectValue placeholder="Prioridade" />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="ALL">Todas</SelectItem>
                <SelectItem value="URGENTE">Urgente</SelectItem>
                <SelectItem value="NORMAL">Normal</SelectItem>
              </SelectContent>
            </Select>
          </div>
        </PageFilters>

        {/* FILA — Card "Fila de aprovações" do protótipo: widget flush, contagem no badge,
            tabela densa (as classes do `density="dense"` do shared/DataTable, playbook ds-atomos 04). */}
        <Deferred data="aprovacoes" fallback={falhou ? <ErroAoCarregar titulo="Não foi possível carregar a fila de aprovações" tentarDeNovo={tentarDeNovo} /> : <Skeleton className="h-64 w-full" />}>
        <section data-contract="aprovacoes-fila-de-aprovacoes" aria-labelledby="aprovacoes-fila-titulo">
        <Card flush className="gap-3 py-4">
          <CardHeader>
            <CardTitle
              as="h2"
              id="aprovacoes-fila-titulo"
              badge={`(${aprovacoes?.total ?? 0} ${(aprovacoes?.total ?? 0) === 1 ? 'item' : 'itens'})`}
            >
              <Inline gap={2} align="center" className="min-w-0">
                <Check size={15} aria-hidden />
                <span>Fila de aprovações</span>
              </Inline>
            </CardTitle>
          </CardHeader>
          <CardContent>
            {rows.length === 0 ? (
              <EmptyState
                icon={activeChips.length > 0 || filtros.estado ? 'search-x' : 'inbox'}
                title={activeChips.length > 0 || filtros.estado ? 'Nenhum resultado' : 'Caixa vazia'}
                description={
                  activeChips.length > 0 || filtros.estado
                    ? 'Nenhuma intercorrência com esses filtros. Tente limpar os filtros ou ampliar a busca.'
                    : 'Nenhuma intercorrência foi registrada. Quando os colaboradores submeterem solicitações, elas aparecerão aqui.'
                }
                variant={activeChips.length > 0 || filtros.estado ? 'search' : 'default'}
                action={
                  activeChips.length > 0 || filtros.estado ? (
                    <Button variant="outline" size="sm" onClick={resetFilters}>
                      Limpar filtros
                    </Button>
                  ) : undefined
                }
              />
            ) : (
              <div className="overflow-x-auto">
                <table className="w-full">
                  <thead className="border-y border-border bg-muted/30 text-muted-foreground">
                    <tr>
                      {/* Coluna de seleção sempre presente (protótipo): só pendente entra no lote. */}
                      <th scope="col" className="w-[34px] px-2.5 py-2">
                        <Checkbox
                          checked={allPendentesSelected}
                          onCheckedChange={toggleAllPendentes}
                          disabled={pendentes.length === 0}
                          aria-label="Selecionar todas as pendentes"
                        />
                      </th>
                      <th scope="col" className={TH}>Colaborador</th>
                      <th scope="col" className={TH}>Tipo</th>
                      <th scope="col" className={TH}>Data / intervalo</th>
                      <th scope="col" className={TH}>Estado</th>
                      <th scope="col" className={TH}>Prioridade</th>
                      <th scope="col" className={TH}>Criada</th>
                      <th scope="col" className={`w-[236px] text-right ${TH}`}>Ação</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-border/60">
                    {rows.map((a) => {
                      const canActOn = a.estado === 'PENDENTE';
                      const isSelected = selectedIds.includes(a.id);
                      return (
                        <tr
                          key={a.id}
                          data-state={isSelected ? 'selected' : undefined}
                          className="hover:bg-primary/5 data-[state=selected]:bg-primary/5"
                        >
                          <td className={TD}>
                            <Checkbox
                              checked={isSelected}
                              disabled={!canActOn}
                              onCheckedChange={(v) =>
                                setSelectedIds((prev) =>
                                  v === true ? [...prev, a.id] : prev.filter((id) => id !== a.id),
                                )
                              }
                              aria-label={canActOn ? `Selecionar ${a.codigo}` : `${a.codigo}: só pendentes entram no lote`}
                              title={canActOn ? 'Selecionar' : 'Só pendentes entram no lote'}
                            />
                          </td>
                          <td className={TD}>
                            <span className="block font-semibold">{a.colaborador.nome}</span>
                            {a.colaborador.matricula && (
                              <small className="block text-xs text-muted-foreground">{a.colaborador.matricula}</small>
                            )}
                          </td>
                          <td className={TD}>
                            <span className="block">{tipoLabel(a.tipo, tipos)}</span>
                            {a.impacta_apuracao && (
                              <small className="block text-xs text-warning-fg">impacta apuração</small>
                            )}
                          </td>
                          <td className={TD}>
                            <span className="block font-mono tabular-nums">{a.data ?? '—'}</span>
                            <small className="block text-xs text-muted-foreground">
                              {a.dia_todo
                                ? 'Dia todo'
                                : a.intervalo_inicio
                                  ? `${a.intervalo_inicio} – ${a.intervalo_fim}`
                                  : '—'}
                            </small>
                          </td>
                          <td className={TD}>
                            <StatusBadge kind="intercorrencia" value={a.estado} />
                          </td>
                          <td className={TD}>
                            <StatusBadge kind="prioridade" value={a.prioridade} />
                          </td>
                          <td className={`${TD} text-muted-foreground`} title={a.created_at ?? ''}>
                            {a.created_at_human ?? '—'}
                          </td>
                          <td className={`${TD} text-right`}>
                            <Inline gap={1} justify="end">
                              <Button size="sm" variant="outline" asChild>
                                <Link href={`/ponto/intercorrencias/${a.id}`}>Ver</Link>
                              </Button>
                              {canActOn && (
                                <>
                                  <Button size="sm" onClick={() => setApproveTarget(a)}>
                                    Aprovar
                                  </Button>
                                  <Button size="sm" variant="destructive" onClick={() => setRejectTarget(a)}>
                                    Rejeitar
                                  </Button>
                                </>
                              )}
                            </Inline>
                          </td>
                        </tr>
                      );
                    })}
                  </tbody>
                </table>
              </div>
            )}

            {/* Paginação — no servidor, 20/pág (charter Goals). */}
            {(aprovacoes?.last_page ?? 1) > 1 && (
              <div className="flex items-center justify-between border-t border-border px-2.5 pt-3 text-xs">
                <span className="text-muted-foreground">
                  Página {aprovacoes?.current_page ?? 1} de {aprovacoes?.last_page ?? 1} · {aprovacoes?.total ?? 0}{' '}
                  item(s)
                </span>
                <div className="flex gap-1">
                  {(aprovacoes?.links ?? []).map((link, i) => (
                    <Button
                      key={i}
                      variant={link.active ? 'default' : 'outline'}
                      size="sm"
                      className="h-7 min-w-8 px-2 text-xs"
                      disabled={!link.url}
                      // D-14: partial reload — paginação só re-busca a página filtrada
                      onClick={() => link.url && router.get(link.url, {}, { preserveScroll: true, only: ['aprovacoes', 'filtros'] })}
                    >
                      <span dangerouslySetInnerHTML={{ __html: link.label }} />
                    </Button>
                  ))}
                </div>
              </div>
            )}
          </CardContent>
        </Card>
        </section>
        </Deferred>

        <FilaMobile itens={mobile} podeRecusar={pode_recusar_mobile} />

        {/* Rodapé legal — `<Legal />` do protótipo (`ponto-ui.jsx`), mesma linha do Painel. */}
        <Inline gap={2} asChild>
          <p className="pt-legal text-xs text-muted-foreground pt-1">
            <ShieldCheck size={13} aria-hidden />
            Registros protegidos pela Portaria MTP 671/2021 — marcações são imutáveis (append-only).
          </p>
        </Inline>
        </div>
      </div>

      {/* ==================== BulkActionBar ==================== */}
      <BulkActionBar selectedCount={selectedIds.length} onClear={() => setSelectedIds([])}>
        <Button
          size="sm"
          onClick={() => setBulkOpen(true)}
          disabled={processing}
          className="bg-success text-white hover:bg-success/90"
        >
          <CheckCheck size={14} className="mr-1" />
          Aprovar selecionadas
        </Button>
      </BulkActionBar>

      {/* ==================== Dialog: Aprovar em lote ==================== */}
      <AlertDialog open={bulkOpen} onOpenChange={(o) => !o && !processing && setBulkOpen(false)}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <Inline asChild gap={2}>
              <AlertDialogTitle>
                <CheckCheck size={16} className="text-success-fg" /> Aprovar em lote
              </AlertDialogTitle>
            </Inline>
            <AlertDialogDescription>
              Confirma a aprovação de <strong>{selectedIds.length}</strong>{' '}
              {selectedIds.length === 1 ? 'intercorrência selecionada' : 'intercorrências selecionadas'}?
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel disabled={processing}>Cancelar</AlertDialogCancel>
            <AlertDialogAction onClick={handleBulkApprove} disabled={processing}>
              {processing ? 'Aprovando…' : `Aprovar ${selectedIds.length}`}
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>

      {/* ==================== Dialog: Aprovar ==================== */}
      <AlertDialog open={approveTarget !== null} onOpenChange={(o) => !o && setApproveTarget(null)}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle className="flex items-center gap-2">
              <Check size={16} className="text-success-fg" /> Aprovar intercorrência
            </AlertDialogTitle>
            <AlertDialogDescription>
              Confirma a aprovação de <strong>{approveTarget?.codigo}</strong> de{' '}
              <strong>{approveTarget?.colaborador.nome}</strong>?
              {approveTarget?.impacta_apuracao && (
                <span className="block mt-2 text-xs text-warning-fg">
                  ⚠️ Esta intercorrência <strong>impacta a apuração</strong> — minutos de trabalho serão ajustados.
                </span>
              )}
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel disabled={processing}>Cancelar</AlertDialogCancel>
            <AlertDialogAction onClick={handleAprovar} disabled={processing}>
              {processing ? 'Aprovando…' : 'Aprovar'}
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>

      {/* ==================== Dialog: Rejeitar (com motivo) ==================== */}
      <Dialog open={rejectTarget !== null} onOpenChange={(o) => !o && (setRejectTarget(null), setRejectMotivo(''))}>
        <DialogContent>
          <form onSubmit={handleRejeitar}>
            <DialogHeader>
              <DialogTitle className="flex items-center gap-2">
                <X size={16} className="text-destructive" /> Rejeitar intercorrência
              </DialogTitle>
              <DialogDescription>
                <strong>{rejectTarget?.codigo}</strong> de <strong>{rejectTarget?.colaborador.nome}</strong>.
                Informe o motivo da rejeição — o colaborador será notificado.
              </DialogDescription>
            </DialogHeader>
            <div className="space-y-2 py-4">
              <Label htmlFor="motivo">Motivo da rejeição *</Label>
              <Textarea
                id="motivo"
                value={rejectMotivo}
                onChange={(e) => setRejectMotivo(e.target.value)}
                placeholder="Ex.: Anexo ilegível, pedido duplicado, etc."
                rows={4}
                required
                minLength={5}
                maxLength={500}
              />
              <p className="text-[10px] text-muted-foreground">
                {rejectMotivo.length}/500 · mínimo 5 caracteres
              </p>
            </div>
            <DialogFooter>
              <Button
                type="button"
                variant="outline"
                onClick={() => (setRejectTarget(null), setRejectMotivo(''))}
                disabled={processing}
              >
                Cancelar
              </Button>
              <Button type="submit" variant="destructive" disabled={processing}>
                {processing ? 'Rejeitando…' : 'Rejeitar'}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </>
  );
}

AprovacoesIndex.layout = (page: ReactNode) => (
  <AppShellV2 title="Aprovações · Ponto WR2" breadcrumbItems={[{ label: 'Ponto WR2' }, { label: 'Aprovações' }]}>
    {page}
  </AppShellV2>
);

function tipoLabel(value: string, tipos: Array<{ value: string; label: string }>): string {
  return tipos.find((t) => t.value === value)?.label ?? value;
}
