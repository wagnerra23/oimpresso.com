// HojeNoInter.tsx — o que falta hoje na troca de arquivos com o Inter, com um botão para o passo (UC-COB-24).
//
// [W] 2026-12-24 (prévia aprovada: "Construir a tela"). O passo vem do servidor
// (Modules/PaymentGateway/Services/Cnab/Inter/InterPassoDoDia.php); aqui só se diz e se leva à tela guiada.
// Sem nada a fazer, não aparece.
import { router } from '@inertiajs/react';
import { ArrowRight, TriangleAlert } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { cn } from '../_lib/cobranca-shared';
import { oQueFaltaHoje, type ArquivosInter } from '../_lib/arquivos-inter-hoje';

export default function HojeNoInter({ contas }: { contas: ArquivosInter[] }) {
  return (
    <>
      {contas.map((c) => {
        const f = oQueFaltaHoje(c);
        if (!f) return null;
        return (
          <div
            key={c.conta_id}
            role="region"
            aria-label="Hoje no Inter"
            data-contract="cob-inter-hoje"
            className={cn(
              'flex flex-col gap-3 rounded-md border px-4 py-3 sm:flex-row sm:items-center sm:gap-4',
              f.urgente ? 'border-warning/30 bg-warning-soft' : 'border-primary/30 bg-primary/5',
            )}
          >
            <div className="min-w-0 flex-1">
              <p className="text-sm font-semibold text-foreground">
                {f.urgente && <TriangleAlert className="mr-2 inline size-4 align-text-bottom text-warning-fg" aria-hidden="true" />}
                {f.titulo}
                {f.passo && <span className="ml-2.5 inline-block text-xs max-sm:ml-0 max-sm:block font-normal tabular-nums text-muted-foreground">passo {f.passo} de 3</span>}
              </p>
              <p className="mt-0.5 text-[13px] tabular-nums text-foreground/75">{f.texto}</p>
            </div>
            <Button type="button" className="max-sm:w-full" onClick={() => router.visit(`/settings/payment-gateways/${c.conta_id}/cnab-retorno`)}>
              {f.botao}<ArrowRight aria-hidden="true" />
            </Button>
          </div>
        );
      })}
    </>
  );
}
