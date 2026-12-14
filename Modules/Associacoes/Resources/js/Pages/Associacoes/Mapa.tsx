// @memcofre
//   tela: /associacoes/mapa
//   module: Associacoes
//   stories: US-ASSOC-015 · US-ASSOC-030 · ADR 0477 (UC-MAPA-01..05)
//   permissao: superadmin (empresa da plataforma)
//
// Plataforma · Entidades (canvas PlatEntidades, ADR 0477). As entidades do levantamento nacional com a
// PRIORIDADE de contato (PrioridadeDaEntidade: região, CNPJ e tempo, liderança, resposta, homens,
// verificação), nível da pesquisa e alcance pelo MROSC. Fora da fila (não-associação, núcleo,
// federação, já na plataforma, descartada) fica no fim, sem posição. Liderança e contatos são
// internos: só o administrador da plataforma vê. As tarefas da plataforma seguem na segunda aba.
import { useMemo, useState, type FormEvent, type ReactNode } from 'react';
import { Link, router, useForm } from '@inertiajs/react';
import { Plus, Scale, Search } from 'lucide-react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import { Grid, Inline, Stack, Text } from '@/Components/layout';
import EmptyState from '@/Components/shared/EmptyState';
import KpiCard from '@/Components/shared/KpiCard';
import ModuleTabs from '@/Components/shared/ModuleTabs';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Popover, PopoverContent, PopoverTrigger } from '@/Components/ui/popover';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Segmented } from '@/Components/ui/segmented';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/Components/ui/tooltip';
import { dataBR, ondeFica, rotuloContato, rotuloNivel, varianteContato, type EntidadeLinha } from './_components/entidades';

interface Tarefa { id: number; destino: string | null; titulo: string; detalhe: string | null; feito: boolean }
interface Props {
  entidades: EntidadeLinha[];
  tarefas: Tarefa[];
  pesos: Record<string, number>;
  motivos: Record<string, string>;
  aba: 'entidades' | 'tarefas';
  podeEditar: boolean;
}

const POR_PAGINA = 25;
const ROTULO_PESO: Record<string, string> = {
  sc: 'Santa Catarina', sul: 'Paraná ou Rio Grande do Sul', cnpj: 'Tem CNPJ', cnpj_1ano: 'CNPJ com 1 ano ou mais',
  cnpj_3anos: 'CNPJ com 3 anos ou mais', lider: 'Liderança conhecida', respondeu: 'Já respondeu ao contato',
  enviada: 'Mensagem enviada (sem resposta)', homens: 'Tem grupo de homens', verificada: 'Dados verificados',
};
type Filtro = 'todas' | 'candidatas' | 'responderam' | 'sem_pesquisa';

function Importar() {
  const form = useForm<{ arquivo: File | null }>({ arquivo: null });
  return (
    <Inline asChild gap={2} wrap><form onSubmit={(e) => { e.preventDefault(); form.post('/associacoes/mapa/importar', { forceFormData: true, preserveScroll: true }); }}>
      <Input id="importar-gerente" type="file" accept="application/json,.json" className="sr-only" onChange={(e) => form.setData('arquivo', e.target.files?.[0] ?? null)} />
      <Button asChild variant="ghost"><label htmlFor="importar-gerente" className="max-w-56 cursor-pointer truncate">{form.data.arquivo?.name ?? 'Escolher o .json do Gerente'}</label></Button>
      <Button type="submit" variant="outline" disabled={!form.data.arquivo || form.processing}>Importar do Gerente</Button>
      {form.errors.arquivo && <span className="text-xs text-destructive" role="alert">{form.errors.arquivo}</span>}
    </form></Inline>
  );
}

function Pesos({ pesos }: { pesos: Record<string, number> }) {
  return (
    <Popover>
      <PopoverTrigger asChild><Button variant="ghost"><Scale className="size-4" aria-hidden="true" /> Pesos da prioridade</Button></PopoverTrigger>
      <PopoverContent className="w-80">
        <Stack gap={2}>
          <Text size="sm" weight="semibold">Como a prioridade é contada</Text>
          <Stack gap={0} divider>
            {Object.entries(pesos).map(([k, v]) => (
              <Inline key={k} justify="between" className="py-1.5"><Text size="sm">{ROTULO_PESO[k] ?? k}</Text><Text size="sm" weight="semibold" numeric="tabular">+{v}</Text></Inline>
            ))}
          </Stack>
          <Text size="xs" tone="muted">Fora da fila: não-associação, núcleo, federação, já na plataforma, CNPJ inativo, descartada e "não contatar". Pesos fixados na ADR 0477.</Text>
        </Stack>
      </PopoverContent>
    </Popover>
  );
}

