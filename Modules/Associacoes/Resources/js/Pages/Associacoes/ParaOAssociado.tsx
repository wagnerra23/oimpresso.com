// @memcofre
//   tela: /associacoes/para-o-associado
//   module: Associacoes
//   stories: US-ASSOC-044 (exames com desconto) · US-ASSOC-046 (aulas em grupo do Premium)
//   permissao: associacoes.access · cadastrar exige associacoes.editar
//
// O que a associação oferece no app do associado: parceiros com exames com desconto (não é plano de
// saúde) e, no Premium, as aulas em grupo (turma de até 6, avaliação antes da 1ª aula). A associação vê
// as aulas só em número de inscritos, nunca quem se inscreveu.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, router, useForm } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Grid, Inline, Stack, Text } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card } from '@/Components/ui/card';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Skeleton } from '@/Components/ui/skeleton';
import { trilhaAssociacao } from './_components/trilhaAssociacao';
import { primeiroErro } from './_components/ConfirmarAcao';
import { ErroDaAcao } from './_components/ErroDaAcao';

interface Parceiro {
  id: number; parceiro: string; exame: string; preco_desconto: number | null; como_usar: string | null;
  sus_cobre: boolean; caminho_sus: string | null; coleta_em: string | null; coleta_local: string | null; ativo: boolean;
}
interface Aula { id: number; titulo: string; quando: string; profissional: string | null; vagas: number; inscritos: number }
interface ParaAvaliar { id: number; nome: string; avaliada: boolean }
interface Props {
  associacoes: { id: number; nome: string; premium: boolean }[];
  pode_editar: boolean;
  premium: boolean;
  max_vagas: number;
  aviso_descontos: string;
  parceiros?: Parceiro[];
  aulas?: Aula[];
  para_avaliar?: ParaAvaliar[];
}

const brl = (v: number | null) => (v === null ? '—' : v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' }));
const quandoBR = (s: string) => {
  const [d = '', h] = s.split(' ');
  return `${d.split('-').reverse().join('/')}${h ? ` às ${h}` : ''}`;
};

function Erro({ msg }: { msg?: string }) {
  return msg ? <Text size="xs" tone="destructive" role="alert">{msg}</Text> : null;
}

function FormParceiro({ associacoes, atual, onFim }: { associacoes: Props['associacoes']; atual?: Parceiro; onFim: () => void }) {
  const form = useForm({
    associacao_id: associacoes[0]?.id ?? 0,
    parceiro: atual?.parceiro ?? '', exame: atual?.exame ?? '',
    preco_desconto: atual?.preco_desconto !== null && atual?.preco_desconto !== undefined ? String(atual.preco_desconto) : '',
    como_usar: atual?.como_usar ?? '', sus_cobre: atual?.sus_cobre ?? false, caminho_sus: atual?.caminho_sus ?? '',
    coleta_em: atual?.coleta_em ?? '', coleta_local: atual?.coleta_local ?? '', ativo: atual?.ativo ?? true,
  });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.transform((d) => ({
      ...d,
      preco_desconto: d.preco_desconto === '' ? null : Math.round(Number(d.preco_desconto.replace(',', '.')) * 100) / 100,
      coleta_em: d.coleta_em || null, coleta_local: d.coleta_local || null,
    }));
    const op = { preserveScroll: true, onSuccess: onFim };
    if (atual) form.put(`/associacoes/para-o-associado/parceiros/${atual.id}`, op);
    else form.post('/associacoes/para-o-associado/parceiros', op);
  };
  return (
    <form onSubmit={enviar}>
      <Stack gap={3}>
        <Grid gap={3} className="sm:grid-cols-2">
          <Stack gap={1}><Label htmlFor="pe-parceiro">Parceiro</Label><Input id="pe-parceiro" value={form.data.parceiro} onChange={(e) => form.setData('parceiro', e.target.value)} placeholder="Laboratório, clínica" /><Erro msg={form.errors.parceiro} /></Stack>
          <Stack gap={1}><Label htmlFor="pe-exame">Exame</Label><Input id="pe-exame" value={form.data.exame} onChange={(e) => form.setData('exame', e.target.value)} placeholder="Ex.: Hemograma completo" /><Erro msg={form.errors.exame} /></Stack>
          <Stack gap={1}><Label htmlFor="pe-preco">Preço com desconto</Label><Input id="pe-preco" inputMode="decimal" value={form.data.preco_desconto} onChange={(e) => form.setData('preco_desconto', e.target.value)} placeholder="0,00" /><Erro msg={form.errors.preco_desconto} /></Stack>
          <Stack gap={1}><Label htmlFor="pe-uso">Como usar (opcional)</Label><Input id="pe-uso" value={form.data.como_usar} onChange={(e) => form.setData('como_usar', e.target.value)} placeholder="Mostre a Carteira da associação" /></Stack>
          <Stack gap={1}><Label htmlFor="pe-coleta">Coleta em grupo (opcional)</Label><Input id="pe-coleta" type="datetime-local" value={form.data.coleta_em} onChange={(e) => form.setData('coleta_em', e.target.value)} /></Stack>
          <Stack gap={1}><Label htmlFor="pe-local">Local da coleta</Label><Input id="pe-local" value={form.data.coleta_local} onChange={(e) => form.setData('coleta_local', e.target.value)} /><Erro msg={form.errors.coleta_local} /></Stack>
        </Grid>
        <Inline gap={2}>
          <Checkbox id="pe-sus" checked={form.data.sus_cobre} onCheckedChange={(v) => form.setData('sus_cobre', v === true)} />
          <Label htmlFor="pe-sus">O SUS também faz este exame (mostrar o caminho pelo SUS)</Label>
        </Inline>
        {form.data.sus_cobre && (
          <Stack gap={1}><Label htmlFor="pe-cam">Caminho pelo SUS (opcional)</Label><Input id="pe-cam" value={form.data.caminho_sus} onChange={(e) => form.setData('caminho_sus', e.target.value)} placeholder="Ex.: peça na UBS do seu bairro com o pedido do médico" /></Stack>
        )}
        {atual && (
          <Inline gap={2}>
            <Checkbox id="pe-ativo" checked={form.data.ativo} onCheckedChange={(v) => form.setData('ativo', v === true)} />
            <Label htmlFor="pe-ativo">Aparece no app</Label>
          </Inline>
        )}
        <Erro msg={form.errors.associacao_id} />
        <Inline gap={2}>
          <Button type="submit" disabled={form.processing}>{atual ? 'Salvar' : 'Cadastrar parceiro'}</Button>
          <Button type="button" variant="ghost" onClick={onFim}>Cancelar</Button>
        </Inline>
      </Stack>
    </form>
  );
}

