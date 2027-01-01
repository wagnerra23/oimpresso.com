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
  /** Quando a equipe perguntou ou respondeu por último. */
  respondido_em?: string | null;
  situacao: 'recebido' | 'resolvendo' | 'pergunta' | 'fim';
  /** Como terminou, já com o nome que a pessoa lê. */
  fim: string | null;
  bom: boolean;
  resposta: string | null;
  nova: boolean;
  pode_voltar: boolean;
  conversa: Array<{ equipe: boolean; texto: string }>;
  fotos: string[];
  /** Prazo prometido, só com a função ligada para a empresa (US-FORJA-030). */
  prazo?: string | null;
  /** Tarefa pronta que a pessoa pode avaliar, e a nota que ela já deu. */
  avaliar?: string | null;
  nota?: number | null;
  /** A mudança pedida já saiu nas Novidades que esta pessoa lê. */
  na_novidade?: boolean;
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
    const json = (await r.json().catch(() => null)) as (T & { msg?: string; message?: string; errors?: Record<string, string[]> }) | null;
    const erro = json?.errors && Object.values(json.errors)[0]?.[0];
    return {
      ok: r.ok && json !== null,
      // O limite de IA e o de pedidos dizem por que pararam e quando voltam.
      msg: erro || json?.msg || (r.status === 429 && json?.message) || (r.ok && json ? '' : (problemas[r.status] ?? PROBLEMAS[r.status] ?? 'Não foi possível enviar agora.')),
      dados: r.ok ? json : null,
    };
  } catch {
    return { ok: false, msg: 'Sem conexão.', dados: null };
  }
}

/** Pede a janela de relatar em qualquer tela do sistema. */
export type AbaRelatar = 'novo' | 'meus' | 'novidades' | 'plano';
export const abrirRelatar = (aba: AbaRelatar) => window.dispatchEvent(new CustomEvent('oi:relatar', { detail: aba }));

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

/** Item do menu com todos os endereços que ele cobre. */
export interface ItemComEnderecos { label: string; href?: string; ghosts?: Array<{ href: string }>; children?: Array<{ href?: string }> }

const caminho = (href?: string) => (href && !/^\/?#/.test(href) ? new URL(href, window.location.origin).pathname.replace(/\/+$/, '') : '');

/** Endereços do menu que o servidor leva para outro: a tela abre no novo. */
const LEVA_PARA: Record<string, string> = { '/contacts': '/cliente' };

/** Atalho com filtro (`/cliente?type=supplier`) só é dono da tela quando ela está com aquele filtro. */
const comOFiltro = (href: string | undefined, busca: string) => {
  const atual = new URLSearchParams(busca);
  return [...new URL(href ?? '', window.location.origin).searchParams].every(([k, v]) => atual.get(k) === v);
};

/** O item do menu dono da tela: o endereço mais específico que contém o atual. */
export function moduloDaTela(menu: ItemComEnderecos[], atual: string, busca = ''): string | null {
  let melhor = { tamanho: 0, label: null as string | null };
  for (const item of menu) {
    for (const [i, href] of [item.href, ...(item.ghosts ?? []).map((g) => g.href), ...(item.children ?? []).map((c) => c.href)].entries()) {
      const c = LEVA_PARA[caminho(href)] ?? caminho(href);
      // Atalho com outro filtro perde o empate, mas ainda serve quando é o único com esse endereço.
      const tamanho = c.length - (i > 0 && !comOFiltro(href, busca) ? 0.5 : 0);
      if (tamanho > melhor.tamanho && (atual === c || atual.startsWith(`${c}/`))) melhor = { tamanho, label: item.label };
    }
  }
  return melhor.label?.slice(0, 40) ?? null;
}
