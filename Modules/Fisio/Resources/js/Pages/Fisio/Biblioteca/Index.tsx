// @memcofre
//   tela: /fisio/biblioteca
//   module: Fisio
//   stories: US-FISIO-004 (UC-FBI-01..07), US-FISIO-072 (UC-FBI-13..14)
//   permissao: fisio.access · cadastrar/editar exercício próprio exige fisio.editar
//
// Biblioteca de exercícios (grade). Mostra a biblioteca global do oimpresso (só leitura) e os
// exercícios próprios da clínica. Filtro por região e busca por nome e sinônimos (decisão nº 3 da
// ADR 0437 §14, aceita por [W] em 2026-10-18). A tela não sugere exercício para paciente nenhum:
// quem escolhe é o profissional (ADR 0437 §5).
import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, router, useForm } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { Dumbbell, Pencil, Plus, Search, TriangleAlert } from 'lucide-react';
import FisioAreaHeader from '../_components/FisioAreaHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { FieldError } from '@/Components/ui/field-state';
import { useConfirmarAcao } from '@/Hooks/useConfirmarAcao';
import { Skeleton } from '@/Components/ui/skeleton';
import { Textarea } from '@/Components/ui/textarea';
import { MidiaCampo, MidiaPreview, type MidiaResumo } from '../_components/MidiaExercicio';
import CamposFacetas from './_components/CamposFacetas';
import FavoritoBotao from './_components/FavoritoBotao';
import FiltrosFacetas from './_components/FiltrosFacetas';
import { rotulo, type Facetas, type FiltrosFacetasValor, legivel } from './_components/facetas';

interface Exercicio {
  id: number;
  name: string;
  region: string;
  type: string;
  pose: string | null;
  equipment: string[];
  favorito: boolean;
  steps: string[];
  synonyms: string[];
  default_sets: number | null;
  default_reps: number | null;
  default_hold_s: number | null;
  times_per_day: number;
  safety_notes: string[];
  needs_support: boolean;
  global: boolean;
  midia: MidiaResumo | null;
  /** Termos da busca "do seu jeito" que bateram neste exercício (US-FISIO-072). */
  motivos?: string[];
}
interface TermoBusca { tipo: 'texto' | 'regiao' | 'posicao' | 'equipamento'; valor: string; rotulo: string }
interface Props {
  filtros: { region: string; q: string } & FiltrosFacetasValor;
  pode_editar: boolean;
  exercicios?: Exercicio[];
  regioes?: string[];
  facetas: Facetas;
  /** "Entendi assim": como a frase foi lida. Nulo = busca simples por nome. */
  busca?: { termos: TermoBusca[] } | null;
}

/** Sentinela do "todas as regiões" — nunca value="" (Radix derruba a tela). */
const TODAS = '__todas__';

/** Dose compacta do protótipo: "3×8 · 5s", "3× 30s", "2×10 · 2×/dia". */
function dose(e: Exercicio): string {
  const series = e.default_sets ? `${e.default_sets}×${e.default_reps ?? ''}` : (e.default_reps ? `${e.default_reps}×` : '');
  const partes = [series, e.default_hold_s ? `${e.default_hold_s}s` : '', e.times_per_day > 1 ? `${e.times_per_day}×/dia` : ''].filter(Boolean);
  return partes.join(' · ') || 'dose no programa';
}

const TOM_TERMO: Record<TermoBusca['tipo'], 'info' | 'success'> = {
  regiao: 'info', posicao: 'info', equipamento: 'success', texto: 'info',
};

/** "Buscar do seu jeito" (protótipo BuscaBiblioteca.dc.html): o que a frase virou, termo a termo. */
function EntendiAssim({ termos }: { termos: TermoBusca[] }) {
  return (
    <div className="flex flex-wrap items-center gap-1.5 rounded-lg bg-muted/60 px-3 py-2" data-contract="fisio-biblioteca-entendi">
      <span className="mr-1 text-sm font-semibold">Entendi assim:</span>
      {termos.map((t) => <Badge key={`${t.tipo}-${t.valor}`} variant={TOM_TERMO[t.tipo]}>{t.rotulo}</Badge>)}
    </div>
  );
}

