// Menu por ramo (ADR 0511): o que o servidor manda em `shell.menu_novo` e as contas que o shell faz com ele.
// Casos: resources/js/Layouts/AppShellV2.casos.md (UC-SHELL-18 a UC-SHELL-25).
import { createContext, useContext, useEffect, useLayoutEffect, useRef, useState, useSyncExternalStore, type CSSProperties, type RefObject } from 'react';
import { alinharTela, recuoDa } from './alinhar';

export interface TelaDoMenu {
  nome: string;
  href: string;
  inertia: boolean;
  /** Onde a tela para depois do redirecionamento do servidor. */
  abre?: string;
  /** Outros começos de endereço desta aba: a ficha que a tela abre e que mora em outro caminho (`/crm/negocios/12` é do Funil). */
  tambem?: string[];
  /** Fica no botão Mais, a não ser que seja a tela aberta. */
  mais?: boolean;
  /** Não é aba nem vai em Mais: a porta é dentro da própria tela do lugar. A busca acha. */
  fora?: boolean;
  /** Nomes que a tela tinha no menu anterior: a busca acha por eles. */
  antes?: string[];
  /** Palavras que a pessoa digita e não estão no nome ("boleto" acha Cobrança). */
  busca?: string[];
  /** Segunda linha de abas. */
  dentro?: TelaDoMenu[];
  /** O endereço da mãe abre uma das filhas: a segunda linha começa por elas, sem "Todas". */
  abre_filha?: boolean;
  /** Nome da própria tela na segunda linha; sem ele, "Todas". */
  propria?: string;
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
export const enderecoDo = (l: LugarDoMenu): string => (l.telas.find((t) => !t.mais && !t.fora) ?? l.telas[0])?.href ?? '#';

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
  const quanto = (t: TelaDoMenu) => Math.max(...[t.href, ...(t.abre ? [t.abre] : []), ...(t.tambem ?? [])].map((h) => casa(h, url)));
  const varrer = (lugar: LugarDoMenu, grupo?: GrupoDoMenu) => {
    for (const aba of lugar.telas) {
      // A filha é testada antes: no empate (a mãe abre a primeira filha), a marca vai para as duas linhas.
      for (const filha of aba.dentro ?? []) testar(quanto(filha), { lugar, grupo, aba, filha });
      testar(quanto(aba), { lugar, grupo, aba });
    }
    // Botão de ação abre o lugar sem marcar aba; endereço extra do módulo vale menos que uma tela de verdade.
    for (const acao of lugar.acoes) testar(casa(acao.href, url), { lugar, grupo });
    for (const rota of lugar.rotas ?? []) testar(casa(rota, url) - 3, { lugar, grupo });
  };
  menu.topo.forEach((l) => varrer(l));
  menu.grupos.forEach((g) => g.lugares.forEach((l) => varrer(l, g)));
  return melhor;
}

export interface TituloDaTela {
  title: string;
  suffix?: string;
}

/** No celular, o nome comprido quebraria em duas linhas: fica só a tela, porque o lugar está na faixa de abas logo acima. */
export const CABE_NO_CELULAR = 30;

/**
 * Título pelo menu: "Banco · Contas bancárias". Um nome que já diz o outro fica sozinho ("Caixa do turno", "Clientes").
 * Nulo quando a página é uma tela de dentro da aba: a venda 123 não se chama "Todas as vendas".
 */
export function tituloDaTela(onde: OndeEstou | null, endereco: string): TituloDaTela | undefined {
  const alvo = onde?.filha ?? onde?.aba;
  if (!onde || !alvo || ![alvo.href, alvo.abre ?? alvo.href].some((h) => limparBarra(new URL(h, BASE).pathname) === limparBarra(new URL(endereco, BASE).pathname))) return undefined;
  // A segunda linha fala da aba, quando a aba é uma tela; em Relatórios ela é só um grupo, e vale o lugar.
  const mae = onde.filha && onde.aba && onde.aba.href !== onde.aba.dentro?.[0]?.href ? onde.aba.nome : onde.lugar.nome;
  const [a, b] = [uteis(mae), uteis(alvo.nome)];
  if (contem(a, b)) return { title: alvo.nome };
  return semAcento(mae).startsWith(semAcento(alvo.nome)) ? { title: mae } : { title: mae, suffix: ` · ${alvo.nome}` };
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
  const telas = lugar.telas.filter((t) => !t.fora);
  if (telas.length <= teto) return { ordem: telas, aVista: telas.length };
  const frente = telas.filter((t) => !t.mais);
  return { ordem: [...frente, ...telas.filter((t) => t.mais)], aVista: Math.min(teto, frente.length || teto) };
}

