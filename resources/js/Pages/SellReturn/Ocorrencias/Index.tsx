// SellReturn/Ocorrencias/Index — ocorrências de devolução de venda (/vendas/devolucoes).
// ADR 0465, onda 1, passo 3: cada devolução é uma ocorrência (DV-0001…), com estado próprio.
// Lista com abas por estado, 3 KPIs e gaveta de detalhe com as ações do estado.
//
// Estrutura do protótipo Devolução V3.2 (renderLista/abreGav, prototipo-ui/cowork/Wagner/
// devolucao-v3-2.html): cabeçalho · abas "Todas" + estados com registro · KPIs · tabela com a
// linha inteira clicável · gaveta. As ações da gaveta (receber, cancelar, excluir rascunho) não
// estão no protótipo; vêm do serviço de ocorrências (OcorrenciaDevolucaoVenda).
// REGRA MESTRE: a tela só lê; toda gravação vai ao servidor, que é quem mexe em valor e estoque.
// Aba "Anteriores" (2026-12-04): devoluções gravadas antes das ocorrências, lidas como estão no
// banco, SÓ CONSULTA (imprimir). Dado real de cliente não ganha linha nem muda ([F]).
// Onda 2 (2026-12-04): a gaveta da ocorrência mostra a NF-e de devolução DELA (prévia com itens,
// totais, texto complementar e XML; emitir; nota emitida ou recusada). Antes era uma NF-e só para a
// devolução da venda inteira.
// Onda 3 (2026-12-08): a gaveta mostra o Financeiro da ocorrência — a escolha gravada (crédito com
// validade, parcela a pagar, estorno, abatimento), as parcelas da venda com "Reemitir boleto" e o
// reembolso ao cliente (antes era o modal "Pagar devolução" da tela de contatos, aposentado).
// Onda 4 (2026-12-08): a gaveta mostra a resolução de cada item (devolver, refazer, abater), o
// abatimento no valor, a refação (OS de retrabalho e a venda nova em rascunho), a Nota de Crédito e
// "Gerar documentos pendentes" para o que não saiu na conclusão.
// Revisão do Wagner (2026-12-09): o item pode vir em PARTES (cada uma com a causa = setor
// responsável) e a gaveta ganha a aba "Rastro" (RastroDaGaveta): cada efeito → para onde foi →
// valor, com os links para o título no Financeiro, a NF-e, a Nota de Crédito e a OS.
// Onda 5 (2026-12-09): aprovação por valor (alçada) do rascunho acima do limite, com "Aprovar
// devolução" para quem aprova, e o laudo da inspeção de cada item no "Receber mercadoria"
// (AlcadaEInspecaoDaGaveta).
// Onda 5 · RMA (2026-12-09, "rma OK"): bloco "Fabricante (RMA)" na gaveta (RmaDaGaveta) — o que já
// foi ao fabricante e "Enviar ao fabricante" (abre o RMA); link "RMA" no cabeçalho para a lista.
// Relatório por causa (2026-12-10): botão "Por causa" no cabeçalho leva a /vendas/devolucoes/por-causa
// (SellReturn/PorCausa/Index, só leitura: período × causa, ocorrências e valor).
// Refs: Index.charter.md · Index.casos.md (UC-DVOC-*) · RUNBOOK-devolucoes-ocorrencias · ADR 0465 · ADR 0093

import { useEffect, useState, type ReactNode } from 'react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, Link, router } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { toast } from 'sonner';
import { PageHeader } from '@/Components/PageHeader';
import SubNav from '@/Components/shared/SubNav';
import { useTudoNoShell } from '@/Components/cockpit/menu-por-ramo/menu';
import KpiCard from '@/Components/shared/KpiCard';
import EmptyState from '@/Components/shared/EmptyState';
import DataTable, { type PaginatorShape } from '@/Components/shared/DataTable';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { Segmented } from '@/Components/ui/segmented';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { fmtDataBr as fmtData } from '@/Lib/datetime-br';
import { fmtQtd } from '@/Pages/Sells/_components/v3/numeros';
import { printSaleReceipt } from '@/Lib/printSaleReceipt';
import { ESTADOS, SITUACAO_PAGAMENTO, buscar, enviar, fmtBRL } from './_components/ocorrencia';
import { FinanceiroDaGaveta, type FinanceiroGaveta } from './_components/FinanceiroDaGaveta';
import { RefazerAbaterDaGaveta, type NotaCreditoGaveta, type RefacaoGaveta } from './_components/RefazerAbaterDaGaveta';
import { AprovacaoDaGaveta, InspecaoDaGaveta, type AprovacaoGaveta, type InspecaoGaveta, type LaudoDaGaveta } from './_components/AlcadaEInspecaoDaGaveta';
import { RastroDaGaveta, type RastroGaveta } from './_components/RastroDaGaveta';
import { RmaDaGaveta, type RmaDaOcorrencia } from './_components/RmaDaGaveta';

// ──────────────────────────────────────────────────────────────
// TIPOS — paridade DevolucaoVendaController@index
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
  canal: string;
  data: string;
  efetivada_em: string | null;
  venda_id: number;
  venda_numero: string;
  cliente: string | null;
  itens: number;
  motivo: string | null;
  total: number;
  situacao_pagamento: string | null; // paid | partial | due; null fora do acumulado
}

