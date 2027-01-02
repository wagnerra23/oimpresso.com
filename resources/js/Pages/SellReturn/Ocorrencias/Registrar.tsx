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
//     todos", os três documentos na Conferência e o "Resultado da ocorrência" ao lado;
//   - revisão do Wagner (2026-12-09): o item pode ser DIVIDIDO em partes ("Dividir"), cada parte com
//     quantidade, resolução, motivo e CAUSA (o setor responsável: Produção, Arte, Comercial,
//     Transporte, Cliente). Devolver + refazer somam até o saldo; o abatimento vale sobre o que fica
//     com o cliente, e duas partes "abater" no mesmo item vão em sequência (abatimentosEmSequencia).
//
// REGRA MESTRE: esta tela não decide valor nem estoque. O total ao lado é PRÉVIA (a mesma conta
// do ProductUtil::calculateInvoiceTotal, mais o abatimento); o que vale é o total que o servidor
// devolve ao salvar, e o saldo é conferido de novo no servidor, com as linhas da venda travadas.
// Layout do protótipo Devolução V3.2 (seções numeradas + painel lateral, "Itens e resolução").
// Refs: Registrar.charter.md · Registrar.casos.md (UC-DVREG-*) · ADR 0465 · ADR 0093

import { useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, Link, router } from '@inertiajs/react';
import { toast } from 'sonner';
import { CircleCheck, FileText, Info, Landmark, Package, Split, TriangleAlert, X } from 'lucide-react';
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
import { aoCentavo, centavos } from './_components/centavos';
import { ESTADOS, enviar, fmtBRL } from './_components/ocorrencia';
import { EscolhaFinanceira, type Escolha, type ParcelaNaPrevia, type SituacaoFinanceira } from './_components/EscolhaFinanceira';
import { escolhaCompleta, escolhaInicial } from './_components/regrasDaEscolha';
import { DocumentosDaOcorrencia } from './_components/DocumentosDaOcorrencia';
import {
  PERCENTUAL_PADRAO,
  RESOLUCOES,
  type Resolucao,
  abatimentosEmSequencia,
  dicaDaResolucao,
  paraOndeVai,
  precoQueSobrou,
  quantidadePadrao,
  sequenciaDosDocumentos,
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
    local_que_recebe?: number | null; // UC-VLOJ-405: a venda é de outra loja; a peça entra nesta
  imposto: { nome: string; percentual: number } | null;
  desconto_sugerido: { tipo: 'fixed' | 'percentage'; valor: number };
  /** O desconto geral da venda (2026-12-23): a devolução devolve o valor pago; ilegível = número gravado fora de 0–100%. */
  desconto_da_venda?: { tem_desconto: boolean; legivel: boolean; tipo: 'fixed' | 'percentage'; valor: number; percentual: number | null };
  linhas: Linha[];
  cliente_aceita_vale: boolean; // US-VEST-021 — falso no "Cliente padrão"
  devolucao: { id: number; numero: string; total: number; pago: number; a_pagar: number; situacao: string } | null;
}

/** POST /vendas/devolucoes/venda/{venda}/previa — a conta do servidor (UC-DVREG-09). */
interface PreviaFinanceira {
  ocorrencia_total: number;
  ocorrencia_abatimento: number;
  acumulado_antes: number;
  /** O centavo que fecha a devolução com o que foi pago, quando leva tudo o que restava (UC-DVREG-34). */
  acerto_centavos?: number;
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
  desconto_motivo: string | null;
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
    causa: string | null;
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
  /** `setor`: a venda veio de OS da Oficina ou do Reparo, e a refação abre a OS de garantia lá. */
  refacao: { disponivel: boolean; motivos: string[]; setor?: string | null };
  causas: { valor: string; rotulo: string }[];
  /** Troca no balcão (onda 4): prazo da troca por desistência e o cliente da venda nova da troca. */
  troca?: TrocaDaVenda;
  /** Onda 5: aprovação por valor (alçada); limite null = a empresa não pede aprovação. */
  aprovacao?: AprovacaoDaTela;
  /** Onda 5: inspeção no recebimento (condições e se é obrigatória). */
  inspecao?: InspecaoDaTela;
}

interface AprovacaoDaTela {
  limite: number | null;
  pode_aprovar: boolean;
  pedida_em: string | null;
  aprovada_em: string | null;
  aprovada_total: number | null;
}

interface InspecaoDaTela {
  obrigatoria: boolean;
  condicoes: { valor: string; rotulo: string }[];
}

interface Laudo {
  condicao: string;
  obs: string;
}

