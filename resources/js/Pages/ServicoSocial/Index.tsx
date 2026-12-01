// @memcofre
//   tela: /servico-social
//   module: ServicoSocial
//   stories: US-SS-001, US-SS-003 (UC-SS-00..03)
//   permissao: servicosocial.access · perfis CRESS e desligamento exigem servicosocial.gerir
//
// Serviço social (PT-01 · ADR 0461). Laudos biopsicossociais conjuntos no alcance do usuário (o mesmo
// alcance do LinhaCuidado), os casos do assistente social, o laudo novo e — para o gestor — os perfis
// CRESS e o desligamento com transferência formal do sigiloso (Res. CFESS 556/2009).
// Layout só por primitivos (Stack/Inline/Grid — ADR 0253).
import AppShellV2 from '@/Layouts/AppShellV2';
import { fmtDataHoraBr } from '@/Lib/datetime-br';
import { Deferred, Link, router, useForm } from '@inertiajs/react';
import { useMemo, useState, type FormEvent, type ReactNode } from 'react';
import { FileSignature, Lock, Plus, Search, UserMinus, UserPlus } from 'lucide-react';
import type { ColumnDef } from '@tanstack/react-table';
import DataTable from '@/Components/shared/DataTable';
import { PageHeader } from '@/Components/PageHeader';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { RadioGroup, RadioGroupItem } from '@/Components/ui/radio-group';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Skeleton } from '@/Components/ui/skeleton';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { SITUACOES_LAUDO, VARIANTE_LAUDO, type LinhaLaudo, type Opcao, type PerfilCress, type PlanoResumo, type Profissao } from './_components/tipos';

interface Props {
  perfil: { cress_numero: string; cress_regiao: string; uf: string } | null;
  pode_gerir: boolean;
  aviso_subsidio: string;
  profissoes: Profissao[];
  laudos?: LinhaLaudo[];
  casos?: PlanoResumo[];
  planos?: PlanoResumo[];
  perfis: PerfilCress[];
  usuarios: Opcao[];
}

const CARTAO = 'rounded-lg border border-border bg-card p-4';
const ROTULO = 'text-xs font-semibold uppercase tracking-[0.04em] text-muted-foreground';

const COLUNAS: ColumnDef<LinhaLaudo, unknown>[] = [
  {
    id: 'paciente',
    accessorFn: (l) => l.paciente,
    header: 'Paciente',
    cell: ({ row: { original: l } }) => (
      <>
        <span className="block font-medium">{l.paciente}</span>
        <span className="block text-xs text-muted-foreground">{l.plano}</span>
      </>
    ),
  },
  {
    id: 'situacao',
    accessorFn: (l) => l.situacao,
    header: 'Situação',
    cell: ({ row: { original: l } }) => <Badge variant={VARIANTE_LAUDO[l.situacao] ?? 'neutral'}>{SITUACOES_LAUDO[l.situacao] ?? l.situacao}</Badge>,
  },
  {
    id: 'secoes',
    accessorFn: (l) => l.secoes_assinadas,
    header: 'Seções assinadas',
    meta: { align: 'right' },
    cell: ({ row: { original: l } }) => <span className="font-mono tabular-nums">{l.secoes_assinadas}/{l.secoes_total}</span>,
  },
  { id: 'criado', accessorFn: (l) => l.criado_em ?? '', header: 'Iniciado em', cell: ({ row: { original: l } }) => <span className="font-mono tabular-nums">{fmtDataHoraBr(l.criado_em)}</span> },
];

function Erro({ msg }: { msg?: string }) {
  return msg ? <p className="text-xs text-destructive">{msg}</p> : null;
}

