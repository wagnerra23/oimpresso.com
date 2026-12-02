// Aba "Progresso" do portal (US-FISIO-070; forma do protótipo PacienteProgresso.dc.html na
// US-FISIO-074): números do tratamento, conquistas e os documentos do paciente (laudo, histórico,
// enviar exame). Sem série de dor (UC-FPP-20, ADR 0437 §5): o portal só mostra constância.
import { Award, Check, Download, FileText, Flame, Upload } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { cn } from '@/Lib/utils';
import type { Constancia, Jogo, Ritmo } from './portal';

export interface LaudoDoPortal { id: number; finalizado_em: string }

/** Documento que a clínica emitiu para o paciente (US-FISIO-090): só título e data; o PDF passa pelo PIN. */
export interface DocumentoDaClinicaNoPortal { id: number; titulo: string; emitido_em: string | null }

interface ProgressoProps {
  token: string;
  jogo: Jogo;
  constancia?: Constancia | null;
  ritmo?: Ritmo | null;
  laudos: LaudoDoPortal[];
  documentosClinica?: DocumentoDaClinicaNoPortal[];
  baixarHistorico: boolean;
  podeEnviarDocumento: boolean;
  onEnviarDocumento: () => void;
}

function Conquista({ titulo, detalhe, feita, icone }: { titulo: string; detalhe: string; feita: boolean; icone: 'medalha' | 'fogo' | 'check' }) {
  const Icone = icone === 'fogo' ? Flame : icone === 'check' ? Check : Award;
  return (
    <li className={cn('flex min-h-14 items-center gap-3 rounded-lg px-3.5 py-2.5', feita ? 'border border-border bg-card' : 'border border-dashed border-border')}>
      <span className={cn('grid size-9 shrink-0 place-items-center rounded-full', feita ? 'bg-primary text-primary-foreground' : 'bg-muted text-muted-foreground')}>
        <Icone className="size-[18px]" aria-hidden="true" />
      </span>
      <span className="flex min-w-0 flex-col">
        <span className={cn('font-semibold', !feita && 'text-muted-foreground')}>{titulo}</span>
        <span className="text-[13px] text-muted-foreground">{detalhe}</span>
      </span>
      <span className="sr-only">{feita ? 'conquistada' : 'a conquistar'}</span>
    </li>
  );
}

/** Dias cumpridos por semana nas últimas 7 semanas, contra a meta (protótipo). Só constância. */
function BarrasSemanais({ ritmo }: { ritmo: Ritmo }) {
  const teto = Math.max(ritmo.meta, ...ritmo.semanas, 1);
  return (
    <section aria-labelledby="fisio-semanas" data-contract="fisio-portal-semanas" className="flex flex-col gap-2 rounded-lg border border-border bg-card p-4">
      <div className="flex items-baseline justify-between">
        <h2 id="fisio-semanas" className="font-semibold">Dias cumpridos por semana</h2>
        <span className="font-mono text-sm tabular-nums text-muted-foreground">meta {ritmo.meta}</span>
      </div>
      <ol className="grid h-[132px] grid-cols-7 items-end gap-2">
        {ritmo.semanas.map((dias, i) => {
          const atras = ritmo.semanas.length - 1 - i;
          const rotulo = atras === 0 ? 'Esta' : `S${i + 1}`;
          const nome = atras === 0 ? 'Esta semana' : atras === 1 ? 'Semana passada' : `${atras} semanas atrás`;
          return (
            <li key={i} className="flex h-full flex-col items-center justify-end gap-1"
              aria-label={`${nome}: ${dias} ${dias === 1 ? 'dia cumprido' : 'dias cumpridos'}`}>
              <span className="font-mono text-xs tabular-nums text-muted-foreground" aria-hidden="true">{dias}</span>
              <span className={cn('w-full rounded-t-md', dias >= ritmo.meta ? 'bg-primary' : 'bg-muted-foreground/25')}
                style={{ height: `${Math.max(4, Math.round((dias / teto) * 104))}px` }} aria-hidden="true" />
              <span className={cn('text-[11px]', atras === 0 ? 'font-semibold text-foreground' : 'text-muted-foreground')} aria-hidden="true">{rotulo}</span>
            </li>
          );
        })}
      </ol>
    </section>
  );
}

