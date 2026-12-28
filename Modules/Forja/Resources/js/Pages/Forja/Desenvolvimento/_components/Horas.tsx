// Horas por tarefa e por cliente, com aprovação e fechamento do mês. Nada aqui gera cobrança.
import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Box, Grid, Inline, Stack, Text } from '@/Components/layout';
import EmptyState from '@/Components/shared/EmptyState';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Label } from '@/Components/ui/label';
import { Switch } from '@/Components/ui/switch';
import { useConfirmarAcao } from '@/Hooks/useConfirmarAcao';
import { GRAVIDADES, dia, diaEHora, horas, lerHoras, numero, plural, useAcao, type Empresa, type Pode } from './comum';
import { BuscarEmpresas, Cartao, Escrever, Janela, LinkDaTarefa, Miudo } from './pecas';
import type { Filtros } from '../Index';

interface Lancamento {
  id: number; dia: string; minutos: number; cobra: boolean; nota: string | null; tarefa: string | null; tarefa_titulo: string | null; cliente_id: number; cliente: string;
  pessoa_id: number; pessoa: string; situacao: 'lancada' | 'aprovada' | 'devolvida'; motivo: string | null;
}
interface PorCliente { id: number; cliente: string; cobra: number; nao_cobra: number; pacote: number | null; saldo: number | null; usado_pct: number | null; aviso: boolean; custo: number | null }
interface Contrato { id: number; cliente: string; minutos_mes: number | null; prazos: Record<string, number>; valor_mes?: number | null }
interface Dados {
  fechado: boolean; atos: Array<{ acao: string; motivo: string | null; created_at: string; quem: string | null }>; clientes: PorCliente[]; lancamentos: Lancamento[];
  previsto: { tarefas: Array<{ id: string; titulo: string; previsto: number; feito: number }>; previsto: number; feito: number }; contratos: Contrato[]; empresas: Empresa[]; eu: number;
}
const dinheiro = (v: number) => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
const hoje = () => new Date().toLocaleDateString('sv-SE');

