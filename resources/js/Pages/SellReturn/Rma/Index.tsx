// SellReturn/Rma/Index — RMA: envio ao fabricante (/vendas/devolucoes/rma).
// Devolução V3.2 · onda 5 (2026-12-09, decisão do Luiz "rma OK"): um RMA por fornecedor, com itens
// que o cliente devolveu. Lista com abas por estado e gaveta (?ver=) com os itens, o fornecedor e as
// ações do estado: Enviar (o estoque sai do local) · Resolver (substituído: o estoque volta;
// creditado: título a receber do fornecedor; recusado: fica fora) · Cancelar (o envio é desfeito).
// O RMA nasce na gaveta da ocorrência (RmaDaGaveta, "Enviar ao fabricante").
// Mesmo padrão visual de SellReturn/Ocorrencias/Index (cabeçalho, abas, tabela, gaveta).
// REGRA MESTRE: a tela só lê; estoque e valor são do servidor (RmaDaDevolucao).
// Refs: Index.charter.md · Index.casos.md (UC-RMA-*) · ADR 0465 · ADR 0093

import { useEffect, useState, type ReactNode } from 'react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, Link, router } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { toast } from 'sonner';
import { PageHeader } from '@/Components/PageHeader';
import SubNav from '@/Components/shared/SubNav';
import EmptyState from '@/Components/shared/EmptyState';
import DataTable, { type PaginatorShape } from '@/Components/shared/DataTable';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { Segmented } from '@/Components/ui/segmented';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { fmtDataBr as fmtData, hojeLocal } from '@/Lib/datetime-br';
import { parseDecimalPtBR } from '@/Lib/numberPtBR';
import { fmtQtd } from '@/Pages/Sells/_components/v3/numeros';
import { enviar, fmtBRL } from '../Ocorrencias/_components/ocorrencia';

// ──────────────────────────────────────────────────────────────
// TIPOS — paridade DevolucaoRmaController@index
// ──────────────────────────────────────────────────────────────
interface Aba {
  estado: string;
  rotulo: string;
  n: number;
}

interface Linha {
  id: number;
  numero: string;
  estado: string;
  data: string;
  enviado_em: string | null;
  resolvido_em: string | null;
  fornecedor: string | null;
  itens: number;
  custo: number;
  valor_credito: number | null;
}

interface ItemRma {
  id: number;
  produto: string;
  sku: string | null;
  unidade: string;
  quantidade: number;
  custo: number;
  onde: string;
  em_perdas: boolean;
  ocorrencia_id: number;
  ocorrencia_numero: string;
}

interface DetalheRma {
  id: number;
  numero: string;
  estado: string;
  fornecedor: string | null;
  observacao: string | null;
  autor: string | null;
  criado_em: string;
  enviado_em: string | null;
  resolvido_em: string | null;
  motivo_cancelamento: string | null;
  valor_credito: number | null;
  custo: number;
  itens: ItemRma[];
  ajuste: { id: number; numero: string } | null;
  titulo: { id: number; numero: string; vencimento: string; valor: number; aberto: number; status: string } | null;
  tem_perdas: boolean;
  acoes: { enviar: boolean; resolver: boolean; substituir: boolean; creditar: boolean; cancelar: boolean };
}

interface Props {
  abas: Aba[];
  rmas: PaginatorShape<Linha>;
  detalhe: DetalheRma | null;
  filtros: { estado: string; q: string };
  financeiro: boolean;
}

/** Rótulo e tom de cada estado (DevolucaoRma::ESTADOS). */
const ESTADOS_RMA: Record<string, { rotulo: string; tom: 'outline' | 'warning' | 'success' | 'info' | 'danger' }> = {
  aberto: { rotulo: 'Aberto', tom: 'outline' },
  enviado: { rotulo: 'Enviado', tom: 'warning' },
  substituido: { rotulo: 'Substituído', tom: 'success' },
  creditado: { rotulo: 'Creditado', tom: 'success' },
  recusado: { rotulo: 'Recusado', tom: 'danger' },
  cancelado: { rotulo: 'Cancelado', tom: 'outline' },
};

