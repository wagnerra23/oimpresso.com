// O topo da conversa de um assunto (UC-JUNICA-55): o nome dele e, só no que a pessoa criou, Apagar assunto
// (com confirmação). Quem lista e cria assuntos é a lista de assuntos (ListaDeAssuntos.tsx, UC-JUNICA-89).

import { router } from '@inertiajs/react';
import { useState } from 'react';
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

export type AssuntoDaJana = {
  id: number;
  nome: string;
  conversa_id: number;
  meu: boolean;
  /** Os tipos de decisão que entram neste assunto (UC-JUNICA-59): ligam a linha da lista à conversa dele. */
  decisoes?: string[];
  /** A última mensagem dita ali; `null` sem nenhuma. */
  ultima_em?: string | null;
  criado_em?: string | null;
};

/** A última conversa do assunto, de um dia anterior a hoje (UC-JUNICA-75). */
export type UltimaDoAssunto = { mensagem_id: number; quando: string; pergunta: string; resposta: string | null };

/** Rola a conversa até a mensagem; ela está na mesma conversa do assunto, mais acima. */
function abrirNaConversa(mensagemId: number) {
  document.querySelector(`[data-mensagem-id="${mensagemId}"]`)?.scrollIntoView({ block: 'start', behavior: 'smooth' });
}

/** O topo da conversa de um assunto: o nome e, no que a pessoa criou, Apagar assunto. */
export function TopoDoAssunto({
  assunto,
  esperam = null,
  ultima = null,
}: {
  assunto: { id: number; nome: string; meu: boolean; combinados?: string[] };
  /** Quantas decisões deste assunto esperam o dono (UC-JUNICA-59); `null` para quem não decide. */
  esperam?: number | null;
  /** A última conversa do assunto (UC-JUNICA-75); `null` quando ainda não chegou ou não há. */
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
            Última conversa, {ultima.quando}: “{ultima.pergunta}”{ultima.resposta ? ` ${ultima.resposta}` : ''}{' '}
            <Button variant="link" size="sm" className="h-auto p-0 text-xs" onClick={() => abrirNaConversa(ultima.mensagem_id)}>
              Abrir conversa
            </Button>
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
