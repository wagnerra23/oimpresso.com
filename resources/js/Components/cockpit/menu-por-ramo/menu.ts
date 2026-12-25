// Menu por ramo (ADR 0511): o que o servidor manda em `shell.menu_novo` e as contas que o shell faz com ele.
// Casos: resources/js/Layouts/AppShellV2.casos.md (UC-SHELL-18 a UC-SHELL-25).
import { createContext, useContext, useEffect, useSyncExternalStore } from 'react';

export interface TelaDoMenu {
  nome: string;
  href: string;
  inertia: boolean;
  /** Fica no botão Mais, a não ser que seja a tela aberta. */
  mais?: boolean;
  /** Nomes que a tela tinha no menu anterior: a busca acha por eles. */
  antes?: string[];
  /** Palavras que a pessoa digita e não estão no nome ("boleto" acha Cobrança). */
  busca?: string[];
  /** Segunda linha de abas. */
  dentro?: TelaDoMenu[];
  /** A tela já desenha as abas de `dentro`: elas só entram na busca. */
  abas_na_tela?: boolean;
}

export interface LugarDoMenu {
  chave: string;
  nome: string;
  icone: string;
  telas: TelaDoMenu[];
  acoes: TelaDoMenu[];
  pendentes?: number;
  rotas?: string[];
}

export interface GrupoDoMenu {
  chave: string;
  nome: string;
  icone: string;
  cor: number;
  lugares: LugarDoMenu[];
}

export interface MenuNovo {
  topo: LugarDoMenu[];
  grupos: GrupoDoMenu[];
  conta: TelaDoMenu[];
}

export interface OndeEstou {
  lugar: LugarDoMenu;
  grupo?: GrupoDoMenu;
  /** Aba da primeira linha. */
  aba?: TelaDoMenu;
  /** Aba da segunda linha. */
  filha?: TelaDoMenu;
}

/** O endereço do lugar no menu: a primeira tela que não está em Mais. */
export const enderecoDo = (l: LugarDoMenu): string => (l.telas.find((t) => !t.mais) ?? l.telas[0])?.href ?? '#';

const BASE = 'http://x';
const limparBarra = (p: string) => p.replace(/\/+$/, '') || '/';

/**
 * Quanto um endereço do menu casa com a página: 0 = não casa. Vence o caminho mais longo e, no mesmo caminho,
 * quem acerta mais da consulta (`/units?aba=marcas` ganha de `/units`). Consulta que não bate elimina.
 */
function casa(href: string, url: URL): number {
  const alvo = new URL(href, BASE);
  const caminho = limparBarra(alvo.pathname);
  const atual = limparBarra(url.pathname);
  if (caminho === '/' ? atual !== '/' : atual !== caminho && !atual.startsWith(`${caminho}/`)) return 0;
  const consulta = [...alvo.searchParams];
  if (consulta.length > 0 && (atual !== caminho || consulta.some(([k, v]) => url.searchParams.get(k) !== v))) return 0;
  return caminho.length * 100 + consulta.length * 10 + (atual === caminho ? 5 : 1);
}

/** Lugar, aba e segunda linha da página aberta; nulo quando ela não está no menu. */
export function ondeEstou(menu: MenuNovo, endereco: string): OndeEstou | null {
  const url = new URL(endereco, BASE);
  let melhor: OndeEstou | null = null;
  let pontos = 0;
  const testar = (p: number, onde: OndeEstou) => {
    if (p > pontos) {
      pontos = p;
      melhor = onde;
    }
  };
  const varrer = (lugar: LugarDoMenu, grupo?: GrupoDoMenu) => {
    for (const aba of lugar.telas) {
      // A filha é testada antes: no empate (a mãe abre a primeira filha), a marca vai para as duas linhas.
      for (const filha of aba.dentro ?? []) testar(casa(filha.href, url), { lugar, grupo, aba, filha });
      testar(casa(aba.href, url), { lugar, grupo, aba });
    }
    // Botão de ação abre o lugar sem marcar aba; endereço extra do módulo vale menos que uma tela de verdade.
    for (const acao of lugar.acoes) testar(casa(acao.href, url), { lugar, grupo });
    for (const rota of lugar.rotas ?? []) testar(casa(rota, url) - 3, { lugar, grupo });
  };
  menu.topo.forEach((l) => varrer(l));
  menu.grupos.forEach((g) => g.lugares.forEach((l) => varrer(l, g)));
  return melhor;
}

