// SellReturn/Ocorrencias/Registrar — registro de uma ocorrência de devolução de venda
// (/vendas/devolucoes/venda/{venda}). ADR 0465, onda 1, passo 3.
//
// O que a tela faz:
//   - mostra, por linha da venda, o SALDO (vendido − já voltou − reservado) e em qual ocorrência
//     cada parte já voltou ("já voltou 3 na DV-0001");
//   - motivo e depósito por item; o motivo sugere o depósito ("motivo → depósito" da empresa);
//   - salva o rascunho NO SERVIDOR (mesmo DV-xxxx a cada salvamento; ?rascunho= retoma);
//   - conclui: confirma e, com a mercadoria na mão, recebe (efetiva) num passo só;
//   - onda 3: escolhe o que fazer com o valor (abater as parcelas, crédito com validade, vale-troca,
//     parcela a pagar, estorno na adquirente, cobrar normalmente) — EscolhaFinanceira;
//   - onda 4: cada item escolhe a resolução — Não entra, Devolver, Refazer (OS de retrabalho, em
//     garantia ou cobrável) ou Abater (percentual sobre o que o item ainda vale) — com "Marcar
//     todos", os três documentos na Conferência e o "Resultado da ocorrência" ao lado.
//
// REGRA MESTRE: esta tela não decide valor nem estoque. O total ao lado é PRÉVIA (a mesma conta
// do ProductUtil::calculateInvoiceTotal, mais o abatimento); o que vale é o total que o servidor
// devolve ao salvar, e o saldo é conferido de novo no servidor, com as linhas da venda travadas.
// Layout do protótipo Devolução V3.2 (seções numeradas + painel lateral, "Itens e resolução").
// Refs: Registrar.charter.md · Registrar.casos.md (UC-DVREG-*) · ADR 0465 · ADR 0093

import { useEffect, useMemo, useRef, useState } from 'react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, Link, router } from '@inertiajs/react';
import { toast } from 'sonner';
import { CircleCheck, FileText, Info, Landmark, Package, TriangleAlert } from 'lucide-react';
import { PageHeader } from '@/Components/PageHeader';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Checkbox } from '@/Components/ui/checkbox';
import { Segmented } from '@/Components/ui/segmented';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Grid, Inline, Stack } from '@/Components/layout';
import { AvisoConferencia, SecaoDevolucao } from '../_components/secao';
import { lerFila, urlDoRegistro } from '../_components/devolucaoFila';
import { fmtDataBr as fmtData } from '@/Lib/datetime-br';
import { parseDecimalPtBR as numBR } from '@/Lib/numberPtBR';
import { fmtQtd } from '@/Pages/Sells/_components/v3/numeros';
import { ESTADOS, enviar, fmtBRL } from './_components/ocorrencia';
import { EscolhaFinanceira, type Escolha, type ParcelaNaPrevia, type SituacaoFinanceira } from './_components/EscolhaFinanceira';
import { escolhaCompleta, escolhaInicial } from './_components/regrasDaEscolha';
import { DocumentosDaOcorrencia } from './_components/DocumentosDaOcorrencia';
import {
  PERCENTUAL_PADRAO,
  RESOLUCOES,
  type Resolucao,
  baseDoAbatimento,
  dicaDaResolucao,
  precoQueSobrou,
  quantidadePadrao,
  sequenciaDosDocumentos,
  valorDoAbatimento,
} from './_components/resolucao';

// ──────────────────────────────────────────────────────────────
// TIPOS — paridade DevolucaoVendaController@registrar
// ──────────────────────────────────────────────────────────────
interface OcorrenciaDaLinha {
  id: number;
  numero: string;
  estado: string;
  quantidade: number;
}

interface Linha {
  sell_line_id: number;
  produto: string;
  sku: string | null;
  unidade: string;
  permite_decimal: boolean;
  preco_unitario: number;
  abatido_unitario: number; // onda 4: o que cada unidade já perdeu em abatimentos
  vendida: number;
  devolvida: number;
  reservada: number;
  saldo: number;
  ocorrencias: OcorrenciaDaLinha[];
}

interface Venda {
  id: number;
  numero: string;
  data: string;
  cliente: string | null;
  local: string | null;
  location_id: number;
  imposto: { nome: string; percentual: number } | null;
  desconto_sugerido: { tipo: 'fixed' | 'percentage'; valor: number };
  linhas: Linha[];
  cliente_aceita_vale: boolean; // US-VEST-021 — falso no "Cliente padrão"
  devolucao: { id: number; numero: string; total: number; pago: number; a_pagar: number; situacao: string } | null;
}

/** POST /vendas/devolucoes/venda/{venda}/previa — a conta do servidor (UC-DVREG-09). */
interface PreviaFinanceira {
  ocorrencia_total: number;
  ocorrencia_abatimento: number;
  acumulado_antes: number;
  total: number; // a devolução da venda depois desta ocorrência
  ja_pago_ao_cliente: number;
  devido_ao_cliente: number;
  financeiro: {
    tem_titulo: boolean;
    em_aberto_na_venda: number;
    ja_abatido: number;
    abate: number;
    credito: number;
    parcelas: ParcelaNaPrevia[];
  } | null;
}

interface Motivo {
  codigo: string;
  rotulo: string;
  destino_tipo: 'estoque' | 'perda';
  destino_location_id: number | null; // null = o local da venda
  padrao_tipo: string;
}

interface Rascunho {
  id: number;
  numero: string;
  motivo_geral: string | null;
  desconto_tipo: 'fixed' | 'percentage';
  desconto_valor: number;
  antes_imposto: number;
  total: number;
  itens: {
    sell_line_id: number;
    quantidade: number;
    motivo: string | null;
    destino_tipo: string;
    destino_location_id: number | null;
    resolucao: 'devolver' | 'refazer' | 'abater';
    percentual: number | null;
  }[];
  refacao_tipo: 'garantia' | 'cobravel' | null;
  refacao_motivo: string | null;
}

/** Onda 2 · a venda pode ter NF-e de devolução? Null = flag desligada ou sem permissão fiscal. */
interface NfeDaVenda {
  disponivel: boolean;
  motivo: string | null;
  modelo: string | null;
  numero: string | null;
  avisos: string[];
}

