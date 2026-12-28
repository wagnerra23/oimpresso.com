// @memcofre
//   tela: /purchase-return
//   module: Compras
//   stories: thread compras/playbook/08 (Devoluções de compra) · onda 5 do roteiro Devolução V3.2
//   permissao: purchase.view | purchase.create
//
// Compras › Devoluções. Atrás da flag `useV2ComprasDevolucoes` (PurchaseReturnController::FLAG_V2);
// desligada, a rota segue na Blade `purchase_return/index`. `?legacy=1` abre a Blade com a flag ligada.
// Charter: ./Index.charter.md · Casos: ./Index.casos.md · RUNBOOK: memory/requisitos/Compras/_telas/RUNBOOK-purchase-return-index.md
//
// Onda 5 (2026-12-10): cada devolução ao fornecedor é uma ocorrência DC-0001 (ADR 0465 item 11), com
// estado. Estrutura do protótipo Devolução V3.2 (renderLista/abreGav, área Compras): cabeçalho com
// "Nova devolução de compra" · KPIs · abas "Todas" + estados com registro · tabela com a linha inteira
// clicável · gaveta com itens, nota de entrada, a devolução da compra e as ações do estado.
// A aba "Por compra" é a lista de antes (uma devolução por compra, com pagamento e devido), sem mudança.
//
// TELA DE VALOR (regra mestre). Todo número chega do servidor já formatado (`*_texto`, `num_f`). A tela
// não calcula, não formata e não soma valor. Gravar e cancelar vão ao servidor
// (OcorrenciaDevolucaoCompra), que é quem mexe em estoque e valor.
//
// Onda 6 (2026-12-11): seção "NF-e de devolução" na gaveta (_components/NfeDevolucaoCompra.tsx), atrás
// da flag NFEBRASIL_DEVOLUCAO_COMPRA: prévia, emitir, cancelar a NF-e e trocar regime e parâmetros.
//
// Onda 7 (2026-12-11): estado "Expedida" (aba e etiqueta) e, na gaveta, as seções "Estoque" (a expedir
// ou expedida, e de quais locais) e "Acerto no Financeiro" (_components/ExpedicaoEAcertoGaveta.tsx),
// atrás da chave COMPRAS_DEVOLUCAO_EXPEDICAO. Abrir a gaveta acerta o estoque pela NF-e no servidor.
// Devolução a expedir sem NF-e valendo: "Registrar saída" à mão (_components/RegistrarSaida.tsx).

import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, Head, Link, router } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { ExternalLink, Search } from 'lucide-react';
import { toast } from 'sonner';
import type { ColumnDef } from '@tanstack/react-table';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Badge } from '@/Components/ui/badge';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { PageHeader } from '@/Components/PageHeader';
import KpiCard from '@/Components/shared/KpiCard';
import EmptyState from '@/Components/shared/EmptyState';
import DataTable from '@/Components/shared/DataTable';
import { Grid, Inline, Stack } from '@/Components/layout';
import { fmtQtd } from '@/Pages/Sells/_components/v3/numeros';
import { enviar } from '@/Pages/SellReturn/Ocorrencias/_components/ocorrencia';
import NfeDevolucaoCompra, { type NfeDaGaveta } from './_components/NfeDevolucaoCompra';
import { AcertoNaGavetaSecao, ExpedicaoNaGavetaSecao } from './_components/ExpedicaoEAcertoGaveta';
import type { AcertoNaGaveta, ExpedicaoNaGaveta } from './_components/acertoCompra';

