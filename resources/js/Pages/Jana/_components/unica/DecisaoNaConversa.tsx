// A abertura curta e as decisões dentro da conversa, uma por vez (RUNBOOK-tela-unica, "Seis mudanças").
// A decisão é a mesma do motor (useDecisao): mesma rota, mesmo texto conferido pelo servidor. O que o
// motor marcou só para a lista espera a pessoa tocar em "Ver agora".

import { Link, router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Textarea } from '@/Components/ui/textarea';
import { AlertTriangle, ChevronRight } from 'lucide-react';
import { nomeLegivel } from '@/Lib/nome-legivel';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { EscolhaDaPessoa, CodigoNoWhatsapp, DesfazerNoCartao, JeitoNoCartao, MotivoDoNao, falta, useAgora, brl, pct, useDecisao } from './motor';
import type { Candidato, Cartao, DegrauDoTipo, MotivoRecusa, RegistroLigado, SugestaoDeDegrau } from './motor';
import type { CartoesPedidos } from '../AssistantUiChat';
import { TelasLigadas } from './FichaAoLado';
import { tituloSemValor } from './tituloDoCartao';
import type { PartesDoDono } from './partesDoDono';

// Alvo de toque de 44 px no celular; no computador, a altura normal do botão.
// Neste tema `rounded-lg` mede 12 px e `rounded-md` 6 px; o raio 8 vai literal. No computador, os 38 px, o raio 8 e os 13,5 px do botão do protótipo (`.btn` de `jana-unica-page.jsx`).
const TOQUE = 'min-h-11 md:min-h-[38px] rounded-[8px] text-[length:var(--fs-4)]';

// O cartão da decisão (UC-JUNICA-101; protótipo `.card`): uma caixa só, para a pessoa ver onde a decisão começa e acaba.
export const CARTAO = 'rounded-[12px] border border-border bg-card p-4';

const ehDeHoje = (c: Cartao) => c.aviso === 'imediato' || c.aviso === 'resumo';

function saudacao(): string {
  const h = new Date().getHours();
  return h < 12 ? 'Bom dia!' : h < 18 ? 'Boa tarde!' : 'Boa noite!';
}

function abertura(hoje: number, depois: number): string {
  if (hoje === 1) return 'Uma coisa precisa de você hoje.';
  if (hoje > 1) return `${hoje} coisas precisam de você hoje. Trago uma de cada vez.`;
  if (depois > 0) return 'Nada é urgente hoje.';
  return 'Nada precisa de você agora.';
}

const fraseDosChamados = (n: number) => (n === 1 ? '1 chamado espera a sua decisão.' : `${n} chamados esperam a sua decisão.`);

export function Fala({ children }: { children: ReactNode }) {
  return (
    // Protótipo `.m{gap:10px}` · `.m>.av{24px; raio 6; fundo de destaque}` · fala em 15 px (`--t3`),
    // ocupando a coluna (`.m>div{flex:1}`). Medido em 2026-12-18: era avatar 32 redondo e texto 14 px.
    <Inline gap={3} align="start" className="gap-2.5 px-4 py-2">
      <Inline justify="center" gap={0} aria-hidden className="h-6 w-6 shrink-0 rounded-md bg-primary text-[length:var(--fs-3)] font-semibold text-primary-foreground">
        J
      </Inline>
      <Stack gap={2} className="min-w-0 flex-1 text-[length:var(--fs-5)] leading-normal">
        {children}
      </Stack>
    </Inline>
  );
}

/** O que acabou de ser aprovado, com o tempo que falta para sair. Lote se desfaz em Tarefas. */
function Desfazer({ janelas }: { janelas: PartesDoDono['desfazer'] }) {
  const sozinhas = janelas.filter((j) => !j.lote && j.tarefas[0]);
  const agora = useAgora(sozinhas.length > 0);
  const erro = (usePage().props as { errors?: Record<string, string> }).errors?.desfazer;
  return (
    <>
      {sozinhas
        .filter((j) => falta(j.ate, agora) > 0)
        .map((j) => (
          <Inline key={j.tarefas[0]!.id} wrap gap={2} className="py-1 pl-[50px] pr-4 text-xs text-muted-foreground">
            <span>{j.tarefas[0]!.titulo}</span>
            <DesfazerNoCartao tarefa={j.tarefas[0]!.id} ate={j.ate} />
          </Inline>
        ))}
      {erro && (
        <p role="alert" className="pl-[50px] pr-4 text-xs text-destructive">
          {erro}
        </p>
      )}
    </>
  );
}

