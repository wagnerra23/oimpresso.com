// O "navegador": cada pedido que a tela faz (Inertia, fetch ou axios) vai por um soquete ao Pest, que o passa ao Laravel
// dentro da mesma transação do teste, e a resposta volta para a tela. Nada aqui finge servidor.
import { connect, type Socket } from 'node:net';

export type Resposta = { status: number; url: string; cabecalhos: Record<string, string>; corpo: string };
type Campo = [string, string] | [string, { nome: string; tipo: string; base64: string }];

let soquete: Socket;
let sobra = '';
let numero = 0;
const esperando = new Map<number, (r: Resposta) => void>();
const ordens: string[] = [];
let quemEspera: ((o: string) => void) | null = null;
export const situacao = { voando: 0 };

export function ligar(porta: number): Promise<void> {
  return new Promise((ok, erro) => {
    soquete = connect(porta, '127.0.0.1', () => ok());
    soquete.setEncoding('utf8');
    soquete.on('error', erro);
    soquete.on('data', (pedaco: string) => {
      const linhas = (sobra + pedaco).split('\n');
      sobra = linhas.pop() ?? '';
      for (const l of linhas) {
        const m = JSON.parse(l) as { n?: number; resposta?: Resposta; ordem?: string };
        if (m.n !== undefined && m.resposta) {
          esperando.get(m.n)?.(m.resposta);
          esperando.delete(m.n);
        } else if (quemEspera) {
          quemEspera(l);
          quemEspera = null;
        } else ordens.push(l);
      }
    });
    soquete.on('close', () => { quemEspera?.('{"ordem":"sair"}'); });
  });
}

export const proximaOrdem = (): Promise<string> => new Promise((ok) => {
  const o = ordens.shift();
  if (o) ok(o); else quemEspera = ok;
});
export const dizer = (m: object) => { soquete.write(`${JSON.stringify(m)}\n`); };
export const desligar = () => { soquete.end(); };

const emBase64 = (b: Blob) => new Promise<string>((ok) => {
  const leitor = new FileReader();
  leitor.onload = () => ok(String(leitor.result).replace(/^[^,]*,/, ''));
  leitor.readAsDataURL(b);
});

export async function pedir(metodo: string, url: string, cabecalhos: Record<string, string>, corpo: unknown): Promise<Resposta> {
  situacao.voando++;
  try {
    let texto: string | null = null;
    let campos: Campo[] | null = null;
    if (corpo instanceof FormData) {
      campos = [];
      for (const [k, v] of corpo.entries()) {
        campos.push(typeof v === 'string' ? [k, v] : [k, { nome: v.name, tipo: v.type, base64: await emBase64(v) }]);
      }
    } else if (corpo instanceof URLSearchParams) {
      campos = [...corpo.entries()];
    } else if (corpo !== null && corpo !== undefined) texto = String(corpo);
    const n = ++numero;
    const volta = new Promise<Resposta>((ok) => { esperando.set(n, ok); });
    dizer({ n, metodo: metodo.toUpperCase(), url: new URL(url, window.location.href).href, cabecalhos, texto, campos });
    return await volta;
  } finally {
    situacao.voando--;
  }
}

class PedidoDaTela extends EventTarget {
  static readonly DONE = 4;
  readyState = 0; status = 0; statusText = ''; responseText = ''; response: unknown = ''; responseURL = ''; responseType = '';
  timeout = 0; withCredentials = false;
  upload = new EventTarget();
  onload: ((e: Event) => void) | null = null;
  onloadend: ((e: Event) => void) | null = null;
  onerror: ((e: Event) => void) | null = null;
  onabort: ((e: Event) => void) | null = null;
  onreadystatechange: ((e: Event) => void) | null = null;
  ontimeout: ((e: Event) => void) | null = null;
  private metodo = 'GET'; private url = ''; private enviados: Record<string, string> = {}; private recebidos: Record<string, string> = {}; private parado = false;

  open(metodo: string, url: string) { this.metodo = metodo; this.url = String(url); this.readyState = 1; }
  setRequestHeader(k: string, v: string) { this.enviados[k] = String(v); }
  getAllResponseHeaders() { return Object.entries(this.recebidos).map(([k, v]) => `${k}: ${v}`).join('\r\n'); }
  getResponseHeader(k: string) { return this.recebidos[k.toLowerCase()] ?? null; }
  abort() { if (this.readyState < 4) { this.parado = true; this.avisar('abort'); } }
  send(corpo?: unknown) {
    void pedir(this.metodo, this.url, this.enviados, corpo).then((r) => {
      if (this.parado) return;
      Object.assign(this, { status: r.status, responseText: r.corpo, responseURL: r.url, readyState: 4 });
      this.response = this.responseType === 'json' ? JSON.parse(r.corpo) : r.corpo;
      this.recebidos = r.cabecalhos;
      for (const e of ['readystatechange', 'load', 'loadend']) this.avisar(e);
    });
  }
  private avisar(nome: string) {
    const e = new Event(nome);
    (this as unknown as Record<string, ((e: Event) => void) | null>)[`on${nome}`]?.(e);
    this.dispatchEvent(e);
  }
}

/** Troca só o transporte. O Inertia, os formulários e os componentes são os de produção. */
export function ligarNaTela() {
  globalThis.XMLHttpRequest = PedidoDaTela as unknown as typeof XMLHttpRequest;
  globalThis.fetch = (async (alvo: RequestInfo | URL, o: RequestInit = {}) => {
    const r = await pedir(o.method ?? 'GET', String(alvo), Object.fromEntries(new Headers(o.headers).entries()), o.body);
    return new Response([204, 304].includes(r.status) ? null : r.corpo, { status: r.status, headers: r.cabecalhos });
  }) as typeof fetch;
}