/** Frases de exemplo do protótipo (BuscaBiblioteca.dc.html): clicar preenche e busca. */
const EXEMPLOS = ['glúteo médio deitado de lado sem material', 'equilíbrio em pé com cadeira', 'joelho sentado sem material'];

function Exemplos({ onUsar }: { onUsar: (q: string) => void }) {
  return (
    <div className="flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground" data-contract="fisio-biblioteca-exemplos">
      <span>Busque do seu jeito, por exemplo:</span>
      {EXEMPLOS.map((q) => (
        <Button key={q} type="button" size="sm" variant="outline" className="h-6 rounded-full px-2.5 text-xs font-normal" onClick={() => onUsar(q)}>{q}</Button>
      ))}
    </div>
  );
}

/** Resultado da busca do seu jeito: lista, com o porquê de cada um (UC-FBI-14). */
function ListaBusca({ exercicios, podeEditar, onEditar }: { exercicios: Exercicio[]; podeEditar: boolean; onEditar: (e: Exercicio) => void }) {
  return (
    <ul className="flex flex-col gap-2.5" data-contract="fisio-biblioteca-busca-resultado">
      {exercicios.map((e) => (
        <li key={e.id} className="grid grid-cols-[96px_minmax(0,1fr)_auto] items-center gap-4 rounded-lg border border-border bg-card p-3">
          <Capa e={e} compacta />
          <div className="min-w-0">
            <p className="m-0 truncate font-semibold">{e.name}</p>
            <p className="m-0 text-sm text-muted-foreground">Apareceu porque: {(e.motivos ?? []).join(' · ')}</p>
          </div>
          <div className="flex items-center gap-3">
            <span className="font-mono text-sm tabular-nums text-muted-foreground">{dose(e)}</span>
            <FavoritoBotao exercicioId={e.id} nome={e.name} favorito={e.favorito} />
            {podeEditar && !e.global && (
              <Button variant="ghost" size="icon" aria-label={`Editar ${e.name}`} onClick={() => onEditar(e)}>
                <Pencil className="size-4" aria-hidden="true" />
              </Button>
            )}
          </div>
        </li>
      ))}
    </ul>
  );
}

/** Capa escura do protótipo: a mídia do exercício, ou o ícone quando ainda não tem. */
function Capa({ e, compacta = false }: { e: Exercicio; compacta?: boolean }) {
  return (
    <div className={`relative overflow-hidden bg-foreground ${compacta ? 'h-[60px] rounded-md' : 'aspect-[2.2/1]'}`}>
      {e.midia ? (
        <MidiaPreview midia={e.midia} nome={e.name} className="h-full rounded-none border-0" />
      ) : (
        <span aria-hidden="true" className="grid h-full place-items-center text-background/40">
          <Dumbbell className={compacta ? 'size-5' : 'size-8'} />
        </span>
      )}
      {!compacta && !e.global && (
        <span className="absolute left-2 top-2 rounded-full bg-background px-2 py-0.5 text-[11px] font-medium text-foreground">Da clínica</span>
      )}
    </div>
  );
}

