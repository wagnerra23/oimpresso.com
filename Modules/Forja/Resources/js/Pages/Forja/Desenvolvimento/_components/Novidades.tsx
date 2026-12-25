// O que o cliente lê dentro do sistema: novidade, manutenção marcada e problema. Rascunho até o dono publicar.
import { useState } from 'react';
import { usePage } from '@inertiajs/react';
import { Grid, Inline, Stack, Text } from '@/Components/layout';
import EmptyState from '@/Components/shared/EmptyState';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Label } from '@/Components/ui/label';
import { Switch } from '@/Components/ui/switch';
import { useConfirmarAcao } from '@/Hooks/useConfirmarAcao';
import { modulosDoMenu } from '@/Lib/abas-chamados';
import { diaEHora, plural, useAcao, type Empresa, type Pode } from './comum';
import { Buscar, BuscarEmpresas, Cartao, Escolher, Escrever, Janela, Miudo } from './pecas';

interface Novidade {
  id: number; tipo: string; titulo: string; texto: string; modulos: string[]; inicio: string | null; fim: string | null; publicada_em: string | null; resolvida_em: string | null;
  atualizacoes: Array<{ texto: string; created_at: string }>; situacao: 'rascunho' | 'publicada' | 'retirada'; para: number | null; empresas: number[]; empresas_leram: number; pessoas_leram: number;
}
interface Dados { lista: Novidade[]; tipos: Record<string, string>; no_cliente: boolean; empresas: Empresa[]; ia: boolean; versoes: Array<{ id: number; numero: string }> }
const VAZIA = { id: null as number | null, tipo: 'novidade', titulo: '', texto: '', modulos: [] as string[], empresas: [] as number[], inicio: '', fim: '' };

