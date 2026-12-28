// Nova tarefa — âncora: prototipo-ui/cowork/Wagner/forja-novo-issue.jsx. Pedido de cliente entra por Chamados.
import { useEffect, useState } from 'react';
import { usePage } from '@inertiajs/react';
import { Grid, Inline, Stack, Text } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { modulosDoMenu } from '@/Lib/abas-chamados';
import { falar } from '@/Lib/chamados';
import { PRIORIDADES, SITUACAO, TIPOS, useAcao } from '../../Desenvolvimento/_components/comum';
import { Escolher, Escrever, Janela, LinkDaTarefa, Miudo } from '../../Desenvolvimento/_components/pecas';
import { quemFaz, type RecursosDaTela } from './tarefaNaTela';

const VAZIA = { titulo: '', detalhes: '', tipo: 'task', modulo: '', quem: '', prioridade: 'p2', prazo: '' };
interface Parecida { id: string; titulo: string; situacao: string }

export default function NovaTarefa({ recursos, fechar, criada }: { recursos: RecursosDaTela; fechar: () => void; criada: (id: string) => void }) {
  const { agir, indo } = useAcao(['tasks', 'kpis']);
  const modulos = modulosDoMenu(usePage().props);
  const [f, setF] = useState(VAZIA);
  const [parecidas, setParecidas] = useState<Parecida[]>([]);
  const [porque, setPorque] = useState<string | null>(null);
  const espera = recursos.pode.fazer && !recursos.pode.decidir;

  // Depois que a pessoa para de escrever: a mesma tarefa pode já existir.
  useEffect(() => {
    const texto = f.titulo.trim();
    if (texto.length < 8) { setParecidas([]); return; }
    let vale = true;
    const t = setTimeout(() => void falar<{ parecidos: Parecida[] }>('/forja/tarefas/parecidos', { texto }).then((r) => vale && setParecidas(r.dados?.parecidos ?? [])), 600);
    return () => { vale = false; clearTimeout(t); };
  }, [f.titulo]);

  const sugerir = async () => {
    const r = await agir<{ sugestao: { titulo: string; modulo: string | null; prioridade: string; porque: string | null } }>('/forja/tarefas/sugerir', { relato: `${f.titulo}\n${f.detalhes}`.trim(), modulos });
    const s = r.dados?.sugestao;
    if (!s) return;
    setF((x) => ({ ...x, titulo: s.titulo || x.titulo, detalhes: x.detalhes || x.titulo, modulo: s.modulo ?? x.modulo, prioridade: s.prioridade }));
    setPorque(s.porque);
  };

  return (
    <Janela larga titulo="Nova tarefa" explica={espera ? 'Fica esperando a decisão do dono. Pedido de cliente entra por Chamados.' : 'Entra em A fazer. Pedido de cliente entra por Chamados.'} botao="Criar tarefa" fechar={fechar}
      salvar={async () => {
        if (f.titulo.trim().length < 3) return 'Escreva o que precisa ser feito.';
        const r = await agir<{ id: string }>('/forja/tarefas', { ...f, titulo: f.titulo.trim(), modulo: f.modulo || null, quem: f.quem || null, prazo: f.prazo || null, detalhes: f.detalhes.trim() || null }, true);
        if (r.dados) criada(r.dados.id);
        return r.erro;
      }}>
      <Escrever rotulo="O que precisa ser feito?" valor={f.titulo} limite={250} mudar={(titulo) => setF({ ...f, titulo })} />
      {parecidas.length > 0 && (
        <Stack gap={1} role="status"><Text size="sm" weight="medium">Já existe algo parecido?</Text>{parecidas.map((p) => <Inline key={p.id} gap={2} wrap>{p.situacao === 'entrada' ? <Text as="span" size="sm">{p.titulo}</Text> : <LinkDaTarefa id={p.id}>{p.titulo}</LinkDaTarefa>}<Miudo>{p.situacao === 'entrada' ? `Na Entrada, ${p.id}` : SITUACAO[p.situacao]}</Miudo></Inline>)}</Stack>
      )}
      <Escrever rotulo="Detalhes (opcional)" linhas={5} limite={20000} valor={f.detalhes} mudar={(detalhes) => setF({ ...f, detalhes })} />
      <Inline gap={2} wrap>
        {f.detalhes.trim() === '' && recursos.modelos[f.tipo] && <Button type="button" size="sm" variant="outline" onClick={() => setF({ ...f, detalhes: recursos.modelos[f.tipo]! })}>Usar o modelo</Button>}
        {recursos.ia && f.titulo.trim().length + f.detalhes.trim().length >= 10 && <Button type="button" size="sm" variant="outline" disabled={indo} onClick={() => void sugerir()}>{indo ? 'Pensando…' : 'Sugerir com a IA'}</Button>}
        {porque && <Miudo>{porque}</Miudo>}
      </Inline>
      <Grid fit="sm" gap={3}>
        <Escolher rotulo="O que é" valor={f.tipo} mudar={(tipo) => setF({ ...f, tipo })} opcoes={TIPOS} />
        <Escolher rotulo="Módulo" valor={f.modulo} vazio="Nenhum" mudar={(modulo) => setF({ ...f, modulo })} opcoes={modulos.map((m) => ({ value: m, label: m }))} />
        <Escolher rotulo="Quem faz" valor={f.quem} vazio="Ninguém ainda" mudar={(quem) => setF({ ...f, quem })} opcoes={quemFaz(recursos.pessoas)} />
        <Escolher rotulo="Prioridade" valor={f.prioridade} mudar={(prioridade) => setF({ ...f, prioridade })} opcoes={PRIORIDADES} />
        <Escrever rotulo="Prazo (opcional)" tipo="date" valor={f.prazo} mudar={(prazo) => setF({ ...f, prazo })} />
      </Grid>
    </Janela>
  );
}
