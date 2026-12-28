// A gaveta da tarefa — âncora: prototipo-ui/cowork/Wagner/forja-issue-drawer.jsx. Tudo o que se sabe e se muda
// de uma tarefa, em um lugar. O que cada situação aceita, quem pode e o histórico são do servidor.
import { useCallback, useEffect, useState, type FormEvent } from 'react';
import { usePage } from '@inertiajs/react';
import { Box, Grid, Inline, Stack, Text } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { Skeleton } from '@/Components/ui/skeleton';
import { Switch } from '@/Components/ui/switch';
import { useCockpit } from '@/Hooks/useCockpit';
import { useConfirmarAcao } from '@/Hooks/useConfirmarAcao';
import { modulosDoMenu } from '@/Lib/abas-chamados';
import { falar } from '@/Lib/chamados';
import { GRAVIDADES, PRIORIDADES, SITUACAO, TIPOS, diaEHora, lerHoras, numero, plural, useAcao } from '../../Desenvolvimento/_components/comum';
import { Escolher, Escrever, LinkDaTarefa, Miudo, Situacao } from '../../Desenvolvimento/_components/pecas';
import RelatoDaTarefa from './RelatoDaTarefa';
import { quemFaz, type RecursosDaTela } from './tarefaNaTela';

type Extra = string | number | boolean | null | undefined;
interface Tarefa {
  id: string; numero: string; titulo: string; detalhes: string | null; tipo: string | null; situacao: string; pode_ir: string[]; prioridade: string; modulo: string | null; quem: string | null; quem_nome: string | null; dono_saiu: boolean;
  prazo: string | null; horas: number | null; extras: Record<string, Extra>; conferida: string | null; aprovacoes: string[]; clientes: number; pedidos: number;
  versao: { produto: string; numero: string; situacao: string; publicada_em: string | null } | null; horas_feitas: number; notas: Array<{ nota: number; texto: string | null }>; travada_por: string[];
  subtarefas: Array<{ task_id: string; title: string; status: string }>; codigo: Array<{ action: string; pr_number: number | null; branch: string | null; occurred_at: string | null }>;
  comentarios: Array<{ author: string; body: string; created_at: string }>; historico: Array<{ event_type: string; from_value: string | null; to_value: string | null; author: string | null; note: string | null; occurred_at: string | null; campo?: string | null; texto_antes?: string | null }>;
}
const IMPACTOS = [{ value: '3', label: 'Muito' }, { value: '2', label: 'Bastante' }, { value: '1', label: 'Um pouco' }];
/** O protótipo e o servidor falam em ISO; aqui sai o dia e a hora do servidor, sem trocar o fuso. */
const quando = (d: string | null) => diaEHora(d?.replace('T', ' '));

/** O valor como a tela mostra: nome da prioridade, dia por extenso, texto cortado. */
const valorDoHistorico = (campo: string, v: string | null): string => {
  if (v === null || v === '') return 'vazio';
  if (campo === 'Manutenção' || campo === 'Mudança sensível') return v === '1' ? 'sim' : 'não';
  if (/^\d{4}-\d\d-\d\d/.test(v)) return v.slice(0, 10).split('-').reverse().join('/');
  const nome = { Prioridade: PRIORIDADES, 'O que é': TIPOS, Gravidade: GRAVIDADES, 'Quanto ajuda': IMPACTOS }[campo]?.find((o) => o.value === v)?.label;
  return nome ?? `“${v.length > 80 ? `${v.slice(0, 80)}…` : v}”`;
};

const frase = (h: Tarefa['historico'][number]): string => {
  if (h.event_type === 'created') return 'criou a tarefa';
  if (h.event_type === 'status_changed') return `mudou de ${SITUACAO[h.from_value ?? ''] ?? h.from_value} para ${SITUACAO[h.to_value ?? ''] ?? h.to_value}`;
  if (h.event_type === 'assigned') return h.to_value ? `passou para ${h.to_value}` : 'tirou quem fazia';
  if (h.campo) return `mudou ${h.campo.toLowerCase()} de ${valorDoHistorico(h.campo, h.from_value)} para ${valorDoHistorico(h.campo, h.to_value)}`;
  return h.note ?? 'mudou a tarefa';
};

