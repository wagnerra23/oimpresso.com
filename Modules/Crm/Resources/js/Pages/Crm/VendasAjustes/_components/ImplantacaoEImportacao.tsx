// Capacidade da equipe, modelos de tarefas, trilhas de treino e importação de planilha (US-CRM-109, 111 e 103).

import { useEffect, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useConfirmarAcao } from '@/Hooks/useConfirmarAcao';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Textarea } from '@/Components/ui/textarea';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Grid, Inline, Stack } from '@/Components/layout';
import { CRM_BOTAO, CrmCartao, CrmGaveta, CrmPilula, type TomPilula } from '../../_components/CrmBlocos';
import { Campo, Escolha } from '../../_components/vendas';
import { inteiro, opcoesDe, useEnviar, type Opcao } from '../../_components/vendasUtil';
import { Salvar } from './Vendedores';
import type { Ajustes, Lote, Modelo, TarefaDoModelo } from './tipos';

export function Capacidade({ ajustes, equipe }: { ajustes: Ajustes; equipe: Opcao[] }) {
  const [c, setC] = useState(ajustes.capacidade);
  return (
    <CrmCartao data-contract="ajustes-capacidade" titulo="Capacidade da equipe">
      <Stack gap={3}>
        <Grid fit="xs" gap={3} className="max-w-xl">
          <Campo id="cp-mes" rotulo="Implantações por mês" ajuda="Zero = sem limite."><Input id="cp-mes" type="number" min={0} value={c.por_mes} onChange={(e) => setC({ ...c, por_mes: Number(e.target.value) })} /></Campo>
          <Campo id="cp-custo" rotulo="Custo da hora (R$)" ajuda="Mostra se a implantação deu lucro."><NumericInputPtBR id="cp-custo" value={c.custo_hora} onChange={(v) => setC({ ...c, custo_hora: v })} /></Campo>
          <Campo id="cp-sup" rotulo="Depois do aceite, quem atende" ajuda="Recebe o cliente e a tarefa de se apresentar."><Escolha id="cp-sup" valor={c.suporte_id ? String(c.suporte_id) : ''} vazio="Continua com quem implantou" opcoes={equipe} aoMudar={(v) => setC({ ...c, suporte_id: v ? Number(v) : null })} /></Campo>
        </Grid>
        <Salvar chave="capacidade" valor={c} />
      </Stack>
    </CrmCartao>
  );
}

export function Modelos({ modelos, ramos }: { modelos: Modelo[]; ramos: Record<string, string> }) {
  const [editando, setEditando] = useState<Modelo | null>(null);
  return (
    <CrmCartao data-contract="ajustes-modelos" titulo="Listas de tarefas">
      <ul className="m-0 list-none divide-y divide-border p-0">
        {modelos.map((m) => (
          <Inline asChild key={m.id ?? m.ramo} justify="between" gap={3} className="py-2.5"><li>
            <span className="text-sm"><span className="font-medium">{m.nome}</span><span className="block text-xs text-muted-foreground">{ramos[m.ramo]} · {m.tarefas.length} tarefas</span></span>
            <Button variant="outline" size="sm" className={CRM_BOTAO} onClick={() => setEditando(m.id === null ? { ...m, nome: m.nome.replace('Padrão: ', 'Nossa lista: ') } : m)}>{m.id === null ? 'Fazer a minha' : 'Editar'}</Button>
          </li></Inline>
        ))}
      </ul>
      {editando && <EditarModelo m={editando} ramos={ramos} onFechar={() => setEditando(null)} />}
    </CrmCartao>
  );
}

