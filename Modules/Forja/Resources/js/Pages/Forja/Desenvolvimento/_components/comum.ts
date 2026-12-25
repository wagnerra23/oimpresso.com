// O que as telas da empresa de software dividem: nomes que a pessoa lê, datas e a conversa com o servidor.
import { useCallback, useState } from 'react';
import { router } from '@inertiajs/react';
import { toast } from 'sonner';
import { falar } from '@/Lib/chamados';

export interface Pessoa { usuario: string; nome: string }
export interface Empresa { id: number; nome: string }
export interface Pode { fazer: boolean; decidir: boolean; publicar: boolean; dono: boolean }
export interface Opcao { value: string; label: string }

export const SITUACAO: Record<string, string> = {
  backlog: 'Na fila', todo: 'A fazer', doing: 'Fazendo', review: 'Em conferência', blocked: 'Parada', done: 'Pronta', cancelled: 'Cancelada', pending_approval: 'Espera decisão',
};
export const TOM_DA_SITUACAO: Record<string, 'neutral' | 'info' | 'warning' | 'success' | 'danger'> = {
  backlog: 'neutral', todo: 'neutral', doing: 'info', review: 'info', blocked: 'warning', done: 'success', cancelled: 'neutral', pending_approval: 'warning',
};
export const PRIORIDADES: Opcao[] = [{ value: 'p0', label: 'Urgente' }, { value: 'p1', label: 'Alta' }, { value: 'p2', label: 'Normal' }, { value: 'p3', label: 'Baixa' }];
export const TIPOS: Opcao[] = [{ value: 'bug', label: 'Defeito' }, { value: 'task', label: 'Função nova' }, { value: 'chore', label: 'Manutenção por dentro' }];
export const GRAVIDADES: Opcao[] = [{ value: '4', label: 'Impede de trabalhar' }, { value: '3', label: 'Atrapalha muito' }, { value: '2', label: 'Atrapalha' }, { value: '1', label: 'Pouco' }];
export const nomeDe = (lista: Opcao[], valor: unknown): string => lista.find((o) => o.value === String(valor))?.label ?? '';

/** Data do servidor (`2027-03-17` ou com hora) como a pessoa lê. Sem fuso: o dia é o que está escrito. */
export const dia = (d: string | null | undefined): string => (d ? d.slice(0, 10).split('-').reverse().join('/') : '');
export const diaEHora = (d: string | null | undefined): string => (d ? `${dia(d)} às ${d.slice(11, 16)}` : '');
export const horas = (minutos: number): string => {
  const [h, m] = [Math.floor(Math.abs(minutos) / 60), Math.round(Math.abs(minutos) % 60)];
  return `${minutos < 0 ? '−' : ''}${h} h${m ? ` ${m} min` : ''}`;
};
/** "1:30", "1,5" ou "90min" em minutos; nulo quando não dá para entender. */
export function lerHoras(texto: string): number | null {
  const t = texto.trim().toLowerCase();
  const relogio = /^(\d{1,3})\s*[:h]\s*(\d{1,2})?\s*(?:m|min)?$/.exec(t);
  if (relogio) return Number(relogio[2] ?? 0) < 60 ? Number(relogio[1]) * 60 + Number(relogio[2] ?? 0) : null;
  const minutos = /^(\d{1,4})\s*(?:m|min)$/.exec(t);
  if (minutos) return Number(minutos[1]);
  const decimal = /^(\d{1,3})(?:[.,](\d{1,2}))?$/.exec(t);
  return decimal ? Math.round(Number(`${decimal[1]}.${decimal[2] ?? 0}`) * 60) : null;
}
export const numero = (n: number | null | undefined, casas = 1): string => (n === null || n === undefined ? '—' : n.toLocaleString('pt-BR', { maximumFractionDigits: casas }));
export const plural = (n: number, um: string, varios: string): string => `${n.toLocaleString('pt-BR')} ${n === 1 ? um : varios}`;

const PROBLEMAS = { 403: 'Só o dono pode fazer isso.', 404: 'Isto não existe mais, ou a função foi desligada.', 413: 'O arquivo é grande demais.' };

type Corpo = Record<string, unknown> | FormData;

/** Envia, mostra a frase do servidor e atualiza só o que mudou. Devolve os dados, ou nulo quando não deu. */
export function useAcao(recarregar: string[] = ['dados']) {
  const [indo, setIndo] = useState(false);
  const chave = recarregar.join();
  const agir = useCallback(async <T = unknown>(url: string, corpo: Corpo = {}, quieto = false): Promise<{ dados: T | null; erro: string | null }> => {
    setIndo(true);
    const r = await falar<T>(url, corpo, undefined, PROBLEMAS);
    setIndo(false);
    if (!r.ok) {
      if (!quieto) toast.error(r.msg);
      return { dados: null, erro: r.msg };
    }
    if (r.msg) toast.success(r.msg);
    if (chave) router.reload({ only: chave.split(',') });
    return { dados: r.dados, erro: null };
  }, [chave]);
  const apagar = useCallback((url: string) => agir(url, { _method: 'DELETE' }), [agir]);
  return { agir, apagar, indo };
}
