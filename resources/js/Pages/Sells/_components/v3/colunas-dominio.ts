/**
 * Domínio das colunas do grid — onda 6 do preview `/sells/create-v3`.
 *
 * Porte de `prototipo-ui/cowork/Felipe/venda-v3/sells-colunas.jsx`. Escolher e reordenar as
 * colunas do grid de itens, incluindo as fiscais.
 *
 * ⚠️ Nenhum cálculo de valor aqui — só quais colunas aparecem e em que ordem.
 *
 * O QUE PRECISA SOBREVIVER A DADO PODRE
 * A preferência mora em `localStorage`, que é entrada NÃO CONFIÁVEL: o usuário pode
 * editar, uma versão futura pode remover uma coluna, e um JSON truncado é possível.
 * Por isso o `carregar` é defensivo em quatro frentes — JSON inválido, tipo errado,
 * chave que não existe mais e a ausência de coluna fixa. Uma tela de venda que quebra
 * porque o `localStorage` tem lixo é pior que uma tela sem preferência salva.
 */

export const CHAVE_LOCALSTORAGE = 'oimpresso.vendas.sdd.colunas';

export type GrupoDeColuna = 'ident' | 'medida' | 'valor' | 'fiscal' | 'producao' | 'estoque';

export type DefinicaoDeColuna = {
  k: string;
  label: string;
  grupo: GrupoDeColuna;
  /** Fixa = a linha não existe sem ela. Não pode ser removida nem reordenada para fora. */
  fixa?: boolean;
  /** Entra na configuração inicial de quem nunca mexeu. */
  padrao?: boolean;
  largura?: number;
};

export const GRUPOS: { k: GrupoDeColuna; label: string }[] = [
  { k: 'ident', label: 'Identificação' },
  { k: 'medida', label: 'Medidas' },
  { k: 'valor', label: 'Valores' },
  { k: 'fiscal', label: 'Classificação fiscal' },
  { k: 'producao', label: 'Produção' },
  { k: 'estoque', label: 'Estoque' },
];

/*
 * ⚠️ A ORDEM DESTE ARRAY É A ORDEM DE LEITURA DO GRID.
 * `colunasPadraoDoGrid()` filtra preservando a posição, então quem nunca mexeu vê as colunas
 * exatamente nesta sequência. Agrupar "fixas primeiro" jogava **R$ Total para o 4º
 * lugar**, na frente de desconto e acréscimo — e num grid de venda o total da linha é o
 * fim da conta, não o meio. Ficou latente enquanto o grid renderizava seis colunas
 * literais e ignorava a preferência; apareceu como regressão de pixel (2,63% em
 * `Sells/CreateV3`) assim que a preferência passou a mandar. A âncora de design põe o
 * total por último (`prototipo-ui/cowork/Felipe/venda-v3/sells-colunas.jsx`), e a tela também
 * punha antes desta onda. `fixa`/`padrao` seguem marcadas no próprio item — o papel de
 * cada coluna não depende de onde ela está na lista.
 */
/*
 * Rótulos e grupos alinhados à âncora `COLUNAS` de `prototipo-ui/cowork/Wagner/venda-v3.jsx`
 * (UC-V415, 2026-11-24) SÓ onde a coluna é a mesma: a chave `k` não muda, então a escolha que o
 * operador salvou (CHAVE_LOCALSTORAGE) continua valendo. "Comprimento (m)" mantém a unidade que
 * a produção já mostrava. As colunas que só existem de um dos lados ficam como estão: tirar
 * apagaria escolha salva, e "R$ desconto"/"R$ outros"/"R$ tabela" calculam dinheiro (REGRA MESTRE).
 */