function Grade({ exercicios, filtros, facetas, podeEditar, onEditar }: {
  exercicios: Exercicio[];
  filtros: Props['filtros'];
  facetas: Facetas;
  podeEditar: boolean;
  onEditar: (e: Exercicio) => void;
}) {
  if (exercicios.length === 0) {
    return (
      <p className="py-8 text-center text-sm text-muted-foreground">
        {filtros.q || filtros.region || filtros.pose || filtros.equipment || filtros.fav ?'Nenhum exercício com esse filtro.' : 'A biblioteca ainda não tem exercícios.'}
      </p>
    );
  }
  return (
    <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4" data-contract="fisio-biblioteca-grade">
      {exercicios.map((e) => (
        <li key={e.id}>
          <Card className="h-full gap-0 overflow-hidden rounded-lg py-0">
            <Capa e={e} />
            <CardHeader className="flex flex-row items-start justify-between gap-2 p-3 pb-1">
              <div className="min-w-0">
                <CardTitle className="text-sm font-medium">{e.name}</CardTitle>
                <p className="m-0 mt-0.5 font-mono text-xs tabular-nums text-muted-foreground">
                  {dose(e)}{e.pose && <span className="font-sans"> · {rotulo(facetas.posicoes, e.pose).toLowerCase()}</span>}
                </p>
              </div>
              <div className="-mr-1 -mt-1 flex shrink-0">
                <FavoritoBotao exercicioId={e.id} nome={e.name} favorito={e.favorito} />
                {podeEditar && !e.global && (
                  <Button variant="ghost" size="icon" aria-label={`Editar ${e.name}`} onClick={() => onEditar(e)}>
                    <Pencil className="size-4" aria-hidden="true" />
                  </Button>
                )}
              </div>
            </CardHeader>
            <CardContent className="flex flex-col gap-2 p-3 pt-1 text-sm">
              <div className="flex flex-wrap gap-1">
                <Badge variant="info">{legivel(e.region)}</Badge>
                <Badge variant="neutral">{legivel(e.type)}</Badge>
                {e.equipment.map((q) => <Badge key={q} variant="success">{q === 'nenhum' ? 'sem material' : rotulo(facetas.equipamentos, q).toLowerCase()}</Badge>)}
                {e.safety_notes.length > 0 && (
                  <Badge variant="warning" title={e.safety_notes.join(' · ')}><TriangleAlert className="size-3" aria-hidden="true" /> atenção<span className="sr-only">: {e.safety_notes.join('; ')}</span></Badge>
                )}
              </div>
              <details className="text-xs text-muted-foreground">
                <summary className="cursor-pointer select-none">Como fazer · {e.steps.length} {e.steps.length === 1 ? 'passo' : 'passos'}</summary>
                <ol className="mt-1 list-decimal pl-5">
                  {e.steps.map((passo, i) => <li key={i}>{passo}</li>)}
                </ol>
                {e.safety_notes.length > 0 && (
                  <ul className="mt-1">
                    {e.safety_notes.map((aviso, i) => <li key={i}>Atenção: {aviso}</li>)}
                  </ul>
                )}
              </details>
            </CardContent>
          </Card>
        </li>
      ))}
    </ul>
  );
}

interface FormExercicio {
  name: string;
  region: string;
  type: string;
  pose: string;
  equipment: string[];
  steps: string;
  synonyms: string;
  default_sets: string;
  default_reps: string;
  default_hold_s: string;
  times_per_day: string;
}

const linhas = (s: string) => s.split('\n').map((l) => l.trim()).filter(Boolean);
const virgulas = (s: string) => s.split(',').map((l) => l.trim()).filter(Boolean);
const inteiro = (s: string) => (s.trim() === '' ? null : Number(s));

