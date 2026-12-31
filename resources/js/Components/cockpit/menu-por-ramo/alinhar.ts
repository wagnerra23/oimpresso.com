// Com o menu por ramo, título e conteúdo de toda tela começam na mesma linha das abas (ADR 0511). Cada tela trouxe a sua margem
// (10, 14, 16, 20 ou 32px): aqui a margem é medida e completada, sem mexer no arquivo dela. Sem o menu novo, nada disto roda.

/** Distância da borda da tela até o título e os blocos, em px: a mesma da faixa de abas. */
export const recuoDa = (corpo: HTMLElement): number => (corpo.clientWidth < 640 ? 16 : 24);

/** Até aqui é margem da tela; mais que isso é lugar próprio (segunda coluna, painel ao lado). */
const MARGEM_DE_TELA = 48;
/** Caixa com mais filhos que isto é lista: anda inteira, medida pela primeira linha. Acertar linha por linha custa a cada mudança. */
const LISTA = 50;
/** Caixa a partir desta largura só limitava a tela; mais estreita, é formulário, e o limite ajuda a ler. */
const LIMITE_DE_TELA = 1000;

type Prop = 'marginLeft' | 'marginRight' | 'paddingLeft' | 'paddingRight' | 'paddingTop' | 'maxWidth';
const mudados = new Map<HTMLElement, Partial<Record<Prop, string>>>();
function mudar(el: HTMLElement, prop: Prop, valor: string): void {
  if (el.style[prop] === valor) return;
  const antes = mudados.get(el) ?? {};
  if (!(prop in antes)) mudados.set(el, { ...antes, [prop]: el.style[prop] });
  el.style[prop] = valor;
}

let noAlto: HTMLElement | null = null;
/** O cabeçalho do alto, para o CSS do toque no celular (`[data-no-alto]` no cockpit.css). */
function marcarAlto(cab: HTMLElement | null): void {
  if (noAlto === cab) return;
  noAlto?.removeAttribute('data-no-alto');
  cab?.setAttribute('data-no-alto', '');
  noAlto = cab;
}

/** Devolve a cada tela a margem dela. */
export function desfazerAlinhamento(): void {
  marcarAlto(null);
  mudados.forEach((antes, el) => Object.entries(antes).forEach(([p, v]) => { el.style[p as Prop] = v; }));
  mudados.clear();
}

const px = (v: string): number => Number.parseFloat(v) || 0;
const transparente = (cor: string): boolean => cor === '' || cor === 'transparent' || /(?:,|\/)\s*0\)$/.test(cor);
/** Cartão, quadro, faixa: tem desenho próprio, e o recuo de dentro é dele. */
const pintado = (cs: CSSStyleDeclaration): boolean =>
  !transparente(cs.backgroundColor) || (cs.backgroundImage || 'none') !== 'none' || px(cs.borderLeftWidth) > 0 || (cs.boxShadow || 'none') !== 'none';

interface Area { esquerda: number; direita: number; recuo: number }

/** Caixa centralizada vai para a esquerda; a que só limitava a tela ocupa a largura toda. */
function descentralizar(el: HTMLElement, area: Area): void {
  // Ícone ou botão no meio de um aviso também é `mx-auto`, e fica no meio.
  if (!el.classList.contains('mx-auto') || el.getBoundingClientRect().width < Math.min(560, (area.direita - area.esquerda) / 2)) return;
  mudar(el, 'marginLeft', '0px');
  if (px(getComputedStyle(el).maxWidth) >= LIMITE_DE_TELA) mudar(el, 'maxWidth', 'none');
}

const naMargem = (n: number, recuo: number): boolean => n > 0.5 && n <= MARGEM_DE_TELA && Math.abs(n - recuo) > 0.5;

/**
 * Põe um bloco da página na linha do título, seja qual for o jeito que a tela deu a margem: por fora, por dentro, em dobro ou
 * nenhuma. Tabela e faixa pintada de ponta a ponta ficam como estão; cartão guarda o recuo de dentro.
 */