// ──────────────────────────────────────────────────────────────
// TIPOS — paridade PurchaseReturnController@index + ConsultaDevolucoesCompra
// ──────────────────────────────────────────────────────────────
export interface Devolucao {
  id: number;
  data: string | null;
  ref: string;
  compra_origem: string | null;
  local: string;
  fornecedor: string;
  pagamento: string;
  pagamento_rotulo: string;
  total: number;
  total_texto: string;
  devido: number;
  devido_texto: string;
}
interface Lista {
  linhas: Devolucao[];
  truncado: boolean;
  por_pagamento: { rotulo: string; quantidade: number }[];
}
interface Aba {
  estado: string;
  rotulo: string;
  n: number;
}
interface Ocorrencia {
  id: number;
  numero: string;
  data: string | null;
  fornecedor: string | null;
  compra_id: number;
  compra_ref: string;
  nota: string | null;
  motivo: string | null;
  itens: number;
  total: number;
  total_texto: string;
  estado: string;
  estado_rotulo: string;
  legado: boolean;
}
interface Detalhe {
  id: number;
  numero: string;
  estado: string;
  estado_rotulo: string;
  legado: boolean;
  motivo: string | null;
  criada_em: string | null;
  efetivada_em: string | null;
  cancelada_em: string | null;
  motivo_cancelamento: string | null;
  por: string | null;
  fornecedor: string | null;
  compra: { id: number; ref_no: string; data: string | null; local: string | null };
  nota: { chave: string; numero: string; serie: string } | null;
  itens: { produto: string; sku: string | null; quantidade: number; unidade: string; preco_texto: string; total_texto: string; local_saida?: string | null }[];
  antes_imposto_texto: string;
  desconto_texto: string | null;
  imposto_texto: string;
  /** Onda 7: frete e despesas da compra, na proporção do devolvido. */
  acrescimos_texto: string | null;
  /** Ao registrar, foi dito que o fornecedor não devolve o frete. */
  sem_frete: boolean;
  total: number;
  total_texto: string;
  devolucao_compra: {
    id: number;
    ref_no: string;
    total_texto: string;
    pago_texto: string;
    /** Abatido da conta da compra ou recebido pelo Financeiro. */
    acertado_texto?: string | null;
    devido_texto: string;
    pagamento: string;
    pagamento_rotulo: string;
  } | null;
  acoes: { continuar: boolean; excluir: boolean; cancelar: boolean };
  /** Onda 6: NF-e de devolução de compra. Ausente/null = flag desligada, sem permissão fiscal ou devolução antiga. */
  nfe?: NfeDaGaveta | null;
  /** Onda 7: como a mercadoria sai e se já saiu. Null no rascunho. */
  expedicao?: ExpedicaoNaGaveta | null;
  /** Onda 7: o acerto no Financeiro. Null = devolução sem acerto (antes da onda 7 ou chave desligada). */
  financeiro?: AcertoNaGaveta | null;
}
interface Props {
  filtros: { location_id: string | null; estado: string; q: string };
  abas: Aba[];
  kpis: { registradas_mes: number; em_andamento: number; valor_mes: number; valor_mes_texto: string };
  ocorrencias: { linhas: Ocorrencia[]; truncado: boolean } | null;
  detalhe: Detalhe | null;
  permissions: { registrar: boolean };
  devolucoes?: Lista;
  opcoes?: { locais: Record<string, string> };
}

const POR_COMPRA = 'por_compra';
const TODOS = '__todos__';
const TOM_ESTADO: Record<string, 'outline' | 'success' | 'warning' | 'info'> = {
  rascunho: 'outline',
  concluida: 'success',
  cancelada: 'outline',
  expedida: 'info',
};
const TOM_PAGAMENTO: Record<string, 'default' | 'secondary' | 'outline'> = { paid: 'default', partial: 'secondary', due: 'outline' };

function EstadoBadge({ estado, rotulo }: { estado: string; rotulo: string }) {
  return (
    <Badge variant={TOM_ESTADO[estado] ?? 'outline'} dot>
      {rotulo}
    </Badge>
  );
}