interface ItemDetalhe {
  id: number;
  produto: string;
  sku: string | null;
  quantidade: number;
  unidade: string;
  total: number;
  motivo: string | null;
  destino: string;
  destino_tipo: string;
  movimento_id: number | null;
  // Onda 4: a resolução do item (devolver, refazer ou abater) e o percentual do abatimento.
  resolucao: 'devolver' | 'refazer' | 'abater';
  percentual: number | null;
  base_abatimento: number | null;
  // Partes: o mesmo item pode ter várias linhas; a causa é o setor responsável.
  parte: number;
  causa: string | null;
  // Onda 5: laudo da inspeção no recebimento (nulo sem laudo).
  inspecao?: { condicao: string; rotulo: string; obs: string | null; em: string | null } | null;
}

interface Detalhe {
  id: number;
  numero: string;
  estado: string;
  canal: string;
  motivo_geral: string | null;
  venda_id: number;
  venda_numero: string;
  local: string | null;
  cliente: string | null;
  acumulador_numero: string | null;
  criada_em: string;
  efetivada_em: string | null;
  cancelada_em: string | null;
  motivo_cancelamento: string | null;
  /** 2026-12-23: por que devolveu mais que o valor pago, e quem registrou (UC-DVOC-40). */
  desconto_motivo?: { motivo: string; por: string | null } | null;
  totais: { antes_imposto: number; imposto: number; desconto: number; total: number; abatimento: number };
  itens: ItemDetalhe[];
  refacao: RefacaoGaveta | null;
  nota_credito: NotaCreditoGaveta | null;
  devolucao_venda: DevolucaoVenda | null;
  nfe: NfeOcorrencia | null;
  financeiro: FinanceiroGaveta;
  rastro: RastroGaveta;
  aprovacao?: AprovacaoGaveta;
  inspecao?: InspecaoGaveta;
  // Onda 5 · RMA: itens "Devolver" com o que já foi ao fabricante (null sem item que volta).
  rma?: RmaDaOcorrencia | null;
  acoes: {
    continuar: boolean;
    excluir: boolean;
    receber: boolean;
    cancelar: boolean;
    vale_troca: boolean;
    imprimir: boolean;
    reembolsar: boolean;
    documentos: boolean;
    aprovar?: boolean;
    rma?: boolean;
  };
}

/** O sell_return da venda: soma das ocorrências recebidas, com o pagamento ao cliente. */
interface DevolucaoVenda {
  id: number;
  numero: string;
  total: number;
  pago: number;
  acertado_sem_pagar?: number;
  a_pagar: number;
  situacao: string;
  cliente_aceita_vale: boolean;
}

/** Uma NF-e (de devolução) em `nfe_emissoes`. */
interface NotaFiscal {
  id: number;
  numero: string;
  serie: string;
  status: string;
  chave: string | null;
  motivo: string | null;
}

/**
 * NF-e de devolução da ocorrência (onda 2). O servidor responde com a mesma checagem da rota de
 * emissão: a tela não promete o que ela recusa. Null = flag desligada ou sem permissão fiscal.
 */
interface NfeOcorrencia {
  emitida: NotaFiscal | null;
  recusa: NotaFiscal | null;
  disponivel: boolean;
  motivo: string | null;
  avisos: string[];
}

/** Prévia da NF-e de devolução (DevolucaoService::previaDaOcorrencia). */
interface PreviaNfe {
  origem: { modelo: string; numero: string; serie: string; chave: string };
  referencia: 'item' | 'cabecalho';
  destinatario: { nome: string; documento: string };
  itens: { descricao: string; cfop: string; cst: string; quantidade: number; valor: number; icms: number; st: number; ipi: number }[];
  totais: { produtos: number; desconto: number; icms: number; st: number; ipi: number; nota: number };
  inf_cpl: string;
  avisos: string[];
  xml: string | null;
  erro_xml: string | null;
}

const STATUS_NFE: Record<string, string> = {
  autorizada: 'Autorizada',
  pendente: 'Pendente',
  enviando: 'Enviando',
  contingencia: 'Em contingência',
  rejeitada: 'Rejeitada',
  erro_envio: 'Erro no envio',
  denegada: 'Denegada',
  cancelada: 'Cancelada',
  inutilizada: 'Inutilizada',
};

interface Props {
  abas: Aba[];
  anteriores: number;
  kpis: { registradas_mes: number; em_andamento: number; valor_mes: number; a_pagar: number };
  ocorrencias: PaginatorShape<Linha>;
  detalhe: Detalhe | null;
  filtros: { estado: string; q: string };
  permissions: { registrar: boolean; configurar: boolean };
}

const NAV_VENDAS = [
  { label: 'Vendas', href: '/sells', inertia: true },
  { label: 'Caixa do dia', href: '/vendas/caixa', inertia: true },
  { label: 'Devoluções', href: '/vendas/devolucoes', inertia: true },
];

const CANAL: Record<string, string> = { tela: 'Tela', api: 'API', legado: 'Anterior às ocorrências' };

/** Aba das devoluções anteriores às ocorrências (DevolucaoVendaController::ANTERIORES). */
const ANTERIORES = 'anteriores';

