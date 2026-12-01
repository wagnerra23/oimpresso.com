// Coluna do paciente nas abas Evolução e Programa (US-FISIO-073; protótipos `Evolucao.dc.html`
// e `Prescricao.dc.html`, coluna da direita). Só escreve o que o servidor mandou
// (`ColunaDoPaciente`): nada é calculado aqui, e nenhum escore é lido como "melhorou" (ADR 0437 §5).
import type { ReactNode } from 'react';
import { Badge } from '@/Components/ui/badge';
import { diaMes } from './coluna';

export interface ResultadoAvaliacao {
  instrumento: string;
  rotulo: string;
  escore: string;
  maximo: number | null;
  variacao: number | null;
  respondido_em: string;
}
export interface PacoteResumo {
  titulo: string;
  usadas: number;
  total: number;
  restantes: number;
  situacao: 'ativo' | 'esgotado' | 'vencido' | string;
  valido_ate: string | null;
}
export interface ColunaFicha {
  avaliacao: ResultadoAvaliacao[];
  dor_casa: { primeira: number; ultima: number; registros: number; desde: string } | null;
  pacote: PacoteResumo | null;
  proxima: string | null;
  diario: { data: string; dor: number | null; nota: string }[];
  historico: { data: string; texto: string }[];
}

const ROTULO_SECAO = 'text-xs font-semibold uppercase tracking-[0.04em] text-muted-foreground';
const NUM = 'font-mono tabular-nums';

export function SecaoColuna({ titulo, children, contrato }: { titulo: string; children: ReactNode; contrato?: string }) {
  return (
    <section className="flex flex-col gap-2.5 border-b border-border p-4 last:border-b-0" data-contract={contrato}>
      <h3 className={ROTULO_SECAO}>{titulo}</h3>
      {children}
    </section>
  );
}

const SITUACAO: Record<string, { rotulo: string; variante: 'success' | 'warning' | 'danger' }> = {
  ativo: { rotulo: 'Ativo', variante: 'success' },
  esgotado: { rotulo: 'Esgotado', variante: 'warning' },
  vencido: { rotulo: 'Vencido', variante: 'danger' },
};

/** Últimos escores de questionário: número / máximo, mono tabular. */
export function AvaliacaoColuna({ coluna }: { coluna: ColunaFicha }) {
  return (
    <SecaoColuna titulo="Avaliação" contrato="fisio-coluna-avaliacao">
      {coluna.avaliacao.length === 0 && coluna.dor_casa === null ? (
        <p className="text-sm text-muted-foreground">Nenhum questionário pontuado nem dor registrada ainda.</p>
      ) : (
        <dl className="flex flex-col gap-1.5 text-sm">
          {coluna.dor_casa && (
            <div className="flex items-baseline justify-between gap-3">
              <dt className="text-muted-foreground">Dor em casa (última)</dt>
              <dd className={NUM}>{coluna.dor_casa.ultima}/10</dd>
            </div>
          )}
          {coluna.avaliacao.map((a) => (
            <div key={a.instrumento} className="flex items-baseline justify-between gap-3">
              <dt className="min-w-0 truncate text-muted-foreground" title={`${a.rotulo} · ${diaMes(a.respondido_em)}`}>{a.rotulo}</dt>
              <dd className={NUM}>{a.escore}{a.maximo !== null ? `/${a.maximo}` : ''}</dd>
            </div>
          ))}
        </dl>
      )}
    </SecaoColuna>
  );
}

/** Pacote de sessões ativo: usadas/total e situação. Valor e pagamento ficam na aba Pacote e cobrança. */
export function FinanceiroColuna({ pacote, pacienteId }: { pacote: PacoteResumo | null; pacienteId: number }) {
  const s = pacote ? SITUACAO[pacote.situacao] ?? SITUACAO.ativo : null;
  return (
    <SecaoColuna titulo="Financeiro" contrato="fisio-coluna-financeiro">
      {pacote && s ? (
        <div className="flex flex-col gap-1 text-sm">
          <div className="flex items-center justify-between gap-2">
            <span className="font-medium">{pacote.titulo}</span>
            <Badge variant={s.variante}>{s.rotulo}</Badge>
          </div>
          <p className="text-xs text-muted-foreground">
            <span className={NUM}>{pacote.usadas} de {pacote.total}</span> usadas
            {pacote.valido_ate ? <> · vale até <span className={NUM}>{diaMes(pacote.valido_ate)}</span></> : null}
          </p>
        </div>
      ) : (
        <p className="text-sm text-muted-foreground">Sem pacote de sessões ativo.</p>
      )}
      <a href={`/fisio/pacientes/${pacienteId}/pacote`} className="text-xs text-primary underline-offset-4 hover:underline">Ver pacote e cobrança</a>
    </SecaoColuna>
  );
}

/** Recados que o paciente escreveu no check-in do portal (visão do profissional). */
export function DiarioColuna({ diario }: { diario: ColunaFicha['diario'] }) {
  return (
    <SecaoColuna titulo="Diário do paciente" contrato="fisio-coluna-diario">
      {diario.length === 0 ? (
        <p className="text-sm text-muted-foreground">O paciente ainda não deixou recado no check-in.</p>
      ) : (
        <ul className="flex flex-col gap-3">
          {diario.map((d, i) => (
            <li key={`${d.data}-${i}`} className="flex flex-col gap-1 text-sm">
              <div className="flex items-center gap-2 text-xs text-muted-foreground">
                <span className={NUM}>{diaMes(d.data)}</span>
                {d.dor !== null && <span className={`rounded-md bg-muted px-1.5 py-0.5 ${NUM}`}>dor {d.dor}</span>}
              </div>
              <p className="break-words">{d.nota}</p>
            </li>
          ))}
        </ul>
      )}
    </SecaoColuna>
  );
}

export function HistoricoColuna({ historico }: { historico: ColunaFicha['historico'] }) {
  return (
    <SecaoColuna titulo="Histórico" contrato="fisio-coluna-historico">
      {historico.length === 0 ? (
        <p className="text-sm text-muted-foreground">Nada registrado ainda.</p>
      ) : (
        <ol className="flex flex-col gap-2 text-sm">
          {historico.map((h, i) => (
            <li key={`${h.data}-${i}`} className="flex gap-3">
              <span className={`shrink-0 text-xs leading-5 text-muted-foreground ${NUM}`}>{diaMes(h.data)}</span>
              <span className="min-w-0">{h.texto}</span>
            </li>
          ))}
        </ol>
      )}
    </SecaoColuna>
  );
}
