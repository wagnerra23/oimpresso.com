// Abas do lugar aberto, no alto da tela. A forma é a do PageHeaderTabs, a mesma de toda barra de abas do sistema.
import { useEffect, useRef } from 'react';
import { cn } from '@/Lib/utils';
import { aoClicarNoShell } from '@/Lib/navegar-no-shell';
import { Inline } from '@/Components/layout';
import PageHeaderTabs from '@/Components/shared/PageHeaderTabs';
import { AbasDoShell, SEM_ABAS_NO_SHELL, repartir, type OndeEstou } from './menu';

export default function BarraDoLugar({ onde, numeros = {} }: { onde: OndeEstou; /** Número ao lado da aba, por endereço: a tela aberta informa. */ numeros?: Record<string, number | string> }) {
  const { lugar, aba, filha } = onde;
  const barra = useRef<HTMLElement>(null);
  // No celular as abas correm para o lado: a aberta entra na faixa à vista. Rola só a faixa, nunca a página.
  useEffect(() => {
    for (const ativa of barra.current?.querySelectorAll<HTMLElement>('[role="tab"][aria-selected="true"], li:has(> [aria-current])') ?? []) {
      const faixa = ativa.parentElement;
      if (faixa) faixa.scrollLeft = ativa.offsetLeft - faixa.offsetLeft - (faixa.clientWidth - ativa.offsetWidth) / 2;
    }
  }, [lugar.chave, aba?.href, filha?.href]);
  // A tela que já desenha as próprias abas (Cadastros de apoio) não ganha a segunda linha; a busca segue achando cada uma.
  const segunda = aba?.abas_na_tela ? [] : aba?.dentro ?? [];
  if (lugar.telas.length < 2 && segunda.length === 0) return null;
  const { ordem, aVista } = repartir(lugar);
  // A segunda linha começa pela própria aba quando ela é uma tela e não só a porta da primeira filha.
  const linha2 = aba && segunda.length > 0 && !segunda.some((s) => s.href === aba.href) ? [{ ...aba, nome: 'Todas' }, ...segunda] : segunda;
  const atual = filha?.href ?? aba?.href;

  return (
    // Os links seguem `<a href>`; o clique simples troca só a página filha, como no menu do lado.
    <div className="cockpit-lugar border-b border-border bg-background px-4 md:px-6" data-contract="barra-do-lugar" onClickCapture={aoClicarNoShell}>
      {/* A ponta da faixa some aos poucos no celular: sinal de que há mais abas. */}
      <nav ref={barra} aria-label={`Telas de ${lugar.nome}`} className="max-md:[&_[role=tablist]]:pr-7 max-md:[&_[role=tablist]]:[mask-image:linear-gradient(to_right,black_calc(100%-28px),transparent)]">
        {lugar.telas.length > 1 && (
          <AbasDoShell.Provider value={SEM_ABAS_NO_SHELL}>
            <PageHeaderTabs
              className="flex-nowrap"
              ghosts={ordem.map((t) => ({ key: t.href, label: t.nome, href: t.href, badge: numeros[t.href], recarrega: !t.inertia }))}
              activeGhostKey={aba?.href}
              maxVisible={aVista}
              rotuloDoMais="Mais"
            />
          </AbasDoShell.Provider>
        )}
        {linha2.length > 0 && (
          <Inline asChild gap={2} className="gap-1.5 overflow-x-auto py-2 [scrollbar-width:none]">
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
