// Parada ou lentidão que a equipe publicou em /situacao. Vem de `shell.aviso_do_sistema`; sem aviso, não ocupa espaço.
import { usePage } from '@inertiajs/react';
import { AlertTriangle } from 'lucide-react';
import { Inline } from '@/Components/layout';

export function AvisoDoSistema() {
  const aviso = (usePage().props as { shell?: { aviso_do_sistema?: { titulo: string; texto: string | null } | null } }).shell?.aviso_do_sistema;
  if (!aviso) return null;

  return (
    <Inline asChild><a href="/situacao" data-contract="sb-aviso-do-sistema" title={aviso.texto ?? aviso.titulo}
      className="mx-2 my-1.5 rounded-lg border border-destructive bg-destructive/10 px-2.5 py-2 text-[11px] leading-tight text-destructive no-underline">
      <AlertTriangle size={14} className="shrink-0" aria-hidden />
      <span className="min-w-0 flex-1"><b className="block">{aviso.titulo}</b>Ver a situação</span>
    </a></Inline>
  );
}
