// @memcofre
//   tela: /juridico/escritorio
//   module: Juridico
//   stories: US-JURIDICO-013, US-JURIDICO-014 (UC-ESCRIT-00..04)
//   permissao: pacote juridico_escritorio + juridico.access · só casos do escritório da empresa da sessão
//
// Caixa de casos do escritório (PT-01 · AdvPerícia, ADR 0468). O servidor entrega só `origem = escritorio`; o caso
// da associação (J1) nunca aparece aqui. Sem vitrine, nota ou indicação (OAB). Layout só por primitivos (ADR 0253).
import AppShellV2 from '@/Layouts/AppShellV2';
import { Link, router, useForm } from '@inertiajs/react';
import { useEffect, useState, type FormEvent, type ReactNode } from 'react';
import type { ColumnDef } from '@tanstack/react-table';
import DataTable from '@/Components/shared/DataTable';
import Paginas, { type PaginaAtual } from '@/Components/shared/Paginas';
import { PageHeader } from '@/Components/PageHeader';
import { Inline, Stack } from '@/Components/layout';
import { Input } from '@/Components/ui/input';
import { Badge } from '@/Components/ui/badge';
import { Checkbox } from '@/Components/ui/checkbox';
import { Button } from '@/Components/ui/button';
import { Label } from '@/Components/ui/label';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { fmtDataBr } from '@/Lib/datetime-br';

interface CasoDoEscritorio {
  id: number;
  cliente: string;
  beneficio: string;
  situacao: string;
  aberto_em: string | null;
  proximo_prazo: string | null;
  prazo_alerta: boolean;
}

interface Opcao {
  valor: string;
  rotulo: string;
}

interface Cliente {
  id: number;
  nome: string;
}

interface Props {
  aviso: string;
  /** Busca feita no servidor: nome do cliente, nome do caso ou número do processo. */
  q: string;
  paginacao: PaginaAtual;
  casos: CasoDoEscritorio[];
  beneficios: Opcao[];
  tem_perfil_oab: boolean;
  clientes?: Cliente[];
}

const COLUNAS: ColumnDef<CasoDoEscritorio, unknown>[] = [
  {
    id: 'cliente',
    accessorFn: (c) => c.cliente,
    header: 'Cliente e benefício',
    cell: ({ row: { original: c } }) => (
      <>
        <span className="block font-medium">{c.cliente}</span>
        <span className="block text-xs text-muted-foreground">{c.beneficio}</span>
      </>
    ),
  },
  {
    id: 'situacao',
    accessorFn: (c) => c.situacao,
    header: 'Situação',
    cell: ({ row: { original: c } }) => <Badge variant="secondary">{c.situacao}</Badge>,
  },
  {
    id: 'proximo_prazo',
    accessorFn: (c) => c.proximo_prazo ?? '9999-12-31',
    header: 'Próximo prazo',
    cell: ({ row: { original: c } }) =>
      c.proximo_prazo ? (
        <Badge variant={c.prazo_alerta ? 'destructive' : 'outline'}>{fmtDataBr(c.proximo_prazo)}</Badge>
      ) : (
        <span className="text-muted-foreground">—</span>
      ),
  },
  {
    id: 'aberto_em',
    accessorFn: (c) => c.aberto_em ?? '',
    header: 'Aberto em',
    cell: ({ row: { original: c } }) => (c.aberto_em ? fmtDataBr(c.aberto_em) : '—'),
  },
];

