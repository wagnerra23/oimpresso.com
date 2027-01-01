// Os chamados da lista de assuntos (UC-JUNICA-94): os que a pessoa abriu e, para o dono da plataforma, os
// que esperam a decisão dele. Os da pessoa só busca com a lista aberta, e de novo quando o número de
// novidades muda; os que esperam o dono busca sempre, porque a saudação e o topo os contam (UC-JUNICA-100).

import { useEffect, useState } from 'react';
import { usePage } from '@inertiajs/react';
import { falar, marcarNovidades, useNovidades, type MeuChamado } from '@/Lib/chamados';
import type { ChamadoADecidir } from './linhasDaLista';

type Compartilhado = { csrf_token?: string; shell?: { voz_do_cliente?: boolean; voz_novidades?: number }; [k: string]: unknown };

export function useChamados({ listaAberta, decide, mudou }: { listaAberta: boolean; /** Tem o canal Chamados. */ decide: boolean; /** Quantos esperam no canal: mudou, relê. */ mudou: number | null }) {
  const { props } = usePage<Compartilhado>();
  const ligado = !!props.shell?.voz_do_cliente;
  const novidades = useNovidades(props.shell?.voz_novidades ?? 0);
  const [meus, setMeus] = useState<MeuChamado[]>([]);
  const [aDecidir, setADecidir] = useState<ChamadoADecidir[]>([]);

  useEffect(() => {
    if (!listaAberta || !ligado) return;
    let vale = true;
    // Sem resposta, a lista fica com o que já tinha: os chamados continuam em Reclamar ou sugerir.
    void falar<{ chamados: MeuChamado[] }>('/voz-do-cliente/meus').then((r) => { if (vale && r.dados) setMeus(r.dados.chamados ?? []); });
    return () => { vale = false; };
  }, [listaAberta, ligado, novidades]);

  // O rascunho das novidades da semana espera no mesmo canal (UC-VOZ-45).
  const [novidade, setNovidade] = useState(false);

  useEffect(() => {
    if (!decide) return;
    let vale = true;
    void falar<{ decisoes: ChamadoADecidir[]; novidade?: object | null }>('/voz-do-cliente/decisoes').then((r) => {
      if (!vale || !r.dados) return;
      setADecidir(r.dados.decisoes ?? []);
      setNovidade(!!r.dados.novidade);
    });
    return () => { vale = false; };
  }, [decide, mudou]);

  /** Abrir marca só este como lido. A pergunta continua esperando a resposta. */
  const ler = (id: number) => {
    const c = meus.find((x) => x.id === id);
    if (!c?.nova || c.situacao === 'pergunta') return;
    void falar('/voz-do-cliente/meus/lidos', { id }, typeof props.csrf_token === 'string' ? props.csrf_token : undefined).then((r) => {
      if (!r.ok) return;
      setMeus((l) => l.map((x) => (x.id === id ? { ...x, nova: false } : x)));
      marcarNovidades(Math.max(0, novidades - 1));
    });
  };

  return { meus, aDecidir, novidade, ler };
}