/** Lista e janela abrem fora do `.cockpit`, onde a letra do sistema não chega sozinha. */
export const LETRA_DO_SISTEMA = "font-['IBM_Plex_Sans',ui-sans-serif,system-ui,sans-serif]";

/**
 * Quantas abas cabem inteiras em `espaco`, contando o botão Mais quando sobra alguma. A aberta fica sempre à vista
 * (o PageHeaderTabs a põe na última posição), então o lugar dela é reservado.
 */
export function quantasCabem(larguras: number[], aberta: number, teto: number, espaco: number, mais: number): number {
  for (let n = teto; n > 1; n--) {
    const vistas = larguras.slice(0, n);
    if (aberta >= n) vistas[n - 1] = larguras[aberta] ?? 0;
    const soma = vistas.reduce((a, b) => a + b, 0) + (n < larguras.length ? mais : 0);
    if (soma <= espaco) return n;
  }
  return 1;
}

/** Abas da primeira linha: até `teto`, e o resto em Mais. Sobrando espaço, quem era de Mais fica à vista. */
export function repartir(lugar: LugarDoMenu, teto = 7): { ordem: TelaDoMenu[]; aVista: number } {
  if (lugar.telas.length <= teto) return { ordem: lugar.telas, aVista: lugar.telas.length };
  const frente = lugar.telas.filter((t) => !t.mais);
  return { ordem: [...frente, ...lugar.telas.filter((t) => t.mais)], aVista: Math.min(teto, frente.length || teto) };
}

// ── busca ──────────────────────────────────────────────────────────────

export interface Achado {
  tela: TelaDoMenu;
  acao: boolean;
  icone: string;
  cor?: number;
  /** Onde fica: "Comercial › Vendas". */
  caminho: string;
  /** Nome anterior que casou com o texto, quando o nome atual não casa. */
  antes?: string;
}

const NOME_DO_TOPO = 'Início';
export const semAcento = (s: string): string => s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');

function indice(menu: MenuNovo): Achado[] {
  const saida: Achado[] = [];
  const por = (tela: TelaDoMenu, acao: boolean, icone: string, partes: string[], cor?: number) =>
    saida.push({ tela, acao, icone, cor, caminho: partes.filter((p, i) => i === 0 || (p !== tela.nome && p !== partes[i - 1])).join(' › ') });
  const lugar = (l: LugarDoMenu, g?: GrupoDoMenu) => {
    const partes = [g?.nome ?? NOME_DO_TOPO, l.nome];
    for (const t of l.telas) {
      if (!t.dentro?.some((d) => d.href === t.href)) por(t, false, l.icone, partes, g?.cor);
      for (const d of t.dentro ?? []) por(d, false, l.icone, [...partes, t.nome], g?.cor);
    }
    for (const a of l.acoes) por(a, true, 'plus', partes, g?.cor);
  };
  menu.topo.forEach((l) => lugar(l));
  menu.grupos.forEach((g) => g.lugares.forEach((l) => lugar(l, g)));
  menu.conta.forEach((t) => por(t, false, 'user', ['Menu da pessoa']));
  return saida;
}

/** A tela lista as palavras da mais própria para a menos: "boleto" é a primeira de Cobrança e a última de Faturas. */
const ordemNaBusca = (palavras: string[] | undefined, busca: string): number => {
  const i = (palavras ?? []).findIndex((p) => semAcento(p).startsWith(busca));
  return i < 0 ? 0 : 18 - i * 3;
};

/** Telas e ações pelo nome novo ou antigo, sem ligar para acento; o nome igual vem primeiro. */
export function procurar(menu: MenuNovo, texto: string, teto = 8): Achado[] {
  const busca = semAcento(texto).trim();
  const palavras = busca.split(/\s+/).filter(Boolean);
  if (palavras.length === 0) return [];
  return indice(menu)
    .flatMap((a) => {
      const nome = semAcento(a.tela.nome);
      const antigos = a.tela.antes ?? [];
      const tudo = [nome, ...antigos.map(semAcento), ...(a.tela.busca ?? []).map(semAcento), semAcento(a.caminho)].join(' ');
      if (!palavras.every((p) => tudo.includes(p))) return [];
      const antigo = antigos.find((n) => semAcento(n).includes(busca));
      const pontos = (nome === busca ? 100 : 0) + (nome.startsWith(busca) ? 50 : 0) + (nome.includes(busca) ? 20 : 0) + (antigo ? 24 : 0) + ordemNaBusca(a.tela.busca, busca) - nome.length / 40;
      return [{ achado: { ...a, antes: nome.includes(busca) ? undefined : antigo }, pontos }];
    })
    .sort((a, b) => b.pontos - a.pontos)
    .slice(0, teto)
    .map((x) => x.achado);
}

