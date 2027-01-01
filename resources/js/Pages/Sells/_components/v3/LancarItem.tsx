// Lançamento do item — o passo entre ESCOLHER o produto e ele ENTRAR na venda.
// Porte de `prototipo-ui/cowork/Felipe/venda-v3/sells-lancamento.jsx` (onda 1).
//
// POR QUE ESTE PASSO EXISTE (e por que a busca não pode adicionar direto)
// Num produto dimensional a quantidade faturada NÃO é digitada: ela é derivada
// das medidas (peças × altura × largura). Sem este passo o operador teria que
// calcular a área de cabeça e digitar o resultado — que é exatamente onde nasce
// erro de quantidade, e quantidade errada é estoque errado e valor errado.
//
// TIER 0 — VALOR E ESTOQUE (memory/proibicoes.md · REGRA MESTRE)
// As fórmulas vivem em `./calculo-item.ts` (módulo puro) e vieram LITERAIS do
// handoff §"Lançamento", provadas por dois caminhos (aritmética × render medido).
// Toda entrada passa por `parseBR` e todo resultado por `submitSafe` — o guard
// do incidente `num_uf` de 2026-06-05. Esta tela NÃO grava: quem manda no valor
// é o servidor; aqui o cálculo existe pra dar retorno enquanto se digita.
//
// O QUE ESTA PEÇA NÃO FAZ (deliberado, é a onda 4 do plano)
// Drawer de detalhe do item (7 abas · tributação · DIFAL). O gatilho continua
// dizendo o que falta em vez de fingir que abre.

import { useEffect, useMemo, useRef, useState, type KeyboardEvent } from 'react';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Textarea } from '@/Components/ui/textarea';
import { Aviso, Lbl, MoneyInput, Pill } from './primitivos';
import { useCockpit } from './cockpit-portal';
import AvisoPecaReservada from '@/Components/shared/AvisoPecaReservada';
import type { ReservaDaPeca } from '@/Components/shared/usePecasReservadas';
import {
  abaixoDoPiso as ehAbaixoDoPiso,
  areaUnitaria,
  casasDaMedida,
  casasDaQuantidadeMedida,
  precoComDescontoDaLinha,
  quantidadeFaturada,
  totalDaLinha,
  unidadeDeMedida,
} from './calculo-item';
import { brl, CASAS_PADRAO, fmtQtd, fmtUnit, num, parseBR, type Casas } from './numeros';
import { AcabamentosDoItem, ResumoDaConta, SituacaoDaConta } from './ContaDaGrafica';
import { useContaDaLinha } from './useContaDaLinha';
import {
  acabamentoSemQuantidade,
  escolhasMarcadas,
  pedidoDaConta,
  valoresDaConta,
  type AcabamentoDoCatalogo,
  type AcabamentosMarcados,
  type Composicao,
  type MaterialDoProduto,
} from './grafica-dominio';

export type ProdutoCatalogo = {
  sku: string;
  nome: string;
  un: string;
  preco: number;
  estoque: number | null;
  tipo: 'produto' | 'servico';
  ean: string | null;
  fabrica: string | null;
  /** Todos os códigos de fábrica, um por fornecedor (UC-V454); `fabrica` é o que a linha mostra. */
  fabricas?: string[];
  categoria: string | null;
};

export type Executante = { id: string; nome: string; papel: 'funcionario' | 'tecnico' };

/** O que o lançamento devolve pra virar linha da venda. */
export type ItemLancado = {
  sku: string;
  nome: string;
  un: string;
  medidas: string | null;
  qtd: string;
  preco: string;
  desc: string;
  acr: string;
  estoque: number | null;
  executante: string | null;
  obsInterna: string;
  obsProducao: string;
  local: string;
  impressao: string;
  /** Medidas do item dimensional, em número (UC-V417); null = quantidade digitada. Vão à gravação. */
  dimensoes?: { pecas: number; altura: number | null; largura: number | null; area: number | null } | null;
  /** Id do executante escolhido (usuário da empresa, gravando); grava como funcionário da linha. */
  executanteId?: string | null;
  /** Conta do cadastro de materiais (UC-V443); ausente = linha comum. */
  composicao?: Composicao | null;
};

