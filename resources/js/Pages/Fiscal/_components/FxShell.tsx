// FxShell.tsx — wrapper das 8 páginas do módulo Fiscal
// Port do design fiscal-page.jsx §6 FxShell (sub-nav horizontal + footer cheats)
// ⌘K palette habilitada em PR #7 Wave (US-FISCAL-015) — busca cross-fiscal.

import TituloDoMenu from '@/Components/cockpit/menu-por-ramo/TituloDoMenu';
import { router, usePage } from '@inertiajs/react';
import { type MapaProcedencia } from '../_lib/procedencia';
import { BotaoProcedencia } from './SeloProcedencia';
import { FX_PAGES, type FxPage } from '../_lib/paginas-fiscais';
import { useEffect, type ReactNode } from 'react';
import { useTudoNoShell } from '@/Components/cockpit/menu-por-ramo/menu';
import PageHeaderTabs from '@/Components/shared/PageHeaderTabs';

import CmdKPalette from './CmdKPalette';
import DebitosConhecidos from './DebitosConhecidos';
import DecisaoPendente from './DecisaoPendente';

interface FxShellProps {
  route: string;
  title: string;
  crumb?: string;
  env?: string;
  envTone?: 'ok' | 'warn' | 'bad';
  /** Selo de procedência do próprio `env` — a situação da SEFAZ é uma superfície como as outras. */
  envSelo?: ReactNode;
  /**
   * CU-FISC-16 — mapa superfície → procedência servido pelo controller da tela.
   *
   * Presente e não-vazio ⇒ o botão "Procedência" aparece no cabeçalho. Ausente ⇒ não
   * aparece, de propósito: as telas que ainda não declararam o mapa ganhariam um toggle
   * que não acende selo nenhum — e botão inerte é pior que botão ausente.
   */
  procedencia?: MapaProcedencia;
  actions?: ReactNode;
  cheats?: Array<{ keys: string[]; label: string }>;
  counts?: Partial<Record<string, number | null>>;
  children: ReactNode;
}

const DEFAULT_CHEATS = [
  { keys: ['⌘', 'K'], label: 'buscar tudo' },
  { keys: ['2'],      label: 'NF-e' },
  { keys: ['J', 'K'], label: 'navegar lista' },
  { keys: ['?'],      label: 'todos os atalhos' },
];