/** Abre o caso de um cliente do escritório. A lista de clientes só vem quando o diálogo abre; `?novo=1` (a busca do menu) já o traz aberto. */
function NovoCaso({ beneficios, clientes, temPerfilOab }: { beneficios: Opcao[]; clientes?: Cliente[]; temPerfilOab: boolean }) {
  const [aberto, setAberto] = useState(false);
  const [busca, setBusca] = useState('');
  const form = useForm({ contact_id: '', beneficio_alvo: '', ciente: false });

  const abrir = (v: boolean) => {
    setAberto(v);
    if (v && clientes === undefined) router.reload({ only: ['clientes'] });
  };

  useEffect(() => {
    if (new URLSearchParams(window.location.search).get('novo') === '1') abrir(true);
    // eslint-disable-next-line react-hooks/exhaustive-deps -- só na chegada: fechar o diálogo não pode reabri-lo
  }, []);

  const procurar = () => {
    form.setData((d) => ({ ...d, contact_id: '', ciente: false }));
    router.reload({ only: ['clientes'], data: { cliente: busca } });
  };

  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post('/juridico/escritorio/casos', { onSuccess: () => setAberto(false) });
  };

  return (
    <>
      <Button onClick={() => abrir(true)}>Novo caso</Button>
      <Dialog open={aberto} onOpenChange={abrir}>
        <DialogContent>
          <form onSubmit={enviar}>
            <DialogHeader>
              <DialogTitle>Novo caso</DialogTitle>
              <DialogDescription>O caso fica com você como responsável e começa como “Novo”.</DialogDescription>
            </DialogHeader>
            <Stack gap={3} className="py-4">
              {!temPerfilOab && <p className="text-sm text-destructive">Cadastre antes o seu registro na OAB, em Jurídico, na aba Casos.</p>}
              <div>
                <Label htmlFor="novo-caso-busca">Buscar cliente</Label>
                <Inline gap={2} className="mb-2">
                  <Input
                    id="novo-caso-busca"
                    type="search"
                    placeholder="Parte do nome"
                    value={busca}
                    onChange={(e) => setBusca(e.target.value)}
                    onKeyDown={(e) => {
                      if (e.key !== 'Enter') return;
                      e.preventDefault();
                      procurar();
                    }}
                  />
                  <Button type="button" variant="outline" onClick={procurar}>
                    Buscar
                  </Button>
                </Inline>
                <Label htmlFor="novo-caso-cliente">Cliente</Label>
                <Select value={form.data.contact_id} onValueChange={(v) => form.setData((d) => ({ ...d, contact_id: v, ciente: false }))}>
                  <SelectTrigger id="novo-caso-cliente" aria-label="Cliente">
                    <SelectValue placeholder={clientes === undefined ? 'Carregando clientes…' : clientes.length === 0 ? 'Nenhum cliente com este nome' : 'Escolha o cliente'} />
                  </SelectTrigger>
                  <SelectContent>
                    {(clientes ?? []).map((c) => (
                      <SafeSelectItem key={c.id} value={String(c.id)}>
                        {c.nome}
                      </SafeSelectItem>
                    ))}
                  </SelectContent>
                </Select>
                {form.errors.contact_id && <p className="mt-1 text-xs text-destructive">{form.errors.contact_id}</p>}
              </div>
              <div>
                <Label htmlFor="novo-caso-beneficio">Benefício pretendido</Label>
                <Select value={form.data.beneficio_alvo} onValueChange={(v) => form.setData('beneficio_alvo', v)}>
                  <SelectTrigger id="novo-caso-beneficio" aria-label="Benefício pretendido">
                    <SelectValue placeholder="Escolha o benefício" />
                  </SelectTrigger>
                  <SelectContent>
                    {beneficios.map((b) => (
                      <SafeSelectItem key={b.valor} value={b.valor}>
                        {b.rotulo}
                      </SafeSelectItem>
                    ))}
                  </SelectContent>
                </Select>
                {form.errors.beneficio_alvo && <p className="mt-1 text-xs text-destructive">{form.errors.beneficio_alvo}</p>}
              </div>
              {(form.errors.ciente || form.data.ciente) && (
                <div role="alert">
                  {form.errors.ciente && <p className="mb-2 text-sm text-destructive">{form.errors.ciente}</p>}
                  <Inline gap={2} align="center" className="min-h-11">
                    <Checkbox id="novo-caso-ciente" checked={form.data.ciente} onCheckedChange={(v) => form.setData('ciente', v === true)} />
                    <Label htmlFor="novo-caso-ciente">Conferi e posso atender este cliente</Label>
                  </Inline>
                </div>
              )}
            </Stack>
            <DialogFooter>
              <Button type="button" variant="ghost" onClick={() => abrir(false)}>
                Cancelar
              </Button>
              <Button type="submit" disabled={form.processing || !temPerfilOab || !form.data.contact_id || !form.data.beneficio_alvo}>
                Abrir caso
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </>
  );
}

export default function JuridicoEscritorio({ aviso, q: buscado, paginacao, casos, beneficios, tem_perfil_oab, clientes }: Props) {
  const [q, setQ] = useState(buscado);
  const buscar = (e: FormEvent) => {
    e.preventDefault();
    router.get('/juridico/escritorio', q.trim() ? { q: q.trim() } : {}, { preserveState: true });
  };

  return (
    <div data-screen-label="Casos do escritório">
      <div data-contract="cabecalho">
        <PageHeader
          title="Casos"
          subtitle="Casos do escritório · AdvPerícia"
          actions={
            <Inline gap={2} wrap>
              <Button variant="outline" asChild>
                <Link href="/juridico/escritorio/gestao">Gestão</Link>
              </Button>
              <NovoCaso beneficios={beneficios} clientes={clientes} temPerfilOab={tem_perfil_oab} />
            </Inline>
          }
        />
      </div>
      <Stack gap={4} className="p-4">
        <p className="text-xs text-muted-foreground">{aviso}</p>
        <div data-contract="filtros">
          <form onSubmit={buscar} role="search" className="max-w-md">
            <Inline gap={2}>
              <Input type="search" aria-label="Buscar caso" placeholder="Cliente, caso ou número do processo" value={q} onChange={(e) => setQ(e.target.value)} />
              <Button type="submit" variant="outline">
                Buscar
              </Button>
            </Inline>
          </form>
        </div>
        <div data-contract="lista">
          <DataTable<CasoDoEscritorio>
            columns={COLUNAS}
            data={casos}
            caption="Casos do escritório"
            rowKey={(c) => c.id}
            onRowClick={(c) => router.visit(`/juridico/escritorio/casos/${c.id}`)}
            emptyMessage={buscado ? `Nenhum caso com "${buscado}".` : 'Nenhum caso ainda. O caso aparece aqui quando o escritório abre o caso do cliente.'}
          />
          <Paginas de={paginacao} rotulo="casos" />
        </div>
      </Stack>
    </div>
  );
}

JuridicoEscritorio.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