/** Onda 4 · como a venda abate: com Nota de Crédito, só no financeiro (sem NF-e 55) ou bloqueado. */
interface AbatimentoDaVenda {
  modo: 'nota' | 'financeiro' | 'bloqueado';
  motivo: string | null;
  nota: string | null;
}

interface Props {
  venda: Venda;
  motivos: Motivo[];
  locais: { id: number; nome: string }[];
  rascunho: Rascunho | null;
  nfe: NfeDaVenda | null;
  financeiro: SituacaoFinanceira;
  abatimento: AbatimentoDaVenda;
  refacao: { disponivel: boolean; motivos: string[] };
}

interface OcorrenciaSalva {
  id: number;
  numero: string;
  estado: string;
  antes_imposto: number;
  imposto: number;
  desconto: number;
  total: number;
}

interface ResultadoDocumento {
  ok: boolean;
  mensagem: string;
}

interface ItemForm {
  resolucao: Resolucao;
  quantidade: string; // devolver e refazer
  percentual: string; // abater
  motivo: string;
  destino: string; // 'perda' | 'loc:<id>'
}

const SEM_MOTIVO = '__sem__';
const PERDA = 'perda';

const txt = (n: number): string => (n ? String(n).replace('.', ',') : '');

/** "já voltou 3 na DV-0001 e 2 na DV-0002" — e o que está reservado, esperando o recebimento. */
function jaVoltou(l: Linha): string | null {
  const efetivadas = l.ocorrencias.filter((o) => o.estado !== 'aguardando_recebimento');
  const reservadas = l.ocorrencias.filter((o) => o.estado === 'aguardando_recebimento');
  const partes: string[] = [];
  if (efetivadas.length) {
    partes.push(`já voltou ${efetivadas.map((o) => `${fmtQtd(o.quantidade)} na ${o.numero}`).join(' e ')}`);
  }
  if (reservadas.length) {
    partes.push(`${reservadas.map((o) => `${fmtQtd(o.quantidade)} reservado na ${o.numero}`).join(' e ')} (aguardando recebimento)`);
  }
  return partes.length ? partes.join(' · ') : null;
}

const rotulo = 'text-[10.5px] font-semibold uppercase tracking-[.04em] text-[var(--text-dim)]';