function NovoLaudo({ planos, profissoes, onClose }: { planos: PlanoResumo[]; profissoes: Profissao[]; onClose: () => void }) {
  const form = useForm({ plano_id: '' as number | '', profissoes: profissoes.filter((p) => !p.obrigatoria).map((p) => p.profissao) });
  const alternar = (p: string, marcado: boolean) =>
    form.setData('profissoes', marcado ? [...form.data.profissoes, p] : form.data.profissoes.filter((x) => x !== p));
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post('/servico-social/laudos');
  };

  return (
    <Sheet open onOpenChange={(o) => !o && onClose()}>
      <SheetContent className="overflow-y-auto sm:max-w-lg">
        <SheetHeader>
          <SheetTitle>Novo laudo conjunto</SheetTitle>
          <SheetDescription>Cada profissional da equipe escreve e assina a sua seção. A conclusão é da equipe.</SheetDescription>
        </SheetHeader>
        <Stack gap={4} className="px-4" asChild>
          <form onSubmit={enviar}>
            <Stack gap={2} asChild>
              <fieldset>
                <legend className="text-sm font-medium">Plano de cuidado</legend>
                {planos.length === 0 ? (
                  <p className="text-sm text-muted-foreground">Nenhum plano aberto sem laudo em andamento ao seu alcance.</p>
                ) : (
                  <RadioGroup aria-label="Plano de cuidado" className="max-h-56 overflow-y-auto rounded-lg border border-border p-2"
                    value={form.data.plano_id === '' ? '' : String(form.data.plano_id)} onValueChange={(v) => form.setData('plano_id', Number(v))}>
                    {planos.map((p) => (
                      <Inline key={p.id} gap={2} align="center" className="rounded-md px-2 py-1 text-sm hover:bg-muted" asChild>
                        <label htmlFor={`ss-plano-${p.id}`}>
                          <RadioGroupItem id={`ss-plano-${p.id}`} value={String(p.id)} />
                          {p.paciente} <span className="text-xs text-muted-foreground">· {p.titulo}</span>
                        </label>
                      </Inline>
                    ))}
                  </RadioGroup>
                )}
                <Erro msg={form.errors.plano_id} />
              </fieldset>
            </Stack>
            <Stack gap={2} asChild>
              <fieldset>
                <legend className="text-sm font-medium">Seções</legend>
                {profissoes.map((p) => (
                  <Inline key={p.profissao} gap={2} align="center" className="text-sm" asChild>
                    <label htmlFor={`ss-prof-${p.profissao}`}>
                      <Checkbox id={`ss-prof-${p.profissao}`} disabled={p.obrigatoria}
                        checked={p.obrigatoria || form.data.profissoes.includes(p.profissao)}
                        onCheckedChange={(v) => alternar(p.profissao, v === true)} />
                      {p.rotulo} <span className="text-xs text-muted-foreground">· {p.conselho}{p.obrigatoria ? ' · obrigatória' : ''}</span>
                    </label>
                  </Inline>
                ))}
              </fieldset>
            </Stack>
            <Inline justify="end">
              <Button type="submit" disabled={form.processing || form.data.plano_id === ''}>Iniciar laudo</Button>
            </Inline>
          </form>
        </Stack>
      </SheetContent>
    </Sheet>
  );
}

