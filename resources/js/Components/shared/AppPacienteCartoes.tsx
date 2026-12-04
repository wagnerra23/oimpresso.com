// Cartões dos módulos no app do paciente (ADR 0461 D5 · ADR 0485 D4 · US-TO-004 · US-NP-015). O servidor
// decide quais aparecem (contrato CartaoDoPortal do NucleoPaciente); aqui só o link. Serve o app do
// núcleo (`/paciente/{token}`) e o portal do Fisio.
import { ChevronRight, Sparkles } from 'lucide-react';
import { Inline, Stack } from '@/Components/layout';

export interface ItemDoCartao {
  rotulo: string;
  valor: string | null;
  tom: 'pos' | 'neg' | null;
  /** Tela que a linha abre (a mesma porta do app: o token do núcleo). */
  href?: string | null;
}

function ValorDoItem({ i }: { i: ItemDoCartao }) {
  if (i.valor === null) return null;
  const classe = i.tom === 'neg'
    ? 'rounded-full bg-destructive/10 px-3 py-0.5 text-base font-semibold text-destructive'
    : i.tom === 'pos'
      ? 'rounded-full bg-success/10 px-3 py-0.5 text-base font-semibold text-success-fg'
      : 'text-base font-semibold';
  return <span className={classe}>{i.valor}</span>;
}

export interface CartaoExtensao {
  chave: string;
  titulo: string;
  descricao: string;
  href: string | null;
  alerta: boolean;
  /** De quem vem o cartão (a clínica, a associação), em cima do conteúdo (ADR 0488 D2). */
  origem?: string;
  /** Linhas curtas dentro do cartão; quando vêm, substituem a descrição. */
  itens?: ItemDoCartao[];
}

/** Cartão com origem e linhas (ADR 0488 D2, protótipo aprovado em 2026-12-04): um por origem. */
function CartaoComItens({ c }: { c: CartaoExtensao }) {
  return (
    <Stack asChild gap={1} className="rounded-lg border border-border bg-card px-4 py-3">
    <section aria-label={c.origem ?? c.titulo} data-contract={`fisio-portal-extensao-${c.chave}`}>
      <span className="text-base font-semibold text-muted-foreground">{c.origem ?? c.titulo}</span>
      <Stack asChild gap={0} className="divide-y divide-border">
      <ul>
        {(c.itens ?? []).map((i) => (
          <li key={i.rotulo}>
            {i.href ? (
              <Inline asChild gap={3} align="center" justify="between" className="min-h-11">
                <a href={i.href}>
                  <span>{i.rotulo}</span>
                  <Inline asChild gap={1} align="center">
                    <span><ValorDoItem i={i} /><ChevronRight className="size-5 shrink-0 text-muted-foreground" aria-hidden="true" /></span>
                  </Inline>
                </a>
              </Inline>
            ) : (
              <Inline asChild gap={3} align="center" justify="between" className="min-h-11">
                <span><span>{i.rotulo}</span><ValorDoItem i={i} /></span>
              </Inline>
            )}
          </li>
        ))}
      </ul>
      </Stack>
    </section>
    </Stack>
  );
}

export function OutrosCuidados({ cartoes }: { cartoes: CartaoExtensao[] }) {
  if (cartoes.length === 0) return null;

  return (
    <Stack gap={2} asChild>
    <section aria-label="Outros cuidados da sua equipe" data-contract="fisio-portal-extensoes">
      {cartoes.map((c) => (c.itens && c.itens.length > 0) || c.href === null ? (
        <CartaoComItens key={c.chave} c={c} />
      ) : (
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