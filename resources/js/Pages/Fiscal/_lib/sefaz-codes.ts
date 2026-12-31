// sefaz-codes.ts — Dicionário canônico de códigos cstat SEFAZ → label/tone/hint.
//
// Determinístico, sem IA. Rótulos pela tabela oficial (a do `SefazCstatService`); até 31/12/2026 seis diziam outra coisa.
// Referência: Manual de Orientação do Contribuinte NF-e v7.0 (CONFAZ).
//
// Tone:
//  - ok: autorizada / aceita (100, 150, 102, etc)
//  - warn: processando / requer atenção (105, 108, 109)
//  - bad: rejeitada / denegada (110, 204, 220, 539, 691, 778, 217, 301, 999)
//  - neutral: status raro / informativo

export type SefazTone = 'ok' | 'warn' | 'bad' | 'neutral';

export interface SefazCodeMeta {
  tone: SefazTone;
  label: string;
  hint: string;
}

export const SEFAZ_CODES: Record<number, SefazCodeMeta> = {
  100: { tone: 'ok', label: 'Autorizada', hint: 'NF-e autorizada com sucesso pela SEFAZ.' },
  101: { tone: 'ok', label: 'Cancelamento aceito', hint: 'Cancelamento da NF-e homologado.' },
  102: { tone: 'ok', label: 'Inutilização aceita', hint: 'Faixa de numeração inutilizada com sucesso.' },
  105: { tone: 'warn', label: 'Em processamento', hint: 'Lote em fila SEFAZ. Reconsulte em alguns segundos.' },
  108: { tone: 'warn', label: 'Serviço paralisado', hint: 'SEFAZ está temporariamente fora do ar. Aguardar.' },
  109: { tone: 'warn', label: 'Paralisada sem previsão', hint: 'A SEFAZ está fora do ar, sem previsão.' },
  110: { tone: 'bad', label: 'Uso denegado', hint: 'A SEFAZ negou o uso da nota por pendência no cadastro fiscal da empresa ou do cliente.' },
  150: { tone: 'ok', label: 'Autorizada fora do prazo', hint: 'Autorizada com emissão extemporânea (acima de 24h).' },
  204: { tone: 'bad', label: 'Duplicidade', hint: 'NF-e já autorizada anteriormente (mesmo número/série/CNPJ).' },
  217: { tone: 'bad', label: 'Chave não consta', hint: 'NF-e não encontrada na base SEFAZ.' },
  220: { tone: 'bad', label: 'Prazo de cancelamento', hint: 'O prazo para cancelar esta nota já passou.' },
  301: { tone: 'bad', label: 'Uso denegado', hint: 'Irregularidade fiscal da empresa que emite.' },
  539: { tone: 'bad', label: 'Número duplicado', hint: 'Já existe nota com este número e série, com outra chave.' },
  691: { tone: 'bad', label: 'Chave diverge do EPEC', hint: 'A chave da nota é diferente da registrada em contingência.' },
  778: { tone: 'bad', label: 'NCM inexistente', hint: 'O NCM de um produto não existe na tabela da Receita.' },
  999: { tone: 'bad', label: 'Erro na SEFAZ', hint: 'A SEFAZ devolveu um erro fora da lista dela.' },
};

export function sefazTone(code: number | string): SefazTone {
  const n = typeof code === 'number' ? code : parseInt(code, 10);
  return SEFAZ_CODES[n]?.tone ?? 'neutral';
}

export function sefazLabel(code: number | string): string {
  const n = typeof code === 'number' ? code : parseInt(code, 10);
  return SEFAZ_CODES[n]?.label ?? `Status ${code}`;
}

export function sefazHint(code: number | string): string {
  const n = typeof code === 'number' ? code : parseInt(code, 10);
  return SEFAZ_CODES[n]?.hint ?? '';
}
