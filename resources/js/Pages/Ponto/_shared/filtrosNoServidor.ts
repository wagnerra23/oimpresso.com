// Onda F backend (2026-12-14) · busca, filtro e ordem das listas do Ponto valem para TODAS as páginas:
// quem filtra é o servidor, pela query string. Este hook é o lado do cliente, um só para as cinco
// listas (Espelho, Banco de horas, Importações, Intercorrências, Colaboradores).
//
// - O texto da busca espera o usuário parar de digitar (350 ms) antes de pedir a página.
// - Filtro e ordem pedem na hora.
// - Todo pedido volta para a página 1 (o `page` sai da query) e faz partial reload só das props da
//   lista (`only`), com `replace` para não encher o histórico a cada letra.
// - Valor vazio sai da query: a URL fica limpa e o servidor aplica o default dele.
// Só leitura: nada aqui grava.
import { router } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';

export type FiltrosLista = Record<string, string | number | boolean | null | undefined>;

const limpa = (f: FiltrosLista): Record<string, string | number> => {
  const saida: Record<string, string | number> = {};
  for (const [k, v] of Object.entries(f)) {
    if (v === null || v === undefined || v === '' || v === false) continue;
    saida[k] = v === true ? 1 : v;
  }
  return saida;
};

export function useFiltrosNoServidor(url: string, filtrosDaProp: object, only: string[], atraso = 350) {
  const filtros = filtrosDaProp as FiltrosLista;
  const [q, setQ] = useState<string>(String(filtros.q ?? ''));
  const atual = useRef(filtros);
  atual.current = filtros;
  // O que está digitado agora vai junto quando filtro/ordem mudam antes do debounce disparar.
  const digitado = useRef(q);
  digitado.current = q;
  const chaveOnly = only.join(',');

  // Último texto de busca pedido ao servidor — o debounce compara com ele, não com a prop, para não
  // repetir um pedido que já saiu (nem re-aplicar filtro velho enquanto a resposta não chegou).
  const qServidor = String(filtros.q ?? '');
  const enviado = useRef(qServidor);
  useEffect(() => { enviado.current = qServidor; }, [qServidor]);

  const aplicar = useCallback((mudanca: FiltrosLista) => {
    const comBusca: FiltrosLista = { q: digitado.current.trim(), ...mudanca };
    enviado.current = String(comBusca.q ?? '');
    router.get(url, limpa({ ...atual.current, ...comBusca }), {
      preserveState: true, preserveScroll: true, replace: true, only: chaveOnly.split(','),
    });
  }, [url, chaveOnly]);

  useEffect(() => {
    if (q.trim() === enviado.current) return undefined;
    const h = setTimeout(() => aplicar({ q: q.trim() }), atraso);
    return () => clearTimeout(h);
  }, [q, aplicar, atraso]);

  const limparTudo = useCallback((padrao: FiltrosLista = {}) => {
    setQ('');
    const vazio: FiltrosLista = {};
    for (const k of Object.keys(atual.current)) vazio[k] = null;
    aplicar({ ...vazio, ...padrao });
  }, [aplicar]);

  return { q, setQ, aplicar, limparTudo };
}
