// @memcofre
//   tela: /fisio/agenda/atendimentos/{id}/preparo
//   module: Fisio
//   stories: US-FISIO-100 (UC-FPRP-01..04) · E1-03, E1-07
//   permissao: fisio.access (leitura) · atendimento da empresa da sessão
//
// Preparo da consulta (PR E1 · ADR 0478): antes de chamar o paciente, o que ele respondeu no
// celular (dor, cansaço, função), a diferença para a vez anterior e o que entrou desde a última
// consulta realizada, mais a linha do tempo. Só fatos: número, diferença e contagem — o software
// não diz "melhorou" nem "piorou" (RDC 657/2022). Padrão de Tela PT-04 (painel de leitura).
import AppShellV2 from '@/Layouts/AppShellV2';
import { Link } from '@inertiajs/react';
import { ArrowLeft, Check, Copy, History } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import FisioAreaHeader from './_components/FisioAreaHeader';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { fmtDataHoraBr } from '@/Lib/datetime-br';

interface Escala { chave: 'dor' | 'fadiga' | 'funcao'; rotulo: string; min: string; max: string }
type Valores = { dor: number; fadiga: number; funcao: number; em: string };

export interface Props {
  consulta: { id: number; quando: string; tipo: string | null; status: string; profissional: string | null };
  paciente: { id: number; nome: string };
  escalas: Escala[];
  resumo: {
    autorizado: boolean;
    atual: Valores | null;
    anterior: Valores | null;
    diferencas: Partial<Record<Escala['chave'], number>>;
    desde: string | null;
    checkins: { quantos: number; dor_media: number | null; crises: number };
    documentos_novos: number;
    medicamentos_mudaram: number;
  };
  linha_do_tempo: { tipo: string; titulo: string; quando: string }[];
  link_escalas: string | null;
}

const dataBr = (iso: string | null) => (iso ? iso.slice(0, 10).split('-').reverse().join('/') : '—');

function Diferenca({ d }: { d: number | undefined }) {
  if (d === undefined) return <span className="text-sm text-muted-foreground">primeira resposta</span>;
  const texto = d === 0 ? 'igual à vez anterior' : `${d > 0 ? '+' : '−'}${Math.abs(d)} desde a vez anterior`;
  return <span className="font-mono text-sm tabular-nums text-muted-foreground">{texto}</span>;
}

function Numero({ rotulo, valor, faixa }: { rotulo: string; valor: ReactNode; faixa?: string }) {
  return (
    <div className="flex flex-col gap-0.5 rounded-lg border border-border bg-card p-4">
      <span className="text-xs font-semibold uppercase tracking-[0.04em] text-muted-foreground">{rotulo}</span>
      <span className="font-mono text-2xl font-semibold tabular-nums">{valor}</span>
      {faixa && <span className="text-xs text-muted-foreground">{faixa}</span>}
    </div>
  );
}

