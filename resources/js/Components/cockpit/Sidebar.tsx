// @memcofre
//   modulo: Cockpit (Sidebar)
//   adrs: UI-0008 (cockpit como layout-mae), UI-0011 (sidebar single-pane)
//   nota: as peças fixas do lado: empresa no alto (CompanyPicker), pessoa no pé (SidebarFooter) e a alça de reabrir.
//         O menu do meio é `menu-por-ramo/MenuLateral.tsx` (ADR 0511 e 0517).

import { useEffect, useRef, useState, type ReactNode } from 'react';
import { router, usePage } from '@inertiajs/react';
import { BookOpen, Check, ChevronDown, ChevronRight, ChevronUp, Keyboard, LogOut, Moon, Palette, Settings, Sun, User, Users } from 'lucide-react';

import { useTheme } from '@/Hooks/useTheme';
import { VIBES, gradientFor, type BusinessOpt, type ShellMenuItem, type Vibe } from './shared';

// ── CompanyPicker ──────────────────────────────────────────────────────

export function CompanyPicker({
  businesses,
  fallbackNome,
}: {
  businesses: BusinessOpt[];
  fallbackNome: string;
}) {
  const [open, setOpen] = useState(false);
  const ref = useRef<HTMLDivElement>(null);
  const ativa = businesses.find((b) => b.ativa) ?? businesses[0];
  const nome = ativa?.nome ?? fallbackNome;
  const iniciais = ativa?.iniciais ?? fallbackNome.slice(0, 2).toUpperCase();
  const grad = ativa ? gradientFor(ativa.id) : gradientFor(1);

  useEffect(() => {
    if (!open) return;
    const handler = (e: MouseEvent) => {
      if (ref.current && !ref.current.contains(e.target as Node)) setOpen(false);
    };
    document.addEventListener('mousedown', handler);
    return () => document.removeEventListener('mousedown', handler);
  }, [open]);

  return (
    <div className="sb-cp" ref={ref}>
      <button
        className="sb-cp-btn"
        type="button"
        onClick={() => setOpen((v) => !v)}
        aria-haspopup="menu"
        aria-expanded={open}
        aria-label={`Empresa: ${nome}. Trocar de empresa`}
      >
        <span className="avatar" style={{ background: grad }} aria-hidden="true">
          {iniciais}
        </span>
        <span className="name">{nome}</span>
        <ChevronDown size={14} />
      </button>
      {open && (
        <div className="sb-dd" role="menu">
          <div className="sb-dd-h">EMPRESAS</div>
          {businesses.length === 0 && (
            <div className="sb-dd-empty">Nenhuma empresa disponível</div>
          )}
          {businesses.map((b) => (
            <button
              key={b.id}
              type="button"
              role="menuitemradio"
              aria-checked={b.ativa}
              className={`sb-dd-i ${b.ativa ? 'active' : ''}`}
              onClick={() => {
                if (b.ativa) {
                  setOpen(false);
                  return;
                }
                setOpen(false);
                // Profissional em várias associações (ADR 0472 · US-LC-016): entra com o usuário
                // dele na empresa escolhida; a empresa ativa decide tudo o que ele vê.
                if (b.trocaUrl) {
                  router.post(b.trocaUrl);
                  return;
                }
                // TODO Fase 4: POST /copiloto/cockpit/switch-business (superadmin)
                alert(`Switch para "${b.nome}" — em breve (Fase 4 do cockpit).`);
              }}
            >
              <span
                className="avatar-sm"
                style={{ background: gradientFor(b.id) }}
                aria-hidden="true"
              >
                {b.iniciais}
              </span>
              <span className="name">{b.nome}</span>
              {b.ativa && <Check size={14} className="check" />}
            </button>
          ))}
          <div className="sb-dd-sep" />
          {/* Sem handler este item MENTIA: `role="menuitem"` anuncia algo
              acionável e o clique não fazia nada (medido no main em 2026-09-13).
              O destino existe — Superadmin › Negócios (`/superadmin/business`,
              com `create`) — mas QUEM pode abri-lo é decidido pelo middleware
              `superadmin`, que compara o `username` contra
              `config('constants.administrator_usernames')`. Essa regra não chega
              ao front: `props.auth.can` traz só as 5 chaves do Ponto, e
              `superadminItems` filtra LABELS de outros módulos (Módulos, Backup,
              CMS, …), cada um com permissão própria — nenhum é esta. Sem sinal
              confiável, navegar daria 403 pra maioria; o item então declara-se
              desabilitado COM o motivo, em vez de prometer.
              `aria-disabled` e não `disabled` nativo: menuitem desabilitado segue
              focável no padrão ARIA, e o `disabled` do HTML suprimiria o `title`
              — que é justamente o motivo. */}
          <button
            type="button"
            role="menuitem"
            className="sb-dd-foot"
            aria-disabled="true"
            title="Criar empresa é ação de superadmin, em Superadmin › Negócios"
          >
            + Adicionar empresa
          </button>
        </div>
      )}
    </div>
  );
}

