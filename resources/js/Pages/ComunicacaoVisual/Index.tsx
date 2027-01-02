/**
 * Pages/ComunicacaoVisual/Index — Hub + Calculadora de m² do vertical gráfica/comunicação visual.
 *
 * VALOR REAL na v1 (board SCREEN-GRADE 2026-05-30 elevou de stub nota 54):
 *  - Calculadora de orçamento por m² (US-COMVIS-001) — largura × altura × qtd × preço/m².
 *    Cálculo instantâneo no cliente pra feedback imediato da Larissa no balcão +
 *    botão "Conferir" que bate no endpoint authoritative
 *    POST /comunicacao-visual/api/calcular (server-side é a fonte de verdade,
 *    respeita business_id Tier 0 — ADR 0093).
 *  - Seletor de material puxa o catálogo do business (preço/m² preenche sozinho).
 *  - Salvar e reabrir (US-COMVIS-021): "Salvar orçamento" depois de conferir; a URL ganha
 *    ?orcamento={id} e "Orçamentos salvos" (prop deferida) reabre qualquer um.
 *  - Acabamentos por peça do catálogo da empresa (ilhós, bainha, solda), instalação e entrega
 *    em campos próprios (UC-CVACB-01..03, I2 do BRIEFING). "Outros acréscimos" fica para o resto.
 *  - PDF do orçamento salvo (UC-CVPDF-01), o mesmo que o cliente baixa pelo link (UC-CVPDF-02).
 *  - Ordens e Materiais já têm tela (links no rodapé). Apontamentos: o início e o fim de cada impressão
 *    se registram na ficha da OS (UC-CVOSF-04, 2026-12-14); o cartão leva até as OS.
 *
 * Persona: Larissa — dona/operadora de gráfica pequena, não-técnica, balcão,
 * monitor 1280px. Precisa fechar um orçamento em <2min sem abrir Excel.
 *
 * Layout canon: AppShellV2 + PageHeader (ADR 0110 / UI-0013). Tokens DS v4 — sem
 * cor crua (zinc/amber). Primary roxo via classe `bg-primary`.
 *
 * @see Modules/ComunicacaoVisual/Http/Controllers/OrcamentoController@calcular (API authoritative)
 * @see Modules/ComunicacaoVisual/Services/OrcamentoCalculator (fórmula canônica)
 * @see resources/js/Pages/ComunicacaoVisual/Index.charter.md
 * @see memory/requisitos/ComunicacaoVisual/SPEC.md US-COMVIS-001
 *
 * TODO (quando o cliente piloto CV ativar — ADR 0105):
 *  - Anexar o PDF direto no WhatsApp (hoje vai o link, e a página do link tem o PDF).
 */