export default function Preparo({ consulta, paciente, escalas, resumo, linha_do_tempo, link_escalas }: Props) {
  const [copiado, setCopiado] = useState(false);
  // Se o navegador não deixar copiar (sem permissão ou sem HTTPS), mostra o link selecionável.
  const [manual, setManual] = useState(false);
  const copiar = async () => {
    if (!link_escalas) return;
    try {
      await navigator.clipboard.writeText(link_escalas);
      setCopiado(true);
      setManual(false);
    } catch {
      setCopiado(false);
      setManual(true);
    }
  };
  const desde = resumo.desde ? `desde ${dataBr(resumo.desde)}` : 'desde o começo do acompanhamento';

  return (
    <div data-screen-label="Fisio · Preparo da consulta">
      <FisioAreaHeader active="agenda" title={`Preparo · ${paciente.nome}`}
        subtitle={`${consulta.tipo ?? 'Consulta'} · ${consulta.quando}${consulta.profissional ? ` · ${consulta.profissional}` : ''}`}
        actions={<Button variant="outline" asChild><Link href="/fisio/agenda"><ArrowLeft className="size-4" aria-hidden="true" /> Agenda</Link></Button>} />
      <div className="grid gap-4 p-4 lg:grid-cols-[1fr_320px]">
        <div className="flex flex-col gap-4">
          <section className="flex flex-col gap-3" aria-labelledby="prep-escalas" data-contract="preparo-escalas">
            <h2 id="prep-escalas" className="text-xs font-semibold uppercase tracking-[0.04em] text-muted-foreground">Como o paciente disse que está</h2>
            {!resumo.autorizado ? (
              <p className="rounded-lg border border-border bg-muted p-4 text-sm">O paciente não autorizou o acompanhamento pelo app. Pergunte na consulta.</p>
            ) : resumo.atual === null ? (
              <div className="flex flex-col gap-2 rounded-lg border border-dashed border-border p-4">
                <p className="text-sm">Ainda não respondeu antes desta consulta.</p>
                {link_escalas && (
                  <div>
                    <Button variant="outline" size="sm" onClick={() => void copiar()}>
                      {copiado ? <Check className="size-4" aria-hidden="true" /> : <Copy className="size-4" aria-hidden="true" />} {copiado ? 'Link copiado' : 'Copiar o link das 3 perguntas'}
                    </Button>
                    <span className="sr-only" role="status">{copiado ? 'Link copiado.' : ''}</span>
                    {manual && (
                      <div className="mt-2 flex flex-col gap-1">
                        <p className="text-xs text-muted-foreground" role="status">Não deu para copiar automaticamente. Selecione o link abaixo e copie à mão.</p>
                        <Input readOnly value={link_escalas} aria-label="Link das 3 perguntas" onFocus={(e) => e.currentTarget.select()} className="font-mono text-xs" />
                      </div>
                    )}
                  </div>
                )}
              </div>
            ) : (
              <div className="grid gap-3 sm:grid-cols-3">
                {escalas.map((e) => (
                  <div key={e.chave} className="flex flex-col gap-1 rounded-lg border border-border bg-card p-4" data-contract={`preparo-${e.chave}`}>
                    <span className="text-xs font-semibold uppercase tracking-[0.04em] text-muted-foreground">{e.rotulo}</span>
                    <span className="font-mono text-3xl font-semibold tabular-nums">{resumo.atual?.[e.chave]}<span className="text-base font-normal text-muted-foreground">/10</span></span>
                    <Diferenca d={resumo.diferencas[e.chave]} />
                    <span className="text-xs text-muted-foreground">0 = {e.min} · 10 = {e.max}</span>
                  </div>
                ))}
              </div>
            )}
            {resumo.atual && <p className="text-xs text-muted-foreground">Respondido em {fmtDataHoraBr(resumo.atual.em)}. Números do paciente; a leitura é sua.</p>}
          </section>

          <section className="flex flex-col gap-3" aria-labelledby="prep-desde" data-contract="preparo-desde">
            <h2 id="prep-desde" className="text-xs font-semibold uppercase tracking-[0.04em] text-muted-foreground">O que mudou {desde}</h2>
            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
              <Numero rotulo="Check-ins no app" valor={resumo.autorizado ? resumo.checkins.quantos : '—'} faixa={resumo.checkins.crises > 0 ? `${resumo.checkins.crises} em versão de crise` : undefined} />
              <Numero rotulo="Dor média nos check-ins" valor={resumo.checkins.dor_media === null ? '—' : resumo.checkins.dor_media.toLocaleString('pt-BR')} faixa="de 0 a 10" />
              <Numero rotulo="Documentos novos" valor={resumo.documentos_novos} />
              <Numero rotulo="Remédios incluídos ou mudados" valor={resumo.medicamentos_mudaram} />
            </div>
          </section>
        </div>

        <aside className="flex flex-col gap-3 rounded-lg border border-border bg-card p-4" aria-labelledby="prep-tempo" data-contract="preparo-linha-do-tempo">
          <h2 id="prep-tempo" className="flex items-center gap-2 text-xs font-semibold uppercase tracking-[0.04em] text-muted-foreground"><History className="size-4" aria-hidden="true" /> Linha do tempo</h2>
          {linha_do_tempo.length === 0 ? (
            <p className="text-sm text-muted-foreground">Os passos aparecem aqui sozinhos: consulta marcada, respostas, consulta feita, laudo.</p>
          ) : (
            <ol className="flex flex-col gap-3 border-l border-border pl-4">
              {linha_do_tempo.map((e, i) => (
                <li key={`${e.tipo}-${i}`} className="flex flex-col">
                  <span className="text-sm">{e.titulo}</span>
                  <span className="font-mono text-xs tabular-nums text-muted-foreground">{fmtDataHoraBr(e.quando)}</span>
                </li>
              ))}
            </ol>
          )}
          <Button variant="ghost" size="sm" asChild><Link href={`/fisio/pacientes/${paciente.id}`}>Abrir a ficha</Link></Button>
        </aside>
      </div>
    </div>
  );
}

Preparo.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
