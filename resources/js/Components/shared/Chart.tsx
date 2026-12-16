import { useId, useRef, useState } from 'react';

/**
 * Chart — porte 1:1 do `components/Chart/Chart.jsx` do Design System vivo
 * (bundle `_ds_bundle.js`, namespace OfficeImpressoPontoWR2DesignSystem_019dd0).
 *
 * SVG puro, ZERO dependência externa. Isso é o ponto: o `package.json` não tem
 * (nem precisa de) lib de gráfico — o que a Visão geral do protótipo usa é este
 * componente, e ele desenha `path`/`polyline`/`rect` na mão num viewBox 100×100
 * com `preserveAspectRatio: none`, de modo que o gráfico estica pro container.
 *
 * Fiel ao original em: geometria (pad 3 na área, 0 na barra · yAt reserva 6 no
 * rodapé e 12 no vão), largura de barra (0.6 do passo), gradiente 0.28 → 0.02,
 * hover por colunas invisíveis em flex, e tooltip com `label · valor`.
 *
 * Cor sai de token (`--accent` por padrão), nunca de literal.
 *
 * ÚNICO desvio declarado do original: `role="img"` + `aria-label` no `<svg>`. O DS não os
 * tem; foram somados aqui porque a tela passa pelo gate de a11y. É adição, não alteração
 * de render — nenhum pixel muda.
 *
 * EXTENSÕES OPT-IN (2026-12-10, para o Financeiro largar o gráfico feito à mão). Todas por
 * prop; sem elas o markup é o mesmo do porte acima — provado em
 * `tests/js/ds-chart-a11y.test.tsx` contra a cópia congelada `tests/js/fixtures/ChartOrigemMain.tsx`:
 *  - `keyboard`: o gráfico vira um `role="group"` focável; ←/→/Home/End movem o ponto
 *    destacado, o tooltip do hover aparece no foco e o valor sai num `aria-live="polite"`.
 *  - `grid` / `axis`: linhas horizontais de grade e rótulos do eixo de valor (`formatValue`).
 *  - `referenceLines`: linha horizontal de referência (ex.: margem mínima), tracejada.
 *  - `colorAt` ou `data[i].color`: cor por ponto (barras por condição); `legend` lista as cores.
 *  - `summary`: resumo em texto para leitor de tela (`aria-describedby`).
 * Cor só por `var(--token)`: as props de cor recebem a expressão inteira, o componente não
 * inventa cor nenhuma além de `--accent`, `--border`, `--text`, `--text-dim`, `--surface`,
 * `--warn` e `--color-ring`.
 */

export type ChartDatum = number | { label?: string; value: number; color?: string };

export interface ChartLegendItem {
  label: string;
  /** token CSS (`var(--warn)`), o mesmo que pinta as barras daquela condição */
  color: string;
}

export interface ChartReferenceLine {
  value: number;
  /** texto curto à direita da linha; vai pelo `formatValue` se omitido */
  label?: string;
  /** token CSS; default `var(--warn)` */
  color?: string;
}

export interface ChartProps {
  type?: 'area' | 'line' | 'bar';
  data: ChartDatum[];
  height?: number;
  /** token CSS; o default é o accent do tema */
  color?: string;
  strokeWidth?: number;
  /** destaca a última barra quando nada está sob o cursor (uso: ano fiscal) */
  highlightLast?: boolean;
  formatValue?: (v: number) => string;