function NovaEntidade({ onClose }: { onClose: () => void }) {
  const form = useForm({ nome: '', sigla: '', uf: '', cidade: '', cnpj: '', abertura: '', lider: '' });
  const enviar = (e: FormEvent) => { e.preventDefault(); form.post('/associacoes/mapa', { onSuccess: onClose }); };
  const campo = (k: keyof typeof form.data, rotulo: string, extra?: { placeholder?: string; maxLength?: number }) => (
    <Stack gap={1}>
      <Label htmlFor={`nova-${k}`}>{rotulo}</Label>
      <Input id={`nova-${k}`} value={form.data[k]} onChange={(ev) => form.setData(k, ev.target.value)} {...extra} />
      {form.errors[k] && <Text size="xs" tone="destructive">{form.errors[k]}</Text>}
    </Stack>
  );
  return (
    <Sheet open onOpenChange={(aberto) => !aberto && onClose()}>
      <SheetContent className="w-full sm:max-w-md">
        <form onSubmit={enviar}>
          <Stack gap={4}>
            <SheetHeader>
              <SheetTitle>Nova entidade</SheetTitle>
              <SheetDescription>Para a associação que não veio no levantamento. O resto completa na ficha.</SheetDescription>
            </SheetHeader>
            <Stack gap={3} className="mx-4">
              {campo('nome', 'Nome')}
              <Grid cols={2} gap={3}>{campo('sigla', 'Sigla')}{campo('uf', 'UF', { maxLength: 2, placeholder: 'SC' })}</Grid>
              {campo('cidade', 'Cidade')}
              <Grid cols={2} gap={3}>{campo('cnpj', 'CNPJ')}{campo('abertura', 'Abertura do CNPJ', { placeholder: 'AAAA-MM-DD' })}</Grid>
              {campo('lider', 'Liderança')}
            </Stack>
            <SheetFooter><Button type="submit" disabled={form.processing || !form.data.nome.trim()}>Cadastrar</Button></SheetFooter>
          </Stack>
        </form>
      </SheetContent>
    </Sheet>
  );
}

