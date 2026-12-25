// Outra pessoa mudou o cadastro enquanto esta tela estava aberta (App\Support\MesmaVersao). Pergunta
// antes de gravar por cima; quem diz não continua com o que digitou na tela.
export function gravarPorCima(erros?: Record<string, string | undefined>): boolean {
  return Boolean(erros?._versao) && window.confirm(`${erros?._versao} Salvar a sua por cima?`);
}
