// jana-sugere.ts — "Jana sugere" da gaveta da NF-e: o que fazer quando a SEFAZ não aceitou a nota (UC-FNFE-95).
//
// O texto segue a tabela oficial de códigos da SEFAZ, a mesma do selo da nota (`SefazCstatService`,
// tabela do pacote nfephp-org/sped-nfe). Até 2026-12-18 havia aqui um mapa escrito à mão que
// contradizia o selo em 3 de 5 códigos: o 220 ("prazo de cancelamento") mandava inutilizar e
// retransmitir, o 691 (chave diverge do EPEC) falava em NCM e o 778 (NCM inexistente) falava em CST/CFOP.
//
// Só entram códigos que chegam à NOTA: o `cstat` da nota vem do retorno da emissão. Rejeição de
// cancelamento ou de carta de correção (como o 220) fica no evento, não na nota.
//
// Sem LLM: o texto é fixo por código, para o operador e a contadora lerem sempre a mesma coisa.

/** De quem é a pendência numa nota denegada (uso negado pela SEFAZ). */
export type Pendencia = 'empresa' | 'cliente' | 'indefinida';

export type SugestaoAcao =
  | 'retransmitir'
  | 'abrir-produto'
  | 'abrir-cliente'
  | 'avisar-cliente';

export interface Sugestao {
  titulo: string;
  passos: string[];
  acoes: SugestaoAcao[];
}

/** Códigos de uso denegado (a nota fica registrada como denegada, o número fica usado). */
const DENEGACAO = [110, 205, 301, 302, 303];

/** De quem é a pendência: pelo código quando ele diz, senão pelo texto que a SEFAZ devolveu. */
export function pendenciaDenegacao(cstat: number, motivo: string | null): Pendencia {
  if (cstat === 301) return 'empresa';
  if (cstat === 302 || cstat === 303) return 'cliente';
  const m = (motivo ?? '').toLowerCase();
  if (m.includes('destinat')) return 'cliente';
  if (m.includes('emitente')) return 'empresa';
  return 'indefinida';
}

const NUMERO_USADO =
  'A nota denegada fica registrada na SEFAZ e o número fica usado: não dá para cancelar nem reaproveitar. Depois de resolver, emita uma nota nova para a venda.';

/** Número do item que a SEFAZ apontou no motivo (`[nItem:3]`), ou null. */
export function itemDoMotivo(motivo: string | null): number | null {
  const m = /\[nItem:\s*(\d+)\]/i.exec(motivo ?? '');
  return m ? Number(m[1]) : null;
}

/** A sugestão para a nota, ou null quando não há o que sugerir para este código. */
export function sugestaoSefaz(cstat: number, motivo: string | null): Sugestao | null {
  if (DENEGACAO.includes(cstat)) {
    const quem = pendenciaDenegacao(cstat, motivo);
    if (quem === 'empresa') {
      return {
        titulo: 'A SEFAZ negou a nota por pendência no cadastro fiscal da sua empresa',
        passos: [
          'A irregularidade é da empresa que emite (CNPJ ou inscrição estadual), não do cliente.',
          'Fale com o contador para regularizar a situação na SEFAZ.',
          NUMERO_USADO,
        ],
        acoes: [],
      };
    }
    if (quem === 'cliente') {
      return {
        titulo: cstat === 303
          ? 'A SEFAZ negou a nota: o cliente não está habilitado a operar na UF'
          : 'A SEFAZ negou a nota por pendência no cadastro fiscal do cliente',
        passos: [
          'A irregularidade é do cliente (CNPJ ou inscrição estadual) perante a SEFAZ.',
          'Avise o cliente: ele precisa regularizar com o contador dele.',
          'Não retransmita para este cliente antes de ele regularizar: a SEFAZ nega de novo.',
          NUMERO_USADO,
        ],
        acoes: ['avisar-cliente', 'abrir-cliente'],
      };
    }
    return {
      titulo: 'A SEFAZ negou o uso da nota',
      passos: [
        'A SEFAZ não disse se a pendência é da sua empresa ou do cliente.',
        'Peça ao contador para conferir a situação da empresa e consulte a do cliente pelo CNPJ.',
        NUMERO_USADO,
      ],
      acoes: ['abrir-cliente'],
    };
  }

  switch (cstat) {
    case 778:
      return {
        titulo: 'O NCM de um produto não existe na tabela da Receita',
        passos: [
          'A tabela de NCM muda de tempos em tempos, e um código que valia pode ter saído.',
          'Abra o produto e corrija o NCM no cadastro (8 dígitos da tabela vigente).',
          'Volte aqui e retransmita: a nota sai de novo com o NCM corrigido.',
        ],
        acoes: ['abrir-produto', 'retransmitir'],
      };
    case 539:
      return {
        titulo: 'Já existe nota autorizada com este número e série',
        passos: [
          'A SEFAZ já tem uma nota com o mesmo número e série, com outra chave. Em geral é um envio anterior que deu certo.',
          'Confira na lista se esta venda já tem outra nota autorizada antes de emitir de novo.',
          'Se não tiver, retransmita: a nota sai com um número novo.',
        ],
        acoes: ['retransmitir'],
      };
    case 691:
      return {
        titulo: 'A chave da nota não bate com a registrada em contingência (EPEC)',
        passos: [
          'A nota foi emitida em contingência, e a chave registrada no EPEC é diferente da chave do XML transmitido.',
          'A nota transmitida tem que ser a mesma registrada no EPEC: não altere os dados dela.',
          'Fale com o suporte antes de retransmitir.',
        ],
        acoes: [],
      };
    default:
      return null;
  }
}

/** Texto do aviso ao cliente de nota denegada por pendência no cadastro dele. */
export function mensagemAoCliente(nome: string, motivo: string | null): string {
  const saudacao = nome.trim() ? `Olá, ${nome.trim()}.` : 'Olá.';
  const porque = motivo?.trim() ? ` Motivo informado pela SEFAZ: "${motivo.trim()}".` : '';

  return `${saudacao} Tentamos emitir a nota fiscal da sua compra, mas a SEFAZ negou a emissão por uma pendência no cadastro fiscal de vocês (CNPJ ou inscrição estadual).${porque}`
    + ' Enquanto essa situação não for regularizada, não conseguimos emitir nota para esse cadastro.'
    + ' Pedimos que confira com o seu contador e nos avise quando estiver resolvido, para emitirmos a nota.';
}

export const ASSUNTO_AVISO_CLIENTE = 'Nota fiscal da sua compra: pendência no cadastro na SEFAZ';

export function linkEmail(email: string, assunto: string, corpo: string): string {
  return `mailto:${email}?subject=${encodeURIComponent(assunto)}&body=${encodeURIComponent(corpo)}`;
}
