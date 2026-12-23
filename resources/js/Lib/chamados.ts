// O que o botão "Reclamar ou sugerir", a janela e o canal Chamados da Jana dividem para falar com o servidor.
// Fetch JSON, não visita Inertia: a visita recarregaria a tela de origem e poderia perder o que a
// pessoa estava digitando ali.

import { useEffect, useSyncExternalStore } from 'react';

/** Um chamado como quem relatou o vê (MeusChamadosController::paraTela). */
export interface MeuChamado {
  id: number;
  texto: string;
  tipo: string;
  tela: string | null;
  quando: string | null;
  situacao: 'recebido' | 'resolvendo' | 'pergunta' | 'fim';
  /** Como terminou, já com o nome que a pessoa lê. */
  fim: string | null;
  bom: boolean;
  resposta: string | null;
  nova: boolean;
  pode_voltar: boolean;
  conversa: Array<{ equipe: boolean; texto: string }>;
  fotos: string[];
}

export interface Resposta<T> {
  ok: boolean;
  /** Pronto para mostrar: a mensagem do servidor ou o que deu errado, em português simples. */
  msg: string;
  dados: T | null;
}

const csrf = () => (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';

const PROBLEMAS: Record<number, string> = {
  403: 'Seu usuário não pode fazer isso.',
  404: 'Este chamado não está mais disponível.',
  413: 'As fotos ficaram grandes demais. Tire uma ou escolha uma menor.',
  419: 'Sua sessão expirou. Entre de novo em outra aba e tente outra vez.',
};

/** Nunca lança: sem conexão também volta como resposta, para a tela guardar o que foi escrito. */
export async function falar<T = unknown>(url: string, corpo?: FormData | Record<string, unknown>, token?: string, problemas: Record<number, string> = {}): Promise<Resposta<T>> {
  try {
    const r = await fetch(url, {
      method: corpo ? 'POST' : 'GET',
      credentials: 'same-origin',
      headers: {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        ...(corpo ? { 'X-CSRF-TOKEN': token || csrf() } : {}),
        ...(corpo && !(corpo instanceof FormData) ? { 'Content-Type': 'application/json' } : {}),
      },
      ...(corpo ? { body: corpo instanceof FormData ? corpo : JSON.stringify(corpo) } : {}),
    });
    const json = (await r.json().catch(() => null)) as (T & { msg?: string; errors?: Record<string, string[]> }) | null;
    const erro = json?.errors && Object.values(json.errors)[0]?.[0];
    return {
      ok: r.ok && json !== null,
      msg: erro || json?.msg || (r.ok && json ? '' : (problemas[r.status] ?? PROBLEMAS[r.status] ?? 'Não foi possível enviar agora.')),
      dados: r.ok ? json : null,
    };
  } catch {
    return { ok: false, msg: 'Sem conexão.', dados: null };
  }
}

/** Pede a janela de relatar em qualquer tela do sistema. */
export const abrirRelatar = (aba: 'novo' | 'meus') => window.dispatchEvent(new CustomEvent('oi:relatar', { detail: aba }));

// Quantas novidades restam depois que a pessoa leu, até o servidor mandar o número novo na próxima tela.
let lidas: number | null = null;
const ouvintes = new Set<() => void>();
const avisar = (n: number | null) => {
  lidas = n;
  ouvintes.forEach((f) => f());
};
export const marcarNovidades = (n: number) => avisar(n);

export function useNovidades(doServidor: number): number {
  const local = useSyncExternalStore(
    (f) => { ouvintes.add(f); return () => ouvintes.delete(f); },
    () => lidas,
    () => null,
  );
  // Número novo do servidor vale mais que a conta local.
  useEffect(() => () => { lidas = null; }, [doServidor]);
  return local ?? doServidor;
}