// ── SidebarUserMenu (popup completo: perfil/disponivel/aparencia/etc) ──

/** Presenças do protótipo (`sidebar.jsx` PRESENCAS) — ids iguais ao enum de
 *  `UserPreferencesController::PRESENCAS`. */
const PRESENCAS = [
  { id: 'disponivel', label: 'Disponível', cor: 'oklch(0.72 0.18 145)' },
  { id: 'ocupado', label: 'Ocupado', cor: 'oklch(0.62 0.20 25)' },
  { id: 'ausente', label: 'Ausente', cor: 'oklch(0.75 0.15 75)' },
  { id: 'invisivel', label: 'Invisível', cor: 'oklch(0.55 0.01 280)' },
] as const;
type PresencaId = (typeof PRESENCAS)[number]['id'];

/** `auth.user.ui_presence` sem exigir o contexto Inertia. O menu do rodapé era montável
 *  fora dele (specs `sidebarSair`/`sidebarMenuSemantics` renderizam o `SidebarFooter` puro)
 *  e passou a lançar "usePage must be used within the Inertia component" quando a presença
 *  entrou (#7960). Fora do Inertia a presença cai em `disponivel`. A ordem de hooks é
 *  estável: o `usePage` lê o contexto ANTES de lançar, então o `useContext` roda sempre. */
function usePresencaGuardada(): string | undefined {
  try {
    return (usePage().props as { auth?: { user?: { ui_presence?: string } | null } }).auth?.user?.ui_presence;
  } catch {
    return undefined;
  }
}

type UsoDoPlano = { pro: boolean; uso?: { respostas: number; franquia: number; parada?: boolean; conversa?: boolean } | null };

/** `jana.pro`/`jana.uso` do servidor. Fora do Inertia (specs do rodapé) volta vazio, como a presença. */
function usePlanoDaJana(): UsoDoPlano | null {
  try {
    const jana = (usePage().props as { jana?: { pro?: boolean; uso?: UsoDoPlano['uso'] } }).jana;
    return jana ? { pro: !!jana.pro, uso: jana.uso } : null;
  } catch {
    return null;
  }
}

/** O que a pessoa pode abrir da documentação (`shell.documentacao`). Sem resposta do servidor, nada aparece. */
function useDocumentacao(): { interna?: boolean; casos?: boolean } {
  try {
    return (usePage().props as { shell?: { documentacao?: { interna?: boolean; casos?: boolean } | null } }).shell?.documentacao ?? {};
  } catch {
    return {};
  }
}

/**
 * Anel de uso da IA no rodapé (UC-SB-24): enche com o que a empresa usou de IA no mês contra o limite
 * dela (uma conta só, do servidor: conversa da Jana e as outras funções). Laranja a partir de 90%,
 * vermelho cheio no limite. No menu recolhido fica em cima do avatar. Leva ao Plano.
 */
const COR_DO_ANEL = { ok: 'var(--accent)', alto: 'var(--color-warning)', esgotado: 'var(--color-destructive)' } as const;

/** A franquia é do mês: reinicia no dia 1 do mês seguinte ("1 jan"). */
function reiniciaEm(hoje = new Date()): string {
  return new Date(hoje.getFullYear(), hoje.getMonth() + 1, 1)
    .toLocaleDateString('pt-BR', { day: 'numeric', month: 'short' })
    .replace(' de ', ' ')
    .replace('.', '');
}

