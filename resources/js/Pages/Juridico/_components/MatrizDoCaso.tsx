// Matriz prova × quesito e lacunas do caso do escritório (US-JURIDICO-017/018 · ADR 0468). A ligação é só
// inclusão: mudar a força grava outra linha, e a tela mostra a última de cada par. Sem prova, a ação é enviar prova.
// Sugestão da IA (quando a empresa liga a flag) é RASCUNHO: aparece marcada, não conta na situação nem na completude,
// e só vira ligação com o aceite do advogado (que grava quem e quando).
import { Link, router, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import type { ColumnDef } from '@tanstack/react-table';
import DataTable from '@/Components/shared/DataTable';
import EmptyState from '@/Components/shared/EmptyState';
import { Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Label } from '@/Components/ui/label';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { fmtDataBr } from '@/Lib/datetime-br';
import { LacunasDoCaso, type CalculoDeLacunas } from './LacunasDoCaso';

export interface ProvaLigada {
  prova_id: number;
  titulo: string;
  forca: string;
  em: string | null;
  por: number;
}

export interface LinhaDaMatriz {
  id: number;
  codigo: string;
  texto: string;
  origem: string;
  situacao: 'forte' | 'parcial' | 'lacuna';
  provas: ProvaLigada[];
}

export interface ProvaDoCaso {
  id: number;
  titulo: string;
  tipo: string;
  data: string | null;
}

/** Rascunho de ligação sugerido pela IA, ainda sem decisão do advogado. */
export interface SugestaoPendente {
  id: number;
  prova_id: number;
  quesito_id: number;
  forca: 'forte' | 'parcial';
  motivo: string | null;
}

/** Completude do mesmo conjunto de provas em cada benefício pretendido. */
export interface CompletudeDoBeneficio {
  beneficio: string;
  rotulo: string;
  alvo: boolean;
  quesitos: number;
  fortes: number;
  completude: number | null;
}

export interface OpcaoForca {
  valor: string;
  rotulo: string;
}

const SITUACAO: Record<LinhaDaMatriz['situacao'], { rotulo: string; variante: 'success' | 'warning' | 'destructive' }> = {
  forte: { rotulo: 'Provado', variante: 'success' },
  parcial: { rotulo: 'Prova parcial', variante: 'warning' },
  lacuna: { rotulo: 'Lacuna', variante: 'destructive' },
};

const AVISO_GUIA = 'Quesitos-guia em redação própria, a partir das bases citadas no catálogo. Confira o texto oficial dos quesitos do juízo ou do INSS.';

function LigarProva({ casoId, quesito, provas, forcas, onClose }: { casoId: number; quesito: LinhaDaMatriz; provas: ProvaDoCaso[]; forcas: OpcaoForca[]; onClose: () => void }) {
  const form = useForm({ prova_id: '', quesito_id: String(quesito.id), forca: 'forte' });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/juridico/escritorio/casos/${casoId}/matriz`, { preserveScroll: true, onSuccess: onClose });
  };

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent>
        <form onSubmit={enviar}>
          <DialogHeader>
            <DialogTitle>Ligar prova ao quesito {quesito.codigo}</DialogTitle>
            <DialogDescription>{quesito.texto}</DialogDescription>
          </DialogHeader>
          <Stack gap={3} className="py-4">
            <div>
              <Label htmlFor="matriz-prova">Prova</Label>
              <Select value={form.data.prova_id} onValueChange={(v) => form.setData('prova_id', v)}>
                <SelectTrigger id="matriz-prova" aria-label="Prova">
                  <SelectValue placeholder="Escolha a prova" />
                </SelectTrigger>
                <SelectContent>
                  {provas.map((p) => (
                    <SafeSelectItem key={p.id} value={String(p.id)}>
                      {p.titulo} · {p.tipo}
                      {p.data ? ` · ${fmtDataBr(p.data)}` : ''}
                    </SafeSelectItem>
                  ))}
                </SelectContent>
              </Select>
              {form.errors.prova_id && <p className="mt-1 text-xs text-destructive">{form.errors.prova_id}</p>}
            </div>
            <div>
              <Label htmlFor="matriz-forca">O que a prova mostra</Label>
              <Select value={form.data.forca} onValueChange={(v) => form.setData('forca', v)}>
                <SelectTrigger id="matriz-forca" aria-label="Força da prova">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {forcas.map((f) => (
                    <SafeSelectItem key={f.valor} value={f.valor}>
                      {f.rotulo}
                    </SafeSelectItem>
                  ))}
                </SelectContent>
              </Select>
              {form.errors.forca && <p className="mt-1 text-xs text-destructive">{form.errors.forca}</p>}
            </div>
          </Stack>
          <DialogFooter>
            <Button type="button" variant="ghost" onClick={onClose}>
              Cancelar
            </Button>
            <Button type="submit" disabled={form.processing || form.data.prova_id === ''}>
              Registrar
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}

function SemQuesitos() {
  return <EmptyState title="Sem quesitos para este benefício" description="O catálogo ainda não tem quesitos do benefício pretendido deste caso." />;
}

function SemProvas({ casoId }: { casoId: number }) {
  return (
    <EmptyState
      title="Matriz sem provas"
      description="Envie ou receba as provas do caso para ligá-las aos quesitos."
      action={
        <Button asChild>
          <Link href={`/juridico/escritorio/casos/${casoId}?aba=provas`}>Ir para Provas</Link>
        </Button>
      }
    />
  );
}

const AVISO_IA = 'Sugestões automáticas são rascunho até a revisão do advogado: não entram na completude nem no dossiê.';

function SugestoesDoQuesito({ casoId, sugestoes, provas }: { casoId: number; sugestoes: SugestaoPendente[]; provas: ProvaDoCaso[] }) {
  const decidir = (s: SugestaoPendente, acao: 'aceitar' | 'descartar') =>
    router.post(`/juridico/escritorio/casos/${casoId}/matriz/sugestoes/${s.id}/${acao}`, {}, { preserveScroll: true });

  return (
    <Stack gap={1} asChild>
      <ul>
        {sugestoes.map((s) => (
          <li key={s.id} className="rounded-md border border-dashed border-border p-2" data-sugestao="rascunho">
            <Inline gap={1} align="center" wrap>
              <Badge variant="outline">Rascunho</Badge>
              <span className="text-xs">
                {provas.find((p) => p.id === s.prova_id)?.titulo ?? 'Prova'} · {s.forca === 'forte' ? 'forte' : 'parcial'}
              </span>
            </Inline>
            {s.motivo && <p className="mt-1 text-xs text-muted-foreground">{s.motivo}</p>}
            <Inline gap={1} className="mt-1">
              <Button size="sm" variant="outline" onClick={() => decidir(s, 'aceitar')}>
                Aceitar
              </Button>
              <Button size="sm" variant="ghost" onClick={() => decidir(s, 'descartar')}>
                Descartar
              </Button>
            </Inline>
          </li>
        ))}
      </ul>
    </Stack>
  );
}

function CompletudePorBeneficio({ itens }: { itens: CompletudeDoBeneficio[] }) {
  return (
    <div className="rounded-lg border border-border bg-card p-3" data-contract="completude-por-beneficio">
      <p className="mb-2 text-sm font-medium">Completude por benefício</p>
      <Stack gap={1} asChild>
        <ul>
          {itens.map((b) => (
            <li key={b.beneficio}>
              <Inline gap={2} align="center" justify="between">
                <span className="text-sm">
                  {b.rotulo}
                  {b.alvo && (
                    <Badge variant="secondary" className="ml-2">
                      Pretendido
                    </Badge>
                  )}
                </span>
                <span className="text-sm tabular-nums text-muted-foreground">
                  {b.completude === null ? 'Sem quesitos' : `${b.completude}% · ${b.fortes} de ${b.quesitos}`}
                </span>
              </Inline>
            </li>
          ))}
        </ul>
      </Stack>
    </div>
  );
}

export function Matriz({
  casoId,
  matriz,
  provas,
  forcas,
  sugestoes = [],
  iaLigada = false,
  completudePorBeneficio,
}: {
  casoId: number;
  matriz: LinhaDaMatriz[];
  provas: ProvaDoCaso[];
  forcas: OpcaoForca[];
  sugestoes?: SugestaoPendente[];
  iaLigada?: boolean;
  completudePorBeneficio?: CompletudeDoBeneficio[];
}) {
  const [ligando, setLigando] = useState<LinhaDaMatriz | null>(null);
  const [pedindo, setPedindo] = useState(false);
  const pedirSugestoes = () =>
    router.post(`/juridico/escritorio/casos/${casoId}/matriz/sugestoes`, {}, { preserveScroll: true, onStart: () => setPedindo(true), onFinish: () => setPedindo(false) });

  if (matriz.length === 0) return <SemQuesitos />;

  const colunas: ColumnDef<LinhaDaMatriz, unknown>[] = [
    { id: 'codigo', accessorFn: (q) => q.codigo, header: 'Quesito', cell: ({ row: { original: q } }) => <span className="font-mono">{q.codigo}</span> },
    { id: 'texto', accessorFn: (q) => q.texto, header: 'O que a perícia precisa responder' },
    {
      id: 'situacao',
      accessorFn: (q) => q.situacao,
      header: 'Situação',
      cell: ({ row: { original: q } }) => <Badge variant={SITUACAO[q.situacao].variante}>{SITUACAO[q.situacao].rotulo}</Badge>,
    },
    {
      id: 'provas',
      accessorFn: (q) => q.provas.length,
      header: 'Provas ligadas',
      cell: ({ row: { original: q } }) =>
        q.provas.length === 0 ? (
          <span className="text-muted-foreground">—</span>
        ) : (
          <Inline gap={1} wrap>
            {q.provas.map((p) => (
              <Badge key={p.prova_id} variant={p.forca === 'forte' ? 'success' : 'warning'}>
                {p.titulo}
              </Badge>
            ))}
          </Inline>
        ),
    },
    ...(sugestoes.length > 0
      ? [
          {
            id: 'sugestoes',
            accessorFn: (q: LinhaDaMatriz) => sugestoes.filter((x) => x.quesito_id === q.id).length,
            header: 'Sugestão da IA',
            cell: ({ row: { original: q } }: { row: { original: LinhaDaMatriz } }) => {
              const doQuesito = sugestoes.filter((x) => x.quesito_id === q.id);
              return doQuesito.length === 0 ? <span className="text-muted-foreground">—</span> : <SugestoesDoQuesito casoId={casoId} sugestoes={doQuesito} provas={provas} />;
            },
          } as ColumnDef<LinhaDaMatriz, unknown>,
        ]
      : []),
    {
      id: 'acao',
      accessorFn: (q) => q.id,
      header: '',
      cell: ({ row: { original: q } }) => (
        <Button size="sm" variant="outline" disabled={provas.length === 0} onClick={() => setLigando(q)}>
          Ligar prova
        </Button>
      ),
    },
  ];

  return (
    <Stack gap={3}>
      {provas.length === 0 && <SemProvas casoId={casoId} />}
      <p className="text-xs text-muted-foreground">{AVISO_GUIA}</p>
      {iaLigada && (
        <Inline gap={2} align="center" justify="between" wrap>
          <p className="text-xs text-muted-foreground">{AVISO_IA}</p>
          <Button size="sm" variant="outline" disabled={pedindo || provas.length === 0} onClick={pedirSugestoes}>
            Sugerir ligações
          </Button>
        </Inline>
      )}
      {completudePorBeneficio && completudePorBeneficio.length > 0 && <CompletudePorBeneficio itens={completudePorBeneficio} />}
      <DataTable<LinhaDaMatriz> columns={colunas} data={matriz} caption="Matriz prova × quesito" rowKey={(q) => q.id} />
      {ligando && <LigarProva casoId={casoId} quesito={ligando} provas={provas} forcas={forcas} onClose={() => setLigando(null)} />}
    </Stack>
  );
}

export function Lacunas({ casoId, matriz, calculo }: { casoId: number; matriz: LinhaDaMatriz[]; calculo?: CalculoDeLacunas }) {
  if (matriz.length === 0) return <SemQuesitos />;
  // Com o cálculo da US-JURIDICO-018 (lacunas por benefício + pedidos), a aba usa a tela de lacunas completa.
  if (calculo) return <LacunasDoCaso casoId={casoId} calculo={calculo} />;
  const abertas = matriz.filter((q) => q.situacao !== 'forte');
  if (abertas.length === 0) {
    return <EmptyState title="Nenhuma lacuna" description="Todos os quesitos do benefício têm prova forte ligada." />;
  }

  return (
    <Stack gap={3}>
      <p className="text-sm text-muted-foreground">
        {abertas.length} de {matriz.length} quesitos ainda sem prova forte.
      </p>
      <Stack gap={2} asChild>
        <ul>
          {abertas.map((q) => (
            <li key={q.id} className="rounded-lg border border-border bg-card p-3">
              <Inline gap={2} align="center" justify="between" wrap>
                <span className="font-medium">
                  <span className="font-mono">{q.codigo}</span> · {q.texto}
                </span>
                <Badge variant={SITUACAO[q.situacao].variante}>{SITUACAO[q.situacao].rotulo}</Badge>
              </Inline>
              <p className="mt-1 text-xs text-muted-foreground">
                {q.situacao === 'parcial'
                  ? `Há prova parcial (${q.provas.map((p) => p.titulo).join(', ')}). Busque um laudo ou registro que responda de forma direta.`
                  : 'Nenhuma prova responde a este ponto. Peça ao cliente o registro ou o documento que mostre isso.'}
              </p>
            </li>
          ))}
        </ul>
      </Stack>
      <Inline justify="end">
        <Button variant="outline" asChild>
          <Link href={`/juridico/escritorio/casos/${casoId}?aba=matriz`}>Abrir a matriz</Link>
        </Button>
      </Inline>
    </Stack>
  );
}
