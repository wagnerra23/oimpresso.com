// Abas do lugar aberto, no alto da tela. A forma é a do PageHeaderTabs, a mesma de toda barra de abas do sistema.
import { useEffect, useLayoutEffect, useRef, useState } from 'react';
import { cn } from '@/Lib/utils';
import { aoClicarNoShell } from '@/Lib/navegar-no-shell';
import { Inline } from '@/Components/layout';
import PageHeaderTabs from '@/Components/shared/PageHeaderTabs';
import { AbasDoShell, SEM_ABAS_NO_SHELL, quantasCabem, repartir, type OndeEstou } from './menu';

/** Botão Mais com a folga dele, em px. */
const LARGURA_DO_MAIS = 76;

export default function BarraDoLugar({ onde, numeros = {} }: { onde: OndeEstou; /** Número ao lado da aba, por endereço: a tela aberta informa. */ numeros?: Record<string, number | string> }) {
  const { lugar, aba, filha } = onde;
  const barra = useRef<HTMLElement>(null);
  const regua = useRef<HTMLDivElement>(null);
  const [medida, setMedida] = useState<{ larguras: number[]; espaco: number }>({ larguras: [], espaco: 0 });
  // A tela que já desenha as próprias abas (Cadastros de apoio) não ganha a segunda linha; a busca segue achando cada uma.
  const segunda = aba?.abas_na_tela ? [] : aba?.dentro ?? [];
  const { ordem, aVista } = repartir(lugar);
  const nomes = ordem.map((t) => `${t.nome}${numeros[t.href] ?? ''}`).join('|');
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
  if (lugar.telas.length < 2 && segunda.length === 0) return null;
  const { larguras, espaco } = medida;
  const cabem = larguras.length === ordem.length && espaco > 0
    ? quantasCabem(larguras, ordem.findIndex((t) => t.href === aba?.href), aVista, espaco, LARGURA_DO_MAIS)
    : aVista;
  // A segunda linha começa pela própria aba quando ela é uma tela e não só a porta da primeira filha.
  const linha2 = aba && segunda.length > 0 && !segunda.some((s) => s.href === aba.href) ? [{ ...aba, nome: 'Todas' }, ...segunda] : segunda;
  const atual = filha?.href ?? aba?.href;

  return (
    // Os links seguem `<a href>`; o clique simples troca só a página filha, como no menu do lado.
    <div className="cockpit-lugar border-b border-border bg-background px-4 md:px-6" data-contract="barra-do-lugar" onClickCapture={aoClicarNoShell}>
      <nav ref={barra} aria-label={`Telas de ${lugar.nome}`} className="relative">
        <div ref={regua} aria-hidden="true" className="pointer-events-none invisible absolute h-0 overflow-hidden whitespace-nowrap text-[13px] font-semibold">
          {ordem.map((t) => <span key={t.href} className={cn('inline-block px-[15px]', numeros[t.href] != null && 'pr-[45px]')}>{t.nome}</span>)}
        </div>
        {lugar.telas.length > 1 && (
          <AbasDoShell.Provider value={SEM_ABAS_NO_SHELL}>
            <PageHeaderTabs
              className="flex-nowrap"
              ghosts={ordem.map((t) => ({ key: t.href, label: t.nome, href: t.href, badge: numeros[t.href], recarrega: !t.inertia }))}
              activeGhostKey={aba?.href}
              maxVisible={cabem}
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
                      'inline-flex h-9 items-center whitespace-nowrap rounded-full border px-3 text-[13px] md:h-[30px]',
                      'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring',
                      t.href === atual
                        ? 'border-transparent bg-accent font-semibold text-accent-foreground'
                        : 'border-border text-muted-foreground hover:bg-accent hover:text-accent-foreground',
                    )}
                  >
                    {t.nome}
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