export function AnelDeUso({ respostas, franquia, parada = false, conversa = false, pro = true }: { respostas: number; franquia: number; parada?: boolean; conversa?: boolean; pro?: boolean }) {
  // [W] 2026-12-18 ("pode copiar", print do rodapé do Claude): passar o mouse ou focar o anel abre o
  // cartão de uso acima do rodapé, como no protótipo (`sidebar.jsx`, AnelDeUso). Substitui o title.
  const [aberto, setAberto] = useState(false);
  const fecha = useRef<ReturnType<typeof setTimeout> | null>(null);
  useEffect(() => () => { if (fecha.current) clearTimeout(fecha.current); }, []);
  const parte = parada || franquia <= 0 ? 1 : Math.min(respostas / franquia, 1);
  const nivel = parte >= 1 ? 'esgotado' : parte >= 0.9 ? 'alto' : 'ok';
  const volta = 2 * Math.PI * 14;
  const fmt = (n: number) => n.toLocaleString('pt-BR');
  const pct = Math.round(parte * 100);
  const texto = `Respostas da IA: ${fmt(respostas)} de ${fmt(franquia)} neste mês${parada ? ', limite atingido' : ''}`;
  const mostra = () => {
    if (fecha.current) clearTimeout(fecha.current);
    setAberto(true);
  };
  const esconde = () => {
    fecha.current = setTimeout(() => setAberto(false), 120);
  };
  return (
    <>
    <a
      className="sb-anel block size-5.5 shrink-0 rounded-full p-0.5 hover:bg-[var(--sb-hover)] focus-visible:outline-2 focus-visible:outline-[var(--accent)]"
      data-nivel={nivel}
      href="/ia/unica?lado=ajustes"
      aria-label={texto}
      aria-describedby={aberto ? 'sb-uso' : undefined}
      onMouseEnter={mostra}
      onMouseLeave={esconde}
      onFocus={mostra}
      onBlur={esconde}
      onKeyDown={(e) => {
        if (e.key === 'Escape') setAberto(false);
      }}
    >
      <svg viewBox="0 0 36 36" width="18" height="18" className="block" fill="none" strokeWidth="5" aria-hidden="true">
        <circle cx="18" cy="18" r="14" className="sb-anel-trilho" style={{ stroke: 'var(--sb-border)' }} />
        <circle
          cx="18"
          cy="18"
          r="14"
          className="sb-anel-uso"
          style={{ stroke: COR_DO_ANEL[nivel] }}
          strokeLinecap="round"
          strokeDasharray={`${(parte * volta).toFixed(1)} ${volta.toFixed(1)}`}
          transform="rotate(-90 18 18)"
        />
      </svg>
    </a>
    {aberto && (
      <div
        id="sb-uso"
        role="tooltip"
        data-contract="sb-uso"
        onMouseEnter={mostra}
        onMouseLeave={esconde}
        // Aberto, o cartão cobre a largura do menu; recolhido, sai ao lado dele.
        className="absolute bottom-[calc(100%+6px)] left-2 right-2 [.sb--rail_&]:bottom-0 [.sb--rail_&]:left-[calc(100%+14px)] [.sb--rail_&]:right-auto [.sb--rail_&]:w-60"
        style={{
          zIndex: 40, background: 'var(--sb-bg)',
          border: '1px solid var(--sb-border)', borderRadius: 10, boxShadow: '0 8px 24px rgb(0 0 0 / .35)', color: 'var(--sb-text)', fontSize: 12,
        }}
      >
        <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 8, padding: '10px 12px' }}>
          <span>{pro ? 'Uso da IA · Jana Pro' : 'Uso da IA'}</span>
          <a href="/ia/unica?lado=ajustes" style={{ color: 'var(--sb-text-hi)', fontWeight: 600, textDecoration: 'none', whiteSpace: 'nowrap' }}>
            Ver tudo →
          </a>
        </div>
        <div style={{ borderTop: '1px solid var(--sb-border)', padding: '10px 12px 12px' }}>
          <div style={{ display: 'flex', alignItems: 'baseline', justifyContent: 'space-between', gap: 8 }}>
            <b style={{ color: 'var(--sb-text-hi)', fontWeight: 600, whiteSpace: 'nowrap' }}>Mensal · respostas da IA</b>
            <span style={{ whiteSpace: 'nowrap' }}>{pct}%</span>
          </div>
          <div style={{ marginTop: 8, height: 4, borderRadius: 2, background: 'var(--sb-border)', overflow: 'hidden' }}>
            <div style={{ width: `${pct}%`, height: '100%', borderRadius: 2, background: COR_DO_ANEL[nivel] }} />
          </div>
          <div style={{ marginTop: 6 }}>
            {fmt(respostas)} de {fmt(franquia)} · reinicia {reiniciaEm()}
          </div>
          {parada && (
            <div data-contract="sb-uso-parada" style={{ marginTop: 6, color: 'var(--sb-text-hi)' }}>
              {conversa ? `As funções com IA pararam até ${reiniciaEm()}. A conversa com a Jana` : `A IA parou até ${reiniciaEm()}. O resto do sistema`} funciona normalmente.
            </div>
          )}
        </div>
      </div>
    )}
    </>
  );
}

