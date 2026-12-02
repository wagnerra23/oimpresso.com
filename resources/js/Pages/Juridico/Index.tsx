// @memcofre
//   tela: /juridico
//   module: Juridico
//   stories: US-JURIDICO-001 (UC-JUR-00..03)
//   permissao: juridico.access + perfil OAB · só casos com autorização ATIVA do associado para este advogado
//
// Caixa de casos do advogado da associação (PT-01 · ADR 0461). O servidor entrega só os casos que o próprio
// associado autorizou para este advogado e que não foram revogados. Sem vitrine, nota ou ranking: o sistema não
// aproxima advogado e cliente (Lei 8.906/94 art. 1º II, Provimento 205/2021). Layout só por primitivos (ADR 0253).
import AppShellV2 from '@/Layouts/AppShellV2';
import { router, useForm } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import type { ColumnDef } from '@tanstack/react-table';
import DataTable from '@/Components/shared/DataTable';
import { PageHeader } from '@/Components/PageHeader';
import { Inline, Stack } from '@/Components/layout';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { fmtDataBr } from '@/Lib/datetime-br';
import { ROTULO_ESCOPO_CURTO, ROTULO_SITUACAO_CASO, type CasoDaCaixa, type PerfilOab } from './_components/tipos';

interface Props {
  perfil: PerfilOab | null;
  aviso: string;
  casos: CasoDaCaixa[];
}

const COLUNAS: ColumnDef<CasoDaCaixa, unknown>[] = [
  {
    id: 'associado',
    accessorFn: (c) => c.associado,
    header: 'Associado',
    cell: ({ row: { original: c } }) => (
      <>
        <span className="block font-medium">{c.associado}</span>
        <span className="block text-xs text-muted-foreground">{c.tipo}</span>
      </>
    ),
  },
  {
    id: 'situacao',
    accessorFn: (c) => c.situacao,
    header: 'Situação',
    cell: ({ row: { original: c } }) => (
      <Badge variant={c.situacao === 'encerrado' ? 'neutral' : c.situacao === 'novo' ? 'info' : 'success'}>{ROTULO_SITUACAO_CASO[c.situacao] ?? c.situacao}</Badge>
    ),
  },
  {
    id: 'escopo',
    accessorFn: (c) => c.escopo.join(','),
    header: 'Liberado pelo associado',
    cell: ({ row: { original: c } }) => <span className="text-xs">{c.escopo.map((e) => ROTULO_ESCOPO_CURTO[e] ?? e).join(' · ')}</span>,
  },
  { id: 'autorizado', accessorFn: (c) => c.autorizado_em, header: 'Autorizado em', cell: ({ row: { original: c } }) => <span className="font-mono tabular-nums">{fmtDataBr(c.autorizado_em)}</span> },
  {
    id: 'prazo',
    accessorFn: (c) => c.proximo_prazo ?? '9999',
    header: 'Próximo prazo',
    cell: ({ row: { original: c } }) =>
      c.proximo_prazo ? (
        <span title={c.proximo_prazo_descricao ?? undefined}>
          <Badge variant={c.prazo_alerta ? 'warning' : 'neutral'}>{fmtDataBr(c.proximo_prazo)}</Badge>
        </span>
      ) : (
        <span className="text-muted-foreground">—</span>
      ),
  },
];

function PerfilOabForm() {
  const form = useForm({ oab_numero: '', oab_uf: '' });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post('/juridico/perfil', { preserveScroll: true });
  };

  return (
    <div data-contract="perfil-oab" className="rounded-lg border border-border bg-card p-4">
      <Stack gap={3} asChild>
        <form onSubmit={enviar}>
          <p className="text-sm">Antes de receber casos, informe a sua inscrição na OAB. Ela aparece na procuração e no contrato.</p>
          <Inline gap={3} align="end" wrap>
            <Stack gap={1}>
              <Label htmlFor="jr-oab">Número da OAB</Label>
              <Input id="jr-oab" value={form.data.oab_numero} onChange={(e) => form.setData('oab_numero', e.target.value)} />
              {form.errors.oab_numero && <p className="text-xs text-destructive">{form.errors.oab_numero}</p>}
            </Stack>
            <Stack gap={1}>
              <Label htmlFor="jr-uf">UF</Label>
              <Input id="jr-uf" maxLength={2} className="w-20 uppercase" value={form.data.oab_uf} onChange={(e) => form.setData('oab_uf', e.target.value)} />
              {form.errors.oab_uf && <p className="text-xs text-destructive">{form.errors.oab_uf}</p>}
            </Stack>
            <Button type="submit" disabled={form.processing}>Salvar perfil</Button>
          </Inline>
        </form>
      </Stack>
    </div>
  );
}

export default function JuridicoIndex({ perfil, aviso, casos }: Props) {
  const [q, setQ] = useState('');
  const termo = q.trim().toLocaleLowerCase('pt-BR');
  const lista = termo === '' ? casos : casos.filter((c) => c.associado.toLocaleLowerCase('pt-BR').includes(termo));

  return (
    <div data-screen-label="Jurídico">
      <div data-contract="cabecalho">
        <PageHeader
          title="Jurídico"
          subtitle={perfil ? `Casos que os associados autorizaram para você · OAB/${perfil.oab_uf} ${perfil.oab_numero}` : 'Casos que os associados autorizaram para você'}
        />
      </div>
      <Stack gap={4} className="p-4">
        <p data-contract="aviso-oab" className="text-xs text-muted-foreground">{aviso}</p>
        {perfil === null && <PerfilOabForm />}
        <div data-contract="filtros">
          <Inline gap={2} className="max-w-md">
            <Input type="search" aria-label="Buscar associado" placeholder="Nome do associado" value={q} onChange={(e) => setQ(e.target.value)} />
          </Inline>
        </div>
        <div data-contract="lista">
          <DataTable<CasoDaCaixa>
            columns={COLUNAS}
            data={lista}
            caption="Casos autorizados"
            rowKey={(c) => c.id}
            onRowClick={(c) => router.visit(`/juridico/casos/${c.id}`)}
            emptyMessage={
              termo
                ? `Nenhum caso de "${q}".`
                : 'Nenhum caso ainda. O caso aparece aqui quando um associado autoriza você a ver o dossiê dele; se ele revogar, o caso sai da lista.'
            }
          />
        </div>
      </Stack>
    </div>
  );
}

JuridicoIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