async function imprimirAnterior(l: Linha) {
  try {
    await printSaleReceipt({ printUrl: `/sell-return/print/${l.id}`, invoiceNo: l.numero });
  } catch (e) {
    toast.error((e as Error)?.message || 'Não foi possível imprimir a devolução.');
  }
}

function SituacaoBadge({ situacao }: { situacao: string }) {
  const s = SITUACAO_PAGAMENTO[situacao] ?? { rotulo: situacao, tom: 'outline' as const };
  return <Badge variant={s.tom}>{s.rotulo}</Badge>;
}

function EstadoBadge({ estado }: { estado: string }) {
  const e = ESTADOS[estado] ?? { rotulo: estado, tom: 'outline' as const };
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
    accessorKey: 'cliente',
    header: 'Cliente · venda',
    cell: ({ row }) => (
      <Stack gap={0}>
        <strong>{row.original.cliente ?? '—'}</strong>
        <span className="font-mono text-xs text-muted-foreground">#{row.original.venda_numero}</span>
      </Stack>
    ),
  },
  {
    accessorKey: 'motivo',
    header: 'Motivo',
    cell: ({ row }) => (
      <Stack gap={0}>
        <span>{row.original.motivo ?? '—'}</span>
        <span className="text-xs text-muted-foreground">
          {row.original.itens} {row.original.itens === 1 ? 'item' : 'itens'}
        </span>
      </Stack>
    ),
  },
  {
    accessorKey: 'total',
    header: 'Valor',
    meta: { align: 'right', mono: true },
    cell: ({ row }) => (row.original.total ? fmtBRL(row.original.total) : '—'),
  },
  { accessorKey: 'estado', header: 'Estado', cell: ({ row }) => <EstadoBadge estado={row.original.estado} /> },
  {
    accessorKey: 'situacao_pagamento',
    header: 'Pagamento',
    cell: ({ row }) =>
      row.original.situacao_pagamento ? <SituacaoBadge situacao={row.original.situacao_pagamento} /> : <span className="text-muted-foreground">—</span>,
  },
];

/** Anteriores: o valor como está no banco (pode ser negativo no legado) e só a impressão. */
const colunasAnteriores: ColumnDef<Linha>[] = [
  ...colunas.filter((c) => (c as { accessorKey?: string }).accessorKey !== 'total'),
  {
    accessorKey: 'total',
    header: 'Valor',
    meta: { align: 'right', mono: true },
    cell: ({ row }) => fmtBRL(row.original.total),
  },
  {
    id: 'acoes',
    header: '',
    cell: ({ row }) => (
      <Button size="sm" variant="outline" onClick={() => imprimirAnterior(row.original)}>
        Imprimir
      </Button>
    ),
  },
];

// ──────────────────────────────────────────────────────────────
// DEVOLUÇÃO DA VENDA (pagamento ao cliente e NF-e) — vinham da lista e do registro antigos
// ──────────────────────────────────────────────────────────────
function SecaoDevolucaoDaVenda({ dv }: { dv: DevolucaoVenda }) {
  return (
    <section aria-labelledby="gav-devolucao" data-contract="devolucao-venda">
      <Inline justify="between" gap={2} className="mb-1">
        <h3 id="gav-devolucao" className="text-xs font-semibold uppercase text-muted-foreground">
          Devolução da venda · <span className="font-mono">#{dv.numero}</span>
        </h3>
        <SituacaoBadge situacao={dv.situacao} />
      </Inline>
      <Grid asChild gap={1} className="grid-cols-[1fr_auto] gap-x-4">
        <dl>
          <dt>Total devolvido na venda</dt>
          <dd className="text-right font-mono">{fmtBRL(dv.total)}</dd>
          <dt>Já pago ao cliente</dt>
          <dd className="text-right font-mono">{fmtBRL(dv.pago)}</dd>
          {(dv.acertado_sem_pagar ?? 0) > 0 && (
            <>
              <dt>Acertado sem pagar agora</dt>
              <dd className="text-right font-mono">{fmtBRL(dv.acertado_sem_pagar ?? 0)}</dd>
            </>
          )}
          <dt className="font-semibold">A pagar ao cliente</dt>
          <dd className="text-right font-mono font-semibold">{fmtBRL(dv.a_pagar)}</dd>
        </dl>
      </Grid>
      {dv.a_pagar > 0 && !dv.cliente_aceita_vale && (
        <p className="mt-1 text-xs text-muted-foreground">
          Vale-troca indisponível: a venda é do Cliente padrão. Cadastre o cliente na venda para dar vale-troca.
        </p>
      )}
    </section>
  );
}

