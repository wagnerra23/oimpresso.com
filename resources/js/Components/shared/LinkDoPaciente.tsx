// LinkDoPaciente — o nome de um paciente que, no espaço da associação, abre a FICHA ÚNICA do associado.
//
// PR U1 (U1-06 · ADR 0475): Associados, Pacientes e Linha de cuidado mostram a mesma pessoa. Na
// empresa de associação (`shell.espaco === 'associacao'`) o nome leva a /associacoes/associados/
// do-paciente/{id}, que acha o associado pelo contato e abre a ficha (ou volta ao dossiê de saúde
// quando a pessoa não é associada). Fora do espaço, nada muda: o link segue para `padrao`.
import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { fichaDoPaciente, useEspaco } from '@/Lib/espaco';

interface Props {
  id: number;
  /** Para onde o nome leva fora do espaço da associação. `null` = só texto. */
  padrao: string | null;
  className?: string;
  children: ReactNode;
}

export default function LinkDoPaciente({ id, padrao, className, children }: Props) {
  const espaco = useEspaco();
  const href = espaco === 'associacao' ? fichaDoPaciente(id) : padrao;
  if (!href) return <span className={className}>{children}</span>;
  return (
    <Link href={href} className={className} onClick={(e) => e.stopPropagation()} data-contract="link-do-paciente">
      {children}
    </Link>
  );
}
