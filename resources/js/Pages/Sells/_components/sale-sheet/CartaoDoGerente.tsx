// Cartão do gerente da Forja dentro da gaveta da venda e do orçamento (US-SELL-083 · UC-MOTOR-280..283 ·
// onda D UC-MOTOR-300..310). O dono decide ali mesmo, com a mensagem exata: aprovar com o texto visto,
// editar o texto, parquear ou recusar com motivo, pelo mesmo POST do motor e com o mesmo recibo.
//
// A gaveta só diz ONDE estão os cartões desta venda (GET /sells/{id}/cartoes-do-gerente, que junta a
// venda e as OS do PCP dela pelo contrato do núcleo `CartoesDoTrabalho`); o cartão que decide é o
// componente do motor, o mesmo da ficha da OS e do título a receber (o Financeiro já importa daqui).
// Lista vazia (sem cartão, quem não é o dono, motor não instalado) ou erro: não mostra nada.
import CartoesNoTrabalho from '../../../../../../Modules/Forja/Resources/js/Pages/Forja/Motor/_components/CartoesNoTrabalho';

export interface CartaoDoGerenteProps {
  transactionId: number;
  enabled?: boolean;
}

export function CartaoDoGerente({ transactionId, enabled = true }: CartaoDoGerenteProps) {
  if (!transactionId) return null;
  return <CartoesNoTrabalho fonte={`/sells/${transactionId}/cartoes-do-gerente`} enabled={enabled} />;
}