function SidebarUserMenu({
  open,
  onClose,
  nome,
  email,
  iniciais,
  userMenuItems,
  vibe,
  onVibe,
}: {
  open: boolean;
  onClose: () => void;
  nome: string;
  email: string;
  iniciais: string;
  userMenuItems: ShellMenuItem[];
  vibe?: Vibe;
  onVibe?: (v: Vibe) => void;
}) {
  const ref = useRef<HTMLDivElement>(null);
  const documentacao = useDocumentacao();
  useEffect(() => {
    if (!open) return;
    const handler = (e: MouseEvent) => {
      if (ref.current && !ref.current.contains(e.target as Node)) onClose();
    };
    document.addEventListener('mousedown', handler);
    return () => document.removeEventListener('mousedown', handler);
  }, [open, onClose]);

  // Tema mostrado no trigger: lido do DOM (o que o anti-flash/servidor aplicou) e
  // atualizado pela escolha feita no subpainel. NÃO monta o useTheme aqui: o menu
  // está sempre montado, e o efeito de montagem do hook, com `ui_theme` null,
  // re-sincroniza com o SO e TIRA o `.dark` que o servidor aplicou. O VRT pegou isso
  // (estado=dark virou claro em 5 telas, diff 74–85%). O hook só monta com a
  // cascata aberta, como já era no main.
  const [temaEfetivo, setTemaEfetivo] = useState<'light' | 'dark'>(lerTemaDoDom);
  useEffect(() => {
    if (open) setTemaEfetivo(lerTemaDoDom());
  }, [open]);

  // Presença (thread 13 · decisão [W] 2026-09-25): lida de `auth.user.ui_presence`
  // e gravada em `POST /user/preferences/presence` — a mesma forma do tema
  // (`useTheme.ts`). Otimista: o ponto muda na hora; falha de rede só significa
  // que não persiste entre sessões. Ninguém consome a presença ainda.
  const presencaInicial = usePresencaGuardada();
  const [presenca, setPresenca] = useState<PresencaId>(
    PRESENCAS.some((p) => p.id === presencaInicial) ? (presencaInicial as PresencaId) : 'disponivel',
  );
  const pres = PRESENCAS.find((p) => p.id === presenca) ?? PRESENCAS[0];
  const escolherPresenca = (id: PresencaId) => {
    setPresenca(id);
    const token =
      (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';
    fetch('/user/preferences/presence', {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-CSRF-TOKEN': token,
        'X-Requested-With': 'XMLHttpRequest',
      },
      body: JSON.stringify({ presence: id }),
    }).catch(() => {
      /* silencia — ver comentário acima */
    });
  };

  // Estado da cascata: qual sub-menu está ativo (null = só painel principal)
  const [activeSub, setActiveSub] = useState<'disponivel' | 'aparencia' | 'vibes' | null>(null);

  // Sair pede confirmação inline antes de encerrar (protótipo `sidebar.jsx` confSair).
  const [confirmaSair, setConfirmaSair] = useState(false);

  // Reset cascade quando fechar o menu
  useEffect(() => {
    if (!open) {
      setActiveSub(null);
      setConfirmaSair(false);
    }
  }, [open]);

  if (!open) return null;
  return (
    <div className="user-menu user-menu-cascade" ref={ref}>
      {/* PAINEL PRINCIPAL */}
      <div className="user-menu-main">
        <div className="user-menu-head">
          <span className="avatar">{iniciais}</span>
          <div className="meta">
            <b>{nome}</b>
            <small>{email}</small>
          </div>
        </div>
        <a href="/perfil" className="um-item">
          <User size={14} className="ic" />
          <span className="label">Meu perfil</span>
        </a>

        {/* User menu items extraídos do shell.menu (Gerenciamento de usuários,
            Configurações) — Wagner 2026-05-05 moveu pro footer */}
        {userMenuItems.map((item, idx) => {
          const lower = item.label.toLowerCase();
          const Icon = lower.startsWith('config') ? Settings : Users;
          return (
            <a
              key={`um-${idx}`}
              href={item.href ?? '#'}
              className="um-item"
              title={item.label}
            >
              <Icon size={14} className="ic" />
              <span className="label">{item.label}</span>
            </a>
          );
        })}

        <button
          type="button"
          className={`um-item um-cascade-trigger ${activeSub === 'disponivel' ? 'active' : ''}`}
          onClick={() => setActiveSub((s) => (s === 'disponivel' ? null : 'disponivel'))}
        >
          <span
            className="um-status"
            aria-hidden="true"
            style={{ background: pres.cor }}
          />
          <span className="label">{pres.label}</span>
          <ChevronRight size={12} className="um-cascade-arrow" />
        </button>

        <button
          type="button"
          className={`um-item um-cascade-trigger ${activeSub === 'aparencia' ? 'active' : ''}`}
          onClick={() => setActiveSub((s) => (s === 'aparencia' ? null : 'aparencia'))}
        >
          <Moon size={14} className="ic" />
          <span className="label">Aparência</span>
          {/* Valor atual no trigger (protótipo `sidebar.jsx` — `um-vibe-cur`). Reusa a
              classe `.kbd` do .um-item: mono 10.5px apagado, sem CSS novo. */}
          <span className="kbd">{temaEfetivo === 'dark' ? 'escuro' : 'claro'}</span>
          <ChevronRight size={12} className="um-cascade-arrow" />
        </button>

        {/* Modo de trabalho (Vibes) — promovido do TweaksPanel pra user dropdown.
            ADR UI-0008 §5: workspace/daylight/focus reescreve atmosfera do shell. */}
        {vibe !== undefined && onVibe && (
          <button
            type="button"
            className={`um-item um-cascade-trigger ${activeSub === 'vibes' ? 'active' : ''}`}
            onClick={() => setActiveSub((s) => (s === 'vibes' ? null : 'vibes'))}
          >
            <Palette size={14} className="ic" />
            <span className="label">Modo de trabalho</span>
            {/* Valor atual no trigger, como Aparência acima (protótipo `um-vibe-cur`). */}
            <span className="kbd">{vibe}</span>
            <ChevronRight size={12} className="um-cascade-arrow" />
          </button>
        )}

        <div className="um-sep" />
        {/* Este item abre a MESMA CommandPalette do ⌘K: dispara o keydown que o
            listener do AppShellV2 já trata, sem criar um segundo caminho de abertura. */}
        <button
          type="button"
          className="um-item"
          onClick={() => {
            onClose();
            window.dispatchEvent(new KeyboardEvent('keydown', { key: 'k', ctrlKey: true, metaKey: true, bubbles: true }));
          }}
        >
          <Keyboard size={14} className="ic" />
          <span className="label">Buscar tela</span>
          <span className="kbd" aria-hidden="true">⌘K</span>
        </button>
        {/* Sem kbd "⌘/": nenhum listener liga essa tecla (o AppShellV2 liga só ⌘K e ⌘\). */}
        <a href="/business/settings#pos" className="um-item" title="Configuração de atalhos: aba POS em Settings">
          <Keyboard size={14} className="ic" />
          <span className="label">Atalhos</span>
        </a>
        {/* Entrada da documentação interna: só para quem tem o nível Interno, que é quem a rota deixa
            entrar (DocumentacaoController::podeVer). Fica no rodapé porque não é item de módulo. */}
        {documentacao.interna && (
          <a href="/documentacao" className="um-item">
            <BookOpen size={14} className="ic" />
            <span className="label">Documentação</span>
          </a>
        )}
        {/* Filho da Documentação, como no protótipo (data.jsx FOOTER_LINKS, `sub: true`): recuo de
            28px e prefixo "› ". Tem permissão própria, então aparece sozinho, sem recuo, para quem
            não abre a documentação interna. */}
        {documentacao.casos && (
          <a href="/documentacao/casos-por-tela" className="um-item" style={documentacao.interna ? { paddingLeft: 28 } : undefined}>
            <BookOpen size={14} className="ic" />
            <span className="label">{documentacao.interna ? '› ' : ''}Casos de uso por tela</span>
          </a>
        )}
        {/* "Central de ajuda" saiu em 2026-11-04 ([W]): levava pra mesma /documentacao do
            item acima (não há central de ajuda própria — /ajuda/ dá 404), e o protótipo
            (data.jsx FOOTER_LINKS) não tem esse item. */}
        <div className="um-sep" />
        {confirmaSair ? (
          // Confirmação INLINE no próprio menu — sem modal (canon do Cockpit).
          // "Encerrar" é o logout REAL: o mesmo `GET /logout` → LoginController@logout
          // que o layout legado usa (header.blade.php). Continua sendo <a>, então
          // funciona sem JS. O protótipo faz `window.location.reload()` só porque lá
          // não há auth — stand-in declarado no playbook, não comportamento alvo.
          <div role="group" aria-label="Encerrar a sessão?" style={{ padding: '8px 10px 10px' }}>
            <p style={{ margin: '0 0 8px', fontSize: 12, color: 'var(--sb-text-dim)' }}>
              Encerrar a sessão?
            </p>
            <div style={{ display: 'flex', gap: 6 }}>
              <a
                href="/logout"
                className="um-item"
                style={{
                  flex: '1 1 auto', width: 'auto', justifyContent: 'center',
                  border: '1px solid var(--sb-border)', borderRadius: 6,
                  color: 'oklch(0.62 0.20 25)',
                }}
              >
                <LogOut size={14} className="ic" />
                <span className="label" style={{ flex: '0 0 auto' }}>Encerrar</span>
              </a>
              <button
                type="button"
                className="um-item"
                onClick={() => setConfirmaSair(false)}
                style={{
                  flex: '1 1 auto', width: 'auto', justifyContent: 'center',
                  border: '1px solid var(--sb-border)', borderRadius: 6,
                }}
              >
                <span className="label" style={{ flex: '0 0 auto' }}>Cancelar</span>
              </button>
            </div>
          </div>
        ) : (
          <button type="button" className="um-item" onClick={() => setConfirmaSair(true)}>
            <LogOut size={14} className="ic" />
            <span className="label">Sair</span>
          </button>
        )}
      </div>

      {/* SUBPAINEL CASCATA — desliza da direita quando activeSub != null */}
      {activeSub === 'disponivel' && (
        <div className="user-menu-sub">
          <div className="um-sub-h">
            <span style={{ display: 'inline-block', width: 8, height: 8, borderRadius: '50%', background: pres.cor }} />
            <span>Status</span>
          </div>
          {PRESENCAS.map((p) => {
            const active = presenca === p.id;
            return (
              <button
                key={p.id}
                type="button"
                className={`um-item ${active ? 'active' : ''}`}
                aria-pressed={active}
                onClick={() => escolherPresenca(p.id)}
              >
                <span className="um-status" aria-hidden="true" style={{ background: p.cor }} />
                <span className="label">{p.label}</span>
                {active && <Check size={14} className="um-cascade-arrow" style={{ opacity: 1, color: 'var(--accent)' }} />}
              </button>
            );
          })}
        </div>
      )}

      {activeSub === 'aparencia' && <ThemeSubpanel onEscolha={setTemaEfetivo} />}

      {activeSub === 'vibes' && vibe !== undefined && onVibe && (
        <VibesSubpanel vibe={vibe} onVibe={onVibe} />
      )}
    </div>
  );
}