// ── busca ──────────────────────────────────────────────────────────────

export interface Achado {
  tela: TelaDoMenu;
  acao: boolean;
  icone: string;
  cor?: number;
  /** Onde fica: "Comercial › Vendas". */
  caminho: string;
  /** Relatório responde depois da tela em que se trabalha: "despesa" é lançar antes de conferir. */
  relatorio: boolean;
  /** Nome do lugar, e se a tela é a que ele abre. */
  lugar: string;
  porta: boolean;
  /** Nome anterior que casou com o texto, quando o nome atual não casa. */
  antes?: string;
}

const NOME_DO_TOPO = 'Início';
/** Toda pessoa tem, e o menu do servidor não lista: é o primeiro item do menu da pessoa. */
export const MEU_PERFIL: TelaDoMenu = { nome: 'Meu perfil', href: '/perfil', inertia: true, busca: ['trocar senha', 'minha senha', 'meus dados'] };
export const semAcento = (s: string): string => s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');

function indice(menu: MenuNovo): Achado[] {
  const saida: Achado[] = [];
  const por = (tela: TelaDoMenu, acao: boolean, icone: string, partes: string[], cor?: number, l?: LugarDoMenu, porta = false) =>
    saida.push({ tela, acao, icone, cor, lugar: l?.nome ?? '', relatorio: l?.chave === 'relatorios', porta, caminho: partes.filter((p, i) => i === 0 || (p !== tela.nome && p !== partes[i - 1])).join(' › ') });
  const varrer = (l: LugarDoMenu, g?: GrupoDoMenu) => {
    const partes = [g?.nome ?? NOME_DO_TOPO, l.nome];
    const porta = enderecoDo(l);
    for (const t of l.telas) {
      if (!t.dentro?.some((d) => d.href === t.href)) por(t, false, l.icone, partes, g?.cor, l, t.href === porta);
      for (const d of t.dentro ?? []) por(d, false, l.icone, [...partes, t.nome], g?.cor, l, d.href === porta);
    }
    for (const a of l.acoes) por(a, true, 'plus', partes, g?.cor, l);
  };
  menu.topo.forEach((l) => varrer(l));
  menu.grupos.forEach((g) => g.lugares.forEach((l) => varrer(l, g)));
  [MEU_PERFIL, ...menu.conta].forEach((t) => por(t, false, 'user', ['Menu da pessoa']));
  return saida;
}

/** Antes de digitar: as últimas telas abertas, sem a de agora, e a primeira ação de cada lugar (Novo cliente, Nova venda, Nova OS). */
export function sugestoes(menu: MenuNovo, recentes: string[], agora: string, teto = 5): { recentes: Achado[]; acoes: Achado[] } {
  const todos = indice(menu);
  const url = new URL(agora, BASE);
  const vistas = recentes.flatMap((h) => todos.find((a) => !a.acao && a.tela.href === h) ?? []).filter((a) => casa(a.tela.href, url) % 10 !== 5);
  const acoes = todos.filter((a, i) => a.acao && todos.findIndex((b) => b.acao && b.lugar === a.lugar) === i);
  return { recentes: vistas.slice(0, teto), acoes: acoes.slice(0, teto + 1) };
}