export default function OcorrenciaRegistrar({ venda, motivos, locais, rascunho, nfe, financeiro, abatimento, refacao }: Props) {
  const localDaVenda = `loc:${venda.location_id}`;
  const destinoDoMotivo = (codigo: string): string => {
    const m = motivos.find((x) => x.codigo === codigo);
    if (!m) return localDaVenda;
    if (m.destino_tipo === 'perda') return PERDA;
    return m.destino_location_id ? `loc:${m.destino_location_id}` : localDaVenda;
  };

  const [itens, setItens] = useState<ItemForm[]>(() =>
    venda.linhas.map((l) => {
      const r = rascunho?.itens.find((i) => i.sell_line_id === l.sell_line_id);
      if (!r) return { resolucao: 'nao_entra' as Resolucao, quantidade: '', percentual: '', motivo: SEM_MOTIVO, destino: localDaVenda };
      const resolucao: Resolucao = r.resolucao ?? 'devolver';
      return {
        resolucao,
        // No abatimento o servidor guarda o saldo como quantidade; a tela usa só o percentual.
        quantidade: resolucao === 'abater' ? '' : txt(r.quantidade),
        percentual: r.percentual === null || r.percentual === undefined ? '' : txt(r.percentual),
        motivo: r.motivo ?? SEM_MOTIVO,
        destino: r.destino_tipo === PERDA ? PERDA : `loc:${r.destino_location_id ?? venda.location_id}`,
      };
    }),
  );
  const [descontoTipo, setDescontoTipo] = useState<'fixed' | 'percentage'>(rascunho?.desconto_tipo ?? venda.desconto_sugerido.tipo);
  const [descontoValor, setDescontoValor] = useState<string>(txt(rascunho ? rascunho.desconto_valor : venda.desconto_sugerido.valor));
  const [motivoGeral, setMotivoGeral] = useState(rascunho?.motivo_geral ?? '');
  const [receberAgora, setReceberAgora] = useState(true);
  // Onda 3 — o que fazer com o valor desta ocorrência (as opções e os bloqueios vêm do servidor).
  const [escolha, setEscolha] = useState<Escolha>(() => escolhaInicial(financeiro));
  // Onda 2: a NF-e de devolução sai no recebimento, dentro do fluxo. Ligada por padrão quando a venda
  // tem nota; a devolução fica salva mesmo se a nota for recusada (dá para emitir pela gaveta).
  const [emitirNfe, setEmitirNfe] = useState(nfe?.disponivel ?? false);
  const [salva, setSalva] = useState<OcorrenciaSalva | null>(
    rascunho
      ? { id: rascunho.id, numero: rascunho.numero, estado: 'rascunho', antes_imposto: rascunho.antes_imposto, imposto: 0, desconto: rascunho.desconto_valor, total: rascunho.total }
      : null,
  );
  const [enviando, setEnviando] = useState(false);
  // Onda 4 · refação: garantia (custo vai para perda de qualidade) ou cobrável (venda nova em rascunho).
  const [refacaoTipo, setRefacaoTipo] = useState<'' | 'garantia' | 'cobravel'>(rascunho?.refacao_tipo ?? '');
  const [refacaoMotivo, setRefacaoMotivo] = useState<string>(rascunho?.refacao_motivo ?? refacao.motivos[0] ?? '');
  const abatimentoSoFinanceiro = abatimento.modo === 'financeiro';

  /** A resolução está liberada para a linha? (Abater: venda bloqueada ou devolução aguardando.) */
  const bloqueioDa = (l: Linha, r: Resolucao): string | null => {
    if (r === 'nao_entra') return null;
    if (l.saldo <= 0) return 'Sem saldo com o cliente.';
    if (r === 'refazer' && !refacao.disponivel) return 'A refação abre uma OS na Produção, que não está disponível.';
    if (r === 'abater' && abatimento.modo === 'bloqueado') return abatimento.motivo ?? 'Esta venda não abate.';
    if (r === 'abater' && l.reservada > 0) return 'Tem devolução aguardando o recebimento: receba ou cancele antes de abater.';
    return null;
  };

  // Padrões do protótipo (`setRs`): devolver = o saldo, refazer = 1, abater = 10%.
  const comResolucao = (x: ItemForm, r: Resolucao, l: Linha): ItemForm => ({
    ...x,
    resolucao: r,
    quantidade: r === 'devolver' || r === 'refazer' ? quantidadePadrao(r, l.saldo, x.resolucao === r ? x.quantidade : '', txt) : x.quantidade,
    percentual: r === 'abater' ? x.percentual || PERCENTUAL_PADRAO : x.percentual,
  });

  const mudar = (i: number, campo: keyof ItemForm, valor: string) =>
    setItens((xs) =>
      xs.map((x, j) => {
        if (j !== i) return x;
        // O motivo sugere o depósito ("motivo → depósito" da empresa); a pessoa pode trocar depois.
        if (campo === 'motivo') return { ...x, motivo: valor, destino: valor === SEM_MOTIVO ? x.destino : destinoDoMotivo(valor) };
        if (campo === 'resolucao') return comResolucao(x, valor as Resolucao, venda.linhas[j]!);
        return { ...x, [campo]: valor };
      }),
    );

  /** "Marcar todos" (protótipo `data-rsall`): só as linhas em que a resolução está liberada. */
  const marcarTodos = (r: Resolucao) =>
    setItens((xs) =>
      xs.map((x, i) => {
        const l = venda.linhas[i]!;
        if (r === 'nao_entra') return { ...x, resolucao: 'nao_entra' };
        return bloqueioDa(l, r) === null ? comResolucao(x, r, l) : x;
      }),
    );

  // R1 na tela: até o saldo; fração só quando a unidade aceita; percentual de 0 a 100. O servidor
  // confere de novo.
  const erros = venda.linhas.map((l, i) => {
    const f = itens[i];
    if (!f || f.resolucao === 'nao_entra') return null;
    const bloqueio = bloqueioDa(l, f.resolucao);
    if (bloqueio) return bloqueio;
    if (f.resolucao === 'abater') {
      const p = numBR(f.percentual);
      if (Number.isNaN(p) || p <= 0 || p > 100) return 'De 0 a 100%, maior que zero.';
      return null;
    }
    const q = numBR(f.quantidade);
    if (Number.isNaN(q) || q <= 0) return 'Informe a quantidade.';
    if (q > l.saldo + 0.00001) return `Até ${fmtQtd(l.saldo)}.`;
    if (!l.permite_decimal && !Number.isInteger(q)) return 'Esta unidade não aceita fração.';
    return null;
  });
  const escolhidos = venda.linhas
    .map((l, i) => ({ l, f: itens[i]!, q: numBR(itens[i]?.quantidade ?? ''), p: numBR(itens[i]?.percentual ?? '') }))
    .filter((x) => x.f.resolucao !== 'nao_entra');
  const aDevolver = escolhidos.filter((x) => x.f.resolucao === 'devolver');
  const aRefazer = escolhidos.filter((x) => x.f.resolucao === 'refazer');
  const aAbater = escolhidos.filter((x) => x.f.resolucao === 'abater');
  const temDevolver = aDevolver.length > 0;
  const semMotivo = aDevolver.filter((x) => x.f.motivo === SEM_MOTIVO).length;
  const refacaoCompleta = aRefazer.length === 0 || (refacaoTipo !== '' && refacaoMotivo.trim() !== '');
  const valido = escolhidos.length > 0 && erros.every((e) => e === null) && !Number.isNaN(numBR(descontoValor)) && refacaoCompleta;

  // Prévia: a conta do ProductUtil::calculateInvoiceTotal (subtotal − desconto + imposto sobre o
  // líquido) só sobre o que DEVOLVE, pelo preço que sobrou (A2); o abatimento soma por fora (A1).
  const previa = useMemo(() => {
    const antes = aDevolver.reduce((s, x) => s + (x.q || 0) * precoQueSobrou(x.l.preco_unitario, x.l.abatido_unitario), 0);
    const dv = numBR(descontoValor) || 0;
    const desconto = descontoTipo === 'percentage' ? (dv / 100) * antes : dv;
    const imposto = venda.imposto ? (venda.imposto.percentual / 100) * (antes - desconto) : 0;
    const devolucao = antes + imposto - desconto;
    const abatido = aAbater.reduce((s, x) => s + valorDoAbatimento(x.l.saldo, x.l.preco_unitario, x.l.abatido_unitario, x.p), 0);
    const referenciaRefacao = aRefazer.reduce((s, x) => s + (x.q || 0) * precoQueSobrou(x.l.preco_unitario, x.l.abatido_unitario), 0);
    return { antes, desconto, imposto, devolucao, abatido, referenciaRefacao, total: devolucao + abatido };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [itens, descontoTipo, descontoValor]);
  // Só refação: nada sai da venda, não há escolha financeira a fazer.
  const temValor = previa.total > 0.0049;
  // Sem item "Devolver" não há mercadoria a esperar: conclui na hora.
  const receberEfetivo = !temDevolver || receberAgora;

  const pedido = () => ({
    rascunho_id: salva?.estado === 'rascunho' ? salva.id : null,
    itens: escolhidos.map(({ l, f, q, p }) => {
      const motivo = f.motivo === SEM_MOTIVO ? null : f.motivo;
      if (f.resolucao === 'abater') return { sell_line_id: l.sell_line_id, resolucao: 'abater', percentual: p, motivo };
      if (f.resolucao === 'refazer') return { sell_line_id: l.sell_line_id, resolucao: 'refazer', quantidade: q, motivo };
      return {
        sell_line_id: l.sell_line_id,
        resolucao: 'devolver',
        quantidade: q,
        motivo,
        destino_tipo: f.destino === PERDA ? 'perda' : 'estoque',
        destino_location_id: f.destino === PERDA ? null : Number(f.destino.replace('loc:', '')),
      };
    }),
    desconto_tipo: descontoTipo,
    desconto_valor: numBR(descontoValor) || 0,
    motivo_geral: motivoGeral.trim() || null,
    refacao_tipo: aRefazer.length ? refacaoTipo || null : null,
    refacao_motivo: aRefazer.length ? refacaoMotivo.trim() || null : null,
  });

  // UC-DVREG-09 · prévia financeira pelo servidor: total da ocorrência e o que a devolução da venda
  // faz no título dela (abate) ou vira crédito do cliente. Só leitura; a última resposta vale.
  const [previaFin, setPreviaFin] = useState<PreviaFinanceira | null>(null);
  const [previaErro, setPreviaErro] = useState<string | null>(null);
  const pedidoDaPrevia = valido ? JSON.stringify(pedido()) : '';
  const ultima = useRef(0);
  useEffect(() => {
    if (!pedidoDaPrevia) {
      setPreviaFin(null);
      setPreviaErro(null);
      return;
    }
    const vez = ++ultima.current;
    const espera = window.setTimeout(async () => {
      const r = await enviar<PreviaFinanceira>(`/vendas/devolucoes/venda/${venda.id}/previa`, 'POST', JSON.parse(pedidoDaPrevia));
      if (vez !== ultima.current) return;
      if (!r.ok || !r.dados) {
        setPreviaFin(null);
        setPreviaErro(r.mensagem);
        return;
      }
      setPreviaFin(r.dados);
      setPreviaErro(null);
    }, 400);
    return () => window.clearTimeout(espera);
  }, [pedidoDaPrevia, venda.id]);
  // Dupla prova à vista: o total da tela e o do servidor têm de bater.
  const totalDivergente = previaFin !== null && Math.abs(previaFin.ocorrencia_total - previa.total) > 0.005;
  const podeConcluir = valido && (!temValor || escolhaCompleta(escolha));

  const totalSaldo = venda.linhas.reduce((s, l) => s + l.saldo, 0);

  const salvarRascunho = async () => {
    if (!valido) return;
    setEnviando(true);
    const r = await enviar<{ ocorrencia: OcorrenciaSalva }>(`/vendas/devolucoes/venda/${venda.id}/rascunho`, 'POST', pedido());
    setEnviando(false);
    if (!r.ok || !r.dados) {
      toast.error(r.mensagem);
      return;
    }
    setSalva(r.dados.ocorrencia);
    // Recarregar a página retoma o mesmo rascunho.
    const url = new URL(window.location.href);
    url.searchParams.set('rascunho', String(r.dados.ocorrencia.id));
    window.history.replaceState(window.history.state, '', url.toString());
    toast.success(`Rascunho ${r.dados.ocorrencia.numero} salvo.`);
  };

  const concluir = async () => {
    if (!podeConcluir) return;
    setEnviando(true);
    const r = await enviar<{
      ocorrencia: OcorrenciaSalva;
      mensagem: string;
      nfe?: ResultadoDocumento;
      documentos?: { nota_credito: ResultadoDocumento | null; refacao: ResultadoDocumento | null };
    }>(`/vendas/devolucoes/venda/${venda.id}/concluir`, 'POST', {
      ...pedido(),
      receber_agora: receberEfetivo,
      financeiro: temValor
        ? {
            opcao: escolha.opcao,
            forma: escolha.opcao === 'parcela' ? escolha.forma : null,
            vencimento: escolha.opcao === 'parcela' ? escolha.vencimento : null,
            autorizacao: escolha.opcao === 'estorno' ? escolha.autorizacao.trim() : null,
          }
        : null,
      emitir_nfe: temDevolver && receberEfetivo && emitirNfe && (nfe?.disponivel ?? false),
    });
    setEnviando(false);
    if (!r.ok || !r.dados) {
      toast.error(r.mensagem);
      return;
    }
    const oc = r.dados.ocorrencia;
    toast.success(`${oc.numero}: ${r.mensagem} Total ${fmtBRL(oc.total)}.`);
    const nota = r.dados.nfe;
    if (nota?.ok) toast.success(nota.mensagem);
    if (nota && !nota.ok) toast.error(`A devolução foi salva, mas a NF-e de devolução não: ${nota.mensagem} Dá para emitir pela gaveta.`);
    // Onda 4: Nota de Crédito e OS de retrabalho saem depois da NF-e; o que falhar fica na gaveta.
    for (const doc of [r.dados.documentos?.nota_credito, r.dados.documentos?.refacao]) {
      if (!doc) continue;
      if (doc.ok) toast.success(doc.mensagem);
      else toast.error(`A ocorrência foi salva, mas: ${doc.mensagem}`);
    }
    const fila = lerFila(window.location.search);
    if (fila.length) {
      toast.info(`Agora a venda seguinte — faltam ${fila.length}.`);
      router.visit(urlDoRegistro(fila));
    } else {
      router.visit(`/vendas/devolucoes?ver=${oc.id}`);
    }
  };

  const opcoesDestino = [
    ...locais.map((l) => ({ valor: `loc:${l.id}`, rotulo: l.id === venda.location_id ? `${l.nome} (local da venda)` : l.nome })),
    { valor: PERDA, rotulo: 'Perdas' },
  ];
  if (!locais.some((l) => l.id === venda.location_id)) {
    opcoesDestino.unshift({ valor: localDaVenda, rotulo: `${venda.local ?? 'Local da venda'} (local da venda)` });
  }
  const nomeDestino = (valor: string) => opcoesDestino.find((o) => o.valor === valor)?.rotulo ?? '—';
  const unidadesARefazer = aRefazer.reduce((s, x) => s + (x.q || 0), 0);

  return (
    <AppShellV2 title="Nova devolução de venda" breadcrumbItems={[{ label: 'Vendas' }, { label: 'Devoluções', href: '/vendas/devolucoes' }, { label: 'Registrar' }]}>
      <Head title="Nova devolução de venda" />
      <div data-contract="cabecalho">
        <PageHeader
          title={salva ? `Devolução ${salva.numero}` : 'Nova devolução de venda'}
          subtitle={`Venda #${venda.numero} · ${venda.cliente ?? 'sem cliente'}`}
          actions={
            <Button asChild variant="outline">
              <Link href="/vendas/devolucoes">Voltar à lista</Link>
            </Button>
          }
        />
      </div>

      <Grid gap={4} className="mt-4 lg:grid-cols-[minmax(0,1fr)_336px]">
        <Stack gap={3} className="min-w-0">
          <SecaoDevolucao data-contract="venda-origem" passo={1} icone={<FileText />} titulo="Origem da devolução" sub="A venda finalizada que está voltando.">
            <Grid min="sm" gap={4} className="text-sm">
              <Stack gap={0}>
                <span className={rotulo}>Venda</span>
                <Link href={`/sells/${venda.id}`} className="font-mono font-semibold">
                  #{venda.numero}
                </Link>
                <span className="text-xs text-muted-foreground">Finalizada em {fmtData(venda.data)}</span>
              </Stack>
              <Stack gap={0}>
                <span className={rotulo}>Cliente</span>
                <strong className="break-words">{venda.cliente ?? '—'}</strong>
              </Stack>
              <Stack gap={0}>
                <span className={rotulo}>Entra no estoque de</span>
                <strong className="break-words">{venda.local ?? '—'}</strong>
                <span className="text-xs text-muted-foreground">Depois segue para o depósito de cada item</span>
              </Stack>
            </Grid>
            <Inline justify="end" className="mt-2">
              <Button asChild variant="ghost" size="sm">
                <Link href="/sell-return/create">Trocar venda</Link>
              </Button>
            </Inline>
          </SecaoDevolucao>

          <SecaoDevolucao
            data-contract="itens"
            passo={2}
            icone={<Package />}
            tom="success"
            titulo="Itens e resolução"
            sub="Escolha o que acontece com cada item: volta, é refeito ou fica com o cliente com abatimento."
            semPadding
            direita={
              <Inline gap={1} className="items-center" data-contract="marcar-todos">
                <span className={rotulo}>Marcar todos</span>
                <Button type="button" variant="outline" size="sm" onClick={() => marcarTodos('devolver')} disabled={totalSaldo <= 0} data-contract="devolver-tudo">
                  Devolver
                </Button>
                <Button type="button" variant="outline" size="sm" onClick={() => marcarTodos('refazer')} disabled={totalSaldo <= 0 || !refacao.disponivel}>
                  Refazer
                </Button>
                <Button type="button" variant="outline" size="sm" onClick={() => marcarTodos('abater')} disabled={totalSaldo <= 0 || abatimento.modo === 'bloqueado'}>
                  Abater
                </Button>
                <Button type="button" variant="ghost" size="sm" onClick={() => marcarTodos('nao_entra')}>
                  Limpar
                </Button>
              </Inline>
            }
          >
            <div className="overflow-x-auto">
              <table className="w-full text-[12.5px]" aria-label="Itens da venda, saldo e a resolução de cada um">
                <thead>
                  <tr className="border-b border-[var(--border)] bg-[var(--bg-2)] text-left text-[10.5px] uppercase tracking-[.04em] text-[var(--text-dim)] [&>th]:font-semibold">
                    <th className="px-2.5 py-2">Item</th>
                    <th className="px-2.5 py-2 text-right">Saldo</th>
                    <th className="px-2.5 py-2">Resolução</th>
                    <th className="px-2.5 py-2 text-right">Qtd. ou %</th>
                    <th className="px-2.5 py-2">Motivo → destino</th>
                    <th className="px-2.5 py-2 text-right">Valor</th>
                  </tr>
                </thead>
                <tbody>
                  {venda.linhas.map((l, i) => {
                    const f = itens[i]!;
                    const q = numBR(f.quantidade);
                    const p = numBR(f.percentual);
                    const historico = jaVoltou(l);
                    const preco = precoQueSobrou(l.preco_unitario, l.abatido_unitario);
                    const rs = f.resolucao;
                    return (
                      <tr
                        key={l.sell_line_id}
                        className={`border-b border-[var(--border-2)] align-top ${rs === 'nao_entra' ? 'text-[var(--text-dim)]' : ''}`}
                        data-contract="linha"
                        data-resolucao={rs}
                      >
                        <td className="px-2.5 py-2">
                          <strong className="block break-words">{l.produto}</strong>
                          <span className="text-xs text-muted-foreground">
                            {l.sku ? `${l.sku} · ` : ''}
                            {fmtBRL(l.preco_unitario)} /{l.unidade}
                          </span>
                          {l.abatido_unitario > 0 && (
                            <span className="block text-xs text-[var(--text-dim)]" data-contract="ja-abatido">
                              já abatido {fmtBRL(l.abatido_unitario)} /{l.unidade} · vale {fmtBRL(preco)}
                            </span>
                          )}
                          {historico && (
                            <span className="block text-xs text-[var(--text-dim)]" data-contract="ja-voltou">
                              {historico}
                            </span>
                          )}
                        </td>
                        <td className="px-2.5 py-2 text-right">
                          <strong className="font-mono">{fmtQtd(l.saldo)}</strong>
                          <span className="block text-xs text-muted-foreground">
                            de {fmtQtd(l.vendida)} · {fmtQtd(l.devolvida)} já dev.
                          </span>
                        </td>
                        <td className="px-2.5 py-2">
                          <Stack gap={1}>
                            <Select value={rs} onValueChange={(v) => mudar(i, 'resolucao', v)} disabled={l.saldo <= 0}>
                              <SelectTrigger className="h-[35px] w-36" aria-label={`Resolução de ${l.produto}`} data-contract="resolucao">
                                <SelectValue />
                              </SelectTrigger>
                              <SelectContent>
                                {RESOLUCOES.map((o) => (
                                  <SelectItem key={o.valor} value={o.valor} disabled={bloqueioDa(l, o.valor) !== null}>
                                    {o.rotulo}
                                  </SelectItem>
                                ))}
                              </SelectContent>
                            </Select>
                            {rs !== 'nao_entra' && <span className="text-xs text-muted-foreground">{dicaDaResolucao(rs, abatimentoSoFinanceiro)}</span>}
                          </Stack>
                        </td>
                        <td className="px-2.5 py-2 text-right">
                          {rs === 'nao_entra' ? (
                            <span className="text-[var(--text-dim)]">—</span>
                          ) : rs === 'abater' ? (
                            <Inline gap={1} className="items-center justify-end">
                              <Label htmlFor={`pct-${l.sell_line_id}`} className="sr-only">
                                Percentual de abatimento de {l.produto}
                              </Label>
                              <Input
                                id={`pct-${l.sell_line_id}`}
                                inputMode="decimal"
                                className="h-[35px] w-20 text-right font-mono"
                                value={f.percentual}
                                aria-invalid={erros[i] ? true : undefined}
                                onChange={(e) => mudar(i, 'percentual', e.target.value)}
                              />
                              <span className="text-[var(--text-dim)]">%</span>
                            </Inline>
                          ) : (
                            <>
                              <Label htmlFor={`qtd-${l.sell_line_id}`} className="sr-only">
                                {rs === 'refazer' ? `Quantidade de ${l.produto} a refazer` : `Quantidade de ${l.produto} que volta agora`}
                              </Label>
                              <Input
                                id={`qtd-${l.sell_line_id}`}
                                inputMode="decimal"
                                className="ml-auto h-[35px] w-24 text-right font-mono"
                                value={f.quantidade}
                                placeholder="0"
                                aria-invalid={erros[i] ? true : undefined}
                                onChange={(e) => mudar(i, 'quantidade', e.target.value)}
                              />
                            </>
                          )}
                          {erros[i] && <span className="block text-xs text-destructive">{erros[i]}</span>}
                        </td>
                        <td className="px-2.5 py-2">
                          {rs !== 'nao_entra' && (
                            <Stack gap={1}>
                              <Select value={f.motivo} onValueChange={(v) => mudar(i, 'motivo', v)} disabled={l.saldo <= 0}>
                                <SelectTrigger className="h-[35px] w-56" aria-label={`Motivo de ${l.produto}`}>
                                  <SelectValue placeholder="Motivo" />
                                </SelectTrigger>
                                <SelectContent>
                                  <SelectItem value={SEM_MOTIVO}>Sem motivo</SelectItem>
                                  {motivos.map((m) => (
                                    <SelectItem key={m.codigo} value={m.codigo}>
                                      {m.rotulo}
                                    </SelectItem>
                                  ))}
                                </SelectContent>
                              </Select>
                              {rs === 'devolver' ? (
                                <Select value={f.destino} onValueChange={(v) => mudar(i, 'destino', v)} disabled={l.saldo <= 0}>
                                  <SelectTrigger className="h-[35px] w-56" aria-label={`Depósito de ${l.produto}`}>
                                    <SelectValue placeholder="Depósito" />
                                  </SelectTrigger>
                                  <SelectContent>
                                    {opcoesDestino.map((o) => (
                                      <SelectItem key={o.valor} value={o.valor}>
                                        → {o.rotulo}
                                      </SelectItem>
                                    ))}
                                  </SelectContent>
                                </Select>
                              ) : (
                                <span className="text-xs text-muted-foreground">{rs === 'refazer' ? '→ OS de retrabalho' : '→ fica com o cliente'}</span>
                              )}
                            </Stack>
                          )}
                        </td>
                        <td className="px-2.5 py-2 text-right font-mono" data-contract="valor-item">
                          {rs === 'devolver' && q > 0 ? (
                            fmtBRL(q * preco)
                          ) : rs === 'refazer' && q > 0 ? (
                            <>
                              {fmtBRL(q * preco)}
                              <span className="block text-xs text-muted-foreground">referência</span>
                            </>
                          ) : rs === 'abater' && p > 0 ? (
                            <>
                              <b>{fmtBRL(valorDoAbatimento(l.saldo, l.preco_unitario, l.abatido_unitario, p))}</b>
                              <span className="block text-xs text-muted-foreground">de {fmtBRL(baseDoAbatimento(l.saldo, l.preco_unitario, l.abatido_unitario))}</span>
                            </>
                          ) : (
                            '—'
                          )}
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
                <tfoot>
                  <tr className="text-xs text-muted-foreground">
                    <td colSpan={5} className="px-2.5 py-2" data-contract="contagem">
                      {aDevolver.length} a devolver · {aRefazer.length} a refazer · {aAbater.length} com abatimento
                    </td>
                    <td className="px-2.5 py-2 text-right font-mono font-semibold text-foreground">{fmtBRL(previa.total)}</td>
                  </tr>
                </tfoot>
              </table>
            </div>
            {aRefazer.length > 0 && (
              <Grid gap={3} className="border-t border-[var(--border-2)] p-3 md:grid-cols-2" data-contract="refacao">
                <Stack gap={1}>
                  <span className={rotulo}>Refação</span>
                  <Segmented
                    aria-label="Tipo da refação"
                    value={refacaoTipo}
                    onValueChange={(v) => setRefacaoTipo(v as 'garantia' | 'cobravel')}
                    options={[
                      { value: 'garantia', label: 'Garantia · sem cobrança' },
                      { value: 'cobravel', label: 'Cobrável · venda nova' },
                    ]}
                  />
                  {refacaoTipo === '' && <span className="text-xs text-destructive">Escolha garantia ou cobrável.</span>}
                </Stack>
                <Stack gap={1}>
                  <Label className={rotulo}>Motivo da refação</Label>
                  <Select value={refacaoMotivo} onValueChange={setRefacaoMotivo}>
                    <SelectTrigger className="h-[35px]" aria-label="Motivo da refação">
                      <SelectValue placeholder="Motivo" />
                    </SelectTrigger>
                    <SelectContent>
                      {refacao.motivos.map((m) => (
                        <SelectItem key={m} value={m}>
                          {m}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                </Stack>
              </Grid>
            )}
          </SecaoDevolucao>

          <SecaoDevolucao data-contract="conferencia" passo={3} icone={<CircleCheck />} titulo="Conferência" sub="O que a combinação escolhida gera, e os avisos antes de concluir.">
            <Stack gap={2}>
              {escolhidos.length > 0 && (
                <DocumentosDaOcorrencia
                  devolver={aDevolver.map((x) => ({ rotulo: x.l.produto, valor: `${fmtQtd(x.q || 0)} ${x.l.unidade}` }))}
                  refazer={aRefazer.map((x) => ({ rotulo: x.l.produto, valor: `${fmtQtd(x.q || 0)} ${x.l.unidade}` }))}
                  abater={aAbater.map((x) => ({
                    rotulo: x.l.produto,
                    valor: `${fmtQtd(x.p || 0)}% · ${fmtBRL(valorDoAbatimento(x.l.saldo, x.l.preco_unitario, x.l.abatido_unitario, x.p))}`,
                  }))}
                  totalDevolucao={fmtBRL(previa.devolucao)}
                  totalAbatimento={fmtBRL(previa.abatido)}
                  refacao={{ tipo: refacaoTipo, motivo: refacaoMotivo, vendaNova: refacaoTipo === 'cobravel' ? fmtBRL(previa.referenciaRefacao) : null }}
                  notaDaVenda={abatimento.nota ?? nfe?.numero ?? null}
                  abatimentoSoFinanceiro={abatimentoSoFinanceiro}
                  sequencia={sequenciaDosDocumentos(aDevolver.length, abatimentoSoFinanceiro ? 0 : aAbater.length, aRefazer.length)}
                />
              )}
              {escolhidos.length === 0 ? (
                <AvisoConferencia tom="destructive" icone={<TriangleAlert />} titulo={totalSaldo > 0 ? 'Nenhum item com resolução.' : 'Nada mais pode voltar.'}>
                  {totalSaldo > 0 ? 'Escolha, em cada item, se ele volta, é refeito ou recebe abatimento.' : 'Tudo o que foi vendido já voltou ou está reservado em outra devolução.'}
                </AvisoConferencia>
              ) : (
                valido && (
                  <AvisoConferencia tom="success" icone={<CircleCheck />} titulo={receberEfetivo ? 'Pronta para concluir.' : 'Pronta para confirmar.'}>
                    {[
                      ...aDevolver.map((x) => `${fmtQtd(x.q)} ${x.l.unidade} de ${x.l.produto} → ${nomeDestino(x.f.destino)}`),
                      ...aRefazer.map((x) => `${fmtQtd(x.q)} ${x.l.unidade} de ${x.l.produto} → OS de retrabalho`),
                      ...aAbater.map((x) => `${fmtQtd(x.p)}% de abatimento em ${x.l.produto}`),
                    ].join('; ')}
                    .
                  </AvisoConferencia>
                )
              )}
              {aAbater.length > 0 && !abatimentoSoFinanceiro && (
                <AvisoConferencia tom="warning" icone={<TriangleAlert />} titulo="Nota de Crédito: efeito no ICMS a validar com o contador.">
                  A nota sai sem ICMS, PIS e COFINS (valor e IBS/CBS). O abatimento é calculado sobre o saldo do item que fica com o cliente.
                </AvisoConferencia>
              )}
              {aAbater.length > 0 && abatimentoSoFinanceiro && (
                <AvisoConferencia tom="info" icone={<Info />} titulo="Abatimento só no financeiro.">
                  {abatimento.motivo ?? 'Venda sem NF-e: o abatimento tira valor da venda sem documento fiscal.'}
                </AvisoConferencia>
              )}
              {aRefazer.length > 0 && refacaoTipo !== '' && (
                <AvisoConferencia tom="info" icone={<Info />} titulo={refacaoTipo === 'garantia' ? 'Refação em garantia.' : 'Refação cobrável.'}>
                  {refacaoTipo === 'garantia'
                    ? 'Os insumos baixam quando a OS produzir; o custo entra como perda de qualidade.'
                    : `Os itens refeitos viram uma venda em rascunho ligada à venda #${venda.numero}; estoque e financeiro só mexem quando ela for finalizada.`}
                </AvisoConferencia>
              )}
              {aDevolver.some((x) => x.f.destino === PERDA) && (
                <AvisoConferencia tom="info" icone={<Info />} titulo="Item vai para Perdas.">
                  Entra no estoque e sai num ajuste de perda: o estoque vendável não muda e a perda fica registrada.
                </AvisoConferencia>
              )}
              {semMotivo > 0 && (
                <AvisoConferencia tom="info" icone={<Info />} titulo={semMotivo === 1 ? 'Um item sem motivo.' : `${semMotivo} itens sem motivo.`}>
                  Sem motivo, o item volta para o depósito escolhido ao lado.
                </AvisoConferencia>
              )}
            </Stack>
          </SecaoDevolucao>
        </Stack>

        <Stack gap={3} data-contract="painel">
          <SecaoDevolucao titulo="Resultado da ocorrência" sub="Prévia; o servidor confere ao salvar.">
            <Stack gap={3} className="text-sm">
              <Stack gap={0} className="rounded-md bg-[var(--bg-2)] p-3" data-contract="valor-que-sai">
                <span className={rotulo}>Valor que sai da venda</span>
                <strong className="font-mono text-lg">{fmtBRL(previa.total)}</strong>
                <span className="text-xs text-muted-foreground">
                  devolução + abatimento{aRefazer.length > 0 && refacaoTipo === 'cobravel' ? ' · refação cobrada à parte' : ''}
                </span>
              </Stack>
              <Stack gap={1} data-contract="gera">
                <span className={rotulo}>Gera</span>
                {aDevolver.length > 0 && (
                  <Inline justify="between">
                    <span>{nfe ? 'NF-e de devolução' : 'Devolução'}</span>
                    <span className="font-mono">{fmtBRL(previa.devolucao)}</span>
                  </Inline>
                )}
                {aAbater.length > 0 && (
                  <Inline justify="between">
                    <span>{abatimentoSoFinanceiro ? 'Abatimento (financeiro)' : 'Nota de Crédito'}</span>
                    <span className="font-mono">{fmtBRL(previa.abatido)}</span>
                  </Inline>
                )}
                {aRefazer.length > 0 && (
                  <Inline justify="between">
                    <span>OS de retrabalho</span>
                    <span className="font-mono">{fmtQtd(unidadesARefazer)} un</span>
                  </Inline>
                )}
                {escolhidos.length === 0 && <span className="text-muted-foreground">Nada ainda</span>}
              </Stack>
              <Grid asChild gap={1} className="grid-cols-[1fr_auto] gap-x-4">
                <dl data-contract="totais">
                  <dt>Itens devolvidos</dt>
                  <dd className="text-right font-mono">{fmtBRL(previa.antes)}</dd>
                  <dt>Desconto</dt>
                  <dd className="text-right font-mono">− {fmtBRL(previa.desconto)}</dd>
                  <dt>{venda.imposto ? `Imposto (${venda.imposto.nome})` : 'Imposto'}</dt>
                  <dd className="text-right font-mono">{fmtBRL(previa.imposto)}</dd>
                  <dt>Abatimento</dt>
                  <dd className="text-right font-mono">{fmtBRL(previa.abatido)}</dd>
                  <dt className="font-semibold">Valor que sai da venda</dt>
                  <dd className="text-right font-mono font-semibold">{fmtBRL(previa.total)}</dd>
                </dl>
              </Grid>

              <Grid gap={2} className="grid-cols-[1fr_96px]">
                <Stack gap={1}>
                  <Label className={rotulo}>Desconto</Label>
                  <Select value={descontoTipo} onValueChange={(v) => setDescontoTipo(v as 'fixed' | 'percentage')}>
                    <SelectTrigger className="h-[35px]" aria-label="Tipo de desconto">
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value="fixed">Valor fixo</SelectItem>
                      <SelectItem value="percentage">Percentual</SelectItem>
                    </SelectContent>
                  </Select>
                </Stack>
                <Stack gap={1}>
                  <Label htmlFor="desconto-valor" className={rotulo}>
                    {descontoTipo === 'percentage' ? '%' : 'Valor'}
                  </Label>
                  <Input id="desconto-valor" inputMode="decimal" className="h-[35px] text-right font-mono" value={descontoValor} onChange={(e) => setDescontoValor(e.target.value)} />
                </Stack>
              </Grid>

              <Stack gap={1}>
                <Label htmlFor="motivo-geral" className={rotulo}>
                  Observação
                </Label>
                <Input id="motivo-geral" className="h-[35px]" value={motivoGeral} maxLength={255} onChange={(e) => setMotivoGeral(e.target.value)} placeholder="Opcional" />
              </Stack>

              {salva && (
                <p className="text-xs text-muted-foreground" data-contract="rascunho-salvo">
                  {ESTADOS[salva.estado]?.rotulo ?? salva.estado} {salva.numero} salvo no servidor · total {fmtBRL(salva.total)}
                </p>
              )}
            </Stack>
          </SecaoDevolucao>

          <SecaoDevolucao data-contract="previa-financeira" icone={<Landmark />} tom="info" titulo="Financeiro" sub="Conta a receber da venda e o que fazer com o valor">
            <Stack gap={2} className="text-sm">
              {valido && previaErro && <span className="text-destructive">{previaErro}</span>}
              {valido && previaFin && (
                <>
                  {totalDivergente && (
                    <p className="text-destructive" data-contract="previa-divergente">
                      O servidor calculou {fmtBRL(previaFin.ocorrencia_total)} para esta ocorrência, diferente do total acima. Confira antes de concluir.
                    </p>
                  )}
                  {previaFin.acumulado_antes > 0 && (
                    <span>
                      A devolução da venda passa de {fmtBRL(previaFin.acumulado_antes)} para <strong>{fmtBRL(previaFin.total)}</strong>.
                    </span>
                  )}
                  {previaFin.ja_pago_ao_cliente > 0 && <span>Já pago ao cliente: {fmtBRL(previaFin.ja_pago_ao_cliente)}</span>}
                </>
              )}
              {!valido && <span className="text-muted-foreground">Escolha a resolução dos itens para ver o efeito no Financeiro.</span>}
              {valido && !temValor ? (
                <span className="text-muted-foreground" data-contract="sem-valor">
                  Só refação: nada sai da venda.{refacaoTipo === 'cobravel' ? ' A refação cobrável vira uma venda nova em rascunho.' : ''}
                </span>
              ) : (
                <EscolhaFinanceira
                  situacao={financeiro}
                  escolha={escolha}
                  onChange={setEscolha}
                  valor={previaFin?.ocorrencia_total ?? previa.total}
                  previa={previaFin?.financeiro ? { parcelas: previaFin.financeiro.parcelas, credito: previaFin.financeiro.credito } : null}
                  receberAgora={receberEfetivo}
                />
              )}
            </Stack>
          </SecaoDevolucao>

          <Stack gap={2} data-contract="acoes">
            {temDevolver ? (
              <Inline gap={2} className="items-start text-sm">
                <Checkbox id="receber-agora" checked={receberAgora} onCheckedChange={(v) => setReceberAgora(v === true)} />
                <Stack gap={0}>
                  <Label htmlFor="receber-agora">A mercadoria já está aqui</Label>
                  <span className="text-xs text-muted-foreground">
                    {receberAgora
                      ? 'Concluir já devolve ao estoque e grava a escolha no Financeiro.'
                      : 'Fica aguardando o recebimento: reserva o saldo, sem mexer no estoque nem no Financeiro. Abatimento e refação desta ocorrência também esperam o recebimento.'}
                  </span>
                </Stack>
              </Inline>
            ) : (
              escolhidos.length > 0 && (
                <span className="text-xs text-muted-foreground" data-contract="sem-mercadoria">
                  Nenhum item volta: concluir já registra o abatimento e a refação.
                </span>
              )
            )}
            {nfe && temDevolver && (
              <Inline gap={2} className="items-start text-sm" data-contract="emitir-nfe">
                <Checkbox
                  id="emitir-nfe"
                  checked={receberEfetivo && emitirNfe && nfe.disponivel}
                  disabled={!receberEfetivo || !nfe.disponivel}
                  onCheckedChange={(v) => setEmitirNfe(v === true)}
                />
                <Stack gap={0}>
                  <Label htmlFor="emitir-nfe">Emitir a NF-e de devolução ao concluir</Label>
                  <span className="text-xs text-muted-foreground">
                    {!nfe.disponivel
                      ? nfe.motivo
                      : receberEfetivo
                        ? `Referencia a ${nfe.modelo === '65' ? 'NFC-e' : 'NF-e'} ${nfe.numero} da venda. A prévia fica na gaveta.`
                        : 'A nota sai quando a mercadoria for recebida.'}
                  </span>
                  {nfe.disponivel &&
                    nfe.avisos.map((a) => (
                      <span key={a} className="text-xs text-warning-fg" data-contract="emitir-nfe-aviso">
                        {a}
                      </span>
                    ))}
                </Stack>
              </Inline>
            )}
            <Button onClick={concluir} disabled={!podeConcluir || enviando} data-contract="concluir">
              {receberEfetivo ? 'Concluir ocorrência' : 'Confirmar e aguardar recebimento'}
            </Button>
            <Button variant="outline" onClick={salvarRascunho} disabled={!valido || enviando} data-contract="salvar-rascunho">
              Salvar rascunho
            </Button>
            {!valido && escolhidos.length > 0 && (
              <span className="text-xs text-destructive">{refacaoCompleta ? 'Corrija os pontos marcados nos itens.' : 'Escolha o tipo e o motivo da refação.'}</span>
            )}
            {valido && temValor && !escolhaCompleta(escolha) && (
              <span className="text-xs text-destructive" data-contract="escolha-incompleta">
                {escolha.opcao === 'estorno' ? 'Informe a autorização do estorno.' : escolha.opcao === 'parcela' ? 'Informe o vencimento e a forma da parcela.' : 'Escolha o que fazer com o valor.'}
              </span>
            )}
          </Stack>
        </Stack>
      </Grid>
    </AppShellV2>
  );
}
