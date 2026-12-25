// Onde o dono liga cada função e diz quem é quem. Só superadmin chega aqui; tudo nasce desligado.
import { useState } from 'react';
import { Grid, Inline, Stack, Text } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Label } from '@/Components/ui/label';
import { Switch } from '@/Components/ui/switch';
import { useConfirmarAcao } from '@/Hooks/useConfirmarAcao';
import { PRIORIDADES, SITUACAO, TIPOS, dia, numero, plural, useAcao, type Empresa } from './comum';
import { BuscarEmpresas, Cartao, Escolher, Escrever, Janela, Miudo } from './pecas';

interface Recurso { grupo: 'regra' | 'equipe' | 'cliente'; nome: string; efeito: string }
interface Pessoa { id: number; nome: string; usuario: string; papeis: string[]; horas_semana: number; equipe_id: number | null; dono: boolean; custo_hora: number | null }
interface Equipe { id: number; nome: string; projetos: string[] }
interface Regra { id: number; nome: string; ligada: boolean; situacao: string; tipo: string | null; acao: string; valor: string | null }
interface Dados {
  catalogo: Record<string, Recurso>; ligados: Record<string, true | number[]>; numeros: Record<string, number>; pessoas: Pessoa[]; papeis: Record<string, string>; equipes: Equipe[];
  projetos: Array<{ key: string; name: string }>; regras: Regra[]; acoes: Record<string, string>; folgas: Array<{ id: number; user_id: number; de: string; ate: string }>; empresas: Empresa[];
}
const GRUPOS: Array<[Recurso['grupo'], string, string]> = [
  ['equipe', 'Funções da equipe', 'Telas novas para quem trabalha aqui. Não mudam nada para o cliente.'],
  ['regra', 'Regras', 'Mudam o que hoje é aceito. Ligue uma de cada vez e avise a equipe.'],
  ['cliente', 'O que o cliente vê', 'Aparece dentro do sistema de quem usa. Dá para ligar só para algumas empresas.'],
];
const NUMEROS: Array<[string, string]> = [
  ['limite_por_pessoa', 'Tarefas em andamento por pessoa'], ['dias_parada', 'Dias sem mudança para avisar que parou'], ['manutencao_pct', 'Parte do ciclo para manutenção (%)'], ['peso_contrato', 'Peso do valor do contrato na fila (0 a 10)'],
  ['horas_gravidade_4', 'Impede de trabalhar: horas úteis para resolver'], ['horas_gravidade_3', 'Atrapalha muito: horas úteis'], ['horas_gravidade_2', 'Atrapalha: horas úteis'], ['horas_gravidade_1', 'Pouco: horas úteis'],
];
const NOVA_REGRA = { id: null as number | null, nome: '', situacao: 'review', tipo: '', acao: 'avisar', valor: '', ligada: true };

