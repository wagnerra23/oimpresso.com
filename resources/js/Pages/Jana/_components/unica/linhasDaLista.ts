// As linhas da lista de assuntos (UC-JUNICA-89; protótipo jana-unica-page.jsx, `lista()`): cada decisão,
// tarefa, aviso e conversa da pessoa vira uma linha com módulo, importância e estado. Só conta: não desenha.
//
// Ordem: só por chegada, o último em cima ([W] 2026-12-30: "é por ordem de chegada os assuntos tudo
// igual"). Urgente não sobe, concluída não desce, e decidir, adiar ou abrir não muda o lugar de ninguém.

import type { MeuChamado } from '@/Lib/chamados';
import type { ConversaResumo } from '@/Components/cockpit/shared';
import type { AssuntoDaJana } from './AssuntosNaLista';
import { tituloDoAviso } from './tituloDoAviso';
import type { Cartao, TrabalhoDoGerente } from './motor';
import { comAEquipe, type PartesDoDono } from './partesDoDono';
import { desfecho, jaVista } from './terminadas';
import { tituloSemValor } from './tituloDoCartao';

export type Estado = 'nova' | 'esperando' | 'trabalhando' | 'pronta' | 'adiada' | 'concluida' | 'travada';
export type Modulo = { chave: string; nome: string };

export type Alvo =
  | { tipo: 'decisao'; id: number; conversa: number | null }
  | { tipo: 'conversa'; id: string }
  | { tipo: 'trabalho'; trabalho: TrabalhoDoGerente }
  /** Um chamado que a própria pessoa abriu. */
  | { tipo: 'chamado'; id: number }
  /** Um chamado que espera o dono da plataforma, no canal Chamados. */
  | { tipo: 'canal'; id: number }
  | { tipo: 'tarefas' };

export type Linha = {
  chave: string;
  modulo: Modulo;
  titulo: string;
  estado: Estado;
  importancia: 'urgente' | 'hoje' | null;
  /** Quando chegou, em ms; `null` quando o servidor não disse. */
  chegou: number | null;
  alvo: Alvo;
  arquivada?: boolean;
  /** Assunto que só aparece quando a pessoa procura por ele. */
  soNaBusca?: boolean;
};

const CONVERSA: Modulo = { chave: 'conversa', nome: 'Conversa' };
const DA_JANA: Modulo = { chave: 'jana', nome: 'Tarefa da Jana' };
const AVISO: Modulo = { chave: 'aviso', nome: 'Aviso' };
const RECADO: Modulo = { chave: 'recado', nome: 'Recado' };
const CHAMADOS: Modulo = { chave: 'assunto-Chamados', nome: 'Chamados' };

/** O que o dono da plataforma decide no canal Chamados (só o que a lista usa). */
export type ChamadoADecidir = { id: number; etapa: 'comecar' | 'entrega'; titulo: string; chegou_em?: string | null };

/** O título diz o que a equipe fez; o texto do relato fica dentro. */
export const tituloDoChamado = (c: MeuChamado) =>
  c.situacao === 'pergunta' ? `A equipe tem uma pergunta sobre o chamado ${c.id}` : c.situacao === 'fim' ? `Seu chamado ${c.id} foi respondido` : `O prazo do chamado ${c.id} mudou`;

const ms = (iso?: string | null) => {
  const v = iso ? Date.parse(iso.length === 10 ? `${iso}T00:00:00` : iso) : NaN;
  return Number.isNaN(v) ? null : v;
};

export function estadoDaDecisao(c: Cartao, abertas: ReadonlySet<string>): Estado {
  if (c.status === 'proposta') return abertas.has(`d:${c.id}`) ? 'esperando' : 'nova';
  if (c.status === 'parqueada') return 'adiada';
  // "Fora do horário comercial" também é `parado`, mas sai sozinho: só trava o que pede a pessoa.
  if (c.falha_envio || (c.estado?.chave === 'parado' && c.estado.precisa_de_voce)) return 'travada';
  return c.estado?.precisa_de_voce ? 'esperando' : 'concluida';
}

export function estadoDoTrabalho(t: TrabalhoDoGerente, vistas: string[]): Estado {
  if (t.estado === 'trabalhando') return 'trabalhando';
  const fim = desfecho(t);
  if (fim && fim !== 'parei' && !jaVista(t, vistas)) return 'pronta';
  if (t.estado === 'precisa_de_voce') return 'esperando';
  if (t.estado === 'parado' && !t.trabalho_longo?.cancelado) return t.pode_retomar ? 'adiada' : 'travada';
  return 'concluida';
}