/** Quanto tempo a falha de envio fica na conversa depois do sim. Depois disso, está em Tarefas. */
const JANELA_DA_FALHA_MS = 24 * 60 * 60 * 1000;

/**
 * O envio aprovado que não saiu volta à conversa (UC-JUNICA-79; protótipo `jana-unica-page.jsx`,
 * `registro()` com o alerta e "Usar outro contato"): o que aconteceu e o que fazer. No recado com mais de
 * uma pessoa, "Usar outro contato" devolve a decisão à fila com outra pessoa; nada é aprovado nem enviado.
 */
function FalhasDeEnvio({ decididas, onReaberta }: { decididas: Cartao[]; onReaberta: (id: number) => void }) {
  const [agora] = useState(() => Date.now());
  const [enviando, setEnviando] = useState<number | null>(null);
  const erros = (usePage().props as { errors?: Record<string, string> }).errors;
  const falhas = decididas.filter(
    (c) => c.falha_envio && c.decidida_em && agora - Date.parse(c.decidida_em) < JANELA_DA_FALHA_MS,
  );
  if (falhas.length === 0) return null;
  const outro = (id: number) => {
    setEnviando(id);
    router.post(`/forja/motor/${id}/outro-contato`, {}, { preserveScroll: true, onSuccess: () => onReaberta(id), onFinish: () => setEnviando(null) });
  };
  return (
    <>
      {falhas.map((c) => {
        const f = c.falha_envio!;
        return (
          <Stack key={c.id} gap={1} data-contract="falha-de-envio" className="py-1 pl-[50px] pr-4 text-xs">
            <Inline wrap gap={2} role="alert">
              <AlertTriangle aria-hidden className="h-3.5 w-3.5 shrink-0 text-destructive" />
              <span>
                {c.titulo}: não saiu, {f.motivo}.
              </span>
              {f.outro_contato ? (
                <button type="button" disabled={enviando === c.id} onClick={() => outro(c.id)} className="min-h-11 text-primary hover:underline disabled:opacity-60 md:min-h-0">
                  Usar outro contato
                </button>
              ) : (
                <span className="text-muted-foreground">{f.fazer}</span>
              )}
            </Inline>
            {erros?.tarefa === String(c.id) && erros.decisao && <p className="text-destructive">{erros.decisao}</p>}
          </Stack>
        );
      })}
    </>
  );
}

/**
 * "WhatsApp para [Quem recebe ⌄]" (UC-JUNICA-46; protótipo `jana-unica-page.jsx`, `quem` no cartão): no
 * recado com mais de uma pessoa possível, a pessoa troca o contato ali mesmo. Trocar pede ao motor, que
 * remonta o texto e o hash para a pessoa nova; não aprova nem envia nada.
 */
function QuemRecebe({
  tarefa,
  escolhido,
  atual,
  candidatos,
  onTrocando,
}: {
  tarefa: number;
  escolhido: string | null | undefined;
  atual: string | undefined;
  candidatos: Candidato[];
  onTrocando: (sim: boolean) => void;
}) {
  const [salvando, setSalvando] = useState(false);
  const valor = escolhido ?? candidatos.map((p) => `${p.tipo}:${p.id}`).find((_, i) => candidatos[i]!.nome === atual) ?? '';
  const trocar = (v: string) => {
    const [tipo, id] = v.split(':');
    if (!tipo || !id || v === valor) return;
    setSalvando(true);
    onTrocando(true);
    router.post(`/forja/motor/${tarefa}/destinatario`, { tipo, pessoa_id: Number(id) }, {
      preserveScroll: true,
      onFinish: () => {
        setSalvando(false);
        onTrocando(false);
      },
    });
  };
  return (
    <Select value={valor} disabled={salvando} onValueChange={trocar}>
      <SelectTrigger
        aria-label="Quem recebe"
        data-contract="quem-recebe"
        className="inline-flex h-auto min-h-11 w-auto gap-1 px-1.5 font-medium md:min-h-0"
      >
        <SelectValue placeholder={atual ?? 'Escolha'} />
      </SelectTrigger>
      <SelectContent>
        {candidatos.map((p) => (
          <SafeSelectItem key={`${p.tipo}:${p.id}`} value={`${p.tipo}:${p.id}`}>
            {p.nome}, {p.rotulo.toLowerCase()}
          </SafeSelectItem>
        ))}
      </SelectContent>
    </Select>
  );
}