/** Texto que se salva quando a pessoa quer: o botão só aparece com mudança. */
function Texto({ rotulo, valor, salvar, linhas = 3, ajuda, limite, tipo, pode }: { rotulo: string; valor: string; salvar: (v: string) => Promise<unknown>; linhas?: number; ajuda?: string; limite: number; tipo?: string; pode: boolean }) {
  const [t, setT] = useState(valor);
  useEffect(() => setT(valor), [valor]);
  return (
    <Stack gap={1}>
      <Escrever rotulo={rotulo} valor={t} mudar={setT} linhas={tipo || linhas === 1 ? undefined : linhas} tipo={tipo} ajuda={ajuda} limite={limite} desligado={!pode} />
      {t !== valor && <Inline gap={2}><Button size="sm" onClick={() => void salvar(t.trim())}>Salvar</Button><Button size="sm" variant="ghost" onClick={() => setT(valor)}>Desfazer</Button></Inline>}
    </Stack>
  );
}

/** Uma linha com um campo e um botão: comentário, subtarefa, dependência, horas. */
function Linha({ rotulo, botao, mandar, area }: { rotulo: string; botao: string; mandar: (v: string) => Promise<string | null>; area?: boolean }) {
  const [v, setV] = useState('');
  const [erro, setErro] = useState<string | null>(null);
  const enviar = async (e: FormEvent) => {
    e.preventDefault();
    if (!v.trim()) return;
    const r = await mandar(v.trim());
    setErro(r);
    if (r === null) setV('');
  };
  return (
    <form onSubmit={(e) => void enviar(e)}>
      <Stack gap={1}>
        {area
          ? <><Escrever rotulo={rotulo} linhas={2} limite={5000} valor={v} mudar={setV} /><Button type="submit" size="sm" className="self-start" disabled={!v.trim()}>{botao}</Button></>
          : <Inline gap={2}><Input aria-label={rotulo} placeholder={rotulo} value={v} onChange={(e) => setV(e.target.value)} /><Button type="submit" size="sm" variant="outline" disabled={!v.trim()}>{botao}</Button></Inline>}
        {erro && <Text size="sm" tone="destructive" role="alert">{erro}</Text>}
      </Stack>
    </form>
  );
}

const Parte = ({ titulo, children }: { titulo: string; children: React.ReactNode }) => <Stack gap={2} asChild><section aria-label={titulo}><Text as="h3" size="sm" weight="semibold">{titulo}</Text>{children}</section></Stack>;