function encostar(el: Element, area: Area, fundo = 0): void {
  if (!(el instanceof HTMLElement)) return;
  const cs = getComputedStyle(el);
  if (cs.display === 'none' || cs.position === 'fixed' || cs.position === 'absolute') return;
  descentralizar(el, area);
  const r = el.getBoundingClientRect();
  const esq = r.left - area.esquerda;
  const dir = area.direita - r.right;
  if (r.width === 0 || esq < -0.5 || esq > MARGEM_DE_TELA) return;
  const [pl, pr] = [px(cs.paddingLeft), px(cs.paddingRight)];
  const inteiro = r.width >= (area.direita - area.esquerda) / 2;
  // Lista comprida: as linhas são iguais, então a primeira diz a margem e a caixa toda anda.
  if (el.childElementCount > LISTA && !pintado(cs) && el.tagName !== 'TABLE') {
    const linha = el.firstElementChild;
    if (!(linha instanceof HTMLElement)) return;
    const cl = getComputedStyle(linha);
    const l = linha.getBoundingClientRect();
    const [e, d] = pintado(cl) ? [0, 0] : [px(cl.paddingLeft), px(cl.paddingRight)];
    const [comeca, sobra] = [l.left - area.esquerda + e, area.direita - l.right + d];
    if (comeca > -0.5 && comeca <= MARGEM_DE_TELA && Math.abs(comeca - area.recuo) > 0.5) mudar(el, 'marginLeft', `${px(cs.marginLeft) + area.recuo - comeca}px`);
    if (sobra > -0.5 && sobra <= MARGEM_DE_TELA && Math.abs(sobra - area.recuo) > 0.5) mudar(el, 'marginRight', `${px(cs.marginRight) + area.recuo - sobra}px`);
    return;
  }
  // Só desce em caixa de caixas: título com subtítulo, ou uma fileira de botões, anda inteiro.
  const filhos = (): Element[] => {
    const largos = [...el.children].filter((f) => f.getBoundingClientRect().width >= r.width * 0.9);
    return largos.some((f) => f.childElementCount > 0) ? largos : [];
  };
  // Já está na linha: a caixa sem desenho não soma outro recuo por dentro.
  if (Math.abs(esq - area.recuo) <= 0.5) {
    if (!inteiro || pintado(cs) || el.tagName === 'TABLE' || cs.listStyleType !== 'none' && /^[OU]L$/.test(el.tagName)) return;
    if (pl > 0 && pl <= MARGEM_DE_TELA) mudar(el, 'paddingLeft', '0px');
    if (pr > 0 && pr <= MARGEM_DE_TELA && Math.abs(dir - area.recuo) <= 0.5) mudar(el, 'paddingRight', '0px');
    if (fundo < 3) [...el.children].forEach((f) => encostar(f, area, fundo + 1));
    return;
  }
  // Margem por fora.
  if (esq > 0.5) {
    mudar(el, 'marginLeft', `${px(cs.marginLeft) + area.recuo - esq}px`);
    if (px(cs.marginRight) > 0 && naMargem(dir, area.recuo)) mudar(el, 'marginRight', `${px(cs.marginRight) + area.recuo - dir}px`);
    return;
  }
  const cartao = px(cs.borderLeftWidth) > 0 && px(cs.borderTopLeftRadius) > 0;
  // Margem por dentro.
  if (pl > 0 && !cartao) {
    if (naMargem(pl, area.recuo)) mudar(el, 'paddingLeft', `${area.recuo}px`);
    if (Math.abs(dir) <= 0.5 && naMargem(pr, area.recuo)) mudar(el, 'paddingRight', `${area.recuo}px`);
    return;
  }
  if (el.tagName === 'TABLE' || (pintado(cs) && !cartao)) return;
  const dentro = cartao ? [] : filhos();
  if (dentro.length > 0) {
    if (fundo < 3) dentro.forEach((f) => encostar(f, area, fundo + 1));
    return;
  }
  // Margem nenhuma: cartão, linha de abas ou de botões colados na borda.
  mudar(el, 'marginLeft', `${area.recuo}px`);
  if (Math.abs(dir) <= 0.5) mudar(el, 'marginRight', `${area.recuo}px`);
}

/** O cabeçalho do alto da tela; nulo quando a tela não tem, ou quando ele é de um painel ao lado. */
function cabecalhoDa(corpo: HTMLElement): { cab: HTMLElement; h1: HTMLElement } | null {
  const c = corpo.getBoundingClientRect();
  if (c.width === 0) return null;
  const h1 = [...corpo.querySelectorAll<HTMLElement>('h1')].find((h) => h.getBoundingClientRect().width > 0);
  if (!h1 || h1.getBoundingClientRect().top - c.top + corpo.scrollTop > 144) return null;
  if (corpo.querySelector('[data-ponta-a-ponta]')) return null;
  let cab = h1.closest<HTMLElement>('header, [data-slot="page-header"], .os-page-h') ?? h1.parentElement;
  // Cabeçalho sem marca: é a linha inteira em que o título está, não a caixinha dele.
  while (cab && cab.parentElement !== corpo && cab.tagName === 'DIV' && cab.getBoundingClientRect().width < c.width / 2) cab = cab.parentElement;
  if (!cab || cab === corpo || !corpo.contains(cab) || cab.getBoundingClientRect().width < c.width / 2) return null;
  const centralizada = corpo.contains(cab.closest('.mx-auto'));
  return centralizada || h1.getBoundingClientRect().left - c.left <= 2 * MARGEM_DE_TELA ? { cab, h1 } : null;
}