function Entidades({ entidades, motivos }: { entidades: EntidadeLinha[]; motivos: Record<string, string> }) {
  const [filtro, setFiltro] = useState<Filtro>('candidatas');
  const [uf, setUf] = useState('todas');
  const [nivel, setNivel] = useState('todos');
  const [ordem, setOrdem] = useState('prio');
  const [busca, setBusca] = useState('');
  const [pagina, setPagina] = useState(0);

  const candidatas = entidades.filter((e) => e.prioridade.na_fila);
  const kpis = {
    todas: entidades.length,
    estados: new Set(entidades.map((e) => e.uf).filter(Boolean)).size,
    candidatas: candidatas.length,
    responderam: candidatas.filter((e) => e.contato === 'respondeu').length,
    sem_pesquisa: candidatas.filter((e) => e.nivel === null).length,
  };
  const ufs = useMemo(() => Array.from(new Set(entidades.map((e) => e.uf ?? '—'))).sort(), [entidades]);

  const lista = useMemo(() => {
    const q = busca.trim().toLowerCase();
    const filtradas = entidades.filter((e) => {
      if (filtro === 'candidatas' && !e.prioridade.na_fila) return false;
      if (filtro === 'responderam' && !(e.prioridade.na_fila && e.contato === 'respondeu')) return false;
      if (filtro === 'sem_pesquisa' && !(e.prioridade.na_fila && e.nivel === null)) return false;
      if (uf !== 'todas' && (e.uf ?? '—') !== uf) return false;
      if (nivel === 'avaliar' && e.nivel !== null) return false;
      if (!['todos', 'avaliar'].includes(nivel) && String(e.nivel) !== nivel) return false;
      return q === '' || [e.nome, e.sigla, e.cidade, e.cnpj, e.lider].join(' ').toLowerCase().includes(q);
    });
    if (ordem === 'uf') return [...filtradas].sort((a, b) => (a.uf ?? 'ZZ').localeCompare(b.uf ?? 'ZZ') || b.prioridade.pontos - a.prioridade.pontos);
    if (ordem === 'contato') return [...filtradas].sort((a, b) => (b.ultimo_contato ?? '').localeCompare(a.ultimo_contato ?? ''));
    return filtradas;
  }, [entidades, filtro, uf, nivel, ordem, busca]);
  const paginas = Math.max(1, Math.ceil(lista.length / POR_PAGINA));
  const pag = Math.min(pagina, paginas - 1);
  const visiveis = lista.slice(pag * POR_PAGINA, (pag + 1) * POR_PAGINA);

  const kpi = (chave: Filtro, children: ReactNode) => (
    <button type="button" className="text-left" aria-pressed={filtro === chave} onClick={() => { setFiltro(chave); setPagina(0); }}>{children}</button>
  );

  return (
    <Stack gap={4}>
      <Grid fit="sm" gap={3} data-contract="kpis">
        {kpi('todas', <KpiCard label="Entidades mapeadas" value={kpis.todas} description={`${kpis.estados} estados`} icon="map-pin" selected={filtro === 'todas'} />)}
        {kpi('candidatas', <KpiCard label="Candidatas" value={kpis.candidatas} description="associações ativas fora da plataforma" icon="filter" tone="info" selected={filtro === 'candidatas'} />)}
        {kpi('responderam', <KpiCard label="Já responderam" value={kpis.responderam} description="retomar esta semana" icon="message-square" tone="success" selected={filtro === 'responderam'} />)}
        {kpi('sem_pesquisa', <KpiCard label="Sem pesquisa" value={kpis.sem_pesquisa} description="nível a avaliar" icon="list-checks" tone="warning" selected={filtro === 'sem_pesquisa'} />)}
      </Grid>
      <Inline gap={3} wrap align="end" data-contract="filtros">
        <div className="relative w-full sm:w-96">
          <Search className="pointer-events-none absolute left-2.5 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
          <Input className="cw-input-icon-left" type="search" aria-label="Buscar entidade, cidade ou liderança" placeholder="Buscar entidade, cidade ou liderança" value={busca} onChange={(e) => { setBusca(e.target.value); setPagina(0); }} />
        </div>
        <div className="w-full sm:w-44"><Select value={uf} onValueChange={(v) => { setUf(v); setPagina(0); }}>
          <SelectTrigger aria-label="Estado"><SelectValue /></SelectTrigger>
          <SelectContent>
            <SafeSelectItem value="todas">Todos os estados</SafeSelectItem>
            {ufs.map((u) => <SafeSelectItem key={u} value={u}>{u} · {entidades.filter((e) => (e.uf ?? '—') === u).length}</SafeSelectItem>)}
          </SelectContent>
        </Select></div>
        <div className="w-full sm:w-52"><Select value={nivel} onValueChange={(v) => { setNivel(v); setPagina(0); }}>
          <SelectTrigger aria-label="Nível"><SelectValue /></SelectTrigger>
          <SelectContent>
            <SafeSelectItem value="todos">Todos os níveis</SafeSelectItem>
            <SafeSelectItem value="avaliar">A avaliar</SafeSelectItem>
            {[0, 1, 2, 3].map((n) => <SafeSelectItem key={n} value={String(n)}>{rotuloNivel(n)}</SafeSelectItem>)}
          </SelectContent>
        </Select></div>
        <Segmented value={ordem} onValueChange={setOrdem} options={[
          { value: 'prio', label: 'Prioridade' }, { value: 'uf', label: 'Estado' }, { value: 'contato', label: 'Último contato' },
        ]} />
      </Inline>
      <Card className="p-0" data-contract="lista">
        {visiveis.length === 0 ? (
          <EmptyState icon="search-x" variant="search" title="Nenhuma entidade" description={entidades.length === 0 ? 'Importe o export do Gerente ou rode a importação da pesquisa.' : 'Ajuste a busca ou os filtros.'} />
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-sm">
              <caption className="sr-only">Entidades mapeadas, por prioridade de contato</caption>
              <thead className="border-b border-border text-left text-xs text-muted-foreground">
                <tr>
                  <th scope="col" className="w-28 p-3 font-medium">Prioridade</th>
                  <th scope="col" className="p-3 font-medium">Entidade</th>
                  <th scope="col" className="w-44 p-3 font-medium">Onde</th>
                  <th scope="col" className="w-40 p-3 font-medium">Nível</th>
                  <th scope="col" className="w-44 p-3 font-medium">Alcance MROSC</th>
                  <th scope="col" className="w-40 p-3 font-medium">Contato</th>
                </tr>
              </thead>
              <tbody>
                {visiveis.map((e) => (
                  <tr key={e.id} className="cursor-pointer border-b border-border align-top hover:bg-muted/40" onClick={() => router.visit(`/associacoes/mapa/${e.id}`)}>
                    <td className="p-3">
                      <TooltipProvider delayDuration={150}><Tooltip>
                        <TooltipTrigger asChild>
                          {/* Focável: a conta da prioridade abre também pelo teclado, não só no mouse. */}
                          <button type="button" className="rounded-md text-left focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring" onClick={(ev) => ev.stopPropagation()}>
                            {e.prioridade.na_fila
                              ? <Badge variant={e.prioridade.pontos >= 9 ? 'success' : 'info'}>{e.prioridade.pontos} pontos</Badge>
                              : <Badge variant="neutral">{motivos[e.prioridade.motivo ?? ''] ?? 'fora da fila'}</Badge>}
                          </button>
                        </TooltipTrigger>
                        <TooltipContent>
                          {e.posicao ? `${e.posicao}º da fila · ` : ''}{e.prioridade.itens.filter((i) => i.v > 0).map((i) => `${i.t} +${i.v}`).join(' · ') || 'sem pontos'}
                        </TooltipContent>
                      </Tooltip></TooltipProvider>
                    </td>
                    <td className="p-3">
                      <Stack gap={0}>
                        <Link href={`/associacoes/mapa/${e.id}`} className="font-medium hover:underline" onClick={(ev) => ev.stopPropagation()}>{e.sigla || e.nome}</Link>
                        <Text size="xs" tone="muted">{e.lider ? `Liderança: ${e.lider}` : e.sigla ? e.nome : 'Liderança a descobrir'}</Text>
                      </Stack>
                    </td>
                    <td className="p-3 whitespace-nowrap">{ondeFica(e)}</td>
                    <td className="p-3"><Badge variant={e.nivel === null ? 'neutral' : 'info'}>{e.nivel === null ? 'A avaliar' : rotuloNivel(e.nivel)}</Badge></td>
                    {/* Sem data de abertura do CNPJ não se sabe o alcance: não é "ainda não" (AlcanceMrosc). */}
                    <td className="p-3">{e.alcance ?? <Text as="span" size="sm" tone="muted">{e.sem_abertura ? 'sem data de abertura' : 'ainda não'}</Text>}</td>
                    <td className="p-3">
                      <Stack gap={0}>
                        <span><Badge variant={varianteContato(e.contato)}>{e.cliente ? 'cliente' : rotuloContato(e.contato)}</Badge></span>
                        {e.ultimo_contato && <Text size="xs" tone="muted">{dataBR(e.ultimo_contato)}</Text>}
                      </Stack>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
        {paginas > 1 && (
          <Inline justify="between" className="border-t border-border p-3">
            <Text size="xs" tone="muted" role="status" aria-live="polite">{lista.length} entidades · página {pag + 1} de {paginas}</Text>
            <Inline gap={2} asChild><nav aria-label="Páginas da lista de entidades">
              <Button variant="ghost" size="sm" aria-label="Página anterior" disabled={pag === 0} onClick={() => setPagina(pag - 1)}>Anterior</Button>
              <Button variant="ghost" size="sm" aria-label="Próxima página" disabled={pag >= paginas - 1} onClick={() => setPagina(pag + 1)}>Próxima</Button>
            </nav></Inline>
          </Inline>
        )}
      </Card>
      <Text size="xs" tone="muted">Prioridade = região + CNPJ e tempo de CNPJ + liderança conhecida + resposta ao contato + grupo de homens + dados verificados. Passe o mouse ou o foco do teclado (Tab) na pontuação para ver a conta.</Text>
    </Stack>
  );
}

function Tarefas({ tarefas, podeEditar }: { tarefas: Tarefa[]; podeEditar: boolean }) {
  const abertas = tarefas.filter((t) => !t.feito);
  const feitas = tarefas.filter((t) => t.feito);
  const grupos = Array.from(new Set(abertas.map((t) => t.destino ?? 'Outras')));
  const marcar = (t: Tarefa, feito: boolean) => router.post(`/associacoes/tarefas/${t.id}`, { feito }, { preserveScroll: true, preserveState: true });
  const Linha = ({ t }: { t: Tarefa }) => (
    <Inline asChild gap={3} align="start" className="py-2"><li>
      <Checkbox checked={t.feito} disabled={!podeEditar} onCheckedChange={(v) => marcar(t, v === true)} className="mt-0.5" aria-label={t.titulo} />
      <Stack gap={0}>
        <span className={t.feito ? 'text-muted-foreground line-through' : 'font-medium'}>{t.titulo}</span>
        {t.detalhe && <span className="text-xs text-muted-foreground">{t.detalhe}</span>}
      </Stack>
    </li></Inline>
  );
  return (
    <Stack gap={6}>
      {grupos.map((g) => (
        <Card key={g}>
          <CardHeader><CardTitle>{g} <span className="text-sm font-normal text-muted-foreground">· {abertas.filter((t) => (t.destino ?? 'Outras') === g).length}</span></CardTitle></CardHeader>
          <CardContent><ul className="divide-y divide-border">{abertas.filter((t) => (t.destino ?? 'Outras') === g).map((t) => <Linha key={t.id} t={t} />)}</ul></CardContent>
        </Card>
      ))}
      {feitas.length > 0 && (
        <details className="rounded-lg border border-border px-5 py-3">
          <summary className="cursor-pointer text-sm font-medium">Concluídas (arquivo) · {feitas.length}</summary>
          <ul className="mt-2 divide-y divide-border">{feitas.map((t) => <Linha key={t.id} t={t} />)}</ul>
        </details>
      )}
      {tarefas.length === 0 && <p className="text-sm text-muted-foreground">Nenhuma tarefa. Importe o export do Gerente.</p>}
    </Stack>
  );
}

export default function Mapa({ entidades, tarefas, pesos, motivos, aba: abaInicial, podeEditar }: Props) {
  const [aba, setAba] = useState<string>(abaInicial);
  const [nova, setNova] = useState(false);
  const candidatas = entidades.filter((e) => e.prioridade.na_fila);
  const abertas = tarefas.filter((t) => !t.feito).length;
  return (
    <div data-screen-label="Plataforma · Entidades">
      <div data-contract="cabecalho">
        <PageHeader
          title="Entidades"
          subtitle={`Plataforma · só o administrador vê · ${candidatas.length} candidatas · ${candidatas.filter((e) => e.contato === 'respondeu').length} responderam · ${abertas} tarefas abertas`}
          actions={
            <Inline gap={2} wrap>
              <Pesos pesos={pesos} />
              {podeEditar && <Button onClick={() => setNova(true)}><Plus className="size-4" aria-hidden="true" /> Nova entidade</Button>}
            </Inline>
          }
          below={<div className="px-6 pt-3"><ModuleTabs modulo={['Associação', 'Associações']} active="mapa" /></div>}
        />
      </div>
      <Stack gap={4} className="p-3 sm:p-4">
        <Inline justify="between" gap={3} wrap>
          <Segmented value={aba} onValueChange={setAba} options={[
            { value: 'entidades', label: `Entidades · ${entidades.length}` },
            { value: 'tarefas', label: `Tarefas · ${abertas}` },
          ]} />
          {podeEditar && <Importar />}
        </Inline>
        {aba === 'entidades' ? <Entidades entidades={entidades} motivos={motivos} /> : <Tarefas tarefas={tarefas} podeEditar={podeEditar} />}
      </Stack>
      {nova && <NovaEntidade onClose={() => setNova(false)} />}
    </div>
  );
}

Mapa.layout = (page: ReactNode) => <AppShellV2 breadcrumbItems={[{ label: 'Plataforma', href: '/associacoes/plataforma' }, { label: 'Entidades' }]}>{page}</AppShellV2>;