export const COLUNAS: DefinicaoDeColuna[] = [
  // ── as 6 do padrão, na ordem em que o operador lê a linha ──
  { k: 'produto', label: 'Produto / serviço', grupo: 'ident', fixa: true, largura: 260 },
  { k: 'qtd', label: 'Quant.', grupo: 'valor', fixa: true, largura: 90 },
  { k: 'preco', label: 'R$ valor', grupo: 'valor', fixa: true, largura: 110 },
  { k: 'desc', label: 'Desc. %', grupo: 'valor', padrao: true, largura: 112 }, // UC-V441: cabe o botão % / R$
  { k: 'acr', label: 'Acrésc. %', grupo: 'valor', padrao: true, largura: 90 },
  { k: 'total', label: 'R$ total', grupo: 'valor', fixa: true, largura: 110 },

  // identificação
  { k: 'sku', label: 'Cód. produto', grupo: 'ident', largura: 120 },
  { k: 'ean', label: 'Código de barras', grupo: 'ident', largura: 140 },
  { k: 'fabrica', label: 'Cód. de fábrica', grupo: 'ident', largura: 130 },
  { k: 'categoria', label: 'Categoria', grupo: 'ident', largura: 140 },

  // medidas
  { k: 'un', label: 'Unidade', grupo: 'ident', largura: 80 },
  { k: 'altura', label: 'Comprimento (m)', grupo: 'medida', largura: 100 },
  { k: 'largura', label: 'Largura (m)', grupo: 'medida', largura: 100 },
  { k: 'esp', label: 'Espessura (m)', grupo: 'medida', largura: 110 },
  { k: 'area', label: 'Área un.', grupo: 'medida', largura: 100 },
  { k: 'pecas', label: 'Peças', grupo: 'medida', largura: 80 },

  // fiscal
  { k: 'ncm', label: 'NCM', grupo: 'fiscal', largura: 110 },
  { k: 'cfop', label: 'CFOP', grupo: 'fiscal', largura: 90 },
  { k: 'cst', label: 'CST', grupo: 'fiscal', largura: 90 },
  { k: 'aliq', label: 'Alíquota', grupo: 'fiscal', largura: 100 },
  { k: 'origem', label: 'Origem', grupo: 'fiscal', largura: 120 },

  // produção
  { k: 'acabamento', label: 'Acabamento', grupo: 'producao', largura: 150 },
  { k: 'aplicacao', label: 'Aplicação', grupo: 'producao', largura: 130 },
  { k: 'impressao', label: 'Tipo de impressão', grupo: 'producao', largura: 150 },
  { k: 'executante', label: 'Funcionário', grupo: 'producao', largura: 150 },
  { k: 'prazo', label: 'Prazo da etapa', grupo: 'producao', largura: 110 },

  // estoque
  { k: 'estoque', label: 'Estoque', grupo: 'estoque', largura: 100 },
  { k: 'saldoApos', label: 'Saldo após', grupo: 'estoque', largura: 110 },
  { k: 'lote', label: 'Lote', grupo: 'estoque', largura: 110 },
  { k: 'deposito', label: 'Depósito', grupo: 'estoque', largura: 130 },
];

export const CHAVES_FIXAS = COLUNAS.filter((c) => c.fixa).map((c) => c.k);

export function definicaoDe(k: string): DefinicaoDeColuna | undefined {
  return COLUNAS.find((c) => c.k === k);
}

/** Configuração de quem nunca mexeu: fixas + as marcadas como padrão, na ordem do catálogo. */
export function colunasPadraoDoGrid(): string[] {
  return COLUNAS.filter((c) => c.fixa || c.padrao).map((c) => c.k);
}

/**
 * Sanea uma lista vinda de fora (localStorage, prop, URL).
 *
 * Quatro defesas, e cada uma corresponde a um jeito real de o dado chegar podre:
 *   - não é array → cai no padrão;
 *   - chave que não existe mais (coluna removida numa versão) → descartada;
 *   - chave repetida → mantém a primeira;
 *   - coluna FIXA ausente → reinserida, porque a linha não existe sem ela.
 */
export function sanearColunas(entrada: unknown): string[] {
  if (!Array.isArray(entrada)) return colunasPadraoDoGrid();

  const vistas = new Set<string>();
  const validas = entrada.filter((k): k is string => {
    if (typeof k !== 'string' || vistas.has(k) || !definicaoDe(k)) return false;
    vistas.add(k);
    return true;
  });

  if (validas.length === 0) return colunasPadraoDoGrid();

  // fixa que faltou volta na frente — sem ela o grid não tem produto, quantidade ou total
  const faltantes = CHAVES_FIXAS.filter((k) => !vistas.has(k));
  return [...faltantes, ...validas];
}

/** Lê a preferência salva. Nunca lança: `localStorage` pode estar bloqueado ou com lixo. */
export function carregarColunas(storage?: Pick<Storage, 'getItem'>): string[] {
  try {
    const bruto = (storage ?? window.localStorage).getItem(CHAVE_LOCALSTORAGE);
    if (!bruto) return colunasPadraoDoGrid();
    return sanearColunas(JSON.parse(bruto));
  } catch {
    return colunasPadraoDoGrid();
  }
}

/** Grava a preferência. Silencioso em erro — modo anônimo e cota cheia não podem quebrar a venda. */
export function salvarColunas(chaves: string[], storage?: Pick<Storage, 'setItem'>): void {
  try {
    (storage ?? window.localStorage).setItem(CHAVE_LOCALSTORAGE, JSON.stringify(chaves));
  } catch {
    /* preferência de coluna não vale derrubar a tela */
  }
}

/** Move uma coluna. Fixa não sai do lugar, e índice fora da lista é ignorado. */
export function moverColuna(chaves: string[], de: number, para: number): string[] {
  if (de === para) return chaves;
  if (de < 0 || de >= chaves.length || para < 0 || para >= chaves.length) return chaves;

  const alvo = chaves[de]!;
  if (definicaoDe(alvo)?.fixa) return chaves;
  if (definicaoDe(chaves[para]!)?.fixa) return chaves;

  const resto = chaves.filter((_, i) => i !== de);
  return [...resto.slice(0, para), alvo, ...resto.slice(para)];
}

