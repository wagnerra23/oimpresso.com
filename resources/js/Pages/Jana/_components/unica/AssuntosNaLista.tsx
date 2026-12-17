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
export function TopoDoAssunto({ assunto }: { assunto: { id: number; nome: string; meu: boolean } }) {
  const [confirmar, setConfirmar] = useState(false);
  return (
    <Inline justify="between" gap={2} data-contract="jana-topo-do-assunto" className="shrink-0 border-b border-border px-4 py-2">
      <Stack gap={0}>
        <h2 className="text-sm font-semibold">{assunto.nome}</h2>
        <p className="text-xs text-muted-foreground">Só as mensagens deste assunto ficam aqui.</p>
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
