import { mkdirSync, writeFileSync } from 'node:fs';
import type { Locator, Page } from '@playwright/test';
// Régua da nota: fonte ÚNICA no script da série histórica (a catraca e o resumo usam a mesma função).
import { calcularNota } from '../../scripts/governance/usabilidade-historico.mjs';

/**
 * Medidor de usabilidade por TAREFA (relatório, não gate).
 *
 * Conta o que o usuário faz para concluir uma tarefa real: cliques, campos digitados, caracteres,
 * telas (mudança de caminho da URL, inclusive visita Inertia), erros de console e tempo. Cada ação
 * do teste passa por aqui, então a contagem é exata — o teste age como o usuário, sem atalho de URL
 * além da entrada do módulo (o que fugir disso é registrado em `contornos`).
 *
 * Tempo humano: estimativa pelo modelo KLM (Card, Moran & Newell, 1980; tempos de operador
 * revisados por Kieras): clique = P 1,1 s + B 0,1 s; cada campo = M 1,35 s (decidir/localizar);
 * cada caractere = K 0,28 s (digitador médio); cada tela nova = M 1,35 s (reorientação).
 * O tempo de máquina (do 1º passo ao fim) é medido de verdade e entra separado.
 *
 * Achado × defeito: `achado()` é informação (não desconta); `defeito()` é atrito que a régua desconta
 * (0,5 cada — campo que recusa entrada pt-BR, fluxo que perde contexto, botão sem ação…). Ambos só
 * com o que foi LIDO da tela nesta execução, nunca frase fixa.
 *
 * Trabalho que se perde entre telas (desde 2026-12-21, jornadas T18+): três medidas novas, todas
 * LIDAS da tela e só usadas pelas tarefas que as chamam (as T1–T17 não mudam de nota por isso):
 *  - `lembrar(chave, alvo)` guarda o que o sistema MOSTROU (lido do DOM); se depois a tarefa precisa
 *    digitar esse mesmo dado em outro campo, `digitar`/`teclar` registram REDIGITAÇÃO (defeito);
 *  - `conferirContexto(descricao, alvo)` verifica, ao chegar numa tela, se o registro de origem veio
 *    junto (visível na tela); se não veio, registra CONTEXTO PERDIDO (defeito);
 *  - `voltas` conta navegações de volta a uma tela já visitada (A → B → A), lidas da URL. É métrica,
 *    não desconto: voltar pode ser o caminho certo; o defeito, quando houver, vem com o motivo lido.
 *
 * Saída: test-results/usabilidade-tarefas/<id>.json + linha `USABILIDADE_TAREFA {json}` no log, já com
 * `nota` (calcularNota de scripts/governance/usabilidade-historico.mjs).
 */
export type Passo = { nome: string; ok: boolean; ms: number };

export class Medidor {
  readonly id: string;
  readonly titulo: string;
  private readonly page: Page;
  cliques = 0;
  teclas = 0;
  caracteres = 0;
  campos = new Set<string>();
  telas: string[] = [];
  contornos: string[] = [];
  achados: string[] = [];
  defeitos: string[] = [];
  redigitacoes: string[] = [];
  contextosPerdidos: string[] = [];
  voltas: string[] = [];
  private lembrados = new Map<string, { valor: string; tela: string }>();
  private errosLidos: { texto: string; onde: string }[] = [];
  /** URL de cada 409 com `X-Inertia-Location`: o servidor mandando abrir outra tela, não um erro. */
  private trocasDeTela: string[] = [];
  passos: Passo[] = [];
  travouEm: string | null = null;
  erro: string | null = null;
  diagnostico: unknown = null;
  concluiu = false;
  private t0 = 0;
  private ultimoCaminho = '';

  constructor(page: Page, id: string, titulo: string) {
    this.page = page;
    this.id = id;
    this.titulo = titulo;
    page.on('console', (m) => {
      if (m.type() !== 'error') return;
      // "Failed to load resource" não diz QUAL recurso: o endereço vem em location().url.
      // Sem ele o 404 da reimpressão (T6) ficou anônimo e só dava para deduzir a causa.
      const onde = m.text().startsWith('Failed to load resource') ? m.location().url : '';
      this.errosLidos.push({ texto: m.text(), onde });
    });
    page.on('response', (r) => {
      if (r.status() === 409 && r.headers()['x-inertia-location']) this.trocasDeTela.push(r.url());
    });
    page.on('pageerror', (e) => this.errosLidos.push({ texto: `pageerror: ${String(e.message)}`, onde: '' }));
    page.on('framenavigated', (f) => {
      if (f !== page.mainFrame() || this.t0 === 0) return;
      const caminho = new URL(f.url()).pathname;
      if (caminho !== this.ultimoCaminho) {
        if (this.telas.slice(0, -1).includes(caminho)) this.voltas.push(`${this.ultimoCaminho} → ${caminho}`);
        this.ultimoCaminho = caminho;
        this.telas.push(caminho);
      }
    });
  }

