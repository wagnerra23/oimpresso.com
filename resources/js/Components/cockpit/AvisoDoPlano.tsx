// Plano ou teste acabando, vencido, ou limite perto do fim. Vem de `shell.aviso_do_plano`
// (PlanoDaEmpresa), só para quem administra a empresa; sem aviso, não ocupa espaço.
import { usePage } from '@inertiajs/react';
import { AlertTriangle } from 'lucide-react';

interface Aviso { tom: 'atencao' | 'vencido'; titulo: string; detalhe: string }

export function AvisoDoPlano() {
  const aviso = (usePage().props as { shell?: { aviso_do_plano?: Aviso | null } }).shell?.aviso_do_plano;
  if (!aviso) return null;

  return (
    <a
      href="/subscription"
      data-contract="sb-aviso-do-plano"
      title={`${aviso.titulo}. ${aviso.detalhe}.`}
      className={`mx-2 my-1.5 flex items-center gap-2 rounded-lg border px-2.5 py-2 text-[11px] leading-tight no-underline ${aviso.tom === 'vencido' ? 'border-destructive bg-destructive/10 text-destructive' : 'border-warning bg-warning/10 text-foreground'}`}
    >
      <AlertTriangle size={14} className="shrink-0" aria-hidden />
      <span className="min-w-0 flex-1"><b className="block">{aviso.titulo}</b>{aviso.detalhe}</span>
    </a>
  );
}
