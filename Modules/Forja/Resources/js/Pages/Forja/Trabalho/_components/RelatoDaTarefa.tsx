// O relato do cliente na tarefa que nasceu de um chamado (UC-VOZ-21, ADR 0507).
//
// Lido ao vivo do chamado, com a permissão dele: a tarefa nunca guarda o texto, a foto nem o nome de quem
// relatou (LGPD). Quem não lê chamados recebe a explicação, não o relato.

import { useState } from 'react';
import { Link } from '@inertiajs/react';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Skeleton } from '@/Components/ui/skeleton';
import { useCockpit } from '@/Hooks/useCockpit';
import { falar } from '@/Lib/chamados';
import { Relato } from '@/Pages/VozDoCliente/_components/ChamadoAberto';
import type { Chamado } from '@/Pages/VozDoCliente/_components/chamado';

export default function RelatoDaTarefa({ tarefa, titulo }: { tarefa: string; titulo: string }) {
  const cockpit = useCockpit();
  const [aberto, setAberto] = useState(false);
  const [c, setC] = useState<Chamado | null>(null);
  const [erro, setErro] = useState<string | null>(null);

  const abrir = async () => {
    setAberto(true);
    setErro(null);
    const r = await falar<Chamado>(`/voz-do-cliente/tarefa/${encodeURIComponent(tarefa)}`);
    if (r.dados) setC(r.dados);
    else setErro(r.msg);
  };

  return (
    <>
      <Button type="button" size="sm" variant="ghost" className="h-6 px-2 text-xs" aria-label={`Ver o relato de ${tarefa}`} onClick={() => void abrir()}>
        Ver relato
      </Button>
      <Dialog open={aberto} onOpenChange={setAberto}>
        <DialogContent container={cockpit} className="max-h-[90dvh] overflow-y-auto">
          <DialogHeader>
            <DialogTitle>{titulo}</DialogTitle>
            <DialogDescription>{c ? `O que foi relatado no chamado ${c.id}.` : 'O que foi relatado.'}</DialogDescription>
          </DialogHeader>
          {erro ? (
            <p role="alert" className="text-sm text-destructive">{erro}</p>
          ) : c ? (
            <div className="space-y-4">
              <Relato c={c} />
              <Button asChild size="sm" variant="outline"><Link href={`/voz-do-cliente?chamado=${c.id}`}>Abrir o chamado</Link></Button>
            </div>
          ) : (
            <Skeleton className="h-24 w-full" />
          )}
        </DialogContent>
      </Dialog>
    </>
  );
}