/**
 * Depois do sim, o que a Jana aprendeu (UC-JUNICA-47): o texto mudado ensina o jeito de escrever, e a
 * sugestão de degrau que o motor já calcula vira a pergunta "posso fazer sozinha?". Responder usa as
 * mesmas rotas de Ajustes; só o dono muda.
 */
function DepoisDoSim({ editada, tipo }: { editada: boolean; tipo: DegrauDoTipo | null }) {
  // A sugestão do momento do sim: depois de responder, o servidor a tira, e a resposta fica à vista.
  const [s] = useState<SugestaoDeDegrau | null>(tipo?.sugestao ?? null);
  const [resposta, setResposta] = useState<string | null>(null);
  const [salvando, setSalvando] = useState(false);
  const erro = (usePage().props as { errors?: Record<string, string> }).errors?.degrau;
  if (!editada && !s) return null;
  const responder = (url: string, dados: Record<string, string>, texto: string) => {
    setSalvando(true);
    router.post(url, dados, { preserveScroll: true, onSuccess: () => setResposta(texto), onFinish: () => setSalvando(false) });
  };
  return (
    <Fala>
      <Stack gap={2} data-contract="aprendizado-do-sim">
        {editada && <p>Você mudou o texto. Vou aprender com isso: quando as suas correções se repetirem, passo a escrever do seu jeito.</p>}
        {s && tipo && (resposta ? (
          <p>{resposta}</p>
        ) : (
          <>
            <p>{s.texto}</p>
            <Inline wrap gap={2}>
              <Button className={TOQUE} disabled={salvando} onClick={() => responder('/forja/motor/degraus', { acao: tipo.acao, degrau: s.para }, `Combinado. ${tipo.rotulo}: ${s.rotulo}.`)}>
                Pode
              </Button>
              <Button className={TOQUE} variant="outline" disabled={salvando} onClick={() => responder('/forja/motor/degraus/sugestao', { acao: tipo.acao }, 'Certo, continuo perguntando.')}>
                Continue perguntando
              </Button>
            </Inline>
          </>
        ))}
        {erro && (
          <p role="alert" className="text-xs text-destructive">
            {erro}
          </p>
        )}
      </Stack>
    </Fala>
  );
}

