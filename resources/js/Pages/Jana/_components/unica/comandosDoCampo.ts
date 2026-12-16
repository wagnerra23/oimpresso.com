// Comandos que o campo da tela única resolve sem a IA (UC-JUNICA-50; âncora `jana-tela-unica.html`, `mandou`).
// Só os que o motor não atende pela conversa: "pare" e "volte" (o motor responde "use o botão") e o
// "aprova"/"manda" curto, que nunca aprova. "Lembra que…", lembrete, rotina e tarefa seguem para a Jana,
// que os repassa ao motor. Tudo só para o dono: é ele quem tem decisão e pausa.

export type Comando = { resposta: string; pausar?: boolean };

const PARE = /^(?:pare|para|pausa|pausar|pause)(?: tudo)?[.!]?$/i;
const VOLTE = /^(?:pode )?(?:volte|voltar|volta)(?: a trabalhar)?[.!]?$/i;
// Mais estreito que o protótipo de propósito: "manda a segunda via pro João" é pedido, não aprovação.
const APROVA =
  /^(?:pode (?:mandar|enviar|aprovar)|manda|mande|aprova|aprove|aprovado|confirmo|confirma)(?: (?:isso|essa|esta|ela|a mensagem|já|agora|sim))?[.!]?$/i;

export const RESPOSTAS = {
  aprovar: 'Para aprovar, toque em Sim na mensagem. Assim nada sai por engano.',
  parei: 'Parei. Respondo, mas não faço nada sozinha até você mandar voltar.',
  jaParada: 'Já estou em pausa. Para eu voltar, diga "volte".',
  voltei: 'Voltei a trabalhar.',
  jaTrabalhando: 'Já estou trabalhando.',
} as const;

export function comandoDoCampo(texto: string, emPausa: boolean): Comando | null {
  const t = texto.trim().replace(/\s+/g, ' ');
  if (PARE.test(t)) return emPausa ? { resposta: RESPOSTAS.jaParada } : { resposta: RESPOSTAS.parei, pausar: true };
  if (VOLTE.test(t)) return emPausa ? { resposta: RESPOSTAS.voltei, pausar: false } : { resposta: RESPOSTAS.jaTrabalhando };
  if (APROVA.test(t)) return { resposta: RESPOSTAS.aprovar };
  return null;
}
