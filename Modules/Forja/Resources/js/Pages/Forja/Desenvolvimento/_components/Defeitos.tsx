// Defeitos no ar: o mesmo erro, em todas as empresas, uma vez só; vira tarefa num clique, com prazo.
import { useState } from 'react';
import { Inline, Stack, Text } from '@/Components/layout';
import EmptyState from '@/Components/shared/EmptyState';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Segmented } from '@/Components/ui/segmented';
import { GRAVIDADES, diaEHora, nomeDe, plural, useAcao, type Pessoa, type Pode } from './comum';
import { Cartao, Escolher, Escrever, Janela, LinkDaTarefa, Miudo, Situacao } from './pecas';

interface Erro {
  assinatura: string; erro: string; local: string | null; gravidade: number; vezes: number; empresas: number; primeira: string; ultima: string;
  tarefa: { id: string; titulo: string; situacao: string; quem: string | null } | null; prazo_em: string | null; estourou: boolean;
  versao: string | null; versao_id: number | null; voltou_em: string | null; resolvido_em: string | null; o_que_houve: string | null; o_que_evita: string | null;
}
interface Dados { erros: Erro[]; equipe: Pessoa[]; versoes: Array<{ id: number; numero: string }> }

const ondeDeu = (e: Erro) => `${plural(e.vezes, 'vez', 'vezes')} ${e.empresas ? `em ${plural(e.empresas, 'empresa', 'empresas')}` : 'numa rotina, sem empresa'}`;

export default function Defeitos({ dados, pode }: { dados: Dados; pode: Pode }) {
  const { agir } = useAcao();
  const [ver, setVer] = useState('abertos');
  const [virando, setVirando] = useState<Erro | null>(null);
  const [anotando, setAnotando] = useState<Erro | null>(null);
  const [quem, setQuem] = useState('');
  const [ficha, setFicha] = useState({ gravidade: '', versao_id: '', o_que_houve: '', o_que_evita: '' });

  const lista = dados.erros.filter((e) => (ver === 'abertos' ? !e.resolvido_em : ver === 'sem' ? !e.tarefa : true));
  const anotar = (e: Erro) => {
    setFicha({ gravidade: String(e.gravidade), versao_id: String(e.versao_id ?? ''), o_que_houve: e.o_que_houve ?? '', o_que_evita: e.o_que_evita ?? '' });
    setAnotando(e);
  };

  return (
    <Stack gap={3}>
      <Inline justify="between" gap={3} wrap>
        <Segmented aria-label="Quais mostrar" value={ver} onValueChange={setVer}
          options={[{ value: 'abertos', label: 'Abertos' }, { value: 'sem', label: 'Sem tarefa' }, { value: 'todos', label: 'Todos' }]} />
        <Miudo>{plural(lista.length, 'erro', 'erros')} nos últimos 30 dias</Miudo>
      </Inline>
      {lista.length === 0 && <EmptyState icon="circle-check" variant="success" title="Nenhum erro aqui" description="Quando o sistema errar, ele aparece nesta lista." />}
      {lista.map((e) => (
        <Cartao key={e.assinatura} id="defeito" titulo={e.erro} acao={
          <>
            {!e.tarefa && pode.fazer && <Button size="sm" onClick={() => { setQuem(''); setVirando(e); }}>Virar tarefa</Button>}
            {e.tarefa && pode.fazer && <Button size="sm" variant="outline" onClick={() => anotar(e)}>Anotar</Button>}
          </>
        }>
          <Inline gap={2} wrap>
            <Badge variant={e.gravidade >= 4 ? 'danger' : e.gravidade === 3 ? 'warning' : 'neutral'} dot>{nomeDe(GRAVIDADES, e.gravidade)}</Badge>
            <Text as="span" size="sm">{ondeDeu(e)}</Text>
            {e.voltou_em && !e.resolvido_em && <Badge variant="danger">Voltou em {diaEHora(e.voltou_em)}</Badge>}
            {e.estourou && <Badge variant="danger">Passou do prazo</Badge>}
            {e.resolvido_em && <Badge variant="success" dot>Resolvido</Badge>}
          </Inline>
          {e.tarefa && (
            <Inline gap={2} wrap>
              <Situacao s={e.tarefa.situacao} />
              <LinkDaTarefa id={e.tarefa.id}>{e.tarefa.id} · {e.tarefa.titulo}</LinkDaTarefa>
              <Miudo>{e.tarefa.quem ? `com ${e.tarefa.quem}` : 'sem ninguém'}{e.prazo_em && !e.resolvido_em ? ` · resolver até ${diaEHora(e.prazo_em)}` : ''}</Miudo>
            </Inline>
          )}
          {e.o_que_houve && <Text size="sm"><b>O que aconteceu:</b> {e.o_que_houve}</Text>}
          {e.o_que_evita && <Text size="sm"><b>O que evita de novo:</b> {e.o_que_evita}</Text>}
          <Miudo>{[e.local, `a primeira em ${diaEHora(e.primeira)}`, `a última em ${diaEHora(e.ultima)}`, e.versao && `veio na versão ${e.versao}`].filter(Boolean).join(' · ')}</Miudo>
        </Cartao>
      ))}
      {virando && (
        <Janela titulo="Virar tarefa" explica={`${virando.erro}: ${ondeDeu(virando)}.`} botao="Criar tarefa" fechar={() => setVirando(null)}
          salvar={async () => (await agir(`/forja/desenvolvimento/defeitos/${virando.assinatura}/tarefa`, { quem: quem || null }, true)).erro}>
          <Escolher rotulo="Quem faz" valor={quem} mudar={setQuem} vazio="Ninguém ainda" opcoes={[...dados.equipe.map((p) => ({ value: p.usuario, label: p.nome })), { value: 'claude', label: 'O Claude tenta primeiro' }]} />
        </Janela>
      )}
      {anotando && (
        <Janela titulo={anotando.erro} explica="Mudar a gravidade refaz o prazo." botao="Salvar" fechar={() => setAnotando(null)}
          salvar={async () => (await agir(`/forja/desenvolvimento/defeitos/${anotando.assinatura}`, {
            gravidade: Number(ficha.gravidade), versao_id: ficha.versao_id ? Number(ficha.versao_id) : null, o_que_houve: ficha.o_que_houve || null, o_que_evita: ficha.o_que_evita || null,
          }, true)).erro}>
          <Escolher rotulo="Quanto atrapalha" valor={ficha.gravidade} mudar={(gravidade) => setFicha({ ...ficha, gravidade })} opcoes={GRAVIDADES} />
          <Escolher rotulo="Veio na versão" valor={ficha.versao_id} mudar={(versao_id) => setFicha({ ...ficha, versao_id })} vazio="Não sei" opcoes={dados.versoes.map((v) => ({ value: String(v.id), label: v.numero }))} />
          <Escrever rotulo="O que aconteceu" linhas={3} limite={5000} valor={ficha.o_que_houve} mudar={(o_que_houve) => setFicha({ ...ficha, o_que_houve })} />
          <Escrever rotulo="O que evita de novo" linhas={2} limite={5000} valor={ficha.o_que_evita} mudar={(o_que_evita) => setFicha({ ...ficha, o_que_evita })} />
        </Janela>
      )}
    </Stack>
  );
}
