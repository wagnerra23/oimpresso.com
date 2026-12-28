// Seção do detalhe da OS: título e conteúdo, separados por um filete. Sem cartão.
import type { ReactNode } from 'react';
import { Inline } from '@/Components/layout';

export default function Secao({ titulo, acao, children }: { titulo: string; acao?: ReactNode; children: ReactNode }) {
  return (
    <section className="border-b border-border/60 py-5 text-[13px] last:border-b-0">
      <Inline justify="between" className="mb-2 min-h-7">
        <h3 className="text-sm font-semibold text-foreground">{titulo}</h3>
        {acao}
      </Inline>
      {children}
    </section>
  );
}
