// @memcofre
//   tela: /captacao/editais
//   module: Captacao
//   stories: US-CAPT-013 (UC-EDITAI-00..05)
//   permissao: superadmin (tela da plataforma, ADR 0504 onda 3)
//
// Catálogo comum de editais (PT-01 Lista). A equipe da plataforma confere a fila que o robô
// (`captacao:editais-ler`) montou lendo páginas oficiais, publica ou recusa cada edital e mantém a
// lista de páginas que o robô lê. Nada aqui é dado de uma empresa: as empresas veem o publicado.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, router, useForm } from '@inertiajs/react';
import { useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { ExternalLink, Globe, Plus, Search } from 'lucide-react';
import type { ColumnDef } from '@tanstack/react-table';
import DataTable from '@/Components/shared/DataTable';
import CaptacaoHeader from './_components/CaptacaoHeader';
import { trilhaCaptacao } from './_components/trilhaCaptacao';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { FormGrid, FormSection } from '@/Components/ui/form-section';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { NumericInputPtBR } from '@/Components/ui/numeric-input-ptbr';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { Skeleton } from '@/Components/ui/skeleton';
import { Switch } from '@/Components/ui/switch';
import { Textarea } from '@/Components/ui/textarea';

type Situacao = 'pendente' | 'publicado' | 'recusado';
interface Edital {
  id: number;
  origem: 'robo' | 'manual';
  situacao: Situacao;
  titulo: string;
  orgao: string | null;
  numero_edital: string | null;
  inscricao_de: string | null;
  inscricao_ate: string | null;
  link: string | null;
  areas: string[];
  abrangencia: string | null;
  valor_maximo: number | null;
  resumo: string | null;
  pagina: { nome: string; url: string } | null;
  revisado_em: string | null;
}
interface Pagina {
  id: number;
  nome: string;
  url: string;
  ativa: boolean;
  lida_em: string | null;
  ultimo_erro: string | null;
  editais: number;
}
interface Props {
  filtros: { q: string; situacao: Situacao };
  robo_ligado: boolean;
  contagem?: Record<Situacao, number>;
  editais?: Edital[];
  paginas?: Pagina[];
}

const ROTULO_SITUACAO: Record<Situacao, string> = { pendente: 'Para conferir', publicado: 'Publicados', recusado: 'Recusados' };
const dataBr = (d: string | null) => (d ? d.slice(0, 10).split('-').reverse().join('/') : '—');
const dataHoraBr = (d: string | null) => (d ? new Date(d).toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' }) : 'Ainda não lida');
const moeda = (v: number | null) => (v == null ? '—' : v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' }));
const Erro = ({ msg }: { msg?: string }) => (msg ? <p className="text-xs text-destructive">{msg}</p> : null);

function colunas(onConferir: (e: Edital) => void): ColumnDef<Edital, unknown>[] {
  return [
    {
      id: 'titulo',
      accessorFn: (e) => e.titulo,
      header: 'Edital',
      cell: ({ row: { original: e } }) => (
        <div className="flex flex-col">
          <span className="font-medium">{e.titulo}</span>
          <span className="text-xs text-muted-foreground">{[e.orgao, e.numero_edital].filter(Boolean).join(' · ') || '—'}</span>
        </div>
      ),
    },
    {
      id: 'inscricao_ate',
      accessorFn: (e) => e.inscricao_ate ?? '',
      header: 'Inscrição até',
      cell: ({ row: { original: e } }) => <span className="tabular-nums">{dataBr(e.inscricao_ate)}</span>,
    },
    {
      id: 'valor_maximo',
      accessorFn: (e) => e.valor_maximo ?? 0,
      header: 'Valor por projeto',
      cell: ({ row: { original: e } }) => <span className="tabular-nums">{moeda(e.valor_maximo)}</span>,
    },
    {
      id: 'origem',
      accessorFn: (e) => e.pagina?.nome ?? 'Digitado',
      header: 'De onde veio',
      cell: ({ row: { original: e } }) => (
        <div className="flex flex-col gap-0.5 text-xs">
          <Badge variant="outline">{e.origem === 'robo' ? 'Robô' : 'Digitado'}</Badge>
          {e.pagina && <span className="text-muted-foreground">{e.pagina.nome}</span>}
        </div>
      ),
    },
    {
      id: 'link',
      header: 'Edital oficial',
      enableSorting: false,
      cell: ({ row: { original: e } }) =>
        e.link ? (
          <a href={e.link} target="_blank" rel="noopener noreferrer" className="inline-flex items-center gap-1 text-primary underline-offset-4 hover:underline">
            Abrir <ExternalLink className="size-3" aria-hidden="true" />
          </a>
        ) : (
          <span className="text-muted-foreground">Sem link</span>
        ),
    },
    {
      id: 'acoes',
      header: '',
      enableSorting: false,
      cell: ({ row: { original: e } }) => (
        <Button variant="ghost" size="sm" onClick={() => onConferir(e)}>
          {e.situacao === 'pendente' ? 'Conferir' : 'Editar'}
        </Button>
      ),
    },
  ];
}

/** Conferir um edital da fila (ou digitar um novo): corrige o que a Jana leu e decide a situação. */
function FormEdital({ edital, onClose }: { edital: Edital | null; onClose: () => void }) {
  const form = useForm({
    titulo: edital?.titulo ?? '',
    orgao: edital?.orgao ?? '',
    numero_edital: edital?.numero_edital ?? '',
    inscricao_de: edital?.inscricao_de ?? '',
    inscricao_ate: edital?.inscricao_ate ?? '',
    link: edital?.link ?? '',
    areas: (edital?.areas ?? []).join(', '),
    abrangencia: edital?.abrangencia ?? '',
    valor_maximo: edital?.valor_maximo ?? 0,
    resumo: edital?.resumo ?? '',
    situacao: (edital?.situacao ?? 'publicado') as Situacao,
  });
  const vazio = (s: string) => s.trim() || null;
  const enviar = (situacao: Situacao) => (e?: FormEvent) => {
    e?.preventDefault();
    form.transform((d) => ({
      ...d,
      situacao,
      orgao: vazio(d.orgao),
      numero_edital: vazio(d.numero_edital),
      inscricao_de: d.inscricao_de || null,
      inscricao_ate: d.inscricao_ate || null,
      link: vazio(d.link),
      areas: d.areas.split(',').map((a) => a.trim()).filter(Boolean),
      abrangencia: vazio(d.abrangencia),
      valor_maximo: d.valor_maximo > 0 ? Math.round(d.valor_maximo * 100) / 100 : null,
      resumo: vazio(d.resumo),
    }));
    if (edital) form.put(`/captacao/editais/${edital.id}`, { preserveScroll: true, onSuccess: onClose });
    else form.post('/captacao/editais', { preserveScroll: true, onSuccess: onClose });
  };
  const falta = !form.data.titulo.trim() ? 'Informe o título do edital.' : null;

  return (
    <Sheet open onOpenChange={(aberto) => !aberto && onClose()}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-lg">
        <form onSubmit={enviar('publicado')} className="flex flex-col gap-4">
          <SheetHeader>
            <SheetTitle>{edital ? 'Conferir edital' : 'Novo edital no catálogo'}</SheetTitle>
            <SheetDescription>
              {edital?.origem === 'robo'
                ? 'A Jana leu estes dados na página oficial. Abra o edital, corrija o que estiver diferente e publique.'
                : 'Edital digitado pela equipe entra publicado.'}
            </SheetDescription>
          </SheetHeader>
          <div className="mx-4 flex flex-col gap-4">
            {edital?.pagina && (
              <p className="text-sm text-muted-foreground">
                Lido em <a href={edital.pagina.url} target="_blank" rel="noopener noreferrer" className="text-primary underline-offset-4 hover:underline">{edital.pagina.nome}</a>
              </p>
            )}
            <FormSection title="Identificação">
              <div className="flex flex-col gap-1.5">
                <Label htmlFor="capt-ed-titulo">Título</Label>
                <Input id="capt-ed-titulo" autoComplete="off" value={form.data.titulo} onChange={(e) => form.setData('titulo', e.target.value)} />
                <Erro msg={form.errors.titulo} />
              </div>
              <FormGrid>
                <div className="flex flex-col gap-1.5">
                  <Label htmlFor="capt-ed-orgao">Órgão</Label>
                  <Input id="capt-ed-orgao" autoComplete="off" value={form.data.orgao} onChange={(e) => form.setData('orgao', e.target.value)} />
                  <Erro msg={form.errors.orgao} />
                </div>
                <div className="flex flex-col gap-1.5">
                  <Label htmlFor="capt-ed-numero">Nº do edital</Label>
                  <Input id="capt-ed-numero" autoComplete="off" value={form.data.numero_edital} onChange={(e) => form.setData('numero_edital', e.target.value)} />
                  <Erro msg={form.errors.numero_edital} />
                </div>
              </FormGrid>
              <div className="flex flex-col gap-1.5">
                <Label htmlFor="capt-ed-link">Link do edital oficial</Label>
                <Input id="capt-ed-link" type="url" autoComplete="off" placeholder="https://" value={form.data.link} onChange={(e) => form.setData('link', e.target.value)} />
                <Erro msg={form.errors.link} />
              </div>
            </FormSection>
            <FormSection title="Prazo, valor e público">
              <FormGrid>
                <div className="flex flex-col gap-1.5">
                  <Label htmlFor="capt-ed-de">Inscrição de</Label>
                  <Input id="capt-ed-de" type="date" value={form.data.inscricao_de} onChange={(e) => form.setData('inscricao_de', e.target.value)} />
                  <Erro msg={form.errors.inscricao_de} />
                </div>
                <div className="flex flex-col gap-1.5">
                  <Label htmlFor="capt-ed-ate">Inscrição até</Label>
                  <Input id="capt-ed-ate" type="date" value={form.data.inscricao_ate} onChange={(e) => form.setData('inscricao_ate', e.target.value)} />
                  <Erro msg={form.errors.inscricao_ate} />
                </div>
                <div className="flex flex-col gap-1.5">
                  <Label htmlFor="capt-ed-valor">Valor máximo por projeto</Label>
                  <NumericInputPtBR id="capt-ed-valor" value={form.data.valor_maximo} onChange={(n) => form.setData('valor_maximo', n)} />
                  <Erro msg={form.errors.valor_maximo} />
                </div>
                <div className="flex flex-col gap-1.5">
                  <Label htmlFor="capt-ed-abrangencia">Abrangência</Label>
                  <Input id="capt-ed-abrangencia" autoComplete="off" placeholder="Nacional, SC, município" value={form.data.abrangencia} onChange={(e) => form.setData('abrangencia', e.target.value)} />
                  <Erro msg={form.errors.abrangencia} />
                </div>
              </FormGrid>
              <div className="flex flex-col gap-1.5">
                <Label htmlFor="capt-ed-areas">Áreas (separe por vírgula)</Label>
                <Input id="capt-ed-areas" autoComplete="off" placeholder="saúde, assistência social, cultura" value={form.data.areas} onChange={(e) => form.setData('areas', e.target.value)} />
                <Erro msg={form.errors.areas} />
              </div>
              <div className="flex flex-col gap-1.5">
                <Label htmlFor="capt-ed-resumo">Resumo</Label>
                <Textarea id="capt-ed-resumo" rows={3} value={form.data.resumo} onChange={(e) => form.setData('resumo', e.target.value)} />
                <Erro msg={form.errors.resumo} />
              </div>
            </FormSection>
          </div>
          <SheetFooter className="flex-col items-stretch gap-2">
            {falta && <p id="capt-ed-falta" className="text-sm text-muted-foreground">{falta}</p>}
            <Button type="submit" disabled={form.processing || falta !== null} aria-describedby={falta ? 'capt-ed-falta' : undefined}>
              {edital?.situacao === 'publicado' ? 'Salvar' : 'Publicar no catálogo'}
            </Button>
            {edital && edital.situacao !== 'recusado' && (
              <Button type="button" variant="outline" disabled={form.processing} onClick={() => enviar('recusado')()}>
                Recusar (não é edital para entidades)
              </Button>
            )}
            {edital && edital.situacao !== 'pendente' && (
              <Button type="button" variant="ghost" disabled={form.processing || falta !== null} onClick={() => enviar('pendente')()}>
                Voltar para a fila
              </Button>
            )}
          </SheetFooter>
        </form>
      </SheetContent>
    </Sheet>
  );
}

/** Páginas oficiais que o robô lê todo dia. */
function PainelPaginas({ paginas, roboLigado, onClose }: { paginas: Pagina[] | undefined; roboLigado: boolean; onClose: () => void }) {
  const form = useForm({ nome: '', url: '' });
  const cadastrar = (e: FormEvent) => {
    e.preventDefault();
    form.post('/captacao/editais/paginas', { preserveScroll: true, onSuccess: () => form.reset() });
  };
  const alternar = (p: Pagina) => router.put(`/captacao/editais/paginas/${p.id}`, { ativa: !p.ativa }, { preserveScroll: true });

  return (
    <Sheet open onOpenChange={(aberto) => !aberto && onClose()}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-xl">
        <SheetHeader>
          <SheetTitle>Páginas que o robô lê</SheetTitle>
          <SheetDescription>
            {roboLigado
              ? 'Todo dia às 06:40 o robô abre cada página ativa. Se o texto mudou, a Jana tira os editais e eles entram na fila para conferir.'
              : 'O robô está desligado na configuração do módulo: as páginas ficam guardadas, mas ninguém lê.'}
          </SheetDescription>
        </SheetHeader>
        <div className="mx-4 flex flex-col gap-4">
          <form onSubmit={cadastrar} className="flex flex-col gap-3 rounded-md border p-3">
            <div className="flex flex-col gap-1.5">
              <Label htmlFor="capt-pag-nome">Nome</Label>
              <Input id="capt-pag-nome" autoComplete="off" placeholder="Órgão e programa" value={form.data.nome} onChange={(e) => form.setData('nome', e.target.value)} />
              <Erro msg={form.errors.nome} />
            </div>
            <div className="flex flex-col gap-1.5">
              <Label htmlFor="capt-pag-url">Endereço da página de editais</Label>
              <Input id="capt-pag-url" type="url" autoComplete="off" placeholder="https://" value={form.data.url} onChange={(e) => form.setData('url', e.target.value)} />
              <Erro msg={form.errors.url} />
            </div>
            <Button type="submit" disabled={form.processing || !form.data.nome.trim() || !form.data.url.trim()}>
              <Plus className="size-4" aria-hidden="true" /> Adicionar página
            </Button>
          </form>
          {paginas === undefined ? (
            <Skeleton className="h-24 w-full" />
          ) : paginas.length === 0 ? (
            <p className="text-sm text-muted-foreground">Nenhuma página ainda. Comece pelas páginas de editais dos ministérios e das secretarias do estado.</p>
          ) : (
            <ul className="flex flex-col divide-y rounded-md border" aria-label="Páginas monitoradas">
              {paginas.map((p) => (
                <li key={p.id} className="flex items-start justify-between gap-3 p-3">
                  <div className="flex min-w-0 flex-col gap-0.5">
                    <span className="font-medium">{p.nome}</span>
                    <a href={p.url} target="_blank" rel="noopener noreferrer" className="truncate text-xs text-primary underline-offset-4 hover:underline">{p.url}</a>
                    <span className="text-xs text-muted-foreground">
                      {dataHoraBr(p.lida_em)} · {p.editais === 1 ? '1 edital' : `${p.editais} editais`}
                    </span>
                    {p.ultimo_erro && <Badge variant="destructive" className="w-fit">Falhou: {p.ultimo_erro}</Badge>}
                  </div>
                  <div className="flex shrink-0 items-center gap-2">
                    <Switch id={`capt-pag-ativa-${p.id}`} checked={p.ativa} onCheckedChange={() => alternar(p)} />
                    <Label htmlFor={`capt-pag-ativa-${p.id}`} className="text-xs">{p.ativa ? 'Lendo' : 'Pausada'}</Label>
                  </div>
                </li>
              ))}
            </ul>
          )}
        </div>
        <SheetFooter />
      </SheetContent>
    </Sheet>
  );
}

export default function Editais({ filtros, robo_ligado, contagem, editais, paginas }: Props) {
  const [aberto, setAberto] = useState<Edital | 'novo' | null>(null);
  const [verPaginas, setVerPaginas] = useState(false);
  const [busca, setBusca] = useState(filtros.q);
  const primeira = useRef(true);
  const filtrar = (f: { q: string; situacao: Situacao }) => {
    router.get('/captacao/editais', Object.fromEntries(Object.entries(f).filter(([, v]) => v)), { preserveState: true, replace: true });
  };
  useEffect(() => {
    if (primeira.current) { primeira.current = false; return undefined; }
    const t = setTimeout(() => filtrar({ ...filtros, q: busca.trim() }), 300);
    return () => clearTimeout(t);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [busca]);

  const vazia: Record<Situacao, string> = {
    pendente: 'Nada para conferir. Quando o robô achar edital novo numa página, ele aparece aqui.',
    publicado: 'Nenhum edital publicado ainda.',
    recusado: 'Nenhum edital recusado.',
  };

  return (
    <div data-screen-label="Captação · Catálogo de editais">
      <div data-contract="cabecalho">
        <CaptacaoHeader
          active="editais"
          title="Catálogo de editais"
          subtitle="Editais abertos para entidades, lidos das páginas oficiais e conferidos pela equipe antes de aparecer para as empresas"
          actions={
            <div className="flex gap-2">
              <Button variant="outline" onClick={() => setVerPaginas(true)}><Globe className="size-4" aria-hidden="true" /> Páginas do robô</Button>
              <Button onClick={() => setAberto('novo')}><Plus className="size-4" aria-hidden="true" /> Novo edital</Button>
            </div>
          }
        />
      </div>
      <div className="flex flex-col gap-4 p-4">
        <div data-contract="filtros" className="flex flex-wrap items-end gap-3">
          <div className="flex w-56 flex-col gap-1.5">
            <Label>Situação</Label>
            <Select value={filtros.situacao} onValueChange={(v) => filtrar({ ...filtros, situacao: v as Situacao })}>
              <SelectTrigger aria-label="Filtrar por situação"><SelectValue /></SelectTrigger>
              <SelectContent>
                {(Object.keys(ROTULO_SITUACAO) as Situacao[]).map((s) => (
                  <SafeSelectItem key={s} value={s}>{ROTULO_SITUACAO[s]}{contagem ? ` (${contagem[s]})` : ''}</SafeSelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>
          <div className="flex w-72 flex-col gap-1.5">
            <Label htmlFor="capt-editais-busca">Buscar</Label>
            <div className="relative">
              <Search className="pointer-events-none absolute left-2.5 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
              <Input id="capt-editais-busca" className="cw-input-icon-left" placeholder="Título, órgão ou nº do edital" value={busca} onChange={(e) => setBusca(e.target.value)} />
            </div>
          </div>
        </div>
        <div data-contract="lista">
          <Deferred data="editais" fallback={<Skeleton className="h-40 w-full" />}>
            <DataTable<Edital>
              columns={colunas(setAberto)}
              data={editais ?? []}
              caption={`Editais — ${ROTULO_SITUACAO[filtros.situacao]}`}
              rowKey={(e) => e.id}
              emptyMessage={filtros.q ? 'Nenhum edital com esta busca.' : vazia[filtros.situacao]}
            />
          </Deferred>
        </div>
      </div>
      {aberto && <FormEdital edital={aberto === 'novo' ? null : aberto} onClose={() => setAberto(null)} />}
      {verPaginas && <PainelPaginas paginas={paginas} roboLigado={robo_ligado} onClose={() => setVerPaginas(false)} />}
    </div>
  );
}

Editais.layout = (page: ReactNode) => <AppShellV2 breadcrumbItems={trilhaCaptacao('Catálogo de editais')}>{page}</AppShellV2>;
