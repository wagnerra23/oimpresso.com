// O resultado de um trabalho da Jana como planilha para baixar. Ponto e vírgula e BOM: é assim que o
// Excel em português abre certo.

import type { TabelaDoTrabalhoLongo } from '../../../../../../Modules/Forja/Resources/js/Pages/Forja/Motor/_components/ResultadoDoTrabalhoLongo';

function celula(v: string): string {
  // Texto que começa com = + - @ o Excel executa como fórmula; número negativo não é fórmula.
  const seguro = /^[=+\-@\t\r]/.test(v) && !/^-?[\d.,\s%]+$/.test(v) ? `'${v}` : v;
  return /[;"\r\n]/.test(seguro) ? `"${seguro.replace(/"/g, '""')}"` : seguro;
}

export function montarPlanilha(tabelas: TabelaDoTrabalhoLongo[]): string {
  const linhas = tabelas.flatMap((t, i) => [...(i > 0 ? [[]] : []), [t.titulo], t.colunas, ...t.linhas]);
  return linhas.map((l) => l.map((v) => celula(String(v ?? ''))).join(';')).join('\r\n');
}

export function baixarPlanilha(titulo: string, tabelas: TabelaDoTrabalhoLongo[]) {
  const url = URL.createObjectURL(new Blob(['\uFEFF' + montarPlanilha(tabelas)], { type: 'text/csv;charset=utf-8' }));
  const a = document.createElement('a');
  a.href = url;
  a.download = `${titulo.replace(/[\\/:*?"<>|]+/g, ' ').trim().slice(0, 80) || 'resultado'}.csv`;
  a.click();
  window.setTimeout(() => URL.revokeObjectURL(url), 1000);
}