function Parceiros({ props }: { props: Props }) {
  const [editando, setEditando] = useState<Parceiro | 'novo' | null>(null);
  const lista = props.parceiros ?? [];
  return (
    <Card className="p-4" data-contract="parceiros">
      <Stack gap={3}>
        <Inline justify="between" gap={2} wrap>
          <Stack gap={0}>
            <Text weight="semibold">Exames com desconto</Text>
            <Text size="xs" tone="muted">{props.aviso_descontos} Sem parceiro ativo, o cartão não aparece no app.</Text>
          </Stack>
          {props.pode_editar && editando === null && <Button variant="outline" onClick={() => setEditando('novo')}>Novo parceiro</Button>}
        </Inline>
        {editando !== null && <FormParceiro associacoes={props.associacoes} atual={editando === 'novo' ? undefined : editando} onFim={() => setEditando(null)} />}
        {lista.length === 0 ? <Text size="sm" tone="muted">Nenhum parceiro cadastrado.</Text> : (
          <ul>
            {lista.map((p) => (
              <li key={p.id} className="border-t border-border py-3" data-parceiro={p.id}>
                <Inline justify="between" gap={2} wrap>
                  <Stack gap={0}>
                    <Text weight="medium">{p.exame} · {p.parceiro}</Text>
                    <Text size="xs" tone="muted">{brl(p.preco_desconto)}{p.sus_cobre ? ' · também pelo SUS' : ''}{p.coleta_em ? ` · coleta em grupo ${quandoBR(p.coleta_em.replace('T', ' '))}` : ''}</Text>
                  </Stack>
                  <Inline gap={2}>
                    {!p.ativo && <Badge variant="neutral">Fora do app</Badge>}
                    {props.pode_editar && <Button variant="ghost" size="sm" onClick={() => setEditando(p)}>Editar</Button>}
                  </Inline>
                </Inline>
              </li>
            ))}
          </ul>
        )}
      </Stack>
    </Card>
  );
}

