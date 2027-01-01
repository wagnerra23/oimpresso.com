// Abas do lugar aberto, no alto da tela. A forma é a do PageHeaderTabs, a mesma de toda barra de abas do sistema.
import type * as React from 'react';
import { useEffect, useLayoutEffect, useRef, useState } from 'react';
import { cn } from '@/Lib/utils';
import { aoPassarNoShell, aoSairDoShell, linkDoClique, navegarNoShell } from '@/Lib/navegar-no-shell';
import { Inline } from '@/Components/layout';
import PageHeaderTabs from '@/Components/shared/PageHeaderTabs';
import { AbasDoShell, SEM_ABAS_NO_SHELL, quantasCabem, repartir, type OndeEstou } from './menu';

/** Botão Mais com a folga dele, em px. */
const LARGURA_DO_MAIS = 76;

export default function BarraDoLugar({ onde, numeros = {}, esperando = {}, aoAbrir = navegarNoShell, comLista = true }: {
  onde: OndeEstou;
  /** Número ao lado da aba, por endereço: a tela aberta informa. */
  numeros?: Record<string, number | string>;
  /** O que espera a pessoa em cada aba, por endereço: o servidor informa, e sai em vermelho em qualquer tela do lugar. */
  esperando?: Record<string, number>;
  /** Como a aba abre: no shell, troca só a página filha; na tela antiga, carga completa. */
  aoAbrir?: (href: string) => void;
  /** Sem a lista do Mais, a faixa corre para o lado: na tela antiga a lista abriria fora do estilo do menu. */
  comLista?: boolean;
}) {
  const { lugar, aba, filha } = onde;
  const barra = useRef<HTMLElement>(null);
  const regua = useRef<HTMLDivElement>(null);
  const [medida, setMedida] = useState<{ larguras: number[]; espaco: number }>({ larguras: [], espaco: 0 });
  const segunda = aba?.dentro ?? [];
  const { ordem, aVista } = repartir(lugar);
  const numeroDaAba = (href: string) => esperando[href] || numeros[href];
  const nomes = ordem.map((t) => `${t.nome}${numeroDaAba(t.href) ?? ''}`).join('|');
  // Aba cortada não se lê: mede cada uma e o que não cabe inteiro vai para o Mais. A régua é invisível.
  useLayoutEffect(() => {
    const nav = barra.current;
    if (!nav) return undefined;
    const medir = () => {
      const larguras = [...(regua.current?.children ?? [])].map((e) => (e as HTMLElement).offsetWidth);
      setMedida((m) => (m.espaco === nav.clientWidth && m.larguras.join() === larguras.join() ? m : { larguras, espaco: nav.clientWidth }));
    };
    medir();
    const vigia = typeof ResizeObserver === 'undefined' ? null : new ResizeObserver(medir);
    vigia?.observe(nav);
    void document.fonts?.ready.then(medir);
    return () => vigia?.disconnect();
  }, [nomes]);
  // A segunda linha corre para o lado: a tela aberta entra na faixa à vista. Rola só a faixa, nunca a página.
  useEffect(() => {
    const ativa = barra.current?.querySelector<HTMLElement>('li:has(> [aria-current])');
    const faixa = ativa?.parentElement;
    if (ativa && faixa) faixa.scrollLeft = ativa.offsetLeft - faixa.offsetLeft - (faixa.clientWidth - ativa.offsetWidth) / 2;
  }, [aba?.href, filha?.href]);
  if (ordem.length < 2 && segunda.length === 0) return null;
  const { larguras, espaco } = medida;
  const cabem = larguras.length === ordem.length && espaco > 0
    ? quantasCabem(larguras, ordem.findIndex((t) => t.href === aba?.href), aVista, espaco, LARGURA_DO_MAIS)
    : aVista;
  // A segunda linha começa pela própria aba quando ela é uma tela e não só a porta da primeira filha.
  const linha2 = aba && segunda.length > 0 && !aba.abre_filha && !segunda.some((s) => s.href === aba.href) ? [{ ...aba, nome: aba.propria ?? 'Todas' }, ...segunda] : segunda;
  const atual = filha?.href ?? aba?.href;
  const abrirNoClique = (e: React.MouseEvent<HTMLElement>) => {
    const href = linkDoClique(e);
    if (!href) return;
    e.preventDefault();
    aoAbrir(href);
  };

  return (
    // Os links seguem `<a href>`; o clique simples troca só a página filha, uma vez: a primeira linha pelo `aoAbrir`, a segunda aqui.
    // eslint-disable-next-line jsx-a11y/click-events-have-key-events, jsx-a11y/no-static-element-interactions -- delegação: quem recebe o clique (e o Enter) é o link
    <div className="cockpit-lugar border-b border-border bg-background px-4 md:px-6" data-contract="barra-do-lugar" onClick={abrirNoClique} onPointerOver={aoPassarNoShell} onPointerLeave={aoSairDoShell}>
      <nav ref={barra} aria-label={`Telas de ${lugar.nome}`} className="relative">
        <div ref={regua} aria-hidden="true" className="pointer-events-none invisible absolute h-0 overflow-hidden whitespace-nowrap text-[13px] font-semibold">
          {ordem.map((t) => <span key={t.href} className={cn('inline-block px-[15px]', numeroDaAba(t.href) != null && 'pr-[45px]')}>{t.nome}</span>)}
        </div>
        {ordem.length > 1 && (
          <AbasDoShell.Provider value={SEM_ABAS_NO_SHELL}>
            <PageHeaderTabs
              className="flex-nowrap max-md:[&_[role=tab]]:h-11 max-md:[&_[aria-haspopup]]:h-11"
              ghosts={ordem.map((t) => ({ key: t.href, label: t.nome, href: t.href, badge: numeroDaAba(t.href), badgeAlerta: !!esperando[t.href] }))}
              aoAbrir={aoAbrir}
              activeGhostKey={aba?.href}
              maxVisible={comLista ? cabem : ordem.length}
              scrollable={!comLista}
              rotuloDoMais="Mais"
            />
          </AbasDoShell.Provider>
        )}
        {linha2.length > 0 && (
          <Inline asChild gap={2} className="gap-1.5 overflow-x-auto py-2 [scrollbar-width:none] max-md:pr-7 max-md:[mask-image:linear-gradient(to_right,black_calc(100%-28px),transparent)]">
            <ul aria-label={`Telas de ${aba?.nome}`}>
              {linha2.map((t) => (
                <li key={t.href} className="shrink-0">
                  <a
                    href={t.href}
                    aria-current={t.href === atual ? 'page' : undefined}
                    className={cn(
                      'relative inline-flex h-9 items-center whitespace-nowrap rounded-full border px-3 text-[13px] md:h-[30px]',
                      'max-md:before:absolute max-md:before:inset-x-0 max-md:before:-inset-y-1', // alvo de toque de 44px
                      'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring',
                      t.href === atual
                        ? 'border-primary bg-primary/10 font-semibold text-foreground'
                        : 'border-border text-muted-foreground hover:bg-accent hover:text-accent-foreground',
                    )}
                  >
                    {t.nome}
                    {numeros[t.href] != null && <span className="ml-1.5 text-xs tabular-nums text-muted-foreground">{numeros[t.href]}</span>}
                  </a>
                </li>
              ))}
            </ul>
          </Inline>
        )}
      </nav>
    </div>
  );
}
