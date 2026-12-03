// Cartões dos outros módulos da linha de cuidado no portal (ADR 0461 D5 · US-TO-004). O servidor decide
// quais aparecem (Fisio/Services/ExtensoesDoPortal); aqui só o link, no mesmo cartão do portal.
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