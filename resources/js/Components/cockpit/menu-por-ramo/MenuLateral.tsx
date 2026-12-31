// O menu do lado: busca, uma linha por lugar, grupos que abrem e fecham. Usa as classes `.sb-*` do menu anterior.
import { useEffect, useRef, useState, type CSSProperties, type RefObject } from 'react';
import { ChevronDown, Search, Undo2 } from 'lucide-react';
import { Icon } from '@/Components/Icon';
import { Inline } from '@/Components/layout';
import { cn } from '@/Lib/utils';
import { enderecoDo, type GrupoDoMenu, type LugarDoMenu, type MenuNovo, type OndeEstou } from './menu';

/** Grupos que nascem abertos; os outros abrem no clique e o navegador lembra. */
const ABERTOS = ['cadastro', 'comercial', 'saude', 'oficina', 'loja', 'juridico', 'servico', 'producao', 'espaco', 'espaco_clinica'];
const CHAVE = 'oimpresso.menu.grupos';

function lerGrupos(): Record<string, boolean> {
  try {
    const lido: unknown = JSON.parse(window.localStorage.getItem(CHAVE) ?? '{}');
    return lido && typeof lido === 'object' ? (lido as Record<string, boolean>) : {};
  } catch {
    return {};
  }
}

/** Diz que o menu continua abaixo do que se vê: esmaece o fim, com uma seta. Some quando a pessoa chega ao fim. */
function TemMais() {
  const marca = useRef<HTMLDivElement>(null);
  const [tem, setTem] = useState(false);
  useEffect(() => {
    const caixa = marca.current?.closest('nav');
    if (!caixa) return undefined;
    const ver = () => setTem(caixa.scrollHeight - caixa.scrollTop - caixa.clientHeight > 12);
    ver();
    caixa.addEventListener('scroll', ver, { passive: true });
    const vigia = typeof ResizeObserver === 'undefined' ? null : new ResizeObserver(ver);
    vigia?.observe(caixa);
    if (marca.current?.parentElement) vigia?.observe(marca.current.parentElement);
    return () => {
      caixa.removeEventListener('scroll', ver);
      vigia?.disconnect();
    };
  }, []);
  return (
    <div ref={marca} aria-hidden="true" data-contract="menu-tem-mais" className={cn('pointer-events-none sticky bottom-0 z-10 -mt-9 h-9 w-full shrink-0 bg-gradient-to-t from-[var(--sb-bg)] from-25% to-transparent text-[var(--sb-text)] transition-opacity', tem ? 'opacity-100' : 'opacity-0')}>
      <ChevronDown size={14} className="absolute bottom-0.5 left-1/2 -translate-x-1/2" />
    </div>
  );
}

/** O que cobre as pontas da lista: a busca fixa em cima e o esmaecido com a seta embaixo. */
const COBRE = { alto: 56, baixo: 40 };

/** O item aberto fica à vista: o menu é maior que a tela, e quem chega pela busca ou por um link não o acharia. */
function useAbertoAVista(raiz: RefObject<HTMLDivElement | null>, quando: string) {
  useEffect(() => {
    const item = raiz.current?.querySelector<HTMLElement>('[aria-current="page"], .sb-rail-group.active');
    const caixa = item?.closest('nav');
    if (!item || !caixa) return;
    const i = item.getBoundingClientRect();
    const c = caixa.getBoundingClientRect();
    const continua = caixa.scrollHeight - caixa.scrollTop - caixa.clientHeight > 12; // no fim da lista não há seta por cima
    if (i.top < c.top + (caixa.scrollTop > 0 ? COBRE.alto : 0) || i.bottom > c.bottom - (continua ? COBRE.baixo : 0)) caixa.scrollTop += i.top - c.top - c.height / 2;
  }, [raiz, quando]);
}

const corDo = (g: GrupoDoMenu) => ({ '--gh': g.cor }) as CSSProperties;

function Linha({ lugar, atual, numero, topo = false, alta = false }: { lugar: LugarDoMenu; atual: boolean; numero?: number; topo?: boolean; /** Alvo de toque do celular. */ alta?: boolean }) {
  const quantos = numero ?? lugar.pendentes;
  return (
    <a
      href={enderecoDo(lugar)}
      className={`${topo ? 'sb-shortcut' : 'sb-item sb-sub'}${atual ? ' active' : ''}`}
      aria-current={atual ? 'page' : undefined}
      style={alta ? { height: 44 } : undefined}
    >
      <Icon name={lugar.icone} size={16} strokeWidth={1.6} className="ic" aria-hidden="true" />
      <span className="label">{lugar.nome}</span>
      {!!quantos && <span className="badge" title="Esperando você">{quantos}</span>}
    </a>
  );
}

