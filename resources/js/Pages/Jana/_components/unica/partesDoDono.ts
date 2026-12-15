// O que o servidor manda só para o dono (contrato TelaDoDono), com os tipos das peças do motor.
// Tudo chega depois da primeira pintura: por isso cada parte pode faltar.

import type { AvisoCelular } from '../../../../../../Modules/Forja/Resources/js/Pages/Forja/Motor/_components/AvisoNoCelular';
import type { Resumo } from '../../../../../../Modules/Forja/Resources/js/Pages/Forja/Motor/_components/CartaoResumo';
import type { DadosDasDecisoes } from '../../../../../../Modules/Forja/Resources/js/Pages/Forja/Motor/_components/DecisoesDoDia';
import type { RelatorioMensalDados } from '../../../../../../Modules/Forja/Resources/js/Pages/Forja/Motor/_components/RelatorioMensal';
import type { ValorParaConfirmar } from '../../../../../../Modules/Forja/Resources/js/Pages/Forja/Motor/_components/ValoresParaConfirmar';
import type {
  DegrauDoTipo,
  Envio,
  EnvioPessoas,
  JanelaDeDesfazer,
  RegraCliente,
  RegraEnvio,
  ResultadoDaSemana,
  RotinaDoDono,
} from '../../../../../../Modules/Forja/Resources/js/Pages/Forja/Motor/_components/tipos';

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
  /** `null` quando o dono não conectou agenda. */
  agenda?: { compromissos: CompromissoDeHoje[] } | null;
};

// Vêm juntas numa consulta só: ter os cartões é ter tudo.
export function chegou(p: Partial<PartesDoDono>): p is PartesDoDono {
  return Array.isArray(p.propostas) && Array.isArray(p.decididas);
}

export function totalParaDecidir(p: Partial<PartesDoDono>): number {
  return (p.objetivos ?? []).reduce((soma, o) => soma + o.total, 0);
}

export function estadoDaJana(p: Partial<PartesDoDono>): { ligado: boolean; texto: string } | null {
  if (!chegou(p)) return null;
  if (p.emPausa) return { ligado: false, texto: 'Em pausa' };
  const n = (p.trabalhos ?? []).filter((t) => t.estado === 'trabalhando').length;
  if (n === 0) return { ligado: true, texto: 'Sem tarefas agora' };
  return { ligado: true, texto: n === 1 ? 'Trabalhando em 1 tarefa' : `Trabalhando em ${n} tarefas` };
}
