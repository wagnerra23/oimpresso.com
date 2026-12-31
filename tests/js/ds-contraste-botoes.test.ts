/**
 * Contraste WCAG dos botões e do controle segmentado do Design System, nos dois temas.
 *
 * Lê os VALORES dos tokens de onde o build lê (os `_generated-*.css` do Style Dictionary +
 * o bloco `--cw-*` do `cowork-fields.css`) e as FÓRMULAS de hover de onde o componente as
 * declara (`button.tsx`, `PageHeaderPrimary.tsx`). A conta (OKLCH → sRGB → luminância WCAG 2.x)
 * vive AQUI, sem importar nada do app: se alguém trocar um token ou a fórmula de hover e o par
 * cair abaixo do mínimo, este teste reprova.
 *
 * Mínimos: 4,5:1 texto (WCAG 1.4.3) · 3:1 estado não textual (WCAG 1.4.11).
 * `disabled` fica fora: componente inativo é isento do 1.4.3.
 *
 * Medição de origem (2026-12-10, harness axe nas telas Financeiro/ContasBancarias e Categorias):
 * hover do Button default 4,02:1 · PageHeaderPrimary no escuro 2,74:1 · Segmented inativo no
 * escuro 2,24:1. As três reaparecem aqui como controle negativo.
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it } from 'vitest';

const ROOT = resolve(__dirname, '../..');
const ler = (p: string) => readFileSync(resolve(ROOT, p), 'utf8');

// ── cor ─────────────────────────────────────────────────────────────────────
type Oklch = { L: number; C: number; H: number; a: number };
type Rgb = [number, number, number];

function parseCor(s: string): Oklch {
  const t = s.trim();
  const m = t.match(/^oklch\(\s*([\d.]+)(%?)\s+([\d.]+)\s+([\d.]+)\s*(?:\/\s*([\d.]+)(%?))?\s*\)$/);
  if (m) {
    const L = m[2] ? +m[1] / 100 : +m[1];
    const a = m[5] == null ? 1 : +m[5] / (m[6] ? 100 : 1);
    return { L, C: +m[3], H: +m[4], a };
  }
  if (/^#ffffff$/i.test(t)) return { L: 1, C: 0, H: 0, a: 1 };
  throw new Error(`cor não suportada pelo teste: ${s}`);
}

function paraSrgb({ L, C, H }: Oklch): Rgb {
  const h = (H * Math.PI) / 180;
  const A = C * Math.cos(h);
  const B = C * Math.sin(h);
  const l = (L + 0.3963377774 * A + 0.2158037573 * B) ** 3;
  const m = (L - 0.1055613458 * A - 0.0638541728 * B) ** 3;
  const s = (L - 0.0894841775 * A - 1.291485548 * B) ** 3;
  const lin = [
    4.0767416621 * l - 3.3077115913 * m + 0.2309699292 * s,
    -1.2684380046 * l + 2.6097574011 * m - 0.3413193965 * s,
    -0.0041960863 * l - 0.7034186147 * m + 1.707614701 * s,
  ];
  return lin.map((x) => {
    const c = Math.min(1, Math.max(0, x));
    return c <= 0.0031308 ? 12.92 * c : 1.055 * c ** (1 / 2.4) - 0.055;
  }) as Rgb;
}

const compor = (fg: Rgb, a: number, bg: Rgb): Rgb => fg.map((c, i) => c * a + bg[i] * (1 - a)) as Rgb;

function luminancia(rgb: Rgb): number {
  const f = (c: number) => (c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4);
  const [r, g, b] = rgb.map(f);
  return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

function razao(a: Rgb, b: Rgb): number {
  const x = luminancia(a);
  const y = luminancia(b);
  return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05);
}

/** `color-mix(in oklch, a p%, b)` — interpolação em L/C/H (matiz pelo arco curto), opacos. */
function colorMixOklch(a: string, p: number, b: string): string {
  const x = parseCor(a);
  const y = parseCor(b);
  let dh = y.H - x.H;
  if (dh > 180) dh -= 360;
  if (dh < -180) dh += 360;
  const t = 1 - p;
  const H = (x.H + dh * t + 360) % 360;
  return `oklch(${x.L * p + y.L * t} ${x.C * p + y.C * t} ${H})`;
}

