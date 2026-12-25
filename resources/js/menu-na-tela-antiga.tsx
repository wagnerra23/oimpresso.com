// Menu por ramo dentro da tela antiga, a que ainda responde Blade (ADR 0511, UC-SHELL-26). As mesmas peças do shell:
// menu do lado, abas do lugar, barra do celular e busca. Quem monta é `layouts/partials/menu_por_ramo.blade.php`.
//
// Tudo vive em shadow root: o Bootstrap da tela antiga não muda o menu, e o estilo do menu não muda a tela. O preço é
// a variável registrada (`@property`), que o navegador só lê fora dele: por isso ela vai para o <head>.
import '@fontsource/ibm-plex-sans/400.css';
import '@fontsource/ibm-plex-sans/500.css';
import '@fontsource/ibm-plex-sans/600.css';
import '@fontsource/ibm-plex-sans/700.css';
import { useEffect, useMemo, useState } from 'react';
import { createPortal } from 'react-dom';
import { createRoot } from 'react-dom/client';
import estilo from '../css/menu-na-tela-antiga.css?inline';
import BarraDoCelular from '@/Components/cockpit/menu-por-ramo/BarraDoCelular';
import BarraDoLugar from '@/Components/cockpit/menu-por-ramo/BarraDoLugar';
import BuscaDeTelas from '@/Components/cockpit/menu-por-ramo/BuscaDeTelas';
import MenuLateral from '@/Components/cockpit/menu-por-ramo/MenuLateral';
import { ondeEstou, usarMenuAnterior, type MenuNovo } from '@/Components/cockpit/menu-por-ramo/menu';

const CELULAR = '(max-width: 768px)';
const abrir = (href: string) => window.location.assign(href);

export function MenuNaTelaAntiga({ menu, empresa, titulo, barra }: { menu: MenuNovo; empresa: string; titulo: string; /** Onde a barra do lugar entra: no alto da coluna da tela. */ barra: Element | DocumentFragment }) {
  const onde = useMemo(() => ondeEstou(menu, window.location.pathname + window.location.search), [menu]);
  const [celular, setCelular] = useState(() => window.matchMedia(CELULAR).matches);
  const [gaveta, setGaveta] = useState(false);
  const [busca, setBusca] = useState(false);
  const [caixa, setCaixa] = useState<HTMLElement | null>(null);

  useEffect(() => {
    const midia = window.matchMedia(CELULAR);
    const mudou = () => setCelular(midia.matches);
    midia.addEventListener('change', mudou);
    return () => midia.removeEventListener('change', mudou);
  }, []);
  useEffect(() => {
    const tecla = (e: KeyboardEvent) => {
      if (e.key === 'Escape') setGaveta(false);
      if (e.defaultPrevented || !(e.ctrlKey || e.metaKey) || e.shiftKey || e.altKey || e.key.toLowerCase() !== 'k') return;
      e.preventDefault();
      setBusca((v) => !v);
    };
    window.addEventListener('keydown', tecla);
    return () => window.removeEventListener('keydown', tecla);
  }, []);
  const buscar = () => {
    setGaveta(false);
    setBusca(true);
  };

  return (
    <div className="cockpit na-tela-antiga" data-theme="light" data-mobile-menu={gaveta ? 'open' : 'closed'}>
      <aside className="sb">
        <div className="sb-top">
          <a href="/home" className="sb-cp-btn"><span className="name">{empresa}</span></a>
        </div>
        <nav className="sb-body" aria-label="Navegação principal">
          <MenuLateral
            menu={menu}
            onde={onde}
            modo="expanded"
            umPorVez={celular}
            onBuscar={buscar}
            onAnterior={() => { usarMenuAnterior(true); window.location.reload(); }}
          />
        </nav>
      </aside>
      {celular && gaveta && <button type="button" className="sb-mobile-backdrop" aria-label="Fechar menu" onClick={() => setGaveta(false)} />}
      <div ref={setCaixa} />
      <BuscaDeTelas menu={menu} open={busca} onOpenChange={setBusca} irPara={abrir} container={caixa} />
      {createPortal(
        <div className="cockpit na-tela-antiga" data-theme="light">
          {celular && <BarraDoCelular onde={onde} titulo={titulo} menuAberto={gaveta} onMenu={() => setGaveta((v) => !v)} onBuscar={buscar} />}
          {onde && <BarraDoLugar onde={onde} aoAbrir={abrir} comLista={false} />}
        </div>,
        barra,
      )}
    </div>
  );
}

/** Shadow root com o estilo do menu. No CSS, `:root` é a página: aqui a raiz é o elemento que abriga o menu. */
function raizIsolada(abrigo: HTMLElement): ShadowRoot {
  const raiz = abrigo.attachShadow({ mode: 'open' });
  const folha = document.createElement('style');
  folha.textContent = estilo.replaceAll(':root', ':host');
  raiz.append(folha);
  return raiz;
}

const lado = document.getElementById('menu-por-ramo');
const alto = document.getElementById('menu-por-ramo-barra');
const dados = document.getElementById('menu-por-ramo-dados')?.textContent;
if (lado && alto && dados && document.documentElement.classList.contains('menu-por-ramo')) {
  const registradas = document.createElement('style');
  registradas.textContent = (estilo.match(/@property[^{]+\{[^}]*\}/g) ?? []).join('');
  document.head.append(registradas);
  const { menu, empresa } = JSON.parse(dados) as { menu: MenuNovo; empresa: string };
  const montagem = document.createElement('div');
  montagem.style.height = '100%';
  raizIsolada(lado).append(montagem);
  createRoot(montagem).render(<MenuNaTelaAntiga menu={menu} empresa={empresa} titulo={document.title.split(' - ')[0] || empresa} barra={raizIsolada(alto)} />);
}
