// O que se faz com vários negócios (US-CRM-100) e a conversa do WhatsApp que vira negócio (US-CRM-103).

import { useEffect, useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Skeleton } from '@/Components/ui/skeleton';
import { Inline, Stack } from '@/Components/layout';
import { CrmGaveta } from '../../_components/CrmBlocos';
import { crmJson } from '../../_components/crmJson';
import { Escolha } from '../../_components/vendas';
import { useEnviar, type Opcao } from '../../_components/vendasUtil';
import { FecharNegocio } from './FecharNegocio';
import type { Etapa } from './FunilQuadro';

export function BarraDeVarios({ ids, etapas, motivos, equipe, podeGerir, onPronto, onSair }: {
  ids: number[]; etapas: Etapa[]; motivos: Record<string, string>; equipe: Opcao[]; podeGerir: boolean; onPronto: () => void; onSair: () => void;
}) {
  const { ocupado, enviar } = useEnviar();
  const [fechando, setFechando] = useState<Etapa | null>(null);
  const mover = (etapa: string, extra: Record<string, unknown> = {}) => enviar('post', '/crm/negocios/em-massa', { ids, etapa, ...extra }, () => { setFechando(null); onPronto(); });
  const vazio = ids.length === 0;
  return (
    <Inline gap={2} wrap role="region" aria-label="Negócios escolhidos" className="sticky top-2 z-10 rounded-lg border bg-card p-2 shadow-md" data-contract="funil-varios">
      <span className="px-1 text-sm font-medium" aria-live="polite">{vazio ? 'Escolha os negócios no quadro' : ids.length === 1 ? '1 escolhido' : `${ids.length} escolhidos`}</span>
      <Escolha rotulo="Mover para a etapa" valor="" vazio="Mover para…" className="h-8 w-[170px]" disabled={vazio || ocupado}
        opcoes={etapas.filter((e) => e.id !== 'ganho').map((e) => ({ value: e.id, label: e.rotulo }))}
        aoMudar={(v) => { const e = etapas.find((x) => x.id === v); if (e?.terminal) setFechando(e); else if (e) mover(e.id); }} />
      {podeGerir && (
        <Escolha rotulo="Passar para outro responsável" valor="" vazio="Passar para…" className="h-8 w-[190px]" disabled={vazio || ocupado} opcoes={equipe}
          aoMudar={(v) => { if (v) enviar('post', '/crm/negocios/transferir', { ids, para: Number(v) }, onPronto); }} />
      )}
      <Button variant="ghost" size="sm" className="ml-auto" onClick={onSair}>Sair da seleção</Button>
      {fechando && (
        <FecharNegocio titulo="" quantos={ids.length} ganho={false} rotulo={fechando.rotulo} motivos={motivos} pedePrometido={false} ocupado={ocupado}
          onFechar={() => setFechando(null)} onConfirmar={(d) => mover(fechando.id, { motivo: d.motivo, texto: d.razao })} />
      )}
    </Inline>
  );
}

interface Conversa { id: number; nome: string; telefone: string; quando: string | null }

export function ConversasSemNegocio({ onFechar }: { onFechar: () => void }) {
  const { ocupado, enviar } = useEnviar();
  const [lista, setLista] = useState<Conversa[] | null>(null);
  const [erro, setErro] = useState<string | null>(null);
  const [busca, setBusca] = useState('');
  useEffect(() => {
    let vivo = true;
    void crmJson<{ conversas: Conversa[] }>('/crm/negocios/conversas').then((r) => {
      if (!vivo) return;
      if (r.ok) setLista(r.dados?.conversas ?? []);
      else setErro(r.msg ?? 'Não foi possível carregar as conversas.');
    });
    return () => { vivo = false; };
  }, []);
  const vistas = (lista ?? []).filter((c) => `${c.nome} ${c.telefone}`.toLowerCase().includes(busca.trim().toLowerCase()));
  return (
    <CrmGaveta titulo="Conversas sem negócio" subtitulo="As 30 mais recentes do WhatsApp. Escolha uma para abrir o negócio com o contato certo." onFechar={onFechar}>
      <Stack gap={3} className="px-[18px] pb-4">
        <Input type="search" aria-label="Buscar conversa" placeholder="Buscar por nome ou telefone" value={busca} onChange={(e) => setBusca(e.target.value)} />
        {erro && <p role="alert" className="m-0 text-sm text-destructive">{erro}</p>}
        {!lista && !erro && <Skeleton className="h-40 w-full" />}
        {lista && vistas.length === 0 && <p className="m-0 py-6 text-center text-sm text-muted-foreground">{lista.length === 0 ? 'Toda conversa recente já tem negócio.' : 'Nenhuma conversa com esse nome.'}</p>}
        <ul className="m-0 list-none divide-y divide-border p-0">
          {vistas.map((c) => (
            <Inline asChild key={c.id} justify="between" gap={3} className="py-2.5">
              <li>
                <span className="min-w-0">
                  <span className="block truncate text-sm font-medium">{c.nome}</span>
                  <span className="block text-xs text-muted-foreground">{c.telefone}{c.quando ? ` · ${c.quando}` : ''}</span>
                </span>
                <Button size="sm" variant="outline" disabled={ocupado} onClick={() => enviar('post', `/crm/negocios/da-conversa/${c.id}`)}>Criar negócio</Button>
              </li>
            </Inline>
          ))}
        </ul>
      </Stack>
    </CrmGaveta>
  );
}