export function Decisao({
  c,
  envioLigado,
  emPausa,
  motivos,
  resta,
  onAbrirFicha,
  onAprovado,
}: {
  c: Cartao;
  envioLigado: boolean;
  emPausa: boolean;
  motivos: MotivoRecusa[];
  resta: string | null;
  onAbrirFicha: (r: RegistroLigado) => void;
  onAprovado: (editada: boolean) => void;
}) {
  const d = useDecisao(c, envioLigado, onAprovado);
  const { m } = d;
  const [modo, setModo] = useState<'ver' | 'editar' | 'depois' | 'nao'>('ver');
  // Recado com mais de uma pessoa possível: o dono troca o contato antes do sim (UC-JUNICA-46). Trocar só
  // muda o cartão (o motor remonta o texto e o hash); o envio segue atrás das chaves de sempre. Enquanto
  // o motor remonta, o sim espera: a mensagem não sai para quem ainda está no cartão.
  const outros = d.pronta && (m?.candidatos?.length ?? 0) > 1;
  const [trocando, setTrocando] = useState(false);
  const podeAprovar = d.podeAprovar && !trocando;

  // Ctrl+Enter aprova, como na âncora (UC-JUNICA-42): só com o "Sim" à vista e habilitado, e nunca de dentro
  // de um campo, do painel ao lado ou de uma janela — ali o Enter é de quem está escrevendo.
  const decidirRef = useRef(d.decidir);
  decidirRef.current = d.decidir;
  const atalho = modo === 'ver' && podeAprovar;
  useEffect(() => {
    if (!atalho) return;
    function onKey(e: KeyboardEvent) {
      if (!e.ctrlKey || e.key !== 'Enter' || e.altKey || e.shiftKey || e.metaKey) return;
      const alvo = e.target instanceof HTMLElement ? e.target : null;
      if (alvo && (alvo.isContentEditable || alvo.closest('input, textarea, select, [role="dialog"], [data-panel-id="lado"], #lado'))) return;
      e.preventDefault();
      decidirRef.current('aprovar');
    }
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [atalho]);

  const sim = d.rascunho ? 'Sim, guardar o rascunho' : d.vaiSair && !emPausa ? 'Sim, mandar' : 'Sim, aprovar';
  // O botão não promete o que não acontece: diz aqui quando o sim não manda nada.
  const semEnvio = !d.pronta || d.escolhendo
    ? null
    : !m!.na_lista
      ? 'Esta ação ainda não manda mensagem.'
      : !d.ligado
        ? 'O envio está desligado: nada sai.'
        : emPausa
          ? 'Estou em pausa: fica guardado e sai quando você tirar a pausa.'
          : null;

  const atraso = d.recado ? null : c.detalhe.maior_atraso_dias;

  return (
    <Stack gap={2}>
      <Stack gap={3} asChild className={CARTAO}>
        <section data-contract="decisao-na-conversa" data-testid={`jana-decisao-${c.id}`} aria-label={`Decidir: ${c.titulo}`}>
          {/* Quem à esquerda, quanto à direita; estreito, o valor desce. */}
          <Inline wrap gap={4} align="start" justify="between" className="gap-y-1">
            <Stack gap={0} className="min-w-0 flex-1 basis-56">
              <h2 className="break-words text-lg font-semibold leading-[1.3] tracking-[-0.01em]">{nomeLegivel(tituloSemValor(c.titulo, d.recado ? null : c.rs_em_jogo))}</h2>
              {atraso != null && (
                <p className="text-[length:var(--fs-4)] font-medium text-destructive-fg">
                  {atraso === 1 ? '1 dia de atraso' : `${atraso} dias de atraso`}
                </p>
              )}
            </Stack>
            {!d.recado && (
              <p className="shrink-0 whitespace-nowrap text-lg font-semibold leading-[1.3] tracking-[-0.01em] tabular-nums md:text-right">
                {brl(c.rs_em_jogo)} <span className="text-[length:var(--fs-3)] font-normal tracking-normal text-muted-foreground md:block">em jogo</span>
              </p>
            )}
          </Inline>
          {/* UC-JUNICA-86: a área está com alguém da equipe; o cartão diz por que chegou ao dono. */}
          {c.comQuem && (
            <p className="text-[length:var(--fs-3)] text-muted-foreground">
              {c.comQuem.voltou ? `Estava com ${c.comQuem.nome}, que não respondeu desde ontem. Voltou para você.` : `Estava com ${c.comQuem.nome}. Você pegou para decidir.`}
            </p>
          )}

          {m && d.escolhendo && <EscolhaDaPessoa tarefa={c.id} motivo={m.motivo ?? null} candidatos={m.candidatos ?? []} />}
          {m && !d.escolhendo && (
            <Stack gap={0} data-contract="mensagem-exata" className="overflow-hidden rounded-[8px] border border-border">
              {d.pronta || d.rascunho ? (
                <>
                  {/* Para quem vai, separado do texto que sai: a pessoa confere um e depois o outro. */}
                  <p className="border-b border-border bg-muted px-3.5 py-2 text-[length:var(--fs-3)] text-muted-foreground">
                    {d.rascunho ? (
                      <>{m.canal ?? 'Rascunho interno'}. Nada sai da empresa.</>
                    ) : (
                      <>
                        {m.canal} para{' '}
                        {outros ? (
                          <QuemRecebe tarefa={c.id} escolhido={m.escolhido} atual={m.destinatario?.nome} candidatos={m.candidatos ?? []} onTrocando={setTrocando} />
                        ) : (
                          <span className="font-medium text-foreground">{nomeLegivel(m.destinatario?.nome ?? '')}</span>
                        )}
                        {m.destinatario?.celular && `, ${m.destinatario.celular}`}
                      </>
                    )}
                  </p>
                  <Stack gap={2} className="px-3.5 py-3">
                    {modo === 'editar' ? (
                      <>
                        <Textarea
                          autoFocus
                          value={d.texto}
                          maxLength={m.limite ?? 1000}
                          rows={7}
                          onChange={(e) => d.setTexto(e.target.value)}
                          aria-label="Texto da mensagem"
                        />
                        {!m.livre && (
                          <p className="text-xs text-muted-foreground">
                            O valor e o destinatário vêm do sistema e não mudam.
                            {m.marca_link && ` Mantenha ${m.marca_link}: ele vira o link de pagamento.`} Não coloque outro valor em R$.
                          </p>
                        )}
                      </>
                    ) : (
                      <p className="whitespace-pre-line break-words text-[length:var(--fs-4)] tabular-nums">{d.rascunho ? m.texto : d.texto}</p>
                    )}
                    {d.pronta && !d.editada && <JeitoNoCartao jeito={m.jeito} />}
                  </Stack>
                </>
              ) : (
                <p className="px-3.5 py-3 text-[length:var(--fs-3)] text-muted-foreground">{m.motivo ?? 'A mensagem não ficou pronta.'}</p>
              )}
            </Stack>
          )}

          {semEnvio && <p className="text-xs text-muted-foreground">{semEnvio}</p>}
          {d.erro && (
            <p role="alert" className="text-xs text-destructive">
              {d.erro}
            </p>
          )}

          {/* A resposta, separada por uma linha do que está sendo decidido. */}
          <Stack gap={3} className="-mx-4 border-t border-border px-4 pt-3">
            <Inline wrap gap={2} justify="between">
              {modo === 'nao' ? (
                <MotivoDoNao
                  c={c}
                  motivos={motivos}
                  enviando={d.enviando}
                  diasJaFalei={d.diasJaFalei}
                  onRecusar={(tipo, nota) => d.decidir('recusar', tipo, nota)}
                  onVoltar={() => setModo('ver')}
                />
              ) : modo === 'depois' ? (
                <Inline wrap gap={2}>
                  <Button className={TOQUE} disabled={d.enviando} onClick={() => d.decidir('parquear')}>
                    Daqui a uma semana
                  </Button>
                  <Button className={TOQUE} variant="outline" onClick={() => setModo('nao')}>
                    Não fazer
                  </Button>
                  <Button className={TOQUE} variant="ghost" onClick={() => setModo('ver')}>
                    Voltar
                  </Button>
                </Inline>
              ) : (
                <Inline wrap gap={2}>
                  <Button className={`${TOQUE} font-semibold`} disabled={!podeAprovar} onClick={() => d.decidir('aprovar')} aria-keyshortcuts="Control+Enter">
                    {sim}
                  </Button>
                  {d.pronta && (
                    <Button className={TOQUE} variant="outline" onClick={() => setModo(modo === 'editar' ? 'ver' : 'editar')}>
                      {modo === 'editar' ? 'Pronto' : 'Editar'}
                    </Button>
                  )}
                  {d.editada && (
                    <Button className={TOQUE} variant="ghost" onClick={() => d.setTexto(m?.texto ?? '')}>
                      Voltar ao texto do sistema
                    </Button>
                  )}
                  <Button className={TOQUE} variant="ghost" onClick={() => setModo('depois')}>
                    Depois
                  </Button>
                </Inline>
              )}

              {/* O registro em que a decisão se apoia fica à vista: abre ao lado, numa aba (UC-JUNICA-26). À direita
                  dos botões e em tom de apoio: é consulta, não resposta. */}
              <TelasLigadas ligadas={c.ligadas ?? []} onAbrir={onAbrirFicha} noCartao={c.titulo} />
            </Inline>

            <details className="group text-xs text-muted-foreground">
              <Inline asChild gap={1} className="w-fit cursor-pointer list-none hover:text-foreground [&::-webkit-details-marker]:hidden">
                <summary>
                  <ChevronRight aria-hidden className="h-3.5 w-3.5 transition-transform group-open:rotate-90" />
                  Ver detalhes
                </summary>
              </Inline>
              <Stack gap={1} className="pl-[18px] pt-1">
                {!d.recado && <p>Chance de dar certo: {pct(c.chance)}. {c.detalhe.fonte_chance}</p>}
                {c.conta && <p>{c.conta}</p>}
                {c.estado?.proximo && <p>Próximo passo: {c.estado.proximo}</p>}
                {c.tela?.href.startsWith('/') && (
                  <Link href={c.tela.href} className="font-medium text-primary hover:underline">
                    {c.tela.rotulo}
                  </Link>
                )}
                <CodigoNoWhatsapp codigo={c.codigo} />
              </Stack>
            </details>
          </Stack>
        </section>
      </Stack>
      {resta && <p className="text-xs text-muted-foreground">{resta}</p>}
    </Stack>
  );
}

/**
 * A pausa dita na conversa (UC-JUNICA-53; protótipo jana-unica-page.jsx, a linha `pausa` na thread): quem
 * pausou vê ali mesmo que a Jana só responde, e volta com um toque. A pausa é a mesma do painel e do motor.
 */
function PausaNaConversa() {
  const [salvando, setSalvando] = useState(false);
  const voltar = () => {
    setSalvando(true);
    router.post('/forja/motor/pausa', { pausado: false }, { preserveScroll: true, onFinish: () => setSalvando(false) });
  };
  return (
    <Inline wrap gap={2} role="status" data-contract="jana-pausa-na-conversa" className="py-2 pl-[50px] pr-4 text-sm">
      <span className="text-muted-foreground">Estou em pausa: respondo, mas não faço nada sozinha.</span>
      <button type="button" disabled={salvando} onClick={voltar} className="min-h-11 text-primary hover:underline disabled:opacity-60">
        {salvando ? 'Voltando…' : 'Voltar a trabalhar'}
      </button>
    </Inline>
  );
}

export default function DecisaoNaConversa({
  dono,
  enviadas,
  pedidos,
  onVerMetas,
  onAbrirFicha,
  comAbertura = true,
  escolhida = null,
  chamados,
}: {
  dono: PartesDoDono;
  /** Mensagens mandadas nesta visita: cada uma recolhe a decisão, para a resposta ficar à vista. */
  enviadas: number;
  /** Cartões que o último pedido montou: vêm antes da fila e já abertos, logo abaixo da resposta. */
  pedidos: CartoesPedidos;
  onVerMetas: () => void;
  onAbrirFicha: (r: RegistroLigado) => void;
  /** A saudação com o resumo da manhã. Num assunto não entra: o topo dele já diz o que espera. */
  comAbertura?: boolean;
  /** A decisão tocada na lista de assuntos (UC-JUNICA-89): vem antes da fila, até a próxima mensagem. */
  escolhida?: { id: number; vez: number } | null;
  /** Os do canal Chamados que esperam o dono da plataforma (UC-JUNICA-100). */
  chamados?: { quantos: number; /** O rascunho da semana espera o sim (UC-VOZ-45). */ novidade?: boolean; abrir: () => void };
}) {
  const hoje = dono.propostas.filter(ehDeHoje);
  const depois = dono.propostas.filter((c) => !ehDeHoje(c));
  // A frase de abertura não muda enquanto a pessoa decide.
  const [inicio] = useState(() => ({ oi: saudacao(), frase: abertura(hoje.length, depois.length), nada: hoje.length + depois.length === 0 }));
  const quantosChamados = chamados?.quantos ?? 0;
  const noCanal = [quantosChamados > 0 && fraseDosChamados(quantosChamados), chamados?.novidade && 'As novidades da semana esperam o seu sim.'].filter(Boolean).join(' ');
  const [verDepois, setVerDepois] = useState(false);
  const [abertaEm, setAbertaEm] = useState(0);
  // O último sim desta visita: a conversa diz o que a Jana aprendeu até a próxima mensagem.
  const [aprovou, setAprovou] = useState<{ acao: string; editada: boolean; vez: number; n: number } | null>(null);
  // O recado que voltou à fila por "Usar outro contato" abre na hora, como no protótipo (UC-JUNICA-79).
  const [reaberta, setReaberta] = useState<number | null>(null);

  const [tocada, setTocada] = useState({ vez: 0, em: 0 });
  if (escolhida && escolhida.vez !== tocada.vez) setTocada({ vez: escolhida.vez, em: enviadas });
  const daLista = escolhida && tocada.em === enviadas ? dono.propostas.find((c) => c.id === escolhida.id) : undefined;
  const pedida = daLista ?? dono.propostas.find((c) => pedidos.ids.includes(c.id)) ?? (reaberta !== null ? dono.propostas.find((c) => c.reabre === reaberta) : undefined);
  const atual = pedida ?? hoje[0] ?? (verDepois ? depois[0] : undefined);
  const aberta = enviadas === abertaEm || !!daLista || (!!pedida && (pedidos.vez === enviadas || (reaberta !== null && pedida.reabre === reaberta)));
  const faltam = hoje.length - 1;
  const resta = !hoje[0] || pedida ? null : faltam > 0 ? `Depois desta, ${faltam === 1 ? 'falta 1' : `faltam ${faltam}`} para hoje.` : 'É a última de hoje.';

  return (
    <div data-contract="jana-fala">
      {comAbertura && enviadas === 0 && (
        <Fala>
          <p>
            {inicio.oi} {inicio.nada && noCanal ? noCanal : inicio.frase}
          </p>
          {!inicio.nada && noCanal && <p>{noCanal}</p>}
          {noCanal && (
            <Button size="sm" variant="outline" className="self-start" onClick={chamados?.abrir}>
              {quantosChamados === 0 ? 'Ver as novidades' : quantosChamados === 1 ? 'Ver o chamado' : 'Ver os chamados'}
            </Button>
          )}
          {/* -mt-1: 4px da fala até o resumo, como `.resumo{margin-top:4px}` do protótipo (a `Fala` separa por 8px). */}
          <Inline wrap gap={3} align="start" className="-mt-1 text-[length:var(--fs-3)]">
            {dono.resumo && (
              <details>
                <summary className="cursor-pointer text-primary">Resumo da manhã</summary>
                <p className="whitespace-pre-line pt-1">{dono.resumo.texto}</p>
              </details>
            )}
            <button type="button" className="text-primary hover:underline" onClick={onVerMetas}>
              Como estão as metas
            </button>
          </Inline>
        </Fala>
      )}
      {dono.emPausa && <PausaNaConversa />}
      <Desfazer janelas={dono.desfazer ?? []} />
      <FalhasDeEnvio decididas={dono.decididas ?? []} onReaberta={setReaberta} />
      {aprovou && aprovou.vez === enviadas && (
        <DepoisDoSim
          key={aprovou.n}
          editada={aprovou.editada}
          tipo={(dono.degraus ?? []).find((g) => g.acao === aprovou.acao) ?? null}
        />
      )}
      {atual && !aberta ? (
        <Inline wrap gap={2} className="py-2 pl-[50px] pr-4 text-sm">
          <span className="text-muted-foreground">Espera você: {atual.titulo}</span>
          <Button size="sm" variant="outline" onClick={() => setAbertaEm(enviadas)}>
            Voltar à decisão
          </Button>
        </Inline>
      ) : atual ? (
        <Fala>
          <Decisao
            // A troca de contato remonta o texto no servidor: o hash novo recomeça a decisão com ele.
            key={`${atual.id}:${atual.mensagem?.hash ?? ''}`}
            c={atual}
            envioLigado={dono.envioLigado}
            emPausa={dono.emPausa}
            motivos={dono.motivosRecusa ?? []}
            resta={resta}
            onAbrirFicha={onAbrirFicha}
            onAprovado={(editada) => setAprovou((a) => ({ acao: atual.acao, editada, vez: enviadas, n: (a?.n ?? 0) + 1 }))}
          />
        </Fala>
      ) : depois.length > 0 ? (
        <Fala>
          <p>{depois.length === 1 ? 'Há 1 decisão que pode esperar.' : `Há ${depois.length} decisões que podem esperar.`}</p>
          <Inline>
            <Button size="sm" variant="outline" onClick={() => setVerDepois(true)}>
              Ver agora
            </Button>
          </Inline>
        </Fala>
      ) : null}
    </div>
  );
}
