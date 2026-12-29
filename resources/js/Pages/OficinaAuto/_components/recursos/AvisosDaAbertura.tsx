// Antes de abrir a OS: dívida, garantia, serviço recusado, revisão vencida e km menor que o da última visita.
// Avisa, não impede: quem decide é o atendente.
import { AlertTriangle, Info } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Inline } from '@/Components/layout';
import { cn } from '@/Lib/utils';
import { pedir } from './api';

interface Aviso { tipo: string; texto: string }
const FORTES = ['divida', 'limite', 'km'];

export default function AvisosDaAbertura({ veiculo, cliente, km }: { veiculo: string; cliente: string; km: string }) {
  const [avisos, setAvisos] = useState<Aviso[]>([]);
  useEffect(() => {
    if (!veiculo && !cliente) { setAvisos([]); return; }
    let vale = true;
    const espera = setTimeout(() => {
      const q = new URLSearchParams(Object.entries({ vehicle_id: veiculo, contact_id: cliente, km }).filter(([, v]) => v !== ''));
      // Sem resposta, o formulário segue: o aviso ajuda, mas não é condição para abrir a OS.
      pedir<{ avisos: Aviso[] }>(`avisos-da-abertura?${q}`).then((r) => { if (vale) setAvisos(r.avisos); }).catch(() => { if (vale) setAvisos([]); });
    }, 400);
    return () => { vale = false; clearTimeout(espera); };
  }, [veiculo, cliente, km]);

  if (avisos.length === 0) return null;
  return (
    <section aria-label="Avisos deste veículo" aria-live="polite" className="rounded-lg border border-warning/30 bg-warning-soft/50 px-3 py-2.5">
      <ul className="space-y-1.5 text-sm">
        {avisos.map((a) => {
          const Icone = FORTES.includes(a.tipo) ? AlertTriangle : Info;
          return (
            <Inline asChild key={`${a.tipo}-${a.texto}`} align="start" gap={2}>
              <li className="text-foreground">
                <Icone className={cn('mt-0.5 size-4 shrink-0', FORTES.includes(a.tipo) ? 'text-warning-fg' : 'text-muted-foreground')} aria-hidden />
                <span className="min-w-0">{a.texto}</span>
              </li>
            </Inline>
          );
        })}
      </ul>
    </section>
  );
}