function FormularioExercicio({ editando, facetas, onClose }: { editando: Exercicio | null; facetas: Facetas; onClose: () => void }) {
  const form = useForm<FormExercicio>({
    name: editando?.name ?? '',
    region: editando?.region ?? '',
    type: editando?.type ?? '',
    pose: editando?.pose ?? '',
    equipment: editando?.equipment ?? [],
    steps: (editando?.steps ?? []).join('\n'),
    synonyms: (editando?.synonyms ?? []).join(', '),
    default_sets: editando?.default_sets != null ? String(editando.default_sets) : '',
    default_reps: editando?.default_reps != null ? String(editando.default_reps) : '',
    default_hold_s: editando?.default_hold_s != null ? String(editando.default_hold_s) : '',
    times_per_day: String(editando?.times_per_day ?? 1),
  });
  const erros = form.errors as Record<string, string | undefined>;

  const enviar = (ev: FormEvent) => {
    ev.preventDefault();
    form.transform((d) => ({
      name: d.name,
      region: d.region,
      type: d.type,
      pose: d.pose || null,
      equipment: d.equipment,
      steps: linhas(d.steps),
      synonyms: virgulas(d.synonyms),
      default_sets: inteiro(d.default_sets),
      default_reps: inteiro(d.default_reps),
      default_hold_s: inteiro(d.default_hold_s),
      times_per_day: Number(d.times_per_day) || 1,
    }));
    const opcoes = { preserveScroll: true, onSuccess: onClose };
    if (editando) {
      form.put(`/fisio/biblioteca/exercicios/${editando.id}`, opcoes);
    } else {
      form.post('/fisio/biblioteca/exercicios', opcoes);
    }
  };

  const campo = (id: keyof FormExercicio, rotulo: string, extra?: { type?: string; placeholder?: string }) => (
    <div className="flex flex-col gap-1.5">
      <Label htmlFor={`fx-${id}`}>{rotulo}</Label>
      <Input
        id={`fx-${id}`}
        type={extra?.type ?? 'text'}
        placeholder={extra?.placeholder}
        value={form.data[id]}
        onChange={(e) => form.setData(id, e.target.value)}
        aria-invalid={erros[id] ? true : undefined}
        aria-describedby={erros[id] ? `fx-${id}-erro` : undefined}
      />
      <FieldError id={`fx-${id}-erro`}>{erros[id]}</FieldError>
    </div>
  );

  // Fechar com algo digitado (Esc, clique fora, X) pede confirmação antes de descartar.
  const { pedir, dialogo } = useConfirmarAcao();
  const fechar = () => {
    if (!form.isDirty) { onClose(); return; }
    pedir({
      titulo: 'Descartar o que foi digitado?',
      descricao: 'O exercício ainda não foi salvo. Se fechar agora, o que você preencheu se perde.',
      rotuloConfirmar: 'Descartar',
      perigo: true,
      onConfirmar: onClose,
    });
  };

  return (
    <>
    {dialogo}
    <Sheet open onOpenChange={(aberto) => !aberto && fechar()}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-lg">
        <form onSubmit={enviar} className="flex flex-col gap-4">
          <SheetHeader>
            <SheetTitle>{editando ? 'Editar exercício da clínica' : 'Novo exercício da clínica'}</SheetTitle>
            <SheetDescription>Fica visível só para a sua clínica. A biblioteca do oimpresso não muda.</SheetDescription>
          </SheetHeader>
          <div className="flex flex-col gap-4 px-4">
            {campo('name', 'Nome')}
            <div className="grid grid-cols-2 gap-3">
              {campo('region', 'Região', { placeholder: 'ex.: lombar' })}
              {campo('type', 'Objetivo', { placeholder: 'ex.: fortalecimento' })}
            </div>
            <CamposFacetas
              facetas={facetas}
              pose={form.data.pose}
              equipment={form.data.equipment}
              erros={erros}
              onPose={(v) => form.setData('pose', v)}
              onEquipment={(v) => form.setData('equipment', v)}
            />
            <div className="flex flex-col gap-1.5">
              <Label htmlFor="fx-steps">Passos (um por linha)</Label>
              <Textarea id="fx-steps" rows={4} value={form.data.steps} onChange={(e) => form.setData('steps', e.target.value)} />
              <FieldError>{erros.steps}</FieldError>
            </div>
            {campo('synonyms', 'Outros nomes (separados por vírgula)', { placeholder: 'ex.: elevação pélvica' })}
            <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
              {campo('default_sets', 'Séries', { type: 'number' })}
              {campo('default_reps', 'Repetições', { type: 'number' })}
              {campo('default_hold_s', 'Sustentação (s)', { type: 'number' })}
              {campo('times_per_day', 'Vezes ao dia', { type: 'number' })}
            </div>
            {editando && <MidiaCampo exercicioId={editando.id} nome={editando.name} midia={editando.midia} />}
          </div>
          <SheetFooter>
            <Button type="submit" disabled={form.processing}>{form.processing ? 'Salvando…' : editando ? 'Salvar' : 'Cadastrar exercício'}</Button>
          </SheetFooter>
        </form>
      </SheetContent>
    </Sheet>
    </>
  );
}

