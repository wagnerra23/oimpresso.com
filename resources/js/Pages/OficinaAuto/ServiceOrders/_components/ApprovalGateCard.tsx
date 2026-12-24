// ApprovalGateCard — aprovação do cliente (US-OFICINA-041), nos 4 estados que o servidor deriva
// (`approval.state`): não enviado, sem resposta, aprovado e recusado. Enviar dispara o link + PIN
// por WhatsApp; a mesma ação reenvia. O cliente responde pelo link: aqui não se registra resposta.

import { Loader2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import type { ApprovalInfo } from '../../ProducaoOficina/_components/DviInlineEditor';
import type { AprovacaoEmMaos } from './acoesDaOs';
import LinkEmMaos from './LinkEmMaos';
import Secao from './detalhe/Secao';
import { quando, reais } from './detalhe/tipos';

interface Props {
  approval: ApprovalInfo | null;
  cliente: string | null;
  temVistoria: boolean;
  /** OS entregue ou cancelada: não há mais o que enviar. */
  encerrada: boolean;
  enviando: boolean;
  onEnviar: () => void;
  /** O WhatsApp não mandou: a pessoa manda o link e diz o código. */
  emMaos?: AprovacaoEmMaos | null;
}

export default function ApprovalGateCard({ approval, cliente, temVistoria, encerrada, enviando, onEnviar, emMaos = null }: Props) {
  const estado = approval?.state ?? 'none';
  const nome = cliente ?? 'O cliente';
  const enviada = quando(approval?.requested_at);
  const decidida = quando(approval?.decided_at);
  const botao = (rotulo: string, bloqueado = false) =>
    encerrada ? null : (
      <Button type="button" size="sm" variant="outline" className="mt-3" disabled={enviando || bloqueado} onClick={onEnviar}>
        {enviando ? <Loader2 size={13} className="animate-spin" aria-hidden /> : null}
        {rotulo}
      </Button>
    );

  return (
    <Secao titulo="Aprovação do cliente">
      {estado === 'none' && (
        <>
          <p className="text-muted-foreground">
            {approval?.mudou
              ? 'O orçamento mudou depois da aprovação. Peça a aprovação de novo para concluir a OS.'
              : 'O orçamento ainda não foi enviado.'}
            {!encerrada && !temVistoria ? ' Lance ao menos um item na vistoria para enviar.' : ''}
          </p>
          {botao('Pedir aprovação', !temVistoria)}
        </>
      )}
      {estado === 'pending' && (
        <>
          <p className="text-foreground">
            Aguardando aprovação. {enviada ? `Pedida em ${enviada}; ` : ''}{nome} ainda não respondeu.
          </p>
          {emMaos && !encerrada ? <LinkEmMaos {...emMaos} /> : botao('Reenviar link ao cliente')}
        </>
      )}
      {estado === 'approved' && (
        <p className="text-success-fg">Aprovado {cliente ? `por ${cliente}` : 'pelo cliente'}{decidida ? `, em ${decidida}` : ''}.</p>
      )}
      {estado === 'declined' && (
        <>
          <p className="text-destructive">{nome} recusou o orçamento{decidida ? `, em ${decidida}` : ''}.</p>
          <p className="mt-1 text-muted-foreground">Reveja a vistoria e os itens antes de enviar de novo.</p>
          {botao('Enviar de novo', !temVistoria)}
        </>
      )}
      {(approval?.total ?? 0) > 0 ? (
        <p className="mt-1 text-muted-foreground">
          Valor recomendado na vistoria: <span className="tabular-nums">{reais(approval?.total)}</span>.
        </p>
      ) : null}
    </Secao>
  );
}