// ──────────────────────────────────────────────────────────────
// GAVETA
// ──────────────────────────────────────────────────────────────
function Gaveta({ detalhe, onFechar }: { detalhe: Detalhe | null; onFechar: () => void }) {
  const [enviando, setEnviando] = useState(false);
  const [cancelando, setCancelando] = useState(false);
  const [motivo, setMotivo] = useState('');

  useEffect(() => {
    setCancelando(false);
    setMotivo('');
  }, [detalhe?.id, detalhe?.estado]);

  const agir = async (url: string, metodo: 'POST' | 'DELETE', corpo?: unknown) => {
    setEnviando(true);
    const r = await enviar(url, metodo, corpo);
    setEnviando(false);
    if (!r.ok) {
      toast.error(r.mensagem);
      return;
    }
    toast.success(metodo === 'DELETE' ? 'Rascunho excluído.' : detalhe?.expedicao && !detalhe.expedicao.saiu ? 'Devolução cancelada.' : 'Devolução cancelada. A mercadoria voltou ao estoque.');
    router.reload({ only: ['abas', 'kpis', 'ocorrencias', 'detalhe', 'devolucoes'] });
  };

  return (
    <Sheet open={detalhe !== null} onOpenChange={(aberto) => !aberto && onFechar()}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-lg" data-contract="gaveta">
        {detalhe && (
          <>
            <SheetHeader>
              <Inline gap={2}>
                <EstadoBadge estado={detalhe.estado} rotulo={detalhe.estado_rotulo} />
                {detalhe.legado && <span className="text-xs text-muted-foreground">gravada pela tela antiga</span>}
              </Inline>
              <SheetTitle className="font-mono">{detalhe.numero}</SheetTitle>
              <SheetDescription>
                {detalhe.fornecedor ?? 'Sem fornecedor'} · {detalhe.criada_em ?? '—'}
              </SheetDescription>
            </SheetHeader>

            <Stack gap={4} className="px-4 text-sm">
              <section aria-labelledby="gav-origem" data-contract="gaveta-origem">
                <h3 id="gav-origem" className="mb-1 text-xs font-semibold uppercase text-muted-foreground">Origem</h3>
                <p>
                  Compra{' '}
                  <Link href={`/purchases/${detalhe.compra.id}`} className="font-mono font-semibold">
                    {detalhe.compra.ref_no || `#${detalhe.compra.id}`}
                  </Link>
                  {detalhe.compra.data ? ` · ${detalhe.compra.data}` : ''}
                  {detalhe.compra.local ? ` · ${detalhe.compra.local}` : ''}
                </p>
                <p className="text-muted-foreground">
                  {detalhe.nota ? (
                    <>
                      Nota de entrada: NF-e {detalhe.nota.numero} · série {detalhe.nota.serie}
                    </>
                  ) : (
                    'Sem NF-e do fornecedor ligada à compra.'
                  )}
                </p>
                {detalhe.motivo && <p>Motivo: {detalhe.motivo}</p>}
              </section>

              <section aria-labelledby="gav-itens">
                <h3 id="gav-itens" className="mb-1 text-xs font-semibold uppercase text-muted-foreground">Itens devolvidos</h3>
                <ul className="divide-y divide-[var(--border-2)]">
                  {detalhe.itens.map((i, n) => (
                    <li key={`${i.produto}-${n}`} className="py-2">
                      <Inline justify="between" gap={2}>
                        <strong className="min-w-0 break-words">{i.produto}</strong>
                        <span className="font-mono">{i.total_texto}</span>
                      </Inline>
                      <span className="text-xs text-muted-foreground">
                        {fmtQtd(i.quantidade)} {i.unidade} × {i.preco_texto}
                        {i.sku ? ` · ${i.sku}` : ''}
                        {i.local_saida ? ` · sai de ${i.local_saida}` : ''}
                      </span>
                    </li>
                  ))}
                </ul>
              </section>

              <section aria-labelledby="gav-valores" data-contract="gaveta-valores">
                <h3 id="gav-valores" className="mb-1 text-xs font-semibold uppercase text-muted-foreground">Valores</h3>
                <Grid asChild cols={2} gap={1}>
                  <dl>
                    <dt className="text-muted-foreground">Itens</dt>
                    <dd className="text-right font-mono">{detalhe.antes_imposto_texto}</dd>
                    {detalhe.desconto_texto && (
                      <>
                        <dt className="text-muted-foreground">Desconto da compra (proporcional)</dt>
                        <dd className="text-right font-mono">− {detalhe.desconto_texto}</dd>
                      </>
                    )}
                    <dt className="text-muted-foreground">Imposto da compra</dt>
                    <dd className="text-right font-mono">{detalhe.imposto_texto}</dd>
                    {detalhe.acrescimos_texto && (
                      <>
                        <dt className="text-muted-foreground">{detalhe.sem_frete ? 'Despesas da compra (proporcional)' : 'Frete e despesas da compra (proporcional)'}</dt>
                        <dd className="text-right font-mono">{detalhe.acrescimos_texto}</dd>
                      </>
                    )}
                    <dt className="font-semibold">Total</dt>
                    <dd className="text-right font-mono font-semibold">{detalhe.total_texto}</dd>
                  </dl>
                </Grid>
                {detalhe.sem_frete && (
                  <p className="text-xs text-muted-foreground" data-contract="sem-frete">
                    O frete da compra não volta nesta devolução.
                  </p>
                )}
              </section>

              {detalhe.devolucao_compra && (
                <section aria-labelledby="gav-acumulado" data-contract="gaveta-devolucao-compra">
                  <h3 id="gav-acumulado" className="mb-1 text-xs font-semibold uppercase text-muted-foreground">Devolução da compra</h3>
                  <p className="text-xs text-muted-foreground">
                    A soma das devoluções desta compra fica na devolução {detalhe.devolucao_compra.ref_no}, que o fornecedor paga.
                  </p>
                  <Grid asChild cols={2} gap={1}>
                    <dl>
                      <dt className="text-muted-foreground">Total</dt>
                      <dd className="text-right font-mono">{detalhe.devolucao_compra.total_texto}</dd>
                      <dt className="text-muted-foreground">Recebido</dt>
                      <dd className="text-right font-mono">{detalhe.devolucao_compra.pago_texto}</dd>
                      {detalhe.devolucao_compra.acertado_texto && (
                        <>
                          <dt className="text-muted-foreground">Acertado no Financeiro</dt>
                          <dd className="text-right font-mono">{detalhe.devolucao_compra.acertado_texto}</dd>
                        </>
                      )}
                      <dt className="text-muted-foreground">A receber</dt>
                      <dd className="text-right font-mono">{detalhe.devolucao_compra.devido_texto}</dd>
                      <dt className="text-muted-foreground">Situação</dt>
                      <dd className="text-right">
                        <Badge variant={TOM_PAGAMENTO[detalhe.devolucao_compra.pagamento] ?? 'outline'}>{detalhe.devolucao_compra.pagamento_rotulo}</Badge>
                      </dd>
                    </dl>
                  </Grid>
                </section>
              )}

              {detalhe.expedicao && <ExpedicaoNaGavetaSecao expedicao={detalhe.expedicao} ocorrenciaId={detalhe.id} />}

              {detalhe.financeiro && <AcertoNaGavetaSecao acerto={detalhe.financeiro} saiu={detalhe.expedicao?.saiu ?? true} />}

              {detalhe.nfe && <NfeDevolucaoCompra ocorrenciaId={detalhe.id} compraId={detalhe.compra.id} nfe={detalhe.nfe} />}

              <section aria-labelledby="gav-tempo">
                <h3 id="gav-tempo" className="mb-1 text-xs font-semibold uppercase text-muted-foreground">Linha do tempo</h3>
                <ul className="text-xs text-muted-foreground">
                  <li>Registrada em {detalhe.criada_em ?? '—'}{detalhe.por ? ` por ${detalhe.por}` : ''}</li>
                  {detalhe.efetivada_em && <li>{detalhe.expedicao && detalhe.expedicao.modo !== 'conclusao_antiga' ? `Concluída em ${detalhe.efetivada_em}` : `Saiu do estoque em ${detalhe.efetivada_em}`}</li>}
                  {detalhe.expedicao?.expedida_em && detalhe.expedicao.modo !== 'conclusao_antiga' && <li>Saiu do estoque em {detalhe.expedicao.expedida_em}</li>}
                  {detalhe.cancelada_em && (
                    <li>
                      Cancelada em {detalhe.cancelada_em}
                      {detalhe.motivo_cancelamento ? `: ${detalhe.motivo_cancelamento}` : ''}
                    </li>
                  )}
                </ul>
              </section>

              {cancelando && (
                <Stack gap={1} data-contract="cancelar-motivo">
                  <Label htmlFor="motivo-cancelar">Por que cancelar?</Label>
                  <Textarea id="motivo-cancelar" value={motivo} onChange={(e) => setMotivo(e.target.value)} rows={2} maxLength={255} />
                  <span className="text-xs text-muted-foreground">
                    {detalhe.expedicao && !detalhe.expedicao.saiu
                      ? 'A mercadoria ainda não saiu: o estoque não muda. A devolução da compra é recalculada.'
                      : 'A mercadoria volta ao estoque do local de onde saiu e a devolução da compra é recalculada.'}
                    {detalhe.financeiro?.aplicada && !detalhe.financeiro.desfeita ? ' O acerto no Financeiro é desfeito.' : ''}
                  </span>
                </Stack>
              )}
            </Stack>

            <SheetFooter data-contract="acoes">
              {detalhe.acoes.continuar && (
                <Button asChild>
                  <Link href={`/purchase-return/compra/${detalhe.compra.id}?rascunho=${detalhe.id}`}>Continuar rascunho</Link>
                </Button>
              )}
              {detalhe.acoes.excluir && (
                <Button variant="outline" disabled={enviando} onClick={() => agir(`/purchase-return/ocorrencia/${detalhe.id}`, 'DELETE')}>
                  Excluir rascunho
                </Button>
              )}
              {detalhe.acoes.cancelar &&
                (cancelando ? (
                  <Button
                    variant="destructive"
                    disabled={enviando || motivo.trim().length < 3}
                    onClick={() => agir(`/purchase-return/ocorrencia/${detalhe.id}/cancelar`, 'POST', { motivo: motivo.trim() })}
                  >
                    Confirmar cancelamento
                  </Button>
                ) : (
                  <Button variant="outline" onClick={() => setCancelando(true)}>
                    Cancelar devolução
                  </Button>
                ))}
              <Button variant="ghost" onClick={onFechar}>
                Fechar
              </Button>
            </SheetFooter>
          </>
        )}
      </SheetContent>
    </Sheet>
  );
}