  /**
   * Erros de console, sem o 409 do `Inertia::location` (ex.: `/purchases` abre `/compras`), que o
   * navegador escreve como falha. Cada troca de tela abate UM 409 da mesma URL: o 409 de recusa
   * (gravação em andamento, por exemplo) continua contando. O par é feito aqui, no fim, porque a
   * ordem entre a resposta e a linha do console não é garantida.
   */
  get errosConsole(): string[] {
    const trocas = [...this.trocasDeTela];
    return this.errosLidos
      .filter(({ texto, onde }) => {
        const i = /status of 409\b/.test(texto) ? trocas.indexOf(onde) : -1;
        if (i >= 0) trocas.splice(i, 1);
        return i < 0;
      })
      .map(({ texto, onde }) => `${texto.slice(0, 240)}${onde ? ` — ${onde.slice(0, 200)}` : ''}`);
  }

  /** Começa a contar (depois do login e da entrada do módulo — a entrada conta como tela 1). */
  iniciar(): void {
    this.t0 = Date.now();
    this.ultimoCaminho = new URL(this.page.url()).pathname;
    this.telas.push(this.ultimoCaminho);
  }

  async clicar(alvo: Locator, timeout = 15_000): Promise<void> {
    await alvo.click({ timeout });
    this.cliques++;
  }

  async digitar(alvo: Locator, campo: string, texto: string, timeout = 15_000): Promise<void> {
    await alvo.fill(texto, { timeout });
    this.campos.add(campo);
    this.caracteres += texto.length;
    this.checarRedigitacao(campo, texto);
  }

  /** Arrastar um card até outra coluna (um gesto = 1 clique na contagem). */
  async arrastar(origem: Locator, destino: Locator, timeout = 15_000): Promise<void> {
    await origem.dragTo(destino, { timeout });
    this.cliques++;
  }

  /**
   * Guarda um dado que o sistema MOSTROU nesta tarefa (texto do alvo, lido agora). Se a tarefa precisar
   * digitá-lo de novo noutro campo, é redigitação. Devolve o texto lido.
   */
  async lembrar(chave: string, alvo: Locator): Promise<string> {
    const valor = normalizar(await alvo.innerText({ timeout: 15_000 }));
    if (valor) this.lembrados.set(chave, { valor, tela: new URL(this.page.url()).pathname });
    return valor;
  }

  /**
   * Ao chegar numa tela: o registro de origem veio junto? `alvo` é o que deveria estar à vista (o nome
   * do cliente, o número da OS…). Se não está, é contexto perdido (defeito). Devolve se veio.
   */
  async conferirContexto(descricao: string, alvo: Locator, timeout = 8_000): Promise<boolean> {
    const veio = await alvo.first().waitFor({ state: 'visible', timeout }).then(() => true, () => false);
    if (!veio) {
      const texto = `contexto perdido em ${new URL(this.page.url()).pathname}: ${descricao}`;
      this.contextosPerdidos.push(texto);
      this.defeitos.push(texto);
    }
    return veio;
  }

  /** Contexto perdido que a tarefa LEU de outro jeito (valor de um campo, filtro da lista). */
  contextoPerdido(descricao: string): void {
    const texto = `contexto perdido em ${new URL(this.page.url()).pathname}: ${descricao}`;
    this.contextosPerdidos.push(texto);
    this.defeitos.push(texto);
  }

  private checarRedigitacao(campo: string, texto: string): void {
    const digitado = normalizar(texto);
    if (digitado.length < 3) return;
    for (const [chave, { valor, tela }] of this.lembrados) {
      if (valor.includes(digitado) || digitado.includes(valor)) {
        const t = `redigitação: "${campo}" recebeu ${chave}, que o sistema já mostrou em ${tela}`;
        this.redigitacoes.push(t);
        this.defeitos.push(t);
        return;
      }
    }
  }

  /** Digita tecla a tecla, como gente (buscas com debounce não reagem a `fill` de uma vez). */
  async teclar(alvo: Locator, campo: string, texto: string): Promise<void> {
    await alvo.click();
    await alvo.pressSequentially(texto, { delay: 40 });
    this.campos.add(campo);
    this.caracteres += texto.length;
    this.checarRedigitacao(campo, texto);
  }

  async tecla(tecla: string): Promise<void> {
    await this.page.keyboard.press(tecla);
    this.teclas++;
  }

  /** Navegação por URL que o usuário não faria (sem caminho na tela) — conta como contorno e como 1 clique. */
  async contorno(url: string, motivo: string): Promise<void> {
    this.contornos.push(`${url} — ${motivo}`);
    this.cliques++;
    await this.page.goto(url);
    await this.page.waitForLoadState('networkidle').catch(() => {});
  }