const NAV_VENDAS = [
  { label: 'Vendas', href: '/sells', inertia: true },
  { label: 'Caixa do dia', href: '/vendas/caixa', inertia: true },
  { label: 'Devoluções', href: '/vendas/devolucoes', inertia: true },
  { label: 'RMA', href: '/vendas/devolucoes/rma', inertia: true },
];

type Resultado = 'substituido' | 'creditado' | 'recusado';

function EstadoRma({ estado }: { estado: string }) {
  const e = ESTADOS_RMA[estado] ?? { rotulo: estado, tom: 'outline' as const };
  return (
    <Badge variant={e.tom} dot>
      {e.rotulo}
    </Badge>
  );
}

const colunas: ColumnDef<Linha>[] = [
  {
    accessorKey: 'numero',
    header: 'Número',
    meta: { mono: true },
    cell: ({ row }) => (
      <Stack gap={0}>
        <strong>{row.original.numero}</strong>
        <span className="text-xs text-muted-foreground">{fmtData(row.original.data)}</span>
      </Stack>
    ),
  },
  {
    accessorKey: 'fornecedor',
    header: 'Fornecedor',
    cell: ({ row }) => (
      <Stack gap={0}>
        <strong>{row.original.fornecedor ?? '—'}</strong>
        <span className="text-xs text-muted-foreground">
          {row.original.itens} {row.original.itens === 1 ? 'item' : 'itens'}
        </span>
      </Stack>
    ),
  },
  {
    accessorKey: 'custo',
    header: 'Custo',
    meta: { align: 'right', mono: true },
    cell: ({ row }) => fmtBRL(row.original.custo),
  },
  {
    accessorKey: 'valor_credito',
    header: 'Crédito',
    meta: { align: 'right', mono: true },
    cell: ({ row }) => (row.original.valor_credito === null ? '—' : fmtBRL(row.original.valor_credito)),
  },
  { accessorKey: 'estado', header: 'Estado', cell: ({ row }) => <EstadoRma estado={row.original.estado} /> },
];

