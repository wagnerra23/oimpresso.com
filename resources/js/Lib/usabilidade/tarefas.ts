// Regras de INÍCIO e FIM de cada tarefa medida (uso real).
//
// A LISTA de telas por tarefa NÃO mora aqui: vem do servidor pelo share do
// Inertia (`usabilidade.tarefas`, fonte config/usabilidade.php), e o endpoint
// recusa tarefa/tela fora dela. Aqui fica só o comportamento:
//   - `inicio: 'tela'`    → a tentativa nasce ao entrar numa das telas;
//   - `inicio: 'dialogo'` → nasce no 1º clique/digitação dentro do diálogo que
//                           a função `noDialogo` reconhece (a tela tem outros usos);
//   - `conclui`           → visita Inertia não-GET para esta URL, respondida sem
//                           erro de validação, conclui a tentativa.
// Nada aqui lê conteúdo de campo: a única leitura de texto é o título FIXO do
// diálogo de baixa ("Receber lançamento" × "Pagar lançamento"), que é rótulo da UI.

export type RegraTarefa = {
  inicio: 'tela' | 'dialogo';
  conclui: RegExp;
  noDialogo?: (alvo: Element) => boolean;
};

/** Diálogo de baixa do Financeiro (FinBaixaSheet) no modo "Receber". */
function noDialogoDeReceber(alvo: Element): boolean {
  const dialogo = alvo.closest('[data-contract="dialogo-de-baixa"]');
  if (!dialogo) return false;
  const titulo = dialogo.querySelector('h2')?.textContent ?? '';
  return titulo.trim().startsWith('Receber');
}

export const REGRAS_DAS_TAREFAS: Record<string, RegraTarefa> = {
  // Sells/Create grava em POST /pos (e /sells no legado); Create V3 em POST /pos.
  venda_balcao: { inicio: 'tela', conclui: /^\/(pos|sells)\/?$/ },
  // Cliente/Create grava em POST /contacts (ou no destino informado pela tela).
  cliente_novo: { inicio: 'tela', conclui: /^\/(contacts|cliente)(\/|$)/ },
  // FinBaixaSheet grava em POST /financeiro/unificado/{id}/baixar.
  receber_titulo: {
    inicio: 'dialogo',
    conclui: /^\/financeiro\/unificado\/\d+\/baixar\/?$/,
    noDialogo: noDialogoDeReceber,
  },
  // OficinaAuto/ServiceOrders/Create grava em POST /oficina-auto/ordens-servico.
  os_oficina: { inicio: 'tela', conclui: /^\/oficina-auto\/ordens-servico\/?$/ },
};
