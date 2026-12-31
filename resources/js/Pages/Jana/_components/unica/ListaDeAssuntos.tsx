// A lista de assuntos da tela única (UC-JUNICA-89; protótipo jana-unica-page.jsx, `.hs`): uma linha por
// decisão, tarefa, aviso ou conversa da pessoa, com o ícone do módulo, o título inteiro (o que não cabe
// some em degradê), a importância e o estado, por dia de chegada. O filtro por estado e módulo mora dentro da
// busca e serve de legenda dos estados (UC-JUNICA-91).

import { router } from '@inertiajs/react';
import { AlertTriangle, Bell, Check, Circle, CircleCheck, CirclePause, CircleX, Clock, Factory, Archive, Filter, LifeBuoy, MessageSquare, Plus, Receipt, Search, Send, ShoppingBag, Sparkles, Tag, Wallet, X, type LucideIcon } from 'lucide-react';
import { useEffect, useLayoutEffect, useMemo, useRef, useState, type FormEvent } from 'react';
import { Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import {
  DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuRadioGroup, DropdownMenuRadioItem, DropdownMenuTrigger,
} from '@/Components/ui/dropdown-menu';
import { Input } from '@/Components/ui/input';
import { cn } from '@/Lib/utils';
import { modulosDe, porDia, SEM_FILTRO, type Estado, type Filtro, type Linha } from './linhasDaLista';
import { useBuscaNasConversas } from './useBuscaNasConversas';

/** Cada estado tem cor e forma, para não depender só da cor. Os matizes saem dos tokens, como no protótipo. */
const ESTADOS: Record<Estado, { nome: string; Icone: LucideIcon; cor: string; cheio?: boolean }> = {
  nova: { nome: 'Nova', Icone: Circle, cor: 'text-primary', cheio: true },
  esperando: { nome: 'Esperando você', Icone: Circle, cor: 'text-[color:var(--warn,var(--color-warning-fg))]', cheio: true },
  trabalhando: { nome: 'A Jana está trabalhando', Icone: Circle, cor: 'text-[oklch(from_var(--pos,var(--color-success-fg))_l_c_250)] motion-safe:animate-pulse', cheio: true },
  pronta: { nome: 'Pronta para conferir', Icone: CircleCheck, cor: 'text-[oklch(from_var(--pos,var(--color-success-fg))_l_c_195)]' },
  adiada: { nome: 'Adiada', Icone: CirclePause, cor: 'text-muted-foreground' },
  concluida: { nome: 'Concluída', Icone: Check, cor: 'text-[color:var(--pos,var(--color-success-fg))]' },
  travada: { nome: 'Travada', Icone: CircleX, cor: 'text-[oklch(from_var(--neg,var(--color-destructive-fg))_l_c_340)]' },
};

const ICONE_DO_MODULO: Record<string, LucideIcon> = {
  conversa: MessageSquare,
  jana: Sparkles,
  aviso: Bell,
  recado: Send,
  'assunto-Cobrança': Wallet,
  'assunto-Vendas': ShoppingBag,
  'assunto-Produção': Factory,
  'assunto-Contas e notas': Receipt,
  'assunto-Chamados': LifeBuoy,
};

// Barra de 8 px no vão da borda, sem setas nem trilho, como no protótipo; no toque e fora do Chrome, a fina do navegador.
const ROLAGEM = cn(
  '[scrollbar-width:thin] pointer-fine:-mr-2 pointer-fine:[scrollbar-gutter:stable]',
  'pointer-fine:supports-[selector(::-webkit-scrollbar)]:[scrollbar-color:auto] pointer-fine:supports-[selector(::-webkit-scrollbar)]:[scrollbar-width:auto]',
  '[&::-webkit-scrollbar]:w-2 [&::-webkit-scrollbar-button]:hidden [&::-webkit-scrollbar-track]:bg-transparent',
  '[&::-webkit-scrollbar-thumb]:min-h-10 [&::-webkit-scrollbar-thumb]:rounded-full [&::-webkit-scrollbar-thumb]:border-2 [&::-webkit-scrollbar-thumb]:border-solid [&::-webkit-scrollbar-thumb]:border-transparent',
  '[&::-webkit-scrollbar-thumb]:bg-muted-foreground/30 [&::-webkit-scrollbar-thumb]:bg-clip-content hover:[&::-webkit-scrollbar-thumb]:bg-muted-foreground/60',
);
const MAX_NOME_DO_ASSUNTO = 24;
const MAX_CONFERENCIA = 80;
const semAcento = (s: string) => s.toLowerCase().normalize('NFD').replace(/\p{Diacritic}/gu, '');

function MarcaDoEstado({ estado }: { estado: Estado }) {
  const { Icone, cor, cheio } = ESTADOS[estado];
  return (
    <Inline asChild gap={0} justify="center" className={cn('size-4 shrink-0', cor)}>
      <span data-estado={estado} aria-hidden>
        <Icone className={cheio ? 'size-2.25 fill-current' : 'size-[17px]'} />
      </span>
    </Inline>
  );
}

function UmaLinha({ l, ativa, trecho, onAbrir }: { l: Linha; ativa: boolean; trecho?: string | null; onAbrir: (l: Linha) => void }) {
  const Icone = ICONE_DO_MODULO[l.modulo.chave] ?? Tag;
  const estado = ESTADOS[l.estado].nome;
  const importancia = l.importancia === 'urgente' ? ', urgente' : l.importancia === 'hoje' ? ', precisa de você hoje' : '';
  return (
    <li>
      <Inline
        asChild
        gap={0}
        wrap={false}
        className={cn('min-h-8 w-full gap-1.5 rounded-[8px] px-2 py-1 text-left hover:bg-muted pointer-coarse:min-h-11', ativa && 'bg-primary/10 font-medium text-primary')}
      >
        <button type="button" data-linha={l.chave} aria-current={ativa ? 'true' : undefined} title={`${l.modulo.nome}: ${l.titulo} · ${estado}`} onClick={() => onAbrir(l)}>
          <Inline asChild gap={0} justify="center" className={cn('mr-0.5 size-4 shrink-0 text-muted-foreground', l.estado === 'concluida' && 'opacity-60')}>
            <span aria-hidden>
              <Icone className="size-[15px]" />
            </span>
          </Inline>
          <span className="min-w-0 flex-1">
            <span
              data-titulo
              className={cn(
                'block overflow-hidden whitespace-nowrap data-[corta]:[mask-image:linear-gradient(to_right,#000_calc(100%-28px),transparent)]',
                l.estado === 'nova' && 'font-semibold',
                !ativa && (l.estado === 'concluida' || l.estado === 'adiada') && 'text-muted-foreground',
              )}
            >
              <span className="sr-only">{l.modulo.nome}: </span>
              <span>{l.titulo}</span>
              <span className="sr-only">
                {importancia}, {estado}
              </span>
            </span>
            {trecho && <small className="block truncate text-xs font-normal text-muted-foreground">{trecho}</small>}
          </span>
          <Inline asChild gap={0} justify="center" className={cn('size-4 shrink-0', l.importancia === 'urgente' ? 'text-[color:var(--neg,var(--color-destructive-fg))]' : 'text-[color:var(--warn,var(--color-warning-fg))]')}>
            <span aria-hidden data-importancia={l.importancia ?? undefined}>
              {l.importancia === 'urgente' && <AlertTriangle className="size-[15px]" />}
              {l.importancia === 'hoje' && <Clock className="size-[15px]" />}
            </span>
          </Inline>
          <MarcaDoEstado estado={l.estado} />
        </button>
      </Inline>
    </li>
  );
}

function FiltroDaLista({ linhas, filtro, onFiltro, rotulo }: { linhas: Linha[]; filtro: Filtro; onFiltro: (f: Filtro) => void; rotulo: string }) {
  const vivas = linhas.filter((l) => !l.arquivada && !l.soNaBusca);
  const guardadas = linhas.length - linhas.filter((l) => !l.arquivada).length;
  const IconeDoFiltro = filtro.modulo ? (ICONE_DO_MODULO[filtro.modulo] ?? Tag) : Filter;
  // Dentro do `.cockpit`, que entrega os tokens: a legenda fica com a mesma cor das marcas da lista.
  const [casca, setCasca] = useState<HTMLElement | null>(null);
  const total = (n: number) => <small className="ml-auto pl-4 text-xs tabular-nums text-muted-foreground">{n}</small>;
  return (
    <DropdownMenu>
      <DropdownMenuTrigger asChild>
        <Button
          ref={(b: HTMLButtonElement | null) => { if (b) setCasca(b.closest<HTMLElement>('.cockpit')); }}
          variant="ghost"
          size="icon"
          className={cn('size-7 shrink-0 rounded-[8px]', rotulo ? 'bg-primary/10 text-primary' : 'text-muted-foreground')}
          aria-label={rotulo ? `Filtrar: ${rotulo}` : 'Filtrar'}
          title={rotulo ? `Filtro: ${rotulo}` : 'Filtrar por estado ou módulo'}
        >
          {filtro.estado && filtro.estado !== 'arquivadas' ? <MarcaDoEstado estado={filtro.estado} /> : filtro.estado ? <Archive className="size-4" aria-hidden /> : <IconeDoFiltro className="size-4" aria-hidden />}
        </Button>
      </DropdownMenuTrigger>
      <DropdownMenuContent align="end" className="min-w-60" container={casca} data-contract="jana-filtro">
        {rotulo && (
          <DropdownMenuItem onSelect={() => onFiltro(SEM_FILTRO)}>
            <X className="size-4" aria-hidden /> Mostrar tudo {total(vivas.length)}
          </DropdownMenuItem>
        )}
        <DropdownMenuLabel className="text-xs font-normal text-muted-foreground">Estado</DropdownMenuLabel>
        <DropdownMenuRadioGroup aria-label="Estado" value={filtro.estado ?? ''} onValueChange={(v) => onFiltro({ ...filtro, estado: v as Filtro['estado'] })}>
          {(Object.keys(ESTADOS) as Estado[]).map((e) => (
            <DropdownMenuRadioItem key={e} value={e}>
              <MarcaDoEstado estado={e} /> {ESTADOS[e].nome} {total(vivas.filter((l) => l.estado === e).length)}
            </DropdownMenuRadioItem>
          ))}
          {guardadas > 0 && (
            <DropdownMenuRadioItem value="arquivadas">
              <Archive className="size-4" aria-hidden /> Arquivadas {total(guardadas)}
            </DropdownMenuRadioItem>
          )}
        </DropdownMenuRadioGroup>
        <DropdownMenuLabel className="text-xs font-normal text-muted-foreground">Módulo</DropdownMenuLabel>
        <DropdownMenuRadioGroup aria-label="Módulo" value={filtro.modulo ?? ''} onValueChange={(v) => onFiltro({ ...filtro, modulo: v })}>
          {modulosDe(vivas).map((m) => {
            const Icone = ICONE_DO_MODULO[m.chave] ?? Tag;
            return (
              <DropdownMenuRadioItem key={m.chave} value={m.chave}>
                <Icone className="size-4" aria-hidden /> {m.nome} {total(m.total)}
              </DropdownMenuRadioItem>
            );
          })}
        </DropdownMenuRadioGroup>
      </DropdownMenuContent>
    </DropdownMenu>
  );
}

export default function ListaDeAssuntos({
  linhas,
  conversaAtual,
  onAbrir,
  comAssuntos,
  filtro: pedido,
  onFiltro,
  onConferir,
}: {
  linhas: Linha[];
  conversaAtual: number;
  onAbrir: (l: Linha) => void;
  /** A empresa tem Assuntos: o "+" oferece criar um. */
  comAssuntos: boolean;
  filtro: Filtro;
  onFiltro: (f: Filtro) => void;
  /** "Pedir uma conferência" (UC-JUNICA-92); sem ele, a pessoa não pede tarefa à Jana. */
  onConferir?: (texto: string) => void;
}) {
  const [termo, setTermo] = useState('');
  const [criando, setCriando] = useState<'assunto' | 'conferencia' | null>(null);
  const [nome, setNome] = useState('');
  const buscaRef = useRef<HTMLInputElement>(null);
  const nomeRef = useRef<HTMLInputElement>(null);
  const listaRef = useRef<HTMLDivElement>(null);
  const achados = useBuscaNasConversas('/ia/unica/conversas/busca', termo);

  const q = semAcento(termo.trim());
  // O módulo que sumiu da lista não prende a pessoa numa lista vazia.
  const modulo = modulosDe(linhas).find((m) => m.chave === pedido.modulo);
  const filtro: Filtro = { estado: pedido.estado, modulo: modulo?.chave ?? null };
  const rotulo = [filtro.estado && (filtro.estado === 'arquivadas' ? 'Arquivadas' : ESTADOS[filtro.estado].nome), modulo?.nome].filter(Boolean).join(' · ');
  const visiveis = useMemo(
    () =>
      linhas.filter((l) => {
        if (Boolean(l.arquivada) !== (filtro.estado === 'arquivadas')) return false;
        if (filtro.estado && filtro.estado !== 'arquivadas' && l.estado !== filtro.estado) return false;
        if (filtro.modulo && l.modulo.chave !== filtro.modulo) return false;
        if (!q) return !l.soNaBusca;
        return semAcento(`${l.modulo.nome} ${l.titulo}`).includes(q) || (l.alvo.tipo === 'conversa' && !!achados?.has(l.alvo.id));
      }),
    [linhas, filtro.estado, filtro.modulo, q, achados],
  );
  const grupos = useMemo(() => porDia(visiveis), [visiveis]);

  // O degradê só entra no título que não cabe, como no protótipo; alargar a lista mostra mais texto.
  useLayoutEffect(() => {
    const el = listaRef.current;
    if (!el) return;
    const medir = () => el.querySelectorAll<HTMLElement>('[data-titulo]').forEach((n) => n.toggleAttribute('data-corta', n.scrollWidth > n.clientWidth + 1));
    medir();
    if (typeof ResizeObserver === 'undefined') return;
    const ro = new ResizeObserver(medir);
    ro.observe(el);
    return () => ro.disconnect();
  }, [grupos]);

  // Ctrl+K vai à busca; J e K andam entre as conversas, fora dos campos.
  useEffect(() => {
    const tecla = (e: KeyboardEvent) => {
      const k = e.key.toLowerCase();
      if ((e.ctrlKey || e.metaKey) && k === 'k') {
        e.preventDefault();
        buscaRef.current?.focus();
        return;
      }
      const el = document.activeElement as HTMLElement | null;
      if (e.ctrlKey || e.metaKey || e.altKey || (el && (el.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(el.tagName)))) return;
      if (k !== 'j' && k !== 'k') return;
      const conversas = visiveis.filter((l) => l.alvo.tipo === 'conversa');
      const i = conversas.findIndex((l) => l.alvo.tipo === 'conversa' && l.alvo.id === String(conversaAtual));
      const alvo = conversas[i === -1 ? 0 : i + (k === 'j' ? 1 : -1)];
      if (!alvo) return;
      e.preventDefault();
      onAbrir(alvo);
    };
    window.addEventListener('keydown', tecla);
    return () => window.removeEventListener('keydown', tecla);
  }, [visiveis, conversaAtual, onAbrir]);

  const criar = (e: FormEvent) => {
    e.preventDefault();
    const n = nome.trim();
    if (!n) return;
    const fechar = () => {
      setCriando(null);
      setNome('');
    };
    if (criando === 'assunto') router.post('/ia/unica/assuntos', { nome: n }, { onSuccess: fechar });
    else {
      fechar();
      onConferir?.(n);
    }
  };

  return (
    <Stack asChild gap={2} className="h-full min-h-0 w-full overflow-hidden border-r border-border bg-card p-2 text-[length:var(--fs-4)] [&_svg]:stroke-[1.8]">
      <nav aria-label="Lista de conversas" data-contract="jana-lista">
        <Inline gap={2} wrap={false} className="shrink-0">
          <Inline gap={0} wrap={false} className="h-8.5 min-w-0 flex-1 gap-1.5 rounded-[8px] border border-border pl-2.25 pr-0.75 focus-within:border-primary">
            <Search className="size-3.5 shrink-0 text-muted-foreground" aria-hidden />
            <input
              ref={buscaRef}
              type="search"
              autoComplete="off"
              value={termo}
              onChange={(e) => setTermo(e.target.value)}
              placeholder={rotulo ? `Procurar em ${rotulo}` : 'Procurar'}
              aria-label={rotulo ? `Buscar em ${rotulo}` : 'Buscar conversas'}
              className="h-full min-w-0 flex-1 border-0 bg-transparent p-0 text-[length:var(--fs-4)] outline-none [&::-webkit-search-cancel-button]:hidden"
            />
            <FiltroDaLista linhas={linhas} filtro={filtro} onFiltro={onFiltro} rotulo={rotulo} />
          </Inline>
          <DropdownMenu>
            <DropdownMenuTrigger asChild>
              <Button variant="ghost" size="icon" className="size-8.5 shrink-0 rounded-[8px] text-muted-foreground" aria-label="Novo" title="Novo">
                <Plus className="size-4.5" aria-hidden />
              </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent
              align="end"
              // Quem escolheu "Novo assunto" ou "Pedir uma conferência" vai ao campo do nome, não volta ao botão.
              onCloseAutoFocus={(e) => {
                if (!nomeRef.current) return;
                e.preventDefault();
                nomeRef.current.focus();
              }}
            >
              <DropdownMenuItem asChild>
                <a href="/ia/conversas/nova?volta=unica">
                  <MessageSquare className="size-4" aria-hidden /> Nova conversa
                </a>
              </DropdownMenuItem>
              {onConferir && (
                <DropdownMenuItem onSelect={() => setCriando('conferencia')}>
                  <Search className="size-4" aria-hidden /> Pedir uma conferência
                </DropdownMenuItem>
              )}
              {comAssuntos && (
                <DropdownMenuItem onSelect={() => setCriando('assunto')}>
                  <Tag className="size-4" aria-hidden /> Novo assunto
                </DropdownMenuItem>
              )}
            </DropdownMenuContent>
          </DropdownMenu>
        </Inline>
        {criando && (
          <form onSubmit={criar} className="shrink-0">
            <Input
              ref={nomeRef}
              value={nome}
              maxLength={criando === 'assunto' ? MAX_NOME_DO_ASSUNTO : MAX_CONFERENCIA}
              aria-label={criando === 'assunto' ? 'Nome do assunto' : 'O que a Jana deve conferir?'}
              placeholder={criando === 'assunto' ? 'Nome do assunto' : 'O que a Jana deve conferir?'}
              onChange={(e) => setNome(e.target.value)}
              onKeyDown={(e) => {
                if (e.key !== 'Escape') return;
                e.preventDefault();
                setCriando(null);
              }}
            />
          </form>
        )}
        <div ref={listaRef} className={cn('min-h-0 flex-1 overflow-y-auto', ROLAGEM)}>
          {grupos.length === 0 && <p className="px-2 pt-2.5 text-[length:var(--fs-3)] text-muted-foreground">Nada encontrado.</p>}
          {grupos.map((g) => (
            <section key={g.dia} aria-label={g.dia}>
              <h2 className="px-2 pb-0.75 pt-2.5 text-[length:var(--fs-3)] font-medium text-muted-foreground">{g.dia}</h2>
              <ul className="space-y-px">
                {g.linhas.map((l) => (
                  <UmaLinha
                    key={l.chave}
                    l={l}
                    ativa={l.alvo.tipo === 'conversa' && l.alvo.id === String(conversaAtual)}
                    trecho={l.alvo.tipo === 'conversa' ? achados?.get(l.alvo.id) : null}
                    onAbrir={onAbrir}
                  />
                ))}
              </ul>
            </section>
          ))}
        </div>
      </nav>
    </Stack>
  );
}
