// Uma sessão de navegador para todos os casos: o Pest manda "abra esta tela e faça este roteiro", esta tela faz e conta.
import { act, configure } from '@testing-library/react';
import { expect, it, vi } from 'vitest';
import { desligar, dizer, ligar, ligarNaTela, pedir, proximaOrdem, situacao } from './ponte';
import { roteiros } from './roteiros';

const porta = Number(process.env.TELA_DE_VERDADE_PORTA ?? 0);
// Sem isto, cada elemento não achado despeja a página inteira na mensagem.
const botoes = () => [...document.querySelectorAll('button, a[role=button], [role=dialog] h2')].map((b) => (b.textContent ?? '').trim()).filter(Boolean);
configure({ asyncUtilTimeout: 8000, getElementError: (m) => new Error(`${(m ?? '').split('\n')[0]} | na tela: ${[...new Set(botoes())].join(' · ').slice(0, 900)}`) });

/** Espera a tela sossegar: nenhum pedido no ar por alguns instantes seguidos. */
async function quieta(limite = 15_000) {
  const fim = Date.now() + limite;
  for (let calmos = 0; calmos < 4;) {
    await act(async () => { await new Promise((ok) => { setTimeout(ok, 25); }); });
    calmos = situacao.voando === 0 ? calmos + 1 : 0;
    if (Date.now() > fim) throw new Error('a tela não parou de pedir coisas ao servidor');
  }
}

const consultas = new Set<{ clear: () => void }>();
let aberto = false;

/** A primeira tela abre como o navegador: pede o endereço, monta o documento e roda o app.tsx de produção em cima dele. */
async function abrirSistema(url: string, versao: string) {
  const { QueryClient } = await import('@tanstack/react-query');
  const montar = QueryClient.prototype.mount;
  QueryClient.prototype.mount = function mount() { consultas.add(this); montar.call(this); };
  const r = await pedir('GET', url, { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest', 'X-Inertia': 'true', 'X-Inertia-Version': versao }, null);
  if (r.status !== 200) throw new Error(`abrir a tela deu ${r.status}`);
  document.body.innerHTML = '<div id="app"></div>';
  const pagina = document.createElement('script');
  pagina.type = 'application/json';
  pagina.dataset.page = 'app';
  pagina.textContent = r.corpo;
  document.body.append(pagina);
  window.history.replaceState(null, '', new URL(r.url).pathname + new URL(r.url).search);
  await act(async () => { await import('@/app.tsx'); });
  aberto = true;
}

/** Da segunda em diante, é um clique num link do menu: o sistema já está aberto e quem troca a tela é o Inertia. */
async function navegar(url: string, versao: string) {
  const erros: string[] = [];
  const calado = vi.spyOn(console, 'error').mockImplementation((...a: unknown[]) => { if (!String(a[0]).includes('act(')) erros.push(a.map(String).join(' ').slice(0, 300)); });
  try {
    localStorage.clear();
    sessionStorage.clear();
    if (!aberto) await abrirSistema(url, versao);
    else {
      consultas.forEach((c) => c.clear()); // outra pessoa, outros dados: o que a tela anterior guardou não vale
      const { router } = await import('@inertiajs/react');
      await act(async () => {
        await new Promise<void>((ok, erro) => {
          router.visit(url, { onSuccess: () => ok(), onFinish: () => ok(), onError: (e) => erro(new Error(JSON.stringify(e))) });
        });
      });
      if (window.location.pathname !== new URL(url, window.location.href).pathname) throw new Error(`abrir ${url} levou a ${window.location.pathname}`);
    }
    await vi.waitFor(() => { if (!document.querySelector('#app')?.childElementCount) throw new Error(`a tela não desenhou: ${erros.slice(0, 3).join(' | ')}`); }, { timeout: 30_000, interval: 25 });
    await quieta();
  } finally {
    calado.mockRestore();
  }
}

it('atende o Pest', async () => {
  (globalThis as { IS_REACT_ACT_ENVIRONMENT?: boolean }).IS_REACT_ACT_ENVIRONMENT = true;
  await ligar(porta);
  ligarNaTela();
  window.scrollTo = () => {};
  globalThis.IntersectionObserver ??= class { observe() {} unobserve() {} disconnect() {} takeRecords() { return []; } } as unknown as typeof IntersectionObserver;
  dizer({ pronta: true });
  for (;;) {
    const o = JSON.parse(await proximaOrdem()) as { ordem: string; url: string; versao: string; roteiro: string; dados: Record<string, unknown> };
    if (o.ordem === 'sair') break;
    try {
      const roteiro = roteiros[o.roteiro];
      if (!roteiro) throw new Error(`roteiro "${o.roteiro}" não existe em roteiros.ts`);
      await navegar(o.url, o.versao);
      await roteiro({ quieta, dados: o.dados });
      await quieta();
      dizer({ fim: true });
    } catch (e) {
      const erros = e instanceof AggregateError ? e.errors : [e];
      dizer({ fim: true, erro: erros.map((x) => (x instanceof Error ? x.message || (x.stack ?? '') : String(x))).join(' | ').slice(0, 1500) });
      // Tela que quebrou derruba o React inteiro: o próximo caso começa com o sistema aberto do zero.
      vi.resetModules();
      consultas.clear();
      aberto = false;
    }
  }
  desligar();
  expect(true).toBe(true);
}, 600_000);