  // ── opt-in (2026-12-10) ─────────────────────────────────────────────────────
  /** navegação por teclado: foco no gráfico + ←/→/Home/End + anúncio `aria-live` */
  keyboard?: boolean;
  /** nome do grupo focável (com `keyboard`); default = o mesmo `aria-label` do `<svg>` */
  ariaLabel?: string;
  /** texto que o leitor de tela anuncia para o ponto i; default `rótulo: valor (i de n)` */
  describePoint?: (i: number, value: number, label: string) => string;
  /** linhas de grade horizontais: `true` = ~4 divisões; número = divisões desejadas */
  grid?: boolean | number;
  /** rótulos do eixo de valor à esquerda, nas mesmas marcas da grade */
  axis?: boolean;
  /** largura (px) da coluna do eixo; default 72 */
  axisWidth?: number;
  /** linhas horizontais de referência (margem mínima, meta…) */
  referenceLines?: ChartReferenceLine[];
  /** cor por ponto (token CSS); `data[i].color` tem precedência */
  colorAt?: (i: number, value: number) => string | undefined;
  /** legenda abaixo do gráfico — identidade nunca só por cor */
  legend?: ChartLegendItem[];
  /** resumo em texto para leitor de tela */
  summary?: string;
}

/** Marcas "redondas" (1·2·5 × 10ⁿ) dentro de [min, max], perto de `count` divisões. */
function niceTicks(min: number, max: number, count: number): number[] {
  const span = max - min;
  if (!(span > 0) || count < 1) return [];
  const raw = span / count;
  const mag = Math.pow(10, Math.floor(Math.log10(raw)));
  const norm = raw / mag;
  const step = (norm <= 1 ? 1 : norm <= 2 ? 2 : norm <= 5 ? 5 : 10) * mag;
  const out: number[] = [];
  for (let t = Math.ceil(min / step) * step; t <= max + step * 1e-9; t += step) {
    // corta o ruído de ponto flutuante (0.30000000000000004)
    out.push(Number(t.toPrecision(12)));
    if (out.length > 50) break;
  }
  return out;
}

const SR_ONLY: React.CSSProperties = {
  position: 'absolute',
  width: 1,
  height: 1,
  padding: 0,
  margin: -1,
  overflow: 'hidden',
  clip: 'rect(0, 0, 0, 0)',
  whiteSpace: 'nowrap',
  border: 0,
};

