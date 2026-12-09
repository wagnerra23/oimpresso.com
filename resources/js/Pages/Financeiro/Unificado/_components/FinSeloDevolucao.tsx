// Devolução V3.2, onda 4 · selo "DV-0012 · item" na baixa de devolução (revisão do Wagner no PR
// #12132: o administrador precisa saber a que se refere a baixa de compensação). Uma pílula por
// ocorrência de devolução que deu baixa neste título, com o valor que vale (baixas − estornos), o
// resumo legível da baixa ("abatimento 10% Banner · atraso (Comercial)") e o link de volta para a
// gaveta da ocorrência. Dado de UnificadoController::shapeTitulo.devolucoes; baixas antigas (sem
// origem) não têm selo. Só exibe — não mexe em valor.

import { Link } from '@inertiajs/react';
import { Undo2 } from 'lucide-react';
import { Inline, Stack } from '@/Components/layout';

export interface SeloDevolucao {
  ocorrencia_id: number;
  numero: string;
  valor: number;
  resumo: string;
  link: string;
}

const brl = (n: number) => n.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

/** O resumo da baixa sem o número da ocorrência repetido na frente ("DV-0012 · ..."). */
const semNumero = (resumo: string, numero: string) => (resumo.startsWith(`${numero} · `) ? resumo.slice(numero.length + 3) : resumo);

export function FinSeloDevolucao({ devolucoes }: { devolucoes: SeloDevolucao[] }) {
  if (!devolucoes.length) return null;
  return (
    <Stack gap={1} data-contract="selo-devolucao">
      {devolucoes.map((d) => (
        <Inline key={d.ocorrencia_id} gap={1} className="items-start text-xs">
          <Undo2 className="mt-0.5 h-3.5 w-3.5 shrink-0 text-muted-foreground" aria-hidden />
          <span className="min-w-0">
            <Link href={d.link} className="font-mono font-semibold underline-offset-2 hover:underline" title="Abrir a ocorrência de devolução">
              {d.numero}
            </Link>
            {d.resumo ? ` · ${semNumero(d.resumo, d.numero)}` : ''}
            <span className="text-muted-foreground"> · abatido {brl(d.valor)}</span>
          </span>
        </Inline>
      ))}
    </Stack>
  );
}
