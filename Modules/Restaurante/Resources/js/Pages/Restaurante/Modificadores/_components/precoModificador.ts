// Preço do modificador entre o banco e o campo da gaveta (regra mestre de valor).
//
// O banco guarda "2.5000". A gaveta mostra em pt-BR e, ao salvar, reenvia esse TEXTO, que o servidor lê com
// Util::num_uf, o mesmo caminho do input da Blade. Para a ida e volta não mudar o valor, a conversão NÃO arredonda
// e usa sempre VÍRGULA como decimal: com vírgula o num_uf lê decimal sem ambiguidade ("12,345" = 12,345; "12.345"
// seria doze mil). Teste: tests/js/restaurante-modificador-preco.test.ts.

/** "2.5000" do banco → "2,5". Só troca o ponto decimal e tira zeros à direita: nenhum arredondamento. */
export function precoParaTela(banco: string): string {
  const [inteiro = '', decimal = ''] = banco.trim().split('.');
  const casas = decimal.replace(/0+$/, '');
  return casas ? `${inteiro},${casas}` : inteiro;
}