function Perfis({ perfis, usuarios }: { perfis: PerfilCress[]; usuarios: Opcao[] }) {
  const [desligar, setDesligar] = useState<PerfilCress | null>(null);
  const novo = useForm({ user_id: '', cress_numero: '', cress_regiao: '', uf: '' });
  const saida = useForm({ destino: 'assistente_social', para_user_id: '', motivo: '' });
  const ativos = perfis.filter((p) => p.situacao === 'ativo');
  const registrar = (e: FormEvent) => {
    e.preventDefault();
    novo.post('/servico-social/perfis', { preserveScroll: true, onSuccess: () => novo.reset() });
  };
  const enviarSaida = (e: FormEvent) => {
    e.preventDefault();
    if (desligar) saida.post(`/servico-social/perfis/${desligar.id}/desligamento`, { preserveScroll: true, onSuccess: () => setDesligar(null) });
  };

  return (
    <Stack gap={3} className={CARTAO} data-contract="ss-perfis" aria-labelledby="ss-perfis-titulo" asChild>
      <section>
        <h2 id="ss-perfis-titulo" className={ROTULO}>Perfis CRESS</h2>
        <p className="text-xs text-muted-foreground">Só quem tem perfil ativo abre o sigiloso. Ninguém registra o próprio perfil; o gestor registra sem ler o conteúdo.</p>
        <Stack gap={0} divider asChild>
          <ul>
            {perfis.map((p) => (
              <Inline key={p.id} gap={2} align="center" justify="between" wrap className="py-2" asChild>
                <li>
                  <Stack gap={0}>
                    <span className="text-sm font-medium">{p.nome}</span>
                    <span className="font-mono text-xs tabular-nums text-muted-foreground">{p.cress}</span>
                  </Stack>
                  {p.situacao === 'ativo' ? (
                    <Button size="sm" variant="ghost" onClick={() => setDesligar(p)}><UserMinus className="size-4" aria-hidden="true" /> Desligar</Button>
                  ) : (
                    <Badge variant="neutral">desligado em {fmtDataHoraBr(p.desligado_em)}</Badge>
                  )}
                </li>
              </Inline>
            ))}
          </ul>
        </Stack>
        <Stack gap={2} asChild>
          <form onSubmit={registrar}>
            <Select value={novo.data.user_id} onValueChange={(v) => novo.setData('user_id', v)}>
              <SelectTrigger aria-label="Assistente social"><SelectValue placeholder="Usuário do assistente social" /></SelectTrigger>
              <SelectContent>{usuarios.map((u) => <SelectItem key={u.id} value={String(u.id)}>{u.nome}</SelectItem>)}</SelectContent>
            </Select>
            <Erro msg={novo.errors.user_id} />
            <Grid gap={2} className="grid-cols-[1fr_1fr_64px]">
              <Input aria-label="Número no CRESS" placeholder="Nº CRESS" value={novo.data.cress_numero} onChange={(e) => novo.setData('cress_numero', e.target.value)} />
              <Input aria-label="Região do CRESS" placeholder="12ª Região" value={novo.data.cress_regiao} onChange={(e) => novo.setData('cress_regiao', e.target.value)} />
              <Input aria-label="UF" maxLength={2} placeholder="UF" value={novo.data.uf} onChange={(e) => novo.setData('uf', e.target.value.toUpperCase())} />
            </Grid>
            <Inline justify="end">
              <Button type="submit" size="sm" variant="outline" disabled={novo.processing || novo.data.user_id === ''}><UserPlus className="size-4" aria-hidden="true" /> Registrar perfil</Button>
            </Inline>
          </form>
        </Stack>
        {desligar && (
          <Sheet open onOpenChange={(o) => !o && setDesligar(null)}>
            <SheetContent className="overflow-y-auto sm:max-w-lg">
              <SheetHeader>
                <SheetTitle>Desligar {desligar.nome}</SheetTitle>
                <SheetDescription>Res. CFESS 556/2009: o material sigiloso passa ao assistente social substituto ou fica lacrado para entrega ao CRESS.</SheetDescription>
              </SheetHeader>
              <Stack gap={4} className="px-4" asChild>
                <form onSubmit={enviarSaida}>
                  <RadioGroup aria-label="Destino do sigiloso" value={saida.data.destino} onValueChange={(v) => saida.setData('destino', v)}>
                    <Inline gap={2} align="center" className="text-sm" asChild>
                      <label htmlFor="ss-dest-as"><RadioGroupItem id="ss-dest-as" value="assistente_social" /> Transferir ao assistente social substituto</label>
                    </Inline>
                    <Inline gap={2} align="center" className="text-sm" asChild>
                      <label htmlFor="ss-dest-lacre"><RadioGroupItem id="ss-dest-lacre" value="lacrado" /> Sem substituto: lacrar para o CRESS</label>
                    </Inline>
                  </RadioGroup>
                  {saida.data.destino === 'assistente_social' && (
                    <Stack gap={1}>
                      <Label htmlFor="ss-para">Substituto</Label>
                      <Select value={saida.data.para_user_id} onValueChange={(v) => saida.setData('para_user_id', v)}>
                        <SelectTrigger id="ss-para"><SelectValue placeholder="Assistente social com perfil ativo" /></SelectTrigger>
                        <SelectContent>
                          {ativos.filter((p) => p.id !== desligar.id).map((p) => <SelectItem key={p.user_id} value={String(p.user_id)}>{p.nome}</SelectItem>)}
                        </SelectContent>
                      </Select>
                      <Erro msg={saida.errors.para_user_id} />
                    </Stack>
                  )}
                  <Stack gap={1}>
                    <Label htmlFor="ss-motivo">Motivo</Label>
                    <Input id="ss-motivo" value={saida.data.motivo} onChange={(e) => saida.setData('motivo', e.target.value)} />
                    <Erro msg={saida.errors.motivo} />
                  </Stack>
                  <Inline justify="end">
                    <Button type="submit" disabled={saida.processing}>Registrar desligamento</Button>
                  </Inline>
                </form>
              </Stack>
            </SheetContent>
          </Sheet>
        )}
      </section>
    </Stack>
  );
}

