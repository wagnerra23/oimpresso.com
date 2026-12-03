// @memcofre
//   tela: /juridico/escritorio
//   module: Juridico
//   stories: US-JURIDICO-013, US-JURIDICO-014 (UC-ESCRIT-00..04)
//   permissao: pacote juridico_escritorio + juridico.access · só casos do escritório da empresa da sessão
//
// Caixa de casos do escritório (PT-01 · AdvPerícia, ADR 0468). O servidor entrega só `origem = escritorio`; o caso
// da associação (J1) nunca aparece aqui. Sem vitrine, nota ou indicação (OAB). Layout só por primitivos (ADR 0253).
import AppShellV2 from '@/Layouts/AppShellV2';
import { router, useForm } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import type { ColumnDef } from '@tanstack/react-table';
import DataTable from '@/Components/shared/DataTable';
import { PageHeader } from '@/Components/PageHeader';
import { Inline, Stack } from '@/Components/layout';
import { Input } from '@/Components/ui/input';
import { Badge } from '@/Components/ui/badge';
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

/** Abre o caso de um cliente do escritório. A lista de clientes só vem quando o diálogo abre. */
function NovoCaso({ beneficios, clientes, temPerfilOab }: { beneficios: Opcao[]; clientes?: Cliente[]; temPerfilOab: boolean }) {
  const [aberto, setAberto] = useState(false);
  const form = useForm({ contact_id: '', beneficio_alvo: '' });

  const abrir = (v: boolean) => {
    setAberto(v);
    if (v && clientes === undefined) router.reload({ only: ['clientes'] });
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
              {!temPerfilOab && <p className="text-sm text-destructive">Cadastre o seu registro na OAB antes de abrir um caso.</p>}
              <div>
                <Label htmlFor="novo-caso-cliente">Cliente</Label>
                <Select value={form.data.contact_id} onValueChange={(v) => form.setData('contact_id', v)}>
                  <SelectTrigger id="novo-caso-cliente" aria-label="Cliente">
                    <SelectValue placeholder={clientes === undefined ? 'Carregando clientes…' : 'Escolha o cliente'} />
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

export default function JuridicoEscritorio({ aviso, casos, beneficios, tem_perfil_oab, clientes }: Props) {
  const [q, setQ] = useState('');
  const termo = q.trim().toLocaleLowerCase('pt-BR');
  const lista = termo === '' ? casos : casos.filter((c) => c.cliente.toLocaleLowerCase('pt-BR').includes(termo));

  return (
    <div data-screen-label="Casos do escritório">
      <div data-contract="cabecalho">
        <PageHeader
          title="Casos"
          subtitle="Casos do escritório · AdvPerícia"
          actions={<NovoCaso beneficios={beneficios} clientes={clientes} temPerfilOab={tem_perfil_oab} />}
        />
      </div>
      <Stack gap={4} className="p-4">
        <p className="text-xs text-muted-foreground">{aviso}</p>
        <div data-contract="filtros">
          <Inline gap={2} className="max-w-md">
            <Input type="search" aria-label="Buscar cliente" placeholder="Nome do cliente" value={q} onChange={(e) => setQ(e.target.value)} />
          </Inline>
        </div>
        <div data-contract="lista">
          <DataTable<CasoDoEscritorio>
            columns={COLUNAS}
            data={lista}
            caption="Casos do escritório"
            rowKey={(c) => c.id}
            onRowClick={(c) => router.visit(`/juridico/escritorio/casos/${c.id}`)}
            emptyMessage={termo ? `Nenhum caso de "${q}".` : 'Nenhum caso ainda. O caso aparece aqui quando o escritório abre o caso do cliente.'}
          />
        </div>
      </Stack>
    </div>
  );
}

JuridicoEscritorio.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
