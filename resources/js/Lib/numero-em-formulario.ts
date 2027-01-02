/**
 * Com anexo, a venda vai como formulário e todo número vira texto. O servidor lê "1.125" como mil cento e vinte e cinco (ponto e três
 * algarismos é milhar em português): 1,125 m² gravava 1125, e 5,093% gravava 5093%. Com uma casa a mais, "1.1250", ele lê a fração.
 */
export function numerosDoFormulario<T>(valor: T): T {
  if (typeof valor === 'number') {
    return (/^-?\d+\.\d{3}$/.test(String(valor)) ? valor.toFixed(4) : valor) as T;
  }
  if (Array.isArray(valor)) return valor.map(numerosDoFormulario) as T;
  if (valor !== null && typeof valor === 'object' && Object.getPrototypeOf(valor) === Object.prototype) {
    return Object.fromEntries(Object.entries(valor).map(([k, v]) => [k, numerosDoFormulario(v)])) as T;
  }
  return valor; // arquivo, texto, nulo
}