export default function GavetaDaTarefa({ id, recursos, fechar, abrir }: { id: string; recursos: RecursosDaTela; fechar: () => void; abrir: (id: string) => void }) {
  const { agir, indo } = useAcao(['tasks', 'kpis', 'pendencias']);
  const { pedir, dialogo } = useConfirmarAcao();
  const cockpit = useCockpit();
  const modulos = modulosDoMenu(usePage().props);
  const [t, setT] = useState<Tarefa | null>(null);
  const [falha, setFalha] = useState<string | null>(null);

  const ler = useCallback(async () => {
    const r = await falar<{ tarefa: Tarefa }>(`/forja/tarefas/${encodeURIComponent(id)}`, undefined, undefined, { 404: 'Não achei esta tarefa.' });
    setFalha(r.ok ? null : r.msg);
    if (r.dados) setT(r.dados.tarefa);
  }, [id]);
  useEffect(() => { setT(null); void ler(); }, [ler]);

  const { fazer, decidir } = recursos.pode;
  const enviar = async (acao: string, corpo: Record<string, unknown> = {}, quieto = false) => {
    const r = await agir(`/forja/tarefas/${encodeURIComponent(id)}${acao}`, corpo, quieto);
    if (r.erro === null) await ler();
    return r.erro;
  };
  // O valor que a pessoa tinha na frente vai junto: se outra mudou nesse meio-tempo, o servidor avisa em vez de apagar.
  const vistoAgora = (campo: string): unknown => (t ? { title: t.titulo, description: t.detalhes, status: t.situacao, owner: t.quem, priority: t.prioridade, type: t.tipo, module: t.modulo, due_date: t.prazo, estimate_h: t.horas }[campo] : null) ?? t?.extras[campo] ?? null;
  const mudar = (corpo: Record<string, unknown>) => enviar('', { ...corpo, vistos: Object.fromEntries(Object.keys(corpo).filter((c) => c !== 'motivo_recusa').map((c) => [c, vistoAgora(c)])) });
  const situar = (status: string) => {
    if (status === 'cancelled') pedir({ titulo: 'Cancelar esta tarefa?', descricao: 'Ela sai da fila. O histórico fica.', rotuloConfirmar: 'Cancelar tarefa', perigo: true, justificativa: { rotulo: 'Por que não vai ser feita', minimo: 3, maximo: 500 }, onConfirmar: (motivo_recusa) => void mudar({ status, motivo_recusa }) });
    else void mudar({ status });
  };
  const x = t?.extras ?? {};
  const txt = (v: Extra) => (v === null || v === undefined ? '' : String(v));

  return (
    <Sheet open onOpenChange={(v) => !v && fechar()}>
      <SheetContent container={cockpit} className="w-full overflow-y-auto outline-none sm:max-w-2xl" onOpenAutoFocus={(e) => { e.preventDefault(); (e.currentTarget as HTMLElement).focus(); }} data-contract="forja.tarefa.gaveta">
        <SheetHeader>
          <SheetTitle>{t?.titulo ?? 'Tarefa'}</SheetTitle>
          <SheetDescription>{t?.numero ?? id}</SheetDescription>
        </SheetHeader>
        <Box px={4} className="pb-6">
          {falha && <Stack gap={2} align="start"><Text size="sm" tone="destructive" role="alert">{falha}</Text><Button size="sm" variant="outline" onClick={() => void ler()}>Tentar de novo</Button></Stack>}
          {!t && !falha && <Stack gap={3} aria-busy="true"><Skeleton className="h-8 w-2/3" /><Skeleton className="h-40 w-full" /></Stack>}
          {t && (
            <Stack gap={5}>
              <Inline gap={2} wrap>
                <Situacao s={t.situacao} />
                {t.clientes > 0 && <Badge variant="info">{plural(t.clientes, 'cliente espera', 'clientes esperam')}</Badge>}
                {t.travada_por.length > 0 && <Badge variant="warning">Espera {t.travada_por.join(', ')}</Badge>}
                {t.dono_saiu && <Badge variant="danger">{t.quem_nome} saiu da equipe</Badge>}
                {t.versao && <Badge variant="neutral">{t.versao.situacao === 'publicada' ? 'Saiu na' : t.versao.situacao === 'desfeita' ? 'Desfeita na' : 'Vai na'} {t.versao.numero}</Badge>}
                {t.id.startsWith('CHAM-') && <RelatoDaTarefa tarefa={t.id} titulo={t.titulo} />}
              </Inline>
              {txt(x.devolvida_motivo) && t.situacao === 'doing' && <Box bg="muted" rounded="md" p={3}><Text size="sm"><b>Devolvida:</b> {txt(x.devolvida_motivo)}</Text></Box>}

              {(t.situacao === 'review' || (recursos.aprovar && x.sensivel)) && (
                <Inline gap={2} wrap>
                  {t.situacao === 'review' && fazer && <Button size="sm" disabled={indo} onClick={() => void enviar('/conferir')}>Conferi, está bom</Button>}
                  {t.situacao === 'review' && fazer && <Button size="sm" variant="outline" disabled={indo} onClick={() => pedir({ titulo: 'Devolver para quem fez?', descricao: 'O que falta vai como comentário.', rotuloConfirmar: 'Devolver', justificativa: { rotulo: 'O que falta', minimo: 3, maximo: 500 }, onConfirmar: (motivo) => void enviar('/devolver', { motivo }) })}>Devolver</Button>}
                  {recursos.aprovar && !!x.sensivel && decidir && <Button size="sm" variant="outline" disabled={indo} onClick={() => void enviar('/aprovar')}>Aprovar</Button>}
                  {t.aprovacoes.length > 0 && <Miudo>Aprovada por {t.aprovacoes.join(' e ')}</Miudo>}
                </Inline>
              )}
              {t.conferida && <Miudo>Conferida por {t.conferida}</Miudo>}

              <Grid fit="sm" gap={3}>
                <Escolher rotulo="Situação" valor={t.situacao} desligado={!fazer || indo} mudar={situar} opcoes={[t.situacao, ...t.pode_ir.filter((s) => s !== t.situacao)].map((s) => ({ value: s, label: SITUACAO[s] ?? s }))} />
                <Escolher rotulo="Quem faz" valor={t.quem ?? ''} vazio="Ninguém" desligado={!fazer || indo} mudar={(owner) => void mudar({ owner: owner || null })}
                  opcoes={[...quemFaz(recursos.pessoas), ...(t.quem && !quemFaz(recursos.pessoas).some((p) => p.value === t.quem) ? [{ value: t.quem, label: t.quem_nome ?? t.quem }] : [])]} />
                <Escolher rotulo="Prioridade" valor={t.prioridade} desligado={!decidir || indo} mudar={(priority) => void mudar({ priority })} opcoes={PRIORIDADES} />
                <Escolher rotulo="O que é" valor={t.tipo ?? ''} desligado={!fazer || indo} mudar={(type) => void mudar({ type })} opcoes={TIPOS.some((o) => o.value === t.tipo) || !t.tipo ? TIPOS : [...TIPOS, { value: t.tipo, label: t.tipo }]} />
                <Escolher rotulo="Módulo" valor={t.modulo ?? ''} desligado={!fazer || indo} mudar={(module) => void mudar({ module })} opcoes={[...new Set([...modulos, ...(t.modulo ? [t.modulo] : [])])].map((m) => ({ value: m, label: m }))} />
                <Escolher rotulo="Quanto atrapalha" valor={txt(x.gravidade)} vazio="Não atrapalha" desligado={!decidir || indo} mudar={(g) => void mudar({ gravidade: g ? Number(g) : null })} opcoes={GRAVIDADES} />
                <Escolher rotulo="Quanto ajuda" valor={txt(x.impacto)} vazio="Não sei" desligado={!decidir || indo} mudar={(i) => void mudar({ impacto: i ? Number(i) : null })} opcoes={IMPACTOS} />
                <Texto rotulo="Prazo da equipe" tipo="date" limite={10} pode={decidir} valor={t.prazo ?? ''} salvar={(v) => mudar({ due_date: v || null })} />
                <Texto rotulo="Horas previstas" linhas={1} limite={6} pode={fazer} valor={t.horas === null ? '' : numero(t.horas, 2)} salvar={(v) => mudar({ estimate_h: v ? Number(v.replace(',', '.')) : null })} />
              </Grid>
              <Inline gap={5} wrap>
                <Inline gap={2}><Switch id="t-manutencao" checked={!!x.manutencao} disabled={!fazer || indo} onCheckedChange={(manutencao) => void mudar({ manutencao })} /><Label variant="shadcn" htmlFor="t-manutencao">É manutenção</Label></Inline>
                <Inline gap={2}><Switch id="t-sensivel" checked={!!x.sensivel} disabled={!decidir || indo} onCheckedChange={(sensivel) => void mudar({ sensivel })} /><Label variant="shadcn" htmlFor="t-sensivel">Mudança sensível</Label></Inline>
              </Inline>

              <Parte titulo="O trabalho">
                <Texto rotulo="Título" linhas={1} limite={250} pode={fazer} valor={t.titulo} salvar={(title) => mudar({ title })} />
                <Texto rotulo="Detalhes" linhas={6} limite={20000} pode={fazer} valor={t.detalhes ?? ''} salvar={(description) => mudar({ description })} />
                <Texto rotulo="Como foi testado" limite={5000} pode={fazer} valor={txt(x.como_testado)} salvar={(v) => mudar({ como_testado: v || null })} ajuda={recursos.conferencia ? 'Sem isto a tarefa não termina.' : undefined} />
                <Texto rotulo="Resultado esperado" linhas={2} limite={500} pode={decidir} valor={txt(x.resultado_esperado)} salvar={(v) => mudar({ resultado_esperado: v || null })} />
                {t.situacao === 'done' && !!x.resultado_esperado && <Texto rotulo="O que aconteceu" linhas={2} limite={500} pode={decidir} valor={txt(x.resultado_obtido)} salvar={(v) => mudar({ resultado_obtido: v || null })} />}
              </Parte>

              <Parte titulo="Para o cliente">
                {t.notas.length > 0 && <Text size="sm">Nota de quem pediu: <b>{numero(t.notas.reduce((s, n) => s + n.nota, 0) / t.notas.length)}</b> de 5{t.notas.filter((n) => n.texto).map((n, i) => <span key={i}> · “{n.texto}”</span>)}</Text>}
                <Grid fit="sm" gap={3}>
                  <Texto rotulo="Prazo prometido" tipo="date" limite={10} pode={decidir} valor={txt(x.prazo_cliente)} salvar={(v) => mudar({ prazo_cliente: v || null })} ajuda="Quem pediu vê e é avisado se mudar, com a função ligada." />
                  <Texto rotulo="Nome no plano" linhas={1} limite={160} pode={decidir} valor={txt(x.titulo_publico)} salvar={(v) => mudar({ titulo_publico: v || null })} ajuda="Em branco, o cliente não vê esta tarefa no plano." />
                </Grid>
              </Parte>

              <Parte titulo={`Subtarefas${t.subtarefas.length ? ` (${t.subtarefas.filter((s) => s.status === 'done').length} de ${t.subtarefas.length})` : ''}`}>
                {t.subtarefas.map((s) => <Inline key={s.task_id} gap={2} wrap><Situacao s={s.status} /><Button variant="link" size="sm" className="h-auto whitespace-normal p-0 text-left" onClick={() => abrir(s.task_id)}>{s.title}</Button></Inline>)}
                {fazer && <Linha rotulo="Nova subtarefa" botao="Criar" mandar={async (titulo) => { const r = await agir('/forja/tarefas', { titulo, principal: t.id }, true); if (r.erro === null) await ler(); return r.erro; }} />}
              </Parte>
              <Parte titulo="Espera por outra">
                {t.travada_por.map((b) => <LinkDaTarefa key={b} id={b} />)}
                {fazer && <Linha rotulo="Número da tarefa, como DEV-12" botao="Esperar" mandar={(de) => enviar('/depender', { de }, true)} />}
              </Parte>
              {recursos.horas && (
                <Parte titulo="Horas">
                  <Miudo>{t.horas_feitas ? `${numero(t.horas_feitas)} h feitas` : 'Nenhuma lançada'}{t.horas ? ` de ${numero(t.horas)} h previstas` : ''}</Miudo>
                  {fazer && <Linha rotulo="Tempo de hoje: 1:30 ou 40min" botao="Lançar" mandar={async (v) => {
                    const minutos = lerHoras(v);
                    if (!minutos) return 'Escreva o tempo como 1:30, 1,5 ou 40min.';
                    const r = await agir('/forja/desenvolvimento/horas', { minutos, dia: new Date().toLocaleDateString('sv-SE'), tarefa: t.id }, true);
                    if (r.erro === null) await ler();
                    return r.erro;
                  }} />}
                </Parte>
              )}
              {t.codigo.length > 0 && <Parte titulo="Código">{t.codigo.map((c, i) => <Miudo key={i}>{[c.pr_number ? `Entrega ${c.pr_number}` : c.branch, c.action === 'pr_merged' ? 'no sistema' : null, quando(c.occurred_at)].filter(Boolean).join(' · ')}</Miudo>)}</Parte>}
              <Parte titulo="Conversa">
                {t.comentarios.map((c, i) => <Stack key={i} gap={0}><Miudo>{c.author} · {quando(c.created_at)}</Miudo><Text size="sm" className="whitespace-pre-line break-words">{c.body}</Text></Stack>)}
                {fazer && <Linha area rotulo="Comentar" botao="Enviar" mandar={(texto) => enviar('/comentar', { texto }, true)} />}
                <Miudo>Escreva @nome para avisar alguém.</Miudo>
              </Parte>
              <details><summary className="cursor-pointer text-sm font-semibold">Histórico</summary><Stack gap={1} className="pt-2">{t.historico.map((h, i) => (
                <Stack key={i} gap={0}>
                  <Miudo>{quando(h.occurred_at)} · {h.author === 'regra' ? 'Regra pronta' : h.author ?? 'sistema'} {frase(h)}</Miudo>
                  {h.texto_antes && <details><summary className="cursor-pointer text-xs text-muted-foreground">Ver o texto de antes</summary><Text size="sm" className="whitespace-pre-line break-words">{h.texto_antes}</Text></details>}
                </Stack>
              ))}</Stack></details>
            </Stack>
          )}
        </Box>
        {dialogo}
      </SheetContent>
    </Sheet>
  );
}