/** Mede e corrige. Repetir dá o mesmo resultado, então pode rodar a cada mudança da tela. */
export function alinharTela(corpo: HTMLElement): void {
  const alto = cabecalhoDa(corpo);
  if (!alto) return;
  const { cab, h1 } = alto;
  marcarAlto(cab);
  const recuo = recuoDa(corpo);
  const esquerda = corpo.getBoundingClientRect().left + corpo.clientLeft;
  const area: Area = { esquerda, direita: esquerda + corpo.clientWidth, recuo };
  const caixas: HTMLElement[] = [];
  for (let p = cab.parentElement; p && p !== corpo; p = p.parentElement) caixas.push(p);
  caixas.forEach((c) => descentralizar(c, area));
  // Margem que a tela dá em volta de tudo: muda na caixa de fora, e título e blocos andam juntos.
  const deFora = [...caixas].reverse().find((p) => px(getComputedStyle(p).paddingLeft) > 0);
  if (deFora) {
    const soma = cab.getBoundingClientRect().left - esquerda;
    const falta = recuo - soma;
    const cs = getComputedStyle(deFora);
    if (naMargem(soma, recuo)) mudar(deFora, 'paddingLeft', `${Math.max(0, px(cs.paddingLeft) + falta)}px`);
    // A mesma folga em cima, quando o cabeçalho é a primeira coisa da caixa.
    const topo = cab.getBoundingClientRect().top - corpo.getBoundingClientRect().top + corpo.scrollTop;
    if (px(cs.paddingTop) > 0 && naMargem(topo, recuo)) mudar(deFora, 'paddingTop', `${Math.max(0, px(cs.paddingTop) + recuo - topo)}px`);
    const sobra = area.direita - deFora.getBoundingClientRect().right + px(cs.paddingRight);
    if (px(cs.paddingRight) > 0 && naMargem(sobra, recuo)) mudar(deFora, 'paddingRight', `${Math.max(0, px(cs.paddingRight) + recuo - sobra)}px`);
  }
  encostar(cab, area);
  // Os blocos debaixo do cabeçalho, em cada caixa até a tela.
  [cab, ...caixas].forEach((e) => {
    if ((e.parentElement?.childElementCount ?? 0) > LISTA) return; // linhas soltas ao lado do cabeçalho: acertar só parte delas entortaria a lista
    for (let s = e.nextElementSibling; s; s = s.nextElementSibling) encostar(s, area);
  });
  // Cabeçalho feito à mão: a altura do título também é a mesma. O `PageHeader` completa a dele sozinho.
  if (cab.dataset.recuo === undefined && !deFora) {
    const y = h1.getBoundingClientRect().top - corpo.getBoundingClientRect().top - corpo.clientTop + corpo.scrollTop;
    if (y > -0.5 && y <= MARGEM_DE_TELA && Math.abs(y - recuo) > 0.5 && cab.previousElementSibling === null) mudar(cab, 'paddingTop', `${Math.max(0, px(getComputedStyle(cab).paddingTop) + recuo - y)}px`);
  }
}

/**
 * Alinha a tela aberta e segue alinhando: dado que chega depois, gaveta, janela que muda de largura. Muitas mudanças juntas
 * viram uma medida só, no quadro seguinte, antes de a tela pintar. Devolve o desligar.
 */
export function vigiarAlinhamento(corpo: HTMLElement): () => void {
  alinharTela(corpo);
  let quadro = 0;
  const pedir = () => {
    if (quadro !== 0) return;
    quadro = requestAnimationFrame(() => {
      quadro = 0;
      alinharTela(corpo);
    });
  };
  const largura = typeof ResizeObserver === 'undefined' ? null : new ResizeObserver(pedir);
  largura?.observe(corpo);
  const conteudo = typeof MutationObserver === 'undefined' ? null : new MutationObserver(pedir);
  conteudo?.observe(corpo, { childList: true, subtree: true });
  return () => {
    if (quadro !== 0) cancelAnimationFrame(quadro);
    largura?.disconnect();
    conteudo?.disconnect();
    desfazerAlinhamento();
  };
}
