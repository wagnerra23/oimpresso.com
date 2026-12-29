// CobrancaDaOs — a cobrança que uma OS gerou, com o caminho até o título no Financeiro.
//
// Usada na folha da OS da oficina (página e gaveta do quadro) e na do reparo. Os dados vêm de
// `Modules/Repair/Services/CobrancaDaOs.php`, já no escopo da empresa e da permissão: quem não vê
// contas a receber recebe só "restrita". Nada aqui cobra nem envia; a baixa é feita no Financeiro.

import { useId } from 'react';
import { Link } from '@inertiajs/react';
import { ArrowRight, Receipt } from 'lucide-react';
import { Inline } from '@/Components/layout';
import { Button } from '@/Components/ui/button';

export interface Cobranca {
  situacao: 'sem_venda' | 'sem_titulo' | 'restrita' | 'sem_valor' | 'aberta' | 'paga';
  titulo?: string;
  valor?: number;
  aberto?: number;
  href?: string;
}

const reais = (n = 0) => n.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

interface Props {
  cobranca: Cobranca;
  /** Por que ainda não há venda (cada módulo sabe o seu motivo). */
  semVenda: string;
  /** O que dizer quando a OS fechou com valor zero. */
  semValor: string;
}

export function CobrancaDaOs({ cobranca, semVenda, semValor }: Props) {
  const tituloId = useId();
  const { situacao, valor = 0, aberto = 0 } = cobranca;
  const temValor = situacao === 'aberta' || situacao === 'paga';

  return (
    <div role="group" aria-labelledby={tituloId} className="space-y-2">
      <Inline gap={2} align="center" className="text-sm font-semibold text-foreground">
        <Receipt className="h-4 w-4" aria-hidden="true" />
        <h2 id={tituloId}>Cobrança</h2>
      </Inline>

      {temValor && (
        <p className="text-sm text-foreground">
          <strong className="tabular-nums">{reais(situacao === 'paga' ? valor : aberto)}</strong>{' '}
          {situacao === 'paga' ? 'recebido' : 'a receber'}
          {situacao === 'aberta' && aberto < valor && (
            <span className="text-muted-foreground"> de {reais(valor)}</span>
          )}
        </p>
      )}
      {!temValor && (
        <p className="text-sm text-muted-foreground">
          {situacao === 'sem_venda' && semVenda}
          {situacao === 'sem_valor' && semValor}
          {situacao === 'sem_titulo' && 'A venda desta OS existe, mas não tem título em aberto no Financeiro.'}
          {situacao === 'restrita' && 'Cobrança gerada. Só quem vê contas a receber abre o título.'}
        </p>
      )}

      {temValor && cobranca.href && (
        <Button size="sm" className="w-full" asChild>
          <Link href={cobranca.href}>
            Abrir título {cobranca.titulo} no Financeiro
            <ArrowRight className="ml-1 h-4 w-4" aria-hidden="true" />
          </Link>
        </Button>
      )}
    </div>
  );
}
