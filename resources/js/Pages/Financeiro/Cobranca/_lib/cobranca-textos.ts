// Textos e regras puras das gavetas de Cobrança. Ficam fora dos componentes para o Fast Refresh
// (react-refresh/only-export-components).
import type { CobrancaTipo } from './cobranca-shared';

/** O que acontece ao confirmar, em uma frase, para cada tipo (passo Revisar). */
export function textoAoConfirmar(tipo: CobrancaTipo | null): string {
  switch (tipo) {
    case 'boleto':
      return 'Ao confirmar, o boleto é emitido no banco da conta destino. Depois você pode enviar ao cliente ou baixar o PDF no detalhe da cobrança.';
    case 'pix_cob':
    case 'pix_cobv':
      return 'Ao confirmar, o banco da conta destino gera o Pix. O QR code e o Pix copia e cola ficam no detalhe da cobrança para enviar ao cliente.';
    case 'pix_recv':
      return 'Ao confirmar, o pedido de Pix Automático vai para o banco. O cliente precisa autorizar no app do banco antes da primeira cobrança.';
    default:
      return 'Ao confirmar, a cobrança é enviada ao banco da conta destino.';
  }
}

/** O que o servidor manda em `gateways` (CobrancaQuery::gateways): id da credencial + chave do banco. */
export interface CredencialGateway {
  id: number;
  key?: string | null;
  driver?: string | null;
  nome: string;
  ativo: boolean;
}

/** Banco que troca arquivo (CNAB): a chave do driver termina em `_cnab`. */
export function ehPorArquivo(g: CredencialGateway): boolean {
  return String(g.key ?? g.driver ?? '').endsWith('_cnab');
}

/** Inter por arquivo: na página da conta fica a tela guiada, com envio e retorno. */
export function ehInterPorArquivo(g: CredencialGateway): boolean {
  return (g.key ?? g.driver) === 'inter_cnab';
}

/** A conta do Inter, quando ela é a única por arquivo em uso. Com outro banco por arquivo, a gaveta mostra as opções. */
export function contaUnicaDoInter(gateways: CredencialGateway[]): number | null {
  const emUso = gateways.filter((g) => ehPorArquivo(g) && g.ativo);
  return emUso.length === 1 && ehInterPorArquivo(emUso[0]!) ? emUso[0]!.id : null;
}
