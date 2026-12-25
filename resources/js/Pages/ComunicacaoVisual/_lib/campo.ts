/**
 * O que as telas de rua da Comunicação Visual usam por baixo (US-COMVIS-062 a 065): chamada à API com a recusa visível, fila de
 * fotos sem internet, datas do servidor e os nomes dos estados. As peças visuais ficam em `_components/campo.tsx`.
 */
import { useCallback, useEffect, useState } from 'react';
import { router } from '@inertiajs/react';

export const API = '/comunicacao-visual/api';
export const brl = (n: number) => n.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
export const ate3Casas = (n: number) => n.toLocaleString('pt-BR', { maximumFractionDigits: 3 });
/** "4,50" ou "4.50" digitado no celular. "1.200" é mil e duzentos, como na nota; "0.125" é doze centímetros e meio. */
export const medidaDigitada = (v: string) => Number((/^0?\./.test(v.trim()) ? v.trim() : v.trim().replace(/\.(?=\d{3}(\D|$))/g, '')).replace(',', '.'));
// Data e hora saem do texto do servidor, sem converter para o fuso do navegador (mesma regra da Agenda).
export const dataDoIso = (iso: string | null) => (iso ? `${iso.slice(8, 10)}/${iso.slice(5, 7)}/${iso.slice(0, 4)}` : '');
export const ddmm = (iso: string) => `${iso.slice(8, 10)}/${iso.slice(5, 7)}`;
export const hora = (iso: string | null) => (iso ? iso.slice(11, 16) : '');
export const somaDias = (iso: string, n: number) => {
  const d = new Date(`${iso}T12:00:00Z`);
  d.setUTCDate(d.getUTCDate() + n);
  return d.toISOString().slice(0, 10);
};

export class SemConexao extends Error {}
/** A API respondeu que não. Guarda o código para a fila saber se a recusa é da foto ou do momento. */
export class Recusado extends Error {
  constructor(mensagem: string, readonly status: number) { super(mensagem); }
}
/** Sessão vencida, limite de envios ou servidor com problema: a foto está boa e passa depois. 404 e 422 são resposta final. */
const PASSAGEIRO = (e: unknown) => e instanceof SemConexao || (e instanceof Recusado && ([401, 403, 408, 409, 419, 425, 429].includes(e.status) || e.status >= 500));
const SESSAO = (e: unknown) => e instanceof Recusado && (e.status === 401 || e.status === 419);

const cabecalho = (json: boolean) => ({
  Accept: 'application/json',
  'X-Requested-With': 'XMLHttpRequest',
  'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '',
  ...(json ? { 'Content-Type': 'application/json' } : {}),
});

/** Chama a API. Recusa vira Error com a mensagem dela; sem rede vira SemConexao. */
export async function chamar<T = Record<string, unknown>>(metodo: string, url: string, corpo?: Record<string, unknown> | FormData): Promise<T> {
  const form = corpo instanceof FormData;
  let r: Response;
  try {
    r = await fetch(url, { method: metodo, credentials: 'same-origin', headers: cabecalho(!form), body: corpo === undefined ? undefined : form ? corpo : JSON.stringify(corpo) });
  } catch {
    throw new SemConexao('Sem conexão. Tente de novo quando a internet voltar.');
  }
  const d = await r.json().catch(() => ({}));
  if (r.status === 401 || r.status === 419) throw new Recusado('Sua sessão venceu. Entre de novo.', r.status);
  if (r.status < 200 || r.status > 299) throw new Recusado((Object.values(d?.errors ?? {})[0] as string[] | undefined)?.[0] ?? (typeof d?.message === 'string' && d.message ? d.message : `Não deu certo (erro ${r.status}).`), r.status);
  return d as T;
}

/** Uma ação por vez, com a recusa na tela e as props recarregadas no fim. */
export function useAcao(recarregar?: string[]) {
  const [ocupado, setOcupado] = useState(false);
  const [erro, setErro] = useState<string | null>(null);
  async function agir(f: () => Promise<unknown>): Promise<boolean> {
    setOcupado(true);
    setErro(null);
    try {
      await f();
      router.reload(recarregar ? { only: recarregar } : undefined);
      return true;
    } catch (e) {
      setErro(e instanceof Error ? e.message : 'Não deu certo. Tente de novo.');
      return false;
    } finally {
      setOcupado(false);
    }
  }
  return { ocupado, erro, agir, setErro };
}

/** Situação da visita: nome na tela e cor. */
export const ESTADO: Record<string, [string, 'info' | 'warning' | 'success' | 'neutral']> = {
  agendada: ['Agendada', 'info'], ausente: ['Cliente ausente', 'warning'], feita: ['Feita', 'success'], cancelada: ['Cancelada', 'neutral'],
};
export const TREINO: Record<string, string> = { altura: 'Altura (NR-35)', eletrica: 'Elétrica (NR-10)' };