function EditarModelo({ m, ramos, onFechar }: { m: Modelo; ramos: Record<string, string>; onFechar: () => void }) {
  const { ocupado, enviar } = useEnviar();
  const [nome, setNome] = useState(m.nome);
  const [ramo, setRamo] = useState(m.ramo);
  const [t, setT] = useState<TarefaDoModelo[]>(m.tarefas);
  const muda = (i: number, x: Partial<TarefaDoModelo>) => setT(t.map((y, j) => (j === i ? { ...y, ...x } : y)));
  const tirar = (i: number) => setT(t.filter((_, j) => j !== i).map((y) => (y.depende_de === t[i]!.chave ? { ...y, depende_de: null } : y)));
  return (
    <CrmGaveta titulo="Lista de tarefas" subtitulo="Vale para as próximas implantações. As que já começaram não mudam." onFechar={onFechar}
      rodape={<><Button variant="outline" onClick={onFechar}>Cancelar</Button><Button disabled={ocupado || !nome.trim() || t.length === 0 || t.some((x) => !x.titulo.trim())} onClick={() => enviar('post', `/crm/vendas/ajustes/modelos${m.id ? `/${m.id}` : ''}`, { nome, ramo, tarefas: t }, onFechar)}>{ocupado ? 'Salvando…' : 'Salvar'}</Button></>}>
      <Stack gap={4} className="px-[18px] pb-4">
        <Grid cols={2} gap={3}><Campo id="md-nome" rotulo="Nome"><Input id="md-nome" maxLength={120} value={nome} onChange={(e) => setNome(e.target.value)} /></Campo><Campo id="md-ramo" rotulo="Ramo"><Escolha id="md-ramo" valor={ramo} opcoes={opcoesDe(ramos)} aoMudar={setRamo} /></Campo></Grid>
        {t.map((x, i) => (
          <Stack key={x.chave || i} gap={3} className="rounded-lg border p-3">
            <Inline gap={1} align="end"><div className="flex-1"><Campo id={`md-t-${i}`} rotulo={`Tarefa ${i + 1}`}><Input id={`md-t-${i}`} maxLength={191} value={x.titulo} onChange={(e) => muda(i, { titulo: e.target.value })} /></Campo></div><Button variant="ghost" size="icon" aria-label={`Tirar ${x.titulo}`} onClick={() => tirar(i)}><Trash2 aria-hidden /></Button></Inline>
            <Grid cols={2} gap={3}>
              <Campo id={`md-f-${i}`} rotulo="Fase"><Input id={`md-f-${i}`} maxLength={60} value={x.fase} onChange={(e) => muda(i, { fase: e.target.value })} /></Campo>
              <Campo id={`md-q-${i}`} rotulo="De quem é"><Escolha id={`md-q-${i}`} valor={x.de_quem} opcoes={[{ value: 'equipe', label: 'Da equipe' }, { value: 'cliente', label: 'Do cliente' }]} aoMudar={(v) => muda(i, { de_quem: v })} /></Campo>
              <Campo id={`md-d-${i}`} rotulo="Dias úteis"><Input id={`md-d-${i}`} type="number" min={1} max={120} value={x.dias} onChange={(e) => muda(i, { dias: Number(e.target.value) })} /></Campo>
              <Campo id={`md-p-${i}`} rotulo="Só depois de"><Escolha id={`md-p-${i}`} valor={x.depende_de ?? ''} vazio="Nada" opcoes={t.filter((y, j) => j !== i && y.titulo.trim()).map((y) => ({ value: y.chave, label: y.titulo }))} aoMudar={(v) => muda(i, { depende_de: v || null })} /></Campo>
            </Grid>
          </Stack>
        ))}
        <Button variant="outline" size="sm" className="self-start" onClick={() => setT([...t, { chave: `extra_${t.length + 1}_${Math.random().toString(36).slice(2, 6)}`, fase: t.at(-1)?.fase ?? 'Extra', titulo: '', de_quem: 'equipe', dias: 1, depende_de: null }])}><Plus aria-hidden /> Tarefa</Button>
      </Stack>
    </CrmGaveta>
  );
}

/** "Pergunta? Resposta" em cada linha. */
const perguntasDe = (texto: string) => texto.split('\n').flatMap((l) => { const n = l.indexOf('?'); const resposta = l.slice(n + 1).trim(); return n > 0 && resposta ? [{ pergunta: l.slice(0, n + 1).trim(), resposta }] : []; });