/** contraste do texto `fg` sobre o fundo `bg` (com alpha), que por sua vez está sobre `sob`. */
function contraste(fg: string, bg: string, sob: string): number {
  const base = paraSrgb(parseCor(sob));
  const B = parseCor(bg);
  const fundo = compor(paraSrgb(B), B.a, base);
  const F = parseCor(fg);
  return razao(compor(paraSrgb(F), F.a, fundo), fundo);
}

/** botão inteiro com `opacity: a` sobre a página — texto e fundo vazam juntos. */
function contrasteComOpacidade(fg: string, bg: string, pagina: string, a: number): number {
  const P = paraSrgb(parseCor(pagina));
  return razao(compor(paraSrgb(parseCor(fg)), a, P), compor(paraSrgb(parseCor(bg)), a, P));
}

// ── tokens, lidos de onde o build lê ─────────────────────────────────────────
function vars(css: string): Record<string, string> {
  const o: Record<string, string> = {};
  for (const m of css.matchAll(/--([\w-]+):\s*([^;]+);/g)) o[m[1]] = m[2].trim();
  return o;
}
function bloco(css: string, seletor: string): string {
  const i = css.indexOf(seletor);
  if (i < 0) throw new Error(`bloco não encontrado: ${seletor}`);
  return css.slice(i, css.indexOf('}', i));
}

const T = 'resources/css/tokens/';
const inertiaClaro = vars(ler(T + '_generated-inertia-theme.css'));
const inertiaEscuro = { ...inertiaClaro, ...vars(ler(T + '_generated-inertia-dark.css')) };
const cockpitClaro = vars(ler(T + '_generated-cockpit-light.css'));
const cockpitEscuro = { ...cockpitClaro, ...vars(ler(T + '_generated-cockpit-dark.css')) };