/** O edital diz "placa de porta" ou "saída de emergência"; a pessoa muda depois, se não for. */
export function tipoPelaDescricao(d: string): string {
  const t = d.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
  return ([[/sanit|banheiro|lavabo|wc/, 'sanitario'], [/fuga|emergencia|saida|extintor/, 'rota_de_fuga'], [/porta|sala/, 'porta'], [/totem/, 'totem'], [/fachada|letreiro/, 'fachada']] as const).find(([r]) => r.test(t))?.[1] ?? 'direcional';
}

// ── Fila sem internet (UC-CVRUA-14) ───────────────────────────────────────────────────────────────────────────────

/** Formulário (com foto) ou um objeto, que vai em JSON. */
export type CorpoDaFila = [string, string | File][] | Record<string, unknown>;
export interface Pendente { chave: number; url: string; corpo: CorpoDaFila; oQue: string }

function montar(corpo: CorpoDaFila): FormData | Record<string, unknown> {
  if (!Array.isArray(corpo)) return corpo;
  const f = new FormData();
  corpo.forEach(([k, v]) => f.append(k, v));
  return f;
}

/** Onde a fila mora. No navegador é o IndexedDB, que guarda a foto inteira e sobrevive a fechar a página. */
export interface Deposito { ler: () => Promise<Pendente[]>; guardar: (p: Omit<Pendente, 'chave'>) => Promise<void>; tirar: (chave: number) => Promise<void> }

export function depositoDoNavegador(): Deposito | null {
  if (typeof indexedDB === 'undefined') return null;
  const abrir = () => new Promise<IDBDatabase>((ok, falha) => {
    const r = indexedDB.open('comvis-campo', 1);
    r.onupgradeneeded = () => r.result.createObjectStore('fila', { keyPath: 'chave', autoIncrement: true });
    r.onsuccess = () => ok(r.result);
    r.onerror = () => falha(r.error);
  });
  const usar = async <T,>(modo: IDBTransactionMode, f: (s: IDBObjectStore) => IDBRequest<T>) => {
    const db = await abrir();
    return new Promise<T>((ok, falha) => {
      const r = f(db.transaction('fila', modo).objectStore('fila'));
      r.onsuccess = () => { ok(r.result); db.close(); };
      r.onerror = () => { falha(r.error); db.close(); };
    });
  };
  return {
    ler: () => usar('readonly', (s) => s.getAll() as IDBRequest<Pendente[]>),
    guardar: async (p) => { await usar('readwrite', (s) => s.add(p)); },
    tirar: async (chave) => { await usar('readwrite', (s) => s.delete(chave)); },
  };
}

/**
 * Manda a foto ou a assinatura. Sem rede, com a sessão vencida ou com o servidor fora do ar, guarda no aparelho e manda
 * depois: quando a internet volta, ao abrir a tela de novo ou no botão. Só sai da fila o que foi recebido ou o que o
 * servidor recusou de vez (404 e 422), que aparece como recusa: tentar de novo não mudaria a resposta.
 */
export function useFila(deposito: Deposito | null, aoEnviar: () => void) {
  const [esperando, setEsperando] = useState<string[]>([]);
  const [recusa, setRecusa] = useState<string | null>(null);
  const [sessaoVenceu, setSessaoVenceu] = useState(false);

  const esvaziar = useCallback(async () => {
    if (!deposito) return;
    let mandou = false;
    for (const p of await deposito.ler()) {
      try {
        await chamar('POST', p.url, montar(p.corpo));
        mandou = true;
        setSessaoVenceu(false);
      } catch (e) {
        if (e instanceof Recusado && e.status === 403) { // sem permissão agora: guarda e segue com os outros
          setRecusa(`${p.oQue}: ${e.message}`);
          continue;
        }
        if (PASSAGEIRO(e)) {
          setSessaoVenceu(SESSAO(e));
          break;
        }
        setRecusa(`${p.oQue}: ${e instanceof Error ? e.message : 'recusado'}`);
      }
      await deposito.tirar(p.chave);
    }
    setEsperando((await deposito.ler()).map((p) => p.oQue));
    if (mandou) aoEnviar();
  }, [deposito, aoEnviar]);

  useEffect(() => {
    void esvaziar();
    const f = () => void esvaziar();
    window.addEventListener('online', f);
    return () => window.removeEventListener('online', f);
  }, [esvaziar]);

  const enviar = useCallback(async (url: string, corpo: CorpoDaFila, oQue: string) => {
    try {
      await chamar('POST', url, montar(corpo));
      aoEnviar();
      return 'enviado' as const;
    } catch (e) {
      if (!PASSAGEIRO(e) || !deposito) throw e;
      setSessaoVenceu(SESSAO(e));
      await deposito.guardar({ url, corpo, oQue });
      setEsperando((await deposito.ler()).map((p) => p.oQue));
      return 'guardado' as const;
    }
  }, [deposito, aoEnviar]);

  return { enviar, esperando, recusa, sessaoVenceu, esvaziar };
}