export default function ServicoSocialIndex({ perfil, pode_gerir, aviso_subsidio, profissoes, laudos, casos, planos, perfis, usuarios }: Props) {
  const [q, setQ] = useState('');
  const [novo, setNovo] = useState(false);
  const filtrados = useMemo(
    () => (laudos ?? []).filter((l) => q === '' || `${l.paciente} ${l.plano}`.toLowerCase().includes(q.toLowerCase())),
    [laudos, q],
  );
  const abrirNovo = () => router.reload({ only: ['planos'], onSuccess: () => setNovo(true) });

  return (
    <div data-screen-label="Serviço social">
      <div data-contract="cabecalho">
        <PageHeader
          title="Serviço social"
          subtitle="Laudo biopsicossocial conjunto: cada profissão assina a sua seção com ICP-Brasil"
          actions={<Button onClick={abrirNovo}><Plus className="size-4" aria-hidden="true" /> Novo laudo</Button>}
        />
      </div>
      <Grid gap={4} className="p-4 lg:grid-cols-[1fr_340px]">
        <Stack gap={4}>
          <p className="rounded-lg border border-border bg-muted p-3 text-sm text-muted-foreground">
            {aviso_subsidio} O laudo SES-SC do Fisio continua disponível na ficha do paciente; o laudo conjunto é o caminho preferido.
          </p>
          <div data-contract="filtros">
            <Inline gap={2} align="center" className="max-w-md" role="search">
              <Search className="size-4 text-muted-foreground" aria-hidden="true" />
              <Input aria-label="Filtrar laudos" placeholder="Paciente ou plano" value={q} onChange={(e) => setQ(e.target.value)} />
            </Inline>
          </div>
          <div data-contract="lista">
            <Deferred data="laudos" fallback={<Skeleton className="h-40 w-full" />}>
              <DataTable<LinhaLaudo>
                columns={COLUNAS}
                data={filtrados}
                caption="Laudos biopsicossociais conjuntos"
                rowKey={(l) => l.id}
                onRowClick={(l) => router.visit(`/servico-social/laudos/${l.id}`)}
                emptyMessage={q ? `Nenhum laudo com "${q}".` : 'Nenhum laudo conjunto ao seu alcance ainda.'}
              />
            </Deferred>
          </div>
        </Stack>
        <Stack gap={4}>
          <Stack gap={2} className={CARTAO} data-contract="ss-perfil" aria-labelledby="ss-perfil-titulo" asChild>
            <section>
              <h2 id="ss-perfil-titulo" className={ROTULO}>Meu perfil CRESS</h2>
              {perfil ? (
                <span className="font-mono text-sm tabular-nums">CRESS {perfil.cress_numero} · {perfil.cress_regiao}/{perfil.uf}</span>
              ) : (
                <p className="text-sm text-muted-foreground">Sem perfil CRESS. O compartimento sigiloso é só de assistentes sociais.</p>
              )}
              {perfil && (
                <Deferred data="casos" fallback={<Skeleton className="h-16 w-full" />}>
                  <Stack gap={1} asChild>
                    <ul>
                      {(casos ?? []).map((c) => (
                        <li key={c.id}>
                          <Link href={`/servico-social/casos/${c.id}`} className="inline-flex items-center gap-1 text-sm text-primary hover:underline">
                            <Lock className="size-3" aria-hidden="true" /> {c.paciente}
                          </Link>
                        </li>
                      ))}
                      {(casos ?? []).length === 0 && <li className="text-sm text-muted-foreground">Você ainda não está como assistente social em nenhum plano.</li>}
                    </ul>
                  </Stack>
                </Deferred>
              )}
            </section>
          </Stack>
          {pode_gerir && <Perfis perfis={perfis} usuarios={usuarios} />}
          <Inline gap={1} align="center" className="text-xs text-muted-foreground">
            <FileSignature className="size-3" aria-hidden="true" /> Assinatura com certificado ICP-Brasil (arquivo .p7s).
          </Inline>
        </Stack>
      </Grid>
      {novo && <NovoLaudo planos={planos ?? []} profissoes={profissoes} onClose={() => setNovo(false)} />}
    </div>
  );
}

ServicoSocialIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
