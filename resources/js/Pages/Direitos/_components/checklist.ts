// Regra do checklist gratuito (US-DIREITOS-002). ESPELHO de Modules/Direitos/Services/ChecklistDireitos::avaliar:
// `sim` = todas essas respostas "sim"; `nao` = todas essas "não"; pergunta sem resposta não satisfaz.
// As respostas ficam só no navegador; nada é enviado ao servidor.
import type { DireitoChecklist } from './tipos';

export type Respostas = Record<string, boolean | undefined>;

export function avaliar(direitos: DireitoChecklist[], respostas: Respostas): DireitoChecklist[] {
  return direitos.filter((d) => d.sim.every((k) => respostas[k] === true) && d.nao.every((k) => respostas[k] === false));
}