export type Fontes = {
  /** Só para o dono; `null` enquanto não chegou e para quem não é o dono. */
  dono: PartesDoDono | null;
  /** O que o dono pegou da equipe e o servidor ainda grava. */
  pegadas?: ReadonlySet<number>;
  /** Os cartões de quem responde por uma área (UC-JUNICA-85). */
  doResponsavel?: Cartao[];
  /** Os chamados que a pessoa abriu e os que esperam o dono da plataforma (UC-JUNICA-94). */
  chamados?: MeuChamado[];
  chamadosADecidir?: ChamadoADecidir[];
  assuntos: AssuntoDaJana[];
  recentes: ConversaResumo[];
  /** O que a pessoa já abriu nesta lista, guardado no navegador. */
  abertas: ReadonlySet<string>;
  vistas: string[];
};

export function linhasDaLista({ dono, pegadas, doResponsavel = [], chamados = [], chamadosADecidir = [], assuntos, recentes, abertas, vistas }: Fontes): Linha[] {
  const linhas: Linha[] = [];

  const minhas = (dono?.propostas ?? []).filter((c) => !comAEquipe(c) || pegadas?.has(c.id));
  for (const c of [...minhas, ...(dono?.decididas ?? []), ...doResponsavel]) {
    const a = assuntos.find((x) => x.decisoes?.includes(c.acao));
    const estado = estadoDaDecisao(c, abertas);
    const encerrada = estado === 'concluida' || estado === 'adiada';
    linhas.push({
      chave: `d:${c.id}`,
      modulo: a ? { chave: `assunto-${a.nome}`, nome: a.nome } : RECADO,
      titulo: tituloSemValor(c.titulo),
      estado,
      importancia: encerrada ? null : c.aviso === 'imediato' ? 'urgente' : c.aviso === 'resumo' ? 'hoje' : null,
      chegou: ms(c.chegou_em ?? c.ciclo_data),
      // A decidida e a adiada do dono moram em Tarefas, onde dá para trazer de volta; o resto, na conversa.
      alvo: encerrada && dono ? { tipo: 'tarefas' } : { tipo: 'decisao', id: c.id, conversa: a?.conversa_id ?? null },
    });
  }

  for (const t of dono?.trabalhos ?? []) {
    // A que só espera cartões já aparece pelos cartões: não conta duas vezes.
    if (t.estado === 'precisa_de_voce' && !t.pode_marcar_feito && !t.trabalho_longo?.relatorio) continue;
    linhas.push({ chave: `t:${t.id}`, modulo: DA_JANA, titulo: t.titulo, estado: estadoDoTrabalho(t, vistas), importancia: null, chegou: ms(t.criado_em), alvo: { tipo: 'trabalho', trabalho: t } });
  }

  for (const c of chamados) {
    // Recebido e em andamento não são resposta: só entram quando a equipe fala.
    if (c.situacao !== 'pergunta' && !c.nova && !(c.situacao === 'fim' && c.resposta)) continue;
    linhas.push({ chave: `ch:${c.id}`, modulo: CHAMADOS, titulo: tituloDoChamado(c), estado: c.situacao === 'pergunta' ? 'esperando' : c.nova ? 'nova' : 'concluida', importancia: null, chegou: ms(c.respondido_em ?? c.quando), alvo: { tipo: 'chamado', id: c.id } });
  }

  for (const c of chamadosADecidir) {
    const chave = `cd:${c.id}:${c.etapa}`;
    linhas.push({ chave, modulo: CHAMADOS, titulo: c.titulo, estado: c.etapa === 'entrega' ? 'pronta' : abertas.has(chave) ? 'esperando' : 'nova', importancia: null, chegou: ms(c.chegou_em), alvo: { tipo: 'canal', id: c.id } });
  }

  for (const a of dono?.avisos ?? []) {
    const chave = `a:${a.id}:${a.data_ref}`;
    linhas.push({ chave, modulo: AVISO, titulo: tituloDoAviso(a), estado: abertas.has(chave) ? 'concluida' : 'nova', importancia: null, chegou: ms(a.data_ref), alvo: { tipo: 'tarefas' } });
  }

  for (const a of assuntos) {
    linhas.push({
      chave: `s:${a.id}`,
      // O de partida filtra junto com as decisões dele; os que a pessoa criou ficam num módulo só, Assuntos.
      modulo: { chave: a.meu ? 'assunto' : `assunto-${a.nome}`, nome: 'Assunto' },
      titulo: a.nome,
      estado: 'concluida',
      importancia: null,
      chegou: ms(a.ultima_em ?? a.criado_em),
      alvo: { tipo: 'conversa', id: String(a.conversa_id) },
      // Assunto de partida sem conversa nenhuma não ocupa a lista; o que a pessoa criou, sim.
      soNaBusca: !a.meu && !a.ultima_em,
    });
  }

  // A conversa de hoje é a ativa mais nova (Conversa::abertaDe): aparece mesmo vazia, porque é o "Tudo".
  const deHoje = recentes.find((c) => c.status !== 'arquivada')?.id;
  for (const c of recentes) {
    if (c.tem_pergunta === false && c.id !== deHoje) continue;
    linhas.push({ chave: `c:${c.id}`, modulo: CONVERSA, titulo: c.titulo, estado: 'concluida', importancia: null, chegou: ms(c.ultima_em ?? c.iniciada_em), alvo: { tipo: 'conversa', id: c.id }, arquivada: c.status === 'arquivada' });
  }

  // Sem hora de chegada fica por último. Empate: a ordem em que veio.
  return linhas.sort((x, y) => (y.chegou ?? -1) - (x.chegou ?? -1));
}