interface TrocaDaVenda {
  dias: number | null;
  dias_da_venda: number;
  vencido: boolean;
  pode_fora_do_prazo: boolean;
  motivos_com_prazo: string[];
  contact_id: number | null;
  /** Tela da venda nova: balcão com caixa aberto, senão a venda comum. Null = o usuário não pode vender. */
  venda_url?: string | null;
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

/** Uma parte de um item da venda (o item pode ser dividido em várias). */
interface ParteForm {
  linha: number; // índice em venda.linhas
  chave: number; // identidade estável da parte na tela
  resolucao: Resolucao;
  quantidade: string; // devolver e refazer
  percentual: string; // abater
  motivo: string;
  causa: string; // setor responsável
  destino: string; // 'perda' | 'loc:<id>'
}

const SEM_MOTIVO = '__sem__';
const SEM_CAUSA = '__sem_causa__';
const FALTA_A_CAUSA = 'Escolha a causa.';
const PERDA = 'perda';

let ultimaChave = 0;
const novaChave = (): number => ++ultimaChave;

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

// No celular cada item vira um quadro: a tabela de seis colunas ficava cortada e pedia rolar para o lado (UC-DVREG-33).
// O rótulo que era do cabeçalho passa para a frente de cada campo. No computador segue a tabela.
// Num computador de 1366 a tabela divide a tela com o menu e o resumo: menos respiro entre as colunas.
const RESPIRO = 'px-2.5 py-2 sm:max-2xl:px-1.5';
const CELULA = `${RESPIRO} max-sm:p-0`;
const ROTULO_NO_CELULAR =
  'max-sm:before:text-[10.5px] max-sm:before:font-semibold max-sm:before:uppercase max-sm:before:tracking-[.04em] max-sm:before:text-[var(--text-dim)]';
const CAMPO_NO_CELULAR = `${ROTULO_NO_CELULAR} max-sm:before:mb-1 max-sm:before:block max-sm:before:text-left`;
const rotulo = 'text-[10.5px] font-semibold uppercase tracking-[.04em] text-[var(--text-dim)]';

export default function OcorrenciaRegistrar({ venda, motivos, locais, rascunho, nfe, financeiro, abatimento, refacao, causas, troca, aprovacao, inspecao }: Props) {
  // UC-VLOJ-405: venda de outra loja da rede; a peça entra na loja de quem está recebendo.
  const recebeAqui = venda.local_que_recebe ?? null;
  const localDaVenda = `loc:${recebeAqui ?? venda.location_id}`;
  const destinoDoMotivo = (codigo: string): string => {
    const m = motivos.find((x) => x.codigo === codigo);
    if (!m) return localDaVenda;
    if (m.destino_tipo === 'perda') return PERDA;
    return m.destino_location_id && recebeAqui === null ? `loc:${m.destino_location_id}` : localDaVenda;
  };

  const parteVazia = (linha: number): ParteForm => ({
    linha,
    chave: novaChave(),
    resolucao: 'nao_entra',
    quantidade: '',
    percentual: '',
    motivo: SEM_MOTIVO,
    causa: SEM_CAUSA,
    destino: localDaVenda,
  });

  // As partes ficam agrupadas por item, na ordem da venda (o rascunho volta com as suas partes).
  const [partes, setPartes] = useState<ParteForm[]>(() =>
    venda.linhas.flatMap((l, linha) => {
      const doRascunho = rascunho?.itens.filter((i) => i.sell_line_id === l.sell_line_id) ?? [];
      if (!doRascunho.length) return [parteVazia(linha)];
      return doRascunho.map((r) => {
        const resolucao: Resolucao = r.resolucao ?? 'devolver';
        return {
          linha,
          chave: novaChave(),
          resolucao,
          // No abatimento o servidor guarda o que fica com o cliente como quantidade; a tela usa só o percentual.
          quantidade: resolucao === 'abater' ? '' : txt(r.quantidade),
          percentual: r.percentual === null || r.percentual === undefined ? '' : txt(r.percentual),
          motivo: r.motivo ?? SEM_MOTIVO,
          causa: r.causa ?? SEM_CAUSA,
          destino: r.destino_tipo === PERDA ? PERDA : `loc:${r.destino_location_id ?? venda.location_id}`,
        };
      });
    }),
  );
  const [descontoTipo, setDescontoTipo] = useState<'fixed' | 'percentage'>(rascunho?.desconto_tipo ?? venda.desconto_sugerido.tipo);
  const [descontoValor, setDescontoValor] = useState<string>(txt(rascunho ? rascunho.desconto_valor : venda.desconto_sugerido.valor));
  const [motivoGeral, setMotivoGeral] = useState(rascunho?.motivo_geral ?? '');
  const [descontoMotivo, setDescontoMotivo] = useState(rascunho?.desconto_motivo ?? '');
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

  /** Quantidade que as OUTRAS partes do item já ocupam (devolver + refazer). */
  const ocupadoNaLinha = (xs: ParteForm[], linha: number, exceto: number | null): number =>
    xs
      .filter((x) => x.linha === linha && x.chave !== exceto && (x.resolucao === 'devolver' || x.resolucao === 'refazer'))
      .reduce((s, x) => s + (numBR(x.quantidade) || 0), 0);
  const devolverNaLinha = (xs: ParteForm[], linha: number): number =>
    xs.filter((x) => x.linha === linha && x.resolucao === 'devolver').reduce((s, x) => s + (numBR(x.quantidade) || 0), 0);

  // Padrões do protótipo (`setRs`): devolver = o que ainda cabe, refazer = 1, abater = 10%.
  const comResolucao = (x: ParteForm, r: Resolucao, livre: number): ParteForm => ({
    ...x,
    resolucao: r,
    quantidade: r === 'devolver' || r === 'refazer' ? quantidadePadrao(r, livre, x.resolucao === r ? x.quantidade : '', txt) : x.quantidade,
    percentual: r === 'abater' ? x.percentual || PERCENTUAL_PADRAO : x.percentual,
  });

  const mudar = (chave: number, campo: keyof ParteForm, valor: string) =>
    setPartes((xs) =>
      xs.map((x) => {
        if (x.chave !== chave) return x;
        // O motivo sugere o depósito ("motivo → depósito" da empresa); a pessoa pode trocar depois.
        // Desistência já diz a causa: foi o cliente. Causa escolhida antes fica.
        if (campo === 'motivo') {
          const causa = valor === 'desistencia' && x.causa === SEM_CAUSA ? 'cliente' : x.causa;
          return { ...x, motivo: valor, causa, destino: valor === SEM_MOTIVO ? x.destino : destinoDoMotivo(valor) };
        }
        if (campo === 'resolucao') {
          const l = venda.linhas[x.linha]!;
          return comResolucao(x, valor as Resolucao, Math.max(0, l.saldo - ocupadoNaLinha(xs, x.linha, x.chave)));
        }
        return { ...x, [campo]: valor };
      }),
    );

  /** "Dividir": mais uma parte do item, logo abaixo das que ele já tem. */
  const dividir = (linha: number) =>
    setPartes((xs) => {
      const depois = xs.reduce((ultimo, x, i) => (x.linha === linha ? i : ultimo), -1);
      return [...xs.slice(0, depois + 1), parteVazia(linha), ...xs.slice(depois + 1)];
    });
  const remover = (chave: number) => setPartes((xs) => xs.filter((x) => x.chave !== chave));

  /** "Marcar todos" (protótipo `data-rsall`): uma parte por item, só onde a resolução está liberada. */
  const marcarTodos = (r: Resolucao) =>
    setPartes((xs) =>
      venda.linhas.map((l, linha) => {
        const primeira = xs.find((x) => x.linha === linha) ?? parteVazia(linha);
        if (r === 'nao_entra') return { ...primeira, resolucao: 'nao_entra' };
        return bloqueioDa(l, r) === null ? comResolucao(primeira, r, l.saldo) : primeira;
      }),
    );

  // R1 na tela: devolver + refazer do item até o saldo; fração só quando a unidade aceita;
  // percentual de 0 a 100; causa obrigatória. O servidor confere de novo.
  const erros = partes.map((f, idx) => {
    const l = venda.linhas[f.linha]!;
    if (f.resolucao === 'nao_entra') return null;
    const bloqueio = bloqueioDa(l, f.resolucao);
    if (bloqueio) return bloqueio;
    if (f.resolucao === 'abater') {
      const p = numBR(f.percentual);
      if (Number.isNaN(p) || p <= 0 || p > 100) return 'De 0 a 100%, maior que zero.';
      if (l.saldo - devolverNaLinha(partes, f.linha) <= 0.00001) return 'Tudo volta nesta ocorrência: não sobra nada para abater.';
      return f.causa === SEM_CAUSA ? FALTA_A_CAUSA : null;
    }
    const q = numBR(f.quantidade);
    if (Number.isNaN(q) || q <= 0) return 'Informe a quantidade.';
    const ateAqui = ocupadoNaLinha(partes.slice(0, idx + 1), f.linha, null);
    const varias = partes.filter((x) => x.linha === f.linha).length > 1;
    if (ateAqui > l.saldo + 0.00001) return varias ? `As partes passam do saldo (${fmtQtd(l.saldo)}).` : `Até ${fmtQtd(l.saldo)}.`;
    if (!l.permite_decimal && !Number.isInteger(q)) return 'Esta unidade não aceita fração.';
    return f.causa === SEM_CAUSA ? FALTA_A_CAUSA : null;
  });

  // Abatimento de cada parte "abater", em sequência dentro do item (A1).
  const abatimentos = useMemo(() => {
    const m = new Map<number, { fica: number; base: number; valor: number }>();
    venda.linhas.forEach((l, linha) => {
      const ab = partes.filter((x) => x.linha === linha && x.resolucao === 'abater');
      if (!ab.length) return;
      abatimentosEmSequencia(l.saldo, l.preco_unitario, l.abatido_unitario, devolverNaLinha(partes, linha), ab.map((x) => numBR(x.percentual))).forEach((r, k) =>
        m.set(ab[k]!.chave, r),
      );
    });
    return m;
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [partes]);

  const escolhidos = partes
    .map((f) => ({ l: venda.linhas[f.linha]!, f, q: numBR(f.quantidade), p: numBR(f.percentual), abat: abatimentos.get(f.chave) ?? null }))
    .filter((x) => x.f.resolucao !== 'nao_entra');
  const aDevolver = escolhidos.filter((x) => x.f.resolucao === 'devolver');
  const aRefazer = escolhidos.filter((x) => x.f.resolucao === 'refazer');
  const aAbater = escolhidos.filter((x) => x.f.resolucao === 'abater');
  const temDevolver = aDevolver.length > 0;
  const semMotivo = aDevolver.filter((x) => x.f.motivo === SEM_MOTIVO).length;
  const refacaoCompleta = aRefazer.length === 0 || (refacaoTipo !== '' && refacaoMotivo.trim() !== '');
  const valido = escolhidos.length > 0 && erros.every((e) => e === null) && !Number.isNaN(numBR(descontoValor)) && refacaoCompleta;

  const [previaFin, setPreviaFin] = useState<PreviaFinanceira | null>(null);
  const acerto = previaFin?.acerto_centavos ?? 0;
  // Prévia: a conta do ProductUtil::calculateInvoiceTotal (subtotal − desconto + imposto sobre o
  // líquido) só sobre o que DEVOLVE, pelo preço que sobrou (A2); o abatimento soma por fora (A1).
  const previa = useMemo(() => {
    const antes = aDevolver.reduce((s, x) => s + (x.q || 0) * precoQueSobrou(x.l.preco_unitario, x.l.abatido_unitario), 0);
    const dv = numBR(descontoValor) || 0;
    const desconto = descontoTipo === 'percentage' ? (dv / 100) * antes : dv;
    const imposto = venda.imposto ? (venda.imposto.percentual / 100) * (antes - desconto) : 0;
    // UC-DVREG-34: cada parte ao centavo, como o servidor grava, e o acerto dele no que faltava devolver.
    const partesAoCentavo = aoCentavo(antes, desconto, imposto, acerto);
    const abatido = aAbater.reduce((s, x) => s + (x.abat?.valor ?? 0), 0);
    const referenciaRefacao = aRefazer.reduce((s, x) => s + (x.q || 0) * precoQueSobrou(x.l.preco_unitario, x.l.abatido_unitario), 0);
    return { ...partesAoCentavo, abatido, referenciaRefacao, total: centavos(partesAoCentavo.devolucao + abatido) };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [partes, abatimentos, descontoTipo, descontoValor, acerto]);
  // 2026-12-23 (DV-0005): pelo valor pago, o desconto da venda vale para o que volta. Desconto menor
  // devolve mais que o pago (ex.: pelo preço da peça) e pede o motivo; o servidor confere de novo.
  const descontoDaVenda = venda.desconto_da_venda ?? { tem_desconto: false, legivel: true, tipo: 'fixed' as const, valor: 0, percentual: 0 };
  const pctDaVenda = descontoDaVenda.legivel ? (descontoDaVenda.percentual ?? 0) : 0;
  const descontoPeloPago = centavos((previa.antes * pctDaVenda) / 100);
  // Em %, compara os percentuais (o mesmo da venda nunca pede motivo); em valor, os reais com 1 centavo
  // de folga. É a mesma regra do servidor (DescontoDaVendaNaDevolucao::conferir).
  const devolveAMais =
    pctDaVenda > 0 &&
    (descontoTipo === 'percentage'
      ? (numBR(descontoValor) || 0) + 0.00005 < pctDaVenda
      : centavos(previa.desconto + 0.01) < descontoPeloPago);
  const faltaMotivoDesconto = devolveAMais && descontoMotivo.trim() === '';
  // Só refação: nada sai da venda, não há escolha financeira a fazer.
  const temValor = previa.total > 0.0049;
  // Sem item "Devolver" não há mercadoria a esperar: conclui na hora.
  const receberEfetivo = !temDevolver || receberAgora;

  const pedido = () => ({
    rascunho_id: salva?.estado === 'rascunho' ? salva.id : null,
    itens: escolhidos.map(({ l, f, q, p }) => {
      const motivo = f.motivo === SEM_MOTIVO ? null : f.motivo;
      const causa = f.causa === SEM_CAUSA ? null : f.causa;
      if (f.resolucao === 'abater') return { sell_line_id: l.sell_line_id, resolucao: 'abater', percentual: p, motivo, causa };
      if (f.resolucao === 'refazer') return { sell_line_id: l.sell_line_id, resolucao: 'refazer', quantidade: q, motivo, causa };
      return {
        sell_line_id: l.sell_line_id,
        resolucao: 'devolver',
        quantidade: q,
        motivo,
        causa,
        destino_tipo: f.destino === PERDA ? 'perda' : 'estoque',
        destino_location_id: f.destino === PERDA ? null : Number(f.destino.replace('loc:', '')),
      };
    }),
    desconto_tipo: descontoTipo,
    desconto_valor: numBR(descontoValor) || 0,
    motivo_geral: motivoGeral.trim() || null,
    desconto_motivo: devolveAMais ? descontoMotivo.trim() || null : null,
    refacao_tipo: aRefazer.length ? refacaoTipo || null : null,
    refacao_motivo: aRefazer.length ? refacaoMotivo.trim() || null : null,
  });

  // UC-DVREG-09 · prévia financeira pelo servidor: total da ocorrência e o que a devolução da venda
  // faz no título dela (abate) ou vira crédito do cliente. Só leitura; a última resposta vale.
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
  // Prazo da troca: só a desistência respeita; fora do prazo, só o administrador conclui.
  const foraDoPrazo = !!troca?.vencido && escolhidos.some((x) => troca.motivos_com_prazo.includes(x.f.motivo));
  const barradoPeloPrazo = foraDoPrazo && !troca?.pode_fora_do_prazo;
  // Onda 5 · alçada: acima do limite, só conclui quem aprova ou o rascunho aprovado até este total.
  const [pedidaEm, setPedidaEm] = useState<string | null>(aprovacao?.pedida_em ?? null);
  const acimaDoLimite = aprovacao?.limite != null && previa.total > aprovacao.limite + 0.005;
  const aprovadaParaOTotal = aprovacao?.aprovada_total != null && previa.total <= aprovacao.aprovada_total + 0.005;
  const barradoPelaAlcada = acimaDoLimite && !aprovacao?.pode_aprovar && !aprovadaParaOTotal;
  // Onda 5 · inspeção: um laudo por item da venda que volta (vale para as partes "Devolver" dele).
  const [laudos, setLaudos] = useState<Record<number, Laudo>>({});
  const linhasQueVoltam = aDevolver.map((x) => x.l).filter((l, i, todas) => todas.findIndex((o) => o.sell_line_id === l.sell_line_id) === i);
  const inspecionando = !!inspecao && temDevolver && receberEfetivo;
  const faltaLaudo = inspecionando && inspecao.obrigatoria && linhasQueVoltam.some((l) => !laudos[l.sell_line_id]?.condicao);
  const laudosDoPedido = (): Record<number, { condicao: string; obs: string | null }> | undefined => {
    if (!inspecionando) return undefined;
    const saida: Record<number, { condicao: string; obs: string | null }> = {};
    for (const l of linhasQueVoltam) {
      const laudo = laudos[l.sell_line_id];
      if (laudo?.condicao) saida[l.sell_line_id] = { condicao: laudo.condicao, obs: laudo.obs.trim() || null };
    }
    return saida;
  };
  const podeConcluir = valido && (!temValor || escolhaCompleta(escolha)) && !barradoPeloPrazo && !barradoPelaAlcada && !faltaLaudo && !faltaMotivoDesconto;
  // Troca no balcão: concluída com vale-troca, a venda nova abre com o cliente (o vale é saldo dele).
  const podeAbrirTroca = temValor && escolha.opcao === 'vale' && !!troca?.contact_id && troca.venda_url !== null && venda.cliente_aceita_vale;
  const [abrirTroca, setAbrirTroca] = useState(true);

  const totalSaldo = venda.linhas.reduce((s, l) => s + l.saldo, 0);

  const salvarRascunho = async (pedirAprovacao = false) => {
    if (!valido) return;
    setEnviando(true);
    const r = await enviar<{ ocorrencia: OcorrenciaSalva }>(`/vendas/devolucoes/venda/${venda.id}/rascunho`, 'POST', {
      ...pedido(),
      pedir_aprovacao: pedirAprovacao,
    });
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
    if (pedirAprovacao) {
      setPedidaEm(new Date().toISOString());
      toast.success(`Rascunho ${r.dados.ocorrencia.numero} salvo; a aprovação foi pedida. Quem aprova aprova pela lista de devoluções.`);
      return;
    }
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
            metodo: escolha.opcao === 'devolver' ? escolha.metodo : null,
            parcela_titulo_id: escolha.opcao === 'abater' ? escolha.parcela : null,
          }
        : null,
      emitir_nfe: temDevolver && receberEfetivo && emitirNfe && (nfe?.disponivel ?? false),
      inspecao: laudosDoPedido(),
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
    if (podeAbrirTroca && abrirTroca && troca?.contact_id && oc.estado !== 'aguardando_recebimento') {
      toast.info('Agora a venda da troca: o vale já é saldo do cliente.');
      router.visit(`${troca.venda_url ?? '/pos/create'}?contact_id=${troca.contact_id}&origem=devolucao_troca:${oc.id}`);
      return;
    }
    if (fila.length) {
      toast.info(`Agora a venda seguinte — faltam ${fila.length}.`);
      router.visit(urlDoRegistro(fila));
    } else {
      router.visit(`/vendas/devolucoes?ver=${oc.id}`);
    }
  };

  const opcoesDestino = [
    ...locais.map((l) => ({ valor: `loc:${l.id}`, rotulo: l.id === venda.location_id ? `${l.nome} (loja da venda)` : l.nome })),
    { valor: PERDA, rotulo: 'Perdas' },
  ];
  if (recebeAqui === null && !locais.some((l) => l.id === venda.location_id)) {
    opcoesDestino.unshift({ valor: localDaVenda, rotulo: `${venda.local ?? 'Loja da venda'} (loja da venda)` });
  }
  const nomeDestino = (valor: string) => opcoesDestino.find((o) => o.valor === valor)?.rotulo ?? '—';
  // UC-VLOJ-808: o laudo "Avariado" leva para Perdas qualquer que seja o depósito; a conferência diz o que vai acontecer.
  const vaiPara = (x: Pick<(typeof aDevolver)[number], 'l' | 'f'>) => (inspecionando && laudos[x.l.sell_line_id]?.condicao === 'avariado' ? PERDA : x.f.destino);
  const unidadesARefazer = aRefazer.reduce((s, x) => s + (x.q || 0), 0);

  return (
    <>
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

      <Grid gap={4} className="mt-4 px-6 pb-8 lg:grid-cols-[minmax(0,1fr)_336px]">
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
                <strong className="break-words">{(recebeAqui !== null && locais.find((l) => l.id === recebeAqui)?.nome) || (venda.local ?? '—')}</strong>
                {recebeAqui !== null && venda.local && <span className="text-xs text-muted-foreground">A venda foi feita em {venda.local}</span>}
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
            sub="Escolha o que acontece com cada item: volta, é refeito ou fica com o cliente com abatimento. Use “Dividir” quando parte do item tem outra resolução, motivo ou causa."
            semPadding
            direita={
              <Inline gap={1} className="flex-wrap items-center" data-contract="marcar-todos">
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
              <table className="w-full text-[12.5px] max-sm:block" aria-label="Itens da venda, saldo e a resolução de cada um">
                <thead className="max-sm:hidden">
                  <tr className="border-b border-[var(--border)] bg-[var(--bg-2)] text-left text-[10.5px] uppercase tracking-[.04em] text-[var(--text-dim)] [&>th]:font-semibold">
                    <th className={RESPIRO}>Item</th>
                    <th className={`${RESPIRO} text-right`}>Saldo</th>
                    <th className={RESPIRO}>Resolução</th>
                    <th className={`${RESPIRO} text-right`}>Qtd. ou %</th>
                    <th className={RESPIRO}>Motivo · causa → destino</th>
                    <th className={`${RESPIRO} text-right`}>Valor</th>
                  </tr>
                </thead>
                <tbody className="max-sm:block">
                  {partes.map((f, idx) => {
                    const l = venda.linhas[f.linha]!;
                    const q = numBR(f.quantidade);
                    const p = numBR(f.percentual);
                    const historico = jaVoltou(l);
                    const preco = precoQueSobrou(l.preco_unitario, l.abatido_unitario);
                    const rs = f.resolucao;
                    const primeira = idx === 0 || partes[idx - 1]!.linha !== f.linha;
                    const doItem = partes.filter((x) => x.linha === f.linha);
                    const numeroDaParte = doItem.findIndex((x) => x.chave === f.chave) + 1;
                    const sufixo = doItem.length > 1 ? ` (parte ${numeroDaParte})` : '';
                    const abat = abatimentos.get(f.chave);
                    return (
                      <tr
                        key={f.chave}
                        className={`${primeira ? 'border-t border-[var(--border-2)]' : 'border-t border-dashed border-[var(--border-2)]'} align-top max-sm:grid max-sm:grid-cols-[1fr_7rem] max-sm:gap-x-3 max-sm:gap-y-3 max-sm:px-4 max-sm:py-3 ${rs === 'nao_entra' ? 'text-[var(--text-dim)]' : ''}`}
                        data-contract="linha"
                        data-resolucao={rs}
                        data-parte={numeroDaParte}
                      >
                        <td className={`${CELULA} max-sm:col-span-2`}>
                          {primeira ? (
                            <>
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
                              {l.saldo > 0 && rs !== 'nao_entra' && (
                                <Button
                                  type="button"
                                  variant="ghost"
                                  size="sm"
                                  className="mt-1 h-7 px-2 text-xs"
                                  onClick={() => dividir(f.linha)}
                                  aria-label={`Dividir ${l.produto} em mais uma parte`}
                                  data-contract="dividir"
                                >
                                  <Split className="size-3.5" aria-hidden /> Dividir
                                </Button>
                              )}
                            </>
                          ) : (
                            <Inline gap={1} className="items-center pl-3 text-xs text-muted-foreground" data-contract="parte">
                              <span>
                                ↳ parte {numeroDaParte} de {l.produto}
                              </span>
                              <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                className="h-6 w-6 p-0"
                                onClick={() => remover(f.chave)}
                                aria-label={`Remover a parte ${numeroDaParte} de ${l.produto}`}
                                data-contract="remover-parte"
                              >
                                <X className="size-3.5" aria-hidden />
                              </Button>
                            </Inline>
                          )}
                        </td>
                        <td className={`${CELULA} text-right ${primeira ? `max-sm:col-span-2 max-sm:flex max-sm:items-baseline max-sm:gap-2 max-sm:text-left max-sm:before:content-['Saldo'] ${ROTULO_NO_CELULAR}` : 'max-sm:hidden'}`}>
                          {primeira && (
                            <>
                              <strong className="font-mono">{fmtQtd(l.saldo)}</strong>
                              <span className="block text-xs text-muted-foreground">
                                de {fmtQtd(l.vendida)} · {fmtQtd(l.devolvida)} já dev.
                              </span>
                            </>
                          )}
                        </td>
                        <td className={`${CELULA} max-sm:before:content-['Resolução'] ${CAMPO_NO_CELULAR}`}>
                          <Stack gap={1}>
                            <Select value={rs} onValueChange={(v) => mudar(f.chave, 'resolucao', v)} disabled={l.saldo <= 0}>
                              <SelectTrigger className="h-[35px] w-36 whitespace-nowrap max-sm:w-full sm:max-2xl:w-28" aria-label={`Resolução de ${l.produto}${sufixo}`} data-contract="resolucao">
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
                            {rs !== 'nao_entra' && <span className="text-xs text-muted-foreground">{dicaDaResolucao(rs, abatimentoSoFinanceiro, vaiPara({ l, f }) === PERDA)}</span>}
                          </Stack>
                        </td>
                        <td className={`${CELULA} text-right ${rs === 'nao_entra' ? 'max-sm:hidden' : rs === 'abater' ? "max-sm:before:content-['Abatimento']" : "max-sm:before:content-['Quantidade']"} ${CAMPO_NO_CELULAR}`}>
                          {rs === 'nao_entra' ? (
                            <span className="text-[var(--text-dim)]">—</span>
                          ) : rs === 'abater' ? (
                            <Inline gap={1} className="items-center justify-end">
                              <Label htmlFor={`pct-${f.chave}`} className="sr-only">
                                Percentual de abatimento de {l.produto}
                                {sufixo}
                              </Label>
                              <Input
                                id={`pct-${f.chave}`}
                                inputMode="decimal"
                                className="h-[35px] w-20 text-right font-mono"
                                value={f.percentual}
                                aria-invalid={erros[idx] && erros[idx] !== FALTA_A_CAUSA ? true : undefined}
                                onChange={(e) => mudar(f.chave, 'percentual', e.target.value)}
                              />
                              <span className="text-[var(--text-dim)]">%</span>
                            </Inline>
                          ) : (
                            <>
                              <Label htmlFor={`qtd-${f.chave}`} className="sr-only">
                                {rs === 'refazer' ? `Quantidade de ${l.produto} a refazer${sufixo}` : `Quantidade de ${l.produto} que volta agora${sufixo}`}
                              </Label>
                              <Input
                                id={`qtd-${f.chave}`}
                                inputMode="decimal"
                                className="ml-auto h-[35px] w-24 min-w-[72px] text-right font-mono max-sm:w-full sm:max-2xl:w-[72px]"
                                value={f.quantidade}
                                placeholder="0"
                                aria-invalid={erros[idx] && erros[idx] !== FALTA_A_CAUSA ? true : undefined}
                                onChange={(e) => mudar(f.chave, 'quantidade', e.target.value)}
                              />
                            </>
                          )}
                          {erros[idx] && erros[idx] !== FALTA_A_CAUSA && <span className="block text-xs text-destructive">{erros[idx]}</span>}
                        </td>
                        <td className={`${CELULA} ${rs === 'nao_entra' ? 'max-sm:hidden' : "max-sm:col-span-2 max-sm:before:content-['Motivo,_causa_e_destino']"} ${CAMPO_NO_CELULAR}`}>
                          {rs !== 'nao_entra' && (
                            <Stack gap={1}>
                              <Select value={f.motivo} onValueChange={(v) => mudar(f.chave, 'motivo', v)} disabled={l.saldo <= 0}>
                                <SelectTrigger className="h-[35px] w-56 whitespace-nowrap max-sm:w-full sm:max-2xl:w-48 [&>span]:truncate" aria-label={`Motivo de ${l.produto}${sufixo}`}>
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
                              <Select value={f.causa} onValueChange={(v) => mudar(f.chave, 'causa', v)} disabled={l.saldo <= 0}>
                                <SelectTrigger className="h-[35px] w-56 whitespace-nowrap max-sm:w-full sm:max-2xl:w-48 [&>span]:truncate" aria-label={`Causa de ${l.produto}${sufixo}`} aria-invalid={erros[idx] === FALTA_A_CAUSA ? true : undefined} data-contract="causa">
                                  <SelectValue placeholder="Causa (setor)" />
                                </SelectTrigger>
                                <SelectContent>
                                  <SelectItem value={SEM_CAUSA} disabled>
                                    Causa
                                  </SelectItem>
                                  {causas.map((c) => (
                                    <SelectItem key={c.valor} value={c.valor}>
                                      Causa: {c.rotulo}
                                    </SelectItem>
                                  ))}
                                </SelectContent>
                              </Select>
                              {/* O aviso fica no campo que falta, e não espremido embaixo da quantidade. */}
                              {erros[idx] === FALTA_A_CAUSA && <span className="block text-xs text-destructive">{erros[idx]}</span>}
                              {rs === 'devolver' ? (
                                <Select value={f.destino} onValueChange={(v) => mudar(f.chave, 'destino', v)} disabled={l.saldo <= 0}>
                                  <SelectTrigger className="h-[35px] w-56 whitespace-nowrap max-sm:w-full sm:max-2xl:w-48 [&>span]:truncate" aria-label={`Depósito de ${l.produto}${sufixo}`}>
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
                        <td
                          className={`${CELULA} text-right font-mono whitespace-nowrap ${rs === 'nao_entra' ? 'max-sm:hidden' : "max-sm:col-span-2 max-sm:flex max-sm:flex-wrap max-sm:items-baseline max-sm:justify-end max-sm:gap-x-2 max-sm:before:mr-auto max-sm:before:font-sans max-sm:before:content-['Valor']"} ${ROTULO_NO_CELULAR}`}
                          data-contract="valor-item"
                        >
                          {rs === 'devolver' && q > 0 ? (
                            fmtBRL(q * preco)
                          ) : rs === 'refazer' && q > 0 ? (
                            <>
                              {fmtBRL(q * preco)}
                              <span className="block text-xs text-muted-foreground">referência</span>
                            </>
                          ) : rs === 'abater' && p > 0 && abat ? (
                            <>
                              <b>{fmtBRL(abat.valor)}</b>
                              <span className="block text-xs text-muted-foreground">de {fmtBRL(abat.base)}</span>
                            </>
                          ) : (
                            '—'
                          )}
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
                <tfoot className="max-sm:block">
                  <tr className="text-xs text-muted-foreground max-sm:inline-flex max-sm:w-full max-sm:items-center max-sm:justify-between max-sm:border-t max-sm:border-[var(--border-2)] max-sm:px-1.5">
                    <td colSpan={5} className={RESPIRO} data-contract="contagem">
                      {aDevolver.length} a devolver · {aRefazer.length} a refazer · {aAbater.length} com abatimento
                      {escolhidos.length > new Set(escolhidos.map((x) => x.f.linha)).size ? ' · item dividido em partes' : ''}
                    </td>
                    <td className={`${RESPIRO} text-right font-mono font-semibold whitespace-nowrap text-foreground`}>{fmtBRL(previa.total)}</td>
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
                      { value: 'cobravel', label: refacao.setor ? 'Cobrável · na própria OS' : 'Cobrável · venda nova' },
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
                    valor: `${fmtQtd(x.p || 0)}% · ${fmtBRL(x.abat?.valor ?? 0)}`,
                  }))}
                  totalDevolucao={fmtBRL(previa.devolucao)}
                  paraOnde={paraOndeVai(aDevolver.filter((x) => vaiPara(x) === PERDA).length, aDevolver.length)}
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
                      ...aDevolver.map((x) => `${fmtQtd(x.q)} ${x.l.unidade} de ${x.l.produto} → ${nomeDestino(vaiPara(x))}`),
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
                  {refacao.setor
                    ? `A venda veio de uma OS da ${refacao.setor}: a refação abre uma OS de garantia lá, ligada à original${refacaoTipo === 'cobravel' ? ', e é cobrada pela própria OS' : ''}.`
                    : refacaoTipo === 'garantia'
                      ? 'Os insumos baixam quando a OS produzir; o custo entra como perda de qualidade.'
                      : `Os itens refeitos viram uma venda em rascunho ligada à venda #${venda.numero}; estoque e financeiro só mexem quando ela for finalizada.`}
                </AvisoConferencia>
              )}
              {foraDoPrazo && troca && (
                <AvisoConferencia tom={barradoPeloPrazo ? 'destructive' : 'warning'} icone={<TriangleAlert />} titulo="Troca fora do prazo.">
                  {`A troca por desistência vale até ${troca.dias} dias da venda, e esta tem ${troca.dias_da_venda}. `}
                  {barradoPeloPrazo ? 'Só o administrador da empresa conclui.' : 'Você é administrador: pode concluir assim mesmo.'}
                </AvisoConferencia>
              )}
              {aDevolver.some((x) => vaiPara(x) === PERDA) && (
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

              {descontoDaVenda.tem_desconto && previa.antes > 0 && (
                <div data-contract="aviso-desconto-venda">
                  <AvisoConferencia
                    tom={!descontoDaVenda.legivel ? 'destructive' : devolveAMais ? 'warning' : 'info'}
                    icone={!descontoDaVenda.legivel || devolveAMais ? <TriangleAlert /> : <Info />}
                    titulo={descontoDaVenda.legivel ? `A venda teve ${pctDaVenda.toLocaleString('pt-BR', { maximumFractionDigits: 2 })}% de desconto.` : 'O desconto gravado nesta venda está errado.'}
                  >
                    {descontoDaVenda.legivel
                      ? `Pelo valor pago, o cliente recebe ${fmtBRL(acerto === 0 ? previa.antes - descontoPeloPago : previa.devolucao - previa.imposto)}; pelo preço das peças, ${fmtBRL(previa.antes)}. ${devolveAMais ? 'Você está devolvendo mais que o valor pago: informe o motivo.' : 'A devolução segue o valor pago.'}`
                      : `O percentual gravado (${fmtQtd(descontoDaVenda.valor)}%) não pode ser um desconto. Confira na venda quanto o cliente pagou e ajuste o desconto aqui.`}
                  </AvisoConferencia>
                </div>
              )}
              {devolveAMais && (
                <Stack gap={1}>
                  <Label htmlFor="desconto-motivo" className={rotulo}>
                    Motivo de devolver mais que o valor pago
                  </Label>
                  <Input
                    id="desconto-motivo"
                    className="h-[35px]"
                    value={descontoMotivo}
                    maxLength={255}
                    onChange={(e) => setDescontoMotivo(e.target.value)}
                    placeholder="Ex.: troca de tamanho pelo preço da etiqueta"
                    aria-invalid={faltaMotivoDesconto}
                    data-contract="desconto-motivo"
                  />
                </Stack>
              )}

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
                  {previaFin.ja_pago_ao_cliente > 0 && <span>Já acertado com o cliente: {fmtBRL(previaFin.ja_pago_ao_cliente)}</span>}
                </>
              )}
              {!valido && (
                <span className="text-muted-foreground" data-contract="falta-para-o-financeiro">
                  {escolhidos.length > 0
                    ? 'Complete os pontos marcados nos itens para conferir o efeito no Financeiro.'
                    : 'Escolha a resolução dos itens para ver o efeito no Financeiro.'}
                </span>
              )}
              {valido && !temValor ? (
                <span className="text-muted-foreground" data-contract="sem-valor">
                  Só refação: nada sai da venda.{refacaoTipo === 'cobravel' ? (refacao.setor ? ' A refação cobrável é cobrada pela OS de garantia.' : ' A refação cobrável vira uma venda nova em rascunho.') : ''}
                </span>
              ) : (
                <EscolhaFinanceira
                  situacao={financeiro}
                  escolha={escolha}
                  onChange={setEscolha}
                  valor={previaFin?.ocorrencia_total ?? previa.total}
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
            {inspecionando && (
              <Stack gap={1} data-contract="inspecao" className="text-sm">
                <Label>Inspeção no recebimento{inspecao.obrigatoria ? ' (obrigatória)' : ''}</Label>
                {linhasQueVoltam.map((l) => (
                  <Inline key={l.sell_line_id} gap={2} align="center" data-contract="inspecao-item">
                    <span className="min-w-0 flex-1 truncate">{l.produto}</span>
                    <Select
                      value={laudos[l.sell_line_id]?.condicao || 'sem_laudo'}
                      onValueChange={(v) =>
                        setLaudos((x) => ({ ...x, [l.sell_line_id]: { condicao: v === 'sem_laudo' ? '' : v, obs: x[l.sell_line_id]?.obs ?? '' } }))
                      }
                    >
                      <SelectTrigger className="h-[32px] w-48" aria-label={`Inspeção de ${l.produto}`}>
                        <SelectValue />
                      </SelectTrigger>
                      <SelectContent>
                        <SelectItem value="sem_laudo">Sem laudo</SelectItem>
                        {inspecao.condicoes.map((c) => (
                          <SelectItem key={c.valor} value={c.valor}>
                            {c.rotulo}
                          </SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                    <Input
                      className="h-[32px] w-48"
                      placeholder="Observação"
                      aria-label={`Observação da inspeção de ${l.produto}`}
                      maxLength={255}
                      value={laudos[l.sell_line_id]?.obs ?? ''}
                      onChange={(e) =>
                        setLaudos((x) => ({ ...x, [l.sell_line_id]: { condicao: x[l.sell_line_id]?.condicao ?? '', obs: e.target.value } }))
                      }
                    />
                  </Inline>
                ))}
                {linhasQueVoltam.some((l) => laudos[l.sell_line_id]?.condicao === 'avariado') && (
                  <span className="text-xs text-muted-foreground" data-contract="inspecao-avariado">
                    Item avariado vai para Perdas, qualquer que seja o depósito escolhido.
                  </span>
                )}
              </Stack>
            )}
            {podeAbrirTroca && (
              <Inline gap={2} className="items-start text-sm" data-contract="abrir-troca">
                <Checkbox id="abrir-troca" checked={abrirTroca} onCheckedChange={(v) => setAbrirTroca(v === true)} />
                <Stack gap={0}>
                  <Label htmlFor="abrir-troca">Abrir a venda da troca ao concluir</Label>
                  <span className="text-xs text-muted-foreground">A tela de venda abre com o cliente; o vale entra como Adiantamento no pagamento.</span>
                </Stack>
              </Inline>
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
            {barradoPelaAlcada && (
              <Button variant="outline" onClick={() => salvarRascunho(true)} disabled={!valido || enviando} data-contract="pedir-aprovacao">
                {pedidaEm ? 'Pedir aprovação de novo' : 'Pedir aprovação'}
              </Button>
            )}
            <Button variant="outline" onClick={() => salvarRascunho()} disabled={!valido || enviando} data-contract="salvar-rascunho">
              Salvar rascunho
            </Button>
            {!valido && escolhidos.length > 0 && (
              <span className="text-xs text-destructive">{refacaoCompleta ? 'Corrija os pontos marcados nos itens.' : 'Escolha o tipo e o motivo da refação.'}</span>
            )}
            {barradoPelaAlcada && aprovacao?.limite != null && (
              <span className="text-xs text-destructive" data-contract="acima-do-limite">
                Devolução de {fmtBRL(previa.total)} passa do limite de {fmtBRL(aprovacao.limite)}: precisa de aprovação.
                {pedidaEm ? ` Aprovação pedida em ${fmtData(pedidaEm)}.` : ''}
              </span>
            )}
            {faltaLaudo && (
              <span className="text-xs text-destructive" data-contract="falta-laudo">
                A inspeção é obrigatória: dê o laudo de cada item que volta.
              </span>
            )}
            {barradoPeloPrazo && (
              <span className="text-xs text-destructive" data-contract="fora-do-prazo">
                Troca fora do prazo: só o administrador conclui.
              </span>
            )}
            {valido && temValor && !escolhaCompleta(escolha) && (
              <span className="text-xs text-destructive" data-contract="escolha-incompleta">
                {escolha.opcao === 'estorno' ? 'Informe a autorização do estorno.' : escolha.opcao === 'devolver' ? 'Escolha como o dinheiro volta.' : escolha.opcao === 'parcela' ? 'Informe o vencimento e a forma da parcela.' : 'Escolha o que fazer com o valor.'}
              </span>
            )}
          </Stack>
        </Stack>
      </Grid>
    </>
  );
}

// Layout persistente: o menu fica montado entre as telas (UC-SHELL-13).
OcorrenciaRegistrar.layout = (page: ReactNode) => (
  <AppShellV2 title="Nova devolução de venda" breadcrumbItems={[{ label: 'Vendas' }, { label: 'Devoluções', href: '/vendas/devolucoes' }, { label: 'Registrar' }]}>{page}</AppShellV2>
);
