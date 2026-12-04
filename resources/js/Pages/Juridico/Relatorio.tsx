// @memcofre
//   tela: /juridico/relatorio
//   module: Juridico
//   stories: US-JURIDICO-008 (UC-JURREL-00..05)
//   permissao: pacote juridico_module + juridico.relatorio
//
// Relatório dos casos para a associação (PT-01 Lista · ADR 0461 · protótipo associacoes/EmpJuridicoRelatorio.dc.html).
// Só contagens por tipo de caso × situação, com
// supressão de célula pequena feita no SERVIDOR: contagem de 1 a 4 chega como "menos de 5" e a célula complementar
// como "oculto". A tela não recebe nome, id, data exata nem texto do advogado. Layout só por primitivos (ADR 0253).
import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import type { ColumnDef } from '@tanstack/react-table';
import DataTable from '@/Components/shared/DataTable';
import { PageHeader } from '@/Components/PageHeader';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { Segmented } from '@/Components/ui/segmented';

type Contagem = number | string;

interface Coluna {
  chave: string;
  rotulo: string;
}

interface LinhaDoRelatorio {
  tipo: string;
  rotulo: string;
  celulas: Record<string, Contagem>;
  total: Contagem;
}

interface Relatorio {
  ano: number;
  anos: number[];
  minimo: number;
  colunas: Coluna[];
  linhas: LinhaDoRelatorio[];
}

interface Props {
  filtros: { ano: number };
  minimo: number;
  relatorio?: Relatorio;
}

const MENOS_QUE_O_MINIMO = 'menos de 5';

/** Contagem publicada. A suprimida chega do servidor como "menos de 5" (mostrada "< 5", como no protótipo) ou "oculto". */
function Numero({ valor, minimo }: { valor: Contagem; minimo: number }) {
  if (typeof valor === 'number') return <>{valor}</>;
  if (valor === MENOS_QUE_O_MINIMO) {
    return (
      <span className="text-muted-foreground" title={`menos de ${minimo}`}>
        {`< ${minimo}`}
      </span>
    );
  }
  return (
    <span className="text-muted-foreground" title="escondido para não chegar ao número pela soma da linha">
      {valor}
    </span>
  );
}

function colunasDa(colunas: Coluna[], minimo: number): ColumnDef<LinhaDoRelatorio, unknown>[] {
  return [
    { id: 'tipo', accessorFn: (l) => l.rotulo, header: 'Tipo de caso' },
    ...colunas.map(
      (c): ColumnDef<LinhaDoRelatorio, unknown> => ({
        id: c.chave,
        accessorFn: (l) => String(l.celulas[c.chave]),
        header: c.rotulo,
        meta: { align: 'right', mono: true },
        cell: ({ row: { original: l } }) => <Numero valor={l.celulas[c.chave]} minimo={minimo} />,
      }),
    ),
    {
      id: 'total',
      accessorFn: (l) => String(l.total),
      header: 'Total',
      meta: { align: 'right', mono: true },
      cell: ({ row: { original: l } }) => <Numero valor={l.total} minimo={minimo} />,
    },
  ];
}

export default function JuridicoRelatorio({ filtros, minimo, relatorio }: Props) {
  const anos = relatorio?.anos ?? [filtros.ano];
  const trocarAno = (ano: string) => router.get('/juridico/relatorio', { ano }, { preserveScroll: true });

  return (
    <div data-screen-label="Relatório">
      <div data-contract="cabecalho">
        <PageHeader
          title="Relatório para a associação"
          subtitle="Jurídico · só números, sem identificar ninguém"
          actions={
            <Button asChild>
              <a href={`/juridico/relatorio/csv?ano=${filtros.ano}`}>Exportar CSV</a>
            </Button>
          }
        />
      </div>
      <Stack gap={4} className="p-4">
        <div data-contract="filtros">
          <Inline gap={3} justify="between" wrap>
            <Segmented
              aria-label="Ano"
              value={String(filtros.ano)}
              onValueChange={trocarAno}
              options={anos.map((a) => ({ value: String(a), label: String(a) }))}
            />
            <span className="text-xs text-muted-foreground">Casos abertos no ano, por tipo e resultado</span>
          </Inline>
        </div>
        <div data-contract="lista">
          <Deferred data="relatorio" fallback={<p className="text-sm text-muted-foreground">Contando os casos…</p>}>
            <DataTable<LinhaDoRelatorio>
              columns={colunasDa(relatorio?.colunas ?? [], minimo)}
              data={relatorio?.linhas ?? []}
              caption={`Casos abertos em ${filtros.ano}`}
              rowKey={(l) => l.tipo}
              emptyMessage="Nenhum caso no ano"
            />
          </Deferred>
        </div>
        <Grid gap={4} className="grid-cols-1 md:grid-cols-2 items-start" data-contract="explicacao">
          <Card>
            <CardHeader>
              <CardTitle>{`Por que aparece "< ${minimo}"`}</CardTitle>
              <CardDescription>Mesma regra dos relatórios públicos de saúde</CardDescription>
            </CardHeader>
            <CardContent>
              <p className="text-sm text-muted-foreground">
                Quando um número fica entre 1 e {minimo - 1}, aparece só "&lt; {minimo}": num grupo pequeno daria para adivinhar quem é a
                associada. Se isso esconder uma só célula da linha, a segunda menor também fica escondida ("oculto"), para ninguém chegar ao
                número pela soma. Por isso não há total por coluna.
              </p>
            </CardContent>
          </Card>
          <Card>
            <CardHeader>
              <CardTitle>O que nunca entra</CardTitle>
              <CardDescription>Nem na tela, nem no CSV</CardDescription>
            </CardHeader>
            <CardContent>
              <ul className="list-disc pl-5 text-sm text-muted-foreground">
                <li>nome, CPF, data de nascimento ou cidade</li>
                <li>laudo, CID ou qualquer dado de saúde</li>
                <li>o que o advogado escreve no caso</li>
              </ul>
            </CardContent>
          </Card>
        </Grid>
        <p className="text-xs text-muted-foreground">Cada exportação fica no registro de acessos do Jurídico.</p>
      </Stack>
    </div>
  );
}

JuridicoRelatorio.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
