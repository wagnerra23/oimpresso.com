// Cartões dos módulos no app do paciente (ADR 0461 D5 · ADR 0485 D4 · US-TO-004 · US-NP-015). O servidor
// decide quais aparecem (contrato CartaoDoPortal do NucleoPaciente); aqui só o link. Serve o app do
// núcleo (`/paciente/{token}`) e o portal do Fisio.
import { ChevronRight, Sparkles } from 'lucide-react';
import { Inline, Stack } from '@/Components/layout';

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
    <Stack gap={2} asChild>
    <section aria-label="Outros cuidados da sua equipe" data-contract="fisio-portal-extensoes">
      {cartoes.map((c) => (
        <Inline key={c.chave} gap={3} asChild>
        <a
          href={c.href}
          className="min-h-11 rounded-lg border border-border bg-card p-4 text-left"
          data-contract={`fisio-portal-extensao-${c.chave}`}
        >
          <span className="inline-flex size-9 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary">
            <Sparkles className="size-4" aria-hidden="true" />
          </span>
          <Stack gap={0} className="min-w-0 flex-1 gap-0.5" asChild><span>
            <span className="font-semibold">{c.titulo}</span>
            {/* Aviso em `text-warning-fg` (token de TEXTO, ~4,9:1 no branco); `text-warning` é cor de superfície (2,7:1). */}
            <span className={c.alerta ? 'text-base font-medium text-warning-fg' : 'text-base text-muted-foreground'}>{c.descricao}</span>
          </span></Stack>
          <ChevronRight className="size-5 shrink-0 text-muted-foreground" aria-hidden="true" />
        </a>
        </Inline>
      ))}
    </section>
    </Stack>
  );
}