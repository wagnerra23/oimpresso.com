/**
 * Peças comuns das telas de rua da Comunicação Visual (US-COMVIS-040 a 043): chamada à API com a recusa visível, fila
 * de fotos sem internet, datas do servidor e o botão de foto.
 */
import { useCallback, useEffect, useState, type ReactNode } from 'react';
import { router } from '@inertiajs/react';
import { Camera, MapPin, Phone } from 'lucide-react';

import { Alert, AlertDescription } from '@/Components/ui/alert';
import { Label } from '@/Components/ui/label';
import { Stack } from '@/Components/layout';

export const API = '/comunicacao-visual/api';
export const brl = (n: number) => n.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
export const ate3Casas = (n: number) => n.toLocaleString('pt-BR', { maximumFractionDigits: 3 });
/** "4,50" ou "4.50" digitado no celular. */
export const medidaDigitada = (v: string) => Number(v.trim().replace(/\.(?=\d{3}(\D|$))/g, '').replace(',', '.'));
// Data e hora saem do texto do servidor, sem converter para o fuso do navegador (mesma regra da Agenda).
export const dia = (iso: string | null) => (iso ? `${iso.slice(8, 10)}/${iso.slice(5, 7)}/${iso.slice(0, 4)}` : '');
export const ddmm = (iso: string) => `${iso.slice(8, 10)}/${iso.slice(5, 7)}`;
export const hora = (iso: string | null) => (iso ? iso.slice(11, 16) : '');
export const somaDias = (iso: string, n: number) => {
  const d = new Date(`${iso}T12:00:00Z`);
  d.setUTCDate(d.getUTCDate() + n);
  return d.toISOString().slice(0, 10);
};

export class SemConexao extends Error {}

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
  if (r.status < 200 || r.status > 299) throw new Error(typeof d?.message === 'string' && d.message ? d.message : `Não deu certo (erro ${r.status}).`);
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

export function Recusa({ erro }: { erro: string | null }) {
  return erro ? <Alert variant="destructive" role="alert" data-contract="recusa"><AlertDescription>{erro}</AlertDescription></Alert> : null;
}

export function Campo({ id, rotulo, children }: { id: string; rotulo: string; children: ReactNode }) {
  return <Stack gap={1}><Label htmlFor={id}>{rotulo}</Label>{children}</Stack>;
}

/** Endereço com mapa e telefone com discagem. */
export function ComoChegar({ endereco, telefone }: { endereco: string | null; telefone: string | null }) {
  const link = 'inline-flex min-h-9 items-center gap-1 text-sm text-primary underline-offset-2 hover:underline';
  return (
    <Stack gap={0}>
      {endereco && <span className="text-sm text-muted-foreground">{endereco}</span>}
      {endereco && <a className={link} href={`https://maps.google.com/?q=${encodeURIComponent(endereco)}`} target="_blank" rel="noreferrer"><MapPin size={14} aria-hidden /> Abrir no mapa</a>}
      {telefone && <a className={link} href={`tel:${telefone.replace(/[^\d+]/g, '')}`}><Phone size={14} aria-hidden /> Ligar para {telefone}</a>}
    </Stack>
  );
}

export function BotaoDeFoto({ rotulo, onEscolher, ocupado }: { rotulo: string; onEscolher: (f: File) => void; ocupado: boolean }) {
  return (
    <label className="inline-flex h-10 w-fit cursor-pointer items-center gap-1.5 rounded-md border border-border px-3 text-sm has-[:disabled]:opacity-50">
      <Camera size={15} aria-hidden /> {rotulo}
      <input type="file" accept="image/*" capture="environment" className="sr-only" aria-label={rotulo} disabled={ocupado}
        onChange={(e) => { const f = e.target.files?.[0]; e.target.value = ''; if (f) onEscolher(f); }} />
    </label>
  );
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
 * Manda a foto ou a assinatura; sem rede, guarda no aparelho e manda sozinha quando a internet voltar. O que o servidor
 * recusou sai da fila e aparece como recusa: tentar de novo não mudaria a resposta.
 */
export function useFila(deposito: Deposito | null, aoEnviar: () => void) {
  const [esperando, setEsperando] = useState<string[]>([]);
  const [recusa, setRecusa] = useState<string | null>(null);

  const esvaziar = useCallback(async () => {
    if (!deposito) return;
    let mandou = false;
    for (const p of await deposito.ler()) {
      try {
        await chamar('POST', p.url, montar(p.corpo));
        mandou = true;
      } catch (e) {
        if (e instanceof SemConexao) break;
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
      if (!(e instanceof SemConexao) || !deposito) throw e;
      await deposito.guardar({ url, corpo, oQue });
      setEsperando((await deposito.ler()).map((p) => p.oQue));
      return 'guardado' as const;
    }
  }, [deposito, aoEnviar]);

  return { enviar, esperando, recusa, esvaziar };
}

export function AvisoDaFila({ esperando, recusa }: { esperando: string[]; recusa: string | null }) {
  return (
    <>
      {esperando.length > 0 && (
        <Alert role="status" data-contract="fila"><AlertDescription>
          Sem internet: {esperando.length === 1 ? '1 item guardado' : `${esperando.length} itens guardados`} neste aparelho ({esperando.join(', ')}). Sobe sozinho quando a conexão voltar.
        </AlertDescription></Alert>
      )}
      <Recusa erro={recusa} />
    </>
  );
}