// ── VibesSubpanel — Modo de trabalho (workspace/daylight/focus) ─────────
//
// Promove os 3 vibes do TweaksPanel pro user dropdown (recomendação P2 #7
// auditoria 2026-05-07). Mesma state vive no AppShellV2 — passada via prop.

function VibesSubpanel({
  vibe,
  onVibe,
}: {
  vibe: Vibe;
  onVibe: (v: Vibe) => void;
}) {
  const descriptions: Record<Vibe, string> = {
    workspace: 'Denso e formal — padrão',
    daylight:  'Tons quentes, mais ar',
    focus:     'Alto contraste, monocromático',
  };

  return (
    <div className="user-menu-sub">
      <div className="um-sub-h">
        <Palette size={14} className="ic" />
        <span>Modo de trabalho</span>
      </div>
      {VIBES.map((v) => {
        const active = vibe === v.id;
        return (
          <button
            key={v.id}
            type="button"
            className={`um-item um-cascade-trigger ${active ? 'active' : ''}`}
            onClick={() => onVibe(v.id)}
            aria-pressed={active}
            title={descriptions[v.id]}
          >
            <span
              className="ic"
              style={{
                width: 14,
                height: 14,
                borderRadius: '50%',
                background: vibeAccent(v.id),
                display: 'inline-block',
              }}
              aria-hidden
            />
            <span className="label">
              {v.label}
              <span style={{
                display: 'block',
                fontSize: '10.5px',
                color: 'var(--text-mute)',
                marginTop: 2,
                lineHeight: 1.2,
              }}>
                {descriptions[v.id]}
              </span>
            </span>
            {active && <Check size={14} className="um-cascade-arrow" style={{ opacity: 1, color: 'var(--accent)' }} />}
          </button>
        );
      })}
    </div>
  );
}

