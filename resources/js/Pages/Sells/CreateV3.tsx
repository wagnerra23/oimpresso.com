// Venda V3 — porte do handoff `design_handoff_cadastro_venda` (Cadastro de Venda).
//
// POR QUE ESTA TELA EXISTE (Luiz [L], 2026-08-06)
// `Sells/Create.tsx` (rota /pos/create) NÃO pode mudar: a ROTA LIVRE (biz=4 —
// Larissa/Guilherme) opera nela e alteração quebra contrato comercial. E a flag
// não protege: `useV2SellsCreate` tem fallback `true` desde 2026-05-27. Então o
// redesenho nasce em arquivo NOVO + rota NOVA, sem tocar em nada que a tela viva
// consome. Racional: memory/requisitos/Sells/RUNBOOK-create-v3.md
//
// COMO O HANDOFF FOI TRADUZIDO (ele manda RECRIAR, não copiar — §1)
// O protótipo roda no bundle standalone do DS, com `style` inline sobre
// `--accent`/`--surface`/`--text-dim`. Nenhum desses token existe aqui: a camada
// deste projeto é `--color-*` (Tailwind 4), consumida por utilitário. O mapa
// medido está no cabeçalho de `_components/v3/primitivos.tsx`.
//
// O QUE ESTA TELA NÃO FAZ, E É DELIBERADO
// - não GRAVA: sem store(), sem POST, sem migration. O botão do finalizador
//   simula a transição em memória.
// - não é autoridade de VALOR: ela calcula para dar retorno imediato (é o que o
//   handoff §9 descreve), mas quem manda é o servidor. O parse pt-BR e o
//   arredondamento a 2 casas vêm literais do handoff — são o guard do incidente
//   `num_uf` de 2026-06-05 (final_total inflado ~×100.000 em 16 vendas do biz=4).
//
// FORA DESTE PASSO (cada um é arquivo próprio no handoff, e PR próprio aqui):
// lançamento do item · modal de colunas (31) · drawer de detalhe (7 abas,
// tributação, DIFAL) · parcelas · modelo de comissão. Os gatilhos existem na
// tela e dizem que ainda não abrem — botão que promete e não entrega é pior
// que botão ausente.
//
// Âncora de design: prototipo-ui/cowork/Felipe/venda-v3.jsx (seção sells-create.jsx · window.VendaV3Create)