export default function FxShell({
  route,
  title,
  crumb,
  env,
  envTone = 'ok',
  envSelo,
  procedencia,
  actions,
  cheats = DEFAULT_CHEATS,
  counts = {},
  children,
}: FxShellProps) {
  // Abas `soComMenu` (o DAS) só entram se o item "Fiscal" do menu trouxer a rota delas.
  const menu = ((usePage()?.props as { shell?: { menu?: Array<{ label?: string; ghosts?: Array<{ href?: string }> }> } })?.shell?.menu) ?? [];
  const rotasDoMenu = new Set(
    (menu.find(m => m.label?.toLowerCase() === 'fiscal')?.ghosts ?? []).map(g => g.href),
  );
  const paginas: FxPage[] = FX_PAGES.filter(p => p.url !== '#' && (!p.soComMenu || rotasDoMenu.has(p.url)));

  const abas = paginas.map(p => {
    const n = counts[p.id];
    return { key: p.id, label: p.label, href: p.url, badge: n != null && n > 0 ? n : undefined };
  });
  const noShell = useTudoNoShell(abas);

  const { props } = usePage<{ auth?: { can?: Record<string, boolean> } }>();
  const verInterno = props?.auth?.can?.superadmin === true;

  // Atalhos 1-8 pra navegar entre sub-páginas (placeholder pra # → noop)
  useEffect(() => {
    const handler = (e: KeyboardEvent) => {
      const target = e.target as HTMLElement | null;
      const isTyping =
        target && (target.tagName === 'INPUT' || target.tagName === 'TEXTAREA' || target.isContentEditable);
      if (isTyping || e.metaKey || e.ctrlKey || e.altKey) return;

      const page = paginas.find(p => p.short === e.key);
      if (page) {
        e.preventDefault();
        router.visit(page.url, { preserveScroll: false });
      }
    };
    window.addEventListener('keydown', handler);
    return () => window.removeEventListener('keydown', handler);
  }, [paginas]);

  return (
    <div className="fx-page" data-screen-label={`00 ${route}`}>
      {/* Cabeçalho na forma do `FxHeader` do protótipo (`fiscal-page.jsx`): crumb em `<p>`,
          pílula de ambiente neutra com o ponto colorido, Procedência ANTES do ⌘K e o ⌘K como
          par de teclas — sem rótulo "Buscar". Medido contra o protótipo em 2026-11-26. */}
      <header className="fx-hero">
        <div className="fx-hero-l">
          <h1><TituloDoMenu title={title} /></h1>
          {crumb && <p className="fx-hero-crumb">{crumb}</p>}
        </div>
        <div className="fx-hero-r">
          {env && (
            <span className="fx-env" data-tone={envTone}>
              <i aria-hidden="true" />
              {env}
              {envSelo}
            </span>
          )}
          {procedencia && Object.keys(procedencia).length > 0 && <BotaoProcedencia />}
          <button
            type="button"
            className="fx-kbd"
            onClick={() => {
              // Dispara o listener Cmd/Ctrl+K do CmdKPalette via synthetic event.
              window.dispatchEvent(new KeyboardEvent('keydown', { key: 'k', metaKey: true }));
            }}
            title="Busca fiscal (Cmd/Ctrl+K)"
            aria-label="Busca global fiscal (Cmd/Ctrl+K)"
          >
            <b>⌘</b>
            <b>K</b>
          </button>
          {actions}
        </div>
      </header>

      {/* A barra de abas é o `PageHeaderTabs` do DS — o mesmo da Fabricação (`FabricacaoAbas`).
          No protótipo as duas são o `TabBar` do DS (`FxSubnav` → `CliTabs`, adaptador fino do
          `TabBar`; `manufacturing-page.jsx` → `TabBar`). Até 2026-12-10 o Fiscal desenhava chips
          próprios (`.fx-subnav-chip`), e a barra saía diferente da Fabricação.

          `data-contract` ancora a subnav no Contrato de Tela (ADR 0286): os rótulos vêm de
          `FX_PAGES` e são travados por `fiscal-subnav.contract.json`. */}
      {!noShell && <nav className="fx-subnav" aria-label="Páginas do módulo Fiscal" data-contract="fiscal-subnav">
        <PageHeaderTabs
          ghosts={abas}
          activeGhostKey={route}
          maxVisible={paginas.length}
        />
      </nav>}

      <div className="fx-body">
        {children}
        {/* Um ponto de render cobre as 7 telas — é onde o protótipo os põe também
            (`<FxDebitosPage tela={route} />`, `fiscal-page.jsx:524`), logo antes do rodapé.
            Tela sem item não desenha nada.

            A decisão pendente vem ANTES da dívida: ela é o que ainda não foi respondido, e
            quem lê a tela precisa saber disso antes de ler o que já se sabe que falta.

            Os dois são texto interno de quem faz o sistema: só o superadmin os vê. */}
        {verInterno && <DecisaoPendente route={route} />}
        {verInterno && <DebitosConhecidos route={route} />}
      </div>

      <footer className="fx-shell-foot" data-dica-teclado>
        <div className="fx-cheatsheet" role="region" aria-label="Atalhos de teclado">
          {cheats.map((it, i) => (
            <span key={i} className="fx-cs-item">
              {it.keys.map((k, j) => <kbd key={j}>{k}</kbd>)}
              <span>{it.label}</span>
            </span>
          ))}
        </div>
      </footer>

      {/* PR #7 Wave — Cmd+K palette cross-fiscal (US-FISCAL-015) */}
      <CmdKPalette />
    </div>
  );
}
