// GTIN: o código de barras do fabricante (EAN-13, EAN-8, UPC-A e GTIN-14). Só a conta do dígito, para
// avisar na tela. Quem decide se o código vale, com o prefixo do país, é o servidor
// (App\Domain\Produto\CodigoDeBarras), a mesma regra da nota fiscal.

/** Dígito verificador GS1: pesos 3 e 1 alternados, da direita para a esquerda. */
export function digitoVerificadorGtin(corpo: string): number {
  let soma = 0;
  for (let i = 0; i < corpo.length; i++) {
    const digito = corpo.charCodeAt(corpo.length - 1 - i) - 48;
    soma += i % 2 === 0 ? digito * 3 : digito;
  }
  return (10 - (soma % 10)) % 10;
}

/** Tem 8, 12, 13 ou 14 números. */
export function temTamanhoDeGtin(codigo: string): boolean {
  return /^(\d{8}|\d{12,14})$/.test(codigo);
}

/** O código é um GTIN: tamanho certo e último dígito que confere. */
export function ehGtin(codigo: string | null | undefined): boolean {
  const texto = String(codigo ?? '').trim();
  return temTamanhoDeGtin(texto) && digitoVerificadorGtin(texto.slice(0, -1)) === texto.charCodeAt(texto.length - 1) - 48;
}