const cowork = ler('resources/css/cowork-fields.css');
const seletorCwEscuro = cowork.match(/\n((?:\.dark|\[data-theme="dark"\])[^{]*)\{\s*\n\s*--cw-bg:/)?.[1].trim() ?? '';
const cwClaro = vars(bloco(cowork, ':root {'));
const cwEscuro = { ...cwClaro, ...vars(bloco(cowork, seletorCwEscuro + ' {')) };

type Tema = {
  nome: string;
  ui: (k: string) => string;
  ck: (k: string) => string;
  cw: (k: string) => string;
};
const pega = (o: Record<string, string>, k: string, onde: string) => {
  const v = o[k];
  if (!v) throw new Error(`token --${k} ausente em ${onde}`);
  return v;
};
const TEMAS: Tema[] = [
  { nome: 'claro', ui: (k) => pega(inertiaClaro, 'color-' + k, 'inertia claro'), ck: (k) => pega(cockpitClaro, k, 'cockpit claro'), cw: (k) => pega(cwClaro, 'cw-' + k, 'cw claro') },
  { nome: 'escuro', ui: (k) => pega(inertiaEscuro, 'color-' + k, 'inertia escuro'), ck: (k) => pega(cockpitEscuro, k, 'cockpit escuro'), cw: (k) => pega(cwEscuro, 'cw-' + k, 'cw escuro') },
];

// ── fórmulas de hover, lidas do componente ───────────────────────────────────
const buttonTsx = ler('resources/js/Components/ui/button.tsx');
const headerPrimaryTsx = ler('resources/js/Components/PageHeader/PageHeaderPrimary.tsx');
const HOVER_BUTTON = 'hover:bg-[color-mix(in_oklch,var(--color-primary)_88%,var(--color-foreground))]';
const HOVER_HEADER = 'hover:bg-[color-mix(in_oklch,var(--phb-bg)_88%,var(--text,oklch(0.22_0.01_80)))]';

// ── Produto: os pares que o axe reprovou no painel ao lado (UC-PIDX-57), lidos do CSS da tela ──
const produtoCss = ler('resources/css/cowork-produto-bundle.css');
/** Cor de texto declarada na regra `seletor`, resolvida com os tokens do tema. */
function corNoProduto(seletor: string, t: Tema): string {
  const cor = produtoCss.split('\n').find((l) => l.startsWith(seletor + '{'))?.match(/[ ;]color:(var\(--[\w-]+\)|color-mix\(.*?\)\));/)?.[1] ?? '';
  const mix = cor.match(/^color-mix\(in oklch, var\(--([\w-]+)\) (\d+)%, var\(--([\w-]+)\)\)$/);
  if (mix) return colorMixOklch(t.ck(mix[1]), +mix[2] / 100, t.ck(mix[3]));
  const token = cor.match(/^var\(--([\w-]+)\)$/);
  if (!token) throw new Error(`cor de ${seletor} não encontrada no CSS do Produto`);
  return t.ck(token[1]);
}

describe('Produto · contraste do painel e da lista (UC-PIDX-57)', () => {
  const pares: Array<[string, string]> = [
    ['.pb-thumb', 'bg-2'], ['.pb-dt span', 'bg-2'], ['.pb-img', 'bg-2'],
    ['.pb-seg button.on', 'accent-soft'], ['.pb-pill.single', 'accent-soft'],
  ];
  for (const t of TEMAS) {
    it.each(pares)(`UC-PIDX-57 · tema ${t.nome} · %s sobre --%s ≥ 4,5:1`, (seletor, fundo) => {
      expect(contraste(corNoProduto(seletor, t), t.ck(fundo), t.ck(fundo))).toBeGreaterThanOrEqual(4.5);
    });
  }
  it('controle negativo: os pares antigos reprovam no claro (4,30 e 4,39:1)', () => {
    expect(contraste(TEMAS[0].ck('text-mute'), TEMAS[0].ck('bg-2'), TEMAS[0].ck('bg-2'))).toBeCloseTo(4.3, 1);
    expect(contraste(TEMAS[0].ck('accent'), TEMAS[0].ck('accent-soft'), TEMAS[0].ck('accent-soft'))).toBeCloseTo(4.4, 1);
  });
});

describe('DS · contraste dos botões e do segmentado (WCAG AA)', () => {
  it('as fórmulas de hover testadas aqui são as que os componentes declaram', () => {
    const linhaDefault = buttonTsx.split('\n').find((l) => /^\s*default:\s*"bg-primary/.test(l)) ?? '';
    expect(linhaDefault).toContain(HOVER_BUTTON);
    expect(linhaDefault).not.toMatch(/hover:bg-primary\/\d+/);
    expect(headerPrimaryTsx).toContain(HOVER_HEADER);
    // dentro de literal de classe (o comentário que explica a troca cita o nome antigo)
    expect(headerPrimaryTsx).not.toMatch(/'[^'\n]*(?<!disabled:)hover:opacity-\d+[^'\n]*'/);
    expect(headerPrimaryTsx).toContain("color: 'var(--accent-fg, oklch(0.99 0 0))'");
  });

  it('a família --cw-* liga o escuro pelos dois seletores da ADR 0281', () => {
    expect(seletorCwEscuro).toMatch(/\.dark/);
    expect(seletorCwEscuro).toMatch(/\[data-theme="dark"\]/);
  });

  for (const t of TEMAS) {
    describe(`tema ${t.nome}`, () => {
      const pares: Array<[string, number, number]> = [];
      const fundo = t.ui('background');
      const pagina = t.ck('bg');

      // Button default (bg-primary text-primary-foreground)
      pares.push(['Button default · texto', contraste(t.ui('primary-foreground'), t.ui('primary'), fundo), 4.5]);
      const hoverBtn = colorMixOklch(t.ui('primary'), 0.88, t.ui('foreground'));
      pares.push(['Button default · hover', contraste(t.ui('primary-foreground'), hoverBtn, fundo), 4.5]);
      pares.push(['Button default · fundo do botão × página (não textual)', contraste(t.ui('primary'), fundo, fundo), 3]);
      pares.push(['Button · anel de foco ring/50 × página (não textual)', contraste(t.ui('ring').replace(/\)$/, ' / 0.5)'), fundo, fundo), 3]);
      pares.push(['Button outline/ghost · hover', contraste(t.ui('accent-foreground'), t.ui('accent'), fundo), 4.5]);
      pares.push(['Button secondary · texto', contraste(t.ui('secondary-foreground'), t.ui('secondary'), fundo), 4.5]);

      // PageHeaderPrimary (accent do cockpit + accent-fg)
      pares.push(['PageHeaderPrimary · texto', contraste(t.ck('accent-fg'), t.ck('accent'), pagina), 4.5]);
      const hoverHeader = colorMixOklch(t.ck('accent'), 0.88, t.ck('text'));
      pares.push(['PageHeaderPrimary · hover', contraste(t.ck('accent-fg'), hoverHeader, pagina), 4.5]);

      // .cw-btn-primary (variant cowork-primary)
      pares.push(['cw-btn-primary · texto', contraste(t.cw('accent-fg'), t.cw('accent'), t.cw('bg')), 4.5]);
      pares.push(['cw-btn-primary · hover', contraste(t.cw('accent-fg'), t.cw('accent-2'), t.cw('bg')), 4.5]);

      // Segmented (ui/segmented.tsx · .cw-segmented) — dentro do .cockpit o texto vem do cockpit
      pares.push(['Segmented inativo (cockpit)', contraste(t.ck('text-dim'), t.cw('bg-2'), t.cw('bg-2')), 4.5]);
      pares.push(['Segmented inativo (fora do cockpit)', contraste(t.cw('text-dim'), t.cw('bg-2'), t.cw('bg-2')), 4.5]);
      pares.push(['Segmented ativo (cockpit)', contraste(t.ck('text'), t.ck('surface'), t.ck('surface')), 4.5]);
      pares.push(['Segmented ativo accent', contraste(t.cw('accent'), t.ck('surface'), t.ck('surface')), 4.5]);
      pares.push(['Segmented · contorno de foco (cw-accent) × bg-2 (não textual)', contraste(t.cw('accent'), t.cw('bg-2'), t.cw('bg-2')), 3]);

      // SubNav variant segmented (bg-muted · text-muted-foreground / bg-background text-foreground)
      pares.push(['SubNav segmented inativo', contraste(t.ui('muted-foreground'), t.ui('muted'), t.ui('muted')), 4.5]);
      pares.push(['SubNav segmented ativo', contraste(t.ui('foreground'), fundo, fundo), 4.5]);

      for (const [nome, r, min] of pares) {
        it(`${nome} ≥ ${min}:1 (medido ${r.toFixed(2)}:1)`, () => {
          expect(r).toBeGreaterThanOrEqual(min);
        });
      }
    });
  }

  describe('controle negativo — os pares medidos no harness reprovam na mesma conta', () => {
    it('hover antigo bg-primary/90 no claro: ~4,04:1 < 4,5', () => {
      const r = contraste(TEMAS[0].ui('primary-foreground'), TEMAS[0].ui('primary').replace(/\)$/, ' / 0.9)'), TEMAS[0].ui('background'));
      expect(r).toBeLessThan(4.5);
      expect(r).toBeCloseTo(4.04, 1);
    });
    it('PageHeaderPrimary antigo (branco literal sobre o accent escuro): ~2,73:1 < 4,5', () => {
      const r = contraste('oklch(0.99 0 0)', TEMAS[1].ck('accent'), TEMAS[1].ck('bg'));
      expect(r).toBeLessThan(4.5);
      expect(r).toBeCloseTo(2.73, 1);
    });
    it('PageHeaderPrimary antigo com hover:opacity-90 no claro: < 4,5', () => {
      expect(contrasteComOpacidade(TEMAS[0].ck('accent-fg'), TEMAS[0].ck('accent'), TEMAS[0].ck('bg'), 0.9)).toBeLessThan(4.5);
    });
    it('Segmented com cockpit escuro e --cw-* claro (seletor só .dark): ~2,24:1 < 4,5', () => {
      const r = contraste(TEMAS[1].ck('text-dim'), TEMAS[0].cw('bg-2'), TEMAS[0].cw('bg-2'));
      expect(r).toBeLessThan(4.5);
      expect(r).toBeCloseTo(2.24, 1);
    });
    it('cw-accent-2 antigo (0.62) com texto branco: < 4,5', () => {
      expect(contraste('oklch(1 0 0)', 'oklch(0.62 0.15 295)', 'oklch(0.985 0.003 90)')).toBeLessThan(4.5);
    });
  });
});
