// Mudar várias tarefas de uma vez. Cada uma vale por si: a que não pode mudar volta com o motivo.
import { useState } from 'react';
import { Inline, Stack, Text } from '@/Components/layout';
import BulkActionBar from '@/Components/shared/BulkActionBar';
import { Button } from '@/Components/ui/button';
import { PRIORIDADES, SITUACAO, plural, useAcao } from '../../Desenvolvimento/_components/comum';
import { Escolher, Janela, Miudo } from '../../Desenvolvimento/_components/pecas';
import { quemFaz, type RecursosDaTela } from './tarefaNaTela';

const DESTINOS = ['backlog', 'todo', 'doing', 'review', 'blocked', 'done'].map((value) => ({ value, label: SITUACAO[value]! }));

export default function MudarVarias({ ids, recursos, limpar }: { ids: string[]; recursos: RecursosDaTela; limpar: () => void }) {
  const { agir } = useAcao(['tasks', 'kpis']);
  const [aberta, setAberta] = useState(false);
  const [f, setF] = useState({ status: '', owner: '', priority: '' });
  const [recusadas, setRecusadas] = useState<Record<string, string>>({});
  const salvar = async () => {
    const campos = Object.fromEntries(Object.entries(f).filter(([, v]) => v));
    if (!Object.keys(campos).length) return 'Escolha o que mudar.';
    const r = await agir<{ recusadas: Record<string, string> }>('/forja/tarefas/varias', { ids, ...campos }, true);
    if (r.erro) return r.erro;
    const nao = r.dados?.recusadas ?? {};
    setRecusadas(nao);
    if (Object.keys(nao).length) return 'Algumas não puderam mudar. As outras já mudaram.';
    limpar();
    return null;
  };
  return (
    <>
      <BulkActionBar selectedCount={ids.length} onClear={limpar} label={ids.length === 1 ? 'tarefa marcada' : 'tarefas marcadas'}>
        <Button size="sm" onClick={() => { setF({ status: '', owner: '', priority: '' }); setRecusadas({}); setAberta(true); }}>Mudar</Button>
      </BulkActionBar>
      {aberta && (
        <Janela titulo={`Mudar ${plural(ids.length, 'tarefa', 'tarefas')}`} explica="Só muda o que você escolher." botao="Mudar" fechar={() => setAberta(false)} salvar={salvar}>
          <Escolher rotulo="Situação" valor={f.status} vazio="Não mudar" mudar={(status) => setF({ ...f, status })} opcoes={DESTINOS} />
          <Escolher rotulo="Quem faz" valor={f.owner} vazio="Não mudar" mudar={(owner) => setF({ ...f, owner })} opcoes={quemFaz(recursos.pessoas)} />
          {recursos.pode.decidir && <Escolher rotulo="Prioridade" valor={f.priority} vazio="Não mudar" mudar={(priority) => setF({ ...f, priority })} opcoes={PRIORIDADES} />}
          {Object.keys(recusadas).length > 0 && <Stack gap={1}>{Object.entries(recusadas).map(([id, porque]) => <Inline key={id} gap={2} wrap><Text as="span" size="sm" weight="medium">{id}</Text><Miudo>{porque}</Miudo></Inline>)}</Stack>}
        </Janela>
      )}
    </>
  );
}