/** O filtro da lista (UC-JUNICA-91): um estado, ou as arquivadas, e um módulo. */
export type Filtro = { estado: Estado | 'arquivadas' | null; modulo: string | null };
export const SEM_FILTRO: Filtro = { estado: null, modulo: null };

export const nomeNoFiltro = (chave: string, nome: string) => (chave === 'assunto' ? 'Assuntos' : chave === 'conversa' ? 'Conversas' : chave.replace(/^assunto-/, '') === chave ? nome : chave.slice('assunto-'.length));

/** Os módulos presentes, na ordem em que aparecem, com Conversas por último. */
export function modulosDe(linhas: Linha[]): { chave: string; nome: string; total: number }[] {
  const m = new Map<string, { chave: string; nome: string; total: number }>();
  for (const { modulo: x } of linhas) m.set(x.chave, { chave: x.chave, nome: nomeNoFiltro(x.chave, x.nome), total: (m.get(x.chave)?.total ?? 0) + 1 });
  return [...m.values()].sort((a, b) => Number(a.chave === 'conversa') - Number(b.chave === 'conversa'));
}

const meiaNoite = (t: number) => new Date(t).setHours(0, 0, 0, 0);

/** "Hoje", "Ontem", o dia da semana até seis dias atrás, e a data depois disso. */
export function rotuloDoDia(chegou: number | null, agora = Date.now()): string {
  if (chegou === null) return 'Sem data';
  const dias = Math.round((meiaNoite(agora) - meiaNoite(chegou)) / 86_400_000);
  if (dias <= 0) return 'Hoje';
  if (dias === 1) return 'Ontem';
  const d = new Date(chegou);
  if (dias <= 6) {
    const s = d.toLocaleDateString('pt-BR', { weekday: 'long' });
    return s.charAt(0).toUpperCase() + s.slice(1);
  }
  const esteAno = d.getFullYear() === new Date(agora).getFullYear();
  return d.toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit', year: esteAno ? undefined : 'numeric' });
}

export function porDia(linhas: Linha[], agora = Date.now()): { dia: string; linhas: Linha[] }[] {
  const grupos = new Map<string, Linha[]>();
  for (const l of linhas) {
    const dia = rotuloDoDia(l.chegou, agora);
    grupos.set(dia, [...(grupos.get(dia) ?? []), l]);
  }
  return [...grupos].map(([dia, ls]) => ({ dia, linhas: ls }));
}

// O que a pessoa já abriu: comodidade deste navegador, como o "já vi" de `terminadas.ts`. Sem ele, a
// linha só volta a aparecer como nova.
const CHAVE = 'oimpresso.jana.abertas';

export function lerAbertas(): Set<string> {
  try {
    const v: unknown = JSON.parse(window.localStorage.getItem(CHAVE) ?? '[]');
    return new Set(Array.isArray(v) ? v.map(String) : []);
  } catch {
    return new Set();
  }
}

export function guardarAberta(chave: string): Set<string> {
  const novas = [...lerAbertas().add(chave)].slice(-500);
  try {
    window.localStorage.setItem(CHAVE, JSON.stringify(novas));
  } catch {
    // navegador sem localStorage: a linha volta como nova na próxima visita
  }
  return new Set(novas);
}
