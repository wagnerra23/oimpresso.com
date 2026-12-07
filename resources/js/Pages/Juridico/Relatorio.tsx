// @memcofre
//   tela: /juridico/relatorio
//   module: Juridico
//   stories: US-JURIDICO-008 (UC-JURR-01..04)
//   permissao: juridico.autorizar (a equipe da associação; o advogado não vê)
//
// Relatório do Jurídico para a associação (PT-01 · ADR 0461). Casos abertos, deferidos, negados e encerrados sem
// decisão, por tipo de caso. Só contagens: nenhum nome, nenhum dado de saúde e nada do que o advogado escreve no caso.
// Número pequeno (abaixo do mínimo do servidor) aparece como "menos de N", para que um caso raro não aponte uma pessoa;
// o total da coluna some quando alguma linha foi protegida.
import AppShellV2 from '@/Layouts/AppShellV2';
import { useMemo, useState, type ReactNode } from 'react';
import type { ColumnDef } from '@tanstack/react-table';
import { PageHeader } from '@/Components/PageHeader';
import DataTable from '@/Components/shared/DataTable';
import { Inline, Stack } from '@/Components/layout';
import { Input } from '@/Components/ui/input';

type Contagem = number | null;

interface LinhaRelatorio {
  tipo: string;
  rotulo: string;
  abertos: Contagem;
  deferidos: Contagem;
  negados: Contagem;
  outros: Contagem;
}

interface Props {
  minimo: number;
  linhas: LinhaRelatorio[];
  total: Record<'abertos' | 'deferidos' | 'negados' | 'outros', Contagem>;
  aviso: string;
}

const COLUNAS: { id: 'abertos' | 'deferidos' | 'negados' | 'outros'; titulo: string }[] = [
  { id: 'abertos', titulo: 'Abertos' },
  { id: 'deferidos', titulo: 'Deferidos' },
  { id: 'negados', titulo: 'Negados' },
  { id: 'outros', titulo: 'Encerrados sem decisão' },
];

export default function JuridicoRelatorio(props: Props) {
  const [q, setQ] = useState('');
  const mostrar = (n: Contagem) => (n === null ? `menos de ${props.minimo}` : String(n));
  const termo = q.trim().toLowerCase();
  const lista = useMemo(() => (termo === '' ? props.linhas : props.linhas.filter((l) => l.rotulo.toLowerCase().includes(termo))), [props.linhas, termo]);

  const colunas: ColumnDef<LinhaRelatorio, unknown>[] = [
    { id: 'tipo', accessorFn: (l) => l.rotulo, header: 'Tipo de caso' },
    ...COLUNAS.map(
      (c): ColumnDef<LinhaRelatorio, unknown> => ({
        id: c.id,
        accessorFn: (l) => l[c.id] ?? -1,
        header: c.titulo,
        cell: ({ row: { original: l } }) => <span className="font-mono tabular-nums">{mostrar(l[c.id])}</span>,
      }),
    ),
  ];

  return (
    <div data-screen-label="Jurídico · relatório">
      <div data-contract="cabecalho">
        <PageHeader title="Relatório do Jurídico" subtitle="Casos dos associados por tipo e resultado, sem identificar ninguém" />
      </div>
      <Stack gap={4} className="p-4">
        <p data-contract="aviso-anonimo" className="text-xs text-muted-foreground">{props.aviso}</p>
        <div data-contract="filtros">
          <Inline gap={2} className="max-w-md">
            <Input type="search" aria-label="Buscar tipo de caso" placeholder="Tipo de caso" value={q} onChange={(e) => setQ(e.target.value)} />
          </Inline>
        </div>
        <div data-contract="lista">
          <DataTable<LinhaRelatorio>
            columns={colunas}
            data={lista}
            caption="Casos por tipo e resultado"
            rowKey={(l) => l.tipo}
            emptyMessage={termo ? `Nenhum tipo de caso com "${q}".` : 'Nenhum caso aberto pelos associados ainda.'}
          />
        </div>
        <Inline gap={4} wrap className="text-sm" data-contract="totais">
          {COLUNAS.map((c) => (
            <span key={c.id}>
              {c.titulo}: <span className="font-mono tabular-nums">{props.total[c.id] === null ? 'protegido' : String(props.total[c.id])}</span>
            </span>
          ))}
        </Inline>
        <p className="text-xs text-muted-foreground">
          Número abaixo de {props.minimo} aparece como “menos de {props.minimo}”; o total da coluna fica protegido quando isso acontece.
        </p>
      </Stack>
    </div>
  );
}

JuridicoRelatorio.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
