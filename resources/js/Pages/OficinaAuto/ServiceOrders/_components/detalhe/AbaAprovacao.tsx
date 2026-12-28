// Aba "Aprovação e cobrança": o que o cliente respondeu, o que a OS cobrou e a divisão fiscal.
import VendaDerivadaCard from '@/Components/shared/VendaDerivadaCard';
import type { AprovacaoEmMaos } from '../acoesDaOs';
import ApprovalGateCard from '../ApprovalGateCard';
import { CobrancaOficina } from '../CobrancaOficina';
import FiscalSplitCard from '../FiscalSplitCard';
import type { DetalheOs } from './tipos';

interface Props {
  os: DetalheOs;
  enviando: boolean;
  onEnviar: () => void;
  emMaos?: AprovacaoEmMaos | null;
}

export default function AbaAprovacao({ os, enviando, onEnviar, emMaos = null }: Props) {
  // Cancelada sem venda não cobra nem emite nota: falar disso só confunde.
  const nadaACobrar = os.status === 'cancelada' && !os.venda_derivada && (os.cobranca?.situacao ?? 'sem_venda') === 'sem_venda';
  return (
    <>
      <ApprovalGateCard
        approval={os.approval ?? null}
        cliente={os.contact?.name ?? null}
        temItens={(os.items ?? []).length > 0}
        encerrada={os.current_stage?.final === true || os.status === 'cancelada'}
        enviando={enviando}
        onEnviar={onEnviar}
        emMaos={emMaos}
      />
      {os.cobranca && !nadaACobrar ? (
        <section className="border-b border-border/60 py-5" data-contract="os-cobranca">
          <CobrancaOficina cobranca={os.cobranca} />
        </section>
      ) : null}
      {/* Só quando a OS gerou venda (ADR 0192). */}
      {os.venda_derivada && (
        <div className="-mx-5 py-2">
          <VendaDerivadaCard venda={os.venda_derivada} />
        </div>
      )}
      {nadaACobrar ? null : <FiscalSplitCard items={os.items ?? []} faturada={os.cobranca?.concluida ?? false} />}
    </>
  );
}
