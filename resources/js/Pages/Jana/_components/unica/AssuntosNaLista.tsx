// Assuntos (UC-JUNICA-55): no topo das conversas, Tudo primeiro e depois os assuntos da pessoa, com
// o + para criar (até 24 letras). Cada assunto é uma conversa própria; abrir é trocar de conversa.
// Dentro de um assunto, o nome dele no topo e, só no que a pessoa criou, Apagar assunto (com confirmação).

import { router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Inline, Stack } from '@/Components/layout';
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from '@/Components/ui/alert-dialog';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { cn } from '@/Lib/utils';

export type AssuntoDaJana = { id: number; nome: string; conversa_id: number; meu: boolean };

/** A última conversa do assunto (UC-JUNICA-63), como o servidor manda. */
export type UltimaDoAssunto = { mensagem_id: number; conversa_id: number; quando: string; pergunta: string; resposta: string | null };

/** "hoje às 14:05", "ontem", "sexta" (até 6 dias) ou "03/12". */
export function quandoFoi(iso: string, agora: Date = new Date()): string {
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return '';
  const dia = (x: Date) => new Date(x.getFullYear(), x.getMonth(), x.getDate()).getTime();
  const dias = Math.round((dia(agora) - dia(d)) / 86_400_000);
  if (dias <= 0) return `hoje às ${d.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' })}`;
  if (dias === 1) return 'ontem';
  if (dias < 7) return d.toLocaleDateString('pt-BR', { weekday: 'long' }).split('-')[0] ?? '';
  return d.toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit' });
}

const MAX_NOME_DO_ASSUNTO = 24;

export default function AssuntosNaLista({
  assuntos,
  conversaAtual,
  emAssunto,
  onAbrir,
}: {
  /** `undefined` = ainda chegando. */
  assuntos?: AssuntoDaJana[];
  conversaAtual: number;
  /** A conversa aberta é de um assunto (senão é Tudo). */
  emAssunto: boolean;
  onAbrir: (conversaId: number | null) => void;
}) {
  const [criando, setCriando] = useState(false);
  const [nome, setNome] = useState('');

  const criar = (e: FormEvent) => {
    e.preventDefault();
    const n = nome.trim();
    if (!n) return;
    router.post('/ia/unica/assuntos', { nome: n }, { onSuccess: () => { setCriando(false); setNome(''); } });
  };

  const item = (rotulo: string, ativo: boolean, abrir: () => void, chave: string) => (
    <li key={chave}>
      <button
        type="button"
        aria-current={ativo ? 'true' : undefined}
        className={cn('w-full truncate rounded-md px-3 py-1.5 text-left text-sm hover:bg-muted', ativo && 'bg-primary/10 font-medium text-primary')}
        onClick={abrir}
      >
        {rotulo}
      </button>
    </li>
  );

  return (
    <Stack gap={1} data-contract="jana-assuntos" className="px-1 pb-2">
      <Inline justify="between" gap={2} className="sb-section-h">
        <span>Assuntos</span>
        <Button variant="ghost" size="icon" className="size-6" aria-label="Novo assunto" title="Novo assunto" aria-expanded={criando} onClick={() => setCriando((v) => !v)}>
          <Plus className="size-3.5" aria-hidden />
        </Button>
      </Inline>
      <ul aria-label="Assuntos">
        {item('Tudo', !emAssunto, () => onAbrir(null), 'tudo')}
        {(assuntos ?? []).map((a) => item(a.nome, emAssunto && a.conversa_id === conversaAtual, () => onAbrir(a.conversa_id), String(a.id)))}
      </ul>
      {criando && (
        <form onSubmit={criar} className="px-1">
          <Input
            autoFocus
            value={nome}
            maxLength={MAX_NOME_DO_ASSUNTO}
            aria-label="Nome do assunto"
            placeholder="Nome do assunto"
            onChange={(e) => setNome(e.target.value)}
            onKeyDown={(e) => {
              if (e.key === 'Escape') setCriando(false);
            }}
          />
        </form>
      )}
    </Stack>
  );
}

