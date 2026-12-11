import * as React from 'react';
import { Plus } from 'lucide-react';

/**
 * PageHeaderPrimary — botão primary canon ÚNICO universal pras Index do oimpresso.
 *
 * ADR 0190 (2026-05-25): primary INTERNO das telas é SEMPRE roxo médio universal
 * `oklch(0.55 0.15 295)`, independente do grupo do módulo. Supersede pattern v3
 * hue-per-grupo (FinanceiroPrimaryButton verde 145, JanaPrimaryButton azul 215,
 * PontoPrimaryButton limão 88 — todos DEPRECATED por esta ADR).
 *
 * Hue per grupo (SIDEBAR_GROUP_HUE em `cockpit/shared.ts`) continua existindo
 * APENAS pra agrupamento visual do sidebar (header de grupo, ícones), NÃO se
 * aplica mais ao primary das telas.
 *
 * Token canon ADR 0189 v3.1 + ADR 0190:
 *   bg:     var(--accent) → claro oklch(0.55 0.15 295) · escuro oklch(0.70 0.15 295) ([W] 2026-12-03)
 *   border: o accent 18% mais escuro
 *   text:   var(--accent-fg) → claro branco · escuro oklch(0.14 0.02 295) (AA nos 2 temas, 2026-12-10)
 *   height: 32px (h-8) density compact
 *   radius: 6px (rounded-md)
 *   font:   system ui-sans-serif forçado inline (AP16 LEARNINGS)
 *
 * Uso canon nas Index do projeto (Zona R do PageHeader):
 *
 *   <PageHeaderPrimary label="Novo cliente" href="/contacts/create?type=customer" />
 *   <PageHeaderPrimary label="Nova venda"   href="/sells/create" />
 *   <PageHeaderPrimary label="Pagar"        onClick={handlePagar} icon={Send} />
 *   <PageHeaderPrimary label="Novo título"  href="/financeiro/titulos/create" disabled={!online} />
 *
 * Hierarquia visual no header (ADR 0189 §4.5 + §4.6):
 *   Zona R = `⋮` (overflow ghost · ações secundárias) + <PageHeaderPrimary />
 *   APENAS 1 PageHeaderPrimary por header (no máximo).
 */
interface PageHeaderPrimaryProps {
  /** Texto do botão · 1-3 palavras · verbo de ação. Ex: "Novo cliente", "Pagar", "Importar". */
  label: string;
  /** Rota de destino (criação/ação). Render como `<a>` se setado. */
  href?: string;
  /** Handler de click quando não é navegação (ex: abrir modal). Render como `<button>`. */
  onClick?: () => void;
  /** Override do ícone default `<Plus />`. Use pra ações não-create (Upload, Send, Save, etc). */
  icon?: React.ComponentType<{ className?: string }>;
  /** Desabilita botão visual + funcionalmente. Use quando offline ou sem permissão. */
  disabled?: boolean;
  /** Atributos HTML adicionais — title, aria-label, data-testid. */
  title?: string;
  'aria-label'?: string;
  'data-testid'?: string;
}

export function PageHeaderPrimary({
  label,
  href,
  onClick,
  icon: Icon = Plus,
  disabled = false,
  title,
  'aria-label': ariaLabel,
  'data-testid': dataTestId,
}: PageHeaderPrimaryProps) {
  // Hover: o fundo puxa 12% em direção ao `--text` do tema (escurece no claro, clareia no
  // escuro) — sempre PARA LONGE da tinta. O antigo `hover:opacity-90` deixava a página vazar
  // e caía a 4,24:1 no claro. Contrato: tests/js/ds-contraste-botoes.test.ts.
  const className =
    'inline-flex items-center gap-1.5 h-8 px-3 rounded-md text-[12.5px] font-medium ' +
    'transition-all duration-150 ' +
    'bg-[color:var(--phb-bg)] hover:bg-[color-mix(in_oklch,var(--phb-bg)_88%,var(--text,oklch(0.22_0.01_80)))] ' +
    'active:scale-[0.97] ' +
    'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-offset-1 ' +
    'disabled:opacity-50 disabled:cursor-not-allowed disabled:active:scale-100 disabled:hover:opacity-50';

  // Cor = `--accent` do tema (decisão [W] 2026-12-03): no claro segue o roxo médio 0,55 da ADR 0190;
  // no escuro clareia para 0,70, como o botão principal do protótipo (`.os-btn.primary`). Antes era o
  // literal 0,55 nos dois temas, e a mesma tela mostrava dois roxos no escuro (cabeçalho 0,55 × "Salvar"
  // da gaveta 0,70). A borda é o próprio accent 18% mais escuro (no claro dá ~0,45, como antes).
  // Tinta = `--accent-fg` do tema (2026-12-10): branco no claro, roxo quase preto no escuro.
  // Era o literal branco nos dois temas — sobre o accent 0,70 do escuro dava 2,73:1.
  const accent = 'var(--accent, oklch(0.55 0.15 295))';
  const style = {
    '--phb-bg': accent,
    border: `1px solid color-mix(in oklch, ${accent} 82%, black)`,
    color: 'var(--accent-fg, oklch(0.99 0 0))',
    fontFamily: 'ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif',
  };

  // Ícone canon LEARNINGS Decisão #2: size 16 + stroke 1.75 + vector-effect + shrink-0
  // (anti-borrão Lucide DPR=1). Stroke 2 default da Lucide vira subpixel em DPR=1.
  const content = (
    <>
      <Icon
        className="h-4 w-4 shrink-0"
        aria-hidden="true"
        strokeWidth={1.75}
        style={{ vectorEffect: 'non-scaling-stroke' }}
      />
      {label}
    </>
  );

  // Render como <a> quando tem href e não desabilitado
  // ADR 0191 — data-clarity-unmask: label é verbo de ação ("Novo cliente",
  // "Pagar") — não-PII; desmascarar pra rage-click heatmap fazer sentido.
  if (href && !disabled) {
    return (
      <a
        href={href}
        className={className}
        style={style}
        title={title}
        aria-label={ariaLabel}
        data-testid={dataTestId}
        data-clarity-unmask="True"
      >
        {content}
      </a>
    );
  }

  // Render como <button> pra onClick / disabled / fallback
  return (
    <button
      type="button"
      onClick={onClick}
      disabled={disabled}
      className={className}
      style={style}
      title={title}
      aria-label={ariaLabel}
      data-testid={dataTestId}
      data-clarity-unmask="True"
    >
      {content}
    </button>
  );
}

export default PageHeaderPrimary;
