// Cartões dos módulos no app do paciente (ADR 0461 D5 · ADR 0485 D4 · US-TO-004 · US-NP-015). O servidor
// decide quais aparecem (contrato CartaoDoPortal do NucleoPaciente); aqui só o link. Serve o app do
// núcleo (`/paciente/{token}`) e o portal do Fisio.
import { ChevronRight, Sparkles } from 'lucide-react';

export interface CartaoExtensao {
  chave: string;
  titulo: string;
  descricao: string;
  href: string;
  alerta: boolean;
}

export function OutrosCuidados({ cartoes }: { cartoes: CartaoExtensao[] }) {
  if (cartoes.length === 0) return null;

  return (
    <section className="flex flex-col gap-2" aria-label="Outros cuidados da sua equipe" data-contract="fisio-portal-extensoes">
      {cartoes.map((c) => (
        <a
          key={c.chave}
          href={c.href}
          className="flex min-h-11 items-center gap-3 rounded-lg border border-border bg-card p-4 text-left"
          data-contract={`fisio-portal-extensao-${c.chave}`}
        >
          <span className="flex size-9 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary">
            <Sparkles className="size-4" aria-hidden="true" />
          </span>
          <span className="flex min-w-0 flex-1 flex-col gap-0.5">
            <span className="font-semibold">{c.titulo}</span>
            <span className={c.alerta ? 'text-sm font-medium text-warning' : 'text-sm text-muted-foreground'}>{c.descricao}</span>
          </span>
          <ChevronRight className="size-5 shrink-0 text-muted-foreground" aria-hidden="true" />
        </a>
      ))}
    </section>
  );
}