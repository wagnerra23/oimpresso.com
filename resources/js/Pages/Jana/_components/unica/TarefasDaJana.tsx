// Tarefas em duas listas, "Com você" e "Com a Jana"; o resto fica recolhido (RUNBOOK-tela-unica,
// "Seis mudanças", 3). As peças e as rotas são as de /forja/motor: aqui só muda a arrumação. A lista
// completa, com filtro e aprovação de várias, continua a um toque.

import { Link, router } from '@inertiajs/react';
import { ChevronLeft, Plus } from 'lucide-react';
import { useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { CartaoProposta, DecisoesDoDia, JanelaDeDesfazer, AvisoDePausa, RelatorioMensal, ResultadoDaSemana, ResultadoDoTrabalhoLongo, RotinasDoDono, ValoresParaConfirmar, brl } from './motor';
import type { Cartao, RegistroLigado, TrabalhoDoGerente } from './motor';
import AvisosDaJana from './AvisosDaJana';
import SugestoesDaJana from './SugestoesDaJana';
import { TelasLigadas } from './FichaAoLado';
import { BotaoAssumir, OrientarAJana } from './OrientarEAssumir';
import TarefaAoVivo from './TarefaAoVivo';
import { quantasParcelas, tituloSemValor } from './tituloDoCartao';
import { comAEquipe, totalParaDecidir, type CompromissoDeHoje, type PartesDoDono } from './partesDoDono';

const NENHUMA: ReadonlySet<number> = new Set();

const ehDeHoje = (c: Cartao) => c.aviso === 'imediato' || c.aviso === 'resumo';
const feitos = (t: TrabalhoDoGerente) => t.passos.filter((p) => p.estado === 'feito').length;

const LINHA = 'min-h-11 w-full rounded-[8px] px-[10px] py-[6px] text-left text-[length:var(--fs-4)] hover:bg-muted';

function Linha({ titulo, valor, detalhe, hoje, children }: { titulo: string; valor?: string; detalhe: string; hoje?: boolean; children: ReactNode }) {
  const [aberta, setAberta] = useState(false);
  return (
    <li className="py-1">
      {/* Forma da linha do protótipo (jana-unica-page.jsx, Tarefas): uma linha de título, cortada com "…" e inteira
          no title; o "Para hoje" em âmbar. Medido em 2026-12-18 a 1280: os títulos quebravam em 3 a 5 linhas. */}
      <button type="button" aria-expanded={aberta} onClick={() => setAberta((v) => !v)} className={LINHA}>
        <Inline justify="between" align="start" gap={2} wrap={false}>
          <span className="min-w-0 truncate font-medium" title={titulo}>
            {titulo}
          </span>
          {valor && <span className="shrink-0 tabular-nums">{valor}</span>}
        </Inline>
        <span className={`block truncate text-[length:var(--fs-3)] ${hoje ? 'font-medium text-warning-fg' : 'text-muted-foreground'}`}>{detalhe}</span>
      </button>
      {aberta && <div className="px-2 pb-2 pt-1">{children}</div>}
    </li>
  );
}

function Lista({ titulo, acao, vazia, children }: { titulo: string; acao?: ReactNode; vazia: string | null; children: ReactNode }) {
  return (
    <section aria-label={titulo}>
      <Inline justify="between" gap={2} className="pb-1">
        <h3 className="text-sm font-semibold">{titulo}</h3>
        {acao}
      </Inline>
      {vazia ? <p className="text-sm text-muted-foreground">{vazia}</p> : <ul className="divide-y divide-border">{children}</ul>}
    </section>
  );
}

function Recolhido({ titulo, aberto = false, children }: { titulo: string; aberto?: boolean; children: ReactNode }) {
  return (
    <details open={aberto} className="border-t border-border">
      <summary className="min-h-11 cursor-pointer py-3 text-sm">{titulo}</summary>
      <div className="pb-3 [&>*]:mt-0">{children}</div>
    </details>
  );
}

/** A agenda de hoje, só leitura: mudar um compromisso é na própria agenda. */
function AgendaDeHoje({ compromissos }: { compromissos: CompromissoDeHoje[] }) {
  if (compromissos.length === 0) return <p className="text-sm text-muted-foreground">Nada marcado hoje.</p>;
  return (
    <ul className="divide-y divide-border" aria-label="Agenda de hoje">
      {compromissos.map((c, i) => (
        <li key={i} className="px-2 py-2 text-sm">
          <span className="font-medium">
            {c.hora ? `${c.hora} · ` : ''}
            {c.titulo}
          </span>
          <span className={`block text-xs ${c.choque ? 'font-medium text-destructive' : 'text-muted-foreground'}`}>
            {c.choque ? 'Cruza com outro compromisso' : c.hora ? (c.ate ? `Até ${c.ate}` : 'Hoje') : 'O dia todo'}
          </span>
        </li>
      ))}
    </ul>
  );
}

function Trabalho({ t }: { t: TrabalhoDoGerente }) {
  const [enviando, setEnviando] = useState(false);
  const post = (acao: 'feito' | 'parar' | 'retomar') => {
    setEnviando(true);
    router.post(`/forja/motor/gerente/trabalhos/${t.id}/${acao}`, {}, { preserveScroll: true, preserveState: true, onFinish: () => setEnviando(false) });
  };
  const agora = t.passos.findIndex((p) => p.estado !== 'feito');
  return (
    <Stack gap={3} className="text-sm">
      {t.pode_devolver && <p className="text-muted-foreground">Está com você. A Jana espera.</p>}
      <TarefaAoVivo t={t} />
      <ol aria-label="Etapas" className="space-y-1">
        {t.passos.map((p, i) => (
          <li key={i} aria-current={i === agora ? 'step' : undefined} className={i === agora ? 'font-medium' : 'text-muted-foreground'}>
            <span aria-hidden className="inline-block w-5">{p.estado === 'feito' ? '✓' : i === agora ? '→' : '·'}</span>
            {p.texto}
            {p.quem === 'dono' && ' (você)'}
            {(p.resultado ?? p.detalhe) && <span className="block pl-5 text-xs font-normal text-muted-foreground">{p.resultado ?? p.detalhe}</span>}
          </li>
        ))}
      </ol>
      {t.resultado && !t.trabalho_longo?.relatorio && <p>{t.resultado}</p>}
      <ResultadoDoTrabalhoLongo tarefa={t} />
      <OrientarAJana t={t} />
      <Inline wrap gap={2}>
        {t.pode_marcar_feito && <Button size="sm" disabled={enviando} onClick={() => post('feito')}>Já fiz</Button>}
        <BotaoAssumir t={t} />
        {t.pode_retomar && <Button size="sm" variant="outline" disabled={enviando} onClick={() => post('retomar')}>Retomar</Button>}
        {t.pode_parar && !t.pode_devolver && !t.trabalho_longo?.pode_cancelar && (
          <Button size="sm" variant="outline" disabled={enviando} onClick={() => post('parar')}>Parar</Button>
        )}
        <Button size="sm" variant="ghost" asChild>
          <Link href={`/forja/motor/tarefas?tarefa=${t.id}`}>Histórico</Link>
        </Button>
      </Inline>
    </Stack>
  );
}

/** "Você deixou para depois" (UC-JUNICA-43): um toque e a decisão volta para "Com você". */
function Adiada({ c }: { c: Cartao }) {
  const [enviando, setEnviando] = useState(false);
  const trazer = () => {
    setEnviando(true);
    router.post(`/forja/motor/${c.id}/trazer`, {}, { preserveScroll: true, onFinish: () => setEnviando(false) });
  };
  return (
    <li className="py-1">
      <button type="button" disabled={enviando} onClick={trazer} className={`${LINHA} disabled:opacity-60`}>
        <Inline justify="between" align="start" gap={2} wrap={false}>
          <span className="min-w-0 truncate font-medium" title={c.titulo}>
            {c.titulo}
          </span>
          {c.rs_em_jogo > 0 && <span className="shrink-0 tabular-nums">{brl(c.rs_em_jogo)}</span>}
        </Inline>
        <span className="block text-[length:var(--fs-3)] text-muted-foreground">{enviando ? 'Trazendo…' : 'Deixada para depois · toque para trazer agora'}</span>
      </button>
    </li>
  );
}

/** "Peça uma tarefa" (UC-JUNICA-44): o texto vai para a conversa, que é por onde tarefa nasce. */
function PedirTarefa({ onPedir, focar = 0 }: { onPedir: (texto: string) => void; focar?: number }) {
  const [texto, setTexto] = useState('');
  const campo = useRef<HTMLInputElement>(null);
  // Veio do "+" do campo da conversa (UC-JUNICA-52): o foco vem para cá depois de a moldura focar o painel.
  useEffect(() => {
    if (focar <= 0) return;
    const quadro = requestAnimationFrame(() => campo.current?.focus({ preventScroll: true }));
    return () => cancelAnimationFrame(quadro);
  }, [focar]);
  const [pedi, setPedi] = useState(false);
  const pedir = (e: FormEvent) => {
    e.preventDefault();
    const t = texto.trim();
    if (!t) return;
    onPedir(t);
    setTexto('');
    setPedi(true);
  };
  return (
    <form onSubmit={pedir} className="pt-2" data-jana-pedir-tarefa>
      <Inline gap={2}>
        <Input
          ref={campo}
          value={texto}
          onChange={(e) => { setTexto(e.target.value); setPedi(false); }}
          aria-label="Pedir uma tarefa"
          placeholder="Peça uma tarefa e ela começa já"
          autoComplete="off"
          className="min-h-11"
        />
        <Button type="submit" size="icon" aria-label="Pedir uma tarefa" disabled={!texto.trim()} className="h-11 w-11 shrink-0">
          <Plus className="h-4 w-4" aria-hidden />
        </Button>
      </Inline>
      <p role="status" className="pt-1 text-xs text-muted-foreground">{pedi ? 'Pedi na conversa. A tarefa aparece aqui quando a Jana começar.' : ''}</p>
    </form>
  );
}

function linhaDoTrabalho(t: TrabalhoDoGerente): string {
  if (t.estado === 'parado') return `Parada: ${t.motivo ?? 'sem motivo registrado'}`;
  if (t.estado === 'precisa_de_voce') return t.proxima_acao;
  return `${feitos(t)} de ${t.passos.length} etapas · ${t.proxima_acao}`;
}

export default function TarefasDaJana({
  dono,
  onAbrirFicha,
  onPedir,
  focarPedido,
  pegadas = NENHUMA,
  onPegar,
}: {
  dono: PartesDoDono;
  onAbrirFicha: (r: RegistroLigado) => void;
  onPedir?: (texto: string) => void;
  focarPedido?: number;
  /** O que estava com a equipe e o dono pegou para decidir (UC-JUNICA-86): volta a "Com você". */
  pegadas?: ReadonlySet<number>;
  onPegar?: (id: number) => void;
}) {
  const [completa, setCompleta] = useState(false);
  const [alvo, setAlvo] = useState<number | null>(null);

  const trabalhos = dono.trabalhos ?? [];
  // O que está com quem responde pela área fica em "Com a equipe" até voltar ou o dono pegar (UC-JUNICA-86).
  const daEquipe = dono.propostas.filter((c) => comAEquipe(c) && !pegadas.has(c.id));
  const propostas = dono.propostas.filter((c) => !daEquipe.includes(c)).sort((a, b) => Number(ehDeHoje(b)) - Number(ehDeHoje(a)));
  // A lista traz um pedaço; o total vem do servidor.
  const escondidas = totalParaDecidir(dono) - propostas.length - daEquipe.length;
  const cobram = dono.decididas.filter((c) => c.estado?.precisa_de_voce);
  // Tarefa que só espera cartões já aparece aqui pelos cartões: não conta duas vezes.
  const esperaCartao = (t: TrabalhoDoGerente) => !t.pode_marcar_feito;
  const suas = trabalhos.filter((t) => t.estado === 'precisa_de_voce' && !esperaCartao(t));
  const dela = trabalhos.filter((t) => t.estado !== 'feito' && !suas.includes(t));
  const prontas = trabalhos.filter((t) => t.estado === 'feito');
  const adiadas = dono.decididas.filter((c) => c.status === 'parqueada' && !cobram.includes(c));
  const decididas = dono.decididas.filter((c) => !cobram.includes(c) && !adiadas.includes(c));
  const rotinas = dono.rotinas ?? [];
  const agenda = dono.agenda?.compromissos ?? null;
  const valores = dono.valoresParaConfirmar ?? [];
  const avisos = dono.avisos ?? [];
  const sugestoes = dono.sugestoes ?? [];
  const nada = propostas.length + cobram.length + suas.length + valores.length === 0;

  if (completa) {
    return (
      <>
        <Button size="sm" variant="ghost" onClick={() => setCompleta(false)}>
          <ChevronLeft className="h-4 w-4" aria-hidden /> Voltar às duas listas
        </Button>
        <DecisoesDoDia {...dono} alvo={alvo} onAlvo={setAlvo} />
      </>
    );
  }

  return (
    <Stack gap={5}>
      {dono.emPausa && <AvisoDePausa />}
      <div className="empty:hidden [&>*]:mt-0">
        <JanelaDeDesfazer janelas={dono.desfazer ?? []} />
      </div>
      <div>
        <Lista
          titulo="Com você"
          vazia={nada ? 'Nada esperando você.' : null}
          acao={
            propostas.length > 1 ? (
              <Button size="sm" variant="ghost" onClick={() => setCompleta(true)}>
                Aprovar várias
              </Button>
            ) : null
          }
        >
          {propostas.map((c) => (
            <Linha
              key={c.id}
              titulo={tituloSemValor(c.titulo)}
              valor={c.rs_em_jogo > 0 ? brl(c.rs_em_jogo) : undefined}
              hoje={ehDeHoje(c)}
              detalhe={[ehDeHoje(c) ? 'Para hoje' : 'Pode esperar', c.acao === 'cobrar_cliente' ? quantasParcelas(c.detalhe?.quantidade) : null].filter(Boolean).join(' · ')}
            >
              <Stack gap={2}>
                <TelasLigadas ligadas={c.ligadas ?? []} onAbrir={onAbrirFicha} />
                <CartaoProposta c={c} envioLigado={dono.envioLigado} motivos={dono.motivosRecusa ?? []} />
              </Stack>
            </Linha>
          ))}
          {cobram.map((c) => (
            <Linha key={c.id} titulo={tituloSemValor(c.titulo)} hoje detalhe={c.estado!.rotulo}>
              <Stack gap={1} className="text-sm">
                {c.estado!.detalhe && <p>{c.estado!.detalhe}</p>}
                {c.estado!.proximo && <p>Próximo passo: {c.estado!.proximo}</p>}
              </Stack>
            </Linha>
          ))}
          {suas.map((t) => (
            <Linha key={`t${t.id}`} titulo={t.titulo} hoje detalhe={linhaDoTrabalho(t)}>
              <Trabalho t={t} />
            </Linha>
          ))}
        </Lista>
        {escondidas > 0 && (
          <p className="pt-2 text-xs text-muted-foreground">
            {escondidas === 1 ? 'Mais 1 decisão entra' : `Mais ${escondidas} decisões entram`} quando você resolver estas.
          </p>
        )}
        <ValoresParaConfirmar pendentes={valores} />
      </div>

      {daEquipe.length > 0 && (
        <Lista titulo="Com a equipe" vazia={null}>
          {daEquipe.map((c) => (
            <Linha
              key={c.id}
              titulo={tituloSemValor(c.titulo)}
              valor={c.rs_em_jogo > 0 ? brl(c.rs_em_jogo) : undefined}
              detalhe={`Com ${c.comQuem!.nome} · volta para você se ficar um dia sem resposta`}
            >
              {onPegar && (
                <Button size="sm" variant="outline" onClick={() => onPegar(c.id)}>
                  Decidir eu mesmo
                </Button>
              )}
            </Linha>
          ))}
        </Lista>
      )}

      <div>
        <Lista titulo="Com a Jana" vazia={dela.length === 0 ? (onPedir ? 'Nenhuma tarefa agora. Peça uma abaixo.' : 'Nenhuma tarefa agora. Peça uma na conversa.') : null}>
          {dela.map((t) => (
            <Linha key={t.id} titulo={t.titulo} detalhe={linhaDoTrabalho(t)}>
              <Trabalho t={t} />
            </Linha>
          ))}
        </Lista>
        {onPedir && <PedirTarefa onPedir={onPedir} focar={focarPedido} />}
      </div>

      <div>
        {prontas.length > 0 && (
          <Recolhido titulo={`Terminadas (${prontas.length})`}>
            <ul className="divide-y divide-border">
              {prontas.map((t) => (
                <Linha key={t.id} titulo={t.titulo} detalhe={t.resultado ?? t.trabalho_longo?.relatorio?.frase ?? 'Terminada'}>
                  <Trabalho t={t} />
                </Linha>
              ))}
            </ul>
          </Recolhido>
        )}
        {decididas.length > 0 && (
          <Recolhido titulo={`Você já decidiu (${decididas.length})`}>
            <ul className="divide-y divide-border">
              {decididas.map((c) => (
                <Linha key={c.id} titulo={c.titulo} detalhe={c.estado?.rotulo ?? c.status}>
                  <Stack gap={1} className="text-sm">
                    {(c.estado?.detalhe ?? c.motivo) && <p>{c.estado?.detalhe ?? c.motivo}</p>}
                    {c.mensagem?.texto && <p className="whitespace-pre-line text-muted-foreground">{c.mensagem.texto}</p>}
                  </Stack>
                </Linha>
              ))}
            </ul>
          </Recolhido>
        )}
        {/* Vigia com nome repetido espera a escolha da pessoa: já nasce aberto. */}
        {/* Com agenda conectada, o compromisso de hoje vem antes das rotinas, como no protótipo. Choque de horário já abre. */}
        <Recolhido
          titulo={agenda ? `Agenda e rotinas (${agenda.length + rotinas.length})` : `Lembretes e rotinas (${rotinas.length})`}
          aberto={rotinas.some((x) => x.estado === 'confirmar') || !!agenda?.some((c) => c.choque)}
        >
          {agenda && <AgendaDeHoje compromissos={agenda} />}
          <RotinasDoDono rotinas={rotinas} />
        </Recolhido>
        {avisos.length > 0 && (
          <Recolhido titulo={`Avisos da Jana (${avisos.length})`}>
            <AvisosDaJana avisos={avisos} onPerguntar={onPedir} />
          </Recolhido>
        )}
        {(dono.semana || dono.relatorio) && (
          <Recolhido titulo="Resultados da semana e do mês">
            <ResultadoDaSemana semana={dono.semana} />
            <RelatorioMensal relatorio={dono.relatorio} />
          </Recolhido>
        )}
        {sugestoes.length > 0 && (
          <Recolhido titulo={`Sugestões da Jana (${sugestoes.length})`}>
            <SugestoesDaJana sugestoes={sugestoes} onPedir={onPedir} />
          </Recolhido>
        )}
        {/* Como no protótipo: o que ficou para depois vem por último. */}
        {adiadas.length > 0 && (
          <Recolhido titulo={`Você deixou para depois (${adiadas.length})`}>
            <ul className="divide-y divide-border" aria-label="Você deixou para depois">
              {adiadas.map((c) => (
                <Adiada key={c.id} c={c} />
              ))}
            </ul>
          </Recolhido>
        )}
      </div>
    </Stack>
  );
}