/** Palavras sem acento, hífen nem plural: "NF-e" é "nfe", "Relatórios" é "relatorio", "Comissões" é "comissao". */
const semPlural = (p: string): string => {
  if (p.length < 4) return p;
  return p.replace(/oes$/, 'ao').replace(/([ao])is$/, '$1l').replace(/ns$/, 'm').replace(/([rz])es$/, '$1').replace(/([^s])s$/, '$1');
};
const VAZIAS = new Set(['a', 'o', 'as', 'os', 'e', 'de', 'da', 'do', 'das', 'dos', 'em', 'no', 'na', 'por', 'para', 'com']);
/** Sigla que a pessoa digita e o menu escreve por extenso. */
const SIGLAS: Record<string, string> = { os: 'ordens de serviço', op: 'ordens de produção', nf: 'nota fiscal', cc: 'conta corrente' };
const palavrasDe = (texto: string): string[] => semAcento(texto).replace(/[-./]/g, '').split(/[^a-z0-9]+/).filter(Boolean);
/** Só as que dizem algo; se todas são ligação ("de"), ficam como vieram. */
const uteis = (texto: string): string[] => {
  const boas = texto.split(/\s+/).filter((p) => !VAZIAS.has(p)).flatMap(palavrasDe); // "OS" maiúsculo é sigla, "os" não
  return boas.length > 0 ? boas : palavrasDe(texto);
};
/** Começo da palavra; tirado o plural do que foi digitado, só a palavra inteira ("férias" não é "feriados"). */
const palavraCasa = (digitada: string, palavra: string): boolean => {
  const singular = semPlural(digitada);
  return palavra.startsWith(digitada) || (singular === digitada ? semPlural(palavra).startsWith(digitada) : semPlural(palavra) === singular);
};
const contem = (busca: string[], texto: string[]): boolean => busca.every((b) => texto.some((t) => palavraCasa(b, t)));
const igual = (a: string[], b: string[]): boolean => a.length === b.length && a.every((p, i) => semPlural(p) === semPlural(b[i]!));

/**
 * Quanto a tela responde ao que foi digitado; 0 = não responde. Nome inteiro, depois a palavra inteira que a tela lista
 * ("comissão"), depois parte do nome, parte da palavra, nome antigo e caminho.
 */
function nota(a: Achado, busca: string[]): { pontos: number; antes?: string } {
  const nome = uteis(a.tela.nome);
  const lugar = uteis(a.lugar);
  // O nome do lugar abre o lugar, e não a aba com esse nome em outro ("relatórios"). Dentro dele, antes a que o repete ("Ordens").
  if (igual(busca, lugar) && !a.acao && (a.porta || contem(nome, lugar))) return { pontos: contem(nome, lugar) ? 102 : 101 };
  if (igual(busca, nome)) return { pontos: a.relatorio ? 84 : 100 };
  // A tela lista as palavras da mais própria para a menos: "boleto" é a primeira de Cobrança e a última de Faturas.
  const inteira = (a.tela.busca ?? []).findIndex((p) => igual(busca, uteis(p)));
  if (inteira >= 0) return { pontos: 85 - inteira * 2 - (a.relatorio ? 14 : 0) };
  if (contem(busca, nome)) return { pontos: (palavraCasa(busca[0]!, nome[0]!) ? 70 : 50) - (a.relatorio ? 21 : 0) };
  const i = (a.tela.busca ?? []).findIndex((p) => contem(busca, uteis(p)));
  if (i >= 0) return { pontos: 45 - i };
  const antes = a.tela.antes?.find((n) => contem(busca, uteis(n)));
  if (antes) return { pontos: 30, antes };
  if (contem(busca, [...nome, ...uteis(a.caminho)])) return { pontos: 20 };
  const tudo = [...nome, ...uteis(a.caminho), ...[...(a.tela.busca ?? []), ...(a.tela.antes ?? [])].flatMap(uteis)];
  return { pontos: contem(busca, tudo) ? 10 : 0 };
}