export default function MenuLateral({ menu, onde, modo, umPorVez, numeros = {}, onBuscar, onAnterior }: {
  menu: MenuNovo;
  onde: OndeEstou | null;
  modo: 'expanded' | 'rail';
  /** No celular fica aberto um grupo por vez. */
  umPorVez: boolean;
  /** Número ao lado do lugar, por chave (Jana, Atendimento). */
  numeros?: Record<string, number | undefined>;
  onBuscar: () => void;
  onAnterior: () => void;
}) {
  const grupoAtual = onde?.grupo?.chave;
  const [escolhas, setEscolhas] = useState(lerGrupos);
  const [unico, setUnico] = useState<string | null>(grupoAtual ?? null);
  // Chegar numa tela abre o grupo dela, sem gravar: só o clique vira preferência.
  const [aberto, setAberto] = useState<string | undefined>(grupoAtual);
  useEffect(() => {
    setAberto(grupoAtual);
    if (grupoAtual) setUnico(grupoAtual);
  }, [grupoAtual]);

  const estaAberto = (g: string) => (umPorVez ? unico === g : g === aberto || (escolhas[g] ?? ABERTOS.includes(g)));
  const alternar = (g: string) => {
    if (umPorVez) {
      setUnico(unico === g ? null : g);
      return;
    }
    const novas = { ...escolhas, [g]: !estaAberto(g) };
    setAberto(undefined);
    setEscolhas(novas);
    try {
      window.localStorage.setItem(CHAVE, JSON.stringify(novas));
    } catch {
      /* sem storage a escolha vale até sair da página */
    }
  };
  const raiz = useRef<HTMLDivElement>(null);
  useAbertoAVista(raiz, [onde?.lugar.chave, grupoAtual, aberto, unico].join());
  const eAtual = (l: LugarDoMenu) => l.chave === onde?.lugar.chave;

  if (modo === 'rail') {
    return <Recolhido {...{ menu, onde, numeros, onBuscar, onAnterior }} />;
  }
  return (
    <div className="sb-menu-grouped" ref={raiz}>
      {/* Fica no alto quando o menu rola: chegar numa tela do fim da lista não pode esconder a busca. */}
      <div className="sticky top-0 z-10 -mt-2 shrink-0 bg-[var(--sb-bg)] py-2" data-contract="busca-fixa">
        <Inline asChild className="h-9 w-full gap-2.5 rounded-md border border-[var(--sb-border)] bg-[var(--sb-bg-2)] px-2.5 text-left text-[13px] text-[var(--sb-text)] hover:text-[var(--sb-text-hi)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring max-md:h-11">
          <button type="button" onClick={onBuscar}>
            <Search size={15} strokeWidth={1.6} className="shrink-0" aria-hidden="true" />
            <span className="min-w-0 flex-1 truncate">Buscar tela ou ação</span>
          </button>
        </Inline>
      </div>
      <div className="sb-shortcuts">
        {menu.topo.map((l) => <Linha key={l.chave} lugar={l} atual={eAtual(l)} numero={numeros[l.chave]} topo alta={umPorVez} />)}
      </div>
      {menu.grupos.map((g) => {
        // Grupo de um lugar só não precisa de cabeçalho, e fica rente aos títulos: recuado, pareceria parte do grupo de cima.
        if (g.lugares.length === 1) {
          return <div key={g.chave} className="sb-group" style={corDo(g)}>{g.lugares.map((l) => <Linha key={l.chave} lugar={l} atual={eAtual(l)} numero={numeros[l.chave]} topo alta={umPorVez} />)}</div>;
        }
        const abertoAgora = estaAberto(g.chave);
        return (
          <div key={g.chave} className={`sb-group${abertoAgora ? ' is-open' : ''}`} style={corDo(g)}>
            <button type="button" className="sb-group-h" onClick={() => alternar(g.chave)} aria-expanded={abertoAgora} style={umPorVez ? { minHeight: 44 } : undefined}>
              <Icon name={g.icone} size={12} strokeWidth={1.6} className="sb-group-ic" aria-hidden="true" style={{ color: `oklch(0.65 0.14 ${g.cor})` }} />
              <span className="sb-group-l">{g.nome}</span>
              {!abertoAgora && <span className="sb-group-n" style={{ color: 'var(--sb-text)', fontSize: 11 }}>{g.lugares.length}</span>}
              <ChevronDown size={10} className="chev" aria-hidden="true" style={{ opacity: 1, transform: abertoAgora ? 'none' : 'rotate(-90deg)' }} />
            </button>
            {abertoAgora && <div className="sb-group-body">{g.lugares.map((l) => <Linha key={l.chave} lugar={l} atual={eAtual(l)} numero={numeros[l.chave]} alta={umPorVez} />)}</div>}
          </div>
        );
      })}
      <TrocarDeMenu rotulo="Usar o menu anterior" onClick={onAnterior} />
      <TemMais />
    </div>
  );
}