// ──────────────────────────────────────────────────────────────
// ABA "POR COMPRA" — a lista de antes, sem mudança (uma devolução por compra)
// ──────────────────────────────────────────────────────────────
function PorCompra({ filtros, devolucoes, opcoes }: Pick<Props, 'filtros' | 'devolucoes' | 'opcoes'>) {
  const linhas = useMemo(() => devolucoes?.linhas ?? [], [devolucoes]);
  const [q, setQ] = useState('');

  // O filtro de local é do servidor: o mesmo SQL recebe o mesmo parâmetro da Blade.
  const filtrarLocal = (v: string | null) => {
    router.get('/purchase-return', { estado: POR_COMPRA, ...(v ? { location_id: v } : {}) }, { only: ['devolucoes', 'filtros'], preserveState: true, preserveScroll: true, replace: true });
  };

  const termo = q.trim().toLowerCase();
  const visiveis = linhas.filter((d) => !termo || `${d.ref} ${d.compra_origem ?? ''} ${d.fornecedor}`.toLowerCase().includes(termo));

  const colunas: ColumnDef<Devolucao, unknown>[] = [
    { id: 'data', header: 'Data', meta: { mono: true }, cell: ({ row: { original: d } }) => d.data ?? '—' },
    { id: 'ref', header: 'Nº de referência', meta: { mono: true }, cell: ({ row: { original: d } }) => <span className="font-medium">{d.ref}</span> },
    { id: 'origem', header: 'Compra de origem', meta: { mono: true }, cell: ({ row: { original: d } }) => d.compra_origem ?? '—' },
    { id: 'local', header: 'Local', cell: ({ row: { original: d } }) => d.local },
    { id: 'fornecedor', header: 'Fornecedor', cell: ({ row: { original: d } }) => d.fornecedor || '—' },
    { id: 'pagamento', header: 'Status do pagamento', cell: ({ row: { original: d } }) => <Badge variant={TOM_PAGAMENTO[d.pagamento] ?? 'outline'}>{d.pagamento_rotulo}</Badge> },
    { id: 'total', header: 'Valor total', meta: { align: 'right', mono: true }, cell: ({ row: { original: d } }) => d.total_texto },
    { id: 'devido', header: 'Valor devido', meta: { align: 'right', mono: true }, cell: ({ row: { original: d } }) => d.devido_texto },
  ];

  return (
    <Stack gap={4}>
      <Stack data-contract="devolucoes-aviso" gap={1} className="rounded-[8px] border border-[color-mix(in_oklab,var(--accent)_22%,transparent)] bg-[color-mix(in_oklab,var(--accent)_6%,transparent)] px-3.5 py-3">
        <strong className="text-[13px] font-semibold">Uma linha por compra</strong>
        <span className="text-[12.5px] text-[var(--text-dim)]">A soma das devoluções de cada compra, com o que o fornecedor já pagou e o que falta.</span>
      </Stack>

      <Deferred data="devolucoes" fallback={null}>
        {devolucoes && devolucoes.por_pagamento.length > 0 ? (
          <Inline data-contract="devolucoes-kpis" gap={4} wrap>
            {devolucoes.por_pagamento.map((p) => (
              <Stack key={p.rotulo} gap={0} className="min-w-40 rounded-[8px] border bg-[var(--surface)] px-3 py-2.5">
                <span className="text-[10.5px] uppercase tracking-[0.06em] text-[var(--text-mute)]">{p.rotulo}</span>
                <strong className="text-[19px] font-semibold tracking-[-0.01em]">{p.quantidade}</strong>
              </Stack>
            ))}
          </Inline>
        ) : null}
      </Deferred>

      <Inline data-contract="devolucoes-filtros" wrap gap={2}>
        <div className="relative min-w-64 flex-1">
          <Search className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
          <Input className="cw-input-icon-left" value={q} onChange={(e) => setQ(e.target.value)}
            placeholder="Buscar devolução, compra ou fornecedor…" aria-label="Buscar devolução, compra ou fornecedor" />
        </div>
        <Deferred data="opcoes" fallback={null}>
          <Select value={filtros.location_id ?? TODOS} onValueChange={(v) => filtrarLocal(v === TODOS ? null : v)}>
            <SelectTrigger className="w-48" aria-label="Local"><SelectValue placeholder="Local" /></SelectTrigger>
            <SelectContent>
              <SelectItem value={TODOS}>Local: todos</SelectItem>
              {Object.entries(opcoes?.locais ?? {}).filter(([v]) => v !== '').map(([v, l]) => <SelectItem key={v} value={v}>{l}</SelectItem>)}
            </SelectContent>
          </Select>
        </Deferred>
      </Inline>

      <Deferred data="devolucoes" fallback={<p className="py-6 text-sm text-muted-foreground">Carregando devoluções…</p>}>
        {linhas.length > 0 ? (
          <Stack gap={2}>
            <div data-contract="devolucoes-table">
              <DataTable columns={colunas} data={visiveis} caption="Devoluções de compra por compra" rowKey={(d) => d.id}
                emptyMessage="Nenhuma devolução com esse termo." />
            </div>
            {devolucoes?.truncado && (
              <p className="text-sm">
                A lista mostra as devoluções mais recentes. Para ver todas, <a className="font-medium underline" href="/purchase-return?legacy=1">abra a tela clássica</a>.
              </p>
            )}
          </Stack>
        ) : (
          <div data-contract="vazio">
            <EmptyState title="Nenhuma devolução de compra" description="Devoluções com esse filtro aparecem aqui." />
          </div>
        )}
      </Deferred>
    </Stack>
  );
}

