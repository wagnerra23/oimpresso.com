// @memcofre
//   tela: /juridico/escritorio/quesitos
//   module: Juridico
//   stories: US-JURIDICO-017 (UC-ESQUE-00..02)
//   permissao: pacote juridico_escritorio + juridico.access
//
// Catálogo de quesitos da perícia por modelo (PT-01 · AdvPerícia, ADR 0468). Desenho:
// prototipo-ui/cowork/Wagner/prototipos/advpericia/Quesitos.dc.html. O catálogo é global e versionado; os textos de
// origem `guia` são redação própria com bases [a conferir] — o texto oficial entra como modelo novo, nunca por edição.
// "Provas que costumam responder" sai das ligações fortes do PRÓPRIO escritório; sem ligação, fica vazio.
import AppShellV2 from '@/Layouts/AppShellV2';
import { useState, type ReactNode } from 'react';
import type { ColumnDef } from '@tanstack/react-table';
import DataTable from '@/Components/shared/DataTable';
import EmptyState from '@/Components/shared/EmptyState';
import { PageHeader } from '@/Components/PageHeader';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { cn } from '@/Lib/utils';

interface QuesitoDoCatalogo {
  id: number;
  codigo: string;
  texto: string;
  origem: string;
  versao: number;
  tipos_que_respondem: string[];
}

interface ModeloDeQuesitos {
  modelo: string;
  beneficios: string[];
  casos: number;
  origens: string[];
  quesitos: QuesitoDoCatalogo[];
}

interface Props {
  aviso: string;
  modelos: ModeloDeQuesitos[];
}

const ORIGEM: Record<string, string> = {
  guia: 'Guia (redação própria)',
  cnj: 'Padrão CNJ',
  complementar: 'Próprio',
};

const AVISO_GUIA = 'Quesitos-guia em redação própria, a partir das bases citadas no catálogo [a conferir]. Confira o texto oficial dos quesitos do juízo ou do INSS.';

const COLUNAS: ColumnDef<QuesitoDoCatalogo, unknown>[] = [
  { id: 'codigo', accessorFn: (q) => q.codigo, header: '#', cell: ({ row: { original: q } }) => <span className="font-mono">{q.codigo}</span> },
  { id: 'texto', accessorFn: (q) => q.texto, header: 'Quesito' },
  {
    id: 'origem',
    accessorFn: (q) => q.origem,
    header: 'Origem',
    cell: ({ row: { original: q } }) => <Badge variant="outline">{ORIGEM[q.origem] ?? q.origem}</Badge>,
  },
  {
    id: 'tipos',
    accessorFn: (q) => q.tipos_que_respondem.join(', '),
    header: 'Provas que costumam responder',
    cell: ({ row: { original: q } }) =>
      q.tipos_que_respondem.length === 0 ? <span className="text-muted-foreground">—</span> : <span>{q.tipos_que_respondem.join(', ')}</span>,
  },
];

export default function JuridicoEscritorioQuesitos({ aviso, modelos }: Props) {
  const [ativo, setAtivo] = useState(modelos[0]?.modelo ?? '');
  const atual = modelos.find((m) => m.modelo === ativo) ?? modelos[0];

  return (
    <div data-screen-label="Quesitos do escritório">
      <div data-contract="cabecalho">
        <PageHeader title="Quesitos" subtitle="Modelos de quesitos da perícia por benefício" />
      </div>
      <Stack gap={4} className="p-4">
        <p className="text-xs text-muted-foreground">{aviso}</p>
        {modelos.length === 0 ? (
          <EmptyState title="Catálogo vazio" description="Os quesitos-guia entram pela migration do catálogo." />
        ) : (
          <Grid gap={4} className="lg:grid-cols-[18rem_1fr]">
            <div data-contract="modelos">
              <p className="mb-2 text-sm font-medium">Modelos · {modelos.length}</p>
              <Stack gap={2} asChild>
                <ul>
                  {modelos.map((m) => (
                    <li key={m.modelo}>
                      <button
                        type="button"
                        onClick={() => setAtivo(m.modelo)}
                        aria-pressed={m.modelo === atual?.modelo}
                        className={cn('w-full rounded-lg border border-border bg-card p-3 text-left', m.modelo === atual?.modelo && 'border-primary')}
                      >
                        <span className="block font-medium">{m.beneficios.join(' · ') || m.modelo}</span>
                        <span className="block text-xs text-muted-foreground">
                          {m.quesitos.length} quesitos · {m.origens.map((o) => ORIGEM[o] ?? o).join(', ')}
                        </span>
                        <span className="block text-xs text-muted-foreground">Usado em {m.casos} casos</span>
                      </button>
                    </li>
                  ))}
                </ul>
              </Stack>
            </div>
            {atual && (
              <Stack gap={2} data-contract="quesitos">
                <Inline gap={2} align="center" justify="between" wrap>
                  <p className="text-sm font-medium">
                    {atual.beneficios.join(' · ') || atual.modelo} · {atual.quesitos.length} quesitos
                  </p>
                  <p className="text-xs text-muted-foreground">Quesito não se edita: texto novo é versão nova.</p>
                </Inline>
                <DataTable<QuesitoDoCatalogo> columns={COLUNAS} data={atual.quesitos} caption="Quesitos do modelo" rowKey={(q) => q.id} />
                <p className="text-xs text-muted-foreground">{AVISO_GUIA}</p>
              </Stack>
            )}
          </Grid>
        )}
      </Stack>
    </div>
  );
}

JuridicoEscritorioQuesitos.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