/** Volta ao menu anterior, ou dele para o novo: sempre à vista, no fim do menu. */
export function TrocarDeMenu({ rotulo, onClick }: { rotulo: string; onClick: () => void }) {
  return (
    <Inline asChild className="mt-3 h-9 w-full shrink-0 gap-2.5 rounded-md border-t border-[var(--sb-border)] px-2.5 text-left text-xs text-[var(--sb-text)] hover:bg-[var(--sb-hover)] hover:text-[var(--sb-text-hi)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring max-md:h-11">
      <button type="button" onClick={onClick}>
        <Undo2 size={14} strokeWidth={1.6} className="shrink-0" aria-hidden="true" />
        <span className="min-w-0 flex-1 truncate">{rotulo}</span>
      </button>
    </Inline>
  );
}

/** Barra recolhida: um ícone por grupo, e os lugares dele abrem ao lado. */
function Recolhido({ menu, onde, numeros, onBuscar, onAnterior }: {
  menu: MenuNovo;
  onde: OndeEstou | null;
  numeros: Record<string, number | undefined>;
  onBuscar: () => void;
  onAnterior: () => void;
}) {
  const [aberto, setAberto] = useState<{ chave: string; top: number; left: number } | null>(null);
  const raiz = useRef<HTMLDivElement>(null);
  useAbertoAVista(raiz, onde?.lugar.chave ?? '');
  useEffect(() => {
    if (!aberto) return undefined;
    const fora = (e: MouseEvent) => { if (!raiz.current?.contains(e.target as Node)) setAberto(null); };
    const esc = (e: KeyboardEvent) => { if (e.key === 'Escape') setAberto(null); };
    document.addEventListener('mousedown', fora);
    document.addEventListener('keydown', esc);
    return () => {
      document.removeEventListener('mousedown', fora);
      document.removeEventListener('keydown', esc);
    };
  }, [aberto]);

  const grupo = menu.grupos.find((g) => g.chave === aberto?.chave);
  const link = (l: LugarDoMenu, g?: GrupoDoMenu) => {
    const atual = l.chave === onde?.lugar.chave;
    return (
      <a key={l.chave} href={enderecoDo(l)} className={`sb-rail-btn${g ? ' sb-rail-group' : ''}${atual ? ' active' : ''}`} style={g && corDo(g)} aria-current={atual ? 'page' : undefined} aria-label={l.nome} title={l.nome}>
        <Icon name={l.icone} size={18} className="ic" aria-hidden="true" />
        {!!(numeros[l.chave] ?? l.pendentes) && <span className="sb-rail-dot-badge" />}
      </a>
    );
  };
  return (
    <div className="sb-menu-rail" ref={raiz}>
      <button type="button" className="sb-rail-btn" onClick={onBuscar} aria-label="Buscar tela ou ação" title="Buscar tela ou ação">
        <Search size={18} className="ic" aria-hidden="true" />
      </button>
      {menu.topo.map((l) => link(l))}
      <div className="sb-rail-sep" />
      {menu.grupos.map((g) => {
        const [primeiro] = g.lugares;
        if (g.lugares.length === 1 && primeiro) return link(primeiro, g);
        return (
          <button
            key={g.chave}
            type="button"
            className={`sb-rail-btn sb-rail-group${g.chave === onde?.grupo?.chave ? ' active' : ''}${g.chave === aberto?.chave ? ' open' : ''}`}
            style={corDo(g)}
            aria-label={g.nome}
            title={g.nome}
            aria-expanded={g.chave === aberto?.chave}
            onClick={(e) => {
              const r = e.currentTarget.getBoundingClientRect();
              setAberto(g.chave === aberto?.chave ? null : { chave: g.chave, top: Math.max(8, Math.min(r.top, window.innerHeight - 60 - g.lugares.length * 34)), left: r.right + 6 });
            }}
          >
            <Icon name={g.icone} size={18} className="ic" aria-hidden="true" />
          </button>
        );
      })}
      <button type="button" className="sb-rail-btn" onClick={onAnterior} aria-label="Usar o menu anterior" title="Usar o menu anterior">
        <Undo2 size={16} className="ic" aria-hidden="true" />
      </button>
      <TemMais />
      {aberto && grupo && (
        // eslint-disable-next-line jsx-a11y/click-events-have-key-events, jsx-a11y/no-static-element-interactions -- fecha depois do clique no link, que é quem recebe o foco
        <div className="sb-rail-flyout" style={{ position: 'fixed', top: aberto.top, left: aberto.left, ...corDo(grupo) }} onClick={() => setAberto(null)}>
          <div className="sb-rail-flyout-h"><span className="sb-rail-flyout-l">{grupo.nome}</span></div>
          {grupo.lugares.map((l) => <Linha key={l.chave} lugar={l} atual={l.chave === onde?.lugar.chave} numero={numeros[l.chave]} />)}
        </div>
      )}
    </div>
  );
}
