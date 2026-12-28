// Menu por ramo dentro da tela antiga, a que ainda responde Blade (ADR 0511, UC-SHELL-26). As mesmas peças do shell:
// menu do lado, abas do lugar, barra do celular e busca. Quem monta é `layouts/partials/menu_por_ramo.blade.php`.
//
// Tudo vive em shadow root: o Bootstrap da tela antiga não muda o menu, e o estilo do menu não muda a tela. O preço é
// a variável registrada (`@property`), que o navegador só lê fora dele: por isso ela vai para o <head>.
import '@fontsource/ibm-plex-sans/400.css';
import '@fontsource/ibm-plex-sans/500.css';
import '@fontsource/ibm-plex-sans/600.css';
import '@fontsource/ibm-plex-sans/700.css';
import { useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { createPortal } from 'react-dom';
import { createRoot } from 'react-dom/client';
import { ChevronDown, ChevronUp } from 'lucide-react';
import estilo from '../css/menu-na-tela-antiga.css?inline';
import BarraDoCelular from '@/Components/cockpit/menu-por-ramo/BarraDoCelular';
import BarraDoLugar from '@/Components/cockpit/menu-por-ramo/BarraDoLugar';
import BuscaDeTelas from '@/Components/cockpit/menu-por-ramo/BuscaDeTelas';
import MenuLateral from '@/Components/cockpit/menu-por-ramo/MenuLateral';
import { gradientFor } from '@/Components/cockpit/shared';
import { MEU_PERFIL, ondeEstou, tituloDaTela, usarMenuAnterior, type MenuNovo, type TituloDaTela } from '@/Components/cockpit/menu-por-ramo/menu';
import { lembrarTela } from '@/Components/cockpit/menu-por-ramo/recentes';

const CELULAR = '(max-width: 768px)';
const abrir = (href: string) => window.location.assign(href);

/** A empresa e a pessoa, como o servidor manda para o shell (`HandleInertiaRequests::cockpitShellProps`). */
export interface Casa {
  businessNome: string;
  businesses: Array<{ id: number; nome: string; iniciais: string; ativa: boolean; trocaUrl: string | null }>;
  usuarioNome: string;
  usuarioCargo: string;
  usuarioIniciais: string;
}

/** Lista que abre no botão e fecha no clique fora ou no Esc. */
function Abre({ className, botao, rotulo, classe, lista }: { className: string; botao: ReactNode; rotulo: string; classe: string; lista: ReactNode }) {
  const [aberto, setAberto] = useState(false);
  const caixa = useRef<HTMLDivElement>(null);
  useEffect(() => {
    if (!aberto) return undefined;
    // Dentro do shadow root o alvo do evento é o abrigo: quem diz onde foi o clique é o caminho dele.
    const fora = (e: MouseEvent) => { if (caixa.current && !e.composedPath().includes(caixa.current)) setAberto(false); };
    const esc = (e: KeyboardEvent) => { if (e.key === 'Escape') setAberto(false); };
    document.addEventListener('mousedown', fora);
    document.addEventListener('keydown', esc);
    return () => {
      document.removeEventListener('mousedown', fora);
      document.removeEventListener('keydown', esc);
    };
  }, [aberto]);
  return (
    <div className={className} ref={caixa}>
      {aberto && lista}
      <button type="button" className={classe} aria-label={rotulo} aria-expanded={aberto} onClick={() => setAberto((v) => !v)}>{botao}</button>
    </div>
  );
}

/** Empresa no alto. A lista só existe para quem entra em mais de uma. */
function Empresa({ casa }: { casa: Casa }) {
  const atual = casa.businesses.find((b) => b.ativa);
  const outras = casa.businesses.filter((b) => b.trocaUrl);
  const marca = (
    <>
      <span className="avatar" style={{ background: gradientFor(atual?.id ?? 1) }} aria-hidden="true">{atual?.iniciais ?? casa.businessNome.slice(0, 2).toUpperCase()}</span>
      <span className="name">{atual?.nome ?? casa.businessNome}</span>
    </>
  );
  if (outras.length === 0) return <a href="/home" className="sb-cp-btn">{marca}</a>;
  return (
    <Abre
      className="sb-cp"
      classe="sb-cp-btn"
      rotulo={`Empresa: ${atual?.nome ?? casa.businessNome}. Trocar de empresa`}
      botao={<>{marca}<ChevronDown size={14} aria-hidden="true" /></>}
      lista={(
        <form method="post" className="sb-dd">
          <input type="hidden" name="_token" value={document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? ''} />
          <div className="sb-dd-h">EMPRESAS</div>
          {outras.map((b) => <button key={b.id} type="submit" formAction={b.trocaUrl ?? undefined} className="sb-dd-i"><span className="name">{b.nome}</span></button>)}
        </form>
      )}
    />
  );
}

/** A pessoa no pé: perfil, o que o menu dela tem e a saída. */
function Pessoa({ casa, menu }: { casa: Casa; menu: MenuNovo }) {
  return (
    <div className="sb-user-wrap">
      <Abre
        className="sb-user"
        classe="sb-user-btn"
        rotulo={casa.usuarioNome ? `${casa.usuarioNome}, menu da conta` : 'Menu da conta'}
        botao={(
          <>
            <span className="avatar" aria-hidden="true">{casa.usuarioIniciais}</span>
            <span className="who"><b>{casa.usuarioNome}</b> <small>{casa.usuarioCargo}</small></span>
            <ChevronUp size={12} aria-hidden="true" />
          </>
        )}
        lista={(
          <div className="user-menu">
            {[MEU_PERFIL, ...menu.conta, { nome: 'Sair', href: '/logout' }].map((t) => <a key={t.href} href={t.href} className="um-item"><span className="label">{t.nome}</span></a>)}
          </div>
        )}
      />
    </div>
  );
}

export function MenuNaTelaAntiga({ menu, casa, barra }: { menu: MenuNovo; casa: Casa; /** Onde a barra do lugar entra: no alto da coluna da tela. */ barra: Element | DocumentFragment }) {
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
    <div className="cockpit na-tela-antiga" data-density="comfy" data-theme="light" data-mobile-menu={gaveta ? 'open' : 'closed'}>
      <aside className="sb">
        <div className="sb-top">
          <Empresa casa={casa} />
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
        <Pessoa casa={casa} menu={menu} />
      </aside>
      {celular && gaveta && <button type="button" className="sb-mobile-backdrop" aria-label="Fechar menu" onClick={() => setGaveta(false)} />}
      <div ref={setCaixa} />
      <BuscaDeTelas menu={menu} open={busca} onOpenChange={setBusca} irPara={abrir} container={caixa} />
      {createPortal(
        <div className="cockpit na-tela-antiga" data-theme="light">
          {celular && <BarraDoCelular empresa={casa.businessNome} menuAberto={gaveta} onMenu={() => setGaveta((v) => !v)} onBuscar={buscar} />}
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

/**
 * O título da tela antiga sobe para a faixa clara do alto, na linha das abas, e fala o nome da aba, como nas telas novas.
 * O que a tela põe no título e muda (número da venda, ajuda) vai junto; a frase fixa que só o repetia ("Painel") sai.
 */
export function tituloNaFaixa(aba: TituloDaTela | undefined): void {
  const h1 = document.querySelector<HTMLElement>('.content-header h1');
  const faixa = document.querySelector('.cabecalho-antigo > div > div');
  const secao = h1?.closest<HTMLElement>('.content-header');
  if (!h1 || !faixa || !secao) return;
  const texto = [...h1.childNodes].find((n) => n.nodeType === Node.TEXT_NODE && n.textContent?.trim());
  if (aba && texto) {
    texto.textContent = `${aba.title}${aba.suffix ?? ''} `;
    h1.querySelectorAll(':scope > small').forEach((s) => { if (s.childElementCount === 0) s.remove(); });
  }
  // No papel a faixa não sai: a tela que imprimia o título segue imprimindo.
  if (!secao.classList.contains('no-print')) {
    const doPapel = h1.cloneNode(true) as HTMLElement;
    doPapel.querySelectorAll('[id]').forEach((e) => e.removeAttribute('id'));
    doPapel.removeAttribute('id');
    doPapel.classList.add('visible-print-block');
    secao.prepend(doPapel);
  }
  h1.classList.add('titulo-na-faixa');
  faixa.prepend(h1);
  if (!secao.querySelector('a, button, input, select, img, form, p, ol, ul, .btn')) secao.classList.add('secao-sem-titulo');
}

const lado = document.getElementById('menu-por-ramo');
const alto = document.getElementById('menu-por-ramo-barra');
const dados = document.getElementById('menu-por-ramo-dados')?.textContent;
if (lado && alto && dados && document.documentElement.classList.contains('menu-por-ramo')) {
  const registradas = document.createElement('style');
  registradas.textContent = (estilo.match(/@property[^{]+\{[^}]*\}/g) ?? []).join('');
  document.head.append(registradas);
  const { menu, casa } = JSON.parse(dados) as { menu: MenuNovo; casa: Casa };
  const onde = ondeEstou(menu, window.location.pathname + window.location.search);
  lembrarTela(onde);
  tituloNaFaixa(tituloDaTela(onde, window.location.pathname));
  const montagem = document.createElement('div');
  montagem.style.height = '100%';
  raizIsolada(lado).append(montagem);
  createRoot(montagem).render(<MenuNaTelaAntiga menu={menu} casa={casa} barra={raizIsolada(alto)} />);
}