/** Material ligado ao produto na Comunicação Visual; com ele quem faz a conta é o servidor (UC-V443). */
export type GraficaDoLancamento = { productId: number; material: MaterialDoProduto; acabamentos: AcabamentoDoCatalogo[] };

/**
 * Unidades DIMENSIONAIS e quais medidas cada uma pede.
 *
 * A unidade do cadastro é o que decide se a quantidade é derivada ou digitada —
 * não um checkbox na tela. `m²` = altura × largura · `m³` acrescenta espessura ·
 * `m` usa só a largura (metro linear). Qualquer outra unidade é quantidade direta.
 */
const DIMENSIONAL: Record<string, readonly string[]> = {
  'm²': ['pecas', 'altura', 'largura'],
  'm³': ['pecas', 'altura', 'largura', 'esp'],
  m: ['pecas', 'largura'],
};

/** Medida em metros com 2 casas, ou 3 quando há milímetro: 2,375 não vira 2,38. */
const medidaEmMetros = (m: number): string => num(m, Math.round(m * 1000) % 10 === 0 ? 2 : 3);

/** "Informações adicionais do produto/serviço" do legado — o que a maioria preenche. */
const LOCAIS = ['Fachada', 'Interno', 'Veículo', 'Painel', 'Vitrine', 'Totem', 'Obra'];
const IMPRESSOES = [
  'Digital — látex',
  'Digital — UV',
  'Offset',
  'Recorte eletrônico',
  'Sublimação',
  'Sem impressão',
];