export function TrilhasDeTreino({ ajustes }: { ajustes: Ajustes }) {
  const [l, setL] = useState(ajustes.trilhas.trilhas);
  type Trilha = (typeof l)[number];
  const muda = (i: number, x: Partial<Trilha>) => setL(l.map((t, j) => (j === i ? { ...t, ...x } : t)));
  const aula = (i: number, k: number, x: Partial<Trilha['aulas'][number]>) => muda(i, { aulas: l[i]!.aulas.map((a, j) => (j === k ? { ...a, ...x } : a)) });
  return (
    <CrmCartao data-contract="ajustes-trilhas" titulo="Trilhas de treino por função">
      <Stack gap={3}>
        {l.length === 0 && <p className="m-0 text-sm text-muted-foreground">Ex.: caixa, balcão, financeiro. Cada função aprende só o que usa.</p>}
        {l.map((t, i) => (
          <Stack key={i} gap={3} className="rounded-lg border p-3">
            <Inline gap={2} align="end"><div className="max-w-xs flex-1"><Campo id={`tr-${i}`} rotulo="Função"><Input id={`tr-${i}`} maxLength={60} value={t.funcao} onChange={(e) => muda(i, { funcao: e.target.value })} /></Campo></div><Button variant="ghost" size="icon" aria-label="Tirar trilha" onClick={() => setL(l.filter((_, j) => j !== i))}><Trash2 aria-hidden /></Button></Inline>
            {t.aulas.map((a, k) => (
              <div key={k} className="grid items-end gap-2 sm:grid-cols-[1fr_1fr_auto]">
                <Campo id={`au-${i}-${k}`} rotulo={`Aula ${k + 1}`}><Input id={`au-${i}-${k}`} maxLength={160} value={a.titulo} onChange={(e) => aula(i, k, { titulo: e.target.value })} /></Campo>
                <Campo id={`al-${i}-${k}`} rotulo="Vídeo ou página (opcional)"><Input id={`al-${i}-${k}`} inputMode="url" placeholder="https://" value={a.ajuda ?? ''} onChange={(e) => aula(i, k, { ajuda: e.target.value })} /></Campo>
                <Button variant="ghost" size="icon" aria-label="Tirar aula" onClick={() => muda(i, { aulas: t.aulas.filter((_, j) => j !== k) })}><Trash2 aria-hidden /></Button>
                <div className="sm:col-span-3"><Campo id={`ap-${i}-${k}`} rotulo="Perguntas comuns (opcional)" ajuda="Uma por linha: a pergunta, a interrogação e a resposta."><Textarea id={`ap-${i}-${k}`} rows={2} placeholder="Como estorno uma venda? Abra a venda e toque em Devolver." defaultValue={(a.perguntas ?? []).map((q) => `${q.pergunta} ${q.resposta}`).join('\n')} onChange={(e) => aula(i, k, { perguntas: perguntasDe(e.target.value) })} /></Campo></div>
              </div>
            ))}
            <Button variant="outline" size="sm" className={`${CRM_BOTAO} self-start`} onClick={() => muda(i, { aulas: [...t.aulas, { titulo: '', ajuda: '' }] })}><Plus aria-hidden /> Aula</Button>
          </Stack>
        ))}
        <Button variant="outline" size="sm" className={`${CRM_BOTAO} self-start`} onClick={() => setL([...l, { funcao: '', aulas: [{ titulo: '', ajuda: '' }] }])}><Plus aria-hidden /> Função</Button>
        <Salvar chave="trilhas" valor={{ trilhas: l }} desligado={l.some((t) => !t.funcao.trim() || t.aulas.some((a) => !a.titulo.trim()))} />
      </Stack>
    </CrmCartao>
  );
}

const LOTE: Record<string, [string, TomPilula]> = { fila: ['Na fila', 'mute'], rodando: ['Lendo', 'info'], pronta: ['Pronta', 'ok'], falhou: ['Parou com erro', 'neg'], desfeita: ['Desfeita', 'mute'] };
const O_QUE = [{ value: 'contatos', label: 'Contatos para o funil' }, { value: 'titulos', label: 'Contas em aberto' }];