// ──────────────────────────────────────────────────────────────
// PÁGINA
// ──────────────────────────────────────────────────────────────
export default function DevolucoesCompraIndex({ filtros, abas, kpis, ocorrencias, detalhe, permissions, devolucoes, opcoes }: Props) {
  const total = abas.reduce((s, a) => s + a.n, 0);
  const porCompra = filtros.estado === POR_COMPRA;
  // Protótipo: "Todas" e, depois, só os estados com registro (mais o escolhido, para não sumir).
  const visiveis = abas.filter((a) => a.n > 0 || a.estado === filtros.estado);
  const [q, setQ] = useState(filtros.q);
  const busca = useRef<HTMLInputElement>(null);

  useEffect(() => {
    const k = (e: KeyboardEvent) => {
      if (/^(INPUT|TEXTAREA|SELECT)$/.test((e.target as HTMLElement).tagName)) return;
      if (e.key === '/') {
        e.preventDefault();
        busca.current?.focus();
      }
    };
    document.addEventListener('keydown', k);
    return () => document.removeEventListener('keydown', k);
  }, []);

  const irPara = (params: Record<string, string | number | undefined>) =>
    router.get('/purchase-return', params, { preserveState: true, preserveScroll: true });
  const abrir = (id: number) =>
    router.get('/purchase-return', { estado: filtros.estado || 'todas', q: filtros.q || undefined, ver: id }, { only: ['detalhe'], preserveState: true, preserveScroll: true });
  const fechar = () =>
    router.get('/purchase-return', { estado: filtros.estado || 'todas', q: filtros.q || undefined }, { only: ['detalhe'], preserveState: true, preserveScroll: true });
  const buscar = (e: FormEvent) => {
    e.preventDefault();
    irPara({ estado: filtros.estado || 'todas', q: q.trim() || undefined });
  };

  const colunas: ColumnDef<Ocorrencia, unknown>[] = [
    {
      id: 'numero',
      header: 'Número',
      cell: ({ row: { original: o } }) => (
        <Stack gap={0}>
          <span className="font-mono font-semibold">{o.numero}</span>
          <span className="text-xs text-muted-foreground">{o.data ?? '—'}</span>
        </Stack>
      ),
    },
    {
      id: 'fornecedor',
      header: 'Fornecedor · nota de entrada',
      cell: ({ row: { original: o } }) => (
        <Stack gap={0}>
          <strong className="font-medium">{o.fornecedor ?? '—'}</strong>
          <span className="text-xs text-muted-foreground">
            {o.nota ? `NF-e ${o.nota} (entrada)` : 'sem NF-e ligada'} · compra {o.compra_ref || `#${o.compra_id}`}
          </span>
        </Stack>
      ),
    },
    {
      id: 'motivo',
      header: 'Resolução · motivo',
      cell: ({ row: { original: o } }) => (
        <Stack gap={0}>
          <span>Devolução{o.legado ? ' (tela antiga)' : ''}</span>
          <span className="text-xs text-muted-foreground">{o.motivo ?? `${o.itens} ${o.itens === 1 ? 'item' : 'itens'}`}</span>
        </Stack>
      ),
    },
    { id: 'total', header: 'Valor', meta: { align: 'right', mono: true }, cell: ({ row: { original: o } }) => o.total_texto },
    { id: 'estado', header: 'Estado', cell: ({ row: { original: o } }) => <EstadoBadge estado={o.estado} rotulo={o.estado_rotulo} /> },
  ];

  return (
    <>
      <Head title="Devoluções de compra" />

      <div data-contract="page-header">
        <PageHeader
          title="Devoluções de compra"
          subtitle={`${total} ${total === 1 ? 'devolução' : 'devoluções'} · ${kpis.em_andamento} em andamento · ${kpis.valor_mes_texto} devolvidos no mês`}
          actions={
            <Inline gap={2}>
              <Button asChild variant="outline">
                <a href="/purchase-return?legacy=1">
                  <ExternalLink className="size-4" /> Tela clássica
                </a>
              </Button>
              {permissions.registrar && (
                <Button asChild>
                  <Link href="/purchase-return/nova" title="Ache a NF-e de entrada pela chave, pelo número ou pelo XML">
                    Nova devolução de compra
                  </Link>
                </Button>
              )}
            </Inline>
          }
        />
      </div>

      <Grid data-contract="kpis" min="sm" gap={4} className="mt-4 px-6">
        <KpiCard label="Registradas" value={kpis.registradas_mes} description="devoluções no mês" />
        <KpiCard label="Em andamento" value={kpis.em_andamento} description="rascunhos esperando conclusão" tone={kpis.em_andamento > 0 ? 'warning' : 'default'} />
        <KpiCard label="Valor devolvido" value={kpis.valor_mes_texto} description="devoluções concluídas no mês" />
      </Grid>

      <Inline asChild wrap gap={1} align="end" className="mt-6 border-y border-[var(--border)] px-6">
        <nav aria-label="Filtrar por estado" data-contract="abas">
          {[{ estado: '', rotulo: 'Todas', n: total }, ...visiveis, { estado: POR_COMPRA, rotulo: 'Por compra', n: null as number | null }].map((a) => {
            const ativa = a.estado === filtros.estado;
            return (
              <button
                key={a.estado || 'todas'}
                type="button"
                aria-current={ativa ? 'page' : undefined}
                onClick={() => irPara({ estado: a.estado || 'todas', q: a.estado === POR_COMPRA ? undefined : filtros.q || undefined })}
                className={`-mb-px border-b-2 px-3 py-2 text-[13px] font-medium ${
                  ativa ? 'border-[var(--accent)] text-[var(--text)]' : 'border-transparent text-[var(--text-dim)] hover:text-[var(--text)]'
                }`}
              >
                {a.rotulo} {a.n !== null && <span className="ml-1 font-mono text-xs text-[var(--text-dim)]">{a.n}</span>}
              </button>
            );
          })}
        </nav>
      </Inline>

      <div data-contract="lista" className="mt-4 px-6 pb-6">
        {porCompra ? (
          <PorCompra filtros={filtros} devolucoes={devolucoes} opcoes={opcoes} />
        ) : (
          <Stack gap={3}>
            <form onSubmit={buscar} role="search" className="relative max-w-md">
              <Search className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
              <Input ref={busca} className="cw-input-icon-left" value={q} onChange={(e) => setQ(e.target.value)}
                placeholder="Número, fornecedor ou nota" aria-label="Buscar por número, fornecedor ou nota" />
            </form>
            {(ocorrencias?.linhas.length ?? 0) === 0 && !filtros.q ? (
              <EmptyState
                icon="inbox"
                title={filtros.estado ? 'Nenhum registro neste estado' : 'Nenhuma devolução registrada nesta tela'}
                description={filtros.estado ? 'Escolha outra aba para ver os demais.' : 'Use "Nova devolução de compra" e ache a NF-e de entrada. As devoluções de antes estão em "Por compra".'}
              />
            ) : (
              <DataTable
                columns={colunas}
                data={ocorrencias?.linhas ?? []}
                caption="Devoluções de compra (ocorrências)"
                rowKey={(o) => o.id}
                emptyMessage="Nada com essa busca. Confira o número, o fornecedor ou a nota."
                onRowClick={(o) => abrir(o.id)}
              />
            )}
            {ocorrencias?.truncado && <p className="text-sm text-muted-foreground">A lista mostra as 300 mais recentes. Use a busca para achar as outras.</p>}
          </Stack>
        )}
      </div>

      <Gaveta detalhe={detalhe} onFechar={fechar} />
    </>
  );
}

// Layout persistente: o menu fica montado entre as telas (UC-SHELL-13).
DevolucoesCompraIndex.layout = (page: ReactNode) => (
  <AppShellV2 title="Devoluções de compra" breadcrumbItems={[{ label: 'Compras' }, { label: 'Devoluções' }]}>{page}</AppShellV2>
);