/** O topo da conversa de um assunto: o nome e, no que a pessoa criou, Apagar assunto. */
export function TopoDoAssunto({
  assunto,
  esperam = null,
  ultima,
}: {
  assunto: { id: number; nome: string; meu: boolean; combinados?: string[] };
  /** Quantas decisões deste assunto esperam o dono (UC-JUNICA-59); `null` para quem não decide. */
  esperam?: number | null;
  /** A última conversa do assunto (UC-JUNICA-63); `undefined` chegando, `null` nenhuma. */
  ultima?: UltimaDoAssunto | null;
}) {
  const [confirmar, setConfirmar] = useState(false);
  const combinados = assunto.combinados ?? [];
  return (
    <Inline justify="between" align="start" gap={2} data-contract="jana-topo-do-assunto" className="shrink-0 border-b border-border px-4 py-2">
      <Stack gap={1}>
        <h2 className="text-sm font-semibold">{assunto.nome}</h2>
        <p className="text-xs text-muted-foreground">
          {esperam
            ? `${esperam === 1 ? '1 decisão espera' : `${esperam} decisões esperam`} você neste assunto.`
            : assunto.meu && combinados.length === 0
              ? 'Assunto novo. O que você disser aqui fica guardado só aqui.'
              : esperam === 0
                ? 'Nada esperando você neste assunto.'
                : 'Só as mensagens deste assunto ficam aqui.'}
        </p>
        {combinados.length > 0 && (
          <Stack gap={0}>
            <p className="text-xs font-medium">O que combinamos aqui</p>
            <ul aria-label="O que combinamos aqui">
              {combinados.map((c, i) => (
                <li key={`${i}-${c}`}>
                  <Inline gap={2}>
                    <span className="text-sm">{c}</span>
                    <Button
                      variant="link"
                      size="sm"
                      className="h-auto p-0 text-xs"
                      aria-label={`Esquecer: ${c}`}
                      onClick={() => router.delete(`/ia/unica/assuntos/${assunto.id}/combinados/${i}`, { preserveScroll: true, preserveState: true, only: ['assunto'] })}
                    >
                      Esquecer
                    </Button>
                  </Inline>
                </li>
              ))}
            </ul>
          </Stack>
        )}
        {ultima && (
          <p className="text-xs text-muted-foreground" data-contract="jana-ultima-do-assunto">
            Última conversa, {quandoFoi(ultima.quando)}: “{ultima.pergunta}”{ultima.resposta ? ` ${ultima.resposta}` : ''}{' '}
            <a
              href={`/ia/unica?conversa=${ultima.conversa_id}#jana-msg-${ultima.mensagem_id}`}
              className="text-primary underline-offset-2 hover:underline"
              onClick={(e) => {
                const alvo = document.getElementById(`jana-msg-${ultima.mensagem_id}`);
                if (!alvo) return;
                e.preventDefault();
                alvo.scrollIntoView({ block: 'start', behavior: 'smooth' });
              }}
            >
              Ver na conversa
            </a>
          </p>
        )}
        <p className="text-xs text-muted-foreground">Para guardar algo neste assunto, diga “lembre que…”.</p>
      </Stack>
      {assunto.meu && (
        <>
          <Button variant="ghost" size="sm" onClick={() => setConfirmar(true)}>
            Apagar assunto
          </Button>
          <AlertDialog open={confirmar} onOpenChange={setConfirmar}>
            <AlertDialogContent>
              <AlertDialogHeader>
                <AlertDialogTitle>Apagar o assunto {assunto.nome}?</AlertDialogTitle>
                <AlertDialogDescription>As mensagens dele voltam para Tudo. O assunto sai da lista.</AlertDialogDescription>
              </AlertDialogHeader>
              <AlertDialogFooter>
                <AlertDialogCancel>Cancelar</AlertDialogCancel>
                <AlertDialogAction onClick={() => router.delete(`/ia/unica/assuntos/${assunto.id}`)}>Apagar assunto</AlertDialogAction>
              </AlertDialogFooter>
            </AlertDialogContent>
          </AlertDialog>
        </>
      )}
    </Inline>
  );
}