import { useCallback, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { Deferred, Head, Link, router } from '@inertiajs/react';
import { Plus, Trash2, Calculator, ServerCog, Ruler, Clock, Printer, Save, FolderOpen, CheckCircle2, Paperclip, X, Send, Copy, Download } from 'lucide-react';

import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import ModuleTabs from '@/Components/shared/ModuleTabs';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { Badge } from '@/Components/ui/badge';
import { Inline, Stack } from '@/Components/layout';
import { EmpenhoDoCliente, type FuncoesDoOrcamento } from './_components/AcoesDoOrcamento';
import { ListaDeOrcamentos } from './_components/ListaDeOrcamentos';
import { EDITAVEIS, STATUS_LABEL, faltaAprovar, quemAprovou, type Aprovacao, type OrcamentoResumo } from './_components/orcamentoSalvo';
import { comPrefixo } from './_components/rotulos';
import { LerPedido, PrecoParecido, type PecaLida } from './_components/Automacao';
import { QuemPediuPelaInternet, type QuemPediu } from './_components/QuemPediuPelaInternet';
import { MedirPelaFoto } from './_components/LeiturasComIa';
import { SimularNaFoto } from './_components/SimularNaFoto';
import { MontarModelo, RegrasDoOrcamento, RegrasNaPeca, type Componentes, type Regra, type RegrasDePreco } from './_components/RegrasNaCalculadora';
import { CampoNumerico } from './_components/CampoNumerico';
import { aoReabrir, baseDoAcabamento, comNumero, ehIlhos, naoBateMais, acabamentoParaEnvio, type AcabamentoEscolhido } from './_components/acabamentoDaPeca';
import { subtotalPorPeca } from './_components/subtotalPorPeca';
import { RoteiroPadraoCard } from './_components/RoteiroPadraoCard';
import { linkWhatsApp, numeroWhatsApp } from '@/Lib/whatsapp';
// Reuso do combobox de cliente da venda (Sells): só o `onSelect` com id/nome/celular é usado aqui;
// o grupo de preço que ele expõe é ignorado (a CV não reprecifica por cliente).
import CustomerSearchAutocomplete, {
  type CustomerSearchResult,
} from '@/Pages/Sells/_components/CustomerSearchAutocomplete';
// Onda D do gerente: o cartão que decide é o do motor (o Financeiro e a gaveta da venda importam do mesmo lugar).
import CartoesNoTrabalho from '../../../../Modules/Forja/Resources/js/Pages/Forja/Motor/_components/CartoesNoTrabalho';
import { hojeLocal } from '@/Lib/datetime-br';
import { useConfirmarAcao } from '@/Hooks/useConfirmarAcao';

interface Material {
  id: number;
  nome: string;
  categoria: string;
  unidade: string;
  preco_venda_m2: number;
  /** UC-CVFAC-14: o que o material soma na cobrança. Opcionais: servidor antigo não manda. */
  minimo_m2?: number | null;
  perda_pct?: number | null;
  largura_bobina_m?: number | null;
  preco_solda_m?: number | null;
}

/** Acabamento ativo do catálogo da empresa (cv_acabamentos). O tipo diz como o preço escala. */
interface AcabamentoCatalogo {
  id: number;
  nome: string;
  tipo: 'm_linear' | 'unitario' | 'm2' | 'fixo';
  preco: number;
}

/** Orçamento gravado, no formato que a calculadora reabre (OrcamentoController::paraTela). */
interface OrcamentoTela {
  id: number;
  numero: string;
  status: string;
  desconto: number;
  extras: number;
  custo_instalacao: number;
  custo_entrega: number;
  total: number;
  /** UC-CVSAL-10: gravados; a tela mostra estes enquanto ninguém mexe. Opcionais: servidor antigo não manda. */
  subtotal?: number;
  total_acabamentos?: number;
  /** Prazo de entrega prometido ao cliente, AAAA-MM-DD (UC-CVPRZ-01). Null = sem prazo. */
  data_prazo?: string | null;
  /** OS que o orçamento gerou ao ser aprovado (UC-FLX-01). */
  os: { id: number; numero: string } | null;
  versao?: number;
  /** US-COMVIS-044: aprovações internas que faltam e as que já saíram. */
  aprovacoes?: { faltam: string[]; feitas: Aprovacao[] } | null;
  /** Quem aceitou pelo link, e quando (UC-CVACEP-12). */
  aceite?: { por: string | null; em: string } | null;
  /** Cliente do orçamento (UC-CVCLI-01). Null = orçamento sem cliente. */
  cliente?: ClienteTela | null;
  /** US-COMVIS-053: quem pediu pela internet, e o cliente que já tem esse telefone. */
  quem_pediu?: QuemPediu | null;
  /** US-COMVIS-030: versão nova do pedido desta OS; a OS só muda quando esta versão for aprovada. */
  altera_os?: { numero: string; versao: number } | null;
  /** US-COMVIS-032: urgência e componentes da instalação escolhidos. */
  regra_urgencia_id?: number | null;
  instalacao?: Componentes | null;
  /** US-COMVIS-067: o que o cliente providencia, e o nome da opção na proposta. */
  por_conta_cliente?: string | null;
  opcao?: string | null;
  /** Arquivos anexados (media do core) — passam para a OS ao aprovar. */
  arquivos: ArquivoTela[];
  itens: Array<{
    material_id: number | null;
    descricao: string;
    largura_m: number;
    altura_m: number;
    quantidade: number;
    preco_unitario_m2: number;
    subtotal?: number;
    preco_automatico?: boolean;
    material_do_cliente?: boolean;
    regras?: number[];
    regra_peca_id?: number | null;
    medida_estimada?: boolean;
    acabamentos?: AcabamentoEscolhido[];
  }>;
}

interface ClienteTela {
  id: number;
  nome: string;
  celular: string | null;
}

interface ArquivoTela {
  id: number;
  nome: string;
  url: string;
}

/** O mesmo teto de `comunicacao-visual.arte_max_mb`. */
const MAIOR_ARQUIVO = 50 * 1024 * 1024;
/** Extensões aceitas (espelha OrcamentoArquivoController::EXTENSOES). */
const EXTENSOES_ARQUIVO = '.pdf,.jpg,.jpeg,.png,.ai,.eps,.cdr,.tif,.tiff,.psd';

interface Props {
  bizName?: string;
  materiais?: Material[];
  /** UC-CVACB-01: acabamentos ativos da empresa para escolher em cada peça. */
  acabamentos?: AcabamentoCatalogo[];
  podeCriar?: boolean;
  podeVerCusto?: boolean;
  orcamento?: OrcamentoTela | null;
  orcamentoAusente?: boolean;
  /** UC-JUNICA-39: orçamento novo que a Jana preencheu pela conversa, à espera do Salvar. */
  rascunhoJana?: RascunhoJana | null;
  /** UC-JUNICA-34: prazo que a Jana preencheu neste orçamento gravado, à espera do Salvar. */
  rascunhoPrazo?: RascunhoPrazo | null;
  recentes?: OrcamentoResumo[];
  /** US-COMVIS-030: repetir e marcar como perdido, se a empresa ligou. */
  funcoes?: FuncoesDoOrcamento | null;
  fotos?: { medir: boolean; simular: boolean };
  /** US-COMVIS-032: regras de preço e modelos ativos; null com a função desligada. */
  regrasDePreco?: RegrasDePreco | null;
}

/**
 * O prazo e o desconto que a Jana preencheu (PrazoDoOrcamentoAoLado::paraTela). `de`/`para` são o prazo (null quando
 * ela só preencheu o desconto); `desconto` em reais. `vencido`: o prazo ou o desconto gravado mudou depois.
 */
/** UC-JUNICA-38: depois de salvar o prazo da Jana, o servidor diz se dá para voltar e até quando. */
interface DesfazerPrazo {
  rascunho: number;
  ate: string;
  rotulo: string;
}

export interface RascunhoPrazo {
  id: number;
  motivo: string | null;
  de: string | null;
  para: string | null;
  para_rotulo: string | null;
  desconto?: { de: number; para: number } | null;
  /** Peças que a Jana mudou: posição na calculadora (1 é a primeira), coluna e antes → depois. */
  itens?: Array<{ posicao: number; campo: 'quantidade' | 'largura_m' | 'altura_m'; de: number; para: number }>;
  vencido: boolean;
}

const NOME_DA_MEDIDA = { quantidade: 'quantidade', largura_m: 'largura', altura_m: 'altura' } as const;

/** "1,5 m" para medida, "10" para quantidade. */
function rotuloDaMedida(campo: keyof typeof NOME_DA_MEDIDA, v: number): string {
  return campo === 'quantidade' ? String(v) : `${NUM.format(v)} m`;
}

/** O orçamento que a Jana preencheu (OrcamentoNovoDaJana::paraTela): preço por m² do cadastro de agora. */
export interface RascunhoJana {
  id: number;
  motivo: string | null;
  cliente: ClienteTela | null;
  itens: OrcamentoTela['itens'];
}

/** Status que viram OS (espelha OrcamentoViraOs::APROVAVEIS). */
const APROVAVEIS = ['rascunho', 'enviado', 'aprovado'];
/** Linha de item da calculadora (estado local de UI). */
interface ItemUI {
  id: string; // id local React
  material_id: number | null;
  descricao: string;
  largura_m: number;
  altura_m: number;
  quantidade: number;
  preco_unitario_m2: number;
  acabamentos: AcabamentoEscolhido[];
  /** US-COMVIS-032: preço da tabela ou da regra (ninguém digitou), material do cliente e opções escolhidas. */
  preco_automatico?: boolean;
  material_do_cliente?: boolean;
  regras?: number[];
  /** US-COMVIS-066: letra caixa ou parte de veículo, com preço por peça. */
  regra_peca_id?: number | null;
  /** US-COMVIS-078: a medida saiu de uma foto e ainda falta medir no local. */
  medida_estimada?: boolean;
}

/** Resultado authoritative devolvido pela API /calcular. */
interface ServerItem {
  area_m2: number;
  /** Área que o cliente paga: mínimo por peça e perda do material (US-COMVIS-001). */
  area_cobrada_m2?: number;
  subtotal: number;
  preco_unitario_m2: number;
  /** Acabamentos com o preço do dia, incluindo a emenda que o servidor acrescenta sozinho. */
  acabamentos?: Array<{ nome: string; valor: number }>;
  valor_acabamentos?: number;
  /** UC-FLX-03 — só vêm para quem vê custo (MargemDoOrcamento). Nulo = material sem custo. */
  regra_peca_id?: number | null;
  custo?: number | null;
  margem?: number | null;
  margem_pct?: number | null;
  /** US-COMVIS-032: de onde veio o preço e as chapas inteiras. */
  preco_origem?: string;
  regra_do_preco?: string | null;
  chapas?: number | null;
  sobra_m2?: number | null;
}
interface ServerResult {
  /** US-COMVIS-032: só vêm com a função ligada. */
  instalacao?: { linhas: { nome: string; valor: number }[]; total: number } | null;
  avisos?: string[];
  subtotal: number;
  acabamentos?: number;
  total: number;
  itens: ServerItem[];
  margem?: {
    itens_com_custo: number;
    itens: number;
    custo: number | null;
    receita: number;
    margem: number | null;
    margem_pct: number | null;
  };
}

const PCT = new Intl.NumberFormat('pt-BR', { minimumFractionDigits: 1, maximumFractionDigits: 1 });

const BRL = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
const NUM = new Intl.NumberFormat('pt-BR', { minimumFractionDigits: 0, maximumFractionDigits: 3 });

// Sem crypto.randomUUID: fora de secure context (http:// no IP da rede do balcão)
// ele é undefined e derrubava o render inicial — tela branca, sem mensagem.
let seqItem = 0;
function itemDoOrcamento(i: OrcamentoTela['itens'][number], catalogo: AcabamentoCatalogo[]): ItemUI {
  // UC-CVACB-03: os acabamentos voltam com a peça; sem isso, reabrir e salvar os apagava.
  return { ...novoItem(), ...i, descricao: i.descricao ?? '', acabamentos: aoReabrir(i, i.acabamentos ?? [], catalogo) };
}

/** Chamada às APIs do módulo; erro vira Error com a mensagem do servidor em PT-BR.
 *  FormData vai como multipart (o navegador põe o boundary); o resto, JSON. */
/** Erro da API com o status e o corpo: o Salvar do rascunho da Jana lê o 409 de valor mudado (UC-JUNICA-36). */
class ErroDaApi extends Error {
  constructor(message: string, readonly status: number, readonly dados: Record<string, unknown> | null) {
    super(message);
  }
}

async function chamarApi(method: 'POST' | 'PUT' | 'DELETE', url: string, body?: unknown): Promise<unknown> {
  const csrf =
    (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';
  const multipart = body instanceof FormData;
  const res = await fetch(url, {
    method,
    headers: {
      ...(multipart ? {} : { 'Content-Type': 'application/json' }),
      Accept: 'application/json',
      'X-CSRF-TOKEN': csrf,
      'X-Requested-With': 'XMLHttpRequest',
    },
    body: body === undefined ? undefined : multipart ? (body as FormData) : JSON.stringify(body),
  });
  const data = await res.json().catch(() => null);
  if (!res.ok) {
    throw new ErroDaApi(
      (data && (data.message as string)) ||
        `Não consegui falar com o servidor agora (erro ${res.status}). Confira as medidas e tente de novo.`,
      res.status,
      data,
    );
  }
  return data;
}

/** Serviço sem material e sem medida (troca de fonte, visita): 1 × 1 é só a conta, não metro quadrado (UC-CVMAN-19). */
const semMedida = (i: ItemUI) => i.material_id === null && !i.regra_peca_id && i.descricao.trim() !== '' && i.largura_m === 1 && i.altura_m === 1;

function novoItem(): ItemUI {
  return {
    id: `i${++seqItem}`,
    material_id: null,
    descricao: '',
    largura_m: 1,
    altura_m: 1,
    quantidade: 1,
    preco_unitario_m2: 0,
    acabamentos: [],
  };
}

/** Fórmula canônica espelhada do OrcamentoCalculator (preview no cliente).
 *  area_m2 = largura × altura × qtd ; subtotal = area × preço/m². */
function itemOk(i: ItemUI): boolean {
  // A peça cobrada por letra ou por parte de veículo não tem preço por m²: exigir um travava o orçamento da letra caixa.
  return i.largura_m > 0 && i.altura_m > 0 && i.quantidade >= 1 && (i.preco_unitario_m2 > 0 || !!i.regra_peca_id);
}
/** Medida que parece centímetro ou milhar digitado, o mesmo limite de RegrasDePreco::aviso. */
const medidaEstranha = (i: ItemUI) => (i.largura_m >= 10 && i.altura_m >= 10) || Math.max(i.largura_m, i.altura_m) >= 50;
function areaDe(item: ItemUI): number {
  // Área arredondada a 3 casas e subtotal a 2, POR ITEM — é o que o servidor faz. Somar o
  // float bruto dava diferença de centavo em quantidade alta e jogava a conferência no
  // "vale este" sem motivo.
  return arred(Math.max(0, item.largura_m) * Math.max(0, item.altura_m) * Math.max(0, item.quantidade), 3);
}
/** Área que o cliente paga, espelho do OrcamentoCalculator: mínimo por peça e perda do material. */
function areaCobradaDe(item: ItemUI, mat?: Material): number {
  const peca = Math.max(0, item.largura_m) * Math.max(0, item.altura_m);
  const minimo = mat?.minimo_m2 ?? null;
  const perda = mat?.perda_pct ?? null;
  if (peca === 0 || item.material_do_cliente || ((minimo === null || peca >= minimo) && perda === null)) return areaDe(item);
  return arred(Math.max(peca, minimo ?? 0) * (1 + (perda ?? 0) / 100) * Math.max(0, item.quantidade), 3);
}
/** Por que a área cobrada passa da área da peça: "10% de perda do material", "mínimo de 0,5 m² por peça". */
function porQueCobraMais(item: ItemUI, mat?: Material): string {
  const minimo = mat?.minimo_m2 ?? null;
  const m = [
    minimo !== null && item.largura_m * item.altura_m < minimo && `mínimo de ${NUM.format(minimo)} m² por peça`,
    mat?.perda_pct && `${NUM.format(mat.perda_pct)}% de perda do material`,
  ].filter(Boolean);
  return m.length > 0 ? m.join(' e ') : 'mínimo por peça ou perda do material';
}
/** Emenda da peça que passa da bobina nos dois lados, espelho do OrcamentoCalculator::emendaDoItem. */
function emendaDe(item: ItemUI, mat?: Material): number {
  const menor = Math.min(item.largura_m, item.altura_m);
  if (!mat?.largura_bobina_m || mat.preco_solda_m == null || item.material_do_cliente || item.regra_peca_id || menor <= mat.largura_bobina_m) return 0;
  const emendas = Math.ceil(arred(menor / mat.largura_bobina_m, 6)) - 1;
  return arred(arred(emendas * Math.max(item.largura_m, item.altura_m) * Math.max(0, item.quantidade), 3) * mat.preco_solda_m, 2);
}
function subtotalDe(item: ItemUI, regras: Regra[] = [], mat?: Material): number {
  return subtotalPorPeca(item, regras) ?? arred(areaCobradaDe(item, mat) * arred(Math.max(0, item.preco_unitario_m2), 2), 2);
}

/** Prévia do acabamento (acabamentoDaPeca.ts). Faixa, contrato e urgência só o servidor aplica: aparecem ao conferir. */
function valorAcabamentosDe(item: ItemUI, catalogo: AcabamentoCatalogo[]): number {
  return arred(
    item.acabamentos.reduce((acc, a) => {
      const acab = catalogo.find((c) => c.id === a.acabamento_id);
      return acab ? acc + arred(baseDoAcabamento(item, a, acab) * arred(acab.preco, 2), 2) : acc;
    }, 0),
    2,
  );
}
const UNIDADE_ACAB: Record<AcabamentoCatalogo['tipo'], string> = {
  m_linear: '/m',
  unitario: '/un.',
  m2: '/m²',
  fixo: '',
};

/** Espelha round($n, $casas, PHP_ROUND_HALF_UP) do OrcamentoCalculator: meio pra longe do zero.
 *  O toPrecision(15) tira o resíduo binário antes de arredondar — sem ele 1,005 × 100 dá
 *  100,4999… e o centavo sai pra baixo, enquanto o PHP (que faz o mesmo pré-arredondamento)
 *  sobe. */
function arred(n: number, casas: number): number {
  const fator = 10 ** casas;
  const deslocado = Number((Math.abs(n) * fator).toPrecision(15));
  return (Math.sign(n) * Math.round(deslocado)) / fator;
}

const SEM_COMPONENTES: Componentes = { km: 0, pessoas: 0, horas: 0, altura_m: 0, equipamentos: [] };

export default function Index({
  bizName = 'oimpresso',
  materiais = [],
  acabamentos = [],
  podeCriar = false,
  podeVerCusto = false,
  orcamento = null,
  orcamentoAusente = false,
  rascunhoJana = null,
  rascunhoPrazo = null,
  recentes,
  funcoes = null,
  fotos = { medir: false, simular: false },
  regrasDePreco = null,
}: Props) {
  // UC-JUNICA-39: sem orçamento reaberto, o rascunho da Jana preenche a calculadora; nada é gravado até o Salvar.
  const daJana = orcamento ? null : rascunhoJana;
  const [rascunho, setRascunho] = useState<RascunhoJana | null>(daJana);
  // UC-JUNICA-34/36: as peças que a Jana mudou (rascunho não vencido) já vêm na calculadora; o total é a conta de sempre.
  const pecasDaJana = orcamento && rascunhoPrazo && !rascunhoPrazo.vencido ? (rascunhoPrazo.itens ?? []) : [];
  const [itens, setItens] = useState<ItemUI[]>(() =>
    orcamento && orcamento.itens.length > 0
      ? orcamento.itens.map((i) => itemDoOrcamento(i, acabamentos)).map((item, idx) =>
          pecasDaJana.filter((p) => p.posicao === idx + 1).reduce((i, p) => ({ ...i, [p.campo]: p.para }), item),
        )
      : daJana && daJana.itens.length > 0
        ? daJana.itens.map((i) => itemDoOrcamento(i, acabamentos))
        : [novoItem()],
  );
  const [extras, setExtras] = useState(orcamento?.extras ?? 0); // outros acréscimos (o que não é peça, acabamento, instalação ou entrega)
  // UC-JUNICA-34/36: o desconto da Jana (rascunho não vencido) já vem no campo; o total sai da conta de sempre.
  const descontoDaJana = orcamento && rascunhoPrazo && !rascunhoPrazo.vencido ? (rascunhoPrazo.desconto ?? null) : null;
  const [desconto, setDesconto] = useState(descontoDaJana?.para ?? orcamento?.desconto ?? 0);
  // UC-CVACB-02: instalação e entrega com campo próprio (antes iam misturadas no campo manual).
  const [instalacao, setInstalacao] = useState(orcamento?.custo_instalacao ?? 0);
  const [entrega, setEntrega] = useState(orcamento?.custo_entrega ?? 0);
  const [urgencia, setUrgencia] = useState<number | null>(orcamento?.regra_urgencia_id ?? null);
  const [componentes, setComponentes] = useState<Componentes>(orcamento?.instalacao ?? SEM_COMPONENTES);
  const [porConta, setPorConta] = useState(orcamento?.por_conta_cliente ?? '');
  const comPorConta = regrasDePreco !== null || !!funcoes?.opcoes || porConta !== '';
  const [conferindo, setConferindo] = useState(false);
  const [erro, setErro] = useState<string | null>(null);
  const [conferido, setConferido] = useState<ServerResult | null>(null);
  // Orçamento gravado que está na tela (reaberto ou recém-salvo) e se mudou desde a gravação.
  const [salvo, setSalvo] = useState<{ id: number; numero: string; status: string } | null>(
    orcamento ? { id: orcamento.id, numero: orcamento.numero, status: orcamento.status } : null,
  );
  // UC-JUNICA-34: o prazo da Jana já vem na tela (não vencido) e conta como mudança a salvar.
  const prazoDaJana = orcamento && rascunhoPrazo && !rascunhoPrazo.vencido ? rascunhoPrazo : null;
  const [rascunhoDoPrazo, setRascunhoDoPrazo] = useState<RascunhoPrazo | null>(orcamento ? rascunhoPrazo : null);
  const [alterado, setAlterado] = useState(prazoDaJana !== null);
  const [desfazerPrazo, setDesfazerPrazo] = useState<DesfazerPrazo | null>(null);
  const [desfeito, setDesfeito] = useState<string | null>(null);
  // O botão some quando o tempo acaba; depois disso o servidor também recusa.
  useEffect(() => {
    if (!desfazerPrazo) return;
    const falta = Date.parse(desfazerPrazo.ate) - Date.now();
    // setTimeout aceita até ~24 dias; acima disso dispara na hora.
    const t = setTimeout(() => setDesfazerPrazo(null), Math.min(Math.max(0, falta), 2_147_483_647));
    return () => clearTimeout(t);
  }, [desfazerPrazo]);
  const [salvando, setSalvando] = useState(false);
  // UC-FLX-01: aprovar cria a OS. Dois passos na mesma linha (sem diálogo): aprovar não volta atrás.
  const [osCriada, setOsCriada] = useState<{ id: number; numero: string } | null>(orcamento?.os ?? null);
  // UC-CVOS-13: versão nova muda a OS que já existe, não cria outra.
  const daVersao = orcamento?.altera_os?.versao ?? ((orcamento?.versao ?? 1) > 1 ? orcamento!.versao! : null);
  const [confirmandoAprovar, setConfirmandoAprovar] = useState(false);
  const [aprovando, setAprovando] = useState(false);
  const [arquivos, setArquivos] = useState<ArquivoTela[]>(orcamento?.arquivos ?? []);
  const [enviandoArquivo, setEnviandoArquivo] = useState(false);
  // US-COMVIS-023: link para o cliente aceitar. O token só aparece nesta resposta.
  const [linkCliente, setLinkCliente] = useState<string | null>(null);
  const [gerandoLink, setGerandoLink] = useState(false);
  const [linkCopiado, setLinkCopiado] = useState(false);
  // UC-CVCLI-02: cliente do orçamento — vai como contato_id e dá o número ao "Abrir no WhatsApp".
  const [cliente, setCliente] = useState<ClienteTela | null>(orcamento?.cliente ?? daJana?.cliente ?? null);
  // UC-CVPED-04: cliente cadastrado ou achado fora do campo de busca; o campo passa a mostrar esse nome.
  const [clienteDeFora, setClienteDeFora] = useState<CustomerSearchResult | null>(null);
  // UC-CVPRZ-01: prazo de entrega prometido ao cliente; vai como data_prazo e vira o prazo da OS.
  const [prazo, setPrazo] = useState<string>(prazoDaJana?.para ?? orcamento?.data_prazo ?? '');

  function escolherCliente(c: CustomerSearchResult | null) {
    setCliente(c ? { id: c.id, nome: c.text, celular: c.mobile ?? null } : null);
    if (regrasDePreco) mexeu(); // o cliente pode ter preço de contrato: a conta de antes não vale mais
    else setAlterado(true);
  }

  function mexeu() {
    if (regrasDePreco) {
      pedidoAtual.current++;
      setErro(null);
    }
    setConferido(null);
    setAlterado(true);
  }

  function addItem() {
    setItens((prev) => [...prev, novoItem()]);
    mexeu();
  }

  function removeItem(id: string) {
    setItens((prev) => (prev.length === 1 ? prev : prev.filter((i) => i.id !== id)));
    mexeu();
  }

  function patchItem(id: string, patch: Partial<ItemUI>) {
    setItens((prev) => prev.map((i) => (i.id === id ? { ...i, ...patch } : i)));
    mexeu();
  }

  function escolherMaterial(id: string, materialId: number | null) {
    const mat = materiais.find((m) => m.id === materialId) ?? null;
    patchItem(id, {
      material_id: materialId,
      // Preenche preço/m² do catálogo e sugere descrição se vazia.
      preco_unitario_m2: mat ? mat.preco_venda_m2 : 0,
      // US-COMVIS-032: material escolhido começa no preço da regra; digitar o preço desliga.
      ...(regrasDePreco ? { preco_automatico: mat !== null, material_do_cliente: false } : {}),
    });
  }

  function addAcabamento(itemId: string, acabamentoId: number) {
    setItens((prev) =>
      prev.map((i) =>
        i.id === itemId && !i.acabamentos.some((a) => a.acabamento_id === acabamentoId)
          ? { ...i, acabamentos: [...i.acabamentos, { acabamento_id: acabamentoId }] }
          : i,
      ),
    );
    mexeu();
  }

  function numeroDoAcabamento(itemId: string, acab: AcabamentoCatalogo, n: number) {
    setItens((prev) =>
      prev.map((i) =>
        i.id === itemId ? { ...i, acabamentos: i.acabamentos.map((a) => (a.acabamento_id === acab.id ? comNumero(i, a, acab, n) : a)) } : i,
      ),
    );
    mexeu();
  }

  function removeAcabamento(itemId: string, acabamentoId: number) {
    setItens((prev) =>
      prev.map((i) =>
        i.id === itemId ? { ...i, acabamentos: i.acabamentos.filter((a) => a.acabamento_id !== acabamentoId) } : i,
      ),
    );
    mexeu();
  }

  // Totais do preview client-side (feedback instantâneo enquanto digita).
  const materialDe = useCallback((i: ItemUI) => (i.material_id === null ? undefined : materiais.find((m) => m.id === i.material_id)), [materiais]);
  const regrasDaConta = regrasDePreco?.regras;
  const subtotalLocal = useMemo(
    () => arred(itens.reduce((acc, i) => acc + subtotalDe(i, regrasDaConta, materialDe(i)), 0), 2),
    [itens, materialDe, regrasDaConta],
  );
  const acabamentosLocal = useMemo(
    () => arred(itens.reduce((acc, i) => acc + valorAcabamentosDe(i, acabamentos) + emendaDe(i, materialDe(i)), 0), 2),
    [itens, acabamentos, materialDe],
  );
  // SEM clamp em zero: o servidor não clampa (total = subtotal − desconto + extras), então
  // desconto maior que o orçamento mostrava R$ 0,00 aqui e um negativo no "vale este".
  // Melhor mostrar o negativo e dizer por quê.
  const totalLocal = useMemo(
    () =>
      arred(
        subtotalLocal +
          acabamentosLocal -
          arred(Math.max(0, desconto), 2) +
          arred(Math.max(0, extras), 2) +
          arred(Math.max(0, instalacao), 2) +
          arred(Math.max(0, entrega), 2),
        2,
      ),
    [subtotalLocal, acabamentosLocal, desconto, extras, instalacao, entrega],
  );

  // Conferido, a tela mostra a conta do servidor em todas as linhas (UC-CVFAC-14): nunca dois totais ao mesmo tempo.
  const daConta = conferido;
  // UC-CVSAL-10: orçamento reaberto sem mudança mostra o que está gravado, não a prévia (que não conhece as regras de preço).
  const gravado = orcamento && salvo?.id === orcamento.id && !alterado && !conferido && orcamento.itens.length > 0 ? orcamento : null;
  const totalVisto = gravado?.total ?? daConta?.total ?? totalLocal;

  // TODAS as linhas: o servidor recusa o orçamento inteiro por causa de uma só
  // (com `some`, uma peça boa liberava o botão e a linha vazia voltava 422).
  const temItemValido = itens.length > 0 && itens.every(itemOk);
  // Marca a linha que está segurando o botão — só quando há outra linha pronta.
  const algumOk = itens.some(itemOk);

  const porComponente = componentes.km > 0 || componentes.pessoas > 0 || componentes.horas > 0 || componentes.altura_m > 0 || componentes.equipamentos.length > 0 || (componentes.diarias ?? 0) > 0 || (componentes.noites ?? 0) > 0;

  /** Payload de /calcular e /orcamentos — o mesmo contrato (OrcamentoController::validarPayload). */
  function montarPayload() {
    return {
      data_emissao: hojeLocal(),
      contato_id: cliente?.id ?? null,
      data_prazo: prazo || null,
      desconto: Math.max(0, desconto),
      extras: Math.max(0, extras),
      custo_instalacao: Math.max(0, instalacao),
      custo_entrega: Math.max(0, entrega),
      ...(regrasDePreco ? { regra_urgencia_id: urgencia, instalacao: porComponente ? componentes : null } : {}),
      ...(comPorConta ? { por_conta_cliente: porConta.trim() || null } : {}),
      itens: itens.map((i) => ({
        material_id: i.material_id ?? undefined,
        descricao: i.descricao.trim() || 'Item sem descrição',
        largura_m: i.largura_m,
        altura_m: i.altura_m,
        quantidade: i.quantidade,
        ...(i.medida_estimada ? { medida_estimada: true } : {}),
        // Preço sempre enviado (override do operador). O server resolve
        // material->preco_venda_m2 como fallback caso venha vazio.
        preco_unitario_m2: i.preco_unitario_m2 > 0 ? i.preco_unitario_m2 : undefined,
        ...(regrasDePreco
          ? { preco_automatico: !!i.preco_automatico, material_do_cliente: !!i.material_do_cliente, regras: i.regras ?? [], regra_peca_id: i.regra_peca_id ?? null, ...(i.preco_automatico ? { preco_unitario_m2: undefined } : {}) }
          : {}),
        // UC-CVACB-01: só o id e a base digitada; o preço do acabamento vem do catálogo no servidor.
        acabamentos: i.acabamentos.map((a) => acabamentoParaEnvio(i, a, acabamentos.find((c) => c.id === a.acabamento_id))),
      })),
    };
  }

  // Confere no servidor (authoritative): o backend recalcula área/subtotal/total
  // e respeita business_id. Se bater com o preview local, dá confiança pra Larissa.
  // Devolve o cálculo conferido (ou null): "Salvar" confere antes de gravar e só grava se a conferência passou.
  const pedidoAtual = useRef(0);
  async function conferirNoServidor(): Promise<ServerResult | null> {
    const pedido = ++pedidoAtual.current;
    setConferindo(true);
    setErro(null);
    setConferido(null);
    try {
      const resultado = (await chamarApi('POST', '/comunicacao-visual/api/calcular', montarPayload())) as ServerResult;
      if (pedido !== pedidoAtual.current) return null; // a pessoa mudou algo enquanto o servidor respondia
      setConferido(resultado);
      if (resultado.instalacao) setInstalacao(resultado.instalacao.total);
      return resultado;
    } catch (e) {
      setErro(e instanceof Error ? e.message : 'Não consegui conferir agora. Tente de novo.');
      return null;
    } finally {
      setConferindo(false);
    }
  }

  // US-COMVIS-032: com regras de preço, a prévia local não sabe a conta; o servidor confere sozinho meio segundo depois.
  // Com uma conferência em curso (a do "Salvar" ou a do botão) a automática espera: passando na frente, ela fazia a
  // resposta da outra ser descartada, e o "Salvar" clicado logo depois de mudar um campo não gravava (UC-CVREG-23).
  const semConferencia = regrasDePreco !== null && !conferido && !conferindo && !erro && !salvando && temItemValido && (alterado || !salvo);
  const assinatura = semConferencia ? JSON.stringify(montarPayload()) : '';
  useEffect(() => {
    if (assinatura === '') return;
    const t = setTimeout(() => void conferirNoServidor(), 500);
    return () => clearTimeout(t);
    // eslint-disable-next-line react-hooks/exhaustive-deps -- a assinatura é o próprio pedido
  }, [assinatura]);

  async function montarModelo(id: number, largura: number, altura: number, quantidade: number): Promise<boolean> {
    setErro(null);
    try {
      const r = (await chamarApi('POST', `/comunicacao-visual/api/modelos/${id}/montar`, { largura, altura, quantidade })) as { itens: Partial<ItemUI>[] };
      const novas = r.itens.map((i) => ({ ...novoItem(), ...i, preco_unitario_m2: materiais.find((m) => m.id === i.material_id)?.preco_venda_m2 ?? 0 }));
      setItens((prev) => [...prev.filter((i) => i.material_id !== null || i.descricao !== ''), ...novas]);
      mexeu();
      return true;
    } catch (e) {
      setErro(e instanceof Error ? e.message : 'Não consegui montar o modelo agora.');
      return false;
    }
  }

  /** US-COMVIS-061: as peças que a IA leu entram para a pessoa conferir; medida que ela não achou fica zerada e trava o salvar. */
  function receberPedido(pecas: PecaLida[], prazoLido: string | null) {
    const novas = pecas.map((p) => ({ ...novoItem(), descricao: p.descricao, largura_m: p.largura_m ?? 0, altura_m: p.altura_m ?? 0, quantidade: p.quantidade, material_id: p.material_id,
      preco_unitario_m2: materiais.find((m) => m.id === p.material_id)?.preco_venda_m2 ?? 0, ...(regrasDePreco ? { preco_automatico: p.material_id !== null, material_do_cliente: false } : {}) }));
    setItens((prev) => [...prev.filter((i) => i.material_id !== null || i.descricao !== ''), ...novas]);
    if (prazoLido && !prazo) setPrazo(prazoLido);
    mexeu();
  }

  // Aprova o orçamento gravado e cria a OS com os itens, medidas e arquivos dele (UC-FLX-01).
  // O servidor não recalcula preço: a OS vale o total gravado. Reenviar devolve a mesma OS.
  async function aprovarOrcamento() {
    if (!salvo) return;
    setAprovando(true);
    setErro(null);
    try {
      const os = (await chamarApi('POST', `/comunicacao-visual/api/orcamentos/${salvo.id}/aprovar`, {})) as { id: number; numero: string };
      setOsCriada({ id: os.id, numero: os.numero });
      setSalvo({ ...salvo, status: 'aprovado' });
      router.reload({ only: ['recentes'] });
    } catch (e) {
      setErro(e instanceof Error ? e.message : 'Falha inesperada ao aprovar o orçamento.');
    } finally {
      setAprovando(false);
      setConfirmandoAprovar(false);
    }
  }

  // US-COMVIS-023: gera o link de aceite; o vendedor manda pelo WhatsApp dele (nada sai do sistema).
  async function gerarLinkCliente() {
    if (!salvo) return;
    setGerandoLink(true);
    setErro(null);
    setLinkCopiado(false);
    try {
      const r = (await chamarApi('POST', `/comunicacao-visual/api/orcamentos/${salvo.id}/link`, {})) as { url: string };
      setLinkCliente(r.url);
      if (salvo.status === 'rascunho') {
        setSalvo({ ...salvo, status: 'enviado' });
        router.reload({ only: ['recentes'] });
      }
    } catch (e) {
      setErro(e instanceof Error ? e.message : 'Falha inesperada ao gerar o link do cliente.');
    } finally {
      setGerandoLink(false);
    }
  }

  async function copiarLinkCliente() {
    if (!linkCliente) return;
    try {
      await navigator.clipboard.writeText(linkCliente);
      setLinkCopiado(true);
    } catch {
      setLinkCopiado(false);
    }
  }

  // Anexa a arte/foto ao orçamento gravado. Ao aprovar, os arquivos passam para a OS.
  async function enviarArquivos(files: FileList | null) {
    if (!salvo || !files || files.length === 0) return;
    setEnviandoArquivo(true);
    setErro(null);
    try {
      // Um por vez: juntos, dois arquivos de arte passariam do que o servidor recebe num envio só.
      for (const f of Array.from(files)) {
        if (f.size > MAIOR_ARQUIVO) throw new Error(`${f.name} tem mais de 50 MB. Exporte em PDF ou diminua a arte.`);
        const fd = new FormData();
        fd.append('arquivos[]', f);
        setArquivos((await chamarApi('POST', `/comunicacao-visual/api/orcamentos/${salvo.id}/arquivos`, fd)) as ArquivoTela[]);
      }
    } catch (e) {
      setErro(e instanceof Error ? e.message : 'Falha inesperada ao enviar o arquivo.');
    } finally {
      setEnviandoArquivo(false);
    }
  }

  async function removerArquivo(id: number) {
    if (!salvo) return;
    setErro(null);
    try {
      setArquivos((await chamarApi('DELETE', `/comunicacao-visual/api/orcamentos/${salvo.id}/arquivos/${id}`)) as ArquivoTela[]);
    } catch (e) {
      setErro(e instanceof Error ? e.message : 'Falha inesperada ao remover o arquivo.');
    }
  }

  // UC-JUNICA-39: descartar fecha o rascunho da Jana (rota da conversa) e esvazia a calculadora.
  async function descartarRascunho() {
    if (!rascunho) return;
    setErro(null);
    try {
      await chamarApi('POST', `/ia/unica/rascunhos/${rascunho.id}/descartar`);
      setRascunho(null);
      setItens([novoItem()]);
      setCliente(null);
      setConferido(null);
      window.history.replaceState(window.history.state, '', '/comunicacao-visual');
    } catch (e) {
      setErro(e instanceof Error ? e.message : 'Não deu para descartar agora.');
    }
  }

  // UC-JUNICA-34: descartar o que a Jana preencheu fecha o rascunho e volta o prazo e o desconto gravados.
  async function descartarPrazo() {
    if (!rascunhoDoPrazo) return;
    setErro(null);
    try {
      await chamarApi('POST', `/ia/unica/rascunhos/${rascunhoDoPrazo.id}/descartar`);
      if (!rascunhoDoPrazo.vencido) {
        setPrazo(orcamento?.data_prazo ?? '');
        if (rascunhoDoPrazo.desconto) setDesconto(orcamento?.desconto ?? 0);
        const pecas = rascunhoDoPrazo.itens ?? [];
        if (pecas.length > 0) {
          setItens((prev) =>
            prev.map((item, idx) =>
              pecas.filter((p) => p.posicao === idx + 1).reduce((i, p) => ({ ...i, [p.campo]: p.de }), item),
            ),
          );
        }
      }
      setRascunhoDoPrazo(null);
      setConferido(null);
    } catch (e) {
      setErro(e instanceof Error ? e.message : 'Não deu para descartar agora.');
    }
  }

  // UC-JUNICA-38: volta o prazo de antes do Salvar (só o prazo; o servidor confere tempo, pessoa e prazo de agora).
  async function desfazerOPrazo() {
    if (!desfazerPrazo || !salvo) return;
    setErro(null);
    try {
      const data = (await chamarApi('POST', `/comunicacao-visual/api/orcamentos/${salvo.id}/desfazer-jana`, {
        rascunho: desfazerPrazo.rascunho,
      })) as { data_prazo: string | null; message: string };
      setPrazo(data.data_prazo ?? '');
      setDesfeito(data.message);
    } catch (e) {
      setErro(e instanceof Error ? e.message : 'Não deu para desfazer agora.');
    } finally {
      setDesfazerPrazo(null);
    }
  }

  // Grava o orçamento: POST na 1ª vez, PUT no reaberto. O servidor recalcula tudo de novo e o
  // número fica o mesmo. A URL passa a ter ?orcamento={id}, então recarregar reabre o mesmo.
  // UC-CVSAL-13: a medida que parece centímetro já avisa no item; salvar pergunta uma vez, e não barra.
  const { pedir: perguntar, dialogo: perguntaAberta } = useConfirmarAcao();
  const medidaConfirmada = useRef('');
  function salvarPerguntando() {
    const estranhas = itens.filter(medidaEstranha).map((i) => `${NUM.format(i.largura_m)} × ${NUM.format(i.altura_m)} m`);
    const lista = estranhas.join(', ');
    if (lista === '' || medidaConfirmada.current === lista) return void salvarOrcamento();
    perguntar({
      titulo: 'Confira a medida', rotuloConfirmar: 'Está certa, salvar',
      descricao: `Este orçamento tem ${estranhas.length === 1 ? 'uma medida' : 'medidas'} fora do comum: ${lista}. Um metro e vinte se escreve 1,20.`,
      onConfirmar: () => { medidaConfirmada.current = lista; void salvarOrcamento(); },
    });
  }

  async function salvarOrcamento() {
    // UC-CVSAL-07: sem conferência na tela, "Salvar" confere primeiro (mesmo payload, mesmo
    // cálculo do servidor) e só grava se ela passou. A pessoa vê o total oficial e não precisa do
    // clique a mais em "Conferir" (atrito T4 da medição por tarefa, 2026-12-14).
    const visto = conferido ?? (await conferirNoServidor());
    if (!visto) return;
    const comRascunhoDaJana = !!salvo && !!rascunhoDoPrazo && !rascunhoDoPrazo.vencido;
    setSalvando(true);
    setErro(null);
    try {
      const data = (await chamarApi(
        salvo ? 'PUT' : 'POST',
        salvo ? `/comunicacao-visual/api/orcamentos/${salvo.id}` : '/comunicacao-visual/api/orcamentos',
        // UC-JUNICA-39: o 1º Salvar leva o id do rascunho da Jana, que o servidor fecha.
        // UC-JUNICA-36: e o total que a tela mostrou; se o servidor calcular outro, nada é gravado.
        // UC-JUNICA-34: no reaberto, o Salvar leva o rascunho do prazo da Jana (não vencido), que o servidor fecha.
        !salvo && rascunho
          ? { ...montarPayload(), rascunho: rascunho.id, total_mostrado: visto.total }
          : salvo && rascunhoDoPrazo && comRascunhoDaJana
            ? { ...montarPayload(), rascunho: rascunhoDoPrazo.id, total_mostrado: visto.total }
            : montarPayload(),
      )) as { id: number; numero: string; status: string; desfazer?: DesfazerPrazo };
      setSalvo({ id: data.id, numero: data.numero, status: data.status });
      setDesfazerPrazo(data.desfazer ?? null);
      setDesfeito(null);
      setRascunho(null);
      if (rascunhoDoPrazo && !rascunhoDoPrazo.vencido) setRascunhoDoPrazo(null);
      setAlterado(false);
      // UC-CVACE-04: salvar fecha o link aberto no servidor; o antigo não pode continuar na tela.
      setLinkCliente(null);
      setLinkCopiado(false);
      window.history.replaceState(window.history.state, '', `/comunicacao-visual?orcamento=${data.id}`);
      router.reload({ only: ['recentes'] });
    } catch (e) {
      // UC-JUNICA-36: o valor mudou entre mostrar e salvar; a tela passa a mostrar o novo cálculo.
      if (e instanceof ErroDaApi && e.status === 409 && e.dados?.recalculado) {
        setConferido(e.dados.recalculado as ServerResult);
      } else if (e instanceof ErroDaApi && e.status === 409 && comRascunhoDaJana && salvo) {
        // UC-JUNICA-37: um colega salvou depois que a Jana preencheu (ou o rascunho fechou). Nada foi
        // gravado; a tela reabre o orçamento como está gravado agora, com o rascunho vencido.
        router.visit(`/comunicacao-visual?orcamento=${salvo.id}`, { preserveScroll: true });
      }
      setErro(e instanceof Error ? e.message : 'Falha inesperada ao salvar o orçamento.');
    } finally {
      setSalvando(false);
    }
  }

  const semCatalogo = materiais.length === 0;
  const editavel = !salvo || EDITAVEIS.includes(salvo.status);
  // Salvar sempre passa pela conferência (protótipo: orçamento salvo com número errado vira
  // retrabalho). Sem conferência na tela, o próprio "Salvar" confere antes (UC-CVSAL-07).
  const podeSalvar = podeCriar && editavel && temItemValido && !conferindo && (!salvo || alterado);
  // Aprovar só o que está gravado igual à tela: mudança não salva não pode virar OS.
  // `aprovado` sem OS (gravado antes desta tela) também aprova: o servidor cria a OS que falta.
  const podeAprovar =
    podeCriar && !!salvo && APROVAVEIS.includes(salvo.status) && !alterado && !osCriada;

  // UC-CVOS-12: o que segura a aprovação aparece antes do clique. A lista traz o estado de agora; o reaberto, o de quando abriu.
  const naLista = recentes?.find((o) => o.id === salvo?.id);
  const aprovacoes = naLista ? { faltam: naLista.faltam_aprovar ?? [], feitas: naLista.aprovaram ?? [] } : (salvo?.id === orcamento?.id && orcamento?.aprovacoes) || { faltam: [], feitas: [] };
  const seguraEnvio = faltaAprovar(aprovacoes.faltam, aprovacoes.feitas);
  const seguraAprovar = seguraEnvio ?? (cliente ? null : 'Escolha o cliente e salve antes de criar a OS');

  return (
    <>
      <Head title="Comunicação Visual — Orçamento por m²" />
      {perguntaAberta}

      {/* Header canon (ADR 0189/0190): traz o próprio padding, por isso fica FORA do bloco p-6. */}
      <div data-contract="cabecalho">
      <PageHeader
        leading={<Printer className="h-5 w-5 text-primary" aria-hidden="true" />}
        title="Comunicação Visual"
        subtitle={`Orçamento por m² pra ${bizName} — banner, lona, adesivo, fachada. Calcule na hora, sem abrir o Excel.`}
        below={<ModuleTabs modulo="Comunicação Visual" />}
      />
      </div>

      <div className="space-y-6 p-6">

        {/* Calculadora — o valor real da tela */}
        <Card data-contract="calculadora">
          <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-2">
            <CardTitle className="flex flex-wrap items-center gap-2">
              <Calculator className="h-4 w-4 text-primary" />
              Calculadora de m²
              {salvo && (
                <Inline asChild gap={1}>
                  <span data-contract="orcamento-aberto" className="text-sm font-normal text-muted-foreground">
                    · <span className="font-mono text-foreground">{salvo.numero}</span>
                    <Badge variant="outline">{STATUS_LABEL[salvo.status] ?? salvo.status}</Badge>
                  </span>
                </Inline>
              )}
            </CardTitle>
            <Inline>
              {salvo && (
                <Button type="button" variant="ghost" size="sm" asChild>
                  <Link href="/comunicacao-visual">Novo orçamento</Link>
                </Button>
              )}
              <Button type="button" variant="outline" size="sm" onClick={addItem} disabled={!editavel}>
                <Plus className="mr-1 h-4 w-4" /> Adicionar peça
              </Button>
            </Inline>
          </CardHeader>

          <CardContent className="space-y-3">
            {orcamento?.altera_os && editavel && (
              <p data-contract="versao-nova" className="rounded-md border border-primary/30 bg-primary/5 px-3 py-2 text-sm">
                Versão {orcamento.altera_os.versao} do pedido da {comPrefixo(orcamento.altera_os.numero)}. A OS só muda quando esta versão for aprovada; peça nova ou maior leva a OS de volta para a produção.
              </p>
            )}
            {rascunho && !salvo && (
              <div data-contract="rascunho-jana" className="space-y-2 rounded-md border border-primary/30 bg-primary/5 px-3 py-2 text-sm">
                <p className="font-medium">A Jana preencheu este orçamento, falta você conferir e salvar</p>
                {rascunho.motivo && <p className="text-muted-foreground">{rascunho.motivo}</p>}
                <p className="text-muted-foreground">
                  Nada foi gravado. O preço por m² é o do cadastro; confira as peças e toque em Salvar orçamento.
                </p>
                <Button type="button" variant="outline" size="sm" onClick={descartarRascunho}>
                  Descartar
                </Button>
              </div>
            )}

            {rascunhoDoPrazo && salvo && editavel && (
              <div data-contract="rascunho-prazo-jana" className="space-y-2 rounded-md border border-primary/30 bg-primary/5 px-3 py-2 text-sm">
                {rascunhoDoPrazo.vencido ? (
                  <>
                    {rascunhoDoPrazo.desconto ? (
                      <>
                        <p className="font-medium">O orçamento mudou depois que a Jana preencheu</p>
                        <p className="text-muted-foreground">
                          A Jana tinha sugerido o desconto de {BRL.format(rascunhoDoPrazo.desconto.para)}, mas o orçamento gravado já é
                          outro. Nada foi trocado.
                        </p>
                      </>
                    ) : (rascunhoDoPrazo.itens ?? []).length > 0 ? (
                      <>
                        <p className="font-medium">O orçamento mudou depois que a Jana preencheu</p>
                        <p className="text-muted-foreground">
                          A Jana tinha sugerido mudar as peças, mas as peças gravadas já são outras. Nada foi trocado.
                        </p>
                      </>
                    ) : (
                      <>
                        <p className="font-medium">O prazo mudou depois que a Jana preencheu</p>
                        <p className="text-muted-foreground">
                          A Jana tinha sugerido {rascunhoDoPrazo.para_rotulo}, mas o prazo gravado já é outro. Nada foi trocado.
                        </p>
                      </>
                    )}
                  </>
                ) : (
                  <>
                    {rascunhoDoPrazo.para_rotulo && (
                      <p className="font-medium">
                        A Jana preencheu o prazo: de {rascunhoDoPrazo.de ? rascunhoDoPrazo.de.split('-').reverse().join('/') : 'sem prazo'} para{' '}
                        {rascunhoDoPrazo.para_rotulo}
                      </p>
                    )}
                    {rascunhoDoPrazo.desconto && (
                      <div data-contract="rascunho-desconto-jana">
                        <p className="font-medium">
                          A Jana preencheu o desconto: de {BRL.format(rascunhoDoPrazo.desconto.de)} para {BRL.format(rascunhoDoPrazo.desconto.para)}
                        </p>
                        <p>
                          O total vai de {BRL.format(orcamento?.total ?? 0)} para {BRL.format(conferido?.total ?? totalLocal)}.
                        </p>
                        <p className="text-muted-foreground">Depois de salvo, o desconto não volta pelo Desfazer.</p>
                      </div>
                    )}
                    {(rascunhoDoPrazo.itens ?? []).length > 0 && (
                      <div data-contract="rascunho-pecas-jana">
                        {(rascunhoDoPrazo.itens ?? []).map((p) => (
                          <p key={`${p.posicao}-${p.campo}`} className="font-medium">
                            A Jana preencheu a {NOME_DA_MEDIDA[p.campo]} da peça {p.posicao}
                            {orcamento?.itens[p.posicao - 1]?.descricao ? ` (${orcamento.itens[p.posicao - 1]?.descricao})` : ''}: de{' '}
                            {rotuloDaMedida(p.campo, p.de)} para {rotuloDaMedida(p.campo, p.para)}
                          </p>
                        ))}
                        <p>
                          O total vai de {BRL.format(orcamento?.total ?? 0)} para {BRL.format(conferido?.total ?? totalLocal)}.
                        </p>
                        <p className="text-muted-foreground">Depois de salvo, a mudança nas peças não volta pelo Desfazer.</p>
                      </div>
                    )}
                    {rascunhoDoPrazo.motivo && <p className="text-muted-foreground">{rascunhoDoPrazo.motivo}</p>}
                    <p className="text-muted-foreground">Nada foi gravado. Confira e toque em Salvar orçamento.</p>
                  </>
                )}
                <Button type="button" variant="outline" size="sm" onClick={descartarPrazo}>
                  Descartar
                </Button>
              </div>
            )}

            {desfazerPrazo && salvo && (
              <Inline wrap gap={2} data-contract="desfazer-prazo-jana" className="rounded-md border border-primary/30 bg-primary/5 px-3 py-2 text-sm">
                <p className="flex-1">
                  Prazo salvo. Dá para voltar atrás até{' '}
                  {new Date(desfazerPrazo.ate).toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' })}.
                </p>
                <Button type="button" variant="outline" size="sm" onClick={desfazerOPrazo}>
                  {desfazerPrazo.rotulo}
                </Button>
              </Inline>
            )}

            {desfeito && (
              <div data-contract="prazo-desfeito-jana" role="status" className="rounded-md border border-border bg-muted px-3 py-2 text-sm">
                {desfeito}
              </div>
            )}

            {orcamentoAusente && (
              <div className="rounded-md border border-destructive/30 bg-destructive/10 px-3 py-2 text-sm text-destructive">
                Não achei esse orçamento nesta empresa. A calculadora abriu vazia.
              </div>
            )}

            {orcamento?.quem_pediu && salvo?.id === orcamento.id && (
              <QuemPediuPelaInternet quem={orcamento.quem_pediu} numero={salvo.numero} empresa={bizName} semCliente={editavel && podeCriar && cliente === null}
                usar={(c) => setClienteDeFora({ id: c.id, text: c.nome, mobile: c.celular })} />
            )}

            <div className="max-w-md space-y-1">
              <Label className="text-xs">Cliente</Label>
              {editavel ? (
                <CustomerSearchAutocomplete
                  defaultName={cliente?.nome ?? ''}
                  placeholder="Buscar cliente por nome, CPF/CNPJ ou telefone…"
                  forcedValue={clienteDeFora}
                  onSelect={(c) => escolherCliente(c)}
                  onClear={() => escolherCliente(null)}
                />
              ) : (
                <p className="text-sm">{cliente?.nome ?? 'Sem cliente'}</p>
              )}
              {cliente && !numeroWhatsApp(cliente.celular) && (
                <p className="text-xs text-muted-foreground">
                  {cliente.nome} não tem celular no cadastro: o WhatsApp abre sem número e você escolhe o contato.
                </p>
              )}
            </div>

            <div className="max-w-xs space-y-1">
              <Label htmlFor="cv-prazo" className="text-xs">
                Prazo de entrega prometido
              </Label>
              {editavel ? (
                <Input
                  id="cv-prazo"
                  type="date"
                  value={prazo}
                  onChange={(e) => {
                    setPrazo(e.target.value);
                    setAlterado(true);
                  }}
                />
              ) : (
                <p className="text-sm">{prazo ? prazo.split('-').reverse().join('/') : 'Sem prazo'}</p>
              )}
              <p className="text-xs text-muted-foreground">Vai para a OS quando o cliente aceitar. Não muda o valor.</p>
            </div>

            {salvo && !editavel && (
              <div className="rounded-md border border-border bg-muted/40 px-3 py-2 text-sm text-muted-foreground">
                O {salvo.numero} está {(STATUS_LABEL[salvo.status] ?? salvo.status).toLowerCase()} e não muda mais.
                Dá pra conferir as contas; para outro preço, comece um orçamento novo.
              </div>
            )}

            {semCatalogo && (
              <div className="rounded-md border border-border bg-muted/40 px-3 py-2 text-sm text-muted-foreground">
                Você ainda não tem materiais cadastrados. Pode digitar o preço por m² na mão
                em cada peça — quando cadastrar o catálogo, ele aparece aqui pra escolher.
              </div>
            )}

            {funcoes?.ler_pedido && editavel && <LerPedido receber={receberPedido} ouvir={fotos.medir} />}
            {regrasDePreco && editavel && <MontarModelo modelos={regrasDePreco.modelos} montar={montarModelo} />}
            {fotos.medir && editavel && (
              <MedirPelaFoto onUsar={(m, area) => {
                // A peça vazia recebe a estimativa; se todas já têm nome, entra uma nova. Mexer na medida tira o aviso.
                const p = { descricao: area, largura_m: m.largura_m, altura_m: m.altura_m, medida_estimada: true };
                setItens((l) => (l.some((i) => i.descricao === '') ? l.map((i, n) => (n === l.findIndex((x) => x.descricao === '') ? { ...i, ...p } : i)) : [...l, { ...novoItem(), ...p }]));
                mexeu();
              }} />
            )}
            {fotos.simular && <details className="text-sm"><summary className="cursor-pointer font-medium">Simular a arte na foto da fachada</summary><div className="mt-3"><SimularNaFoto /></div></details>}

            {/* Cabeçalho das colunas (>= md) */}
            <div aria-hidden="true" className="hidden gap-2 px-1 text-[11px] font-semibold uppercase tracking-wide text-muted-foreground md:grid md:grid-cols-12">
              <span className="md:col-span-3">Material</span>
              <span className="md:col-span-2">Descrição</span>
              <span className="md:col-span-1">Larg. (m)</span>
              <span className="md:col-span-1">Alt. (m)</span>
              <span className="md:col-span-1">Qtd</span>
              <span className="md:col-span-1">{itens.some(semMedida) ? 'Preço' : 'R$/m²'}</span>
              <span className="md:col-span-1 text-right">m²</span>
              <span className="pr-10 text-right md:col-span-2">Subtotal</span>
            </div>

            {itens.map((item, idx) => {
              const area = areaDe(item);
              // US-COMVIS-032: com regras de preço, vale a conta do servidor assim que ela chega.
              const subtotal = gravado?.itens[idx]?.subtotal ?? conferido?.itens[idx]?.subtotal ?? subtotalDe(item, regrasDePreco?.regras, materialDe(item));
              const doServidor = conferido?.margem ? conferido.itens[idx] : undefined;
              const cobranca = conferido?.itens[idx];
              // Orçamento reaberto: sem isto a tela mostra 4,2 m² × 180 = 831,60 e não diz de onde veio a diferença. Só quando a conta de hoje dá o valor gravado.
              const cobradaNaPrevia = areaCobradaDe(item, materialDe(item));
              const explicaPrevia = !cobranca && cobradaNaPrevia - areaDe(item) >= 0.0005 && Math.abs(arred(cobradaNaPrevia * item.preco_unitario_m2, 2) - subtotal) < 0.005;
              const paraEscolher = acabamentos.filter((c) => !item.acabamentos.some((a) => a.acabamento_id === c.id));
              return (
                <div
                  key={item.id}
                  className="grid grid-cols-2 items-end gap-2 rounded-md border border-border bg-muted/30 p-3 md:grid-cols-12"
                >
                  {/* Material */}
                  <div className="col-span-2 md:col-span-3">
                    <Label className="text-xs md:hidden!">Material</Label>
                    {/* eslint-disable-next-line no-restricted-syntax -- select nativo: linha de grid densa multi-item (calculadora m²), estilizado com tokens DS; migração p/ <Select> shadcn é Wave 2 */}
                    <select
                      className="h-7.5 w-full text-ellipsis rounded-md border border-input bg-background px-2 text-xs focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:cursor-not-allowed disabled:opacity-50"
                      value={item.material_id ?? ''}
                      onChange={(e) =>
                        escolherMaterial(item.id, e.target.value ? Number(e.target.value) : null)
                      }
                      disabled={semCatalogo}
                      aria-label="Material"
                    >
                      <option value="">{semCatalogo ? 'Sem catálogo' : 'Preço avulso'}</option>
                      {materiais.map((m) => (
                        <option key={m.id} value={m.id}>
                          {m.nome} · {BRL.format(m.preco_venda_m2)}/m²
                        </option>
                      ))}
                    </select>
                  </div>

                  {/* Descrição */}
                  <div className="col-span-2 md:col-span-2">
                    <Label htmlFor={`desc-${item.id}`} className="text-xs md:hidden!">Descrição</Label>
                    <Input
                      id={`desc-${item.id}`}
                      aria-label="Descrição da peça"
                      value={item.descricao}
                      onChange={(e) => patchItem(item.id, { descricao: e.target.value })}
                      placeholder="Ex: Banner fachada loja"
                    />
                  </div>

                  {/* Largura */}
                  <div className="md:col-span-1">
                    <Label htmlFor={`larg-${item.id}`} className="text-xs md:hidden!">Largura (m)</Label>
                    <CampoNumerico
                      id={`larg-${item.id}`}
                      aria-label="Largura em metros"
                      formato="medida"
                      value={item.largura_m}
                      onChange={(n) => patchItem(item.id, { largura_m: Math.max(0, n), medida_estimada: false })}
                    />
                  </div>

                  {/* Altura */}
                  <div className="md:col-span-1">
                    <Label htmlFor={`alt-${item.id}`} className="text-xs md:hidden!">Altura (m)</Label>
                    <CampoNumerico
                      id={`alt-${item.id}`}
                      aria-label="Altura em metros"
                      formato="medida"
                      value={item.altura_m}
                      onChange={(n) => patchItem(item.id, { altura_m: Math.max(0, n), medida_estimada: false })}
                    />
                  </div>

                  {/* Quantidade */}
                  <div className="md:col-span-1">
                    <Label htmlFor={`qtd-${item.id}`} className="text-xs md:hidden!">Qtd</Label>
                    <CampoNumerico
                      id={`qtd-${item.id}`}
                      aria-label="Quantidade de peças"
                      formato="inteiro"
                      value={item.quantidade}
                      onChange={(n) => patchItem(item.id, { quantidade: Math.max(1, Math.round(n)) })}
                    />
                  </div>

                  {/* Preço/m² */}
                  <div className="md:col-span-1">
                    <Label htmlFor={`preco-${item.id}`} className="text-xs md:hidden!">{semMedida(item) ? 'Preço por unidade' : 'Preço por m²'}</Label>
                    {item.regra_peca_id ? (
                      <Input id={`preco-${item.id}`} aria-label="Preço por metro quadrado" disabled value="" placeholder="por peça" readOnly />
                    ) : (
                      <CampoNumerico
                        id={`preco-${item.id}`}
                        aria-label="Preço por metro quadrado"
                        aria-invalid={algumOk && !itemOk(item) ? true : undefined}
                        value={item.preco_unitario_m2}
                        onChange={(n) =>
                          patchItem(item.id, { preco_unitario_m2: Math.max(0, n), ...(regrasDePreco ? { preco_automatico: false } : {}) })
                        }
                      />
                    )}
                  </div>

                  {/* m² calculado */}
                  <div className="text-right md:col-span-1">
                    <Label className="text-xs text-muted-foreground md:hidden!">Área</Label>
                    <p className="text-sm font-medium tabular-nums text-foreground md:pb-2">
                      {item.regra_peca_id ? 'por peça' : semMedida(item) ? 'por unidade' : `${NUM.format(area)} m²`}
                    </p>
                  </div>

                  {/* Subtotal + remover */}
                  <div className="flex items-center justify-end gap-1 md:col-span-2">
                    <div className="text-right">
                      <Label className="text-xs text-muted-foreground md:hidden!">Subtotal</Label>
                      <p className="text-sm font-semibold tabular-nums text-foreground">
                        {BRL.format(subtotal)}
                      </p>
                    </div>
                    <Button
                      type="button"
                      variant="ghost"
                      size="icon"
                      onClick={() => removeItem(item.id)}
                      disabled={itens.length === 1}
                      aria-label="Remover peça"
                      className="text-muted-foreground hover:text-destructive"
                    >
                      <Trash2 className="h-4 w-4" />
                    </Button>
                  </div>

                  {editavel && !conferido?.avisos?.length && medidaEstranha(item) && (
                    <p role="status" data-contract="medida-estranha" className="col-span-2 text-xs text-warning-fg md:col-span-12">
                      {NUM.format(item.largura_m)} × {NUM.format(item.altura_m)} metros: confira a medida. Um metro e vinte se escreve 1,20.
                    </p>
                  )}
                  {semMedida(item) && <p className="col-span-2 text-xs text-muted-foreground md:col-span-12" data-contract="sem-medida">Serviço cobrado por unidade: {BRL.format(item.preco_unitario_m2)} cada. Digite largura e altura só se for cobrar por m².</p>}
                  {item.medida_estimada && <p className="col-span-2 text-xs text-warning-fg md:col-span-12" data-contract="medida-estimada">Medida estimada pela foto: falta medir no local.</p>}
                  {funcoes?.preco_parecido && editavel && (
                    <div className="col-span-2 md:col-span-12"><PrecoParecido materialId={item.material_id} area={item.largura_m * item.altura_m} /></div>
                  )}
                  {regrasDePreco && (
                    <RegrasNaPeca id={item.id} peca={item} porUnidade={semMedida(item)} temMaterial={item.material_id !== null} regras={regrasDePreco} conta={cobranca} editavel={editavel} mudar={(p) => patchItem(item.id, p)} />
                  )}

                  {/* UC-FLX-03: custo e margem da peça, do servidor (mesma regra que o orçamento grava) */}
                  {doServidor && (
                    <p data-contract="margem-item" className="col-span-2 text-xs text-muted-foreground md:col-span-12 md:text-right">
                      {doServidor.custo == null ? (
                        `Sem custo cadastrado para ${doServidor.regra_peca_id ? 'esta peça, em Regras de preço' : 'este material'}: a margem desta peça não aparece.`
                      ) : (
                        <>
                          Custo <span className="tabular-nums text-foreground">{BRL.format(doServidor.custo)}</span>
                          {' · '}Margem{' '}
                          <span className={`tabular-nums font-medium ${(doServidor.margem ?? 0) < 0 ? 'text-destructive' : 'text-foreground'}`}>
                            {BRL.format(doServidor.margem ?? 0)}
                            {doServidor.margem_pct != null && ` (${PCT.format(doServidor.margem_pct)}%)`}
                          </span>
                        </>
                      )}
                    </p>
                  )}

                  {/* UC-CVACB-01: acabamentos da peça, do catálogo da empresa (ilhós, bainha, solda...) */}
                  {(editavel || item.acabamentos.length > 0) && (
                    <div data-contract="acabamentos-item" className="col-span-2 space-y-1 md:col-span-12">
                      <Inline wrap gap={2}>
                        <span className="text-xs font-medium text-muted-foreground">Acabamentos</span>
                        {item.acabamentos.map((a) => {
                          const acab = acabamentos.find((c) => c.id === a.acabamento_id);
                          if (!acab) {
                            return (
                              <Inline asChild key={a.acabamento_id} gap={1}>
                                <span className="rounded-md border border-destructive/30 bg-destructive/10 px-2 py-1 text-xs text-destructive">
                                  Acabamento fora do catálogo ativo
                                  {editavel && (
                                    <Button
                                      type="button"
                                      variant="ghost"
                                      size="icon"
                                      className="h-5 w-5"
                                      aria-label="Tirar acabamento fora do catálogo"
                                      onClick={() => removeAcabamento(item.id, a.acabamento_id)}
                                    >
                                      <X className="h-3 w-3" />
                                    </Button>
                                  )}
                                </span>
                              </Inline>
                            );
                          }
                          const base = baseDoAcabamento(item, a, acab);
                          const agora = editavel ? naoBateMais(item, a, acab) : null;
                          const medeVolta = acab.tipo === 'm_linear';
                          return (
                            <Inline asChild wrap key={a.acabamento_id} gap={1}>
                              <span className="rounded-md border border-border bg-background px-2 py-1 text-xs">
                                <span className="font-medium text-foreground">{acab.nome}</span>
                                {(medeVolta || acab.tipo === 'unitario') && (
                                  <CampoNumerico
                                    aria-label={`${medeVolta ? 'Metros' : 'Quantidade'} de ${acab.nome}`}
                                    formato={medeVolta ? 'medida' : 'inteiro'}
                                    className="h-7 w-20! text-xs"
                                    disabled={!editavel}
                                    value={base}
                                    title={medeVolta ? 'Vazio = a volta da peça × quantidade' : ehIlhos(acab) ? 'Vazio = 1 a cada 50 cm na volta da peça' : 'Vazio = uma por peça'}
                                    onChange={(n) => numeroDoAcabamento(item.id, acab, medeVolta ? n : Math.round(n))}
                                  />
                                )}
                                <span className="whitespace-nowrap tabular-nums text-muted-foreground">
                                  {acab.tipo === 'm_linear' && 'm × '}
                                  {acab.tipo === 'unitario' && 'un. × '}
                                  {acab.tipo === 'm2' && `${NUM.format(base)} m² × `}
                                  {BRL.format(acab.preco)}
                                  {UNIDADE_ACAB[acab.tipo]}
                                  {' = '}
                                  <span className="text-foreground">{BRL.format(arred(base * arred(acab.preco, 2), 2))}</span>
                                </span>
                                {editavel && (
                                  <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    className="h-5 w-5 text-muted-foreground hover:text-destructive"
                                    aria-label={`Tirar ${acab.nome}`}
                                    onClick={() => removeAcabamento(item.id, a.acabamento_id)}
                                  >
                                    <X className="h-3 w-3" />
                                  </Button>
                                )}
                                {ehIlhos(acab) && a.quantidade === undefined && <span className="text-muted-foreground">1 a cada 50 cm</span>}
                                {agora !== null && (
                                  <Inline asChild wrap gap={1}>
                                    <span role="status" data-contract="acabamento-nao-bate" className="basis-full text-warning-fg">
                                      A peça mudou e {NUM.format(base)} {medeVolta ? 'm' : 'un.'} ficou da medida antiga.
                                      <Button type="button" variant="outline" size="sm" onClick={() => numeroDoAcabamento(item.id, acab, agora)}>Usar {NUM.format(agora)}</Button>
                                      <Button type="button" variant="ghost" size="sm" onClick={() => numeroDoAcabamento(item.id, acab, base)}>Manter {NUM.format(base)}</Button>
                                    </span>
                                  </Inline>
                                )}
                              </span>
                            </Inline>
                          );
                        })}
                        {editavel && paraEscolher.length > 0 && (
                          // eslint-disable-next-line no-restricted-syntax -- select nativo: mesma linha densa da calculadora m² (ver o select de Material acima); migração p/ <Select> shadcn é Wave 2
                          <select
                            className="h-7 rounded-md border border-input bg-background px-2 text-xs focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                            value=""
                            aria-label="Adicionar acabamento à peça"
                            onChange={(e) => {
                              if (e.target.value) addAcabamento(item.id, Number(e.target.value));
                            }}
                          >
                            <option value="">+ Acabamento</option>
                            {paraEscolher.map((c) => (
                              <option key={c.id} value={c.id}>
                                {c.nome} · {BRL.format(c.preco)}
                                {UNIDADE_ACAB[c.tipo]}
                              </option>
                            ))}
                          </select>
                        )}
                        {editavel && acabamentos.length === 0 && (
                          <span className="text-xs text-muted-foreground">
                            Nenhum acabamento cadastrado.{' '}
                            <Link href="/comunicacao-visual/materiais" className="text-primary underline-offset-2 hover:underline">
                              Cadastre ilhós, bainha e solda em Materiais
                            </Link>
                            .
                          </span>
                        )}
                      </Inline>
                    </div>
                  )}

                  {explicaPrevia && (
                    <p data-contract="cobranca-previa" className="col-span-2 text-xs text-muted-foreground md:col-span-12 md:text-right">
                      Cobrado por <span className="tabular-nums text-foreground">{NUM.format(cobradaNaPrevia)} m²</span> ({porQueCobraMais(item, materialDe(item))})
                    </p>
                  )}
                  {/* US-COMVIS-001: o que o servidor cobra a mais que a prévia (mínimo, perda, emenda) */}
                  {cobranca &&
                    ((cobranca.area_cobrada_m2 != null && Math.abs(cobranca.area_cobrada_m2 - cobranca.area_m2) >= 0.0005) ||
                      (cobranca.acabamentos?.length ?? 0) > 0) && (
                      <p data-contract="cobranca-item" className="col-span-2 text-xs text-muted-foreground md:col-span-12 md:text-right">
                        {cobranca.area_cobrada_m2 != null && Math.abs(cobranca.area_cobrada_m2 - cobranca.area_m2) >= 0.0005 && (
                          <>
                            Cobrado por <span className="tabular-nums text-foreground">{NUM.format(cobranca.area_cobrada_m2)} m²</span>{' '}
                            ({porQueCobraMais(item, materialDe(item))}){(cobranca.acabamentos?.length ?? 0) > 0 && ' · '}
                          </>
                        )}
                        {(cobranca.acabamentos?.length ?? 0) > 0 && (
                          <>
                            {cobranca.acabamentos!.map((a) => `${a.nome} ${BRL.format(a.valor)}`).join(' · ')}
                          </>
                        )}
                      </p>
                    )}
                </div>
              );
            })}

            {regrasDePreco && (
              <RegrasDoOrcamento regras={regrasDePreco} urgencia={urgencia} setUrgencia={(v) => { setUrgencia(v); mexeu(); }} instalacao={componentes}
                setInstalacao={(c) => { setComponentes(c); mexeu(); }} linhas={conferido?.instalacao?.linhas ?? []} editavel={editavel} />
            )}
            {comPorConta && (
              <Stack gap={1} data-contract="por-conta-do-cliente">
                <Label htmlFor="cv-por-conta" className="text-xs">Fica por conta do cliente</Label>
                <Textarea id="cv-por-conta" rows={2} maxLength={1000} disabled={!editavel} placeholder="Ponto de energia, andaime, licença da prefeitura" value={porConta} onChange={(e) => { setPorConta(e.target.value); setAlterado(true); }} />
              </Stack>
            )}
            {(conferido?.avisos?.length ?? 0) > 0 && (
              <p role="status" className="rounded-md border border-warning/30 bg-warning-soft px-3 py-2 text-sm text-warning-fg">{conferido!.avisos!.join(' ')}</p>
            )}

            {/* Ajustes gerais — UC-CVACB-02: instalação e entrega com campo próprio */}
            <div data-contract="ajustes" className="grid grid-cols-1 gap-3 pt-1 sm:grid-cols-2 lg:grid-cols-4">
              {(
                [
                  ['cv-instalacao', 'Instalação (R$)', instalacao, setInstalacao],
                  ['cv-entrega', 'Entrega (R$)', entrega, setEntrega],
                  ['extras', 'Outros acréscimos (R$)', extras, setExtras],
                  ['desconto', 'Desconto (R$)', desconto, setDesconto],
                ] as const
              ).map(([id, rotulo, valor, definir]) => (
                <div key={id}>
                  <Label htmlFor={id} className="text-xs">
                    {rotulo}
                  </Label>
                  <CampoNumerico
                    id={id}
                    value={valor}
                    disabled={!editavel || (id === 'cv-instalacao' && porComponente)}
                    onChange={(n) => {
                      definir(Math.max(0, n));
                      mexeu();
                    }}
                  />
                </div>
              ))}
            </div>

            {/* Arquivos do orçamento (UC-FLX-01) — a arte vai para a OS junto com as peças */}
            <div data-contract="arquivos" className="space-y-2 rounded-md border border-dashed border-border p-3">
              <Inline wrap justify="between">
                <Inline asChild>
                  <span className="text-sm font-medium text-foreground">
                    <Paperclip className="h-4 w-4 text-primary" aria-hidden="true" />
                    Arquivos do orçamento
                  </span>
                </Inline>
                {salvo && podeCriar && !osCriada && APROVAVEIS.includes(salvo.status) && (
                  <label className="inline-flex cursor-pointer items-center gap-1 rounded-md border border-input bg-background px-3 py-1.5 text-sm hover:bg-muted focus-within:ring-2 focus-within:ring-ring">
                    <Plus className="h-4 w-4" aria-hidden="true" />
                    {enviandoArquivo ? 'Enviando…' : 'Anexar arquivo'}
                    <input
                      type="file"
                      multiple
                      accept={EXTENSOES_ARQUIVO}
                      className="sr-only"
                      disabled={enviandoArquivo}
                      onChange={(e) => {
                        void enviarArquivos(e.target.files);
                        e.target.value = '';
                      }}
                    />
                  </label>
                )}
              </Inline>
              {!salvo ? (
                <p className="text-xs text-muted-foreground">
                  Salve o orçamento para anexar a arte ou a foto do local. Ao aprovar, os arquivos vão para a OS.
                </p>
              ) : arquivos.length === 0 ? (
                <p className="text-xs text-muted-foreground">
                  Nenhum arquivo. PDF, imagem, AI, EPS, CDR, TIF ou PSD, até 50 MB cada.
                </p>
              ) : (
                <ul className="space-y-1">
                  {arquivos.map((a) => (
                    <Inline asChild key={a.id}>
                    <li className="text-sm">
                      <a href={a.url} target="_blank" rel="noreferrer" className="truncate text-primary underline-offset-2 hover:underline">
                        {a.nome}
                      </a>
                      {podeCriar && !osCriada && (
                        <Button
                          type="button"
                          variant="ghost"
                          size="icon"
                          className="ml-auto h-7 w-7 text-muted-foreground hover:text-destructive"
                          aria-label={`Remover ${a.nome}`}
                          onClick={() => void removerArquivo(a.id)}
                        >
                          <X className="h-4 w-4" />
                        </Button>
                      )}
                    </li>
                    </Inline>
                  ))}
                </ul>
              )}
              {osCriada && arquivos.length > 0 && (
                <p className="text-xs text-muted-foreground">Estes arquivos foram para a {comPrefixo(osCriada.numero)}.</p>
              )}
            </div>

            {erro && (
              <div className="rounded-md border border-destructive/30 bg-destructive/10 px-3 py-2 text-sm text-destructive">
                {erro}
              </div>
            )}

            {/* Total + ação */}
            <div data-contract="total" className="flex flex-col gap-3 border-t border-border pt-4">
              <div className="space-y-1">
                <dl data-contract="total-linhas" className="space-y-0.5 text-sm text-muted-foreground">
                  {(
                    [
                      ['Subtotal das peças', gravado?.subtotal ?? daConta?.subtotal ?? subtotalLocal],
                      [regrasDePreco ? 'Acabamentos e regras' : 'Acabamentos', gravado?.total_acabamentos ?? daConta?.acabamentos ?? acabamentosLocal],
                      ['Instalação', arred(Math.max(0, instalacao), 2)],
                      ['Entrega', arred(Math.max(0, entrega), 2)],
                      ['Outros acréscimos', arred(Math.max(0, extras), 2)],
                      ['Desconto', -arred(Math.max(0, desconto), 2)],
                    ] as const
                  )
                    .filter(([rotulo, v]) => rotulo === 'Subtotal das peças' || v !== 0)
                    .map(([rotulo, v]) => (
                      <div key={rotulo} className="flex items-baseline gap-2">
                        <dt>{rotulo}</dt>
                        <dd className="tabular-nums">{BRL.format(v)}</dd>
                      </div>
                    ))}
                </dl>
                <div className="flex items-baseline gap-2">
                  <span className="text-sm text-muted-foreground">{gravado ? 'Total do orçamento' : 'Total estimado'}</span>
                  <span className="text-2xl font-semibold tabular-nums text-foreground">
                    {BRL.format(totalVisto)}
                  </span>
                </div>
                {conferido?.margem && (
                  <p data-contract="margem" className="text-xs text-muted-foreground">
                    {conferido.margem.margem == null ? (
                      `Custo cadastrado em ${conferido.margem.itens_com_custo} de ${conferido.margem.itens} ${conferido.margem.itens === 1 ? 'peça' : 'peças'} — a margem do orçamento aparece quando todas tiverem custo.`
                    ) : (
                      <>
                        Custo das peças <span className="tabular-nums text-foreground">{BRL.format(conferido.margem.custo ?? 0)}</span>
                        {' · '}Margem{' '}
                        <span className={`tabular-nums font-semibold ${conferido.margem.margem < 0 ? 'text-destructive' : 'text-foreground'}`}>
                          {BRL.format(conferido.margem.margem)}
                          {conferido.margem.margem_pct != null && ` (${PCT.format(conferido.margem.margem_pct)}%)`}
                        </span>
                        <span> sobre as peças menos o desconto; acabamentos, instalação, entrega e outros acréscimos ficam fora.</span>
                      </>
                    )}
                  </p>
                )}
                {totalLocal < 0 && (
                  <p className="text-xs text-destructive">
                    O desconto está maior que o valor do orçamento — o total fica negativo.
                  </p>
                )}
                {osCriada && (
                  <Inline asChild wrap gap={2}>
                    <p data-contract="os-criada" className="text-sm">
                      <Badge className="bg-success-soft text-success-fg border-success/20">
                        Aprovado · {comPrefixo(osCriada.numero)} {daVersao ? `atualizada com a versão ${daVersao}` : 'criada'}
                      </Badge>
                      <span className="text-muted-foreground">{daVersao ? 'A OS está com as peças, o prazo e o valor desta versão.' : 'Vai para a arte com as peças, medidas e arquivos.'}</span>
                    </p>
                  </Inline>
                )}
                {orcamento?.aceite && salvo?.id === orcamento.id && (
                  <p data-contract="aceite" className="text-xs text-muted-foreground">
                    Aceito pelo link{orcamento.aceite.por ? ` por ${orcamento.aceite.por}` : ''} em {orcamento.aceite.em.split('-').reverse().join('/')}.
                  </p>
                )}
                {conferido && (
                  <p className="flex items-center gap-1.5 text-xs">
                    <Badge className="bg-success-soft text-success-fg border-success/20">
                      Conferido: {BRL.format(conferido.total)}
                    </Badge>
                  </p>
                )}
              </div>

              {/* Os botões têm a linha inteira: ao lado do custo ou do empenho, um deles caía sozinho para baixo. */}
              <Inline wrap className="sm:justify-end">
                {editavel && (
                  <Button
                    type="button"
                    variant="outline"
                    onClick={conferirNoServidor}
                    disabled={!temItemValido || conferindo}
                  >
                    {conferindo ? (
                      <>Conferindo…</>
                    ) : (
                      <>
                        <ServerCog className="mr-2 h-4 w-4" />
                        Conferir
                      </>
                    )}
                  </Button>
                )}
                {podeCriar && !podeAprovar && !osCriada && (
                  <Button type="button" onClick={salvarPerguntando} disabled={!podeSalvar || salvando}>
                    <Save className="mr-2 h-4 w-4" />
                    {salvando ? 'Salvando…' : salvo ? 'Salvar alterações' : 'Salvar orçamento'}
                  </Button>
                )}
                {/* UC-CVPDF-01: o PDF sai do que está gravado, então só aparece sem mudança pendente. */}
                {salvo && !alterado && (
                  <Button type="button" variant="outline" data-contract="baixar-pdf" asChild>
                    <a href={`/comunicacao-visual/orcamentos/${salvo.id}/pdf`} target="_blank" rel="noreferrer">
                      <Download className="mr-2 h-4 w-4" />
                      Baixar PDF
                    </a>
                  </Button>
                )}
                {podeAprovar && !confirmandoAprovar && salvo?.status !== 'aprovado' && (
                  <Button
                    type="button"
                    variant="outline"
                    data-contract="enviar-cliente"
                    onClick={gerarLinkCliente}
                    disabled={gerandoLink || seguraEnvio !== null}
                  >
                    <Send className="mr-2 h-4 w-4" />
                    {gerandoLink ? 'Gerando link…' : 'Link para o cliente'}
                  </Button>
                )}
                {podeAprovar && !confirmandoAprovar && (
                  <Button type="button" data-contract="aprovar" disabled={seguraAprovar !== null} aria-describedby={seguraAprovar ? 'cv-segura' : undefined} onClick={() => setConfirmandoAprovar(true)}>
                    <CheckCircle2 className="mr-2 h-4 w-4" />
                    {daVersao ? 'Aprovar e mudar a OS' : 'Aprovar e criar OS'}
                  </Button>
                )}
                {osCriada && (
                  <Button type="button" asChild>
                    <Link href={`/comunicacao-visual/ordens/${osCriada.id}`}>Abrir a {comPrefixo(osCriada.numero)}</Link>
                  </Button>
                )}
                {podeAprovar && salvo && funcoes && (
                  <EmpenhoDoCliente id={salvo.id} numero={salvo.numero} empenhos={funcoes.empenhos} clienteId={naLista?.contato_id ?? null} empenho={naLista?.empenho_id ?? null} avisa />
                )}
                {podeAprovar && seguraAprovar && (
                  <p id="cv-segura" data-contract="segura-aprovar" className="basis-full text-xs text-warning-fg sm:text-right">
                    {aprovacoes.feitas.length > 0 && `${quemAprovou(aprovacoes.feitas)} `}{seguraAprovar}.
                  </p>
                )}
                {podeAprovar && confirmandoAprovar && (
                  <>
                    <Button type="button" variant="ghost" onClick={() => setConfirmandoAprovar(false)} disabled={aprovando}>
                      Cancelar
                    </Button>
                    <Button type="button" data-contract="aprovar" onClick={aprovarOrcamento} disabled={aprovando}>
                      <CheckCircle2 className="mr-2 h-4 w-4" />
                      {aprovando ? 'Aprovando…' : `Confirmar: aprovar ${salvo?.numero}`}
                    </Button>
                  </>
                )}
              </Inline>
            </div>

            {linkCliente && salvo && !osCriada && (
              <div data-contract="link-cliente" className="space-y-2 rounded-md border border-border p-3">
                <Label htmlFor="link-cliente" className="text-xs">
                  Link para o cliente aceitar o {salvo.numero} (vale 7 dias, uma resposta)
                </Label>
                <Input id="link-cliente" readOnly value={linkCliente} onFocus={(e) => e.currentTarget.select()} />
                <Inline gap={2}>
                  <Button type="button" variant="outline" size="sm" onClick={copiarLinkCliente}>
                    <Copy className="mr-2 h-4 w-4" />
                    {linkCopiado ? 'Copiado' : 'Copiar link'}
                  </Button>
                  <Button type="button" size="sm" asChild>
                    <a
                      href={linkWhatsApp(
                        cliente?.celular,
                        `Olá! Segue o orçamento ${salvo.numero} de ${bizName}. Para aceitar ou pedir ajuste: ${linkCliente}`,
                      )}
                      target="_blank"
                      rel="noopener noreferrer"
                    >
                      <Send className="mr-2 h-4 w-4" />
                      Abrir no WhatsApp
                    </a>
                  </Button>
                </Inline>
              </div>
            )}

            <p className="text-xs text-muted-foreground">
              {editavel && podeCriar && !conferido && 'Salvar confere o valor com as regras da sua gráfica antes de gravar.'}
              {podeVerCusto && editavel && !conferido && ' Conferir mostra também o custo e a margem de cada peça.'}
              {salvo && !alterado && !osCriada && ` Salvo como ${salvo.numero}: reabra quando quiser pela lista de orçamentos salvos.`}
              {podeAprovar && !seguraAprovar && (orcamento?.altera_os
                ? ` Aprovar muda a ${comPrefixo(orcamento.altera_os.numero)}, que já existe, para as peças e o valor desta versão, e não volta atrás.`
                : ' Aprovar cria a OS com o total gravado e não volta atrás.')}
              {salvo && alterado && editavel && ` Há mudanças que ainda não estão no ${salvo.numero}.`}
            </p>
          </CardContent>
        </Card>

        {/* Onda D do gerente (UC-CVGER-01): os cartões do gerente sobre este orçamento e as OS dele. Só o dono vê,
            e decide aqui mesmo; a tela só diz onde estão, o cartão é o do motor. */}
        {salvo && <CartoesNoTrabalho fonte={`/comunicacao-visual/orcamentos/${salvo.id}/cartoes-do-gerente`} />}

        {/* Orçamentos salvos — reabrir na calculadora (deferido: lista não entra no 1º paint) */}
        <Card data-contract="orcamentos-salvos">
          <CardHeader>
            <CardTitle className="text-sm font-medium">
              <Inline asChild>
                <span>
                  <FolderOpen className="h-4 w-4 text-primary" />
                  Orçamentos salvos
                </span>
              </Inline>
            </CardTitle>
          </CardHeader>
          <CardContent>
            <Deferred data="recentes" fallback={<p className="text-sm text-muted-foreground">Carregando orçamentos…</p>}>
              <ListaDeOrcamentos itens={recentes ?? []} abertoId={salvo?.id ?? null} funcoes={funcoes} />
            </Deferred>
          </CardContent>
        </Card>

        {/* US-COMVIS-003: roteiro com que a OS nasce no quadro do PCP (quem cuida do catálogo) */}
        {podeVerCusto && <RoteiroPadraoCard />}

        {/* Outras áreas: Ordens, Materiais e Apontamentos (este mora na ficha da OS, UC-CVOSF-04) */}
        <Card data-contract="em-breve">
          <CardHeader>
            <CardTitle className="text-sm font-medium text-muted-foreground">
              Outras áreas da comunicação visual
            </CardTitle>
          </CardHeader>
          <CardContent>
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
              <ProximaArea
                icon={<Ruler className="h-4 w-4" />}
                titulo="Ordens de serviço"
                texto="Acompanhar cada trabalho da arte até a entrega, num quadro simples."
                href="/comunicacao-visual/ordens"
              />
              <ProximaArea
                icon={<Plus className="h-4 w-4" />}
                titulo="Materiais e acabamentos"
                texto="Cadastrar lona, vinil, ACM, ilhós e bainha com o preço pra calcular ainda mais rápido."
                href="/comunicacao-visual/materiais"
              />
              <ProximaArea
                icon={<Clock className="h-4 w-4" />}
                titulo="Apontamentos"
                texto="Registrar início e fim de cada impressão: abra a OS e use o cartão Produção."
                href="/comunicacao-visual/ordens"
              />
            </div>
          </CardContent>
        </Card>
      </div>
    </>
  );
}

function ProximaArea({ icon, titulo, texto, href }: { icon: ReactNode; titulo: string; texto: string; href?: string }) {
  return (
    <div className="rounded-lg border border-border bg-card p-4">
      <div className="flex items-center gap-2">
        <span className="flex h-8 w-8 items-center justify-center rounded-md bg-primary/10 text-primary">
          {icon}
        </span>
        <h3 className="text-sm font-medium text-foreground">{titulo}</h3>
        {href ? (
          <Button type="button" variant="ghost" size="sm" className="ml-auto" asChild>
            <Link href={href}>Abrir</Link>
          </Button>
        ) : (
          <Badge variant="secondary" className="ml-auto text-[10px]">
            em breve
          </Badge>
        )}
      </div>
      <p className="mt-2 text-xs leading-relaxed text-muted-foreground">{texto}</p>
    </div>
  );
}

Index.layout = (page: ReactNode) => (
  <AppShellV2
    title="Comunicação Visual"
    breadcrumbItems={[{ label: 'Comunicação Visual' }, { label: 'Orçamento por m²' }]}
  >
    {page}
  </AppShellV2>
);
