// O chamado como a equipe o lê (SinalController::paraTela) e os textos que mais de uma parte da tela usa.

export type Situacao = 'pending' | 'triaged' | 'closed';

/** Uma ação feita no chamado, da mais nova para a mais antiga. */
export interface Movimento {
  id: number;
  acao: string;
  motivo: string | null;
  tarefa: string | null;
  quem: string | null;
  quando: string | null;
}

export interface Chamado {
  id: number;
  /** Nome da empresa do chamado — só aparece na caixa de todas as empresas (UC-VOZ-15). */
  empresa: string | null;
  quando: string | null;
  /** Até quando responder, na empresa que ligou o prazo por gravidade (UC-VOZ-41). */
  responder_ate?: string | null;
  autor: string | null;
  /** O relato tem usuário: dá para perguntar e a resposta chega a alguém. */
  tem_quem_ouca: boolean;
  /** Veio do WhatsApp e a pessoa recebe por lá (UC-VOZ-43). */
  pelo_whatsapp?: boolean;
  /** Aprovado, com a correção ainda fora do ar. */
  espera_publicar?: boolean;
  texto: string;
  onde: string | null;
  /** `data-screen-label` da tela, enviado pelo botão "Reclamar ou sugerir" (UC-VOZ-14). */
  tela: string | null;
  modulo: string | null;
  /** problema | sugestao | elogio — nulo nos relatos anteriores ao botão. */
  tipo: string | null;
  /** sistema | whatsapp | web_form — por onde o chamado entrou (ADR 0495). */
  canal: string | null;
  documento: string | null;
  fotos: string[];
  severidade: number | null;
  status: Situacao;
  us: string | null;
  resposta: string | null;
  /** De quem se espera a próxima palavra: `pessoa` ainda não respondeu, `equipe` já pode ler. */
  vez: 'pessoa' | 'equipe' | null;
  quem_faz: string | null;
  /** A tarefa saiu da fila: alguém já está nela. */
  comecou: boolean;
  espera_decisao: boolean;
  historico: Movimento[];
}

export const URGENTE = 4;
export const juntar = (partes: Array<string | null | undefined | false>) => partes.filter(Boolean).join(' · ');

export const fmtQuando = (iso: string | null) =>
  iso ? new Date(iso).toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' }) : '—';

export function idade(iso: string | null): string {
  if (!iso) return '';
  const h = Math.round((Date.now() - new Date(iso).getTime()) / 36e5);
  if (h < 1) return 'agora';
  if (h < 24) return `há ${h} h`;
  const d = Math.round(h / 24);
  return d === 1 ? 'há 1 dia' : `há ${d} dias`;
}

/** Como terminou: o rótulo do último fechamento. */
export const fimDe = (c: Chamado) =>
  c.historico.find((m) => m.acao === 'fechado' || m.acao === 'concluido')?.motivo ?? 'Resolvido';

export function andamento(c: Chamado): string {
  if (c.espera_publicar) return 'Aprovado, espera entrar no ar';
  if (c.espera_decisao) return 'Espera a decisão na Jana';
  if (!c.quem_faz) return 'Esperando alguém da equipe pegar';
  const claude = c.quem_faz === 'claude';
  if (!c.comecou) return `Na fila ${claude ? 'do Claude' : `de ${c.quem_faz}`}`;
  return `${claude ? 'O Claude' : c.quem_faz} está resolvendo`;
}

export const textoDoMovimento = (m: Movimento) =>
  ({
    aceito: 'Aceito',
    recusado: `Voltou para a Entrada${m.motivo ? `: ${m.motivo}` : ''}`,
    concluido: `Concluído${m.motivo ? `: ${m.motivo.toLowerCase()}` : ''}`,
    retomado: 'Voltou a andar',
    fechado: `Fechado${m.motivo ? `: ${m.motivo.toLowerCase()}` : ''}`,
    reaberto: 'Voltou para a Entrada',
    perguntou: 'Pergunta enviada',
    respondeu: 'Quem relatou respondeu',
    voltou: 'Quem relatou disse que ainda não resolveu',
  })[m.acao] ?? m.acao;

/** Título proposto: só o tipo e a tela, nunca o texto do cliente. */
export const tituloSugerido = (c: Chamado) =>
  c.tela || c.modulo ? `${c.tipo === 'sugestao' ? 'Avaliar a sugestão sobre' : 'Corrigir o problema em'} ${c.tela || c.modulo}` : '';