// ──────────────────────────────────────────────────────────────
// NF-E DE DEVOLUÇÃO DA OCORRÊNCIA (onda 2)
// ──────────────────────────────────────────────────────────────
function SecaoNfe({ ocorrenciaId, nfe, onEmitida }: { ocorrenciaId: number; nfe: NfeOcorrencia; onEmitida: () => void }) {
  const [previa, setPrevia] = useState<PreviaNfe | null>(null);
  const [carregando, setCarregando] = useState(false);
  const [verXml, setVerXml] = useState(false);

  useEffect(() => {
    setPrevia(null);
    setVerXml(false);
  }, [ocorrenciaId]);

  const verPrevia = async () => {
    setCarregando(true);
    const r = await buscar<PreviaNfe>(`/vendas/devolucoes/${ocorrenciaId}/nfe/previa`);
    setCarregando(false);
    if (!r.ok || !r.dados) {
      toast.error(r.mensagem);
      return;
    }
    setPrevia(r.dados);
  };

  const emitir = async () => {
    setCarregando(true);
    const r = await enviar(`/vendas/devolucoes/${ocorrenciaId}/nfe`, 'POST');
    setCarregando(false);
    if (!r.ok) {
      toast.error(r.mensagem);
    } else {
      toast.success(r.mensagem);
    }
    onEmitida();
  };

  return (
    <section aria-labelledby="gav-nfe" data-contract="nfe-devolucao">
      <h3 id="gav-nfe" className="mb-1 text-xs font-semibold uppercase text-muted-foreground">NF-e de devolução</h3>
      {nfe.emitida ? (
        <Stack gap={1} data-contract="nfe-emitida">
          <Inline gap={2}>
            <Badge variant={nfe.emitida.status === 'autorizada' ? 'success' : 'warning'}>{STATUS_NFE[nfe.emitida.status] ?? nfe.emitida.status}</Badge>
            <span className="font-mono">
              nº {nfe.emitida.numero} · série {nfe.emitida.serie}
            </span>
          </Inline>
          {nfe.emitida.chave && <span className="break-all font-mono text-xs text-muted-foreground">{nfe.emitida.chave}</span>}
          {nfe.emitida.status !== 'autorizada' && nfe.emitida.motivo && <span className="text-xs text-muted-foreground">{nfe.emitida.motivo}</span>}
        </Stack>
      ) : (
        <Stack gap={2}>
          {nfe.recusa && (
            <p className="text-xs text-destructive" data-contract="nfe-recusa">
              A última tentativa (nº {nfe.recusa.numero}) foi {(STATUS_NFE[nfe.recusa.status] ?? nfe.recusa.status).toLowerCase()}
              {nfe.recusa.motivo ? `: ${nfe.recusa.motivo}` : '.'}
            </p>
          )}
          {nfe.disponivel ? (
            <>
              {nfe.avisos.map((a) => (
                <p key={a} className="text-xs text-warning-fg" data-contract="nfe-aviso">
                  {a}
                </p>
              ))}
              <Inline gap={2} wrap>
                <Button size="sm" variant="outline" disabled={carregando} onClick={verPrevia} data-contract="nfe-ver-previa">
                  Ver prévia da nota
                </Button>
                <Button size="sm" disabled={carregando} onClick={emitir} data-contract="nfe-emitir">
                  Emitir NF-e de devolução
                </Button>
              </Inline>
            </>
          ) : (
            <p className="text-xs text-muted-foreground" data-contract="nfe-indisponivel">
              {nfe.motivo}
            </p>
          )}
        </Stack>
      )}

      {previa && !nfe.emitida && (
        <Stack gap={2} className="mt-3 rounded-md border border-[var(--border-2)] p-3" data-contract="nfe-previa">
          <p className="text-xs">
            Referencia a {previa.origem.modelo === '65' ? 'NFC-e' : 'NF-e'} nº {previa.origem.numero} série {previa.origem.serie}
            {previa.referencia === 'item' ? ', item a item' : ', no cabeçalho'}. Base e alíquotas vêm da nota de origem.
          </p>
          <p className="text-xs text-muted-foreground">
            Destinatário: {previa.destinatario.nome} · {previa.destinatario.documento}
          </p>
          <table className="w-full text-xs">
            <thead>
              <tr className="text-left text-muted-foreground">
                <th className="font-normal">Item</th>
                <th className="font-normal">CFOP</th>
                <th className="text-right font-normal">Qtd.</th>
                <th className="text-right font-normal">Valor</th>
              </tr>
            </thead>
            <tbody>
              {previa.itens.map((i, n) => (
                <tr key={n} className="align-top">
                  <td className="min-w-0 break-words pr-2">
                    {i.descricao}
                    <span className="block text-muted-foreground">
                      CST {i.cst} · ICMS {fmtBRL(i.icms)}
                      {i.st > 0 ? ` · ST ${fmtBRL(i.st)}` : ''}
                      {i.ipi > 0 ? ` · IPI ${fmtBRL(i.ipi)}` : ''}
                    </span>
                  </td>
                  <td className="font-mono">{i.cfop}</td>
                  <td className="text-right font-mono">{fmtQtd(i.quantidade)}</td>
                  <td className="text-right font-mono">{fmtBRL(i.valor)}</td>
                </tr>
              ))}
            </tbody>
          </table>
          <Grid asChild gap={1} className="grid-cols-[1fr_auto] gap-x-4 text-xs">
            <dl>
              <dt>Produtos</dt>
              <dd className="text-right font-mono">{fmtBRL(previa.totais.produtos)}</dd>
              {previa.totais.desconto > 0 && (
                <>
                  <dt>Desconto</dt>
                  <dd className="text-right font-mono">− {fmtBRL(previa.totais.desconto)}</dd>
                </>
              )}
              {previa.totais.st > 0 && (
                <>
                  <dt>ICMS-ST</dt>
                  <dd className="text-right font-mono">{fmtBRL(previa.totais.st)}</dd>
                </>
              )}
              {previa.totais.ipi > 0 && (
                <>
                  <dt>IPI devolvido</dt>
                  <dd className="text-right font-mono">{fmtBRL(previa.totais.ipi)}</dd>
                </>
              )}
              <dt className="font-semibold">Total da nota</dt>
              <dd className="text-right font-mono font-semibold">{fmtBRL(previa.totais.nota)}</dd>
            </dl>
          </Grid>
          <Stack gap={1}>
            <span className="text-xs font-semibold">Texto complementar</span>
            <p className="whitespace-pre-wrap break-words text-xs text-muted-foreground" data-contract="nfe-inf-cpl">
              {previa.inf_cpl}
            </p>
          </Stack>
          {previa.xml ? (
            <>
              <Button size="sm" variant="ghost" className="self-start" onClick={() => setVerXml((v) => !v)}>
                {verXml ? 'Esconder XML' : 'Ver XML'}
              </Button>
              {verXml && (
                <pre className="max-h-64 overflow-auto whitespace-pre-wrap break-all rounded bg-muted p-2 font-mono text-xs" data-contract="nfe-xml">
                  {previa.xml}
                </pre>
              )}
            </>
          ) : (
            previa.erro_xml && <p className="text-xs text-destructive">O XML não pôde ser montado: {previa.erro_xml}</p>
          )}
        </Stack>
      )}
    </section>
  );
}