function Aulas({ props }: { props: Props }) {
  const form = useForm({ associacao_id: props.associacoes.find((a) => a.premium)?.id ?? 0, titulo: '', inicio: '', profissional: '', vagas: String(props.max_vagas) });
  const aval = useForm({ associada: '', avaliada_em: new Date().toISOString().slice(0, 10) });
  const [erroAval, setErroAval] = useState<string | null>(null);
  const marcar = (e: FormEvent) => {
    e.preventDefault();
    form.transform((d) => ({ ...d, vagas: Number(d.vagas) }));
    form.post('/associacoes/para-o-associado/aulas', { preserveScroll: true, onSuccess: () => form.reset('titulo', 'inicio') });
  };
  const avaliar = (e: FormEvent) => {
    e.preventDefault();
    if (!aval.data.associada) return;
    setErroAval(null);
    router.post(`/associacoes/associadas/${aval.data.associada}/aula-avaliacao`, { avaliada_em: aval.data.avaliada_em }, { preserveScroll: true, onError: (er) => setErroAval(primeiroErro(er)) });
  };
  return (
    <Card className="p-4" data-contract="aulas">
      <Stack gap={3}>
        <Stack gap={0}>
          <Text weight="semibold">Aulas em grupo (Premium)</Text>
          <Text size="xs" tone="muted">Até {props.max_vagas} associados por aula. A primeira aula só depois da avaliação. Mensalidade em aberto não tira a vaga. Aqui aparece só quantos se inscreveram.</Text>
        </Stack>
        {props.pode_editar && (
          <form onSubmit={marcar}>
            <Grid gap={3} className="sm:grid-cols-4">
              <Stack gap={1}><Label htmlFor="au-titulo">Aula</Label><Input id="au-titulo" value={form.data.titulo} onChange={(e) => form.setData('titulo', e.target.value)} placeholder="Alongamento" /><Erro msg={form.errors.titulo} /></Stack>
              <Stack gap={1}><Label htmlFor="au-inicio">Quando</Label><Input id="au-inicio" type="datetime-local" value={form.data.inicio} onChange={(e) => form.setData('inicio', e.target.value)} /><Erro msg={form.errors.inicio} /></Stack>
              <Stack gap={1}><Label htmlFor="au-prof">Fisioterapeuta</Label><Input id="au-prof" value={form.data.profissional} onChange={(e) => form.setData('profissional', e.target.value)} /></Stack>
              <Stack gap={1}><Label htmlFor="au-vagas">Vagas</Label><Input id="au-vagas" type="number" min={1} max={props.max_vagas} value={form.data.vagas} onChange={(e) => form.setData('vagas', e.target.value)} /><Erro msg={form.errors.vagas} /></Stack>
            </Grid>
            <Erro msg={form.errors.associacao_id} />
            <Button type="submit" className="mt-3" disabled={form.processing}>Marcar aula</Button>
          </form>
        )}
        <Deferred data="aulas" fallback={<Skeleton className="h-16 w-full" />}>
          {(props.aulas ?? []).length === 0 ? <Text size="sm" tone="muted">Nenhuma aula marcada.</Text> : (
            <ul>
              {(props.aulas ?? []).map((a) => (
                <li key={a.id} className="border-t border-border py-2" data-aula={a.id}>
                  <Inline justify="between" gap={2} wrap>
                    <Text size="sm">{a.titulo} · {quandoBR(a.quando)}{a.profissional ? ` · ${a.profissional}` : ''}</Text>
                    <Badge variant={a.inscritos >= a.vagas ? 'warning' : 'neutral'}>{a.inscritos} de {a.vagas}</Badge>
                  </Inline>
                </li>
              ))}
            </ul>
          )}
        </Deferred>
        {props.pode_editar && (
          <Deferred data="para_avaliar" fallback={<Skeleton className="h-10 w-full" />}>
            <form onSubmit={avaliar} data-contract="avaliacao">
              <Stack gap={2}>
                <Text size="sm" weight="medium">Avaliação feita (libera a primeira aula)</Text>
                <Inline gap={2} wrap>
                  <Select value={aval.data.associada || undefined} onValueChange={(v) => aval.setData('associada', v)}>
                    <SelectTrigger className="min-h-11 w-64" aria-label="Associado avaliado"><SelectValue placeholder="Escolha o associado" /></SelectTrigger>
                    <SelectContent>
                      {(props.para_avaliar ?? []).map((p) => <SafeSelectItem key={p.id} value={String(p.id)}>{p.nome}{p.avaliada ? ' · já avaliado' : ''}</SafeSelectItem>)}
                    </SelectContent>
                  </Select>
                  <Input type="date" aria-label="Data da avaliação" className="w-auto" value={aval.data.avaliada_em} onChange={(e) => aval.setData('avaliada_em', e.target.value)} />
                  <Button type="submit" variant="outline" disabled={!aval.data.associada}>Registrar</Button>
                </Inline>
                <ErroDaAcao mensagem={erroAval} onFechar={() => setErroAval(null)} />
              </Stack>
            </form>
          </Deferred>
        )}
      </Stack>
    </Card>
  );
}

export default function ParaOAssociado(props: Props) {
  return (
    <div data-screen-label="Associação · Para o associado">
      <div data-contract="cabecalho">
        <PageHeader title="Para o associado" subtitle="Exames com desconto e aulas em grupo que aparecem no app" />
      </div>
      <Stack gap={4} className="p-4">
        <Deferred data="parceiros" fallback={<Skeleton className="h-32 w-full" />}>
          <Parceiros props={props} />
        </Deferred>
        {props.premium && <Aulas props={props} />}
      </Stack>
    </div>
  );
}

ParaOAssociado.layout = (page: ReactNode) => <AppShellV2 breadcrumbItems={trilhaAssociacao('Para o associado')}>{page}</AppShellV2>;