/** Cor visual do dot por vibe — usa oklch idêntico ao cockpit.css */
function vibeAccent(vibe: Vibe): string {
  switch (vibe) {
    case 'workspace': return 'oklch(0.55 0.15 295)'; // accent default roxo canon (ADR 0190 — era 220 azul)
    case 'daylight':  return 'oklch(0.72 0.13 60)';  // âmbar quente
    case 'focus':     return 'oklch(0.45 0.02 240)'; // cinza-azul dessaturado
  }
}

// ── ThemeSubpanel — plug do useTheme no subpainel Aparência (UI-0011) ─

function lerTemaDoDom(): 'light' | 'dark' {
  if (typeof document === 'undefined') return 'dark';
  return document.documentElement.classList.contains('dark') ? 'dark' : 'light';
}

function ThemeSubpanel({ onEscolha }: { onEscolha: (t: 'light' | 'dark') => void }) {
  const { effective, setTheme } = useTheme();
  // Duas opções, Escuro primeiro — protótipo `sidebar.jsx` TEMAS (dark é o padrão do
  // projeto, [W] 2026-06-03). A opção "Sistema" saiu do menu: quem tem
  // `ui_theme = null` continua seguindo o SO até escolher.
  // O ✓ segue o tema EFETIVO, não o `mode`: o `mode` vem de `auth.user.ui_theme`
  // (prop) e o setTheme persiste por fetch sem reload do Inertia — ele fica velho
  // até a próxima visita, e o ✓ ficava no tema antigo depois do clique.
  // `effective` é da MESMA instância que chama setTheme, então acompanha o clique.
  const atual = effective;
  const options: Array<{
    key: 'light' | 'dark';
    label: string;
    desc: string;
    Icon: typeof Sun;
  }> = [
    { key: 'dark', label: 'Escuro', desc: 'Padrão do balcão', Icon: Moon },
    { key: 'light', label: 'Claro', desc: 'Escritório, luz alta', Icon: Sun },
  ];

  return (
    <div className="user-menu-sub">
      <div className="um-sub-h">
        <Moon size={14} className="ic" />
        <span>Aparência</span>
      </div>
      {options.map((o) => {
        const active = atual === o.key;
        return (
          <button
            key={o.key}
            type="button"
            className={`um-item um-cascade-trigger ${active ? 'active' : ''}`}
            onClick={() => {
              setTheme(o.key);
              onEscolha(o.key);
            }}
            aria-pressed={active}
            title={o.desc}
          >
            <o.Icon size={14} className="ic" />
            <span className="label">
              {o.label}
              <span style={{
                display: 'block',
                fontSize: '10.5px',
                color: 'var(--text-mute)',
                marginTop: 2,
                lineHeight: 1.2,
              }}>
                {o.desc}
              </span>
            </span>
            {active && <Check size={14} className="um-cascade-arrow" style={{ opacity: 1, color: 'var(--accent)' }} />}
          </button>
        );
      })}
    </div>
  );
}

