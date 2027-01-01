// jana-sugere.ts — "Jana sugere" da gaveta da NF-e: o que fazer quando a SEFAZ não aceitou a nota (UC-FNFE-95).
//
// O texto segue a tabela oficial de códigos da SEFAZ, a mesma do selo da nota (`SefazCstatService`,
// tabela do pacote nfephp-org/sped-nfe). Até 2026-12-18 havia aqui um mapa escrito à mão que
// contradizia o selo em 3 de 5 códigos: o 220 ("prazo de cancelamento") mandava inutilizar e
// retransmitir, o 691 (chave diverge do EPEC) falava em NCM e o 778 (NCM inexistente) falava em CST/CFOP.
//
// Os textos ficam em `resources/dados/recusas-da-nota.json`, que o servidor também lê (`RecusaDaNota`, as janelas de emitir):
// um dicionário só para a gaveta, a venda e o lote (UC-FNFE-148).
//
// Só entram códigos que chegam à NOTA: o `cstat` da nota vem do retorno da emissão. Rejeição de
// cancelamento ou de carta de correção (como o 220) fica no evento, não na nota.
//
// Sem LLM: o texto é fixo por código, para o operador e a contadora lerem sempre a mesma coisa.

import recusas from '../../../../dados/recusas-da-nota.json';

/** De quem é a pendência numa nota denegada (uso negado pela SEFAZ). */
export type Pendencia = 'empresa' | 'cliente' | 'indefinida';

export type SugestaoAcao =
  | 'retransmitir'
  | 'abrir-venda'
  | 'abrir-produto'
  | 'abrir-cliente'
  | 'avisar-cliente'
  | 'abrir-empresa'
  | 'abrir-certificado'
  | 'abrir-tributacao'
  | 'avisar-equipe';

export interface Sugestao {
  titulo: string;
  passos: string[];
  /** Passos que dependem da venda (retransmitir, emitir por ela). Nota sem venda ligada não os mostra. */
  passosComVenda?: string[];
  acoes: SugestaoAcao[];
}

/** Códigos de uso denegado (a nota fica registrada como denegada, o número fica usado). */
export const DENEGACAO = [110, 205, 301, 302, 303];

/** De quem é a pendência: pelo código quando ele diz, senão pelo texto que a SEFAZ devolveu. */
export function pendenciaDenegacao(cstat: number, motivo: string | null): Pendencia {
  if (cstat === 301) return 'empresa';
  if (cstat === 302 || cstat === 303) return 'cliente';
  const m = (motivo ?? '').toLowerCase();
  if (m.includes('destinat')) return 'cliente';
  if (m.includes('emitente')) return 'empresa';
  return 'indefinida';
}

const TEXTOS = recusas.sefaz as unknown as Record<string, Sugestao>;

/** Telas de endereço fixo onde a pessoa corrige: o mesmo nome e link que o servidor manda. */
export const DESTINO: Partial<Record<SugestaoAcao, { label: string; url: string }>> = {
  'abrir-empresa': recusas.destinos.empresa,
  'abrir-certificado': recusas.destinos.certificado,
  'abrir-tributacao': recusas.destinos.tributacao,
};

/** Número do item que a SEFAZ apontou no motivo (`[nItem:3]`), ou null. */
export function itemDoMotivo(motivo: string | null): number | null {
  const m = /\[nItem:\s*(\d+)\]/i.exec(motivo ?? '');
  return m ? Number(m[1]) : null;
}

/**
 * A sugestão para a nota, ou null quando não há o que sugerir para este código.
 * `modelo`: 55 (NF-e) ou 65 (NFC-e). Só muda o texto do 781, que fala da habilitação para NFC-e.
 */
export function sugestaoSefaz(cstat: number, motivo: string | null, modelo?: number): Sugestao | null {
  if (DENEGACAO.includes(cstat)) {
    const quem = pendenciaDenegacao(cstat, motivo);
    const chave = cstat === 303 ? '303' : quem === 'indefinida' ? 'denegada' : `denegada-${quem}`;
    return TEXTOS[chave] ?? null;
  }

  return TEXTOS[`${cstat}-${modelo ?? ''}`] ?? TEXTOS[String(cstat)] ?? null;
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
