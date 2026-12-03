// Provas e linha do tempo do caso do escritório (US-JURIDICO-016 · ADR 0468). O arquivo fica em disco privado com
// sha256; o texto lido fica pendente até a conferência do advogado. Todo download grava no registro de acesso.
import { useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { Download, Plus } from 'lucide-react';
import type { ColumnDef } from '@tanstack/react-table';
import DataTable from '@/Components/shared/DataTable';
import EmptyState from '@/Components/shared/EmptyState';
import { Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { fmtDataBr } from '@/Lib/datetime-br';

export interface ProvaListada {
  id: number;
  titulo: string;
  tipo: string;
  origem: string;
  data: string | null;
  leitura: string;
  tem_arquivo: boolean;
}

export interface ItemDaLinha {
  data: string | null;
  tipo: string;
  titulo: string;
  origem: string;
  marco: boolean;
  prova_id: number | null;
}

interface TipoDeProva {
  valor: string;
  rotulo: string;
}

const LEITURA: Record<string, { rotulo: string; variante: 'secondary' | 'success' | 'warning' | 'destructive' }> = {
  pendente: { rotulo: 'Leitura pendente', variante: 'secondary' },
  lida: { rotulo: 'Lida, a conferir', variante: 'warning' },
  conferida: { rotulo: 'Conferida', variante: 'success' },
  falhou: { rotulo: 'Leitura falhou', variante: 'destructive' },
};

const ORIGEM: Record<string, string> = { escritorio: 'Escritório', pacote: 'Enviada pelo cliente', evento: 'Registro do cliente' };

function EnviarProva({ casoId, tipos, onClose }: { casoId: number; tipos: TipoDeProva[]; onClose: () => void }) {
  const form = useForm<{ arquivo: File | null; tipo: string; titulo: string; data_documento: string }>({ arquivo: null, tipo: 'laudo', titulo: '', data_documento: '' });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/juridico/escritorio/casos/${casoId}/provas`, { forceFormData: true, preserveScroll: true, onSuccess: onClose });
  };

  return (
    <Sheet open onOpenChange={(o) => !o && onClose()}>
      <SheetContent className="overflow-y-auto sm:max-w-lg">
        <SheetHeader>
          <SheetTitle>Enviar prova</SheetTitle>
          <SheetDescription>PDF ou imagem. O arquivo fica guardado com o código de conferência (sha256) e entra na linha do tempo pela data do documento.</SheetDescription>
        </SheetHeader>
        <Stack gap={4} className="px-4 pb-4" asChild>
          <form onSubmit={enviar}>
            <div>
              <Label htmlFor="prova-arquivo">Arquivo</Label>
              <Input id="prova-arquivo" type="file" accept="application/pdf,image/jpeg,image/png" onChange={(e) => form.setData('arquivo', e.target.files?.[0] ?? null)} />
              {form.errors.arquivo && <p className="mt-1 text-xs text-destructive">{form.errors.arquivo}</p>}
            </div>
            <div>
              <Label htmlFor="prova-tipo">Tipo</Label>
              <Select value={form.data.tipo} onValueChange={(v) => form.setData('tipo', v)}>
                <SelectTrigger id="prova-tipo" aria-label="Tipo da prova">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {tipos.map((t) => (
                    <SafeSelectItem key={t.valor} value={t.valor}>
                      {t.rotulo}
                    </SafeSelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
            <div>
              <Label htmlFor="prova-titulo">Título</Label>
              <Input id="prova-titulo" placeholder="Laudo do reumatologista, ressonância da coluna…" value={form.data.titulo} onChange={(e) => form.setData('titulo', e.target.value)} />
              {form.errors.titulo && <p className="mt-1 text-xs text-destructive">{form.errors.titulo}</p>}
            </div>
            <div>
              <Label htmlFor="prova-data">Data do documento</Label>
              <Input id="prova-data" type="date" value={form.data.data_documento} onChange={(e) => form.setData('data_documento', e.target.value)} />
              {form.errors.data_documento && <p className="mt-1 text-xs text-destructive">{form.errors.data_documento}</p>}
            </div>
            <Inline justify="end">
              <Button type="submit" disabled={form.processing || form.data.arquivo === null || form.data.titulo.trim() === ''}>
                Enviar
              </Button>
            </Inline>
          </form>
        </Stack>
      </SheetContent>
    </Sheet>
  );
}

export function Provas({ casoId, provas, tipos }: { casoId: number; provas: ProvaListada[]; tipos: TipoDeProva[] }) {
  const [enviando, setEnviando] = useState(false);

  const colunas: ColumnDef<ProvaListada, unknown>[] = [
    {
      id: 'titulo',
      accessorFn: (p) => p.titulo,
      header: 'Prova',
      cell: ({ row: { original: p } }) => (
        <>
          <span className="block font-medium">{p.titulo}</span>
          <span className="block text-xs text-muted-foreground">
            {p.tipo} · {ORIGEM[p.origem] ?? p.origem}
          </span>
        </>
      ),
    },
    { id: 'data', accessorFn: (p) => p.data ?? '', header: 'Data do documento', cell: ({ row: { original: p } }) => (p.data ? fmtDataBr(p.data) : '—') },
    {
      id: 'leitura',
      accessorFn: (p) => p.leitura,
      header: 'Leitura',
      cell: ({ row: { original: p } }) => <Badge variant={LEITURA[p.leitura]?.variante ?? 'secondary'}>{LEITURA[p.leitura]?.rotulo ?? p.leitura}</Badge>,
    },
    {
      id: 'arquivo',
      accessorFn: (p) => p.id,
      header: '',
      cell: ({ row: { original: p } }) =>
        p.tem_arquivo ? (
          <Button size="sm" variant="ghost" asChild>
            <a href={`/juridico/escritorio/casos/${casoId}/provas/${p.id}/arquivo`}>
              <Download className="size-4" aria-hidden /> Baixar
            </a>
          </Button>
        ) : null,
    },
  ];

  return (
    <Stack gap={3}>
      <Inline justify="end">
        <Button onClick={() => setEnviando(true)}>
          <Plus className="size-4" aria-hidden /> Enviar prova
        </Button>
      </Inline>
      {provas.length === 0 ? (
        <EmptyState title="Nenhuma prova ainda" description="Envie laudos, exames, receitas e atestados, ou receba o histórico do cliente pelo app." />
      ) : (
        <DataTable<ProvaListada> columns={colunas} data={provas} caption="Provas do caso" rowKey={(p) => p.id} />
      )}
      {enviando && <EnviarProva casoId={casoId} tipos={tipos} onClose={() => setEnviando(false)} />}
    </Stack>
  );
}

export function LinhaDoTempo({ itens }: { itens: ItemDaLinha[] }) {
  if (itens.length === 0) {
    return <EmptyState title="Linha do tempo vazia" description="As provas e os registros do cliente entram aqui pela data." />;
  }

  return (
    <Stack gap={2} asChild>
      <ol aria-label="Linha do tempo do caso">
        {itens.map((i, n) => (
          <li key={`${i.origem}-${i.prova_id ?? 'e'}-${n}`} className="rounded-lg border border-border bg-card p-3">
            <Inline gap={2} align="center" justify="between" wrap>
              <span className="font-mono text-sm tabular-nums">{i.data ? fmtDataBr(i.data) : 'sem data'}</span>
              <Inline gap={1}>
                {i.marco && <Badge variant="warning">marco</Badge>}
                <Badge variant="outline">{ORIGEM[i.origem] ?? i.origem}</Badge>
              </Inline>
            </Inline>
            <p className="mt-1 text-sm">{i.titulo}</p>
            <p className="text-xs text-muted-foreground">{i.tipo}</p>
          </li>
        ))}
      </ol>
    </Stack>
  );
}