/** Liga/desliga uma coluna. Fixa não desliga — é o que impede o grid ficar sem total. */
export function alternarColuna(chaves: string[], k: string): string[] {
  if (!definicaoDe(k)) return chaves;
  if (chaves.includes(k)) {
    if (definicaoDe(k)?.fixa) return chaves;
    return chaves.filter((x) => x !== k);
  }
  return [...chaves, k];
}

/* ─────────────────────────────────────────────────────────────────────────────
   DA PREFERÊNCIA PARA O GRID
   Até aqui o arquivo respondia "quais colunas e em que ordem". Faltava a ponte:
   o grid renderizava seis colunas literais e ignorava a preferência inteira — o
   usuário escolhia no modal e nada mudava na tela.

   ⚠️ Segue valendo o aviso do topo: nenhum cálculo de valor aqui. Dinheiro
   (`total`) e a composição do nome do produto ficam na Page, que é quem tem
   `linhaTotal` e o parse pt-BR. Aqui só sai TEXTO de dado que a linha já tem.
   ────────────────────────────────────────────────────────────────────────── */

/** Colunas que a linha edita (input). O resto é leitura. */
export const COLUNAS_EDITAVEIS = ['qtd', 'preco', 'desc', 'acr'] as const;

/** Colunas que a Page compõe sozinha — nome+SKU e o total em dinheiro. */
export const COLUNAS_DA_PAGE = ['produto', 'total'] as const;

export function ehEditavel(k: string): boolean {
  return (COLUNAS_EDITAVEIS as readonly string[]).includes(k);
}
export function ehDaPage(k: string): boolean {
  return (COLUNAS_DA_PAGE as readonly string[]).includes(k);
}

/** O que uma linha do grid oferece de leitura. Só o que a venda REALMENTE carrega. */
export type LinhaDoGrid = {
  sku: string;
  un: string;
  medidas: string | null;
  estoque: number | null;
  /* Produção, vindos do lançamento (UC-V416). Opcionais: a linha da cena não os traz. */
  executante?: string | null;
  impressao?: string;
};

/** Os campos de produção que o lançamento coleta e a linha da venda guarda (UC-V416). */
export type CamposDeProducao = {
  executante: string | null;
  local: string;
  impressao: string;
};

/**
 * Recorta do item lançado só os campos de produção, para a Page juntar à linha.
 * Nenhum campo de valor ou de quantidade passa por aqui: preço, desconto e
 * quantidade seguem pelo caminho que já existia.
 */
export function camposDeProducao(item: CamposDeProducao): CamposDeProducao {
  return { executante: item.executante, local: item.local, impressao: item.impressao };
}

/** Texto livre vazio é ausência de dado: devolve `null`, não string vazia. */
function textoOuNada(v: string | null | undefined): string | null {
  const t = (v ?? '').trim();
  return t === '' ? null : t;
}

/** O recorte do catálogo que o grid consulta por SKU. */
export type ProdutoDoGrid = {
  sku: string;
  ean: string | null;
  fabrica: string | null;
  categoria: string | null;
};

/**
 * Resolve a preferência em definições, na ordem escolhida.
 * Chave desconhecida é descartada — `sanearColunas` já filtra, mas quem chama pode
 * vir de outro caminho e um `undefined` aqui viraria coluna fantasma no cabeçalho.
 */
export function colunasVisiveis(ativas: string[]): DefinicaoDeColuna[] {
  return ativas.map(definicaoDe).filter((c): c is DefinicaoDeColuna => !!c);
}

/**
 * Texto de leitura de uma coluna.
 *
 * `null` quer dizer **a venda ainda não tem fonte para este dado** — e é
 * deliberado que isso seja distinguível de string vazia: quem renderiza decide
 * o que fazer com a ausência, e o `casos.md` lista quais colunas estão nesse
 * estado. Medida/fiscal/produção dependem de campos que o lançamento coleta mas
 * a linha da venda ainda descarta, ou que só existem no drawer de detalhe.
 */
export function textoDaColuna(
  k: string,
  linha: LinhaDoGrid,
  produto?: ProdutoDoGrid,
): string | null {
  switch (k) {
    case 'sku':
      return linha.sku;
    case 'un':
      return linha.un;
    case 'ean':
      return produto?.ean ?? null;
    case 'fabrica':
      return produto?.fabrica ?? null;
    case 'categoria':
      return produto?.categoria ?? null;
    case 'estoque':
      return linha.estoque === null ? 'não controla' : String(linha.estoque);
    case 'impressao':
      return textoOuNada(linha.impressao);
    case 'executante':
      return textoOuNada(linha.executante);
    default:
      return null;
  }
}