  achado(texto: string): void {
    this.achados.push(texto);
  }

  /** Atrito que a régua desconta (0,5). Use só para o que a tela mostrou nesta execução. */
  defeito(texto: string): void {
    this.defeitos.push(texto);
  }

  async passo(nome: string, fn: () => Promise<void>): Promise<void> {
    if (this.travouEm) return;
    const ini = Date.now();
    try {
      await fn();
      this.passos.push({ nome, ok: true, ms: Date.now() - ini });
    } catch (e) {
      this.passos.push({ nome, ok: false, ms: Date.now() - ini });
      this.travouEm = nome;
      this.erro = String((e as Error)?.message ?? e).split('\n').slice(0, 6).join(' | ').slice(0, 600);
      this.diagnostico = await diagnosticar(this.page).catch((d) => `diagnóstico falhou: ${String(d)}`);
    }
  }

  concluir(): void {
    if (!this.travouEm) this.concluiu = true;
  }

  relatorio(): Record<string, unknown> {
    const segundos = this.t0 ? Math.round((Date.now() - this.t0) / 100) / 10 : 0;
    const klm =
      this.cliques * 1.2 + this.campos.size * 1.35 + this.caracteres * 0.28 + this.teclas * 0.28 +
      Math.max(0, this.telas.length - 1) * 1.35;
    const errosConsole = this.errosConsole;
    const base = {
      id: this.id,
      tarefa: this.titulo,
      concluiu: this.concluiu,
      travou_em: this.travouEm,
      erro: this.erro,
      cliques: this.cliques,
      campos_digitados: this.campos.size,
      caracteres_digitados: this.caracteres,
      teclas: this.teclas,
      telas: this.telas.length,
      caminho_de_telas: this.telas,
      tempo_maquina_s: segundos,
      tempo_humano_estimado_klm_s: Math.round(klm * 10) / 10,
      erros_console: errosConsole.length,
      erros_console_amostra: errosConsole.slice(0, 5),
      contornos: this.contornos,
      achados: this.achados,
      defeitos: this.defeitos,
      redigitacoes: this.redigitacoes,
      contextos_perdidos: this.contextosPerdidos,
      voltas: this.voltas,
      passos: this.passos,
      diagnostico: this.diagnostico,
      viewport: this.page.viewportSize(),
      medido_em: new Date().toISOString(),
    };
    const { nota, meta_cliques, descontos } = calcularNota(base);
    return { ...base, nota, meta_cliques, descontos };
  }

  gravar(): Record<string, unknown> {
    const r = this.relatorio();
    mkdirSync('test-results/usabilidade-tarefas', { recursive: true });
    writeFileSync(`test-results/usabilidade-tarefas/${this.id}.json`, JSON.stringify(r, null, 2));
    console.log(`USABILIDADE_TAREFA ${JSON.stringify(r)}`);
    return r;
  }
}

/** Minúsculas, sem acento e sem espaço repetido: "Cliente UX98" e "cliente  ux98" são o mesmo dado. */
function normalizar(s: string): string {
  return s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/\s+/g, ' ').trim().toLowerCase();
}

/** O que está na tela quando a tarefa trava: url, títulos, botões e avisos visíveis. */
async function diagnosticar(page: Page): Promise<unknown> {
  return page.evaluate(() => {
    const vis = (el: Element) => {
      const r = (el as HTMLElement).getBoundingClientRect();
      const cs = getComputedStyle(el);
      return r.width > 0 && r.height > 0 && cs.visibility !== 'hidden' && cs.display !== 'none';
    };
    const txt = (el: Element) =>
      String((el as HTMLElement).getAttribute('aria-label') || (el as HTMLElement).innerText || '')
        .replace(/\s+/g, ' ')
        .trim()
        .slice(0, 60);
    const todos = (sel: string, n: number) =>
      Array.from(document.querySelectorAll(sel)).filter(vis).map(txt).filter(Boolean).slice(0, n);
    return {
      url: location.pathname + location.search,
      titulos: todos('h1,h2,h3,[role=heading]', 12),
      botoes: todos('button,[role=button],a[href]', 50),
      campos: Array.from(document.querySelectorAll('input,select,textarea'))
        .filter(vis)
        .map((e) => `${e.id || ''}|${(e as HTMLInputElement).placeholder || ''}|${e.getAttribute('aria-label') || ''}`)
        .slice(0, 30),
      avisos: todos('[role=alert],[role=status],[data-sonner-toast],.text-destructive', 10),
      dialogos: todos('[role=dialog]', 3).map((s) => s.slice(0, 60)),
    };
  });
}