/** Telas e ações pelo nome novo ou antigo, sem ligar para acento, hífen ou plural; o nome igual vem primeiro. */
export function procurar(menu: MenuNovo, texto: string, teto = 8): Achado[] {
  const digitadas = palavrasDe(texto);
  // A sigla vale como foi digitada ("OS") e por extenso ("ordens de serviço").
  const jeitos = [digitadas, digitadas.flatMap((p) => palavrasDe(SIGLAS[p] ?? p))]
    .map((ps, i) => (i === 0 && ps.some((p) => p in SIGLAS) ? ps : uteis(ps.join(' '))))
    .filter((ps) => ps.length > 0);
  if (jeitos.length === 0) return [];
  return indice(menu)
    .flatMap((a) => {
      const melhor = jeitos.map((j) => nota(a, j)).reduce((x, y) => (y.pontos > x.pontos ? y : x));
      return melhor.pontos === 0 ? [] : [{ achado: { ...a, antes: melhor.antes }, pontos: melhor.pontos - a.tela.nome.length / 40 }];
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
  /** Título pelo menu, quando a página é a própria aba e não uma tela de dentro dela. */
  titulo?: TituloDaTela;
  /** A tela diz o número de cada aba (notas a transmitir, casos), e a barra do lugar mostra. */
  anotar: (numeros: Record<string, number | string>) => void;
}

export const SEM_ABAS_NO_SHELL: AbasNoShell = { enderecos: new Set(), tela: '', anotar: () => undefined };
export const AbasDoShell = createContext<AbasNoShell>(SEM_ABAS_NO_SHELL);

export function enderecosDoMenu(menu: MenuNovo): Set<string> {
  const saida = new Set<string>();
  for (const l of [...menu.topo, ...menu.grupos.flatMap((g) => g.lugares), { telas: menu.conta }]) {
    for (const t of l.telas) {
      saida.add(t.href);
      t.dentro?.forEach((d) => saida.add(d.href));
    }
  }
  return saida;
}

/** O menu por ramo está em uso: a barra do lugar é quem mostra as abas do módulo. */
export const useAbasNoShell = (): boolean => useContext(AbasDoShell).enderecos.size > 0;

/** Nome da tela pelo menu, quando a página é a própria aba; nulo no menu anterior e na tela de dentro. */
export const useNomeNoMenu = (): TituloDaTela | undefined => useContext(AbasDoShell).titulo;

/** Título da tela: com o menu por ramo, os nomes em que a pessoa clicou; sem ele, o de sempre. */
export const useTituloDaTela = (title: string, suffix?: string): TituloDaTela => useContext(AbasDoShell).titulo ?? { title, suffix };

/**
 * O título começa no mesmo ponto em toda tela, e só o cabeçalho do alto da tela ganha o recuo (e o nome do menu). A margem da
 * tela em volta quem acerta é o `alinharTela`; o cabeçalho mede onde ficou e completa só o que falta. No menu anterior, ou
 * dentro de um painel ao lado, segue o recuo de sempre.
 */
export function useRecuoDoTitulo<T extends HTMLElement>(): { cabecalho: RefObject<T | null>; recuo: CSSProperties | undefined } {
  const cabecalho = useRef<T>(null);
  const noShell = useAbasNoShell();
  const [recuo, setRecuo] = useState<CSSProperties>();
  useLayoutEffect(() => {
    const el = cabecalho.current;
    const linha = el?.firstElementChild;
    const corpo = el?.closest<HTMLElement>('.main-body');
    if (!noShell || !el || !linha || !corpo) {
      setRecuo(undefined);
      return undefined;
    }
    const medir = () => {
      alinharTela(corpo);
      const alvo = recuoDa(corpo);
      const e = linha.getBoundingClientRect();
      const c = corpo.getBoundingClientRect();
      const topo = e.top - c.top + corpo.scrollTop;
      if (e.width < c.width / 2 || topo > 6 * 24) return;
      const falta = (n: number) => Math.max(0, Math.round(alvo - n));
      const novo = { paddingLeft: falta(e.left - c.left), paddingRight: falta(c.left + (corpo.clientWidth || c.width) - e.right), paddingTop: topo > 2 * 24 ? 16 : falta(topo), minHeight: 0, alignItems: 'flex-start' };
      setRecuo((r) => (JSON.stringify(r) === JSON.stringify(novo) ? r : novo));
    };
    medir();
    const vigia = typeof ResizeObserver === 'undefined' ? null : new ResizeObserver(medir);
    vigia?.observe(corpo);
    vigia?.observe(el);
    return () => vigia?.disconnect();
  }, [noShell]);
  return { cabecalho, recuo };
}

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