// ── SidebarFooter (superadmin accordion + user dropdown) ────────────────

export function SidebarFooter({
  nome,
  email,
  cargo,
  iniciais,
  userMenuItems = [],
  vibe,
  onVibe,
  acoes,
}: {
  nome: string;
  email: string;
  cargo: string;
  iniciais: string;
  /** Botões entre o menu da conta e o anel de uso (o megafone de "Reclamar ou sugerir"). Vem de fora
   *  porque ele lê a página do Inertia, e este rodapé também é montado sem ela. */
  acoes?: ReactNode;
  userMenuItems?: ShellMenuItem[];
  /** Vibes — quando ambos passados, exibe entrada "Modo de trabalho" no menu user. */
  vibe?: Vibe;
  onVibe?: (v: Vibe) => void;
}) {
  const [openUser, setOpenUser] = useState(false);
  // Uma linha só ([W] 2026-12-31): nome, megafone e anel. O plano e o número do mês ficam no cartão
  // do anel e em Ajustes da Jana; o cargo segue no menu da conta (UC-SB-24).
  const plano = usePlanoDaJana();

  return (
    <div className="sb-user-wrap" data-contract="sb-rodape">
      <div
        className="sb-user"
        // Escolheu uma tela: o menu da conta fecha (antes a recarga da página fechava).
        onClick={(e) => { if ((e.target as Element).closest('a[href]')) setOpenUser(false); }}
      >
        <SidebarUserMenu
          open={openUser}
          onClose={() => setOpenUser(false)}
          nome={nome}
          email={email}
          iniciais={iniciais}
          userMenuItems={userMenuItems}
          vibe={vibe}
          onVibe={onVibe}
        />
        <button
          className="sb-user-btn"
          type="button"
          onClick={() => setOpenUser((v) => !v)}
          // Nome acessível explícito: sem ele o botão só tem nome quando `nome`/`cargo` vêm
          // preenchidos — com usuário sem nome (o tenant de teste, 2026-09-23) o axe acusa
          // button-name CRITICAL. O rótulo contém o nome visível (WCAG 2.5.3 label-in-name).
          aria-label={nome ? `${nome} — menu da conta` : 'Menu da conta'}
          aria-haspopup="menu"
          aria-expanded={openUser}
        >
          <span className="avatar" aria-hidden="true">
            {iniciais}
          </span>
          <div className="who">
            {/* Nome por extenso, como no protótipo; o que não couber vira reticências. */}
            <b title={nome}>{nome}</b>
            {!plano && <small>{cargo}</small>}
          </div>
          <ChevronUp size={12} className="shrink-0" />
        </button>
        {acoes}
        {plano?.uso && <AnelDeUso respostas={plano.uso.respostas} franquia={plano.uso.franquia} parada={plano.uso.parada} conversa={plano.uso.conversa} pro={plano.pro} />}
      </div>
    </div>
  );
}
/**
 * Alça flutuante de reabrir — só existe no modo `hidden`, quando a `<aside>`
 * inteira sai do DOM. Portada de `prototipo-ui/cowork/Wagner/sidebar.jsx`
 * (`SidebarReopenHandle`), não do bundle do Financeiro.
 *
 * É um `<button>` com nome acessível, e não um `<div>`: sem ela o único caminho
 * de volta seria o atalho ⌘⇧\ — e quem escondeu a sidebar pelo mouse não
 * necessariamente sabe o atalho. Ela é `position: fixed`, logo NÃO é grid item:
 * quem tira a coluna do grid é `.cockpit[data-sidebar="hidden"]` no `cockpit.css`.
 *
 * O `title` sai daqui como expressão JS (`{'...'}`), não como atributo literal:
 * em JSX um atributo `title="(⌘⇧\\)"` é texto HTML e chega ao DOM com as DUAS
 * barras — foi o que medi no próprio protótipo em 2026-09-11 (`title` renderizado
 * como `⌘⇧\\`). Aqui a barra é uma só, como no `.sb-collapse-handle` do shell.
 */
export function SidebarReopenHandle({ onOpen }: { onOpen: () => void }) {
  return (
    <button
      type="button"
      className="sb-reopen-handle"
      onClick={onOpen}
      title={'Mostrar sidebar (⌘⇧\\)'}
      aria-label="Mostrar sidebar"
    >
      <ChevronRight size={12} strokeWidth={2.2} />
    </button>
  );
}
