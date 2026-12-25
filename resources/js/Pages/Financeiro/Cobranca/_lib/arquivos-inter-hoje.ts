// O passo de hoje na troca de arquivos com o Inter, em uma frase para a Cobrança (UC-COB-24).
// Contrato: Modules/PaymentGateway/Services/Cnab/Inter/InterPassoDoDia.php :: resumo().
import { brl } from './cobranca-shared';

interface Soma { boletos: number; total_centavos: number }

export interface ArquivosInter {
  conta_id: number;
  passo: 'enviar' | 'confirmar' | 'pagamentos' | 'corrigir' | 'em_dia' | 'vazio';
  enviar: Soma & { baixas: number; vencidos: number };
  confirmar: Soma;
  pagamentos: Soma;
  recusados: { total: number };
  falta_retorno: boolean;
}

export interface FaltaHoje { titulo: string; texto: string; botao: string; passo?: 1 | 2 | 3; urgente?: boolean }

const boletos = (n: number) => `${n} ${n === 1 ? 'boleto' : 'boletos'}`;

export function oQueFaltaHoje(c: ArquivosInter): FaltaHoje | null {
  // O lembrete espera pelo retorno: ele vem antes de tudo.
  if (c.falta_retorno) {
    return {
      titulo: 'Hoje no Inter: falta o retorno do dia',
      texto: `${boletos(c.pagamentos.boletos)} em aberto, ${brl(c.pagamentos.total_centavos / 100)}. Os lembretes de hoje esperam por ele, para não cobrar quem já pagou.`,
      botao: 'Trazer o retorno', passo: 3, urgente: true,
    };
  }
  switch (c.passo) {
    case 'enviar': {
      const { boletos: n, baixas, vencidos, total_centavos: total } = c.enviar;
      if (n > 0) {
        return { titulo: 'Hoje no Inter: enviar os boletos ao banco', texto: `${boletos(n)}, ${brl(total / 100)}, ainda não ${n === 1 ? 'chegou' : 'chegaram'} ao banco. Sem isso, o cliente não recebe o boleto.`, botao: 'Enviar ao banco', passo: 1 };
      }
      return baixas > 0
        ? { titulo: 'Hoje no Inter: pedir os cancelamentos', texto: `${baixas} ${baixas === 1 ? 'cancelamento espera' : 'cancelamentos esperam'} ir no próximo arquivo.`, botao: 'Enviar ao banco', passo: 1 }
        : { titulo: 'Hoje no Inter: boletos vencidos na fila', texto: `${boletos(vencidos)} ${vencidos === 1 ? 'venceu' : 'venceram'} antes de ir ao banco.`, botao: 'Resolver', passo: 1 };
    }
    case 'confirmar':
      return { titulo: 'Hoje no Inter: trazer a confirmação', texto: `${boletos(c.confirmar.boletos)}, ${brl(c.confirmar.total_centavos / 100)}, ${c.confirmar.boletos === 1 ? 'espera' : 'esperam'} a resposta do banco para ter a linha digitável.`, botao: 'Trazer a confirmação', passo: 2 };
    case 'corrigir':
      return { titulo: 'Inter: boletos recusados', texto: `${boletos(c.recusados.total)} ${c.recusados.total === 1 ? 'precisa' : 'precisam'} de correção para ir de novo ao banco.`, botao: 'Corrigir' };
    default:
      return null;
  }
}