export default function BibliotecaIndex({ filtros, pode_editar, exercicios, regioes, facetas, busca }: Props) {
  const [q, setQ] = useState(filtros.q);
  const [formulario, setFormulario] = useState<{ editando: Exercicio | null } | null>(null);

  // Estado dos filtros na URL: região, busca, posição, equipamento e "só favoritos" combinam.
  const atual = { region: filtros.region, q: filtros.q, pose: filtros.pose, equipment: filtros.equipment, fav: filtros.fav ? '1' : '' };
  const visitar = (params: Partial<typeof atual>) => {
    const limpo = Object.fromEntries(Object.entries({ ...atual, ...params }).filter(([, v]) => v));
    router.get('/fisio/biblioteca', limpo, { preserveState: true, replace: true });
  };
  const buscar = (e: FormEvent) => {
    e.preventDefault();
    visitar({ q });
  };

  return (
    <div data-screen-label="Fisio · Biblioteca">
      <FisioAreaHeader active="biblioteca"
        title="Biblioteca de exercícios"
        subtitle="Biblioteca do oimpresso e exercícios da clínica. Busque pelo nome ou do seu jeito: região, posição e material."
        actions={pode_editar ? (
          <Button onClick={() => setFormulario({ editando: null })}><Plus className="size-4" aria-hidden="true" /> Novo exercício</Button>
        ) : undefined}
      />
      <div className="flex flex-col gap-4 p-6">
        <div className="flex flex-wrap items-center gap-2">
          <form onSubmit={buscar} className="relative min-w-0 max-w-sm flex-[1_1_260px]" role="search">
            <Search className="pointer-events-none absolute left-2.5 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
            <Input aria-label="Buscar exercício pelo nome" type="search" className="h-8 cw-input-icon-left" placeholder="Buscar por nome, região ou material" value={q} onChange={(e) => setQ(e.target.value)} />
          </form>
          <Deferred data="regioes" fallback={<Skeleton className="h-9 w-48" />}>
            {/* Região em chips (canvas Prescreve Pro · Biblioteca); mesmo filtro `region` de antes. */}
            <div role="group" aria-label="Filtrar por região" className="flex flex-wrap gap-1.5">
              {['', ...(regioes ?? [])].map((r) => (
                <Button
                  key={r || TODAS}
                  type="button"
                  size="sm"
                  variant="outline"
                  aria-pressed={(filtros.region || '') === r}
                  className="h-7 rounded-full px-3 aria-pressed:border-primary aria-pressed:bg-primary/10 aria-pressed:text-primary"
                  onClick={() => visitar({ region: r })}
                >
                  {r ? legivel(r) : 'Todas'}
                </Button>
              ))}
            </div>
          </Deferred>
          <FiltrosFacetas
            facetas={facetas}
            valor={{ pose: filtros.pose, equipment: filtros.equipment, fav: filtros.fav }}
            onChange={(v) => visitar({ pose: v.pose, equipment: v.equipment, fav: v.fav ? '1' : '' })}
          />
        </div>
        {!filtros.q && <Exemplos onUsar={(frase) => { setQ(frase); visitar({ q: frase }); }} />}
        <Deferred data={['exercicios', 'busca']} fallback={<Skeleton className="h-64 w-full rounded-lg" />}>
          {busca && busca.termos.length > 0 ? (
            <>
              <EntendiAssim termos={busca.termos} />
              {(exercicios ?? []).length === 0
                ? <p className="py-8 text-center text-sm text-muted-foreground">Nenhum exercício bate com esses termos.</p>
                : <ListaBusca exercicios={exercicios ?? []} podeEditar={pode_editar} onEditar={(e) => setFormulario({ editando: e })} />}
              <p className="m-0 text-xs text-muted-foreground">
                A busca só descreve exercícios da biblioteca: região, posição, material e o texto digitado. Ela não escolhe o que o paciente deve fazer. Ordem: quantos termos batem, depois nome.
              </p>
            </>
          ) : (
          <Grade
            exercicios={exercicios ?? []}
            filtros={filtros}
            facetas={facetas}
            podeEditar={pode_editar}
            onEditar={(e) => setFormulario({ editando: e })}
          />
          )}
        </Deferred>
      </div>
      {formulario && <FormularioExercicio editando={formulario.editando} facetas={facetas} onClose={() => setFormulario(null)} />}
    </div>
  );
}

BibliotecaIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
