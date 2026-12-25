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
  /** A OS tem peça ou mão de obra lançada: é isso que o cliente vê no link. */
  temItens: boolean;
  /** OS entregue ou cancelada: não há mais o que enviar. */
  encerrada: boolean;
  enviando: boolean;
  onEnviar: () => void;
  /** O WhatsApp não mandou: a pessoa manda o link e diz o código. */
  emMaos?: AprovacaoEmMaos | null;
}

export default function ApprovalGateCard({ approval, cliente, temItens, encerrada, enviando, onEnviar, emMaos = null }: Props) {
  const estado = approval?.state ?? 'none';
  const nome = cliente ?? 'O cliente';
  const enviada = quando(approval?.link_enviado_em);
  const pedida = quando(approval?.requested_at);
  const naoSaiu = approval?.link_nao_saiu;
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
            {!encerrada && !temItens ? ' Lance ao menos uma peça ou mão de obra para enviar.' : ''}
          </p>
          {botao('Pedir aprovação', !temItens)}
        </>
      )}
      {estado === 'pending' && (
        <>
          {enviada ? (
            <p className="text-foreground">Link enviado em {enviada}. {nome} ainda não respondeu.</p>
          ) : emMaos ? (
            <p className="text-foreground">Aguardando aprovação. {nome} ainda não respondeu.</p>
          ) : naoSaiu ? (
            <p role="status" className="text-warning-fg">
              O link ainda não foi enviado: {naoSaiu}. Peça de novo para copiar o link e mandar você.
            </p>
          ) : (
            <p className="text-foreground">Pedido feito{pedida ? ` em ${pedida}` : ''}. O WhatsApp ainda não confirmou o envio do link.</p>
          )}
          {emMaos && !encerrada ? <LinkEmMaos {...emMaos} /> : botao(enviada ? 'Reenviar link ao cliente' : naoSaiu ? 'Pedir o link de novo' : 'Pedir o envio de novo')}
        </>
      )}
      {estado === 'approved' && (
        <p className="text-success-fg">Aprovado {cliente ? `por ${cliente}` : 'pelo cliente'}{decidida ? `, em ${decidida}` : ''}.</p>
      )}
      {estado === 'declined' && (
        <>
          <p className="text-destructive">{nome} recusou o orçamento{decidida ? `, em ${decidida}` : ''}.</p>
          <p className="mt-1 text-muted-foreground">Reveja a vistoria e os itens antes de enviar de novo.</p>
          {botao('Enviar de novo', !temItens)}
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