export default function Horas({ dados, pode, filtros }: { dados: Dados; pode: Pode; filtros: Filtros }) {
  const { agir, apagar, indo } = useAcao();
  const { pedir, dialogo } = useConfirmarAcao();
  const [f, setF] = useState<{ id: number | null; tempo: string; dia: string; tarefa: string; cliente: number[]; cobra: boolean; nota: string } | null>(null);
  const [marcados, setMarcados] = useState<number[]>([]);
  const [contrato, setContrato] = useState<{ empresa: number[]; pacote: string; valor: string; prazos: Record<string, string> } | null>(null);
  const esperam = dados.lancamentos.filter((l) => l.situacao === 'lancada' && (pode.dono || l.pessoa_id !== dados.eu));
  const mudarContrato = (c?: Contrato) => setContrato({ empresa: c ? [c.id] : [], pacote: c?.minutos_mes ? numero(c.minutos_mes / 60, 2) : '', valor: c?.valor_mes ? String(c.valor_mes) : '', prazos: Object.fromEntries(Object.entries(c?.prazos ?? {}).map(([k, v]) => [k, String(v)])) });

  return (
    <Stack gap={4}>
      <Inline justify="between" align="end" gap={3} wrap>
        <Box className="w-44"><Escrever rotulo="Mês" tipo="month" valor={filtros.mes} mudar={(mes) => mes && router.get('/forja/desenvolvimento/horas', { mes }, { preserveScroll: true })} /></Box>
        <Inline gap={2} wrap>
          <Button asChild size="sm" variant="outline"><a href={`/forja/desenvolvimento/horas/planilha?mes=${filtros.mes}`} download>Baixar planilha</a></Button>
          {!dados.fechado && pode.decidir && <Button size="sm" variant="outline" disabled={indo} onClick={() => pedir({ titulo: `Fechar ${filtros.mes.split('-').reverse().join('/')}?`, descricao: 'Depois de fechado, ninguém lança, corrige nem apaga horas deste mês.', rotuloConfirmar: 'Fechar mês', onConfirmar: () => void agir(`/forja/desenvolvimento/horas/mes/${filtros.mes}`) })}>Fechar mês</Button>}
          {dados.fechado && pode.dono && <Button size="sm" variant="outline" disabled={indo} onClick={() => pedir({ titulo: 'Reabrir o mês?', descricao: 'Fica escrito quem reabriu e por quê.', rotuloConfirmar: 'Reabrir', justificativa: { rotulo: 'Por quê', minimo: 3, maximo: 200 }, onConfirmar: (motivo) => void agir(`/forja/desenvolvimento/horas/mes/${filtros.mes}`, { reabrir: true, motivo }) })}>Reabrir mês</Button>}
          {!dados.fechado && pode.fazer && <Button size="sm" onClick={() => setF({ id: null, tempo: '', dia: hoje(), tarefa: '', cliente: [], cobra: true, nota: '' })}>Lançar horas</Button>}
        </Inline>
      </Inline>
      {dados.fechado && <Inline gap={2}><Badge variant="success" dot>Mês fechado</Badge></Inline>}
      {dados.atos.length > 0 && <Miudo>{dados.atos.map((a) => `${a.acao === 'fechado' ? 'Fechado' : 'Reaberto'} por ${a.quem ?? 'alguém que saiu'} em ${diaEHora(a.created_at)}${a.motivo ? `: ${a.motivo}` : ''}`).join(' · ')}</Miudo>}

      <Cartao titulo="Por cliente" acao={pode.decidir && <Button size="sm" variant="outline" onClick={() => mudarContrato()}>Combinar horas e prazo de entrega</Button>}>
        {dados.clientes.length === 0 && <EmptyState icon="clock" title="Nenhuma hora neste mês" description="Lance as horas pela tarefa ou por aqui." />}
        <Stack gap={2} divider>
          {dados.clientes.map((c) => (
            <Inline key={c.id} justify="between" gap={3} wrap className="pb-2 last:pb-0">
              <Stack gap={0}>
                <Text size="sm" weight="medium">{c.cliente}</Text>
                <Miudo>{[`${horas(c.cobra)} para cobrar`, c.nao_cobra > 0 && `${horas(c.nao_cobra)} sem cobrar`, c.custo !== null && `custou ${dinheiro(c.custo)}`].filter(Boolean).join(' · ')}</Miudo>
              </Stack>
              <Inline gap={2} wrap>
                {c.pacote !== null && <Badge variant={c.saldo !== null && c.saldo < 0 ? 'danger' : c.aviso ? 'warning' : 'neutral'} dot>{c.saldo !== null && c.saldo < 0 ? `Passou ${horas(-c.saldo)} do pacote` : `${c.usado_pct}% do pacote, sobram ${horas(c.saldo ?? 0)}`}</Badge>}
                {pode.decidir && dados.contratos.some((x) => x.id === c.id) && <Button size="sm" variant="outline" onClick={() => mudarContrato(dados.contratos.find((x) => x.id === c.id))}>Mudar combinado</Button>}
              </Inline>
            </Inline>
          ))}
        </Stack>
      </Cartao>

      {dados.lancamentos.length > 0 && (
        <Cartao titulo="Lançamentos" acao={!dados.fechado && pode.decidir && esperam.length > 0 && (
          <>
            <Button size="sm" variant="ghost" onClick={() => setMarcados(marcados.length === esperam.length ? [] : esperam.map((l) => l.id))}>{marcados.length === esperam.length ? 'Desmarcar' : 'Marcar todos'}</Button>
            <Button size="sm" variant="outline" disabled={!marcados.length || indo} onClick={() => pedir({ titulo: `Devolver ${plural(marcados.length, 'lançamento', 'lançamentos')}?`, descricao: 'Volta para quem lançou corrigir.', rotuloConfirmar: 'Devolver', justificativa: { rotulo: 'O que corrigir', minimo: 3, maximo: 200 }, onConfirmar: (motivo) => void agir('/forja/desenvolvimento/horas/decidir', { ids: marcados, aprova: false, motivo }).then(() => setMarcados([])) })}>Devolver</Button>
            <Button size="sm" disabled={!marcados.length || indo} onClick={() => void agir('/forja/desenvolvimento/horas/decidir', { ids: marcados, aprova: true }).then(() => setMarcados([]))}>Aprovar{marcados.length ? ` ${marcados.length}` : ''}</Button>
          </>
        )}>
          <Stack gap={2} divider>
            {dados.lancamentos.map((l) => (
              <Inline key={l.id} justify="between" gap={3} wrap className="pb-2 last:pb-0" data-lancamento={l.id}>
                <Inline gap={3} align="start">
                  {!dados.fechado && pode.decidir && esperam.includes(l) && <Checkbox className="mt-1" aria-label={`Marcar ${horas(l.minutos)} de ${l.pessoa} em ${dia(l.dia)}`} checked={marcados.includes(l.id)} onCheckedChange={(v) => setMarcados(v === true ? [...marcados, l.id] : marcados.filter((x) => x !== l.id))} />}
                  <Stack gap={0}>
                    <Text size="sm">{horas(l.minutos)} · {l.cliente}{!l.cobra && l.cliente !== 'Trabalho interno' ? ' · sem cobrar' : ''}</Text>
                    <Miudo>{dia(l.dia)} · {l.pessoa}{l.nota ? ` · ${l.nota}` : ''}{l.motivo ? ` · corrigir: ${l.motivo}` : ''}</Miudo>
                    {l.tarefa && <LinkDaTarefa id={l.tarefa}>{l.tarefa_titulo ?? l.tarefa}</LinkDaTarefa>}
                  </Stack>
                </Inline>
                <Inline gap={2}>
                  <Badge variant={l.situacao === 'aprovada' ? 'success' : l.situacao === 'devolvida' ? 'warning' : 'neutral'} dot>{{ lancada: 'Espera aprovação', aprovada: 'Aprovada', devolvida: 'Devolvida' }[l.situacao]}</Badge>
                  {!dados.fechado && l.pessoa_id === dados.eu && (
                    <>
                      <Button size="sm" variant="ghost" onClick={() => setF({ id: l.id, tempo: numero(l.minutos / 60, 2), dia: l.dia, tarefa: l.tarefa ?? '', cliente: l.cliente === 'Trabalho interno' ? [] : [l.cliente_id], cobra: l.cobra, nota: l.nota ?? '' })}>Corrigir</Button>
                      <Button size="sm" variant="ghost" disabled={indo} onClick={() => pedir({ titulo: 'Apagar este lançamento?', descricao: `${horas(l.minutos)} em ${dia(l.dia)}, ${l.cliente}.`, rotuloConfirmar: 'Apagar', perigo: true, onConfirmar: () => void apagar(`/forja/desenvolvimento/horas/${l.id}`) })}>Apagar</Button>
                    </>
                  )}
                </Inline>
              </Inline>
            ))}
          </Stack>
        </Cartao>
      )}

      {dados.previsto.tarefas.length > 0 && (
        <Cartao titulo="Previsto e feito">
          <Miudo>As tarefas que terminaram no mês: {numero(dados.previsto.previsto)} h previstas, {numero(dados.previsto.feito)} h feitas.</Miudo>
          <Stack gap={2} divider>
            {dados.previsto.tarefas.map((t) => <Inline key={t.id} justify="between" gap={3} wrap className="pb-2 last:pb-0"><LinkDaTarefa id={t.id}>{t.titulo}</LinkDaTarefa><Text size="sm" tone={t.feito > t.previsto * 1.2 ? 'warning' : 'default'}>{numero(t.previsto)} h → {numero(t.feito)} h</Text></Inline>)}
          </Stack>
        </Cartao>
      )}

      {f && (
        <Janela titulo={f.id ? 'Corrigir horas' : 'Lançar horas'} botao="Salvar" fechar={() => setF(null)}
          salvar={async () => {
            const minutos = lerHoras(f.tempo);
            if (!minutos) return 'Escreva o tempo como 1:30, 1,5 ou 40min.';
            return (await agir(`/forja/desenvolvimento/horas${f.id ? `/${f.id}` : ''}`, { minutos, dia: f.dia, tarefa: f.tarefa.trim().toUpperCase() || null, cliente: f.cliente[0] ?? null, cobra: f.cobra, nota: f.nota || null }, true)).erro;
          }}>
          <Grid cols={2} gap={3}>
            <Escrever rotulo="Tempo" ajuda="1:30, 1,5 ou 40min" valor={f.tempo} mudar={(tempo) => setF({ ...f, tempo })} />
            <Escrever rotulo="Dia" tipo="date" valor={f.dia} mudar={(d) => setF({ ...f, dia: d })} />
          </Grid>
          <Escrever rotulo="Tarefa (opcional)" ajuda="O número dela, como DEV-12." valor={f.tarefa} limite={40} mudar={(tarefa) => setF({ ...f, tarefa })} />
          <BuscarEmpresas um rotulo="Cliente" ajuda="Sem cliente, é trabalho interno." empresas={dados.empresas} escolhidas={f.cliente} mudar={(cliente) => setF({ ...f, cliente })} />
          {f.cliente.length > 0 && <Inline gap={2}><Switch id="horas-cobra" checked={f.cobra} onCheckedChange={(cobra) => setF({ ...f, cobra })} /><Label variant="shadcn" htmlFor="horas-cobra">Conta no pacote do cliente</Label></Inline>}
          <Escrever rotulo="O que foi feito (opcional)" valor={f.nota} limite={200} mudar={(nota) => setF({ ...f, nota })} />
        </Janela>
      )}
      {contrato && (
        <Janela titulo="Combinado do desenvolvimento" botao="Salvar" fechar={() => setContrato(null)}
          salvar={async () => {
            const empresa = contrato.empresa[0];
            if (!empresa) return 'Escolha o cliente.';
            const pacote = contrato.pacote.trim() ? lerHoras(contrato.pacote) : null;
            if (contrato.pacote.trim() && !pacote) return 'Escreva o pacote em horas, como 10.';
            return (await agir(`/forja/desenvolvimento/contratos/${empresa}`, {
              minutos_mes: pacote, prazos: Object.fromEntries(Object.entries(contrato.prazos).filter(([, v]) => v).map(([k, v]) => [k, Number(v)])), ...(pode.dono ? { valor_mes: contrato.valor ? Number(contrato.valor.replace(',', '.')) : null } : {}),
            }, true)).erro;
          }}>
          <BuscarEmpresas um rotulo="Cliente" empresas={dados.empresas} escolhidas={contrato.empresa} mudar={(empresa) => { const c = dados.contratos.find((x) => x.id === empresa[0]); if (c) mudarContrato(c); else setContrato({ ...contrato, empresa }); }} />
          <Escrever rotulo="Horas de desenvolvimento por mês" valor={contrato.pacote} mudar={(pacote) => setContrato({ ...contrato, pacote })} />
          <Text size="sm" weight="medium">Horas úteis para entregar o que foi pedido</Text>
          <Grid cols={2} gap={3}>{GRAVIDADES.map((g) => <Escrever key={g.value} rotulo={g.label} tipo="number" valor={contrato.prazos[g.value] ?? ''} mudar={(v) => setContrato({ ...contrato, prazos: { ...contrato.prazos, [g.value]: v } })} />)}</Grid>
          <Miudo>Em branco, vale o prazo geral de Ajustes.</Miudo>
          {pode.dono && <Escrever rotulo="Valor por mês" ajuda="Só você vê. Só entra na fila se você der peso a ele em Ajustes." valor={contrato.valor} mudar={(valor) => setContrato({ ...contrato, valor })} />}
        </Janela>
      )}
      {dialogo}
    </Stack>
  );
}