export function Importacao({ lotes, colunas }: { lotes: Lote[]; colunas: Record<string, string[]> }) {
  const { ocupado, erros, enviar } = useEnviar();
  const { pedir, dialogo } = useConfirmarAcao();
  const [tipo, setTipo] = useState('contatos');
  const [origem, setOrigem] = useState('');
  const [arquivo, setArquivo] = useState<File | null>(null);
  const campo = useRef<HTMLInputElement>(null);
  const andando = lotes.some((l) => ['fila', 'rodando'].includes(l.situacao));
  // Enquanto uma planilha está sendo lida, a lista se atualiza sozinha; terminou, para.
  useEffect(() => {
    if (!andando) return;
    const t = setInterval(() => router.reload({ only: ['lotes'] }), 4000);
    return () => clearInterval(t);
  }, [andando]);
  return (
    <CrmCartao data-contract="ajustes-importar" titulo="Importar planilha">
      <Stack gap={4}>
        <Grid fit="sm" gap={3}>
          <Campo id="im-tipo" rotulo="O que tem na planilha"><Escolha id="im-tipo" valor={tipo} opcoes={O_QUE} aoMudar={setTipo} /></Campo>
          <Campo id="im-origem" rotulo="De onde veio" erro={erros.origem} ajuda="Ex.: feira de março, lista da loja"><Input id="im-origem" maxLength={80} value={origem} onChange={(e) => setOrigem(e.target.value)} /></Campo>
          <Campo id="im-arquivo" rotulo="Planilha CSV" erro={erros.arquivo} ajuda="Até 20 MB."><Input id="im-arquivo" ref={campo} type="file" accept=".csv,text/csv" onChange={(e) => setArquivo(e.target.files?.[0] ?? null)} /></Campo>
        </Grid>
        <p className="m-0 text-xs text-muted-foreground">Colunas: {(colunas[tipo] ?? []).join(', ')}. A primeira linha traz os nomes. Quem já está no cadastro não entra de novo.</p>
        <Button className="self-start" size="sm" disabled={ocupado || !arquivo || !origem.trim()} onClick={() => enviar('post', '/crm/vendas/ajustes/importar', { tipo, origem, arquivo }, () => { setArquivo(null); if (campo.current) campo.current.value = ''; })}>{ocupado ? 'Enviando…' : 'Importar'}</Button>
        {lotes.length > 0 && (
          <ul className="m-0 list-none divide-y divide-border border-t p-0" aria-live="polite">
            {lotes.map((l) => {
              const [rotulo, tom] = LOTE[l.situacao] ?? [l.situacao, 'mute' as const];
              return (
                <li key={l.id} className="py-3 text-sm">
                  <Inline justify="between" gap={3} wrap>
                    <span><Inline gap={2} wrap><span className="font-medium">{l.origem}</span><CrmPilula tom={tom}>{rotulo}</CrmPilula></Inline><span className="block text-xs text-muted-foreground tabular-nums">{l.quando}{l.quem ? ` · ${l.quem}` : ''} · {inteiro(l.lidas)} de {inteiro(l.linhas)} lidas · {inteiro(l.entraram)} entraram · {inteiro(l.quantos_pulados)} de fora</span></span>
                    {l.situacao === 'pronta' && l.entraram > 0 && <Button variant="ghost" size="sm" className={CRM_BOTAO} disabled={ocupado} onClick={() => pedir({ titulo: 'Desfazer esta importação?', descricao: `Saem os ${inteiro(l.entraram)} que entraram. Quem já teve conversa, proposta ou venda fica.`, rotuloConfirmar: 'Desfazer', perigo: true, onConfirmar: () => enviar('delete', `/crm/vendas/ajustes/importar/${l.id}`) })}>Desfazer</Button>}
                  </Inline>
                  {l.pulados.length > 0 && <details className="mt-1 text-xs"><summary className="cursor-pointer text-muted-foreground">Ver quem ficou de fora</summary><ul className="m-0 mt-1 max-h-48 list-disc overflow-y-auto pl-5">{l.pulados.map((p, i) => <li key={i}>Linha {p.linha}: {p.motivo}</li>)}</ul></details>}
                </li>
              );
            })}
          </ul>
        )}
      </Stack>
      {dialogo}
    </CrmCartao>
  );
}
