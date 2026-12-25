// As versões: a próxima, com o que falta; as publicadas, com o que foi em cada uma; e quem está em qual.
import { useState } from 'react';
import { Box, Grid, Inline, Stack, Text } from '@/Components/layout';
import EmptyState from '@/Components/shared/EmptyState';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Label } from '@/Components/ui/label';
import { Segmented } from '@/Components/ui/segmented';
import { Switch } from '@/Components/ui/switch';
import { useConfirmarAcao } from '@/Hooks/useConfirmarAcao';
import { dia, diaEHora, plural, useAcao, type Empresa, type Pode } from './comum';
import { Buscar, BuscarEmpresas, Cartao, Escolher, Escrever, Janela, LinkDaTarefa, Miudo, Situacao } from './pecas';

interface Versao {
  id: number; produto: string; numero: string; urgente: boolean; situacao: 'planejada' | 'publicada' | 'desfeita'; para: string | null; publicada_em: string | null; sozinha: boolean;
  empresas: number[] | null; desfeita_motivo: string | null; normalizada_em: string | null; conferencia: Array<{ item: string; por: string | null; em: string | null }>;
  tarefas: Array<{ id: string; titulo: string; situacao: string; tipo: string }>; defeitos: number; falta: string[];
}
interface Dados {
  versoes: Versao[]; produtos: Record<string, string>; clientes: Array<{ business_id: number; empresa: string; produto: string; numero: string; visto_em: string | null }>;
  fechados: Array<{ id: number; de: string; ate: string; motivo: string }>; prontas: Array<{ id: string; titulo: string; situacao: string }>; empresas: Empresa[];
}
const TITULOS: Array<[string, (t: Versao['tarefas'][number]) => boolean]> = [
  ['Novo', (t) => !['bug', 'chore'].includes(t.tipo)], ['Corrigido', (t) => t.tipo === 'bug'], ['Por dentro', (t) => t.tipo === 'chore'],
];

