// @memcofre
//   tela: /juridico/escritorio/auditoria
//   module: Juridico
//   stories: US-JURIDICO-021 (UC-ESCAUD-00..03)
//   permissao: pacote juridico_escritorio + juridico.access + user.view
//
// Auditoria do escritório (PT-01 Lista · AdvPerícia, ADR 0468 · protótipo advpericia/Auditoria.dc.html). Lista o
// registro de acesso (jr_acessos) da empresa, só leitura: quem abriu prova, gerou dossiê, exportou. O registro guarda
// só ids e campos, nunca conteúdo. Exportar também fica registrado.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, Link, router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import type { ColumnDef } from '@tanstack/react-table';
import DataTable from '@/Components/shared/DataTable';
import PageHeaderTabs from '@/Components/shared/PageHeaderTabs';
import { PageHeader } from '@/Components/PageHeader';
import { Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { fmtDataHoraBr } from '@/Lib/datetime-br';
import { ABAS_DA_GESTAO } from './_components/gestao';

interface Registro {
  id: number;
  quando: string | null;
  quem: string;
  acao: string;
  detalhe: string;
  caso: string | null;
  caso_id: number | null;
}

interface Filtro {
  chave: string;
  rotulo: string;
}

interface Props {
  filtro: string;
  filtros: Filtro[];
  contagens?: Record<string, number>;
  registros?: Registro[];
  limite: number;
  urls: { exportar: string };
}

const COLUNAS: ColumnDef<Registro, unknown>[] = [
  { id: 'quando', accessorFn: (r) => r.quando ?? '', header: 'Quando', cell: ({ row: { original: r } }) => fmtDataHoraBr(r.quando) },
  { id: 'quem', accessorFn: (r) => r.quem, header: 'Quem' },
  { id: 'acao', accessorFn: (r) => r.acao, header: 'Ação' },
  { id: 'detalhe', accessorFn: (r) => r.detalhe, header: 'Detalhe' },
  {
    id: 'caso',
    accessorFn: (r) => r.caso ?? '',
    header: 'Caso',
    cell: ({ row: { original: r } }) =>
      r.caso_id ? (
        <Link href={`/juridico/escritorio/casos/${r.caso_id}`} className="text-primary">
          {r.caso}
        </Link>
      ) : (
        <span className="text-muted-foreground">—</span>
      ),
  },
];

export default function JuridicoEscritorioAuditoria({ filtro, filtros, contagens, registros, limite, urls }: Props) {
  const [q, setQ] = useState('');
  const termo = q.trim().toLocaleLowerCase('pt-BR');
  const lista = (registros ?? []).filter(
    (r) => termo === '' || [r.quem, r.acao, r.detalhe, r.caso ?? ''].some((t) => t.toLocaleLowerCase('pt-BR').includes(termo)),
  );
  const filtrar = (chave: string) =>
    router.get('/juridico/escritorio/auditoria', chave === 'tudo' ? {} : { filtro: chave }, { preserveScroll: true, preserveState: true });

  return (
    <div data-screen-label="Auditoria">
      <div data-contract="cabecalho">
        <PageHeader
          title="Auditoria"
          subtitle="Registro de acessos · imutável, só inclusão; nada é apagado"
          actions={
            <Inline gap={2}>
              <PageHeaderTabs ghosts={ABAS_DA_GESTAO} activeGhostKey="auditoria" maxVisible={3} />
              <Button asChild variant="outline">
                <a href={filtro === 'tudo' ? urls.exportar : `${urls.exportar}?filtro=${filtro}`}>Exportar registro</a>
              </Button>
            </Inline>
          }
        />
      </div>
      <Stack gap={4} className="p-4">
        <div data-contract="filtros">
          <Inline gap={2} wrap>
            {filtros.map((f) => (
              <Button key={f.chave} size="sm" variant={f.chave === filtro ? 'default' : 'outline'} onClick={() => filtrar(f.chave)} aria-pressed={f.chave === filtro}>
                {f.rotulo}
                {contagens?.[f.chave] !== undefined ? ` · ${contagens[f.chave]}` : ''}
              </Button>
            ))}
            <Input
              type="search"
              className="max-w-xs"
              aria-label="Buscar pessoa, caso ou ação"
              placeholder="Buscar pessoa, caso ou ação"
              value={q}
              onChange={(e) => setQ(e.target.value)}
            />
          </Inline>
        </div>
        <div data-contract="lista">
          <Deferred data="registros" fallback={<p className="text-sm text-muted-foreground">Carregando o registro…</p>}>
            <DataTable<Registro>
              columns={COLUNAS}
              data={lista}
              caption="Registro de acessos"
              rowKey={(r) => r.id}
              emptyMessage={termo ? `Nada encontrado para "${q}".` : 'Nenhum acesso registrado ainda.'}
            />
          </Deferred>
          {(registros?.length ?? 0) >= limite && (
            <p className="mt-2 text-xs text-muted-foreground">Mostrando os {limite} mais recentes. Exporte o registro para ver o restante.</p>
          )}
        </div>
      </Stack>
    </div>
  );
}

JuridicoEscritorioAuditoria.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