export function LancarItem({
  produto,
  executantes,
  podeEditarPreco,
  piso,
  estoqueBloqueia = false,
  reserva = null,
  jaNaVenda = 0,
  gravando = false,
  casas = CASAS_PADRAO,
  grafica = null,
  onFechar,
  onConfirmar,
  onDevolverFoco,
}: {
  produto: ProdutoCatalogo | null;
  executantes: Executante[];
  podeEditarPreco: boolean;
  /** Fator do piso sobre o preço de tabela: undefined = 85% da cena; 1 = preço mínimo da empresa; null = sem piso. */
  piso?: number | null;
  /** Gravando sem `allow_overselling`: acima do estoque a venda não grava. */
  estoqueBloqueia?: boolean;
  /** Peça com reserva de outra venda ou OS nesta loja (UC-V451); null = nada a dizer. */
  reserva?: ReservaDaPeca | null;
  /** Quanto desta peça já está nas linhas da venda. */
  jaNaVenda?: number;
  /** Gravação ligada (UC-V408): observações, local e impressão se preenchem no detalhe do item (UC-V449),
   *  e as listas daqui eram de demonstração. A dobra dá lugar a onde preencher. */
  gravando?: boolean;
  /** Casas da empresa (UC-V425): quantidade e preço unitário. Sem elas, 2 e 2 como sempre. */
  casas?: Casas;
  /** Material do produto (UC-V443); null = a linha de m² segue peças × medida × preço. */
  grafica?: GraficaDoLancamento | null;
  onFechar: () => void;
  onConfirmar: (item: ItemLancado) => void;
  /** Para onde o cursor volta quando a janela fecha (UC-V461): a busca, no balcão. */
  onDevolverFoco?: () => void;
}) {
  const cockpit = useCockpit();
  /* Sigla do cadastro normalizada (`M2` → `m²`): é ela que decide se há medidas. */
  const unMedida = produto ? unidadeDeMedida(produto.un) : '';
  const dims = produto ? DIMENSIONAL[unMedida] : undefined;
  const servico = produto?.tipo === 'servico';

  const [pecas, setPecas] = useState('1');
  const [altura, setAltura] = useState('');
  const [largura, setLargura] = useState('');
  const [esp, setEsp] = useState('');
  const [qtdDireta, setQtdDireta] = useState('1');
  const [preco, setPreco] = useState('0,00');
  const [desc, setDesc] = useState('0');
  const [acr, setAcr] = useState('0');
  const [executante, setExecutante] = useState('');
  const [obsInterna, setObsInterna] = useState('');
  const [obsProducao, setObsProducao] = useState('');
  const [local, setLocal] = useState('');
  const [impressao, setImpressao] = useState('');
  const [adicionaisAbertas, setAdicionaisAbertas] = useState(false);
  const [marcados, setMarcados] = useState<AcabamentosMarcados>({});
  /* Enter antes de o servidor responder a conta: o item entra quando ela chegar. */
  const [adicionarAoCalcular, setAdicionarAoCalcular] = useState(false);

  /* Reset ao trocar de produto: sem isso o preço do item anterior vazaria pro
     próximo lançamento — e preço vazado é valor errado, não inconveniência. */
  useEffect(() => {
    if (!produto) return;
    setPreco(fmtUnit(produto.preco, casas.unitario));
    setPecas('1');
    setQtdDireta('1');
    setDesc('0');
    setAcr('0');
    /* Medida nasce em branco (UC-V461): uma medida de exemplo já preenchida entra na venda por engano. */
    setAltura('');
    setLargura('');
    setEsp('');
    setExecutante(executantes[0]?.id ?? '');
    setObsInterna('');
    setObsProducao('');
    setLocal('');
    setImpressao('');
    setAdicionaisAbertas(false);
    setMarcados({});
    setAdicionarAoCalcular(false);
  }, [produto, executantes, casas.unitario]);

  /* ─── derivados (nunca em estado) ──────────────────────────────────────── */
  const nPecas = Math.max(parseBR(pecas), 0);
  const areaUn = produto ? areaUnitaria(produto.un, parseBR(altura), parseBR(largura), parseBR(esp)) : 0;
  /* UC-V443: com material, a conta (área cobrada, perda, mínimo, emenda, acabamentos) vem do
     servidor e "Valor unitário" vira o preço por m² do material. */
  const porMaterial = unMedida === 'm²' ? grafica : null;
  const semQuantidade = porMaterial ? acabamentoSemQuantidade(porMaterial.acabamentos, marcados) : null;
  const escolhas = porMaterial ? escolhasMarcadas(porMaterial.acabamentos, marcados) : [];
  const { conta, erro: erroDaConta, calculando } = useContaDaLinha(
    porMaterial && produto && !semQuantidade
      ? pedidoDaConta({
          product_id: porMaterial.productId,
          pecas: nPecas,
          altura_m: parseBR(altura),
          largura_m: parseBR(largura),
          preco_m2: parseBR(preco),
          acabamentos: escolhas,
        })
      : null,
  );
  const areaDasPecas = quantidadeFaturada(!!dims, nPecas, areaUn, parseBR(qtdDireta), unMedida);
  const qtd = porMaterial ? (conta?.quantidade ?? 0) : areaDasPecas;
  const precoCheio = porMaterial ? Number(conta?.unitario ?? 0) : parseBR(preco);
  const unitario = precoComDescontoDaLinha(precoCheio, parseBR(desc)) * (1 + parseBR(acr) / 100);
  /* Quantidade e unitário da conta aparecem com as casas dela: arredondar mudaria o total. */
  const casasQtd = porMaterial ? 3 : dims ? casasDaQuantidadeMedida(qtd, unMedida, casas.quantidade) : casas.quantidade;
  const casasUnit = porMaterial ? 10 : casas.unitario;
  /* A mesma conta da linha na venda (UC-V465): o que se lê aqui é o que entra na tabela. */
  const total = totalDaLinha(qtd, precoCheio, parseBR(desc), 'percentual', parseBR(acr));
  /* Medida preenchida que não chega a 0,001 m²: cobrar zero seria dar a peça, então não entra (UC-V464). */
  const pequenaDemais = !!dims && nPecas > 0 && areaUn > 0 && areaDasPecas === 0;

  const abaixoDoPiso = !!produto && piso !== null && ehAbaixoDoPiso(parseBR(preco), produto.preco, piso);
  const semEstoque = !!produto && produto.estoque !== null && qtd > produto.estoque;
  const preenchidas = useMemo(
    () => [obsInterna, obsProducao, local, impressao].filter((v) => v.trim()).length,
    [obsInterna, obsProducao, local, impressao],
  );

  const medidasResumo = dims
    ? `${num(nPecas, 0)}× ${medidaEmMetros(parseBR(altura))}×${medidaEmMetros(parseBR(largura))}${unMedida === 'm³' ? `×${medidaEmMetros(parseBR(esp))}` : ''}m`
    : null;

  const confirmar = () => {
    if (!produto) return;
    onConfirmar({
      sku: produto.sku,
      nome: produto.nome,
      un: produto.un,
      medidas: medidasResumo,
      ...(conta ? valoresDaConta(conta) : { qtd: fmtQtd(qtd, casasQtd), preco: fmtUnit(parseBR(preco), casas.unitario) }),
      desc: String(parseBR(desc)),
      acr: String(parseBR(acr)),
      estoque: produto.estoque,
      executante: servico ? (executantes.find((e) => e.id === executante)?.nome ?? null) : null,
      obsInterna,
      obsProducao,
      local,
      impressao,
      // Área das peças. Sem material ela é a própria quantidade faturada; com material, a cobrada é outra.
      dimensoes: dims
        ? { pecas: nPecas, altura: dims.includes('altura') ? parseBR(altura) : null, largura: parseBR(largura), area: conta?.area_m2 ?? areaDasPecas }
        : null,
      executanteId: servico ? executante || null : null,
      composicao: conta ? { ...conta, escolhas } : null,
    });
  };

  const podeAdicionar = qtd > 0 && (!porMaterial || !!conta);
  const confirmarAgora = useRef(confirmar);
  useEffect(() => {
    confirmarAgora.current = confirmar;
  });
  /* O Enter adiado vale quando a resposta da conta chega. */
  useEffect(() => {
    if (!adicionarAoCalcular) return;
    if (podeAdicionar) {
      setAdicionarAoCalcular(false);
      confirmarAgora.current();
    } else if (!calculando) setAdicionarAoCalcular(false);
  }, [adicionarAoCalcular, podeAdicionar, calculando]);

  /* Enter nos campos de número (UC-V461): vai à próxima medida em branco e, com todas, adiciona. */
  const aoTeclar = (e: KeyboardEvent<HTMLElement>) => {
    if (e.key !== 'Enter' || e.ctrlKey || e.metaKey) {
      if (adicionarAoCalcular) setAdicionarAoCalcular(false);
      return;
    }
    const alvo = e.target;
    if (!(alvo instanceof HTMLInputElement) || alvo.getAttribute('inputmode') !== 'decimal') return;
    e.preventDefault();
    const campos: Record<string, [string, string]> = {
      pecas: ['Peças', pecas], altura: ['Altura', altura], largura: ['Largura', largura], esp: ['Espessura', esp],
    };
    const falta = dims?.find((d) => !(parseBR(campos[d]?.[1] ?? '') > 0));
    if (falta) {
      e.currentTarget.querySelector<HTMLInputElement>(`input[aria-label="${campos[falta]?.[0]}"]`)?.focus();
      return;
    }
    if (podeAdicionar) confirmar();
    else if (calculando) setAdicionarAoCalcular(true);
  };

  if (!produto) return null;

  return (
    <Dialog open onOpenChange={(aberto) => !aberto && onFechar()}>
      {/* `minHeight: 0` em `style`, não em classe: o bundle declara `.sells-cowork { min-height: 100% }`
          fora de `@layer`, e no conteúdo `fixed` do diálogo isso é 100% da tela — o grid esticava as
          linhas e abria vãos entre os blocos. Utilitário do Tailwind perde pro bundle (§5 2026-10-14). */}
      <DialogContent
        container={cockpit}
        showCloseButton={false}
        className="venda-v3 sells-cowork max-h-[92vh] overflow-y-auto sm:max-w-[720px]"
        style={{ minHeight: 0 }}
        onKeyDown={aoTeclar}
        onCloseAutoFocus={(e) => {
          if (!onDevolverFoco) return;
          e.preventDefault();
          onDevolverFoco();
        }}
      >
        <DialogHeader>
          <DialogTitle className="text-[15px] leading-[1.3]">Lançar {produto.nome}</DialogTitle>
          <DialogDescription className="text-[11.5px] leading-[1.35]">
            {porMaterial
              ? `Preço do material ${porMaterial.material.nome}. A área cobrada e o total vêm do cadastro.`
              : dims
              ? 'A quantidade faturada vem das medidas — não é digitada.'
              : 'Informe a quantidade e confira o valor antes de adicionar.'}
          </DialogDescription>
        </DialogHeader>

        <Stack gap={4}>
          <Inline gap={2} wrap>
            <Pill mono>{produto.sku}</Pill>
            <Pill tom={servico ? 'info' : 'primary'}>{servico ? 'serviço' : 'produto'}</Pill>
            <Pill mono>unidade {produto.un}</Pill>
            {produto.estoque !== null ? (
              <Pill tom={semEstoque ? 'destructive' : 'success'} mono>
                estoque {num(produto.estoque, 2)} {produto.un}
              </Pill>
            ) : (
              <Pill mono>não controla estoque</Pill>
            )}
          </Inline>

          {/* ─── medidas (só dimensional) ─────────────────────────────────── */}
          {dims && (
            <div>
              <Lbl>Medidas</Lbl>
              <Grid gap={3} className="sm:grid-cols-4">
                <MoneyInput label="Peças" prefix="qt" value={pecas} onChange={setPecas} />
                <MoneyInput label="Altura" prefix="m" value={altura} onChange={setAltura} />
                <MoneyInput label="Largura" prefix="m" value={largura} onChange={setLargura} />
                {unMedida === 'm³' ? (
                  <MoneyInput label="Espessura" prefix="m" value={esp} onChange={setEsp} />
                ) : (
                  <div>
                    <Lbl>Medida da peça</Lbl>
                    <b className="block font-mono text-[13.5px] font-semibold leading-[1.4]">
                      {medidaEmMetros(parseBR(altura))} × {medidaEmMetros(parseBR(largura))} m
                    </b>
                    <span className="block text-[11.5px] leading-[1.35] text-muted-foreground">
                      {num(areaUn, 3)} {produto.un} por peça
                    </span>
                  </div>
                )}
              </Grid>
              <Inline gap={3} wrap className="mt-3 rounded-lg border border-border bg-muted p-3">
                <span className="text-[12.5px] leading-[1.4] text-muted-foreground">
                  {num(nPecas, 0)} peça(s) de {medidaEmMetros(parseBR(altura))} × {medidaEmMetros(parseBR(largura))} m
                </span>
                <Inline gap={2} align="baseline" className="ml-auto">
                  <Lbl className="mb-0">Quantidade faturada</Lbl>
                  <b className="font-mono text-[15px] font-semibold leading-none tabular-nums">
                    {fmtQtd(qtd, casasQtd)} {produto.un}
                  </b>
                </Inline>
              </Inline>
              {pequenaDemais && (
                <div className="mt-2">
                  <Aviso tom="destructive" titulo="Peça pequena demais para cobrar por área">
                    A área das peças não chega a {num(10 ** -casasDaMedida(unMedida), casasDaMedida(unMedida))} {produto.un}, e o total sairia zero. Confira se a medida está em
                    metros, aumente as peças ou venda este item por unidade.
                  </Aviso>
                </div>
              )}
            </div>
          )}

          {/* ─── material e acabamentos da gráfica (UC-V443) ───────────────── */}
          {porMaterial && (
            <>
              <AcabamentosDoItem catalogo={porMaterial.acabamentos} marcados={marcados} onChange={setMarcados} />
              {conta && <ResumoDaConta conta={conta} />}
              <SituacaoDaConta
                falta={semQuantidade ? `Informe a quantidade de ${semQuantidade.nome}.` : null}
                erro={erroDaConta}
                calculando={calculando}
              />
            </>
          )}

          {/* ─── quantidade direta (não dimensional) ──────────────────────── */}
          {!dims && (
            <Grid gap={3} className="sm:grid-cols-3">
              <MoneyInput
                label={produto.un === 'h' ? 'Horas' : 'Quantidade'}
                prefix={produto.un === 'h' ? 'h' : 'qt'}
                value={qtdDireta}
                onChange={setQtdDireta}
              />
              <div>
                <Lbl>Unidade</Lbl>
                <b className="font-mono text-[13.5px] font-semibold leading-[1.4]">{produto.un}</b>
              </div>
            </Grid>
          )}

          {/* ─── valores ──────────────────────────────────────────────────── */}
          <div>
            <Lbl>Valores</Lbl>
            <Grid gap={3} className={gravando ? 'sm:grid-cols-3' : 'sm:grid-cols-4'}>
              <MoneyInput label="Valor de tabela" value={fmtUnit(produto.preco, casas.unitario)} readOnly />
              <MoneyInput
                label={porMaterial ? 'Preço por m²' : 'Valor unitário'}
                value={preco}
                onChange={setPreco}
                readOnly={!podeEditarPreco}
                help={podeEditarPreco ? undefined : 'Seu perfil não pode alterar preço'}
              />
              <MoneyInput label="Desconto" prefix="%" value={desc} onChange={setDesc} readOnly={!podeEditarPreco} />
              {/* Gravando, o acréscimo é da venda, com nome (UC-V477): na linha ele seria recusado. */}
              {!gravando && <MoneyInput label="Acréscimo" prefix="%" value={acr} onChange={setAcr} readOnly={!podeEditarPreco} />}
            </Grid>

            {/* Resumo em `bg-muted`, não no plate escuro: o plate é o total da
                VENDA na coluna direita, e ter dois blocos escuros competindo
                confunde qual número manda (handoff usa `--bg-2` aqui). */}
            <Inline gap={4} wrap align="baseline" className="mt-3 rounded-lg border border-border bg-muted p-3">
              <div>
                <Lbl className="mb-0">Unitário líquido</Lbl>
                <b className="font-mono text-[15px] font-semibold leading-none tabular-nums">{`R$ ${fmtUnit(unitario, casasUnit)}`}</b>
              </div>
              <div>
                <Lbl className="mb-0">Quantidade</Lbl>
                <b className="font-mono text-[15px] font-semibold leading-none tabular-nums">
                  {fmtQtd(qtd, casasQtd)} {produto.un}
                </b>
              </div>
              <div className="ml-auto text-right">
                <Lbl className="mb-0 text-primary">Total do item</Lbl>
                <b className="font-mono text-[17px] font-semibold leading-none tabular-nums">{brl(total)}</b>
              </div>
            </Inline>

            {!podeEditarPreco && (
              <div className="mt-2">
                <Aviso tom="info" titulo="Preço travado pelo perfil">
                  O valor vem da tabela aplicada na venda. Peça liberação ao supervisor para alterar.
                </Aviso>
              </div>
            )}
            {podeEditarPreco && abaixoDoPiso && (
              <div className="mt-2">
                {piso === 1 ? (
                  <Aviso tom="destructive" titulo="Abaixo do preço mínimo">
                    {brl(parseBR(preco))} está abaixo do preço de venda ({brl(produto.preco)}). Esta empresa não grava
                    venda abaixo do preço mínimo.
                  </Aviso>
                ) : (
                  <Aviso tom="warning" titulo="Abaixo do piso de preço">
                    {brl(parseBR(preco))} está mais de 15% abaixo da tabela ({brl(produto.preco)}). Finalizar exige
                    liberação de supervisor.
                  </Aviso>
                )}
              </div>
            )}
            <AvisoPecaReservada reserva={reserva} pedida={qtd + jaNaVenda} />
            {semEstoque && (
              <div className="mt-2">
                <Aviso tom="destructive" titulo="Quantidade acima do estoque">
                  Pedido de {fmtQtd(qtd, casasQtd)} {produto.un} com {num(produto.estoque ?? 0, 2)} em estoque —{' '}
                  {estoqueBloqueia
                    ? 'esta empresa não vende sem estoque, e a venda não grava assim.'
                    : 'vai gerar saldo negativo ou pedido de compra.'}
                </Aviso>
              </div>
            )}
          </div>

          {/* ─── execução (só serviço) ────────────────────────────────────── */}
          {/* Sem executantes (a gravação ligada não manda os da cena, UC-V405), o bloco diz o que
              falta em vez de abrir um select vazio — funcionário e data prevista não vão no payload. */}
          {servico && executantes.length === 0 && (
            <div>
              <Lbl>Execução do serviço</Lbl>
              <p className="text-[11.5px] leading-[1.5] text-muted-foreground">
                O funcionário vinculado e a data prevista ainda não são gravados pela nova venda.
              </p>
            </div>
          )}
          {servico && executantes.length > 0 && (
            <div>
              <Lbl>Execução do serviço</Lbl>
              <Grid gap={3} className="sm:grid-cols-2">
                <div>
                  <Label htmlFor="v3-exec" className="mb-1 block text-[10.5px] font-semibold uppercase tracking-[.04em] text-muted-foreground">
                    Funcionário vinculado
                  </Label>
                  <Select value={executante} onValueChange={setExecutante}>
                    <SelectTrigger id="v3-exec" className="h-9 w-full text-[13px]">
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                      {executantes.map((e) => (
                        <SafeSelectItem key={e.id} value={e.id}>
                          {e.nome} · {e.papel}
                        </SafeSelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                </div>
                <div>
                  <Label htmlFor="v3-prev" className="mb-1 block text-[10.5px] font-semibold uppercase tracking-[.04em] text-muted-foreground">
                    Data prevista
                  </Label>
                  <Input id="v3-prev" type="date" className="h-9" />
                </div>
              </Grid>
              <p className="mt-2 text-[11.5px] leading-[1.5] text-muted-foreground">
                Serviço não move estoque, e o funcionário vinculado é quem entra na apuração de comissão e na ordem de
                produção — por isso o campo só aparece quando o item é serviço.
              </p>
            </div>
          )}

          {/* ─── informações adicionais (dobra) ───────────────────────────── */}
          {gravando && (
            <span className="text-[11.5px] leading-[1.4] text-muted-foreground">
              Observações, local da aplicação e impressão: depois de adicionar, na lupa do item.
            </span>
          )}
          {!gravando && (
            <div>
              <button
                type="button"
                onClick={() => setAdicionaisAbertas((v) => !v)}
                aria-expanded={adicionaisAbertas}
                className="inline-flex items-center gap-1.5 border-0 bg-transparent py-1 text-[11px] font-semibold uppercase leading-none tracking-[.05em] text-muted-foreground"
              >
                <span aria-hidden className={adicionaisAbertas ? 'rotate-180 transition-transform' : 'transition-transform'}>
                  ▾
                </span>
                Informações adicionais do item
                {!adicionaisAbertas && preenchidas > 0 && (
                  <Pill tom="primary">
                    {preenchidas} preenchida{preenchidas > 1 ? 's' : ''}
                  </Pill>
                )}
              </button>

              {adicionaisAbertas && (
                <Stack gap={3} className="mt-2">
                  <Grid gap={3} className="sm:grid-cols-2">
                    <div>
                      <Label htmlFor="v3-obs-int" className="mb-1 block text-[10.5px] font-semibold uppercase tracking-[.04em] text-muted-foreground">
                        Observação (uso interno)
                      </Label>
                      <Textarea
                        id="v3-obs-int"
                        rows={2}
                        value={obsInterna}
                        onChange={(e) => setObsInterna(e.target.value)}
                        placeholder="Cliente aprovou arte por e-mail em 27/07"
                      />
                    </div>
                    <div>
                      <Label htmlFor="v3-obs-prod" className="mb-1 block text-[10.5px] font-semibold uppercase tracking-[.04em] text-muted-foreground">
                        Observação para a produção
                      </Label>
                      <Textarea
                        id="v3-obs-prod"
                        rows={2}
                        value={obsProducao}
                        onChange={(e) => setObsProducao(e.target.value)}
                        placeholder="Sangria de 5cm, ilhós a cada 50cm"
                      />
                    </div>
                  </Grid>
                  <Grid gap={3} className="sm:grid-cols-2">
                    <div>
                      <Label htmlFor="v3-local" className="mb-1 block text-[10.5px] font-semibold uppercase tracking-[.04em] text-muted-foreground">
                        Local da aplicação
                      </Label>
                      <Select value={local} onValueChange={setLocal}>
                        <SelectTrigger id="v3-local" className="h-9 w-full text-[13px]">
                          <SelectValue placeholder="—" />
                        </SelectTrigger>
                        <SelectContent>
                          {LOCAIS.map((l) => (
                            <SafeSelectItem key={l} value={l}>
                              {l}
                            </SafeSelectItem>
                          ))}
                        </SelectContent>
                      </Select>
                    </div>
                    <div>
                      <Label htmlFor="v3-impr" className="mb-1 block text-[10.5px] font-semibold uppercase tracking-[.04em] text-muted-foreground">
                        Tipo de impressão
                      </Label>
                      <Select value={impressao} onValueChange={setImpressao}>
                        <SelectTrigger id="v3-impr" className="h-9 w-full text-[13px]">
                          <SelectValue placeholder="—" />
                        </SelectTrigger>
                        <SelectContent>
                          {IMPRESSOES.map((i) => (
                            <SafeSelectItem key={i} value={i}>
                              {i}
                            </SafeSelectItem>
                          ))}
                        </SelectContent>
                      </Select>
                    </div>
                  </Grid>
                  <span className="text-[11.5px] leading-[1.4] text-muted-foreground">
                    A observação de uso interno e a de produção <b>não saem</b> no documento do cliente — a de produção vai
                    na ordem de produção.
                  </span>
                </Stack>
              )}
            </div>
          )}
        </Stack>

        {/* Preso à base: em tela de 720 px o "Adicionar" ficava abaixo da dobra (UC-V475). */}
        <DialogFooter className="sticky -bottom-6 z-10 -mx-6 -mb-6 border-t border-border bg-background px-6 py-3 sm:justify-between">
          <div className="text-left">
            <Lbl className="mb-0">Total do item</Lbl>
            <b className="font-mono text-[18px] font-semibold leading-none tabular-nums">{brl(total)}</b>
          </div>
          <Inline gap={2}>
            <Button variant="outline" onClick={onFechar}>
              Cancelar
            </Button>
            <Button onClick={confirmar} disabled={!podeAdicionar}>
              Adicionar à venda
            </Button>
          </Inline>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