export function Chart({
  type = 'area',
  data = [],
  height = 140,
  color = 'var(--accent)',
  strokeWidth = 2,
  highlightLast = false,
  formatValue,
  keyboard = false,
  ariaLabel,
  describePoint,
  grid,
  axis = false,
  axisWidth = 72,
  referenceLines,
  colorAt,
  legend,
  summary,
}: ChartProps) {
  const [hi, setHi] = useState(-1);
  const [focusRing, setFocusRing] = useState(false);
  const gid = useRef('cg' + Math.random().toString(36).slice(2, 8)).current;
  const uid = useId();

  const vals = data.map((d) => (typeof d === 'number' ? d : d?.value || 0));
  const labels = data.map((d) => (typeof d === 'number' ? '' : d?.label || ''));
  const n = vals.length;

  if (!n) return <div style={{ height }} />;

  const fmt = formatValue || ((v: number) => String(v));
  const refs = referenceLines ?? [];
  // Linha de referência fora da faixa dos dados ficaria fora do desenho: só ela estende o
  // domínio, e só quando passada (sem `referenceLines`, `refs` é vazio e a conta é a original).
  const max = Math.max(...vals, ...refs.map((r) => r.value), 1);
  const min = Math.min(...vals, ...refs.map((r) => r.value), 0);
  const span = max - min || 1;
  const W = 100;
  const H = 100;
  const pad = type === 'bar' ? 0 : 3;

  const xAt = (i: number) => (n <= 1 ? W / 2 : pad + (i / (n - 1)) * (W - 2 * pad));
  const yAt = (v: number) => H - 6 - ((v - min) / span) * (H - 12);

  // Cor por ponto: `data[i].color` > `colorAt(i)` > nada (usa `color`, o caminho original).
  const pointColor = (i: number): string | undefined => {
    const d = data[i];
    const own = typeof d === 'object' && d ? d.color : undefined;
    return own ?? colorAt?.(i, vals[i] ?? 0);
  };
  const hasPointColor = !!colorAt || data.some((d) => typeof d === 'object' && !!d?.color);

  const gridDiv = grid === true ? 4 : typeof grid === 'number' ? grid : axis ? 4 : 0;
  const ticks = gridDiv > 0 ? niceTicks(min, max, gridDiv) : [];
  // Qualquer extensão ligada: com ela o tooltip de barra centra na barra (no original ele usa
  // `xAt`, que em barra cai fora do centro). Sem extensão, posição original preservada.
  const opted = keyboard || hasPointColor || ticks.length > 0 || refs.length > 0;

  const hovered = hi >= 0 && hi < n;
  // `noUncheckedIndexedAccess`: vals[hi] e `number | undefined` pro TS mesmo sob `hovered`.
  // Resolve UMA vez em vez de espalhar `!` pelos 3 usos.
  const vHi = hovered ? vals[hi] ?? 0 : 0;
  const tipX = (i: number) => (opted && type === 'bar' ? (i + 0.5) * (W / n) : xAt(i));

  let shape: React.ReactNode;
  if (type === 'bar') {
    const bw = (W / n) * 0.6;
    shape = vals.map((v, i) => {
      const cx = (i + 0.5) * (W / n);
      const on = hi === i || (hi === -1 && highlightLast && i === n - 1);
      const pc = pointColor(i);
      if (pc) {
        // Barra por condição: a cor É o dado (passado/hoje/abaixo da margem) — não esmaece por
        // padrão. Com um ponto ativo, os outros recuam e o ativo ganha contorno de texto.
        return (
          <rect
            key={i}
            x={cx - bw / 2}
            y={yAt(v)}
            width={bw}
            height={H - 6 - yAt(v)}
            rx={1.4}
            fill={pc}
            opacity={hovered && !on ? 0.55 : undefined}
            stroke={hovered && on ? 'var(--text)' : undefined}
            strokeWidth={hovered && on ? 1.5 : undefined}
            vectorEffect={hovered && on ? 'non-scaling-stroke' : undefined}
          />
        );
      }
      return (
        <rect
          key={i}
          x={cx - bw / 2}
          y={yAt(v)}
          width={bw}
          height={H - 6 - yAt(v)}
          rx={1.4}
          fill={on ? color : `color-mix(in oklch, ${color} 34%, transparent)`}
        />
      );
    });
  } else {
    const pts = vals.map((v, i) => `${xAt(i)},${yAt(v)}`).join(' ');
    const area = `M${xAt(0)},${H - 6} L${vals.map((v, i) => `${xAt(i)},${yAt(v)}`).join(' L')} L${xAt(n - 1)},${H - 6} Z`;
    shape = (
      <g>
        {type === 'area' && <path d={area} fill={`url(#${gid})`} />}
        <polyline
          points={pts}
          fill="none"
          stroke={color}
          strokeWidth={strokeWidth}
          strokeLinejoin="round"
          strokeLinecap="round"
          vectorEffect="non-scaling-stroke"
        />
      </g>
    );
  }

  const svgLabel = `Gráfico de ${type === 'bar' ? 'barras' : 'área'} com ${n} pontos`;
  const summaryId = summary ? `${uid}-resumo` : undefined;
  const hintId = keyboard ? `${uid}-dica` : undefined;
  const announce = hovered
    ? describePoint
      ? describePoint(hi, vHi, labels[hi] ?? '')
      : `${labels[hi] ? `${labels[hi]}: ` : ''}${fmt(vHi)} (${hi + 1} de ${n})`
    : '';

  const onKeyDown = (e: React.KeyboardEvent<HTMLDivElement>) => {
    const cur = hi >= 0 && hi < n ? hi : -1;
    let next: number;
    if (e.key === 'ArrowRight') next = cur < 0 ? 0 : Math.min(n - 1, cur + 1);
    else if (e.key === 'ArrowLeft') next = cur < 0 ? n - 1 : Math.max(0, cur - 1);
    else if (e.key === 'Home') next = 0;
    else if (e.key === 'End') next = n - 1;
    else return;
    e.preventDefault();
    setHi(next);
  };

  const keyboardProps = keyboard
    ? {
        tabIndex: 0,
        role: 'group',
        'aria-roledescription': 'gráfico',
        'aria-label': ariaLabel ?? svgLabel,
        'aria-describedby': [summaryId, hintId].filter(Boolean).join(' '),
        onKeyDown,
        onFocus: (e: React.FocusEvent<HTMLDivElement>) => {
          let visible = true;
          try {
            visible = e.currentTarget.matches(':focus-visible');
          } catch {
            /* navegador/jsdom sem :focus-visible — mostra o anel */
          }
          setFocusRing(visible);
          if (hi < 0) setHi(highlightLast ? n - 1 : 0);
        },
        onBlur: () => {
          setFocusRing(false);
          setHi(-1);
        },
      }
    : {};

  const plot = (
    <div
      style={{
        position: 'relative',
        width: '100%',
        height,
        ...(axis ? { flex: 1, minWidth: 0 } : {}),
        ...(keyboard ? { outline: 'none', borderRadius: 4 } : {}),
        ...(focusRing ? { boxShadow: '0 0 0 2px var(--surface), 0 0 0 4px var(--color-ring, var(--accent))' } : {}),
      }}
      {...keyboardProps}
    >
      <svg
        viewBox={`0 0 ${W} ${H}`}
        preserveAspectRatio="none"
        style={{ width: '100%', height: '100%', display: 'block', overflow: 'visible' }}
        role="img"
        aria-label={svgLabel}
        aria-describedby={!keyboard && summaryId ? summaryId : undefined}
      >
        {type === 'area' && (
          <defs>
            <linearGradient id={gid} x1={0} y1={0} x2={0} y2={1}>
              <stop offset="0%" stopColor={color} stopOpacity={0.28} />
              <stop offset="100%" stopColor={color} stopOpacity={0.02} />
            </linearGradient>
          </defs>
        )}
        {ticks.length > 0 && (
          <g data-chart-grid="">
            {ticks.map((t) => (
              <line
                key={t}
                x1={0}
                x2={W}
                y1={yAt(t)}
                y2={yAt(t)}
                stroke="var(--border)"
                strokeWidth={1}
                vectorEffect="non-scaling-stroke"
              />
            ))}
          </g>
        )}
        {shape}
        {refs.map((r, k) => (
          <line
            key={`ref${k}`}
            data-chart-ref=""
            x1={0}
            x2={W}
            y1={yAt(r.value)}
            y2={yAt(r.value)}
            stroke={r.color ?? 'var(--warn)'}
            strokeWidth={1.5}
            strokeDasharray="4 3"
            vectorEffect="non-scaling-stroke"
          />
        ))}
        {hovered && type !== 'bar' && (
          <line
            x1={xAt(hi)}
            y1={0}
            x2={xAt(hi)}
            y2={H - 6}
            stroke="var(--border)"
            strokeWidth={1}
            vectorEffect="non-scaling-stroke"
          />
        )}
        {hovered && type !== 'bar' && (
          <circle
            cx={xAt(hi)}
            cy={yAt(vHi)}
            r={2.5}
            fill={pointColor(hi) ?? color}
            stroke="var(--surface)"
            strokeWidth={1.5}
            vectorEffect="non-scaling-stroke"
          />
        )}
      </svg>

      {refs.map((r, k) => (
        <span
          key={`reflabel${k}`}
          aria-hidden="true"
          style={{
            position: 'absolute',
            right: 0,
            top: `${(yAt(r.value) / H) * 100}%`,
            transform: 'translateY(-115%)',
            background: 'var(--surface)',
            color: 'var(--text-dim)',
            font: '500 11px/1 var(--font-sans)',
            padding: '1px 4px',
            whiteSpace: 'nowrap',
            pointerEvents: 'none',
          }}
        >
          {r.label ?? fmt(r.value)}
        </span>
      ))}

      {/*
        Colunas invisíveis: capturam o hover sem sujar o SVG. É decoração de PONTEIRO —
        quem lê por AT já recebe o conteúdo pelo `aria-label` do <svg> acima, então esta
        camada some da árvore de acessibilidade em vez de virar um alvo sem semântica.
      */}
      <div
        role="presentation"
        aria-hidden="true"
        style={{ position: 'absolute', inset: 0, display: 'flex' }}
        onMouseLeave={() => setHi(-1)}
      >
        {vals.map((_, i) => (
          <div
            key={i}
            role="presentation"
            aria-hidden="true"
            onMouseEnter={() => setHi(i)}
            style={{ flex: 1 }}
          />
        ))}
      </div>

      {hovered && (
        <div
          aria-hidden={keyboard ? 'true' : undefined}
          style={{
            position: 'absolute',
            left: `${tipX(hi)}%`,
            top: `${(yAt(vHi) / H) * 100}%`,
            transform: 'translate(-50%, -130%)',
            background: 'var(--text)',
            color: 'var(--bg)',
            font: '600 11px/1 var(--font-mono)',
            padding: '4px 7px',
            borderRadius: 5,
            whiteSpace: 'nowrap',
            pointerEvents: 'none',
            boxShadow: '0 4px 12px -4px rgba(0,0,0,.4)',
          }}
        >
          {(labels[hi] ? `${labels[hi]} · ` : '') + fmt(vHi)}
        </div>
      )}

      {keyboard && (
        <>
          <span id={hintId} style={SR_ONLY}>
            Use as setas para a esquerda e para a direita para percorrer os pontos; Home e End vão ao primeiro e ao último.
          </span>
          <span data-chart-live="" aria-live="polite" aria-atomic="true" style={SR_ONLY}>
            {announce}
          </span>
        </>
      )}
      {summary && (
        <span id={summaryId} style={SR_ONLY}>
          {summary}
        </span>
      )}
    </div>
  );

  const hasLegend = !!legend && legend.length > 0;
  if (!axis && !hasLegend) return plot;

  return (
    <div>
      {axis ? (
        <div style={{ display: 'flex', alignItems: 'stretch', gap: 8 }}>
          <div
            aria-hidden="true"
            data-chart-axis=""
            style={{ position: 'relative', width: axisWidth, flexShrink: 0, height }}
          >
            {ticks.map((t) => (
              <span
                key={t}
                style={{
                  position: 'absolute',
                  right: 0,
                  top: `${(yAt(t) / H) * 100}%`,
                  transform: 'translateY(-50%)',
                  color: 'var(--text-dim)',
                  font: '500 11px/1 var(--font-sans)',
                  fontVariantNumeric: 'tabular-nums',
                  whiteSpace: 'nowrap',
                }}
              >
                {fmt(t)}
              </span>
            ))}
          </div>
          {plot}
        </div>
      ) : (
        plot
      )}
      {hasLegend && (
        <ul
          aria-label="Legenda"
          style={{
            listStyle: 'none',
            margin: '8px 0 0',
            padding: 0,
            display: 'flex',
            flexWrap: 'wrap',
            gap: '4px 16px',
            paddingLeft: axis ? axisWidth + 8 : 0,
          }}
        >
          {legend!.map((l) => (
            <li
              key={l.label}
              style={{
                display: 'inline-flex',
                alignItems: 'center',
                gap: 6,
                color: 'var(--text-dim)',
                font: '500 11px/1.2 var(--font-sans)',
              }}
            >
              <span
                aria-hidden="true"
                data-chart-swatch=""
                style={{ width: 10, height: 10, borderRadius: 2, background: l.color, flexShrink: 0 }}
              />
              {l.label}
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}

export default Chart;