import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import { ChevronDown, Search, Settings, SlidersHorizontal } from 'lucide-react';
import { router } from '@inertiajs/react';
import { useCallback, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { ehGtin } from '@/Lib/gtin';
import type { NomesDosCampos } from '@/Lib/campos-da-busca';
import { useAtalhoBusca } from '@/Hooks/useAtalhoBusca';
import { useAtalhoGravar } from '@/Hooks/useAtalhoGravar';
import { useCamposDaBusca } from '@/Hooks/useCamposDaBusca';
import { useTecladoDaBusca } from './_components/v3/useTecladoDaBusca';
import { useCockpit } from '@/Hooks/useCockpit';
import CamposDaBusca from '@/Components/shared/CamposDaBusca';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/Components/ui/select';
import { cn } from '@/Lib/utils';
import {
  LancarItem,
  type Executante,
  type ItemLancado,
  type ProdutoCatalogo,
} from './_components/v3/LancarItem';
import EntregaFrete from './_components/v3/EntregaFrete';
import ComissaoDrawer from './_components/v3/ComissaoDrawer';
import AvisoPecaReservada from '@/Components/shared/AvisoPecaReservada';
import { usePecasReservadas } from '@/Components/shared/usePecasReservadas';
import ColunasModal from './_components/v3/ColunasModal';
import ItemDetalhe from './_components/v3/ItemDetalhe';
import { casasDaQuantidadeMedida, totalDaLinha, unidadeDeMedida, type TipoDescontoLinha } from './_components/v3/calculo-item';
import ParcelasDrawer from './_components/v3/ParcelasDrawer';
import ResumoParcelas from './_components/v3/ResumoParcelas';
import ResumoComissao from './_components/v3/ResumoComissao';
import ConsultaCliente from './_components/v3/ConsultaCliente';
import ConsultaProduto from './_components/v3/ConsultaProduto';
import {
  marcadorIss,
  rotuloIcmsLongo,
  type ClienteConsulta,
} from './_components/v3/cliente-consulta-dominio';
import { abaDaAcao, type Aba } from './_components/v3/item-fiscal-dominio';
import { type Parcela } from './_components/v3/parcelas-dominio';
import { type Beneficiario, type Gatilho } from './_components/v3/comissao-dominio';
import {
  camposDeProducao,
  carregarColunas,
  colunasVisiveis,
  ehEditavel,
  salvarColunas,
  textoDaColuna,
} from './_components/v3/colunas-dominio';
import { camposDoTransporte, type Transportadora, type TransporteDaVenda } from './_components/v3/entrega-dominio';
import { brl, CASAS_PADRAO, fmtBR, fmtQtd, fmtUnit, meioParaCima, num, parseBR, submitSafe } from './_components/v3/numeros';
import {
  descontoAcimaDoTeto,
  METODO_CREDITO,
  type FormaDaEmpresa,
  montarPayloadEdicaoVenda,
  montarPayloadVenda,
  mudouForaDosTextos,
  producaoDaTela,
  totalDoFechamento,
  type ContaDaParcela,
  type Dimensoes,
  type InstrucoesDoItem,
} from './_components/v3/gravacao-dominio';
import VendaGravada, { type VendaSalva } from './_components/v3/VendaGravada';
import { comSinal, type LinhaGravada, type ValoresGravados } from './_components/v3/valores-gravados-dominio';
import { descontoInicial, linhaParaSomar, temSelectDeComissionado, textoDoPrazo, type ConfigVenda, type PrazoDoCliente } from './_components/v3/config-business-dominio';
import { type ClienteDaGravacao } from './_components/v3/cliente-gravacao-dominio';
import {
  aplicarPrecos,
  nomeDaTabela,
  parametrosDaBusca,
  precoDaBusca,
  tabelaAposCliente,
  type TabelaDePreco,
} from './_components/v3/tabela-preco-dominio';
import { buscaPronta, codigoDeFabrica, LIMITE_DA_CONSULTA, parametrosDaConsulta, type OpcaoDeCategoria } from './_components/v3/consulta-produto-dominio';
import type { CatalogoPorMedida, Composicao } from './_components/v3/grafica-dominio';
import { useIcmsSt } from '@/Hooks/useIcmsSt';
import { OrcamentoSalvo, type EnvioDoOrcamento } from './_components/v3/OrcamentoSalvo';
import { buscarClientes, criarCliente } from './_components/v3/cliente-gravacao-api';
import {
  Aviso,
  Chip,
  FaixaSaldo,
  Lbl,
  MoneyInput,
  Passo,
  Pill,
  Res,
  Sec,
} from './_components/v3/primitivos';

/* ─── contratos de cena ─────────────────────────────────────────────────── */

/* O cadastro do cliente é o MESMO objeto que a consulta devolve — declarar duas
   vezes garantiria drift no dia em que um campo entrasse só de um lado. A forma
   canônica mora no domínio da consulta, e aqui é alias. */
type Cliente = ClienteConsulta;

type Item = {
  k: number;
  sku: string;
  nome: string;
  un: string;
  medidas: string | null;
  qtd: string;
  preco: string;
  desc: string;
  /* UC-V441: desconto da linha em % (padrão) ou em R$ por unidade, como o PDV Blade. */
  descTipo?: TipoDescontoLinha;
  acr: string;
  estoque: number | null;
  /* Só com a gravação ligada (UC-V380): ids do cadastro, vindos de /products/list. */
  ids?: IdsDoCadastro;
  /* Produção, vindos do lançamento (UC-V416). Desde o UC-V417 vão em `producao_linhas` ao gravar. */
  executante?: string | null;
  local?: string;
  impressao?: string;
  /* Medidas em número e funcionário (id), para gravar e reabrir (UC-V417/V419). */
  dimensoes?: Dimensoes | null;
  executanteId?: string | null;
  /* Linha montada pelo cadastro de materiais (UC-V443): quantidade e unitário vêm da conta do servidor. */
  composicao?: Composicao | null;
  /* Observação do item que sai no documento do cliente (UC-V433): grava em `sell_line_note`. */
  nota?: string;
  /* Instruções de produção e observação interna (UC-V449/V450): vão em `producao_linhas`. */
  instrucoes?: InstrucoesDoItem | null;
  /* Linha já gravada, no orçamento reaberto (UC-V419): o update altera a mesma linha. */
  sellLineId?: number;
  /* O que a linha gravada tem e a V3 não mostra: volta no envio como estava (UC-V457). */
  gravado?: LinhaGravada | null;
};

/* precoVenda = preço de venda do cadastro na busca: é o piso com `enable_msp` (UC-V390). */
type IdsDoCadastro = { productId: number; variationId: number; enableStock: boolean; tipoProduto: string; precoVenda: number; termo: string };

/* O contrato do catálogo mora em `_components/v3/LancarItem.tsx` — quem consome
   o produto por inteiro é o lançamento, não esta Page. */
type Produto = ProdutoCatalogo;

type Estagio = {
  key: string;
  label: string;
  acao: string | null;
  role: string | null;
  efeitos: string[];
};

/**
 * Estágio de fallback pra cena SEM pipeline. Não é adorno de tipagem: sem ele,
 * um `fsm: []` derrubaria a tela inteira num `undefined.role`. Com ele a venda
 * ainda abre, sem ação e sem papel — que é o comportamento fail-secure certo
 * (nada a executar > executar sem saber o quê).
 */
const SEM_PIPELINE: Estagio = {
  key: 'sem_pipeline',
  label: 'Sem pipeline',
  acao: null,
  role: null,
  efeitos: [],
};

type Props = {
  businessId: number;
  /** A venda que acabou de ser gravada (UC-V463); null ou ausente = tela aberta do zero. */
  vendaSalva?: VendaSalva | null;
  /** A empresa grava por aqui, mas esta pessoa não tem loja liberada (UC-V385). */
  semLoja?: boolean;
  /* Flag useV3SellsGravar ligada: a venda grava em /pos pelo payload do Create (UC-V380). */
  gravacao?: {
    locationId: number;
    /** As lojas em que a pessoa vende (UC-V470). Com uma só, a tela não pergunta. Opcional: servidor antigo não manda. */
    lojas?: { id: number; nome: string }[];
    contactId: number;
    clienteNome: string;
    /* Do usuário, não da cena (UC-V384). descontoMaximo null = sem teto. */
    permissoes: { editarPreco: boolean; editarDesconto: boolean; descontoMaximo: number | null; criarCliente: boolean; registrarPagamento: boolean; numeroDaVenda?: boolean };
    /** Materiais da gráfica ligados a produtos (UC-V443); null ou ausente = m² como sempre foi. */
    porMedida?: CatalogoPorMedida | null;
    /* Prazo do cliente padrão e configurações do business (UC-V386..V388). */
    prazo: PrazoDoCliente;
    config: ConfigVenda;
    /* Usuários ou agentes da empresa conforme `sales_cmsn_agnt` (UC-V395); [] = sem select. */
    comissionados: { id: number; nome: string }[];
    /* Tabelas permitidas ao usuário e a do local (UC-V397); id 0 = preço padrão. */
    tabelas: TabelaDePreco[];
    tabelaPadraoId: number | null;
    /** Etapas do processo em que a venda entra ao gravar (UC-V414). Opcional: servidor antigo não manda. */
    etapas?: { key: string; label: string }[];
    /** Usuários da empresa para o funcionário do serviço (UC-V417). Opcional: servidor antigo não manda. */
    funcionarios?: Executante[];
    /** Contas do Financeiro (UC-V436): a conta de destino da parcela. Ausente = conta escondida. */
    contas?: ContaDaParcela[];
    /** Formas da empresa que quitam na hora (UC-V460). Opcional: servidor antigo não manda, e os atalhos ficam os de sempre. */
    formasDePagamento?: FormaDaEmpresa[];
    /** Nomes que a empresa deu aos campos personalizados do produto (UC-V459). Opcional: servidor antigo não manda. */
    nomesDosCampos?: NomesDosCampos;
    /** Filtro por categoria do "Consultar produto… F3" (UC-V455). */
    categorias?: { id: number; nome: string }[];
    /** US-SELL-078: a empresa pode ter ICMS-ST na venda. */
    icmsStNaVenda?: boolean;
    /** Aba Produção do item (UC-V449): postos da Produção e locais de estoque da empresa. */
    postos?: { id: number; nome: string }[];
    locaisEstoque?: { id: number; nome: string }[];
  };
  /* Orçamento reaberto em /sells/{id}/edit-v3 (US-SELL-081 · UC-V419/V420).
     Grava pelo PUT /pos/{id} de sempre; `base` é o BaseEdicaoVendaV3 (o que a tela não controla). */
  edicao?: {
    saleId: number;
    numero: string;
    status: 'quotation' | 'draft' | 'proforma' | 'final';
    /* Transformar em venda exige a alçada de criar venda (a do store). */
    podeConverter: boolean;
    base: Record<string, unknown>;
    /* Entrega sem cobrança (UC-V472) e a venda de onde esta foi copiada (UC-V473). */
    bonificacao?: boolean;
    duplicadaDe?: { id: number; numero: string } | null;
    /* Embalagem, despesas, imposto, pontos e arredondamento já gravados (UC-V457). Opcional: servidor antigo não manda. */
    valores?: ValoresGravados;
    /* Acabou de gravar, e o que vai ao cliente (UC-V448). Opcionais: servidor antigo não manda. */
    recemSalvo?: boolean;
    envio?: EnvioDoOrcamento | null;
    /* UC-V467: a venda já fechada, com as travas do servidor, o que entrou e as parcelas dela. */
    fechada?: {
      trava: { itensValores: boolean; tudo: boolean; motivo: string | null };
      recebido: number;
      carne: { parcelas: { numero: number; valor: number; vencimento: string; recebida: boolean }[]; maxParcelas: number } | null;
      versao: string;
    };
    inicio: {
      descTipo: 'percentual' | 'fixo';
      descVal: string;
      frete: string;
      /* O acréscimo gravado, quando a tela pode mudá-lo (UC-V477). Ausente = o primeiro valor à parte é de outro uso. */
      acrescimo?: { valor: string; motivo: string } | null;
      notaVenda: string;
      notaInterna: string;
      comissionadoId: number | null;
      /* O transporte gravado (UC-V429). Opcional: servidor antigo não manda e a gaveta abre no padrão. */
      transporte?: TransporteDaVenda;
    };
  };
  cena: {
    cliente: Cliente;
    itens: Item[];
    catalogo: Produto[];
    tabelas: string[];
    fsm: Estagio[];
    papeisDoUsuario: string[];
    executantes: Executante[];
    permissoes: { editarPrecoItem: boolean };
    /* onda 2 · CU-SELL-11 — opcional porque a cena é servida por um controller que
       pode estar numa versão anterior; o componente trata `[]` sem quebrar. */
    transportadoras?: Transportadora[];
    /* onda extra — consulta de clientes. Opcional pelo mesmo motivo: sem a chave,
       a consulta abre com o cadastro que já está na venda e nada quebra. */
    clientes?: ClienteConsulta[];
  };
};

const METODOS_RAPIDOS = ['Dinheiro', 'PIX', 'Cartão de crédito', 'Boleto'];

/**
 * Sombra que separa a coluna fixa de Ações do conteúdo que rola por baixo dela.
 *
 * `color-mix` sobre `var(--color-foreground)` em vez de `rgba(0,0,0,…)`: cor crua
 * não acompanha o tema (no escuro, preto sobre escuro não sombreia nada) e é
 * exatamente o que o R1 do `ui:lint` barra. É o mesmo padrão que o `Sec` já usa
 * para o `hue` — o DS manda cor por token ou color-mix SOBRE token, nunca hex.
 */
/* O total do item fica à vista ao lado das ações, também quando a tabela rola (UC-V479). */
const TOTAL_FIXO = 'sm:sticky sm:right-[116px]';
const SOMBRA_COLUNA_FIXA = '-4px 0 6px -4px color-mix(in oklch, var(--color-foreground) 18%, transparent)';

/** Gravando, o acréscimo é da venda, não da linha (UC-V477). */
const COLUNAS_SEM_USO: readonly string[] = ['acr'];
const NENHUMA_COLUNA: readonly string[] = [];

/**
 * Colunas cujo conteúdo é número: alinham à direita e recebem `tabular-nums`.
 * É apresentação, não domínio — por isso mora aqui e não em `colunas-dominio.ts`.
 */
const COLUNAS_A_DIREITA = new Set([
  'qtd', 'preco', 'desc', 'acr', 'total',
  'altura', 'largura', 'esp', 'area', 'pecas', 'aliq', 'estoque', 'saldoApos',
]);
function alinhaADireita(k: string): boolean {
  return COLUNAS_A_DIREITA.has(k);
}

/** Linha de /products/list (ProductUtil::filterProduct), só os campos que a V3 usa. */
type LinhaDaBusca = {
  product_id: number;
  variation_id: number;
  name: string;
  variation: string | null;
  type: string;
  enable_stock: number | string;
  qty_available: number | string | null;
  selling_price: number | string | null;
  variation_group_price?: number | string | null;
  sub_sku: string | null;
  ean?: string | null;
  unit: string | null;
};

/** Linha da tela → linha para gravar. Sem ids, o domínio recusa com o nome do item. */
function paraGravar(l: Item) {
  return {
    productId: l.ids?.productId ?? null,
    variationId: l.ids?.variationId ?? null,
    nome: l.nome,
    sku: l.sku,
    qtd: l.qtd,
    preco: l.preco,
    desc: l.desc,
    descTipo: l.descTipo ?? 'percentual',
    acr: l.acr,
    enableStock: l.ids?.enableStock ?? true,
    tipoProduto: l.ids?.tipoProduto ?? 'single',
    precoVenda: l.ids?.precoVenda ?? null,
    ...(l.composicao ? { precoBase: l.composicao.preco_m2 } : {}),
    estoque: l.estoque,
    producao: producaoDaTela(l),
    nota: l.nota ?? '',
    sellLineId: l.sellLineId ?? null,
    gravado: l.gravado ?? null,
  };
}

/** O motivo com que o servidor recusou a gravação (`flash.error`), ou null. */
function recusaDoServidor(page: { props: unknown }): string | null {
  const erro = (page.props as { flash?: { error?: unknown } }).flash?.error;
  return typeof erro === 'string' && erro !== '' ? erro : null;
}

/** Total da linha, a mesma conta do lançamento e da gravação (UC-V465). */
function linhaTotal(l: Item): number {
  return totalDaLinha(parseBR(l.qtd), parseBR(l.preco), parseBR(l.desc), l.descTipo, parseBR(l.acr || '0'));
}

export default function SellsCreateV3({ cena, gravacao, edicao, vendaSalva, semLoja = false }: Props) {
  const { catalogo, tabelas, fsm, papeisDoUsuario, executantes, permissoes } = cena;

  /* O cliente virou ESTADO na onda extra (consulta de clientes). Antes era const
     vinda da cena, porque nada podia trocá-lo. `cena.cliente` segue sendo o valor
     inicial — o padrão do balcão — e é a primeira linha de `cena.clientes`. */
  const [cli, setCli] = useState<Cliente>(cena.cliente);
  const [consultaAberta, setConsultaAberta] = useState(false);
  /* "Consultar produto… F3" (UC-V412): a mesma busca do passo 2, vista em tabela. */
  const [consultaProdAberta, setConsultaProdAberta] = useState(false);
  /* Gravando, o cliente escolhido na consulta (UC-V393); null = o cliente padrão da empresa. */
  const [cliGravacao, setCliGravacao] = useState<ClienteDaGravacao | null>(null);
  /* Dados fiscais do cliente da venda (UC-V428). A busca de clientes não traz CPF/CNPJ, IE,
     inscrição municipal, ICMS, e-mails nem ISS retido; uma rota só de leitura da V3 traz, do
     business da sessão. Gravando, vale para o cliente padrão e para o escolhido na consulta. */
  const contatoDaVenda = gravacao ? (cliGravacao?.id ?? gravacao.contactId) : null;
  useEffect(() => {
    if (!contatoDaVenda) return;
    const ctrl = new AbortController();
    void (async () => {
      try {
        const res = await fetch(`/sells/create-v3/clientes/${contatoDaVenda}/dados`, {
          headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
          credentials: 'same-origin',
          signal: ctrl.signal,
        });
        if (!res.ok) return;
        const d = (await res.json()) as Partial<Pick<ClienteConsulta, 'doc' | 'ie' | 'im' | 'contrib' | 'email' | 'emailNfe' | 'issRetido'>> | null;
        // Resposta fora do formato (ou de outra rota) não troca nada: melhor travessão que vazio.
        if (!d || typeof d !== 'object' || Array.isArray(d) || typeof d.doc !== 'string') return;
        const contrib = d.contrib === 'sim' || d.contrib === 'isento' ? d.contrib : 'nao';
        setCli((c) => ({
          ...c,
          doc: d.doc ?? c.doc,
          ie: d.ie ?? c.ie,
          im: d.im ?? c.im,
          contrib,
          email: d.email ?? c.email,
          emailNfe: d.emailNfe ?? c.emailNfe,
          issRetido: d.issRetido ?? null,
        }));
      } catch {
        /* rede fora ou troca de cliente no meio: fica o que já estava */
      }
    })();
    return () => ctrl.abort();
  }, [contatoDaVenda]);
  /* Prazo desta venda (UC-V427). Começa no do cliente (ou no da venda reaberta) e o vendedor pode
     trocar só para esta venda, como na tela de venda atual (`Create.tsx`, pay_term_number/type).
     null = segue o do cliente; trocar de cliente volta a seguir o do cliente novo. */
  const [prazoVenda, setPrazoVenda] = useState<PrazoDoCliente | null>(null);
  useEffect(() => {
    setPrazoVenda(null);
  }, [cliGravacao?.id]);
  const prazoEfetivo: PrazoDoCliente = prazoVenda ?? cliGravacao?.prazo ?? gravacao?.prazo ?? { numero: null, tipo: null };
  const [comissionadoId, setComissionadoId] = useState<number | null>(edicao?.inicio.comissionadoId ?? null);
  const semPagamento = !!gravacao && !gravacao.permissoes.registrarPagamento;
  /* UC-V471: vazio = o sistema numera. UC-V472: entrega sem cobrança; na venda já gravada o tipo não muda. */
  const [numero, setNumero] = useState(edicao?.fechada ? edicao.numero : '');
  const [bonificacao, setBonificacao] = useState(edicao?.bonificacao ?? false);
  /* Tabela de preço da venda gravando (UC-V397): começa na do local, como o Create. */
  const [tabelaId, setTabelaId] = useState<number | null>(gravacao?.tabelaPadraoId ?? null);
  const [reprecificando, setReprecificando] = useState(false);
  const [avisoPreco, setAvisoPreco] = useState<string | null>(null);

  const [itens, setItens] = useState<Item[]>(cena.itens);
  /* A venda reaberta como veio do banco: sem mudança na tela, o total gravado volta igual (UC-V457). */
  const [reaberta] = useState(() =>
    edicao?.valores
      ? {
          /* Com o ICMS-ST calculado na tela (US-SELL-078), o gravado sai daqui: ele entra uma vez só. */
          valores: {
            ...edicao.valores,
            ...(gravacao?.icmsStNaVenda === true ? { total: submitSafe(edicao.valores.total - edicao.valores.icmsSt), icmsSt: 0 } : {}),
            /* O acréscimo editável é o primeiro valor à parte: aqui ele sai da lista para não somar duas vezes (UC-V477). */
            ...(parseBR(edicao.inicio.acrescimo?.valor ?? '0') > 0 ? { despesas: edicao.valores.despesas.slice(1) } : {}),
          },
          inicial: {
            itens: cena.itens.map(paraGravar), descTipo: edicao.inicio.descTipo, descVal: edicao.inicio.descVal, frete: edicao.inicio.frete,
            ...(edicao.inicio.acrescimo ? { acr: edicao.inicio.acrescimo.valor, acrMotivo: edicao.inicio.acrescimo.motivo } : {}),
          },
        }
      : undefined,
  );
  const [busca, setBusca] = useState('');
  const [lancando, setLancando] = useState<ProdutoCatalogo | null>(null);
  const [destAberto, setDestAberto] = useState(false);
  const [entregaAberta, setEntregaAberta] = useState(false);
  const [obsAberta, setObsAberta] = useState(false);
  const [tabela, setTabela] = useState<string | null>(null); // null = herda do cadastro
  const [descTipo, setDescTipo] = useState<'percentual' | 'fixo'>(edicao?.inicio.descTipo ?? 'percentual');
  /* Gravando, a venda nasce com o desconto padrão do business (UC-V389). */
  /* Reaberto, o desconto, o frete e as notas são os do orçamento (UC-V419). */
  const [descVal, setDescVal] = useState(() => edicao?.inicio.descVal ?? (gravacao ? descontoInicial(gravacao.config) : '0,00'));
  const [acr, setAcr] = useState(edicao?.inicio.acrescimo?.valor ?? '0,00');
  const [acrMotivo, setAcrMotivo] = useState(edicao?.inicio.acrescimo?.motivo ?? '');
  const [acrAberto, setAcrAberto] = useState(parseBR(edicao?.inicio.acrescimo?.valor ?? '0') > 0);
  /* Reaberta sem `acrescimo`: o servidor é antigo ou o primeiro valor à parte é o da OS. A tela só mostra. */
  const mudaAcrescimo = !edicao || !!edicao.inicio.acrescimo;
  const [frete, setFrete] = useState(edicao?.inicio.frete ?? '0,00');
  const [pags, setPags] = useState<{ k: number; m: string; v: string }[]>([]);
  /* onda 3 — parcelas. Ficam em state da Page (e nao do drawer) porque o
     fechamento a direita precisa mostrar o plano de pagamento junto do total. */
  const [parcelas, setParcelas] = useState<Parcela[]>([]);
  const [parcelasAberto, setParcelasAberto] = useState(false);
  /* Notas da gaveta "Observações e produção" — controladas porque vão na gravação (UC-V403).
     Antes eram textarea solta: o texto digitado sumia ao gravar. */
  const [notaVenda, setNotaVenda] = useState(edicao?.inicio.notaVenda ?? '');
  const [notaInterna, setNotaInterna] = useState(edicao?.inicio.notaInterna ?? '');
  /* onda 4 — drawer de detalhe do item. Guarda o INDICE (nao a linha) pra
     navegacao Anterior/Proximo continuar valida se a lista mudar. */
  const [itemAberto, setItemAberto] = useState<number | null>(null);
  /* Aba em que o drawer de detalhe ABRE — decidida por QUAL botão foi clicado,
     como na âncora (`sells-create.jsx:65`: `abrirItem = (i, aba) => …`). A lupa
     entra em Geral; o Impostos entra direto em Tributação. Antes isto era fixo
     em "tributacao" no render do <ItemDetalhe>, então os dois caminhos caíam no
     mesmo lugar e o botão de detalhe não tinha o que fazer de diferente. */
  const [abaDoItem, setAbaDoItem] = useState<Aba>('geral');
  const abrirItem = (linha: Item, aba: Aba = 'geral') => {
    setAbaDoItem(aba);
    setItemAberto(itens.findIndex((x) => x.k === linha.k));
  };
  /* onda 5 — comissao. Beneficiarios e gatilho vivem na Page porque o resumo
     do fechamento os mostra junto do total. */
  const [beneficiarios, setBeneficiarios] = useState<Beneficiario[]>([]);
  const [gatilhoComissao, setGatilhoComissao] = useState<Gatilho>('recebimento');
  const [comissaoAberta, setComissaoAberta] = useState(false);
  /* onda 6 — colunas do grid. Inicializa do localStorage via lazy initializer:
     ler storage no corpo do componente rodaria a cada render. */
  const [colunas, setColunas] = useState<string[]>(() => carregarColunas());
  const [colunasAberto, setColunasAberto] = useState(false);
  /* A preferência vira cabeçalho e célula. Antes parava aqui: o modal gravava, o
     grid renderizava seis colunas literais, e escolher não mudava nada na tela. */
  /* Gravando, a linha não tem acréscimo (o da venda grava, UC-V477): a coluna sai. */
  const semUso = gravacao ? COLUNAS_SEM_USO : NENHUMA_COLUNA;
  const doGrid = useMemo(() => colunas.filter((c) => !semUso.includes(c)), [colunas, semUso]);
  const visiveis = useMemo(() => colunasVisiveis(doGrid), [doGrid]);
  /* Índice por SKU — as colunas de catálogo (EAN, fábrica, categoria) leem daqui.
     Map em vez de `.find()` por linha: com 30 colunas ligadas e a lista cheia, o
     find aninhado vira O(itens × colunas × catálogo). */
  const porSku = useMemo(() => new Map(catalogo.map((p) => [p.sku, p])), [catalogo]);
  /* `definicaoDe().largura` existe no domínio e NÃO é consumida aqui, de propósito.
     Consumi-la (width no <th> + minWidth derivado na tabela) mudou a GEOMETRIA da
     página: medido no artifact `pixel-diff-views`, o conteúdo inteiro — faixa de
     preview, título, cartão do cliente, grid e coluna de fechamento — ficou 93px mais
     estreito e recentrado (+47px à esquerda, −46px à direita, uniforme em todas as
     faixas), e o gate visual reprovou com 2,64% > τ_alto 2,00%. Redimensionar coluna
     não é o que este passo entrega: a intenção é a preferência CHEGAR no grid. O
     dimensionamento segue automático, como sempre foi. */
  const [estagio, setEstagio] = useState('rascunho');
  const [historico, setHistorico] = useState<{ acao: string; de: string; para: string }[]>([]);
  const [situacaoAberta, setSituacaoAberta] = useState(false);
  const [undo, setUndo] = useState<{ msg: string; desfazer: () => void } | null>(null);

  /* ─── derivados (nunca em estado — handoff §13) ────────────────────────── */
  /* Gravando, o cartão mostra as tabelas permitidas e a tabela vira id (UC-V397). A do cadastro é
     a do cliente, senão a do local; trocar ou voltar muda `tabelaId`, que reprecifica as linhas. */
  const opcoesTabela = gravacao ? gravacao.tabelas.map((t) => t.nome) : tabelas;
  const idDoCadastro = gravacao ? (cliGravacao?.grupoPrecoId ?? gravacao.tabelaPadraoId) : null;
  const tabelaCadastro = gravacao ? nomeDaTabela(gravacao.tabelas, idDoCadastro) : (cli.tabela ?? tabelas[0]);
  const tabelaAtiva = gravacao ? nomeDaTabela(gravacao.tabelas, tabelaId) : (tabela ?? tabelaCadastro);
  const tabelaTrocada = gravacao ? tabelaId !== idDoCadastro : !!tabela && tabela !== tabelaCadastro;
  const escolherTabela = (nome: string | null) => {
    if (!gravacao) return setTabela(nome);
    setTabelaId(nome === null ? idDoCadastro : (gravacao.tabelas.find((t) => t.nome === nome)?.id ?? tabelaId));
  };

  const subtotal = useMemo(() => submitSafe(itens.reduce((s, l) => s + linhaTotal(l), 0)), [itens]);
  const descAplicado =
    descTipo === 'percentual' ? meioParaCima((subtotal * parseBR(descVal)) / 100, 2) : submitSafe(parseBR(descVal));
  const baseTrib = submitSafe(subtotal - descAplicado);
  /* Bases da comissão — as mesmas da gaveta e do resumo do fechamento. A margem da cena é
     30% fixos da base; gravando não há custo dos produtos na tela, então a margem fica
     desconhecida e a comissão não a usa (UC-V408). */
  const totaisComissao = { bruto: subtotal, liquido: baseTrib, margem: gravacao ? 0 : submitSafe(baseTrib * 0.3) };
  /* Gravando, não há imposto do pedido: o store grava o final_total que recebe, e o
     Create não manda imposto. Os 18% são número de cena do preview. */
  /* A venda reaberta pode ter o imposto da tela antiga: ele está em `fechado` (UC-V457). */
  const vImposto = gravacao ? 0 : submitSafe(baseTrib * 0.18);
  const vFrete = submitSafe(parseBR(frete));
  const vAcr = submitSafe(parseBR(acr));
  const fechado = gravacao
    ? totalDoFechamento({ itens: itens.map(paraGravar), descTipo, descVal, frete, acr, config: gravacao.config, reaberta })
    : null;
  const totalSemSt = fechado ? fechado.total : submitSafe(baseTrib + vImposto + vFrete + vAcr);
  /* O que o arredondamento da empresa somou ao total (UC-V392) — vira linha no resumo. */
  const arredondamento = fechado?.arredondamento ?? 0;
  /* US-SELL-078: o ST entra por cima do total já arredondado, que é a base que a NF-e usa. */
  const stNaVenda = gravacao?.icmsStNaVenda === true;
  const consultaSt = useMemo(
    () => ({
      location_id: gravacao?.locationId ?? null,
      contact_id: contatoDaVenda,
      itens: itens.flatMap((l) =>
        l.ids?.variationId ? [{ variation_id: l.ids.variationId, quantidade: parseBR(l.qtd), valor_unitario: parseBR(l.preco) }] : []),
      total_sem_st: totalSemSt,
      frete: vFrete,
    }),
    [gravacao?.locationId, contatoDaVenda, itens, totalSemSt, vFrete],
  );
  const icmsSt = useIcmsSt(stNaVenda, consultaSt);
  const total = submitSafe(totalSemSt + icmsSt.valor);
  const fechada = edicao?.fechada;
  const pago = fechada ? fechada.recebido : submitSafe(pags.reduce((s, p) => s + parseBR(p.v), 0));
  const saldo = submitSafe(total - pago);
  /* Venda sem item não tem o que cobrar: nem "A receber", nem "Pagamento exato" de zero. */
  const semCobrar = itens.length === 0 && Math.abs(saldo) <= 0.005;
  const payStatus = pago <= 0 ? 'due' : saldo > 0.005 ? 'partial' : 'paid';
  /* Gravando, a alçada é o teto do usuário (users.max_sales_discount_percent), como no Create;
     na cena segue o 10% de exemplo. */
  const acimaDoTeto = gravacao
    ? descontoAcimaDoTeto({ itens: itens.map(paraGravar), descTipo, descVal, descontoMaximo: gravacao.permissoes.descontoMaximo, reaberta })
    : null;
  const alcada = gravacao
    ? acimaDoTeto !== null
    : descTipo === 'percentual' ? parseBR(descVal) > 10 : descAplicado > submitSafe(subtotal * 0.1);
  /* Campo da linha travado pela permissão do usuário (preço e desconto), só gravando. */
  const linhaSemPermissao = (campo: string) =>
    !!gravacao &&
    ((campo === 'preco' && !gravacao.permissoes.editarPreco) || (campo === 'desc' && !gravacao.permissoes.editarDesconto));

  /* UC-V443: na linha da gráfica, quantidade e unitário são da conta do servidor; mudar um deles
     quebraria o total e a venda seria recusada ao gravar. O desconto segue livre. */
  const linhaDaConta = (l: Item, campo: string) => !!l.composicao && (campo === 'qtd' || campo === 'preco');

  const invalidas = itens.filter((l) => parseBR(l.qtd) <= 0 || parseBR(l.preco) <= 0);
  const temInvalida = invalidas.length > 0;

  const atual: Estagio = fsm.find((f) => f.key === estagio) ?? fsm[0] ?? SEM_PIPELINE;
  const idxAtual = fsm.findIndex((f) => f.key === estagio);
  const prox = idxAtual >= 0 && idxAtual < fsm.length - 1 ? fsm[idxAtual + 1] : null;
  /* Fail-secure: papel ausente NEGA, e a tela diz qual falta (handoff §6 regra 2). */
  const temPapel = !atual.role || papeisDoUsuario.includes(atual.role);
  const travada = ['producao', 'faturada', 'entregue'].includes(estagio) || !!fechada?.trava.itensValores;
  const cancelada = estagio === 'cancelada';

  /* F3 abre a consulta de produto (UC-V412). O navegador também usa F3 (procurar na página):
     o preventDefault só acontece quando a consulta de fato abre. Com uma janela aberta
     (lançamento, item, parcelas…) ou a venda travada, o F3 fica com o navegador. */
  useEffect(() => {
    if (travada || cancelada) return;
    const onKey = (e: KeyboardEvent) => {
      if (e.key !== 'F3' || e.defaultPrevented) return;
      if (document.querySelector('[role="dialog"]')) return;
      e.preventDefault();
      setConsultaProdAberta(true);
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [travada, cancelada]);
  /* F2 abre a consulta de clientes, como o botão diz (UC-V479). As mesmas travas do F3. */
  const clienteTravado = !!fechada?.trava.tudo;
  useEffect(() => {
    if (clienteTravado) return;
    const onKey = (e: KeyboardEvent) => {
      if (e.key !== 'F2' || e.defaultPrevented || document.querySelector('[role="dialog"]')) return;
      e.preventDefault();
      setConsultaAberta(true);
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [clienteTravado]);
  const podeExecutar = temPapel && !!prox && !cancelada;

  /* Gravando, a busca é a do Create (/products/list, ProductUtil::filterProduct) e cada
     resultado guarda os ids do cadastro pelo SKU, para a linha levar ao payload. */
  const [daBusca, setDaBusca] = useState<ProdutoCatalogo[]>([]);
  const [buscando, setBuscando] = useState(false);
  const [temMais, setTemMais] = useState(false);
  /* Filtro da consulta F3 (UC-V455). Some ao fechar: a busca do passo 2 não tem categoria. */
  const [categoriaDaConsulta, setCategoriaDaConsulta] = useState('');
  const fecharConsultaDeProduto = () => {
    setConsultaProdAberta(false);
    setCategoriaDaConsulta('');
  };
  const idsPorSku = useRef(new Map<string, IdsDoCadastro>());
  /* Campos em que a busca procura, escolhidos pelo operador (UC-V459). */
  const [camposDaBusca, alternarCampoDaBusca] = useCamposDaBusca();
  const cockpit = useCockpit();
  useEffect(() => {
    if (!gravacao || !buscaPronta(busca, categoriaDaConsulta)) {
      setDaBusca([]);
      setBuscando(false);
      setTemMais(false);
      return;
    }
    setBuscando(true);
    const ctrl = new AbortController();
    const t = setTimeout(async () => {
      // Com tabela, a busca já traz o preço dela (Create: busca com `price_group`, precoDaBusca).
      const q = parametrosDaConsulta(busca, gravacao.locationId, tabelaId, categoriaDaConsulta, camposDaBusca);
      try {
        const res = await fetch(`/products/list?${q}`, {
          headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
          credentials: 'same-origin',
          signal: ctrl.signal,
        });
        const linhas = res.ok ? ((await res.json()) as LinhaDaBusca[]) : [];
        const achados = linhas.slice(0, LIMITE_DA_CONSULTA);
        const resultado: ProdutoCatalogo[] = achados.map((l) => {
            const sku = l.sub_sku || String(l.variation_id);
            /* UC-V443: o preço do m² é o do material; a tabela de preço do cliente, quando tem o produto, vence. */
            const material = l.variation_group_price == null ? gravacao.porMedida?.materiais[l.product_id] : undefined;
            const preco = material?.preco ?? precoDaBusca(l);
            idsPorSku.current.set(sku, {
              productId: l.product_id,
              variationId: l.variation_id,
              enableStock: Number(l.enable_stock) === 1,
              tipoProduto: l.type,
              precoVenda: preco,
              termo: l.name,
            });
            return {
              sku,
              nome: l.variation && l.variation !== 'DUMMY' ? `${l.name} - ${l.variation}` : l.name,
              un: l.unit ?? 'un',
              preco,
              estoque: Number(l.enable_stock) === 1 ? Number(l.qty_available ?? 0) : null,
              // Material por m² que não controla estoque é produto: "serviço" pediria um funcionário e confundiria quem vende (UC-V469).
              tipo: Number(l.enable_stock) === 1 || gravacao.porMedida?.materiais[l.product_id] ? 'produto' : 'servico',
              // Em branco no cadastro, o SKU que já é um EAN faz as vezes dele, como na nota fiscal.
              ean: l.ean || (ehGtin(l.sub_sku) ? l.sub_sku : null),
              fabrica: null,
              categoria: null,
            };
          });
        setDaBusca(resultado);
        setTemMais(linhas.length > LIMITE_DA_CONSULTA);
        setBuscando(false);
        /* Categoria (UC-V426) e código de fábrica (UC-V454) do "Consultar produto… F3": o
           /products/list não os seleciona. Uma rota só de leitura da V3 completa os dois pelos
           ids que a busca achou, só do business da sessão. Preço e estoque continuam os da busca. */
        const ids = [...new Set(achados.map((l) => l.product_id).filter((id) => Number(id) > 0))];
        if (ids.length > 0) {
          const qs = new URLSearchParams();
          ids.forEach((id) => qs.append('ids[]', String(id)));
          achados.forEach((l) => qs.append('variacoes[]', String(l.variation_id)));
          const rc = await fetch(`/sells/create-v3/categorias-de-produtos?${qs.toString()}`, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            signal: ctrl.signal,
          });
          if (rc.ok) {
            const { categorias = {}, fabricas = {} } = ((await rc.json()) ?? {}) as {
              categorias?: Record<string, string>;
              fabricas?: Record<string, string[]>;
            };
            setDaBusca(
              resultado.map((p, i) => {
                const codigos = fabricas[String(achados[i]?.variation_id)] ?? [];
                return {
                  ...p,
                  categoria: categorias[String(achados[i]?.product_id)] ?? null,
                  fabrica: codigoDeFabrica(codigos, busca),
                  fabricas: codigos,
                };
              }),
            );
          }
        }
      } catch {
        /* busca cancelada ou rede fora: fica a lista anterior */
        if (!ctrl.signal.aborted) setBuscando(false);
      }
    }, 250);
    return () => {
      clearTimeout(t);
      ctrl.abort();
    };
  }, [busca, gravacao, tabelaId, categoriaDaConsulta, camposDaBusca]);

  /* Trocou a tabela (no cartão ou pelo cliente): refaz a busca de cada linha com o grupo novo e
     troca o preço — o `handlePriceGroupChange` do Create (UC-V398). Trocou a loja (UC-V470): o saldo
     passa a ser o dela, e o preço só muda se a tabela mudar. A primeira passada é a montagem. */
  const lojaId = gravacao?.locationId ?? null;
  const aplicada = useRef({ tabelaId, lojaId });
  useEffect(() => {
    if (!gravacao || (aplicada.current.tabelaId === tabelaId && aplicada.current.lojaId === lojaId)) return;
    const mudouTabela = aplicada.current.tabelaId !== tabelaId;
    const mudouLoja = aplicada.current.lojaId !== lojaId;
    /* A linha da gráfica não troca de preço sozinha: o unitário dela leva perda e acabamento (UC-V443). */
    const daGrafica = mudouTabela ? itens.filter((l) => l.composicao).length : 0;
    const avisoDaGrafica = daGrafica > 0 ? `${daGrafica} linha(s) de material mantiveram o preço: para usar a tabela nova, lance de novo.` : null;
    const linhas = itens.filter((l) => l.ids && (mudouLoja || !l.composicao));
    if (linhas.length === 0) {
      aplicada.current = { tabelaId, lojaId };
      setAvisoPreco(avisoDaGrafica);
      return;
    }
    let vivo = true;
    setReprecificando(true);
    void Promise.all(
      linhas.map(async (l) => {
        try {
          const ids = l.ids as IdsDoCadastro;
          const res = await fetch(`/products/list?${parametrosDaBusca(ids.termo, gravacao.locationId, tabelaId)}`, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
          });
          const achada = res.ok ? ((await res.json()) as LinhaDaBusca[]).find((r) => r.variation_id === ids.variationId) : undefined;
          return achada ? ([ids.variationId, achada] as const) : null;
        } catch {
          return null;
        }
      }),
    ).then((pares) => {
      if (!vivo) return;
      aplicada.current = { tabelaId, lojaId };
      const achadas = new Map(pares.filter((x): x is readonly [number, LinhaDaBusca] => x !== null));
      const novos = new Map(mudouTabela ? [...achadas].map(([id, a]) => [id, precoDaBusca(a)] as const) : []);
      const faltam = linhas.filter((l) => !achadas.has((l.ids as IdsDoCadastro).variationId));
      const mantidas = faltam.filter((l) => !l.composicao).length;
      setAvisoPreco(
        mudouLoja && faltam.length > 0
          ? `${faltam.length} item(ns) não apareceram na busca desta loja: confira antes de salvar.`
          : mudouTabela && mantidas > 0
            ? `${mantidas} linha(s) mantiveram o preço anterior: a busca não devolveu o preço da tabela.`
            : avisoDaGrafica,
      );
      setItens((s) => {
        const r = aplicarPrecos(
          s.map((l) => ({ ...l, variationId: l.composicao ? null : (l.ids?.variationId ?? null) })),
          novos,
          fmtBR,
        );
        return r.itens.map(({ variationId, ...l }) => {
          const preco = variationId && !l.composicao ? novos.get(variationId) : undefined;
          const naLoja = mudouLoja && l.ids ? achadas.get(l.ids.variationId) : undefined;
          return {
            ...l,
            ...(preco !== undefined && l.ids ? { ids: { ...l.ids, precoVenda: preco } } : {}),
            ...(naLoja ? { estoque: Number(naLoja.enable_stock) === 1 ? Number(naLoja.qty_available ?? 0) : null } : {}),
          };
        });
      });
      setReprecificando(false);
    });
    return () => {
      vivo = false;
      setReprecificando(false);
    };
    // Só a troca de tabela ou de loja dispara; os itens são lidos no momento da troca, como no Create.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [tabelaId, lojaId]);

  /* UC-V470: a loja nova traz as tabelas e o saldo dela; cliente, itens e o que foi digitado ficam. */
  const lojas = gravacao?.lojas ?? [];
  const trocarLoja = (id: string) =>
    router.get('/sells/create-v3', { loja: id }, {
      only: ['gravacao'],
      preserveState: true,
      preserveScroll: true,
      replace: true,
      onStart: () => setReprecificando(true),
      onSuccess: (page) => {
        const nova = (page.props as unknown as Props).gravacao;
        if (nova) setTabelaId(cliGravacao?.grupoPrecoId ?? nova.tabelaPadraoId);
      },
      onFinish: () => setReprecificando(false),
    });

  const achados = gravacao
    ? daBusca
    : busca
      ? catalogo.filter((p) => (p.nome + p.sku + (p.ean ?? '') + (p.fabrica ?? '')).toLowerCase().includes(busca.toLowerCase()))
      : [];
  /* Balcão sem mouse (UC-V461). Com a consulta F3 aberta, o Enter é dela. */
  const buscaRef = useRef<HTMLInputElement>(null);
  useAtalhoBusca(buscaRef);
  /* Gravou: o cursor volta à busca para a próxima venda (UC-V479). No toque não, para o teclado não cobrir a tela. */
  const gravouAgora = vendaSalva?.id;
  useEffect(() => {
    if (gravouAgora && window.matchMedia?.('(pointer: fine)').matches) buscaRef.current?.focus({ preventScroll: true });
  }, [gravouAgora]);
  const listaDaBusca = achados.slice(0, 12);
  const { destacado, aoTeclar: teclarNaBusca } = useTecladoDaBusca({
    busca,
    achados: listaDaBusca,
    buscando: buscando && !consultaProdAberta,
    aoEscolher: setLancando,
    aoLimpar: () => setBusca(''),
  });
  useEffect(() => {
    document.getElementById(`v3-achado-${destacado}`)?.scrollIntoView?.({ block: 'nearest' });
  }, [destacado]);
  /* Filtro da consulta F3 (UC-V455): gravando, as categorias do cadastro; sem gravar, as da cena. */
  const categoriasDaConsulta: OpcaoDeCategoria[] = gravacao
    ? (gravacao.categorias ?? []).map((c) => ({ id: String(c.id), nome: c.nome }))
    : [...new Set(catalogo.flatMap((p) => p.categoria ?? []))].sort((a, b) => a.localeCompare(b, 'pt-BR')).map((nome) => ({ id: nome, nome }));
  const naConsulta = gravacao
    ? achados
    : (busca ? achados : catalogo).filter((p) => !categoriaDaConsulta || p.categoria === categoriaDaConsulta);

  const [gravando, setGravando] = useState(false);
  const [erroGravar, setErroGravar] = useState<string | null>(null);
  /* Transporte da gaveta "Entrega e frete", gravando (UC-V409). */
  const [transporte, setTransporte] = useState<TransporteDaVenda | undefined>(undefined);
  const primeiroTransporte = useRef<string | undefined>(undefined);
  /* UC-V467: a venda fechada como a tela a abriu, para saber o que a pessoa mudou quando há nota. */
  const pedidoAoAbrir = useRef<Record<string, unknown> | null>(null);
  /* Mudou o total de uma venda em parcelas: elas são refeitas, na mesma quantidade e a partir do primeiro vencimento em aberto. */
  const parcelasDaVenda = fechada?.carne?.parcelas ?? [];
  const totalMudou = !!edicao?.valores && Math.abs(total - edicao.valores.total) > 0.004;
  const refazParcelas = parcelasDaVenda.length > 0 && totalMudou;
  const [quantasParcelas, setQuantasParcelas] = useState(String(parcelasDaVenda.length || 1));
  const [primeiroVencimento, setPrimeiroVencimento] = useState(parcelasDaVenda[0]?.vencimento ?? '');
  /* `orcamento`: "Salvar como orçamento" grava pelo mesmo /pos com status de orçamento (UC-V401). */
  const vendaDaTela = (orcamento: boolean) => {
    if (!gravacao) return null;
    const agora = new Date();
    const dois = (n: number) => String(n).padStart(2, '0');
    return {
      locationId: gravacao.locationId,
      contactId: cliGravacao?.id ?? gravacao.contactId,
      transactionDate: `${dois(agora.getDate())}/${dois(agora.getMonth() + 1)}/${agora.getFullYear()} ${dois(agora.getHours())}:${dois(agora.getMinutes())}`,
      itens: itens.map(paraGravar),
      descTipo,
      descVal,
      acr,
      acrMotivo,
      frete,
      // Sem sell.payments o Blade não mostra a seção de pagamento: a venda vai a prazo (UC-V396).
      pagamentos: semPagamento || bonificacao ? [] : pags.map((p) => ({ m: p.m, v: p.v })),
      descontoMaximo: gravacao.permissoes.descontoMaximo,
      prazo: prazoEfetivo,
      // Sem cobrança não há prazo a exigir.
      config: bonificacao ? { ...gravacao.config, prazoObrigatorio: false } : gravacao.config,
      numero,
      bonificacao: bonificacao && !edicao,
      comissionadoId,
      sinal: cliGravacao?.sinal ?? '',
      tabelaId,
      orcamento,
      notas: { venda: notaVenda, interna: notaInterna },
      transporte,
      reaberta,
      parcelas: bonificacao ? 0 : parcelas.length,
      // UC-V436: com as contas do Financeiro na tela, o plano grava; sem elas, recusa como antes.
      ...(gravacao.contas ? { planoDeParcelas: bonificacao ? [] : parcelas, contas: gravacao.contas } : {}),
      formas: gravacao.formasDePagamento ?? [],
      beneficiarios: beneficiarios.length,
      creditoCliente: cliGravacao?.credito ?? 0,
      ...(stNaVenda ? { icmsSt: icmsSt.valor } : {}),
    };
  };
  const pedidoDaEdicao = (orcamento: boolean) => {
    const venda = vendaDaTela(orcamento);
    if (!venda || !edicao) return null;
    return montarPayloadEdicaoVenda(venda, {
      saleId: edicao.saleId,
      base: edicao.base,
      converter: !orcamento && !fechada,
      ...(fechada
        ? {
            fechada: true,
            versao: fechada.versao,
            refazerParcelas: refazParcelas ? { quantidade: Math.max(1, Number(quantasParcelas) || 1), primeiro: primeiroVencimento } : null,
          }
        : {}),
    });
  };
  useEffect(() => {
    if (!fechada?.trava.tudo) return;
    const e = pedidoDaEdicao(false);
    if (e?.ok) pedidoAoAbrir.current = e.payload;
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);
  /* A gaveta de entrega só manda o transporte quando abre: o que ela manda primeiro é o que estava gravado. */
  const receberTransporte = useCallback((t: TransporteDaVenda) => {
    setTransporte((antes) => {
      if (antes === undefined) primeiroTransporte.current = JSON.stringify(t);
      if (antes === undefined && pedidoAoAbrir.current) Object.assign(pedidoAoAbrir.current, camposDoTransporte(t));
      return t;
    });
  }, []);
  /* A recusa (limite, desconto, prazo) some quando a pessoa corrige a venda, e só então (UC-V482).
     Compara o que a venda vale, e não o texto: sair do campo troca "3" por "3,00", e abrir a entrega traz o que já estava. */
  const vendaRecusada = !erroGravar ? null : JSON.stringify(
    { ...vendaDaTela(false), transactionDate: null, quantasParcelas, primeiroVencimento, transporte: JSON.stringify(transporte) === primeiroTransporte.current ? null : transporte },
    (_, v: unknown) => (typeof v === 'string' && /^(-?[\d.]+(,\d*)?)?$/.test(v) ? parseBR(v) : v),
  );
  const recusadaCom = useRef<string | null>(null);
  useEffect(() => {
    if (vendaRecusada !== null && recusadaCom.current !== null && vendaRecusada !== recusadaCom.current) setErroGravar(null);
    recusadaCom.current = vendaRecusada;
  }, [vendaRecusada]);
  const gravar = (orcamento = false) => {
    if (!gravacao) return;
    /* Orçamento reaberto (UC-V419/V420): o mesmo update de sempre, PUT /pos/{id}. "Salvar como
       orçamento" mantém o status; "Transformar em venda" (orcamento=false) muda para final. */
    if (edicao) {
      const e = pedidoDaEdicao(orcamento);
      if (!e) return;
      if (!e.ok) {
        setErroGravar(e.motivo);
        return;
      }
      if (pedidoAoAbrir.current && mudouForaDosTextos(e.payload, pedidoAoAbrir.current)) {
        setErroGravar(`${fechada?.trava.motivo ?? ''} Por enquanto só mudam as observações, o endereço de entrega, o rastreio e quem recebeu.`.trim());
        return;
      }
      setErroGravar(null);
      router.put(e.url, e.payload as never, {
        onStart: () => setGravando(true),
        onFinish: () => setGravando(false),
        onError: (errs) => setErroGravar(Object.values(errs)[0] ?? (fechada ? 'A venda não foi gravada.' : 'O orçamento não foi gravado.')),
        /* A recusa do update volta como aviso, não como erro de campo: o motivo aparece aqui e o que a pessoa digitou fica. */
        onSuccess: (page) => {
          const recusa = recusaDoServidor(page);
          if (recusa) setErroGravar(recusa);
        },
        preserveState: (page) => recusaDoServidor(page) !== null || Object.keys(page.props.errors ?? {}).length > 0,
      });
      return;
    }
    const venda = vendaDaTela(orcamento);
    if (!venda) return;
    const r = montarPayloadVenda(venda);
    if (!r.ok) {
      setErroGravar(r.motivo);
      return;
    }
    setErroGravar(null);
    router.post('/pos', r.payload as never, {
      onStart: () => setGravando(true),
      onFinish: () => setGravando(false),
      onError: (errs) => setErroGravar(Object.values(errs)[0] ?? 'A venda não foi gravada.'),
      /* UC-V448: gravado, a resposta é esta mesma Page reaberta com o orçamento. Sem isto o estado
         antigo ficaria (linhas sem `sellLineId`) e "Transformar em venda" duplicaria os itens. */
      preserveState: 'errors',
    });
  };

  const setLinha = (k: number, campo: keyof Item, v: string) =>
    setItens((s) => s.map((l) => (l.k === k ? { ...l, [campo]: v } : l)));
  /* UC-V425: ao sair da célula, quantidade e unitário ficam nas casas da empresa. O que a célula
     mostra é o que grava: o total da linha e o da venda usam este mesmo texto. */
  const casas = gravacao?.config.casas ?? CASAS_PADRAO;
  const ajustarCasas = (k: number, campo: 'qtd' | 'preco' | 'desc' | 'acr', v: string) => {
    const linha = itens.find((l) => l.k === k);
    if (campo === 'qtd') {
      /* A quantidade que saiu das medidas não perde a terceira casa por passar o cursor nela (UC-V464). */
      setLinha(k, campo, fmtQtd(parseBR(v), linha?.dimensoes ? casasDaQuantidadeMedida(parseBR(v), linha.un, casas.quantidade) : casas.quantidade));
    }
    if (campo === 'preco') setLinha(k, campo, fmtUnit(parseBR(v), casas.unitario));
    /* UC-V441: desconto em R$ é dinheiro, sai com 2 casas como o valor unitário do PDV. */
    if (campo === 'desc' && linha?.descTipo === 'fixo') setLinha(k, campo, fmtBR(parseBR(v)));
  };
  /* UC-V441: trocar entre % e R$ zera o desconto da linha — o mesmo número não quer dizer o
     mesmo nas duas unidades, e converter arredondaria um valor que o operador não digitou. */
  const trocarTipoDescontoDaLinha = (k: number) =>
    setItens((s) => s.map((l) => (l.k === k
      ? { ...l, descTipo: l.descTipo === 'fixo' ? 'percentual' : 'fixo', desc: l.descTipo === 'fixo' ? '0' : '0,00' }
      : l)));

  const removerItem = (l: Item) => {
    const pos = itens.indexOf(l);
    setItens((s) => s.filter((x) => x.k !== l.k));
    setUndo({
      msg: `Item removido — ${l.nome}`,
      desfazer: () =>
        setItens((s) => {
          const c = [...s];
          c.splice(pos, 0, l);
          return c;
        }),
    });
  };

  /* UC-V451: peça com reserva de outra venda ou OS. Só gravando; o próprio orçamento reaberto não conta contra si. */
  const variacaoLancando = lancando ? (idsPorSku.current.get(lancando.sku)?.variationId ?? null) : null;
  const reservadas = usePecasReservadas(gravacao?.locationId ?? null, [...itens.map((l) => l.ids?.variationId), variacaoLancando], {
    venda: edicao?.saleId,
  });
  const naVenda = (variacao: number | null | undefined) =>
    variacao ? itens.reduce((n, l) => (l.ids?.variationId === variacao ? n + parseBR(l.qtd) : n), 0) : 0;

  /* O lançamento é o passo entre ESCOLHER e ENTRAR na venda (handoff, onda 1).
     A busca não adiciona direto porque em item dimensional a quantidade é
     DERIVADA das medidas — deixar o operador calcular a área de cabeça é onde
     nasce quantidade errada, e quantidade errada é estoque e valor errados. */
  const adicionarLancado = (item: ItemLancado) => {
    const ids = idsPorSku.current.get(item.sku);
    /* Gravando, o mesmo produto soma na linha conforme `item_addition_method` (UC-V388). */
    const comoLinha = (l: Item) => ({ ...l, variationId: l.ids?.variationId });
    /* Item com medidas é sempre linha própria: somar peças de medidas diferentes perderia as medidas. */
    const alvo = gravacao && !item.dimensoes
      ? linhaParaSomar(itens.map(comoLinha), { ...item, variationId: ids?.variationId }, gravacao.config.somaNaLinha)
      : -1;
    const antes = alvo >= 0 ? itens[alvo] : undefined;
    if (antes) {
      setItens((s) => s.map((l) => (l.k === antes.k ? { ...l, qtd: fmtQtd(parseBR(l.qtd) + parseBR(item.qtd), casas.quantidade) } : l)));
      setLancando(null);
      setBusca('');
      setUndo({
        msg: `Quantidade somada — ${item.nome}`,
        desfazer: () => setItens((s) => s.map((l) => (l.k === antes.k ? { ...l, qtd: antes.qtd } : l))),
      });
      return;
    }
    const k = Date.now();
    setItens((s) => [
      ...s,
      {
        k,
        sku: item.sku,
        nome: item.nome,
        un: item.un,
        medidas: item.medidas,
        qtd: item.qtd,
        preco: item.preco,
        desc: item.desc,
        acr: item.acr,
        estoque: item.estoque,
        ids,
        ...camposDeProducao(item),
        dimensoes: item.dimensoes ?? null,
        executanteId: item.executanteId ?? null,
        composicao: item.composicao ?? null,
      },
    ]);
    setLancando(null);
    setBusca('');
    setUndo({
      msg: `Item adicionado — ${item.nome}`,
      desfazer: () => setItens((s) => s.filter((x) => x.k !== k)),
    });
  };

  /* Espelha `ExecuteStageActionService::execute` — nunca UPDATE direto no
     estágio (ADR 0143 · trait GuardsFsmTransitions). Aqui é memória, mas a
     FORMA é a do backend de propósito: transição só por ação nomeada. */
  const executarAcao = () => {
    /* Gravando, a ação é "Salvar como orçamento", que grava de verdade, e a venda nasce no
       estágio do InitialStageResolver (quote_sent). O pipeline de 7 etapas é da cena e não vem
       gravando (UC-V406): a alçada é a da própria tela, que já exige sell.create no controller. */
    if (gravacao) {
      gravar(true);
      return;
    }
    if (!podeExecutar || !prox) return;
    setHistorico((h) => [...h, { acao: atual.acao ?? '—', de: atual.key, para: prox.key }]);
    setEstagio(prox.key);
  };

  /* UC-V443: material ligado ao produto que está sendo lançado. */
  const graficaDoLancamento = useMemo(() => {
    const productId = lancando ? idsPorSku.current.get(lancando.sku)?.productId : undefined;
    const material = productId ? gravacao?.porMedida?.materiais[productId] : undefined;
    return productId && material ? { productId, material, acabamentos: gravacao?.porMedida?.acabamentos ?? [] } : null;
  }, [lancando, gravacao]);

  const podeFinalizar = itens.length > 0 && !temInvalida && !gravando && !reprecificando && !icmsSt.calculando;
  /* Ctrl/⌘+Enter finaliza, como na venda comum e com a mesma peça (UC-V461). */
  useAtalhoGravar(() => gravar(), podeFinalizar && !!gravacao && !(edicao && !fechada && !edicao.podeConverter));

  /* ─── COLUNA DE TRABALHO ───────────────────────────────────────────────── */
  const esquerda = (
    <Stack gap={3} className="min-w-0">
      {cancelada ? (
        <Aviso tom="destructive" titulo="Venda cancelada">
          O cancelamento rodaria <code>LiberarReserva</code> — o estoque desta venda voltaria ao saldo. Venda
          cancelada não recebe alteração nem ação de fluxo: para retomar, <b>duplique</b>; para acertar valor
          faturado, lance uma <b>devolução</b>.
        </Aviso>
      ) : (
        travada && (fechada ? (
          <Aviso tom="warning" titulo={fechada.trava.tudo ? 'Só os textos podem mudar' : 'Itens e valores travados'}>
            {fechada.trava.motivo}
            {!fechada.trava.tudo && ' Observações, entrega e instruções de produção seguem livres.'}
          </Aviso>
        ) : (
          <Aviso tom="warning" titulo={`Venda ${atual.label.toLowerCase()} — itens e valores travados`}>
            De <b>Em produção</b> em diante o estoque já está comprometido: mudar quantidade ou preço aqui
            adulteraria venda em curso. O caminho é <b>Reabrir para correção</b>, que entra no histórico.
          </Aviso>
        ))
      )}

      {/* ─── Passo 1 · Cliente ───────────────────────────────────────────── */}
      <Sec
        title={
          <>
            <Passo n={1} />
            Cliente
          </>
        }
        hue="primary"
        pad={12}
        right={
          /* Gravando, a consulta busca no cadastro de verdade e o cliente escolhido vai no
             payload (UC-V393); sem gravar, a lista é a da cena. */
          <Button type="button" variant="outline" size="sm" disabled={clienteTravado} onClick={() => setConsultaAberta(true)}>
            Consultar cadastro… F2
          </Button>
        }
      >
        <Inline gap={3} align="end" className="flex-wrap">
          <div className="w-[104px] flex-none">
            <Label htmlFor="v3-cod" className="mb-1 block text-[10.5px] font-semibold uppercase tracking-[.04em] text-muted-foreground">
              Código
            </Label>
            {/* `w-full` explícito: o <Input> do DS tem largura natural ~157px e
                estourava 53px sobre o campo vizinho dentro deste wrapper de
                104px (medido no harness a 1280 — a largura da Larissa). */}
            <Input id="v3-cod" readOnly value={cli.cod} className="w-full font-mono" />
          </div>
          <div className="min-w-[240px] flex-1">
            <Label htmlFor="v3-cli" className="mb-1 block text-[10.5px] font-semibold uppercase tracking-[.04em] text-muted-foreground">
              Cliente / destinatário
            </Label>
            <Input id="v3-cli" readOnly value={cli.nome} />
          </div>
          {lojas.length > 1 && (
            <div className="w-[170px] flex-none">
              <Label htmlFor="v3-loja" className="mb-1 block text-[10.5px] font-semibold uppercase tracking-[.04em] text-muted-foreground">
                Loja
              </Label>
              <Select value={String(gravacao?.locationId ?? '')} disabled={!!edicao || gravando || reprecificando} onValueChange={trocarLoja}>
                <SelectTrigger id="v3-loja" className="w-full [&>[data-slot=select-value]]:truncate">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent container={cockpit}>
                  {lojas.map((l) => (
                    <SafeSelectItem key={l.id} value={String(l.id)}>{l.nome}</SafeSelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
          )}
          {gravacao?.permissoes.numeroDaVenda && (
            <div className="w-[120px] flex-none">
              <Label htmlFor="v3-numero" className="mb-1 block text-[10.5px] font-semibold uppercase tracking-[.04em] text-muted-foreground">
                Nº da venda
              </Label>
              <Input
                id="v3-numero"
                value={numero}
                maxLength={50}
                disabled={!!fechada?.trava.tudo}
                placeholder="Automático"
                onChange={(e) => setNumero(e.target.value)}
                className="w-full font-mono"
              />
            </div>
          )}
        </Inline>

        <button
          type="button"
          onClick={() => setDestAberto(!destAberto)}
          aria-expanded={destAberto}
          className="mt-2 inline-flex cursor-pointer items-center gap-2 py-1 text-[11.5px] font-semibold leading-none text-primary max-sm:flex-wrap max-sm:text-left"
        >
          <ChevronDown aria-hidden size={14} className={cn('flex-none transition-transform', destAberto && 'rotate-180')} />
          Detalhes do destinatário
          {!destAberto && (
            <span className="font-normal text-muted-foreground">
              {[cli.doc, [cli.cidade, cli.uf].filter((t) => t && t !== '—').join('/')].filter((t) => t && t !== '—').join(' · ')}
            </span>
          )}
        </button>

        {destAberto && (
          <Grid gap={3} className="mt-3 sm:grid-cols-2 lg:grid-cols-4">
            {[
              ['CNPJ / CPF', cli.doc],
              ['Inscrição estadual', cli.ie],
              ['Inscrição municipal', cli.im ?? '—'],
              ['Regime tributário', cli.regime],
              ['Situação de ICMS', rotuloIcmsLongo(cli.contrib)],
              ['Telefone', cli.fone],
              ['E-mail', cli.email],
              ['E-mail da NF-e', cli.emailNfe],
              ['Pessoa de contato', cli.contato],
              ['Endereço', cli.endereco],
              ['Cidade / UF', `${cli.cidade}/${cli.uf}`],
              ['Grupo de preço', cli.grupo],
              ['Prazo de pagamento', cli.prazo],
              ['Marcadores fiscais', marcadorIss(cli.issRetido)],
            ].map(([rotulo, valor]) => (
              <div key={rotulo}>
                <Lbl>{rotulo}</Lbl>
                <span className="block truncate text-[12.5px] leading-[1.4] text-foreground" title={valor}>
                  {valor || '—'}
                </span>
              </div>
            ))}
            {/* "Abrir cadastro completo" da âncora: o cadastro do cliente numa aba nova, para a
                venda montada não se perder (a V3 não guarda rascunho). */}
            {contatoDaVenda && (
              <div className="self-end">
                <a
                  href={`/contacts/${contatoDaVenda}`}
                  target="_blank"
                  rel="noopener noreferrer"
                  className="text-[11.5px] font-semibold text-primary underline-offset-2 hover:underline"
                >
                  Abrir cadastro completo
                </a>
              </div>
            )}
          </Grid>
        )}

        <p className="mt-3 text-[11.5px] leading-[1.45] text-muted-foreground">
          {cli.padrao
            ? `Venda nova começa em ${cli.nome} — é o padrão do balcão.`
            : `Grupo de preço, prazo e endereço de entrega vêm do cadastro de ${cli.nome}.`}
        </p>
      </Sec>

      {/* ─── Passo 2 · Itens ─────────────────────────────────────────────── */}
      <Sec
        title={
          <>
            <Passo n={2} />
            Itens
            {/* Contagem ao lado do título, como a âncora (`sells-create.jsx`: span mono 600 11.5px). */}
            <span className="ml-2 font-mono text-[11.5px] font-semibold leading-none text-muted-foreground">
              {itens.length}
            </span>
          </>
        }
        hue="primary"
        pad={0}
        right={
          <Inline gap={2} align="center">
            {/* Ordem e forma da âncora: "Colunas (n)" e "Consultar produto… F3", os dois botões pequenos. */}
            <Button type="button" variant="outline" size="sm" onClick={() => setColunasAberto(true)}>
              {`Colunas (${doGrid.length})`}
            </Button>
            {!travada && !cancelada && (
              <Button type="button" variant="outline" size="sm" onClick={() => setConsultaProdAberta(true)}>
                Consultar produto… F3
              </Button>
            )}
          </Inline>
        }
      >
        {!travada && !cancelada && (
          <div className="relative border-b border-border bg-muted/40 p-3">
            <Inline gap={2} align="center">
              <Input
                ref={buscaRef}
                value={busca}
                onChange={(e) => setBusca(e.target.value)}
                onKeyDown={teclarNaBusca}
                role="combobox"
                aria-label="Buscar produto"
                aria-expanded={listaDaBusca.length > 0 && !consultaProdAberta}
                aria-controls="v3-achados"
                aria-activedescendant={listaDaBusca.length > 0 && !consultaProdAberta ? `v3-achado-${destacado}` : undefined}
                placeholder="Buscar produto por nome, SKU, lote ou código de barras…"
              />
              {gravacao && (
                <CamposDaBusca campos={camposDaBusca} onAlternar={alternarCampoDaBusca} nomes={gravacao.nomesDosCampos} container={cockpit}>
                  <Button type="button" variant="outline" size="sm" className="shrink-0" aria-label="Configurar campos de busca" title="Configurar campos de busca">
                    <SlidersHorizontal className="h-4 w-4" />
                  </Button>
                </CamposDaBusca>
              )}
            </Inline>
            {listaDaBusca.length > 0 && !consultaProdAberta && (
              /* Em fluxo, não flutuando: o cartão corta o que passa dele, e a lista ficava escondida. */
              <div id="v3-achados" role="listbox" aria-label="Produtos encontrados" className="mt-2 max-h-80 overflow-y-auto rounded-lg border border-border bg-popover shadow-sm">
                {listaDaBusca.map((p, i) => (
                  <button
                    key={p.sku}
                    id={`v3-achado-${i}`}
                    type="button"
                    role="option"
                    aria-selected={i === destacado}
                    tabIndex={-1}
                    onClick={() => setLancando(p)}
                    className={cn(
                      'inline-flex w-full cursor-pointer items-center gap-3 border-b border-border/60 px-3 py-2 text-left text-[13.5px] leading-[1.3] last:border-b-0 hover:bg-muted',
                      i === destacado && 'bg-muted',
                    )}
                  >
                    <b className="font-semibold">{p.nome}</b>
                    <span className="font-mono text-[11.5px] leading-none text-muted-foreground">{p.sku}</span>
                    <span className="ml-auto font-mono text-[12.5px] font-semibold leading-none">
                      {brl(p.preco)}/{p.un}
                    </span>
                    {p.estoque !== null ? (
                      <Pill tom={p.estoque > 50 ? 'success' : 'warning'} mono>
                        {num(p.estoque, 1)} {p.un}
                      </Pill>
                    ) : (
                      <Pill mono>{p.tipo === 'servico' ? 'serviço' : 'sem controle de estoque'}</Pill>
                    )}
                  </button>
                ))}
                <p className="border-t border-border bg-muted px-3 py-2 text-[11.5px] leading-[1.4] text-muted-foreground">
                  Escolher <b>não adiciona direto</b> — abre o lançamento, onde a quantidade de item dimensional vem
                  das medidas e o preço passa pelo piso da tabela.
                </p>
              </div>
            )}
          </div>
        )}

        {/* `relative`: o texto só para leitor de tela é absoluto e, sem ele, alargava a página no celular. */}
        <div className="relative overflow-x-auto">
          <table className="w-full min-w-[560px] border-separate border-spacing-0 text-[13.5px] leading-[1.4]">
            <thead>
              <tr>
                {visiveis.map((c) => (
                  <th
                    key={c.k}
                    className={cn(
                      'whitespace-nowrap border-b border-border bg-card px-3 py-2 text-[10.5px] font-semibold uppercase leading-none tracking-[.05em] text-muted-foreground',
                      alinhaADireita(c.k) ? 'text-right' : 'text-left',
                      c.k === 'total' && TOTAL_FIXO,
                    )}
                  >
                    {c.label}
                  </th>
                ))}
                {/* A sombra à esquerda não é adorno: é o que avisa que há coluna
                    rolando POR BAIXO da coluna fixa. Vai em `style` com color-mix
                    sobre token (nunca `rgba()` cru — R1 do ui:lint, e cor crua não
                    acompanha o tema escuro). */}
                <th
                  style={{ boxShadow: SOMBRA_COLUNA_FIXA }}
                  className="right-0 min-w-[116px] whitespace-nowrap border-b border-border bg-card px-3 sm:sticky py-2 text-center text-[10.5px] font-semibold uppercase leading-none tracking-[.05em] text-muted-foreground"
                >
                  Ações
                </th>
              </tr>
            </thead>
            <tbody>
              {itens.map((l) => {
                const ruim = parseBR(l.qtd) <= 0 || parseBR(l.preco) <= 0;
                return (
                  <tr key={l.k} className={cn(ruim && 'bg-destructive-soft/40')}>
                    {visiveis.map((c) => {
                      /* Produto e total são compostos aqui: o primeiro junta nome+SKU+medidas,
                         o segundo é dinheiro derivado — e dinheiro não sai do domínio de colunas. */
                      if (c.k === 'produto') {
                        return (
                          <td key={c.k} className="min-w-[184px] border-b border-border/60 px-3 py-2 sm:min-w-[206px]">
                            <b className="font-semibold">{l.nome}</b>
                            <span className="block font-mono text-[11.5px] text-muted-foreground">
                              {l.sku} · {unidadeDeMedida(l.un)}
                            </span>
                            {l.medidas && <span className="block text-[11.5px] text-muted-foreground">{l.medidas}</span>}
                            <AvisoPecaReservada reserva={reservadas[String(l.ids?.variationId)]} pedida={naVenda(l.ids?.variationId)} />
                          </td>
                        );
                      }
                      if (c.k === 'total') {
                        return (
                          <td
                            key={c.k}
                            className={cn('border-b border-border/60 bg-card px-3 py-2 text-right font-mono font-semibold tabular-nums', TOTAL_FIXO)}
                          >
                            {fmtBR(linhaTotal(l))}
                          </td>
                        );
                      }
                      if (ehEditavel(c.k)) {
                        const campo = c.k as 'qtd' | 'preco' | 'desc' | 'acr';
                        const bloqueada = travada || cancelada || linhaSemPermissao(campo) || linhaDaConta(l, campo);
                        return (
                          <td key={c.k} className="min-w-[92px] border-b border-border/60 px-2 py-1">
                            <Inline gap={1} align="center">
                            {/* UC-V441: gravando, o desconto da linha escolhe % ou R$ por unidade. */}
                            {campo === 'desc' && gravacao && (
                              <button
                                type="button"
                                disabled={bloqueada}
                                onClick={() => trocarTipoDescontoDaLinha(l.k)}
                                aria-label={`Desconto de ${l.nome} em ${l.descTipo === 'fixo' ? 'reais' : 'percentual'} — trocar`}
                                title={l.descTipo === 'fixo' ? 'Desconto em R$ por unidade — clique para %' : 'Desconto em % — clique para R$ por unidade'}
                                className="inline-flex h-[34px] shrink-0 cursor-pointer items-center rounded-md border border-input bg-card px-1.5 font-mono text-[11.5px] font-semibold text-muted-foreground hover:text-foreground disabled:cursor-default disabled:opacity-60"
                              >
                                {l.descTipo === 'fixo' ? 'R$' : '%'}
                              </button>
                            )}
                            <input
                              value={l[campo] ?? '0'}
                              readOnly={bloqueada}
                              title={linhaDaConta(l, campo) ? 'Vem do cadastro de materiais. Para mudar, remova o item e lance de novo.' : undefined}
                              inputMode="decimal"
                              aria-label={`${c.label} — ${l.nome}`}
                              onChange={(e) => setLinha(l.k, campo, e.target.value)}
                              onBlur={(e) => {
                                if (!bloqueada) ajustarCasas(l.k, campo, e.target.value);
                              }}
                              className={cn(
                                // Mesma caixa do resto da tela (34,19px derivados). No protótipo
                                // a célula editável da tabela é `cellNum`, que também usa `.dsfa`
                                // — a tabela NÃO tem campo menor; o que a compacta é o padding do
                                // `<td>` (`4px 8px` lá, `px-2 py-1` aqui — já idênticos).
                                'w-full min-w-0 rounded-md border border-input bg-background px-[10px] py-[7px] text-right font-mono text-[13px] leading-[1.4] tabular-nums outline-none focus:border-primary',
                                bloqueada && 'cursor-default bg-muted',
                              )}
                            />
                            </Inline>
                          </td>
                        );
                      }
                      /* Leitura. `null` = a venda ainda não carrega esse dado (ver casos.md);
                         mostrar o travessão é mais honesto que esconder a coluna que o
                         operador acabou de escolher no modal. */
                      const texto = textoDaColuna(c.k, l, porSku.get(l.sku));
                      return (
                        <td
                          key={c.k}
                          className={cn(
                            'border-b border-border/60 px-3 py-2',
                            alinhaADireita(c.k) ? 'text-right font-mono tabular-nums' : '',
                            texto === null && 'text-muted-foreground',
                          )}
                        >
                          {texto ?? '—'}
                        </td>
                      );
                    })}
                    <td
                      style={{ boxShadow: SOMBRA_COLUNA_FIXA }}
                      className="right-0 whitespace-nowrap border-b border-border/60 bg-card px-2 sm:sticky py-2 text-center"
                    >
                      {/* Três ações, na ordem da âncora (`sells-create.jsx:295-305`):
                          Impostos (rótulo + ícone) · detalhe (só ícone, cor de
                          destaque) · remover. Os dois primeiros abrem o MESMO
                          drawer em abas diferentes — é o que os distingue. */}
                      <Inline gap={1} align="center" justify="center">
                        <button
                          type="button"
                          title="Impostos deste item — NCM, CFOP, CST e alíquotas"
                          aria-label="Impostos"
                          onClick={() => abrirItem(l, abaDaAcao('impostos'))}
                          className="inline-flex h-7 cursor-pointer items-center gap-1.5 rounded-md border border-border bg-card px-2 text-[11.5px] font-semibold leading-none text-muted-foreground hover:text-foreground"
                        >
                          <Settings className="size-3.5" aria-hidden />
                          {/* Abaixo de 1536 px, só o ícone: a palavra empurrava o total do item para fora da vista. */}
                          <span className="hidden 2xl:inline">Impostos</span>
                        </button>
                        <button
                          type="button"
                          title={gravacao ? 'Detalhes do item — medidas, produção, observação' : 'Detalhes do item — produção, tributação, anexos, observação'}
                          onClick={() => abrirItem(l, abaDaAcao('detalhe'))}
                          className="inline-flex size-7 cursor-pointer items-center justify-center rounded-md border border-border bg-card text-primary hover:bg-accent"
                        >
                          <Search className="size-3.5" aria-hidden />
                          <span className="sr-only">Detalhes do item</span>
                        </button>
                        {!travada && !cancelada && (
                          <button
                            type="button"
                            title="Remover item"
                            onClick={() => removerItem(l)}
                            className="inline-flex size-7 cursor-pointer items-center justify-center rounded-md border border-border bg-card text-muted-foreground"
                          >
                            ×
                          </button>
                        )}
                      </Inline>
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>

        {temInvalida && (
          <div className="p-3">
            <Aviso
              tom="destructive"
              titulo={invalidas.length === 1 ? 'Um item está com valor inválido' : `${invalidas.length} itens com valor inválido`}
            >
              {invalidas
                .map((l) => `${l.nome}${parseBR(l.qtd) <= 0 ? ' — quantidade precisa ser maior que zero' : ' — preço unitário precisa ser maior que zero'}`)
                .join(' · ')}
            </Aviso>
          </div>
        )}

        {!itens.length && (
          <div className="px-3 py-6 text-center">
            <b className="block text-[13.5px] font-semibold">Nenhum item na venda</b>
            <span className="mt-1 block text-[12.5px] leading-[1.45] text-muted-foreground">
              Busque o produto no campo acima — o preço vem do grupo do cliente e você ajusta na linha.
            </span>
          </div>
        )}
      </Sec>

      {/* ─── Gaveta · Entrega e frete (sem número: no protótipo as gavetas não são passos) ─ */}
      <Sec
        title={
          <>
            Entrega e frete
          </>
        }
        hue="warning"
        pad={14}
        dobra
        aberta={entregaAberta}
        onToggle={() => setEntregaAberta(!entregaAberta)}
        resumo={gravacao ? 'valor do frete' : 'retirada no balcão · endereço do cadastro'}
      >
        <EntregaFrete
          itens={itens}
          clienteNome={cli.nome}
          enderecoDoCadastro={`${cli.endereco} · ${cli.cidade}/${cli.uf}`}
          frete={frete}
          onFreteChange={setFrete}
          transportadoras={cena.transportadoras ?? []}
          entregadores={gravacao ? (gravacao.funcionarios ?? []) : executantes.filter((x) => x.papel === 'funcionario')}
          gravando={!!gravacao}
          onTransporteChange={receberTransporte}
          /* Fechou a gaveta e abriu de novo: volta o que a pessoa tinha escolhido, não o que veio do banco. */
          inicial={transporte ?? edicao?.inicio.transporte}
        />
      </Sec>

      {/* ─── Gaveta · Observações e produção (sem número, idem) ─────────────── */}
      <Sec
        title={
          <>
            Observações e produção
          </>
        }
        hue="neutro"
        pad={14}
        dobra
        aberta={obsAberta}
        onToggle={() => setObsAberta(!obsAberta)}
        resumo="notas · prazo · OS"
      >
        <Grid gap={3} className="sm:grid-cols-2">
          <div>
            <Lbl>Nota da venda (sai no documento)</Lbl>
            <textarea
              rows={3}
              aria-label="Nota da venda (sai no documento)"
              value={notaVenda}
              onChange={(e) => setNotaVenda(e.target.value)}
              placeholder="Instalação inclusa"
              className="w-full rounded-md border border-input bg-background p-2 text-[13px] outline-none focus:border-primary"
            />
          </div>
          <div>
            <Lbl>Nota interna do balcão</Lbl>
            <textarea
              rows={3}
              aria-label="Nota interna do balcão"
              value={notaInterna}
              onChange={(e) => setNotaInterna(e.target.value)}
              placeholder="Cliente pediu retorno por WhatsApp"
              className="w-full rounded-md border border-input bg-background p-2 text-[13px] outline-none focus:border-primary"
            />
          </div>
        </Grid>
        <div className="mt-3">
          <Lbl>Prazo de pagamento</Lbl>
          {gravacao ? (
            /* UC-V427: número + dias/meses, como a tela de venda atual. Vazio = à vista. Vale só
               para esta venda; o cadastro do cliente não muda. */
            <Inline gap={2} align="center">
              <Input
                aria-label="Prazo de pagamento"
                inputMode="numeric"
                className="h-9 w-[90px] font-mono text-[13px]"
                value={prazoEfetivo.numero === null ? '' : String(prazoEfetivo.numero)}
                disabled={travada || cancelada}
                onChange={(ev) => {
                  const digitos = ev.target.value.replace(/\D/g, '').slice(0, 3);
                  setPrazoVenda({ numero: digitos === '' ? null : Number(digitos), tipo: prazoEfetivo.tipo ?? 'days' });
                }}
                placeholder="à vista"
              />
              <Select
                value={prazoEfetivo.tipo === 'months' ? 'months' : 'days'}
                onValueChange={(tipo) => setPrazoVenda({ numero: prazoEfetivo.numero, tipo })}
                disabled={travada || cancelada}
              >
                <SelectTrigger aria-label="Prazo em dias ou meses" className="h-9 w-[110px] text-[13px]">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent container={cockpit}>
                  <SelectItem value="days">dias</SelectItem>
                  <SelectItem value="months">meses</SelectItem>
                </SelectContent>
              </Select>
              <span className="text-[11.5px] leading-[1.35] text-muted-foreground">
                vencimento do que ficar a receber · do cadastro: {cliGravacao?.prazo ? textoDoPrazo(cliGravacao.prazo) : cli.prazo}
              </span>
            </Inline>
          ) : (
            <span className="block text-[12.5px] leading-[1.4]">{cli.prazo}</span>
          )}
        </div>
      </Sec>
    </Stack>
  );

  /* ─── COLUNA DE FECHAMENTO ─────────────────────────────────────────────── */
  const direita = (
    <Stack gap={3} className="min-w-0 self-stretch" asChild>
      <aside>
        {/* Fechamento — o bloco de peso visual */}
        <div className="overflow-hidden rounded-lg border border-border bg-card shadow-sm">
          <Inline
            gap={2}
            align="center"
            className="border-b border-border px-4 py-2"
            style={{ background: 'color-mix(in oklch, var(--color-success) 5%, var(--color-card))' }}
          >
            {/* Protótipo: 1 Cliente · 2 Itens · 3 Fechamento (`<Passo n="3" />Fechamento`). */}
            <h3 className="m-0 text-[15px] font-semibold leading-[1.3]">
              <Passo n={3} />
              Fechamento
            </h3>
            {gravacao && mudaAcrescimo && !acrAberto && !travada && (
              <button
                type="button"
                onClick={() => setAcrAberto(true)}
                className="ml-auto cursor-pointer rounded text-[12px] font-semibold text-primary hover:underline"
              >
                + Acréscimo
              </button>
            )}
            <span className={cn(!(gravacao && mudaAcrescimo && !acrAberto && !travada) && 'ml-auto')}>
              <Pill tom={semCobrar ? 'neutro' : bonificacao || payStatus === 'paid' ? 'success' : payStatus === 'partial' ? 'warning' : 'destructive'}>
                {semCobrar ? 'Sem itens' : bonificacao ? 'Bonificação' : payStatus === 'paid' ? 'Pago' : payStatus === 'partial' ? 'Parcial' : 'A receber'}
              </Pill>
            </span>
          </Inline>
          <div className="px-4 py-3">
            {/* UC-V468: o total fica no finalizador, logo abaixo; aqui só entra a linha que tem valor. */}
            <div>
              <Res l="Subtotal" v={fmtBR(subtotal)} />
              {!!descAplicado && <Res l="Desconto" v={`− ${fmtBR(descAplicado)}`} tom="destructive" />}
              {!!(fechado?.imposto || vImposto) && <Res l="Imposto" v={fmtBR(fechado?.imposto || vImposto)} />}
              {!!vAcr && <Res l={(gravacao && acrMotivo.trim()) || 'Acréscimo'} v={`+ ${fmtBR(vAcr)}`} tom="warning" />}
              {!!vFrete && <Res l="Frete" v={`+ ${fmtBR(vFrete)}`} />}
              {fechado?.linhas.map((l, i) => (
                <Res key={i} l={l.rotulo} v={comSinal(l.valor)} />
              ))}
              {icmsSt.valor > 0 && <Res l="ICMS-ST" v={`+ ${fmtBR(icmsSt.valor)}`} />}
              {icmsSt.erro && (
                <p role="alert" className="text-warning-fg">
                  Não deu para calcular o ICMS-ST. Se esta venda tiver, ela não grava e o sistema diz o valor.
                </p>
              )}
              {arredondamento !== 0 && (
                <Res l="Arredondamento" v={`${arredondamento > 0 ? '+ ' : '− '}${fmtBR(Math.abs(arredondamento))}`} />
              )}
            </div>

            {/* UC-V468: desconto e frete numa linha só. Gravando, o acréscimo abre embaixo, pelo botão do título (UC-V477). */}
            <Inline gap={2} align="end" className="mt-2 border-t border-border pt-3">
              {/* Gravando com `disable_discount`, o desconto da venda não existe (UC-V389). */}
              {(!gravacao || gravacao.config.descontoDaVenda) && (
                <>
                  <button
                    type="button"
                    disabled={travada}
                    onClick={() => setDescTipo((t) => (t === 'percentual' ? 'fixo' : 'percentual'))}
                    aria-label={`Desconto do pedido em ${descTipo === 'percentual' ? 'percentual' : 'reais'} — trocar`}
                    title={descTipo === 'percentual' ? 'Desconto em % — clique para R$' : 'Desconto em R$ — clique para %'}
                    className="inline-flex h-[34px] w-[38px] flex-none cursor-pointer items-center justify-center rounded-md border border-input bg-card font-mono text-[12.5px] font-semibold text-muted-foreground hover:text-foreground disabled:cursor-default disabled:opacity-60"
                  >
                    {descTipo === 'percentual' ? '%' : 'R$'}
                  </button>
                  <div className="min-w-0 flex-1">
                    <MoneyInput
                      label="Desconto"
                      aria={descTipo === 'percentual' ? 'Desconto do pedido em percentual' : 'Desconto do pedido em reais'}
                      value={descVal}
                      onChange={setDescVal}
                      readOnly={travada}
                      prefix={descTipo === 'percentual' ? '%' : 'R$'}
                    />
                  </div>
                </>
              )}
              {!gravacao && (
                <div className="min-w-0 flex-1">
                  <MoneyInput label="Acréscimo" value={acr} onChange={setAcr} />
                </div>
              )}
              <div className="min-w-0 flex-1">
                <MoneyInput label="Frete" aria="Frete" value={frete} onChange={setFrete} readOnly={travada} />
              </div>
            </Inline>
            {gravacao && mudaAcrescimo && acrAberto && (
              <Inline gap={2} align="end" className="mt-2">
                <div className="w-[118px] flex-none">
                  <MoneyInput label="Acréscimo" aria="Acréscimo" value={acr} onChange={setAcr} readOnly={travada} />
                </div>
                <div className="min-w-0 flex-1">
                  <Lbl>O que é</Lbl>
                  <Input
                    aria-label="O que é o acréscimo"
                    placeholder="Ex.: urgência"
                    maxLength={60}
                    value={acrMotivo}
                    onChange={(e) => setAcrMotivo(e.target.value)}
                    disabled={travada}
                  />
                </div>
              </Inline>
            )}

            {alcada && (
              <div className="mt-2">
                <Aviso tom="warning" titulo={acimaDoTeto ?? 'Acima da alçada de 10%'}>
                  Precisa de liberação de supervisor para finalizar.
                </Aviso>
              </div>
            )}
          </div>
        </div>

        {/* Pagamento */}
        <div className="rounded-lg border border-border bg-card px-4 py-3 shadow-sm">
          <Inline gap={2} align="center" className="mb-1">
            <Lbl className="mb-0">{fechada ? 'Recebimento' : 'Pagamento'}</Lbl>
            {gravacao && !edicao && (
              <span className="ml-auto inline-flex items-center gap-1.5">
                <Checkbox id="v3-bonificacao" checked={bonificacao} onCheckedChange={(c) => setBonificacao(c === true)} />
                <Label htmlFor="v3-bonificacao" className="cursor-pointer text-[11.5px] leading-none text-muted-foreground">Bonificação</Label>
              </span>
            )}
          </Inline>
          {bonificacao ? (
            /* UC-V472: o tipo não muda valor nem estoque; quem deixa de cobrar é o Financeiro. */
            <p className="text-[12.5px] leading-[1.5]">
              <b>Entrega sem cobrança.</b> Sai do estoque e não vira conta a receber.
            </p>
          ) : fechada ? (
            /* UC-V467: o que já entrou não muda por aqui. Receber é na venda ou em Lançamentos, onde o caixa e o título acompanham. */
            <Stack gap={2}>
              <Res l="Já recebido" v={fmtBR(fechada.recebido)} />
              {!semCobrar && <FaixaSaldo saldo={saldo} />}
              {refazParcelas && (
                <div className="rounded-md border border-warning/35 bg-warning-soft p-3">
                  <p className="mb-2 text-[12.5px] leading-[1.45]">
                    O total mudou, então as {parcelasDaVenda.length} parcelas serão refeitas sobre {brl(saldo)}.
                  </p>
                  <Inline gap={2} align="end">
                    <div className="w-[84px] flex-none">
                      <Lbl>Parcelas</Lbl>
                      <Input
                        aria-label="Quantidade de parcelas"
                        inputMode="numeric"
                        value={quantasParcelas}
                        onChange={(e) => setQuantasParcelas(e.target.value.replace(/\D/g, '').slice(0, 2))}
                      />
                    </div>
                    <div className="min-w-0 flex-1">
                      <Lbl>Primeiro vencimento</Lbl>
                      <Input
                        aria-label="Primeiro vencimento"
                        type="date"
                        value={primeiroVencimento}
                        onChange={(e) => setPrimeiroVencimento(e.target.value)}
                      />
                    </div>
                  </Inline>
                </div>
              )}
            </Stack>
          ) : semPagamento ? (
            <p className="text-[11.5px] leading-[1.5] text-muted-foreground">
              Seu usuário não registra pagamento: a venda grava a prazo, como na tela de venda.
            </p>
          ) : (
          <>
          <Inline gap={2} align="center" wrap className="mb-2">
            {/* UC-V3ADI-01 — crédito do cliente (vale-troca, adiantamento), como no protótipo:
                lança o menor entre o crédito e o que falta, uma linha só. */}
            {gravacao && (cliGravacao?.credito ?? 0) > 0 && !pags.some((p) => p.m === METODO_CREDITO) && (
              <Chip
                onClick={() =>
                  setPags((s) => [
                    ...s,
                    { k: Date.now(), m: METODO_CREDITO, v: fmtBR(Math.min(Math.max(saldo, 0), cliGravacao?.credito ?? 0)) },
                  ])
                }
              >
                + Adiantamento {brl(cliGravacao?.credito ?? 0)}
              </Chip>
            )}
            {(gravacao?.formasDePagamento
              ? ['Dinheiro', 'Cartão de crédito', ...gravacao.formasDePagamento.map((f) => f.nome)]
              : METODOS_RAPIDOS
            ).map((m) => (
              <Chip
                key={m}
                onClick={() => setPags((s) => [...s, { k: Date.now(), m, v: fmtBR(Math.max(saldo, 0)) }])}
              >
                + {m}
              </Chip>
            ))}
            <Chip destaque onClick={() => setParcelasAberto(true)}>
              {parcelas.length > 0 ? `Parcelas (${parcelas.length})…` : "Parcelar…"}
            </Chip>
          </Inline>

          <ResumoParcelas parcelas={parcelas} onEditar={() => setParcelasAberto(true)} />

          {pags.length > 0 && (
            <Stack gap={2} className="mb-3">
              {pags.map((p) => (
                <Inline key={p.k} gap={2} align="center">
                  <span className="min-w-0 flex-1 truncate text-[12.5px]">{p.m}</span>
                  <div className="w-[106px] flex-none">
                    <MoneyInput
                      aria={`Valor recebido em ${p.m}`}
                      value={p.v}
                      onChange={(v) => setPags((s) => s.map((x) => (x.k === p.k ? { ...x, v } : x)))}
                    />
                  </div>
                  <button
                    type="button"
                    title="Remover pagamento"
                    onClick={() => setPags((s) => s.filter((x) => x.k !== p.k))}
                    className="inline-flex size-[26px] flex-none cursor-pointer items-center justify-center rounded-md border border-border bg-card text-muted-foreground"
                  >
                    ×
                  </button>
                </Inline>
              ))}
            </Stack>
          )}

          {!semCobrar && <FaixaSaldo saldo={saldo} />}
          </>
          )}
        </div>

        {/* Finalizador — sempre visível */}
        <div className="sticky bottom-3 z-30 lg:top-3 rounded-lg border border-primary/25 bg-card p-3 shadow-lg">
          <Stack gap={2}>
            <Inline gap={2} align="baseline" wrap>
              <Lbl className="mb-0">Total da venda</Lbl>
              <b className="font-mono text-[20px] font-semibold leading-none tabular-nums">{brl(total)}</b>
              <span className="ml-auto inline-flex items-center gap-1.5">
                {itens.length > 0 && (
                  <span className="text-[11.5px] leading-[1.3] text-muted-foreground">
                    {itens.length === 1 ? '1 item' : `${itens.length} itens`}
                  </span>
                )}
              </span>
            </Inline>

            {/* No computador a faixa do recebimento está logo acima; em coluna única ela fica longe do botão. */}
            {!bonificacao && saldo > 0.005 && (
              <Inline gap={1} align="baseline" className="text-[11.5px] leading-[1.3] text-warning-fg lg:hidden">
                <span>Falta receber</span>
                <b className="font-mono">{brl(saldo)}</b>
              </Inline>
            )}

            {fechada && (
              <Button size="lg" className="w-full" disabled={!podeFinalizar} onClick={() => gravar()}>
                {gravando ? 'Gravando…' : reprecificando ? 'Aplicando a tabela…' : 'Salvar alterações'}
              </Button>
            )}
            {gravacao && temSelectDeComissionado(gravacao.config) && (
              <div>
                <Label htmlFor="v3-comissionado" className="mb-1 block text-[10.5px] font-semibold uppercase tracking-[.04em] text-muted-foreground">
                  Comissionado{gravacao.config.comissionado.obrigatorio ? ' *' : ''}
                </Label>
                <Select value={comissionadoId ? String(comissionadoId) : ''} onValueChange={(v) => setComissionadoId(v ? Number(v) : null)}>
                  <SelectTrigger id="v3-comissionado" className="w-full">
                    <SelectValue placeholder="Escolha o comissionado" />
                  </SelectTrigger>
                  <SelectContent container={cockpit}>
                    {gravacao.comissionados.map((u) => (
                      <SafeSelectItem key={u.id} value={String(u.id)} className="text-[12.5px]">
                        {u.nome}
                      </SafeSelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>
            )}
            {!fechada && (
              <Inline gap={2}>
                {/* Gravando, o principal é o "Finalizar venda" logo abaixo (como na âncora): este fica secundário. */}
                <Button
                  size={gravacao ? 'default' : 'lg'}
                  variant={gravacao ? 'outline' : 'default'}
                  className={gravacao ? 'flex-none px-2 text-[12.5px]' : 'w-full'}
                  disabled={!itens.length || (!gravacao && !podeExecutar) || temInvalida || gravando || reprecificando || icmsSt.calculando}
                  onClick={executarAcao}
                >
                  {gravacao ? (edicao ? (edicao.status === 'draft' ? 'Salvar rascunho' : 'Salvar orçamento') : 'Salvar como orçamento') : (atual.acao ?? 'Sem ação disponível')}
                </Button>
                {/* Reaberto, "Finalizar venda" vira "Transformar em venda" (UC-V420), só com a alçada de criar venda. */}
                {gravacao && (!edicao || edicao.podeConverter) && (
                  <Button className="flex-1 px-2 text-[13.5px]" disabled={!podeFinalizar} onClick={() => gravar()}>
                    {gravando ? 'Gravando…' : reprecificando ? 'Aplicando a tabela…' : edicao ? 'Transformar em venda' : 'Finalizar venda'}
                  </Button>
                )}
              </Inline>
            )}
            {edicao && !fechada && <OrcamentoSalvo saleId={edicao.saleId} envio={edicao.envio ?? null} recemSalvo={!!edicao.recemSalvo} />}
            {avisoPreco && (
              <span role="status" className="block text-center text-[11.5px] leading-[1.35] text-warning-fg">
                {avisoPreco}
              </span>
            )}
            {erroGravar && (
              <span role="alert" className="block text-center text-[11.5px] leading-[1.35] text-destructive-fg">
                {erroGravar.replace(/\s*<br\s*\/?>\s*/gi, ' ')}
              </span>
            )}

            {prox && prox.efeitos.length > 0 && (
              <Inline gap={1} align="center" justify="center" wrap>
                {prox.efeitos.map((e) => (
                  <Pill key={e} tom="warning" mono>
                    {e}
                  </Pill>
                ))}
              </Inline>
            )}

            {!gravacao && !podeExecutar && !cancelada && (
              <span className="block text-center text-[11.5px] leading-[1.35] text-muted-foreground">
                {prox ? `Exige o papel ${atual.role}` : 'Venda no fim do fluxo'}
              </span>
            )}
            {temInvalida && (
              <span className="block text-center text-[11.5px] leading-[1.35] text-destructive-fg">
                Há item com dado inválido — corrija antes de fechar.
              </span>
            )}
            {/* Com `gravacao` (flag useV3SellsGravar) a venda é gravada pelos stores de produção. */}
            {!gravacao && (
              <span className="block text-center text-[11.5px] leading-[1.3] text-muted-foreground">
                Preview de design — não grava.
              </span>
            )}
          </Stack>
        </div>
        {/* Tabela de preço */}
        <div
          className={cn(
            'overflow-hidden rounded-lg border bg-card shadow-sm',
            tabelaTrocada ? 'border-warning/35' : 'border-border',
          )}
        >
          <Inline
            gap={2}
            align="center"
            className={cn('border-b border-border px-3 py-2', tabelaTrocada ? 'bg-warning-soft' : 'bg-muted')}
          >
            <Lbl className={cn('mb-0', tabelaTrocada && 'text-warning-fg')}>Tabela de preço</Lbl>
            <span className="ml-auto">
              {cli.tabela ? <Pill tom="primary">do cadastro</Pill> : <Pill>padrão do balcão</Pill>}
            </span>
          </Inline>
          <div className="p-3">
            <b className="mb-2 block text-[12.5px] font-semibold leading-[1.4]">{tabelaAtiva}</b>
            <Lbl>Tabela aplicada nesta venda</Lbl>
            {/*
             * SafeSelectItem, não SelectItem: as opções vêm de DADO. Item com
             * value vazio derruba o render INTEIRO do Radix — tela branca, não
             * degradação (proibicoes §5 2026-06-29 · PRs 3405 e 3411).
             *
             * O número do PR vai SEM `#` de propósito: o R1 do `ui:lint` casa
             * `#` + 3-8 dígitos hex, e `#3405` é hex válido. Ele só pula linha
             * que COMEÇA com `//`, `*` ou `/*` — daí o bloco estrelado aqui.
             */}
            {/* Sem permissão em nenhuma tabela, não há o que escolher: fica o nome da que vale. */}
            {opcoesTabela.length > 0 && (
              <Select value={tabelaAtiva} onValueChange={escolherTabela} disabled={travada}>
                <SelectTrigger className="h-9 w-full text-[13px]">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent container={cockpit}>
                  {opcoesTabela.map((t) => (
                    <SafeSelectItem key={t} value={t}>
                      {t}
                    </SafeSelectItem>
                  ))}
                </SelectContent>
              </Select>
            )}
            {tabelaTrocada ? (
              <Inline gap={2} align="center" className="mt-2 flex-wrap">
                <span className="text-[11.5px] leading-[1.35] text-warning-fg">
                  Trocada nesta venda — o cadastro indica <b>{tabelaCadastro}</b>.
                </span>
                <button
                  type="button"
                  onClick={() => escolherTabela(null)}
                  className="flex-none cursor-pointer text-[11.5px] font-semibold leading-none text-primary"
                >
                  Voltar
                </button>
              </Inline>
            ) : (
              <span className="mt-2 block text-[11.5px] leading-[1.35] text-muted-foreground">
                {cli.tabela
                  ? `Veio do cadastro de ${cli.nome}.`
                  : 'Este cliente não tem tabela indicada; vale o preço padrão do balcão.'}
              </span>
            )}
          </div>
        </div>

        {/* Comissão — resumo. Âncora: `ComissaoResumo` de `venda-v3.jsx` (seção sells-comissao.jsx).
            Os valores saem das mesmas funções da gaveta; nada é calculado aqui. */}
        <ResumoComissao
          beneficiarios={beneficiarios}
          totais={totaisComissao}
          gatilho={gatilhoComissao}
          parcelas={parcelas}
          totalDaVenda={total}
          onAbrir={() => setComissaoAberta(true)}
        />

        {!fechada && (
        /* Situação — FSM. Na venda fechada a etapa dela se vê e se muda na gaveta da venda. */
        <div className="overflow-hidden rounded-lg border border-border bg-card shadow-sm">
          <button
            type="button"
            onClick={() => setSituacaoAberta(!situacaoAberta)}
            aria-expanded={situacaoAberta}
            className="inline-flex w-full cursor-pointer items-center gap-2 px-3 py-[9px] text-left"
          >
            {/* Forma da âncora (`SituacaoVenda`, venda-v3.jsx): ponto de tom · rótulo · etapa em
                negrito · à direita a posição e a seta. Sem selo e sem linha embaixo do cabeçalho. */}
            <span
              aria-hidden
              className={cn(
                'inline-flex size-1.5 flex-none rounded-full',
                cancelada ? 'bg-destructive' : travada ? 'bg-warning' : 'bg-success',
              )}
            />
            <span className="text-[11px] font-semibold uppercase leading-none tracking-[.05em] text-muted-foreground">
              Situação
            </span>
            <b className="text-[12.5px] font-semibold leading-none">{gravacao ? 'Não gravada' : atual.label}</b>
            <span className="ml-auto inline-flex items-center gap-1.5 text-[11.5px] leading-none text-muted-foreground">
              {!cancelada && !gravacao && (
                <span>
                  {idxAtual + 1}/{fsm.length - 1}
                </span>
              )}
              <ChevronDown aria-hidden size={14} className={cn('transition-transform', situacaoAberta && 'rotate-180')} />
            </span>
          </button>
          {/* Gravando, o pipeline da cena não vem (UC-V406): a venda ainda não existe, e a etapa
              em que ela nasce é a do pipeline real da empresa, escolhida pelo que foi gravado. */}
          {situacaoAberta && gravacao && (
            <Stack gap={0} className="px-3 pb-2.5">
              {/* As etapas do processo em que a venda vai entrar (UC-V414): nenhuma marcada, porque a
                  venda ainda não existe — a etapa de entrada sai do que for gravado. */}
              {(gravacao.etapas ?? []).length > 0 && (
                <div data-testid="situacao-etapas" className="mb-3">
                  {(gravacao.etapas ?? []).map((e) => (
                    <Inline key={e.key} gap={3} align="center" className="py-1.5">
                      <span aria-hidden className="inline-flex size-2 flex-none rounded-full bg-border" />
                      <span className="text-[12px] leading-[1.35] text-muted-foreground">{e.label}</span>
                    </Inline>
                  ))}
                </div>
              )}
              <p className="text-[12.5px] leading-[1.45] text-muted-foreground">
                Ainda não gravada. Ao gravar, a venda entra {(gravacao.etapas ?? []).length > 0 ? 'neste fluxo' : 'no fluxo de vendas da empresa (se ele estiver ativo)'},
                na etapa que o sistema escolhe pelo que foi gravado: orçamento, venda paga ou venda a prazo.
              </p>
            </Stack>
          )}
          {situacaoAberta && !gravacao && (
            <Stack gap={0} className="px-3 pb-2.5">
              {fsm
                .filter((f) => f.key !== 'cancelada')
                .map((f, i) => {
                  const cumprida = i < idxAtual;
                  const agora = f.key === estagio;
                  return (
                    <Inline key={f.key} gap={3} align="center" className="py-1.5">
                      <span
                        aria-hidden
                        className={cn(
                          'inline-flex size-2 flex-none rounded-full',
                          cumprida ? 'bg-success' : agora ? 'bg-primary' : 'bg-border',
                        )}
                      />
                      <span
                        className={cn(
                          'text-[12px] leading-[1.35]',
                          agora ? 'font-semibold text-foreground' : 'text-muted-foreground',
                        )}
                      >
                        {f.label}
                      </span>
                      {cumprida && <span className="ml-auto text-[11.5px] text-success-fg">✓</span>}
                    </Inline>
                  );
                })}
              {historico.length > 0 && (
                <div className="mt-3 border-t border-border pt-3">
                  <Lbl>Histórico (append-only)</Lbl>
                  {historico.map((h, i) => (
                    <span key={i} className="block font-mono text-[11.5px] leading-[1.5] text-muted-foreground">
                      {h.acao}: {h.de} → {h.para}
                    </span>
                  ))}
                </div>
              )}
            </Stack>
          )}
        </div>
        )}

      </aside>
    </Stack>
  );

  // `venda-v3` é o wrapper de escopo da caixa de campo do protótipo
  // (resources/css/venda-v3.css). Mesmo padrão de `.fin-cowork`/`.sells-cowork`.
  // Os drawers renderizam em PORTAL, fora daqui — cada `<DialogContent>` repete
  // a classe, senão o campo do drawer fica 30px enquanto a página fica 34,19px.
  return (
    <>
    {/* Topo = PageHeader do protótipo (`VendaV3Create`, venda-v3.jsx): título + subtítulo.
        Sem botão "Voltar para Vendas": no protótipo ele só existe quando a V3 é aberta por
        "Adicionar venda" (rota `venda-nova`, que passa `onVoltar`); na rota própria da V3
        (`venda-v3`, que é esta Page em /sells/create-v3) o protótipo não passa `onVoltar`. */}
    <div data-contract="header">
      {edicao ? (
        edicao.status === 'draft' ? (
          /* UC-V442: o rascunho (a condicional da ROTA LIVRE) reabre aqui, com desconto e pagamento. */
          <PageHeader
            title={`Rascunho ${edicao.numero}`}
            subtitle="Ajuste itens e desconto, lance o pagamento e transforme em venda — ou salve o rascunho."
          />
        ) : fechada ? (
          <PageHeader
            title={`Venda ${edicao.numero}`}
            subtitle="Mude o que precisar e salve: estoque, conta a receber e produção acompanham."
          />
        ) : (
          <PageHeader
            title={`Orçamento ${edicao.numero}`}
            subtitle="Reaberto com as medidas de cada item. Salve o orçamento ou transforme em venda."
          />
        )
      ) : (
        <PageHeader title="Nova venda" subtitle="Cliente, itens, pagamento. O resto tem valor padrão." />
      )}
    </div>
    <Stack gap={4} className="venda-v3 mx-auto max-w-[1400px] px-6 py-4">
      {/* Marcador honesto: quem abrir por engano precisa saber em 1 segundo.
          Só sem `gravacao` — com a flag useV3SellsGravar ligada a tela grava de verdade. */}
      {!gravacao && semLoja && (
        <p role="alert" className="rounded-lg border border-destructive/30 bg-destructive-soft px-4 py-3 text-sm leading-[1.45] text-destructive-fg">
          <b className="font-semibold">Seu usuário não tem loja liberada para vender.</b> Peça ao administrador para liberar a loja no cadastro do usuário. Os dados abaixo são só exemplo.
        </p>
      )}
      {!gravacao && !semLoja && (
        <Inline gap={3} align="center" wrap className="rounded-lg border border-warning/30 bg-warning-soft px-4 py-3">
          <div className="min-w-0 text-sm">
            <b className="font-semibold">Preview de design — não é a tela de produção.</b>{' '}
            <span className="text-muted-foreground">
              Dados de cena, não do banco. Não salva e não move estoque. A venda real continua em{' '}
              <code className="rounded bg-muted px-1 py-0.5 text-xs">/pos/create</code>.
            </span>
          </div>
        </Inline>
      )}

      {edicao?.duplicadaDe && (
        <p className="text-[12.5px] leading-[1.4] text-muted-foreground">
          Cópia da venda{' '}
          <a href={`/sells/${edicao.duplicadaDe.id}`} className="font-semibold text-primary underline-offset-2 hover:underline">{edicao.duplicadaDe.numero}</a>.
          Medidas, preços e arte vieram dela; prazo e responsável, não.
        </p>
      )}

      {/* UC-V463/V476: a venda anterior fica à mão, com o papel dela, enquanto a próxima não recebe item. */}
      {vendaSalva && itens.length === 0 && <VendaGravada key={vendaSalva.id} venda={vendaSalva} />}

      <Grid gap={4} className="items-start lg:grid-cols-[minmax(0,1fr)_336px]">
        {esquerda}
        {direita}
      </Grid>

      <LancarItem
        produto={lancando}
        /* Gravando, o funcionário do serviço é um usuário desta empresa (UC-V417); sem a lista, o
           lançamento diz que não grava (UC-V405). */
        executantes={gravacao ? (gravacao.funcionarios ?? []) : executantes}
        podeEditarPreco={permissoes.editarPrecoItem}
        /* Gravando, piso e estoque seguem a empresa (UC-V390/V391); na cena, 85% e só aviso. */
        piso={gravacao ? (gravacao.config.precoMinimo ? 1 : null) : undefined}
        estoqueBloqueia={!!gravacao && !gravacao.config.venderSemEstoque}
        reserva={reservadas[String(variacaoLancando)]}
        jaNaVenda={naVenda(variacaoLancando)}
        gravando={!!gravacao}
        casas={casas}
        grafica={graficaDoLancamento}
        onFechar={() => setLancando(null)}
        onConfirmar={adicionarLancado}
        onDevolverFoco={() => buscaRef.current?.focus()}
      />

      <ColunasModal
        aberto={colunasAberto}
        onFechar={() => setColunasAberto(false)}
        ativas={doGrid}
        semUso={semUso}
        onAtivasChange={(c) => {
          setColunas(c);
          salvarColunas(c);
        }}
      />

      <ComissaoDrawer
        aberto={comissaoAberta}
        onFechar={() => setComissaoAberta(false)}
        totais={totaisComissao}
        margemConhecida={!gravacao}
        beneficiarios={beneficiarios}
        onBeneficiariosChange={setBeneficiarios}
        gatilho={gatilhoComissao}
        onGatilhoChange={setGatilhoComissao}
        parcelas={parcelas}
        totalDaVenda={total}
        pessoas={executantes.map((e) => ({ id: e.id, nome: e.nome, papel: e.papel }))}
      />

      <ItemDetalhe
        linha={itemAberto !== null ? (itens[itemAberto] ?? null) : null}
        indice={itemAberto ?? 0}
        total={itens.length}
        onFechar={() => setItemAberto(null)}
        onNavegar={(delta) =>
          setItemAberto((i) => (i === null ? null : Math.max(0, Math.min(itens.length - 1, i + delta))))
        }
        abaInicial={abaDoItem}
        gravando={!!gravacao}
        ufDestino={cli.uf}
        lojaId={gravacao?.locationId ?? null}
        clienteId={contatoDaVenda}
        postos={gravacao?.postos ?? []}
        locaisEstoque={gravacao?.locaisEstoque ?? []}
        onAlterar={(alteracao) =>
          setItens((s) => s.map((l, i) => (i === itemAberto ? { ...l, ...alteracao } : l)))
        }
      />

      <ParcelasDrawer
        aberto={parcelasAberto}
        onFechar={() => setParcelasAberto(false)}
        total={total}
        parcelas={parcelas}
        onParcelasChange={setParcelas}
        documentoBase={gravacao ? '' : 'VD-2026'}
        gravando={!!gravacao}
        contas={gravacao?.contas?.map((c) => c.nome)}
      />

      {/* Onda extra — consulta de clientes. `cena.clientes ?? [cli]` mantém a tela
          honesta se o controller vier de uma versão sem a chave: a consulta abre
          mostrando o cadastro que já está na venda, em vez de uma lista vazia. */}
      <ConsultaProduto
        aberta={consultaProdAberta}
        onFechar={fecharConsultaDeProduto}
        busca={busca}
        onBuscaChange={setBusca}
        categorias={categoriasDaConsulta}
        categoria={categoriaDaConsulta}
        onCategoriaChange={setCategoriaDaConsulta}
        encontrados={naConsulta}
        buscando={buscando}
        temMais={temMais}
        remoto={!!gravacao}
        onEscolher={setLancando}
      />
      <ConsultaCliente
        aberta={consultaAberta}
        onFechar={() => setConsultaAberta(false)}
        clientes={cena.clientes ?? [cli]}
        selecionado={cli.cod}
        remoto={
          gravacao
            ? {
                buscar: buscarClientes,
                criar: gravacao.permissoes.criarCliente ? criarCliente : null,
                onEscolher: (c) => {
                  const antes = { cli, cliGravacao, tabelaId };
                  setCli({ ...c.consulta, tabela: c.grupoPrecoId ? nomeDaTabela(gravacao.tabelas, c.grupoPrecoId) : null });
                  setCliGravacao(c);
                  setErroGravar(null); // a recusa era do cliente anterior (limite de crédito)
                  // O crédito lançado era do cliente anterior (UC-V3ADI-01).
                  setPags((s) => s.filter((p) => p.m !== METODO_CREDITO));
                  // Cliente com tabela aplica a dele; sem tabela mantém a atual (Create).
                  setTabelaId(tabelaAposCliente(tabelaId, c.grupoPrecoId));
                  /* Fica recolhido: aberto, empurrava os itens para fora da tela (UC-V475). O documento e a cidade
                     do cliente seguem à vista na linha, para conferir. */
                  setUndo({
                    msg: `Cliente trocado — ${c.consulta.nome}`,
                    desfazer: () => {
                      setCli(antes.cli);
                      setCliGravacao(antes.cliGravacao);
                      setTabelaId(antes.tabelaId);
                    },
                  });
                },
              }
            : undefined
        }
        onEscolher={(c) => {
          setCli(c);
          /* Abre os detalhes do destinatário — quem acabou de trocar de cliente
             precisa CONFERIR o que veio junto (documento, ICMS, endereço). É o
             que a fonte faz no `onRowClick`, e a razão é boa. */
          setDestAberto(true);
          setUndo({
            msg: `Cliente trocado — ${c.nome}`,
            desfazer: () => setCli(cli),
          });
        }}
      />

      {undo && (
        <div
          role="status"
          className="fixed bottom-5 left-1/2 z-40 inline-flex -translate-x-1/2 items-center gap-4 max-lg:bottom-auto max-lg:top-16 max-sm:w-[calc(100vw-32px)] max-sm:justify-between rounded-lg bg-foreground px-4 py-3 text-[12.5px] leading-[1.3] text-background shadow-xl"
        >
          <span>{undo.msg}</span>
          <button
            type="button"
            onClick={() => {
              undo.desfazer();
              setUndo(null);
            }}
            className="cursor-pointer font-semibold text-background underline"
          >
            Desfazer
          </button>
        </div>
      )}
    </Stack>
    </>
  );
}

// Persistent Layout — mesma convenção de Sells/Create.tsx.
SellsCreateV3.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
