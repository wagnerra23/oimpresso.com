// A loja que emite com o próprio CNPJ (UC-FCFG-39): o que o servidor manda e o que falta para ela emitir.
export interface Loja {
  id: number;
  nome: string;
  cnpj: string | null;
  cidade: string;
  faltaNoCadastro: string[];
  emissora: { serie_nfe: string | null; serie_nfce: string | null; crt: number | null; ambiente: number; incompleta: string | null } | null;
  endereco: { logradouro: string; numero: string; bairro: string; cep: string };
  outroTitular: boolean;
  certificado: { validoAte: string; vencido: boolean } | null;
}
export interface LojasEmissoras { lojas: Loja[]; serieSugerida: string }

/** O que falta para esta loja emitir, em uma frase; nulo = pronta. */
export function oQueFalta(l: Loja): string | null {
  if (l.faltaNoCadastro.length > 0) return `Falta no cadastro da loja: ${l.faltaNoCadastro.join(', ')}.`;
  if (l.emissora?.incompleta) return l.emissora.incompleta;
  if (l.certificado?.vencido) return `O certificado venceu em ${l.certificado.validoAte}. Envie o novo.`;
  if (l.emissora && l.outroTitular && !l.certificado) return 'Falta o certificado digital desta loja. Sem ele as notas dela não saem.';
  return null;
}
