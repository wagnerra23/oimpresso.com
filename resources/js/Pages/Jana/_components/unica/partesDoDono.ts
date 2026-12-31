// O que o servidor manda só para o dono (contrato TelaDoDono), com os tipos das peças do motor.
// Tudo chega depois da primeira pintura: por isso cada parte pode faltar.

import type { Cartao } from './motor';
import type { ArtefatoDaJana } from './ArtefatosDaJana';
import type { AvisoCelular, Resumo, DadosDasDecisoes, RelatorioMensalDados, ValorParaConfirmar, DegrauDoTipo, Envio, EnvioPessoas, JanelaDeDesfazerDados as JanelaDeDesfazer, RegraCliente, RegraEnvio, ResultadoDaSemanaDados as ResultadoDaSemana, RotinaDoDono } from './motor';
import type { AvisoDaJana } from './AvisosDaJana';
import type { SugestaoDaJana } from './SugestoesDaJana';
import type { ItemDoRegistro } from './RegistroDaJana';
import type { QuemRespondeDados } from './resumoDeQuemResponde';

/** Um compromisso de hoje na agenda conectada do dono (UC-JUNICA-22). Sem hora = o dia todo. */
export type CompromissoDeHoje = { hora: string | null; ate: string | null; titulo: string; choque: boolean };

export type PartesDoDono = DadosDasDecisoes & {
  resumo: Resumo | null;
  semana: ResultadoDaSemana | null;
  relatorio: RelatorioMensalDados | null;
  desfazer: JanelaDeDesfazer[];
  valoresParaConfirmar: ValorParaConfirmar[];
  rotinas: RotinaDoDono[];
  emPausa: boolean;
  envio: Envio;
  envioPessoas: EnvioPessoas | null;
  regrasCliente: RegraCliente[];
  regrasEnvio: RegraEnvio[];
  degraus: DegrauDoTipo[];
  avisoCelular: AvisoCelular | null;
  /** O que a Jana terminou (UC-JUNICA-54). Chega depois, com o resto do dono. */
  artefatos?: ArtefatoDaJana[];
  /** Desvios de meta acima do corte (UC-JUNICA-45). Chega depois, com o resto do dono. */
  avisos?: AvisoDaJana[];
  sugestoes?: SugestaoDaJana[];
  /** Ajustes › Registro (UC-JUNICA-58). Só vem com a chave ligada. */
  registro?: ItemDoRegistro[];
  /** `null` quando o dono não conectou agenda. */
  agenda?: { compromissos: CompromissoDeHoje[] } | null;
  /** Ajustes › Quem responde (UC-JUNICA-84, ADR 0506). `null` para quem não é o dono. */
  responsaveis?: QuemRespondeDados | null;
};

// Vêm juntas numa consulta só: ter os cartões é ter tudo.
export function chegou(p: Partial<PartesDoDono>): p is PartesDoDono {
  return Array.isArray(p.propostas) && Array.isArray(p.decididas);
}

/** Num assunto, só as decisões dos tipos dele (UC-JUNICA-59). Assunto sem tipos não tem decisões. */
export function soDoAssunto(p: PartesDoDono, tipos: readonly string[]): PartesDoDono {
  return { ...p, propostas: p.propostas.filter((c) => tipos.includes(c.acao)) };
}

/** Está com quem responde pela área: não voltou e o dono não pegou para si (UC-JUNICA-86). */
export const comAEquipe = (c: Cartao) => !!c.comQuem && !c.comQuem.voltou && !c.comQuem.pegou;

/**
 * O que a Jana mostra ao dono como dele: tira o que está com a equipe, menos o que ele pegou para
 * decidir. O servidor manda tudo (o dono segue vendo tudo, em Tarefas › Com a equipe). `pegadas` é
 * o que ele acabou de pegar, enquanto o servidor grava; depois vem em `comQuem.pegou`.
 */
export function paraODono(p: PartesDoDono, pegadas: ReadonlySet<number>): PartesDoDono {
  return { ...p, propostas: p.propostas.filter((c) => !comAEquipe(c) || pegadas.has(c.id)) };
}

export function totalParaDecidir(p: Partial<PartesDoDono>): number {
  return (p.objetivos ?? []).reduce((soma, o) => soma + o.total, 0);
}

/** O que o motor marcou para hoje: acende a bolinha ao lado do número da barra, que conta tudo que está em aberto. */
export function totalParaHoje(p: Partial<PartesDoDono>): number {
  return (p.objetivos ?? []).reduce((soma, o) => soma + (o.hoje ?? 0), 0);
}

export function artefatosNovos(p: Partial<PartesDoDono>): number {
  return (p.artefatos ?? []).filter((a) => a.novo).length;
}

/** `chamados`: quantos esperam a decisão do dono da plataforma no canal Chamados (UC-JUNICA-100). */
export function estadoDaJana(p: Partial<PartesDoDono>, chamados = 0): { ligado: boolean; texto: string } | null {
  if (!chegou(p)) return null;
  if (p.emPausa) return { ligado: false, texto: 'Em pausa' };
  const n = (p.trabalhos ?? []).filter((t) => t.estado === 'trabalhando').length;
  // Sem nada andando, quem espera é a Jana: "Sem tarefas agora" ao lado de "Tarefas 142" dizia o contrário do botão.
  if (n === 0) return { ligado: true, texto: totalParaDecidir(p) + chamados > 0 ? 'Esperando você' : 'Nada esperando você' };
  return { ligado: true, texto: n === 1 ? 'Trabalhando em 1 tarefa' : `Trabalhando em ${n} tarefas` };
}
