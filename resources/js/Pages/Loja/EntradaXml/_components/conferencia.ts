// O estado da conferência da nota e o corpo de POST /loja/entrada-xml/{nota}/compra. Sem JSX, para o teste ler direto.
export interface Sugestao { motivo: 'lembrada' | 'ean' | 'nome'; product_id: number; produto: string; variation_id: number | null; grade: string }
export interface LinhaDaNota {
  item_id: number; codigo: string; ean: string | null; descricao: string; ncm: string; unidade: string; quantidade: number; valor: number; sugestao: Sugestao | null;
}
export interface Conferencia {
  id: number; numero: string; emissao: string; valor: number;
  fornecedor: { nome: string; cnpj: string; cadastrado: { id: number; nome: string } | null };
  conta: { produtos: number; desconto: number; frete: number; outras: number; parcelas: { vencimento: string; valor: number }[]; erro: string | null };
  linhas: LinhaDaNota[];
}
export interface PecaEscolhida { product_id: number; nome: string; motivo: Sugestao['motivo'] | null; variation_id: number | null }
export interface PecaNova { nome: string; categoria: string; preco: number; tamanhos: string; cores: string }
export interface EstadoDaLinha {
  /** Peças em cada unidade da nota (1 caixa = 6 peças). */
  porUnidade: number;
  peca: PecaEscolhida | null;
  nova: PecaNova | null;
  /** Quantidade por célula: variation_id na peça que existe; "M/Preto" na nova. */
  quantidades: Record<string, number>;
}

export const MOTIVO: Record<Sugestao['motivo'], string> = { lembrada: 'Casada numa nota anterior', ean: 'Mesmo código de barras', nome: 'Mesmo nome' };
export const SEM_CATEGORIA = 'sem';

export const lista = (texto: string) => [...new Map(texto.split(/[,;\n]/).map((t) => t.trim()).filter(Boolean).map((t) => [t.toLocaleLowerCase('pt-BR'), t])).values()];

/** Os nomes da grade nova, linha por linha: "P/Preto", só "P", só "Preto" ou, sem nada escrito, a peça única (""). */
export function nomesDaGrade(n: Pick<PecaNova, 'tamanhos' | 'cores'>): string[][] {
  const t = lista(n.tamanhos);
  const c = lista(n.cores);
  if (t.length === 0) return c.length === 0 ? [['']] : c.map((cor) => [cor]);
  return t.map((tam) => (c.length === 0 ? [tam] : c.map((cor) => `${tam}/${cor}`)));
}

export const total = (l: LinhaDaNota, e: EstadoDaLinha) => arredondar(l.quantidade * e.porUnidade);
export const custo = (l: LinhaDaNota, e: EstadoDaLinha) => (total(l, e) > 0 ? l.valor / total(l, e) : 0);
const arredondar = (n: number) => Math.round(n * 10000) / 10000;

export function estadoInicial(l: LinhaDaNota): EstadoDaLinha {
  const s = l.sugestao;
  return {
    porUnidade: 1, nova: null, quantidades: s?.variation_id ? { [s.variation_id]: l.quantidade } : {},
    peca: s && { product_id: s.product_id, nome: s.grade ? `${s.produto} ${s.grade}` : s.produto, motivo: s.motivo, variation_id: s.variation_id },
  };
}

/** As quantidades que valem: peça de tamanho único leva a linha inteira; tamanho apagado da grade nova não conta. */
export function quantidades(l: LinhaDaNota, e: EstadoDaLinha): Record<string, number> {
  if (e.peca?.variation_id) return { [e.peca.variation_id]: total(l, e) };
  if (!e.nova) return e.peca ? e.quantidades : {};
  const nomes = nomesDaGrade(e.nova).flat();
  return nomes.length === 1 ? { [nomes[0] ?? '']: total(l, e) } : Object.fromEntries(nomes.map((n) => [n, e.quantidades[n] ?? 0]));
}

/** O que falta nesta linha, em uma frase; nulo quando está pronta. */
export function falta(l: LinhaDaNota, e: EstadoDaLinha): string | null {
  if (!e.peca && !e.nova) return 'Escolha a peça ou cadastre uma nova.';
  if (e.nova && !e.nova.nome.trim()) return 'Dê um nome para a peça nova.';
  const quer = total(l, e);
  if (quer <= 0) return 'Diga quantas peças vêm em cada unidade.';
  const tem = arredondar(Object.values(quantidades(l, e)).reduce((s, q) => s + q, 0));
  if (tem === quer) return null;
  const n = (v: number) => v.toLocaleString('pt-BR');
  return tem < quer ? `Faltam ${n(arredondar(quer - tem))} de ${n(quer)} peças.` : `Passou ${n(arredondar(tem - quer))} das ${n(quer)} peças da nota.`;
}

export function corpo(linhas: LinhaDaNota[], estados: Record<number, EstadoDaLinha>, geral: { location_id: number; chegou: boolean; parcelas: boolean }) {
  return {
    ...geral,
    linhas: linhas.map((l) => {
      const e = estados[l.item_id] ?? estadoInicial(l);
      const itens = Object.entries(quantidades(l, e)).filter(([, q]) => q > 0);
      return {
        item_id: l.item_id, por_unidade: e.porUnidade,
        ...(e.nova
          ? { nova: { nome: e.nova.nome.trim(), category_id: e.nova.categoria === SEM_CATEGORIA ? null : Number(e.nova.categoria), preco: e.nova.preco, grade: itens.map(([nome, quantidade]) => ({ nome, quantidade })) } }
          : { pecas: itens.map(([id, quantidade]) => ({ variation_id: Number(id), quantidade })) }),
      };
    }),
  };
}
