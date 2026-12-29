// Os dois códigos do produto. O SKU é o da empresa; o EAN, o de barras que vem de fábrica
// (UC-PCAD-44 e UC-PEDIT-45). O EAN vai na nota fiscal e é o que o leitor acha na venda. Com ele em
// branco, vale o SKU que já é um EAN: era onde ele ficava antes de ter campo próprio.
//
// O "Tipo de código de barras" é outra coisa: diz como desenhar o SKU na etiqueta (UC-PCAD-17 e
// UC-PEDIT-15 · CU-PROD-18 do SDD). Com EAN-13, EAN-8 ou UPC-A, a biblioteca da etiqueta
// (milon/barcode v13.1) recusa SKU com letra e SKU com o último dígito errado: a etiqueta não sai.
// Código mais curto ela completa com zeros. Esse aviso não impede salvar.
import type { KeyboardEvent } from 'react';
import { digitoVerificadorGtin, ehGtin, temTamanhoDeGtin } from '@/Lib/gtin';

interface RegraGtin {
  nome: string;
  digitos: number;
}

const REGRAS: Record<string, RegraGtin> = {
  EAN13: { nome: 'EAN-13', digitos: 13 },
  EAN8: { nome: 'EAN-8', digitos: 8 },
  UPCA: { nome: 'UPC-A', digitos: 12 },
};

/** O aviso embaixo do EAN. O servidor recusa o mesmo ao salvar, e confere também o prefixo do país. */
export function avisoDoEan(ean: string | null | undefined): string | null {
  const codigo = String(ean ?? '').trim();
  if (codigo === '' || ehGtin(codigo)) return null;
  if (!temTamanhoDeGtin(codigo)) return 'O EAN tem 8, 12, 13 ou 14 números. Código interno vai no SKU.';
  return `O último número não confere com os outros (devia ser ${digitoVerificadorGtin(codigo.slice(0, -1))}). Confira o código de barras.`;
}

/**
 * Trocar o SKU que fazia as vezes de EAN tirava o código de barras da nota sem ninguém ver. Aqui o
 * código antigo passa para o campo EAN, à vista. SKU trocado por outro EAN continua valendo sozinho.
 */
export function eanAoTrocarSku(skuGravado: string, skuNovo: string, ean: string | null | undefined): string | null {
  return String(ean ?? '').trim() === '' && ehGtin(skuGravado) && !ehGtin(skuNovo) ? skuGravado.trim() : null;
}

/** O leitor manda Enter depois do código: na grade, vai para o EAN da linha de baixo em vez de salvar o formulário. */
export function enterNoEan(linha: number) {
  return (e: KeyboardEvent<HTMLInputElement>) => {
    if (e.key !== 'Enter') return;
    e.preventDefault();
    e.currentTarget.closest('table')?.querySelector<HTMLInputElement>(`input[aria-label="EAN ${linha + 1}"]`)?.focus();
  };
}

/** O aviso embaixo do tipo de código de barras. Nenhum para Code 128, Code 39 e UPC-E. */
export function avisoCodigoBarras(sku: string | null | undefined, tipo: string | null | undefined): string | null {
  const regra = tipo ? REGRAS[tipo] : undefined;
  const codigo = String(sku ?? '').trim();
  if (!regra || codigo === '') {
    return null;
  }
  if (!/^\d+$/.test(codigo)) {
    return `O ${regra.nome} só tem números, e este SKU tem letra ou símbolo. A etiqueta com esse tipo de código não sai.`;
  }
  if (codigo.length > regra.digitos) {
    return `O ${regra.nome} tem ${regra.digitos} dígitos, e este SKU tem ${codigo.length}.`;
  }
  if (codigo.length === regra.digitos) {
    const esperado = digitoVerificadorGtin(codigo.slice(0, -1));
    if (codigo.charCodeAt(codigo.length - 1) - 48 !== esperado) {
      return `O último dígito do ${regra.nome} não confere com os outros (devia ser ${esperado}). A etiqueta com esse tipo de código não sai.`;
    }
  }
  return null;
}