export default function Ajustes({ dados }: { dados: Dados }) {
  const { agir, apagar, indo } = useAcao(['dados', 'abas', 'shell']);
  const { pedir, dialogo } = useConfirmarAcao();
  const [cliente, setCliente] = useState<{ chave: string; empresas: number[] } | null>(null);
  const [numeros, setNumeros] = useState<Record<string, string>>(() => Object.fromEntries(Object.entries(dados.numeros).map(([k, v]) => [k, String(v)])));
  const [pessoa, setPessoa] = useState<{ p: Pessoa; papeis: string[]; horas: string; custo: string; equipe: string } | null>(null);
  const [folga, setFolga] = useState<{ p: Pessoa; de: string; ate: string } | null>(null);
  const [equipe, setEquipe] = useState<{ id: number | null; nome: string; projetos: string[] } | null>(null);
  const [regra, setRegra] = useState<typeof NOVA_REGRA | null>(null);
  const nomeDaPessoa = (u: string | null) => dados.pessoas.find((p) => p.usuario === u)?.nome ?? u;

  const mudar = (chave: string, r: Recurso, liga: boolean) => {
    if (r.grupo === 'cliente' && liga) { const v = dados.ligados[chave]; setCliente({ chave, empresas: Array.isArray(v) ? v : [] }); return; }
    const fazer = () => void agir(`/forja/desenvolvimento/ajustes/recursos/${chave}`, { ligado: liga });
    if (r.grupo === 'regra' && liga) pedir({ titulo: `Ligar “${r.nome}”?`, descricao: `${r.efeito} Vale para toda a equipe na hora.`, rotuloConfirmar: 'Ligar', onConfirmar: fazer });
    else fazer();
  };
  const frase = (r: Regra) => `Quando ${r.tipo ? (TIPOS.find((t) => t.value === r.tipo)?.label.toLowerCase() ?? r.tipo) : 'qualquer tarefa'} vai para “${SITUACAO[r.situacao] ?? r.situacao}”: ${dados.acoes[r.acao]?.toLowerCase() ?? r.acao}${r.acao === 'prioridade' ? ` ${PRIORIDADES.find((p) => p.value === r.valor)?.label.toLowerCase()}` : r.valor ? ` ${nomeDaPessoa(r.valor)}` : ''}.`;

  return (
    <Stack gap={4}>
      {GRUPOS.map(([g, titulo, explica]) => (
        <Cartao key={g} titulo={titulo} id={g}>
          <Miudo>{explica}</Miudo>
          <Stack gap={3} divider>
            {Object.entries(dados.catalogo).filter(([, r]) => r.grupo === g).map(([chave, r]) => {
              const v = dados.ligados[chave];
              return (
                <Inline key={chave} justify="between" align="start" gap={4} className="pb-3 last:pb-0">
                  <Stack gap={1}>
                    <Label variant="shadcn" htmlFor={`chave-${chave}`}>{r.nome}</Label>
                    <Miudo>{r.efeito}</Miudo>
                    {Array.isArray(v) && <Inline gap={2} wrap><Badge variant="info">Só {plural(v.length, 'empresa', 'empresas')}</Badge><Button size="sm" variant="ghost" onClick={() => setCliente({ chave, empresas: v })}>Mudar quais</Button></Inline>}
                  </Stack>
                  <Switch id={`chave-${chave}`} checked={!!v} disabled={indo} onCheckedChange={(liga) => mudar(chave, r, liga)} />
                </Inline>
              );
            })}
          </Stack>
        </Cartao>
      ))}

      <Cartao titulo="Pessoas" acao={<Button size="sm" variant="ghost" onClick={() => setEquipe({ id: null, nome: '', projetos: [] })}>Criar equipe</Button>}>
        <Miudo>O papel só vale com “{dados.catalogo.papeis?.nome}” ligado. As horas dizem quanto cabe no ciclo.</Miudo>
        <Stack gap={2} divider>
          {dados.pessoas.map((p) => (
            <Inline key={p.id} justify="between" gap={3} wrap className="pb-2 last:pb-0">
              <Stack gap={0}>
                <Text size="sm" weight="medium">{p.nome}</Text>
                <Miudo>{[p.dono ? 'Dono' : p.papeis.map((x) => dados.papeis[x]).join(', ') || 'Só vê', p.horas_semana ? `${numero(p.horas_semana)} h por semana` : 'sem horas', dados.equipes.find((e) => e.id === p.equipe_id)?.nome].filter(Boolean).join(' · ')}</Miudo>
                {dados.folgas.filter((f) => f.user_id === p.id).map((f) => <Inline key={f.id} gap={2}><Miudo>Fora de {dia(f.de)} a {dia(f.ate)}</Miudo><Button size="sm" variant="ghost" disabled={indo} onClick={() => void apagar(`/forja/desenvolvimento/ajustes/folgas/${f.id}`)}>Tirar</Button></Inline>)}
              </Stack>
              <Inline gap={2}>
                <Button size="sm" variant="ghost" onClick={() => setFolga({ p, de: '', ate: '' })}>Folga</Button>
                <Button size="sm" variant="outline" onClick={() => setPessoa({ p, papeis: p.papeis, horas: p.horas_semana ? String(p.horas_semana) : '', custo: p.custo_hora ? String(p.custo_hora) : '', equipe: String(p.equipe_id ?? '') })}>Mudar</Button>
              </Inline>
            </Inline>
          ))}
        </Stack>
        {dados.equipes.map((e) => <Inline key={e.id} gap={2} wrap><Badge variant="neutral">{e.nome}</Badge><Miudo>{e.projetos.map((k) => dados.projetos.find((x) => x.key === k)?.name ?? k).join(', ') || 'sem projeto'}</Miudo><Button size="sm" variant="ghost" onClick={() => setEquipe(e)}>Mudar</Button></Inline>)}
      </Cartao>

      <Cartao titulo="Números">
        <Grid fit="md" gap={3}>{NUMEROS.map(([k, rotulo]) => <Escrever key={k} rotulo={rotulo} tipo="number" valor={numeros[k] ?? ''} mudar={(v) => setNumeros({ ...numeros, [k]: v })} />)}</Grid>
        <Button size="sm" className="self-start" disabled={indo} onClick={() => void agir('/forja/desenvolvimento/ajustes/numeros', Object.fromEntries(Object.entries(numeros).filter(([, v]) => v !== '').map(([k, v]) => [k, Number(v)])))}>Salvar números</Button>
      </Cartao>

      <Cartao titulo="Regras prontas" acao={<Button size="sm" variant="outline" onClick={() => setRegra(NOVA_REGRA)}>Criar regra</Button>}>
        {!dados.ligados.regras_prontas && <Miudo>Nenhuma vale enquanto “{dados.catalogo.regras_prontas?.nome}” estiver desligado.</Miudo>}
        {dados.regras.length === 0 && <Text size="sm" tone="muted">Nenhuma ainda.</Text>}
        <Stack gap={2} divider>
          {dados.regras.map((r) => (
            <Inline key={r.id} justify="between" gap={3} wrap className="pb-2 last:pb-0">
              <Stack gap={0}><Text size="sm" weight="medium">{r.nome}</Text><Miudo>{frase(r)}</Miudo></Stack>
              <Inline gap={2}>
                <Badge variant={r.ligada ? 'success' : 'neutral'} dot>{r.ligada ? 'Ligada' : 'Desligada'}</Badge>
                <Button size="sm" variant="ghost" onClick={() => setRegra({ ...r, tipo: r.tipo ?? '', valor: r.valor ?? '' })}>Mudar</Button>
                <Button size="sm" variant="ghost" disabled={indo} onClick={() => pedir({ titulo: `Apagar “${r.nome}”?`, descricao: 'A regra deixa de valer na hora.', rotuloConfirmar: 'Apagar', perigo: true, onConfirmar: () => void apagar(`/forja/desenvolvimento/ajustes/regras/${r.id}`) })}>Apagar</Button>
              </Inline>
            </Inline>
          ))}
        </Stack>
      </Cartao>

      {cliente && (
        <Janela titulo={`Ligar “${dados.catalogo[cliente.chave]?.nome}”`} explica={dados.catalogo[cliente.chave]?.efeito} botao="Ligar" fechar={() => setCliente(null)}
          salvar={async () => (await agir(`/forja/desenvolvimento/ajustes/recursos/${cliente.chave}`, { ligado: true, empresas: cliente.empresas }, true)).erro}>
          <BuscarEmpresas rotulo="Só para estas empresas" ajuda={cliente.empresas.length ? undefined : 'Sem escolher nenhuma, liga para todas.'} empresas={dados.empresas} escolhidas={cliente.empresas} mudar={(empresas) => setCliente({ ...cliente, empresas })} />
        </Janela>
      )}
      {pessoa && (
        <Janela titulo={pessoa.p.nome} botao="Salvar" fechar={() => setPessoa(null)}
          salvar={async () => (await agir(`/forja/desenvolvimento/ajustes/pessoas/${pessoa.p.id}`, { papeis: pessoa.papeis, horas_semana: pessoa.horas ? Number(pessoa.horas.replace(',', '.')) : 0, custo_hora: pessoa.custo ? Number(pessoa.custo.replace(',', '.')) : null, equipe_id: pessoa.equipe ? Number(pessoa.equipe) : null }, true)).erro}>
          <Stack gap={2} role="group" aria-label="O que esta pessoa faz">
            {Object.entries(dados.papeis).map(([k, nome]) => <Inline key={k} gap={2}><Checkbox id={`papel-${k}`} checked={pessoa.papeis.includes(k)} onCheckedChange={(v) => setPessoa({ ...pessoa, papeis: v === true ? [...pessoa.papeis, k] : pessoa.papeis.filter((x) => x !== k) })} /><Label variant="shadcn" htmlFor={`papel-${k}`}>{nome}</Label></Inline>)}
          </Stack>
          <Grid cols={2} gap={3}>
            <Escrever rotulo="Horas por semana" valor={pessoa.horas} mudar={(horas) => setPessoa({ ...pessoa, horas })} />
            <Escrever rotulo="Custo da hora" ajuda="Só você vê." valor={pessoa.custo} mudar={(custo) => setPessoa({ ...pessoa, custo })} />
          </Grid>
          {dados.equipes.length > 0 && <Escolher rotulo="Equipe" valor={pessoa.equipe} vazio="Nenhuma" mudar={(e) => setPessoa({ ...pessoa, equipe: e })} opcoes={dados.equipes.map((e) => ({ value: String(e.id), label: e.nome }))} />}
        </Janela>
      )}
      {folga && (
        <Janela titulo={`Folga de ${folga.p.nome}`} explica="Esses dias saem da conta do que cabe no ciclo." botao="Anotar" fechar={() => setFolga(null)} salvar={async () => (await agir(`/forja/desenvolvimento/ajustes/pessoas/${folga.p.id}/folga`, { de: folga.de, ate: folga.ate }, true)).erro}>
          <Grid cols={2} gap={3}><Escrever rotulo="De" tipo="date" valor={folga.de} mudar={(de) => setFolga({ ...folga, de })} /><Escrever rotulo="Até" tipo="date" valor={folga.ate} mudar={(ate) => setFolga({ ...folga, ate })} /></Grid>
        </Janela>
      )}
      {equipe && (
        <Janela titulo={equipe.id ? equipe.nome : 'Criar equipe'} explica="Cada equipe tem o ciclo e as horas dela." botao="Salvar" fechar={() => setEquipe(null)} salvar={async () => (await agir(`/forja/desenvolvimento/ajustes/equipes${equipe.id ? `/${equipe.id}` : ''}`, { nome: equipe.nome, projetos: equipe.projetos }, true)).erro}>
          <Escrever rotulo="Nome" valor={equipe.nome} limite={60} mudar={(nome) => setEquipe({ ...equipe, nome })} />
          <Stack gap={2} role="group" aria-label="Projetos desta equipe">
            <Text size="sm" weight="medium">Projetos</Text>
            {dados.projetos.map((p) => <Inline key={p.key} gap={2}><Checkbox id={`proj-${p.key}`} checked={equipe.projetos.includes(p.key)} onCheckedChange={(v) => setEquipe({ ...equipe, projetos: v === true ? [...equipe.projetos, p.key] : equipe.projetos.filter((x) => x !== p.key) })} /><Label variant="shadcn" htmlFor={`proj-${p.key}`}>{p.name}</Label></Inline>)}
          </Stack>
        </Janela>
      )}
      {regra && (
        <Janela titulo={regra.id ? 'Mudar regra' : 'Criar regra'} botao="Salvar" fechar={() => setRegra(null)}
          salvar={async () => (await agir(`/forja/desenvolvimento/ajustes/regras${regra.id ? `/${regra.id}` : ''}`, { nome: regra.nome, situacao: regra.situacao, tipo: regra.tipo || null, acao: regra.acao, valor: regra.acao === 'avisar_travadas' ? null : regra.valor || null, ligada: regra.ligada }, true)).erro}>
          <Escrever rotulo="Nome" valor={regra.nome} limite={120} mudar={(nome) => setRegra({ ...regra, nome })} />
          <Grid cols={2} gap={3}>
            <Escolher rotulo="Quando a tarefa vai para" valor={regra.situacao} mudar={(situacao) => setRegra({ ...regra, situacao })} opcoes={Object.entries(SITUACAO).map(([value, label]) => ({ value, label }))} />
            <Escolher rotulo="E ela é" valor={regra.tipo} vazio="Qualquer uma" mudar={(tipo) => setRegra({ ...regra, tipo })} opcoes={TIPOS} />
            <Escolher rotulo="Então" valor={regra.acao} mudar={(acao) => setRegra({ ...regra, acao, valor: '' })} opcoes={Object.entries(dados.acoes).map(([value, label]) => ({ value, label }))} />
            {regra.acao === 'prioridade' && <Escolher rotulo="Prioridade" valor={regra.valor} mudar={(valor) => setRegra({ ...regra, valor })} opcoes={PRIORIDADES} />}
            {['avisar', 'quem'].includes(regra.acao) && <Escolher rotulo="Pessoa" valor={regra.valor} mudar={(valor) => setRegra({ ...regra, valor })} opcoes={dados.pessoas.map((p) => ({ value: p.usuario, label: p.nome }))} />}
          </Grid>
          <Inline gap={2}><Switch id="regra-ligada" checked={regra.ligada} onCheckedChange={(ligada) => setRegra({ ...regra, ligada })} /><Label variant="shadcn" htmlFor="regra-ligada">Ligada</Label></Inline>
        </Janela>
      )}
      {dialogo}
    </Stack>
  );
}