// ──────────────────────────────────────────────────────────────
// GAVETA
// ──────────────────────────────────────────────────────────────
function GavetaRma({ detalhe, financeiro, onFechar }: { detalhe: DetalheRma | null; financeiro: boolean; onFechar: () => void }) {
  const [enviando, setEnviando] = useState(false);
  const [resolvendo, setResolvendo] = useState(false);
  const [resultado, setResultado] = useState<Resultado>('substituido');
  const [valor, setValor] = useState('');
  const [vencimento, setVencimento] = useState(hojeLocal());
  const [cancelando, setCancelando] = useState(false);
  const [motivo, setMotivo] = useState('');

  useEffect(() => {
    setResolvendo(false);
    setResultado(detalhe?.acoes.substituir ? 'substituido' : 'recusado');
    setValor('');
    setVencimento(hojeLocal());
    setCancelando(false);
    setMotivo('');
  }, [detalhe?.id, detalhe?.acoes.substituir]);

  const valorNumero = parseDecimalPtBR(valor);
  const valorOk = Number.isFinite(valorNumero) && valorNumero > 0;
  const podeConfirmar =
    resultado === 'creditado' ? valorOk && vencimento >= hojeLocal() : resultado === 'substituido' ? !!detalhe?.acoes.substituir : true;

  const agir = async (url: string, corpo?: Record<string, unknown>) => {
    setEnviando(true);
    const r = await enviar<{ rma: { numero: string } }>(url, 'POST', corpo);
    setEnviando(false);
    if (!r.ok) {
      toast.error(r.mensagem);
      return;
    }
    toast.success(r.mensagem);
    router.reload({ only: ['abas', 'rmas', 'detalhe'] });
  };

  const opcoes = [
    { value: 'substituido', label: 'Substituído', disabled: !detalhe?.acoes.substituir },
    { value: 'creditado', label: 'Creditado', disabled: !detalhe?.acoes.creditar },
    { value: 'recusado', label: 'Recusado' },
  ];

  return (
    <Sheet open={detalhe !== null} onOpenChange={(aberto) => !aberto && onFechar()}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-lg" data-contract="gaveta-rma">
        {detalhe && (
          <>
            <SheetHeader>
              <Inline gap={2}>
                <EstadoRma estado={detalhe.estado} />
              </Inline>
              <SheetTitle className="font-mono">{detalhe.numero}</SheetTitle>
              <SheetDescription>
                {detalhe.fornecedor ?? 'Sem fornecedor'} · {fmtData(detalhe.criado_em)}
              </SheetDescription>
            </SheetHeader>

            <Stack gap={4} className="px-4 text-sm">
              <section aria-labelledby="rma-itens">
                <h3 id="rma-itens" className="mb-1 text-xs font-semibold uppercase text-muted-foreground">
                  Itens · onde estavam
                </h3>
                <ul className="divide-y divide-[var(--border-2)]">
                  {detalhe.itens.map((i) => (
                    <li key={i.id} className="py-2" data-contract="rma-item">
                      <Inline justify="between" gap={2}>
                        <strong className="min-w-0 break-words">{i.produto}</strong>
                        <span className="font-mono">{fmtBRL(i.quantidade * i.custo)}</span>
                      </Inline>
                      <span className="text-xs text-muted-foreground">
                        {fmtQtd(i.quantidade)} {i.unidade} × {fmtBRL(i.custo)} · {i.onde} · da{' '}
                        <Link href={`/vendas/devolucoes?ver=${i.ocorrencia_id}`} className="font-mono">
                          {i.ocorrencia_numero}
                        </Link>
                      </span>
                    </li>
                  ))}
                </ul>
              </section>

              <section aria-labelledby="rma-valor">
                <h3 id="rma-valor" className="mb-1 text-xs font-semibold uppercase text-muted-foreground">
                  Valor
                </h3>
                <Grid asChild gap={1} className="grid-cols-[1fr_auto] gap-x-4">
                  <dl>
                    <dt>Custo dos itens</dt>
                    <dd className="text-right font-mono">{fmtBRL(detalhe.custo)}</dd>
                    {detalhe.valor_credito !== null && (
                      <>
                        <dt className="font-semibold">Crédito do fabricante</dt>
                        <dd className="text-right font-mono font-semibold" data-contract="rma-credito">
                          {fmtBRL(detalhe.valor_credito)}
                        </dd>
                      </>
                    )}
                  </dl>
                </Grid>
                {detalhe.titulo && (
                  <p className="mt-1 text-xs text-muted-foreground" data-contract="rma-titulo">
                    Título a receber <span className="font-mono">{detalhe.titulo.numero}</span> · vence {fmtData(detalhe.titulo.vencimento)} · aberto{' '}
                    {fmtBRL(detalhe.titulo.aberto)}
                  </p>
                )}
                {detalhe.ajuste && (
                  <p className="mt-1 text-xs text-muted-foreground" data-contract="rma-ajuste">
                    Saída do estoque no ajuste <span className="font-mono">{detalhe.ajuste.numero}</span>.
                  </p>
                )}
              </section>

              {detalhe.observacao && (
                <section aria-labelledby="rma-obs">
                  <h3 id="rma-obs" className="mb-1 text-xs font-semibold uppercase text-muted-foreground">
                    Observação
                  </h3>
                  <p className="whitespace-pre-wrap break-words">{detalhe.observacao}</p>
                </section>
              )}

              <section aria-labelledby="rma-linha">
                <h3 id="rma-linha" className="mb-1 text-xs font-semibold uppercase text-muted-foreground">
                  Linha do tempo
                </h3>
                <ul className="text-xs text-muted-foreground">
                  <li>
                    Aberto em {fmtData(detalhe.criado_em)}
                    {detalhe.autor ? ` por ${detalhe.autor}` : ''}
                  </li>
                  {detalhe.enviado_em && <li>Enviado ao fabricante em {fmtData(detalhe.enviado_em)}</li>}
                  {detalhe.resolvido_em && (
                    <li>
                      {ESTADOS_RMA[detalhe.estado]?.rotulo ?? detalhe.estado} em {fmtData(detalhe.resolvido_em)}
                    </li>
                  )}
                  {detalhe.estado === 'cancelado' && <li>Cancelado{detalhe.motivo_cancelamento ? `: ${detalhe.motivo_cancelamento}` : ''}</li>}
                </ul>
              </section>

              {resolvendo && (
                <Stack gap={2} className="rounded-md border border-[var(--border-2)] p-3" data-contract="rma-resolver-form">
                  <Label>O que o fabricante fez?</Label>
                  <Segmented
                    aria-label="Resposta do fabricante"
                    value={resultado}
                    onValueChange={(v) => v && setResultado(v as Resultado)}
                    options={opcoes}
                    data-contract="rma-resultado"
                  />
                  {resultado === 'substituido' && (
                    <span className="text-xs text-muted-foreground">
                      {detalhe.tem_perdas
                        ? 'Há item que estava em Perdas: a peça nova dele entra pela compra. Use creditado ou recusado.'
                        : 'A peça trocada volta ao estoque do local de onde saiu.'}
                    </span>
                  )}
                  {resultado === 'creditado' && (
                    <>
                      {!financeiro && (
                        <span className="text-xs text-destructive">O crédito vira título a receber no Financeiro, que não está ativo.</span>
                      )}
                      <Inline gap={2} wrap>
                        <Stack gap={1}>
                          <Label htmlFor="rma-valor-credito">Valor do crédito</Label>
                          <Input
                            id="rma-valor-credito"
                            className="h-[32px] w-36 text-right font-mono"
                            inputMode="decimal"
                            placeholder="0,00"
                            value={valor}
                            onChange={(e) => setValor(e.target.value)}
                          />
                        </Stack>
                        <Stack gap={1}>
                          <Label htmlFor="rma-vencimento">Vencimento</Label>
                          <Input
                            id="rma-vencimento"
                            type="date"
                            className="h-[32px] w-40"
                            min={hojeLocal()}
                            value={vencimento}
                            onChange={(e) => setVencimento(e.target.value)}
                          />
                        </Stack>
                      </Inline>
                      <span className="text-xs text-muted-foreground">
                        O estoque fica fora; o fornecedor passa a dever o crédito (título a receber).
                      </span>
                    </>
                  )}
                  {resultado === 'recusado' && (
                    <span className="text-xs text-muted-foreground">O estoque fica fora e nada vai ao Financeiro.</span>
                  )}
                </Stack>
              )}

              {cancelando && (
                <Stack gap={1} data-contract="rma-cancelar-motivo">
                  <Label htmlFor="rma-motivo-cancelamento">Por que cancelar?</Label>
                  <Textarea
                    id="rma-motivo-cancelamento"
                    value={motivo}
                    onChange={(e) => setMotivo(e.target.value)}
                    placeholder="Ex.: o fabricante pediu para não enviar"
                  />
                  <span className="text-xs text-muted-foreground">
                    {detalhe.estado === 'enviado'
                      ? 'O envio é desfeito: a mercadoria volta ao estoque do local de onde saiu.'
                      : 'O RMA ainda não saiu: estoque e valor não mudaram.'}
                  </span>
                </Stack>
              )}
            </Stack>

            <SheetFooter data-contract="acoes-rma">
              {detalhe.acoes.enviar && (
                <Button disabled={enviando} onClick={() => agir(`/vendas/devolucoes/rma/${detalhe.id}/enviar`)} data-contract="rma-enviar">
                  Enviar ao fabricante
                </Button>
              )}
              {detalhe.acoes.resolver &&
                (resolvendo ? (
                  <Button
                    disabled={enviando || !podeConfirmar}
                    onClick={() =>
                      agir(`/vendas/devolucoes/rma/${detalhe.id}/resolver`, {
                        resultado,
                        ...(resultado === 'creditado' ? { valor_credito: valorNumero, vencimento } : {}),
                      })
                    }
                    data-contract="rma-resolver-confirmar"
                  >
                    Confirmar resposta
                  </Button>
                ) : (
                  <Button onClick={() => setResolvendo(true)} data-contract="rma-resolver">
                    Resolver
                  </Button>
                ))}
              {detalhe.acoes.cancelar &&
                (cancelando ? (
                  <Button
                    variant="destructive"
                    disabled={enviando || motivo.trim().length < 3}
                    onClick={() => agir(`/vendas/devolucoes/rma/${detalhe.id}/cancelar`, { motivo: motivo.trim() })}
                    data-contract="rma-cancelar-confirmar"
                  >
                    Confirmar cancelamento
                  </Button>
                ) : (
                  <Button variant="outline" onClick={() => setCancelando(true)} data-contract="rma-cancelar">
                    Cancelar RMA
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
// COMPONENTE
// ──────────────────────────────────────────────────────────────
export default function RmaIndex({ abas, rmas, detalhe, filtros, financeiro }: Props) {
  const total = abas.reduce((s, a) => s + a.n, 0);
  const visiveis = abas.filter((a) => a.n > 0 || a.estado === filtros.estado);
  const enviados = abas.find((a) => a.estado === 'enviado')?.n ?? 0;

  const irPara = (params: Record<string, string | number | undefined>) =>
    router.get('/vendas/devolucoes/rma', params, { preserveState: true, preserveScroll: true });
  const abrir = (id: number) =>
    router.get(
      '/vendas/devolucoes/rma',
      { estado: filtros.estado || undefined, q: filtros.q || undefined, ver: id },
      { only: ['detalhe'], preserveState: true, preserveScroll: true },
    );
  const fechar = () =>
    router.get(
      '/vendas/devolucoes/rma',
      { estado: filtros.estado || undefined, q: filtros.q || undefined },
      { only: ['detalhe'], preserveState: true, preserveScroll: true },
    );

  return (
    <>
      <Head title="RMA · envio ao fabricante" />

      <div data-contract="cabecalho">
        <PageHeader
          title="RMA · envio ao fabricante"
          subtitle={`${total} RMAs · ${enviados} com o fabricante`}
          subnav={<SubNav items={NAV_VENDAS} ariaLabel="Vendas e telas vinculadas" />}
          actions={
            <Button asChild variant="outline">
              <Link href="/vendas/devolucoes" title="O RMA nasce na gaveta da devolução: Enviar ao fabricante">
                Devoluções
              </Link>
            </Button>
          }
        />
      </div>

      <Inline asChild wrap gap={1} align="end" className="mt-6 border-b border-[var(--border)]">
        <nav aria-label="Filtrar por estado" data-contract="abas">
          {[{ estado: '', rotulo: 'Todos', n: total }, ...visiveis].map((a) => {
            const ativa = a.estado === filtros.estado;
            return (
              <button
                key={a.estado || 'todos'}
                type="button"
                aria-current={ativa ? 'page' : undefined}
                onClick={() => irPara({ estado: a.estado || undefined, q: filtros.q || undefined })}
                className={`-mb-px border-b-2 px-3 py-2 text-[13px] font-medium ${
                  ativa ? 'border-[var(--accent)] text-[var(--text)]' : 'border-transparent text-[var(--text-dim)] hover:text-[var(--text)]'
                }`}
              >
                {a.rotulo} <span className="ml-1 font-mono text-xs text-[var(--text-dim)]">{a.n}</span>
              </button>
            );
          })}
        </nav>
      </Inline>

      <div data-contract="lista" className="mt-4">
        {rmas.data.length === 0 && !filtros.q ? (
          <EmptyState
            icon="rotate-ccw"
            title={filtros.estado ? 'Nenhum RMA neste estado' : 'Nenhum RMA aberto'}
            description={
              filtros.estado ? 'Escolha outra aba para ver os demais.' : 'Abra pela gaveta da devolução recebida: "Enviar ao fabricante".'
            }
          />
        ) : (
          <DataTable
            columns={colunas}
            data={rmas.data}
            pagination={rmas}
            endpoint="/vendas/devolucoes/rma"
            filters={{ estado: filtros.estado || undefined }}
            initialSearch={filtros.q}
            searchPlaceholder="Número do RMA ou fornecedor"
            emptyMessage="Nada com essa busca. Confira o número ou o nome."
            caption="RMAs: envios ao fabricante"
            rowKey={(l) => l.id}
            onRowClick={(l) => abrir(l.id)}
          />
        )}
      </div>

      <GavetaRma detalhe={detalhe} financeiro={financeiro} onFechar={fechar} />
    </>
  );
}

// Layout persistente: o menu fica montado entre as telas (UC-SHELL-13).
RmaIndex.layout = (page: ReactNode) => (
  <AppShellV2 title="RMA · envio ao fabricante" breadcrumbItems={[{ label: 'Vendas' }, { label: 'Devoluções', href: '/vendas/devolucoes' }, { label: 'RMA' }]}>{page}</AppShellV2>
);