export function TelaProgresso({ token, jogo, constancia, ritmo, laudos, documentosClinica = [], baixarHistorico, podeEnviarDocumento, onEnviarDocumento }: ProgressoProps) {
  const dias = jogo.dias_cumpridos;
  const medalhas = constancia?.medalhas ?? [];
  return (
    <div className="flex flex-col gap-4" data-contract="fisio-portal-progresso">
      <header className="flex flex-col gap-0.5">
        <span className="text-xs font-semibold uppercase tracking-wider text-muted-foreground">Seu progresso</span>
        <h1 className="text-[30px] font-semibold leading-tight">
          {dias === 0 ? 'Seu progresso começa no primeiro registro' : <><span className="font-mono tabular-nums">{dias}</span> {dias === 1 ? 'dia cumprido' : 'dias cumpridos'}</>}
        </h1>
      </header>

      {ritmo && <BarrasSemanais ritmo={ritmo} />}

      <section aria-label="Números do tratamento" className="grid grid-cols-2 gap-2.5">
        <div className="flex flex-col rounded-lg border border-border bg-card px-3.5 py-3">
          <span className="font-mono text-[26px] tabular-nums">{jogo.sequencia}</span>
          <span className="text-[13px] text-muted-foreground">{jogo.sequencia === 1 ? 'dia seguido' : 'dias seguidos'}</span>
        </div>
        <div className="flex flex-col rounded-lg border border-border bg-card px-3.5 py-3">
          <span className="font-mono text-[26px] tabular-nums">{jogo.xp.toLocaleString('pt-BR')}</span>
          <span className="text-[13px] text-muted-foreground">XP no total · nível {jogo.nivel}</span>
        </div>
      </section>

      <section aria-labelledby="fisio-conquistas" className="flex flex-col gap-2">
        <h2 id="fisio-conquistas" className="font-semibold">Conquistas</h2>
        <ul className="flex flex-col gap-2">
          {medalhas.slice(-2).map((m) => <Conquista key={m.codigo} titulo={m.nome} detalhe="Medalha conquistada" feita icone="medalha" />)}
          {jogo.sequencia > 0 && (
            <Conquista titulo={`${jogo.sequencia} ${jogo.sequencia === 1 ? 'dia seguido' : 'dias seguidos'}`} detalhe="Sua sequência atual" feita icone="fogo" />
          )}
          {jogo.xp_para_proximo !== null && (
            <Conquista titulo={`Nível ${jogo.nivel + 1}`} detalhe={`Próximo nível · faltam ${jogo.xp_para_proximo} XP`} feita={false} icone="check" />
          )}
        </ul>
      </section>

      {laudos.map((l) => (
        <section key={l.id} data-contract="fisio-portal-laudo-bps" aria-label="Seu laudo biopsicossocial"
          className="flex flex-col gap-2 rounded-lg border border-border bg-card p-4">
          <span className="font-semibold">Seu laudo biopsicossocial</span>
          <span className="text-sm text-muted-foreground">
            Finalizado em <span className="font-mono tabular-nums">{new Date(`${l.finalizado_em}T12:00:00`).toLocaleDateString('pt-BR')}</span>. Você pode imprimir e levar à unidade de saúde. A carteira de fibromialgia segue o fluxo da FCEE.
          </span>
          <Button asChild variant="outline" className="h-12 rounded-lg">
            <a href={`/fisio/p/${token}/laudos-bps/${l.id}/pdf`}><FileText className="size-4" aria-hidden="true" /> Baixar o laudo (PDF)</a>
          </Button>
        </section>
      ))}

      {documentosClinica.length > 0 && (
        <section data-contract="fisio-portal-documentos-clinica" aria-label="Documentos da clínica"
          className="flex flex-col gap-2 rounded-lg border border-border bg-card p-4">
          <span className="font-semibold">Documentos da clínica</span>
          <ul className="flex flex-col gap-2">
            {documentosClinica.map((d) => (
              <li key={d.id}>
                <Button asChild variant="outline" className="h-12 w-full justify-start rounded-lg">
                  <a href={`/fisio/p/${token}/documentos-clinica/${d.id}/pdf`}>
                    <FileText className="size-4" aria-hidden="true" /> {d.titulo}
                    {d.emitido_em && <span className="ml-auto font-mono text-sm tabular-nums text-muted-foreground">{new Date(d.emitido_em).toLocaleDateString('pt-BR')}</span>}
                  </a>
                </Button>
              </li>
            ))}
          </ul>
        </section>
      )}

      {baixarHistorico && (
        <section data-contract="fisio-portal-baixar-historico" aria-label="Seu histórico"
          className="flex flex-col gap-2 rounded-lg border border-border bg-card p-4">
          <span className="font-semibold">Seu histórico</span>
          <span className="text-sm text-muted-foreground">
            Atendimentos, dor, questionários, diagnósticos registrados e documentos num arquivo que outra clínica consegue ler (padrão FHIR), ou em PDF para você ler.
          </span>
          <div className="grid grid-cols-2 gap-2">
            <Button asChild variant="outline" className="h-12 rounded-lg">
              <a href={`/fisio/p/${token}/historico.json`} download><Download className="size-4" aria-hidden="true" /> Baixar meu histórico</a>
            </Button>
            <Button asChild variant="outline" className="h-12 rounded-lg">
              <a href={`/fisio/p/${token}/historico.pdf`} download data-contract="fisio-portal-baixar-historico-pdf"><FileText className="size-4" aria-hidden="true" /> Baixar em PDF</a>
            </Button>
          </div>
          <a href={`/fisio/p/${token}/envio`} className="flex min-h-11 items-center justify-center rounded-md text-sm text-primary underline-offset-4 outline-none hover:underline focus-visible:ring-[3px] focus-visible:ring-ring/50">Enviar para outra clínica ou ver quem recebeu</a>
        </section>
      )}

      {podeEnviarDocumento && (
        <Button variant="outline" className="h-12 rounded-lg" data-contract="fisio-portal-enviar-documento-convite" onClick={onEnviarDocumento}>
          <Upload className="size-4" aria-hidden="true" /> Enviar exame, receita ou atestado
        </Button>
      )}
    </div>
  );
}