export default function Novidades({ dados, pode }: { dados: Dados; pode: Pode }) {
  const { agir, indo } = useAcao();
  const { pedir, dialogo } = useConfirmarAcao();
  const modulos = modulosDoMenu(usePage().props);
  const [f, setF] = useState<typeof VAZIA | null>(null);
  const [atual, setAtual] = useState<{ n: Novidade; texto: string; resolvido: boolean } | null>(null);
  const [versao, setVersao] = useState<string | null>(null);
  const abrir = (n: Novidade) => setF({ id: n.id, tipo: n.tipo, titulo: n.titulo, texto: n.texto, modulos: n.modulos, empresas: n.empresas, inicio: n.inicio?.slice(0, 16).replace(' ', 'T') ?? '', fim: n.fim?.slice(0, 16).replace(' ', 'T') ?? '' });

  return (
    <Stack gap={4}>
      <Inline justify="between" gap={3} wrap>
        <Miudo>{dados.no_cliente ? 'O que você publicar aparece dentro do sistema do cliente.' : 'Os clientes ainda não veem nada daqui: falta ligar em Ajustes.'}</Miudo>
        {pode.fazer && (
          <Inline gap={2} wrap>
            {dados.versoes.length > 0 && <Button size="sm" variant="outline" onClick={() => setVersao(String(dados.versoes[0]!.id))}>A partir de uma versão</Button>}
            <Button size="sm" onClick={() => setF(VAZIA)}>Escrever</Button>
          </Inline>
        )}
      </Inline>
      {dados.lista.length === 0 && <EmptyState icon="megaphone" title="Nada escrito ainda" description="Escreva o que mudou com as palavras do cliente." />}
      {dados.lista.map((n) => (
        <Cartao key={n.id} id="novidade" titulo={n.titulo} acao={
          <>
            {n.situacao === 'rascunho' && pode.fazer && <Button size="sm" variant="outline" onClick={() => abrir(n)}>Mudar</Button>}
            {n.situacao === 'rascunho' && pode.dono && <Button size="sm" disabled={indo} onClick={() => pedir({
              titulo: `Publicar “${n.titulo}”?`, descricao: dados.no_cliente ? `Aparece dentro do sistema para ${n.para ? plural(n.para, 'empresa', 'empresas') : 'todas as empresas com a função ligada'}. Nenhuma mensagem é enviada.` : 'Fica publicada, mas nenhum cliente vê até você ligar a função em Ajustes.',
              rotuloConfirmar: 'Publicar', onConfirmar: () => void agir(`/forja/desenvolvimento/novidades/${n.id}/publicar`),
            })}>Publicar</Button>}
            {n.situacao === 'publicada' && n.tipo !== 'novidade' && !n.resolvida_em && pode.dono && <Button size="sm" variant="outline" onClick={() => setAtual({ n, texto: '', resolvido: false })}>Atualizar aviso</Button>}
            {n.situacao === 'publicada' && pode.dono && <Button size="sm" variant="ghost" disabled={indo} onClick={() => void agir(`/forja/desenvolvimento/novidades/${n.id}/retirar`)}>Tirar do cliente</Button>}
          </>
        }>
          <Inline gap={2} wrap>
            <Badge variant={n.situacao === 'publicada' ? 'success' : 'neutral'} dot>{n.situacao === 'publicada' ? 'Publicada' : n.situacao === 'rascunho' ? 'Rascunho' : 'Retirada'}</Badge>
            <Badge variant={n.tipo === 'problema' ? 'danger' : n.tipo === 'manutencao' ? 'warning' : 'info'}>{dados.tipos[n.tipo] ?? n.tipo}</Badge>
            {n.resolvida_em && <Badge variant="success">Resolvido</Badge>}
            {n.situacao !== 'rascunho' && <Miudo>lida por {plural(n.pessoas_leram, 'pessoa', 'pessoas')} de {plural(n.empresas_leram, 'empresa', 'empresas')}</Miudo>}
          </Inline>
          <Text size="sm" className="whitespace-pre-line break-words">{n.texto}</Text>
          {n.atualizacoes.map((a, i) => <Text key={i} size="sm"><b>{diaEHora(a.created_at)}:</b> {a.texto}</Text>)}
          <Miudo>{[n.inicio && `de ${diaEHora(n.inicio)} a ${diaEHora(n.fim)}`, n.modulos.length > 0 && `só para quem usa ${n.modulos.join(', ')}`, n.para && `para ${plural(n.para, 'empresa', 'empresas')}`].filter(Boolean).join(' · ')}</Miudo>
        </Cartao>
      ))}

      {f && (
        <Janela larga titulo={f.id ? 'Mudar o rascunho' : 'Escrever para os clientes'} explica="Fica em rascunho até você publicar." botao="Salvar rascunho" fechar={() => setF(null)}
          salvar={async () => (await agir('/forja/desenvolvimento/novidades', { ...f, inicio: f.inicio || null, fim: f.fim || null }, true)).erro}>
          <Escolher rotulo="O que é" valor={f.tipo} mudar={(tipo) => setF({ ...f, tipo })} opcoes={Object.entries(dados.tipos).map(([value, label]) => ({ value, label }))} />
          <Escrever rotulo="Título" valor={f.titulo} limite={160} mudar={(titulo) => setF({ ...f, titulo })} />
          <Escrever rotulo="Texto" linhas={6} limite={5000} valor={f.texto} mudar={(texto) => setF({ ...f, texto })} ajuda="Sem nome de cliente nem palavra técnica." />
          {dados.ia && f.texto.trim() !== '' && <Button type="button" size="sm" variant="outline" className="self-start" disabled={indo} onClick={() => void agir<{ texto: string }>('/forja/desenvolvimento/novidades/reescrever', { texto: f.texto }).then((r) => r.dados && setF((x) => x && { ...x, texto: r.dados!.texto }))}>{indo ? 'Escrevendo…' : 'Reescrever com a IA'}</Button>}
          {f.tipo !== 'novidade' && (
            <Grid cols={2} gap={3}>
              <Escrever rotulo={f.tipo === 'manutencao' ? 'Começa' : 'Começou (opcional)'} tipo="datetime-local" valor={f.inicio} mudar={(inicio) => setF({ ...f, inicio })} />
              <Escrever rotulo={f.tipo === 'manutencao' ? 'Termina' : 'Deve voltar (opcional)'} tipo="datetime-local" valor={f.fim} mudar={(fim) => setF({ ...f, fim })} />
            </Grid>
          )}
          {f.tipo === 'novidade' && <Buscar rotulo="Só para quem usa (opcional)" dica="Vendas, Financeiro…" todos={modulos.map((m) => ({ id: m, nome: m }))} escolhidos={f.modulos} mudar={(m) => setF({ ...f, modulos: m })} />}
          <BuscarEmpresas rotulo="Só para estas empresas (opcional)" empresas={dados.empresas} escolhidas={f.empresas} mudar={(empresas) => setF({ ...f, empresas })} />
        </Janela>
      )}
      {atual && (
        <Janela titulo="Atualizar o aviso" explica="Quem já tinha lido vê de novo." botao="Avisar" fechar={() => setAtual(null)}
          salvar={async () => (await agir(`/forja/desenvolvimento/novidades/${atual.n.id}/atualizar`, { texto: atual.texto, resolvido: atual.resolvido }, true)).erro}>
          <Escrever rotulo="O que mudou" linhas={2} limite={500} valor={atual.texto} mudar={(texto) => setAtual({ ...atual, texto })} />
          <Inline gap={2}><Switch id="aviso-resolvido" checked={atual.resolvido} onCheckedChange={(resolvido) => setAtual({ ...atual, resolvido })} /><Label variant="shadcn" htmlFor="aviso-resolvido">Já voltou ao normal</Label></Inline>
        </Janela>
      )}
      {versao !== null && (
        <Janela titulo="Rascunho a partir da versão" explica="Junta o que o cliente percebe. Depois você ajusta as palavras." botao="Criar rascunho" fechar={() => setVersao(null)}
          salvar={async () => (await agir(`/forja/desenvolvimento/novidades/da-versao/${versao}`, {}, true)).erro}>
          <Escolher rotulo="Versão" valor={versao} mudar={setVersao} opcoes={dados.versoes.map((v) => ({ value: String(v.id), label: v.numero }))} />
        </Janela>
      )}
      {dialogo}
    </Stack>
  );
}