// ── escolha da pessoa: menu novo ou o anterior ─────────────────────────

const CHAVE = 'oimpresso.menu';
const ANTERIOR = 'anterior';
const ouvintes = new Set<() => void>();
let naMemoria: string | null = null;

const lerEscolha = (): string | null => {
  try {
    return window.localStorage.getItem(CHAVE);
  } catch {
    return naMemoria; // sem storage, vale até fechar a página
  }
};

export function usarMenuAnterior(anterior: boolean): void {
  naMemoria = anterior ? ANTERIOR : null;
  try {
    if (anterior) window.localStorage.setItem(CHAVE, ANTERIOR);
    else window.localStorage.removeItem(CHAVE);
  } catch {
    /* naMemoria cobre */
  }
  ouvintes.forEach((avisar) => avisar());
}

export function useMenuAnterior(): boolean {
  return useSyncExternalStore(
    (avisar) => {
      ouvintes.add(avisar);
      return () => ouvintes.delete(avisar);
    },
    () => lerEscolha() === ANTERIOR,
    () => false,
  );
}

// ── para as barras de abas que as telas já tinham ──────────────────────

export interface AbasNoShell {
  /** Endereços que o menu do lado ou a barra do lugar já mostra. Vazio = menu anterior, e as telas ficam como sempre. */
  enderecos: ReadonlySet<string>;
  /** Endereço da página aberta. */
  tela: string;
  /** A tela diz o número de cada aba (notas a transmitir, casos), e a barra do lugar mostra. */
  anotar: (numeros: Record<string, number | string>) => void;
}

export const SEM_ABAS_NO_SHELL: AbasNoShell = { enderecos: new Set(), tela: '', anotar: () => undefined };
export const AbasDoShell = createContext<AbasNoShell>(SEM_ABAS_NO_SHELL);

export function enderecosDoMenu(menu: MenuNovo): Set<string> {
  const saida = new Set<string>();
  for (const l of [...menu.topo, ...menu.grupos.flatMap((g) => g.lugares)]) {
    for (const t of l.telas) {
      saida.add(t.href);
      t.dentro?.forEach((d) => saida.add(d.href));
    }
  }
  return saida;
}

/** O menu por ramo está em uso: a barra do lugar é quem mostra as abas do módulo. */
export const useAbasNoShell = (): boolean => useContext(AbasDoShell).enderecos.size > 0;

interface Aba { href: string; badge?: number | string }

const caminhoDe = (href: string) => new URL(href, BASE).pathname;

/** Só as abas que o menu não mostra; sobrando apenas a da página aberta, nenhuma (não há para onde ir). */
export function useAbasQueFaltam<T extends Aba>(abas: T[]): T[] {
  const { enderecos, tela, anotar } = useContext(AbasDoShell);
  const numeros = enderecos.size === 0 ? '' : JSON.stringify(Object.fromEntries(abas.filter((a) => a.badge != null && enderecos.has(a.href)).map((a) => [a.href, a.badge])));
  useEffect(() => {
    if (numeros !== '' && numeros !== '{}') anotar(JSON.parse(numeros) as Record<string, number | string>);
  }, [numeros, anotar]);
  if (enderecos.size === 0) return abas;
  const faltam = abas.filter((a) => !enderecos.has(a.href));
  return faltam.length === 1 && faltam.length < abas.length && caminhoDe(faltam[0]!.href) === caminhoDe(tela) ? [] : faltam;
}

/** Todas já estão na barra do lugar: quem desenha uma faixa em volta das abas não desenha nada. */
export function useTudoNoShell(abas: Aba[]): boolean {
  const faltam = useAbasQueFaltam(abas);
  return abas.length > 0 && faltam.length === 0;
}
