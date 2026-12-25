// Envio de formulário, formatação pt-BR e cópia das telas de venda e implantação (US-CRM-099 a US-CRM-113).

import { useState } from 'react';
import { router } from '@inertiajs/react';
import { toast } from 'sonner';

export interface Opcao { value: string; label: string }

export const brl = (v: number) => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
export const inteiro = (v: number) => v.toLocaleString('pt-BR');
/** 2026-12-24T14:00:00-03:00 → 24/12/2026 14:00, na hora do sistema, sem depender do fuso do navegador. */
export const dataHora = (iso: string) => {
  const m = /^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}):(\d{2}))?/.exec(iso);
  return m ? `${m[3]}/${m[2]}/${m[1]}${m[4] ? ` ${m[4]}:${m[5]}` : ''}` : iso;
};
/** Um dicionário do servidor (chave → nome) vira opções. */
export const opcoesDe = (d: Record<string, string>): Opcao[] => Object.entries(d).map(([value, label]) => ({ value, label }));

type Corpo = Record<string, unknown>;
type Metodo = 'post' | 'patch' | 'put' | 'delete';

/**
 * Manda e trata a volta: erro de regra (`geral`) vira aviso, erro de campo fica em `erros` ligado ao campo,
 * e enquanto a resposta não chega `ocupado` trava o botão (segundo clique não manda de novo).
 */
export function useEnviar() {
  const [ocupado, setOcupado] = useState(false);
  const [erros, setErros] = useState<Record<string, string>>({});
  const enviar = (metodo: Metodo, url: string, dados: Corpo = {}, aoDarCerto?: () => void) => {
    if (ocupado) return;
    setOcupado(true);
    router.visit(url, {
      method: metodo, data: dados as never, preserveScroll: true, preserveState: true,
      onSuccess: () => { setErros({}); aoDarCerto?.(); },
      onError: (e) => {
        setErros(e);
        toast.error(e.geral ?? Object.values(e)[0] ?? 'Não foi possível salvar. Tente de novo.');
      },
      onFinish: () => setOcupado(false),
    });
  };
  return { ocupado, erros, enviar, limparErros: () => setErros({}) };
}

export async function copiar(texto: string, feito: string) {
  try {
    await navigator.clipboard.writeText(texto);
    toast.success(feito);
  } catch {
    toast.error('O navegador não deixou copiar. Selecione o texto e copie.');
  }
}

export const negocios = (n: number): string => (n === 1 ? '1 negócio' : `${n.toLocaleString('pt-BR')} negócios`);