// ──────────────────────────────────────────────────────────────
// GAVETA
// ──────────────────────────────────────────────────────────────
function Gaveta({ detalhe, onFechar }: { detalhe: Detalhe | null; onFechar: () => void }) {
  const [cancelando, setCancelando] = useState(false);
  const [motivoCancelamento, setMotivoCancelamento] = useState('');
  const [enviando, setEnviando] = useState(false);
  const [aba, setAba] = useState<'resumo' | 'rastro'>('resumo');
  // Onda 5: laudos da inspeção, por item, enviados com "Receber mercadoria".
  const [laudos, setLaudos] = useState<Record<number, LaudoDaGaveta>>({});

  useEffect(() => {
    setCancelando(false);
    setMotivoCancelamento('');
    setAba('resumo');
    setLaudos({});
  }, [detalhe?.id]);

  const itensQueVoltam = (detalhe?.itens ?? []).filter((i) => i.resolucao === 'devolver').map((i) => ({ id: i.id, produto: i.produto }));
  const faltaLaudo = !!detalhe?.inspecao?.obrigatoria && itensQueVoltam.some((i) => !laudos[i.id]?.condicao);
  const laudosDoPedido = () =>
    Object.fromEntries(
      Object.entries(laudos)
        .filter(([, l]) => l.condicao)
        .map(([id, l]) => [id, { condicao: l.condicao, obs: l.obs.trim() || null }]),
    );

  const imprimir = async (dv: DevolucaoVenda) => {
    try {
      await printSaleReceipt({ printUrl: `/sell-return/print/${dv.id}`, invoiceNo: dv.numero });
    } catch (e) {
      toast.error((e as Error)?.message || 'Não foi possível imprimir a devolução.');
    }
  };

  const agir = async (url: string, metodo: 'POST' | 'DELETE', corpo?: Record<string, unknown>) => {
    setEnviando(true);
    const r = await enviar<{ documentos?: Record<string, { ok: boolean; mensagem: string } | null> }>(url, metodo, corpo);
    setEnviando(false);
    if (!r.ok) {
      toast.error(r.mensagem);
      return;
    }
    toast.success(r.mensagem);
    // Onda 4: ao receber, a Nota de Crédito e a OS de retrabalho da ocorrência saem junto.
    for (const doc of Object.values(r.dados?.documentos ?? {})) {
      if (!doc) continue;
      if (doc.ok) toast.success(doc.mensagem);
      else toast.error(`A ocorrência foi salva, mas: ${doc.mensagem}`);
    }
    if (metodo === 'DELETE') {
      onFechar();
    } else {
      router.reload({ only: ['abas', 'kpis', 'ocorrencias', 'detalhe'] });
    }
  };

  return (
    <Sheet open={detalhe !== null} onOpenChange={(aberto) => !aberto && onFechar()}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-lg" data-contract="gaveta">
        {detalhe && (
          <>
            <SheetHeader>
              <Inline gap={2}>
                <EstadoBadge estado={detalhe.estado} />
                <span className="text-xs text-muted-foreground">{CANAL[detalhe.canal] ?? detalhe.canal}</span>
              </Inline>
              <SheetTitle className="font-mono">{detalhe.numero}</SheetTitle>
              <SheetDescription>
                {detalhe.cliente ?? 'Sem cliente'} · {fmtData(detalhe.criada_em)}
              </SheetDescription>
            </SheetHeader>

            <Stack gap={4} className="px-4 text-sm">
              <Segmented
                aria-label="Ver resumo ou rastro da ocorrência"
                value={aba}
                onValueChange={(v) => v && setAba(v as 'resumo' | 'rastro')}
                options={[
                  { value: 'resumo', label: 'Resumo' },
                  { value: 'rastro', label: 'Rastro' },
                ]}
                data-contract="aba-gaveta"
              />
              {aba === 'rastro' ? (
                <RastroDaGaveta rastro={detalhe.rastro} />
              ) : (
              <>
              <section aria-labelledby="gav-origem">
                <h3 id="gav-origem" className="mb-1 text-xs font-semibold uppercase text-muted-foreground">Origem</h3>
                <p>
                  Venda{' '}
                  <Link href={`/sells/${detalhe.venda_id}`} className="font-mono font-semibold">
                    #{detalhe.venda_numero}
                  </Link>
                  {detalhe.local ? ` · ${detalhe.local}` : ''}
                </p>
                {detalhe.acumulador_numero && (
                  <p className="text-xs text-muted-foreground">Soma na devolução #{detalhe.acumulador_numero} da venda.</p>
                )}
              </section>

              <section aria-labelledby="gav-itens">
                <h3 id="gav-itens" className="mb-1 text-xs font-semibold uppercase text-muted-foreground">Itens · resolução → destino</h3>
                <ul className="divide-y divide-[var(--border-2)]">
                  {detalhe.itens.map((i) => (
                    <li key={i.id} className="py-2">
                      <Inline justify="between" gap={2}>
                        <strong className="min-w-0 break-words">{i.produto}</strong>
                        <span className="font-mono">{fmtBRL(i.total)}</span>
                      </Inline>
                      <span className="text-xs text-muted-foreground" data-contract="item-resolucao" data-resolucao={i.resolucao}>
                        {i.parte > 1 ? `Parte ${i.parte} · ` : ''}
                        {i.resolucao === 'abater'
                          ? `Abater ${fmtQtd(i.percentual ?? 0)}% de ${fmtBRL(i.base_abatimento ?? 0)} · ${i.motivo ?? 'sem motivo'} → fica com o cliente`
                          : i.resolucao === 'refazer'
                            ? `Refazer ${fmtQtd(i.quantidade)} ${i.unidade} · ${i.motivo ?? 'sem motivo'} → OS de retrabalho`
                            : `${fmtQtd(i.quantidade)} ${i.unidade} · ${i.motivo ?? 'sem motivo'} → ${i.destino}`}
                        {i.causa ? ` · causa ${i.causa}` : ''}
                      </span>
                      {i.inspecao && (
                        <span className="block text-xs text-muted-foreground" data-contract="item-inspecao" data-condicao={i.inspecao.condicao}>
                          Inspeção: {i.inspecao.rotulo}
                          {i.inspecao.obs ? ` · ${i.inspecao.obs}` : ''}
                        </span>
                      )}
                    </li>
                  ))}
                </ul>
              </section>

              <section aria-labelledby="gav-valor">
                <h3 id="gav-valor" className="mb-1 text-xs font-semibold uppercase text-muted-foreground">Valor</h3>
                <Grid asChild gap={1} className="grid-cols-[1fr_auto] gap-x-4">
                <dl>
                  <dt>Itens</dt>
                  <dd className="text-right font-mono">{fmtBRL(detalhe.totais.antes_imposto)}</dd>
                  <dt>Desconto</dt>
                  <dd className="text-right font-mono">− {fmtBRL(detalhe.totais.desconto)}</dd>
                  <dt>Imposto</dt>
                  <dd className="text-right font-mono">{fmtBRL(detalhe.totais.imposto)}</dd>
                  {detalhe.totais.abatimento > 0 && (
                    <>
                      <dt>Abatimento</dt>
                      <dd className="text-right font-mono">{fmtBRL(detalhe.totais.abatimento)}</dd>
                    </>
                  )}
                  <dt className="font-semibold">Total</dt>
                  <dd className="text-right font-mono font-semibold">{fmtBRL(detalhe.totais.total)}</dd>
                </dl>
                </Grid>
                {detalhe.desconto_motivo && (
                  <p className="mt-1 text-xs text-muted-foreground" data-contract="gaveta-desconto-motivo">
                    Devolveu mais que o valor pago: {detalhe.desconto_motivo.motivo}
                    {detalhe.desconto_motivo.por ? ` · ${detalhe.desconto_motivo.por}` : ''}
                  </p>
                )}
              </section>

              {detalhe.aprovacao && (
                <AprovacaoDaGaveta
                  aprovacao={detalhe.aprovacao}
                  podeAprovar={!!detalhe.acoes.aprovar}
                  enviando={enviando}
                  onAprovar={() => agir(`/vendas/devolucoes/${detalhe.id}/aprovar`, 'POST')}
                />
              )}

              {detalhe.acoes.receber && detalhe.inspecao && (
                <InspecaoDaGaveta
                  inspecao={detalhe.inspecao}
                  itens={itensQueVoltam}
                  laudos={laudos}
                  onChange={(id, laudo) => setLaudos((x) => ({ ...x, [id]: laudo }))}
                />
              )}

              {detalhe.devolucao_venda && <SecaoDevolucaoDaVenda dv={detalhe.devolucao_venda} />}

              <FinanceiroDaGaveta
                ocorrenciaId={detalhe.id}
                fin={detalhe.financeiro}
                podeReembolsar={detalhe.acoes.reembolsar}
                onMudou={() => router.reload({ only: ['abas', 'kpis', 'ocorrencias', 'detalhe'] })}
              />

              {detalhe.nfe && (
                <SecaoNfe ocorrenciaId={detalhe.id} nfe={detalhe.nfe} onEmitida={() => router.reload({ only: ['abas', 'ocorrencias', 'detalhe'] })} />
              )}

              {detalhe.rma && (
                <RmaDaGaveta
                  ocorrenciaId={detalhe.id}
                  rma={detalhe.rma}
                  onMudou={() => router.reload({ only: ['detalhe'] })}
                />
              )}

              <RefazerAbaterDaGaveta
                ocorrenciaId={detalhe.id}
                refacao={detalhe.refacao}
                notaCredito={detalhe.nota_credito}
                produtos={Object.fromEntries(detalhe.itens.map((i) => [i.id, i.produto]))}
                podeGerar={detalhe.acoes.documentos}
                onMudou={() => router.reload({ only: ['abas', 'kpis', 'ocorrencias', 'detalhe'] })}
              />

              <section aria-labelledby="gav-linha">
                <h3 id="gav-linha" className="mb-1 text-xs font-semibold uppercase text-muted-foreground">Linha do tempo</h3>
                <ul className="text-xs text-muted-foreground">
                  <li>Registrada em {fmtData(detalhe.criada_em)}</li>
                  {detalhe.efetivada_em && <li>Mercadoria recebida em {fmtData(detalhe.efetivada_em)}</li>}
                  {detalhe.cancelada_em && (
                    <li>
                      Cancelada em {fmtData(detalhe.cancelada_em)}
                      {detalhe.motivo_cancelamento ? `: ${detalhe.motivo_cancelamento}` : ''}
                    </li>
                  )}
                </ul>
              </section>
              </>
              )}

              {cancelando && (
                <Stack gap={1} data-contract="cancelar-motivo">
                  <Label htmlFor="motivo-cancelamento">Por que cancelar?</Label>
                  <Textarea
                    id="motivo-cancelamento"
                    value={motivoCancelamento}
                    onChange={(e) => setMotivoCancelamento(e.target.value)}
                    placeholder="Ex.: lançada na venda errada"
                  />
                  <span className="text-xs text-muted-foreground">
                    {detalhe.efetivada_em
                      ? 'O cancelamento desfaz o que a devolução fez: o estoque sai de novo e o valor volta para a venda.'
                      : 'O saldo reservado volta a ficar livre. Estoque e valor não mudaram.'}
                  </span>
                </Stack>
              )}
            </Stack>

            <SheetFooter data-contract="acoes">
              {detalhe.acoes.continuar && (
                <Button asChild>
                  <Link href={`/vendas/devolucoes/venda/${detalhe.venda_id}?rascunho=${detalhe.id}`}>Continuar rascunho</Link>
                </Button>
              )}
              {detalhe.acoes.receber && (
                <Button
                  disabled={enviando || faltaLaudo}
                  title={faltaLaudo ? 'A inspeção é obrigatória: dê o laudo de cada item.' : undefined}
                  onClick={() => agir(`/vendas/devolucoes/${detalhe.id}/receber`, 'POST', { inspecao: laudosDoPedido() })}
                  data-contract="receber"
                >
                  Receber mercadoria
                </Button>
              )}
              {detalhe.acoes.vale_troca && (
                <Button
                  variant="outline"
                  disabled={enviando}
                  onClick={() => agir(`/vendas/devolucoes/${detalhe.id}/vale-troca`, 'POST')}
                  title="O que falta pagar da devolução vira saldo do cliente, para usar no caixa como Adiantamento"
                >
                  Dar vale-troca
                </Button>
              )}
              {detalhe.acoes.imprimir && detalhe.devolucao_venda && (
                <Button variant="outline" onClick={() => imprimir(detalhe.devolucao_venda!)}>
                  Imprimir devolução
                </Button>
              )}
              {detalhe.acoes.excluir && (
                <Button variant="outline" disabled={enviando} onClick={() => agir(`/vendas/devolucoes/${detalhe.id}`, 'DELETE')}>
                  Excluir rascunho
                </Button>
              )}
              {detalhe.acoes.cancelar &&
                (cancelando ? (
                  <Button
                    variant="destructive"
                    disabled={enviando || motivoCancelamento.trim().length < 3}
                    onClick={() => agir(`/vendas/devolucoes/${detalhe.id}/cancelar`, 'POST', { motivo: motivoCancelamento.trim() })}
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
// COMPONENTE
// ──────────────────────────────────────────────────────────────
export default function OcorrenciasIndex({ abas, anteriores, kpis, ocorrencias, detalhe, filtros, permissions }: Props) {
  // Menu por ramo (ADR 0511): as telas irmãs já são abas no alto, e os botões que levavam a elas saem do cabeçalho.
  const telasNoMenu = useTudoNoShell([{ href: '/vendas/devolucoes/por-causa' }, { href: '/vendas/devolucoes/rma' }]);
  const total = abas.reduce((s, a) => s + a.n, 0);
  const vendoAnteriores = filtros.estado === ANTERIORES;
  // Protótipo: "Todas" e, depois, só os estados com registro (mais o escolhido, para não sumir).
  const visiveis = abas.filter((a) => a.n > 0 || a.estado === filtros.estado);

  const irPara = (params: Record<string, string | number | undefined>) =>
    router.get('/vendas/devolucoes', params, { preserveState: true, preserveScroll: true });

  const abrir = (id: number) =>
    router.get(
      '/vendas/devolucoes',
      { estado: filtros.estado || undefined, q: filtros.q || undefined, ver: id },
      { only: ['detalhe'], preserveState: true, preserveScroll: true },
    );
  const fechar = () =>
    router.get(
      '/vendas/devolucoes',
      { estado: filtros.estado || undefined, q: filtros.q || undefined },
      { only: ['detalhe'], preserveState: true, preserveScroll: true },
    );

  return (
    <>
      <Head title="Devoluções de venda" />

      <div data-contract="cabecalho">
        <PageHeader
          title="Devoluções de venda"
          subtitle={`${total} devoluções · ${kpis.em_andamento} em andamento · ${fmtBRL(kpis.valor_mes)} devolvidos no mês`}
          subnav={<SubNav items={NAV_VENDAS} ariaLabel="Vendas e telas vinculadas" />}
          actions={
            <Inline gap={2}>
              {!telasNoMenu && <>
                <Button asChild variant="outline">
                  <Link href="/vendas/devolucoes/por-causa" title="Relatório das devoluções por causa, no período" data-contract="link-por-causa">
                    Por causa
                  </Link>
                </Button>
                <Button asChild variant="outline">
                  <Link href="/vendas/devolucoes/rma" title="Envios ao fabricante" data-contract="link-rma">
                    RMA
                  </Link>
                </Button>
                {permissions.configurar && (
                  <Button asChild variant="outline">
                    <Link href="/vendas/devolucoes/configuracao">Motivo → depósito</Link>
                  </Button>
                )}
              </>}
              <Button asChild>
                <Link href="/sell-return/create" title="Escolha a venda finalizada que está voltando">
                  Nova devolução de venda
                </Link>
              </Button>
            </Inline>
          }
        />
      </div>

      <Grid data-contract="kpis" min="sm" gap={4} className="mt-4 px-6">
        <KpiCard label="Registradas" value={kpis.registradas_mes} description="devoluções no mês" />
        <KpiCard
          label="Em andamento"
          value={kpis.em_andamento}
          description="esperando uma etapa"
          tone={kpis.em_andamento > 0 ? 'warning' : 'default'}
        />
        <KpiCard label="Valor devolvido" value={fmtBRL(kpis.valor_mes)} description="recebidas no mês" />
        <KpiCard label="A pagar ao cliente" value={kpis.a_pagar} description="vendas com devolução não paga" />
      </Grid>

      {/* Com o menu por ramo já há duas linhas de abas em cima: a faixa só entra quando há mais de um estado. */}
      {(!telasNoMenu || visiveis.length > 0 || anteriores > 0 || vendoAnteriores) && <Inline asChild wrap gap={1} align="end" className="mt-6 border-y border-[var(--border)] px-6">
      <nav aria-label="Filtrar por estado" data-contract="abas">
        {[
          { estado: '', rotulo: 'Todas', n: total },
          ...visiveis,
          ...(anteriores > 0 || vendoAnteriores ? [{ estado: ANTERIORES, rotulo: 'Anteriores', n: anteriores }] : []),
        ].map((a) => {
          const ativa = a.estado === filtros.estado;
          return (
            <button
              key={a.estado || 'todas'}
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
      </Inline>}

      <div data-contract="lista" className="mt-4 px-6 pb-6">
        {vendoAnteriores && (
          <p data-contract="aviso-anteriores" className="mb-3 text-sm text-muted-foreground">
            Devoluções registradas antes desta tela, mostradas como estão gravadas. Aqui é só consulta e
            impressão; os valores não são recalculados.
          </p>
        )}
        {ocorrencias.data.length === 0 && !filtros.q ? (
          <EmptyState
            icon="rotate-ccw"
            title={filtros.estado ? 'Nenhum registro neste estado' : 'Nenhuma devolução registrada'}
            description={filtros.estado ? 'Escolha outra aba para ver os demais.' : 'Use "Nova devolução de venda" e escolha a venda que está voltando.'}
          />
        ) : (
          <DataTable
            columns={vendoAnteriores ? colunasAnteriores : colunas}
            data={ocorrencias.data}
            pagination={ocorrencias}
            endpoint="/vendas/devolucoes"
            filters={{ estado: filtros.estado || undefined }}
            initialSearch={filtros.q}
            searchPlaceholder="Número, cliente ou venda"
            emptyMessage="Nada com essa busca. Confira o número ou o nome."
            caption={vendoAnteriores ? 'Devoluções anteriores às ocorrências' : 'Ocorrências de devolução de venda'}
            rowKey={(l) => l.id}
            onRowClick={vendoAnteriores ? undefined : (l) => abrir(l.id)}
          />
        )}
      </div>

      <Gaveta detalhe={detalhe} onFechar={fechar} />
    </>
  );
}

// Layout persistente: o menu fica montado entre as telas (UC-SHELL-13).
OcorrenciasIndex.layout = (page: ReactNode) => (
  <AppShellV2 title="Devoluções de venda" breadcrumbItems={[{ label: 'Vendas' }, { label: 'Devoluções' }]}>{page}</AppShellV2>
);