export default function Versoes({ dados, pode }: { dados: Dados; pode: Pode }) {
  const { agir, apagar, indo } = useAcao();
  const { pedir, dialogo } = useConfirmarAcao();
  const [ver, setVer] = useState('versoes');
  const [janela, setJanela] = useState<{ qual: 'planejar' | 'dias' | 'incluir' | 'publicar'; v?: Versao } | null>(null);
  const [nova, setNova] = useState({ produto: 'online', numero: '', para: '', urgente: false, corrige: '' });
  const [dias, setDias] = useState({ de: '', ate: '', motivo: '' });
  const [ids, setIds] = useState<string[]>([]);
  const [so, setSo] = useState<number[]>([]);
  const fechar = () => setJanela(null);
  const fazer = (v: Versao, acao: string, corpo = {}) => agir(`/forja/desenvolvimento/versoes/${v.id}/${acao}`, corpo);
  const nomeDaEmpresa = (id: number) => dados.empresas.find((e) => e.id === id)?.nome ?? `Empresa ${id}`;
  const publicadas = dados.versoes.filter((v) => v.publicada_em);

  return (
    <Stack gap={4}>
      <Inline justify="between" gap={3} wrap>
        <Segmented aria-label="O que mostrar" value={ver} onValueChange={setVer} options={[{ value: 'versoes', label: 'Versões' }, { value: 'clientes', label: 'Quem está em qual' }]} />
        <Inline gap={2} wrap>
          {pode.decidir && <Button size="sm" variant="outline" onClick={() => { setDias({ de: '', ate: '', motivo: '' }); setJanela({ qual: 'dias' }); }}>Dias sem publicar</Button>}
          {pode.publicar && <Button size="sm" onClick={() => { setNova({ produto: 'online', numero: '', para: '', urgente: false, corrige: '' }); setJanela({ qual: 'planejar' }); }}>Planejar versão</Button>}
        </Inline>
      </Inline>
      {dados.fechados.map((f) => (
        <Box key={f.id} bg="muted" rounded="md" px={3} py={2}>
          <Inline justify="between" gap={2} wrap>
            <Text size="sm">De {dia(f.de)} a {dia(f.ate)} só sai correção urgente: {f.motivo}</Text>
            {pode.decidir && <Button size="sm" variant="ghost" disabled={indo} onClick={() => void apagar(`/forja/desenvolvimento/dias/${f.id}`)}>Voltar ao normal</Button>}
          </Inline>
        </Box>
      ))}

      {ver === 'clientes' && (dados.clientes.length === 0
        ? <EmptyState icon="monitor" title="Nenhuma versão informada ainda" description="Os computadores dizem a versão quando abrem o programa." />
        : <Cartao titulo="Quem está em qual versão">
          <Stack gap={2} divider>
            {dados.clientes.map((c) => (
              <Inline key={`${c.business_id}-${c.produto}`} justify="between" gap={3} wrap className="pb-2 last:pb-0">
                <Text size="sm">{c.empresa}</Text>
                <Inline gap={2}><Badge variant="neutral">{dados.produtos[c.produto] ?? c.produto} {c.numero}</Badge>{c.visto_em && <Miudo>visto em {diaEHora(c.visto_em)}</Miudo>}</Inline>
              </Inline>
            ))}
          </Stack>
        </Cartao>)}

      {ver === 'versoes' && dados.versoes.length === 0 && <EmptyState icon="package" title="Nenhuma versão ainda" description="Planeje a próxima, ou espere: quando o sistema subir, a versão aparece sozinha." />}
      {ver === 'versoes' && dados.versoes.map((v) => {
        const planejada = v.situacao === 'planejada';
        return (
          <Cartao key={v.id} id="versao" titulo={`${dados.produtos[v.produto] ?? v.produto} ${v.numero}`} acao={pode.publicar && (
            <>
              {planejada && <Button size="sm" variant="outline" onClick={() => { setIds([]); setJanela({ qual: 'incluir', v }); }}>Pôr tarefas</Button>}
              {planejada && <Button size="sm" disabled={v.falta.length > 0} onClick={() => { setSo([]); setJanela({ qual: 'publicar', v }); }}>Publicar</Button>}
              {v.situacao === 'publicada' && v.empresas && <Button size="sm" disabled={indo} onClick={() => pedir({ titulo: `Liberar a ${v.numero} para todas?`, descricao: 'A versão passa a valer para todas as empresas, e quem pediu recebe a resposta.', rotuloConfirmar: 'Liberar para todas', onConfirmar: () => void fazer(v, 'liberar') })}>Liberar para todas</Button>}
              {v.situacao === 'publicada' && <Button size="sm" variant="outline" onClick={() => pedir({ titulo: `A ${v.numero} deu problema?`, descricao: 'Fica registrado que a versão foi desfeita. O sistema em si se volta por fora, como hoje.', rotuloConfirmar: 'Marcar como desfeita', perigo: true, justificativa: { rotulo: 'O que deu errado', minimo: 3, maximo: 500 }, onConfirmar: (motivo) => void fazer(v, 'desfazer', { motivo }) })}>Deu problema</Button>}
              {v.situacao === 'desfeita' && !v.normalizada_em && <Button size="sm" disabled={indo} onClick={() => void fazer(v, 'normalizou')}>Voltou ao normal</Button>}
            </>
          )}>
            <Inline gap={2} wrap>
              <Badge variant={planejada ? 'info' : v.situacao === 'publicada' ? 'success' : 'danger'} dot>{planejada ? 'Planejada' : v.situacao === 'publicada' ? 'Publicada' : 'Desfeita'}</Badge>
              {v.urgente && <Badge variant="warning">Correção urgente</Badge>}
              {v.defeitos > 0 && <Badge variant="danger">{plural(v.defeitos, 'defeito veio nela', 'defeitos vieram nela')}</Badge>}
              <Miudo>{[v.publicada_em ? `saiu em ${diaEHora(v.publicada_em)}` : v.para && `prevista para ${dia(v.para)}`, v.sozinha && 'registrada sozinha', v.normalizada_em && `voltou ao normal em ${diaEHora(v.normalizada_em)}`].filter(Boolean).join(' · ')}</Miudo>
            </Inline>
            {v.empresas && <Text size="sm">Só para: {v.empresas.map(nomeDaEmpresa).join(', ')}</Text>}
            {v.desfeita_motivo && <Text size="sm"><b>O que deu errado:</b> {v.desfeita_motivo}</Text>}
            {planejada && v.falta.length > 0 && <Text size="sm" className="text-warning-fg">Para publicar: {v.falta.join('; ')}.</Text>}
            {planejada && (
              <Stack gap={1}>
                {v.conferencia.map((i, n) => (
                  <Inline key={i.item} gap={2} wrap>
                    <Checkbox id={`v${v.id}-${n}`} checked={!!i.por} disabled={!pode.publicar || indo} onCheckedChange={(feito) => void fazer(v, 'conferir', { item: n, feito: feito === true })} />
                    <Label variant="shadcn" className="font-normal" htmlFor={`v${v.id}-${n}`}>{i.item}</Label>
                    {i.por && <Miudo>{i.por}, {diaEHora(i.em)}</Miudo>}
                  </Inline>
                ))}
              </Stack>
            )}
            {TITULOS.map(([titulo, cabe]) => {
              const daqui = v.tarefas.filter(cabe);
              return daqui.length > 0 && (
                <Stack key={titulo} gap={1}>
                  <Text as="h3" size="sm" weight="medium">{titulo}</Text>
                  {daqui.map((t) => (
                    <Inline key={t.id} gap={2} wrap>
                      {planejada && <Situacao s={t.situacao} />}
                      <LinkDaTarefa id={t.id}>{t.titulo}</LinkDaTarefa>
                      {planejada && pode.publicar && <Button size="sm" variant="ghost" disabled={indo} aria-label={`Tirar ${t.titulo} da versão`} onClick={() => void fazer(v, 'tirar', { tarefa: t.id })}>Tirar</Button>}
                    </Inline>
                  ))}
                </Stack>
              );
            })}
          </Cartao>
        );
      })}

      {janela?.qual === 'planejar' && (
        <Janela titulo="Planejar versão" botao="Planejar" fechar={fechar}
          salvar={async () => (await agir('/forja/desenvolvimento/versoes', { ...nova, para: nova.para || null, corrige: nova.corrige ? Number(nova.corrige) : null }, true)).erro}>
          <Escolher rotulo="Produto" valor={nova.produto} mudar={(produto) => setNova({ ...nova, produto })} opcoes={Object.entries(dados.produtos).map(([value, label]) => ({ value, label }))} />
          <Grid cols={2} gap={3}>
            <Escrever rotulo="Número" valor={nova.numero} limite={40} mudar={(n) => setNova({ ...nova, numero: n })} />
            <Escrever rotulo="Prevista para (opcional)" tipo="date" valor={nova.para} mudar={(para) => setNova({ ...nova, para })} />
          </Grid>
          <Inline gap={2}><Switch id="versao-urgente" checked={nova.urgente} onCheckedChange={(urgente) => setNova({ ...nova, urgente })} /><Label variant="shadcn" htmlFor="versao-urgente">Correção urgente: não espera a lista de conferência</Label></Inline>
          {nova.urgente && <Escolher rotulo="Corrige a versão" valor={nova.corrige} mudar={(corrige) => setNova({ ...nova, corrige })} vazio="Nenhuma" opcoes={publicadas.map((v) => ({ value: String(v.id), label: v.numero }))} />}
        </Janela>
      )}
      {janela?.qual === 'dias' && (
        <Janela titulo="Dias sem publicar" explica="Nesses dias só sai correção urgente." botao="Salvar" fechar={fechar} salvar={async () => (await agir('/forja/desenvolvimento/dias', dias, true)).erro}>
          <Grid cols={2} gap={3}>
            <Escrever rotulo="De" tipo="date" valor={dias.de} mudar={(de) => setDias({ ...dias, de })} />
            <Escrever rotulo="Até" tipo="date" valor={dias.ate} mudar={(ate) => setDias({ ...dias, ate })} />
          </Grid>
          <Escrever rotulo="Por quê" valor={dias.motivo} limite={120} mudar={(motivo) => setDias({ ...dias, motivo })} />
        </Janela>
      )}
      {janela?.qual === 'incluir' && janela.v && (
        <Janela titulo={`Pôr tarefas na ${janela.v.numero}`} botao="Pôr na versão" fechar={fechar}
          salvar={async () => (ids.length ? (await agir(`/forja/desenvolvimento/versoes/${janela.v!.id}/incluir`, { tarefas: ids }, true)).erro : 'Escolha ao menos uma tarefa.')}>
          <Buscar rotulo="Tarefas" dica="Escreva parte do título" todos={dados.prontas.map((t) => ({ id: t.id, nome: t.titulo }))} escolhidos={ids} mudar={setIds} />
        </Janela>
      )}
      {janela?.qual === 'publicar' && janela.v && (
        <Janela titulo={`Publicar a ${janela.v.numero}`} explica="Registra que a versão saiu. As tarefas em conferência terminam, e quem pediu vê a resposta dentro do sistema." botao="Publicar" fechar={fechar}
          salvar={async () => (await agir(`/forja/desenvolvimento/versoes/${janela.v!.id}/publicar`, { empresas: so }, true)).erro}>
          <BuscarEmpresas rotulo="Só para estas empresas primeiro (opcional)" ajuda="Sem escolher, sai para todas. O aviso, a resposta e a mudança que foi escrita para esperar a versão aparecem só para as escolhidas; o resto do sistema muda para todas quando sobe." empresas={dados.empresas} escolhidas={so} mudar={setSo} />
        </Janela>
      )}
      {dialogo}
    </Stack>
  );
}
