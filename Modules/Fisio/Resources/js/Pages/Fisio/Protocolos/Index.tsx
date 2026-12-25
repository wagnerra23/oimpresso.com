// @memcofre
//   tela: /fisio/protocolos
//   module: Fisio
//   stories: US-FISIO-006 (UC-FPR-01..05), US-FISIO-072 (forma do protótipo)
//   permissao: fisio.access · copiar e editar exigem fisio.editar
//
// Protocolos-modelo (fonte: prototipo-ui/cowork/Wagner/prototipos/fisio/Protocolos.dc.html).
// Lista à esquerda, protocolo aberto à direita. O modelo do produto é só leitura: a clínica
// copia e edita a cópia. Aplicar a um paciente acontece no editor de programa da ficha.
// A tela não escolhe protocolo para ninguém (ADR 0437 §5, P58).
import AppShellV2 from '@/Layouts/AppShellV2';
import { Deferred, Link, router } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import FisioAreaHeader from '../_components/FisioAreaHeader';
import { legivel } from '../Biblioteca/_components/facetas';
import EmptyState from '@/Components/shared/EmptyState';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Skeleton } from '@/Components/ui/skeleton';
import { Textarea } from '@/Components/ui/textarea';
import { FieldError } from '@/Components/ui/field-state';
import { Search } from 'lucide-react';

interface Item {
  exercicio: string;
  sets: number | null;
  reps: number | null;
  hold_s: number | null;
  times_per_day: number | null;
  notes: string | null;
}
interface Protocolo {
  id: number;
  nome: string;
  regiao: string | null;
  modelo_global: boolean;
  copia_de: number | null;
  notes: string | null;
  itens: Item[];
}
interface Props {
  pode_editar: boolean;
  protocolos?: Protocolo[];
}

const csrf = () => document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';

async function chamar(metodo: 'POST' | 'PUT', url: string, corpo?: unknown) {
  const res = await fetch(url, {
    method: metodo,
    credentials: 'same-origin',
    headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
    body: corpo === undefined ? undefined : JSON.stringify(corpo),
  });
  return { status: res.status, json: (await res.json().catch(() => ({}))) as { id?: number; message?: string; errors?: Record<string, string[]> } };
}

/** Dose compacta do protótipo: "2×10 · 3s · 1×/dia". */
function dose(i: Item): string {
  const series = i.sets ? `${i.sets}×${i.reps ?? ''}` : (i.reps ? `${i.reps}×` : null);
  const partes = [series, i.hold_s ? `${i.hold_s}s` : null, i.times_per_day ? `${i.times_per_day}×/dia` : null];
  return partes.filter(Boolean).join(' · ') || 'dose no programa';
}

/** Rótulo de seção do protótipo: 12px, caixa-alta, muted. */
function Eyebrow({ children, id }: { children: ReactNode; id?: string }) {
  return <h3 id={id} className="m-0 text-xs font-semibold uppercase tracking-wider text-muted-foreground">{children}</h3>;
}

function Edicao({ protocolo, onFim }: { protocolo: Protocolo; onFim: (msg: string) => void }) {
  const [dados, setDados] = useState({ name: protocolo.nome, region: protocolo.regiao ?? '', notes: protocolo.notes ?? '' });
  const [erro, setErro] = useState('');
  const [errosCampo, setErrosCampo] = useState<Record<string, string>>({});
  const [salvando, setSalvando] = useState(false);
  const salvar = async (e: FormEvent) => {
    e.preventDefault();
    if (salvando) return;
    setSalvando(true);
    setErro('');
    try {
      const r = await chamar('PUT', `/fisio/protocolos/${protocolo.id}`, { ...dados, region: dados.region || null, notes: dados.notes || null });
      if (r.status === 200) { onFim('Protocolo salvo.'); return; }
      const porCampo = Object.fromEntries(Object.entries(r.json.errors ?? {}).map(([k, v]) => [k, v[0] ?? '']));
      setErrosCampo(porCampo);
      const solto = Object.entries(porCampo).find(([k]) => !['name', 'region', 'notes'].includes(k))?.[1];
      setErro(solto ?? (Object.keys(porCampo).length ? '' : (r.json.message ?? 'Não foi possível salvar.')));
    } catch {
      setErro('Sem conexão. Confira a internet e tente salvar de novo.');
    } finally {
      setSalvando(false);
    }
  };
  const ligar = (campo: string) => ({
    'aria-invalid': errosCampo[campo] ? true : undefined,
    'aria-describedby': errosCampo[campo] ? `pr-${campo}-erro` : undefined,
  });
  return (
    <form onSubmit={salvar} className="flex flex-col gap-3" data-contract="fisio-protocolo-edicao">
      <div className="grid gap-3 sm:grid-cols-2">
        <div className="flex flex-col gap-1.5">
          <Label htmlFor="pr-nome">Nome</Label>
          <Input id="pr-nome" value={dados.name} onChange={(e) => setDados({ ...dados, name: e.target.value })} {...ligar('name')} />
          <FieldError id="pr-name-erro">{errosCampo.name}</FieldError>
        </div>
        <div className="flex flex-col gap-1.5">
          <Label htmlFor="pr-regiao">Região</Label>
          <Input id="pr-regiao" value={dados.region} onChange={(e) => setDados({ ...dados, region: e.target.value })} {...ligar('region')} />
          <FieldError id="pr-region-erro">{errosCampo.region}</FieldError>
        </div>
      </div>
      <div className="flex flex-col gap-1.5">
        <Label htmlFor="pr-notas">Observações</Label>
        <Textarea id="pr-notas" rows={3} value={dados.notes} onChange={(e) => setDados({ ...dados, notes: e.target.value })} {...ligar('notes')} />
        <FieldError id="pr-notes-erro">{errosCampo.notes}</FieldError>
      </div>
      <FieldError>{erro}</FieldError>
      <div className="flex gap-2">
        <Button type="submit" disabled={salvando}>{salvando ? 'Salvando…' : 'Salvar'}</Button>
        <Button type="button" variant="ghost" onClick={() => onFim('')}>Cancelar</Button>
      </div>
    </form>
  );
}

function Detalhe({ protocolo, numero, podeEditar }: { protocolo: Protocolo; numero: number; podeEditar: boolean }) {
  const [editando, setEditando] = useState(false);
  const [msg, setMsg] = useState('');
  const recarregar = () => router.reload({ only: ['protocolos'] });

  const [copiando, setCopiando] = useState(false);
  // Botão ocupado durante a chamada: duplo clique não cria duas cópias.
  const copiar = async () => {
    if (copiando) return;
    setCopiando(true);
    try {
      const r = await chamar('POST', `/fisio/protocolos/${protocolo.id}/copiar`);
      setMsg(r.status === 201 ? 'Cópia criada na lista da clínica. Edite a cópia.' : (r.json.message ?? 'Não foi possível copiar.'));
      if (r.status === 201) recarregar();
    } catch {
      setMsg('Sem conexão. Confira a internet e tente copiar de novo.');
    } finally {
      setCopiando(false);
    }
  };

  return (
    <div className="flex min-w-0 flex-[2_1_520px] flex-col gap-4" data-contract="fisio-protocolo-detalhe">
      <section className="flex flex-col gap-4 rounded-lg border border-border bg-card p-5">
        <div className="flex flex-wrap items-start justify-between gap-3">
          <div className="flex min-w-0 flex-col gap-1">
            <span className="font-mono text-xs uppercase tracking-wider text-muted-foreground">
              Protocolo {numero} · {protocolo.modelo_global ? 'modelo do produto' : 'da clínica'}{protocolo.regiao ? ` · ${legivel(protocolo.regiao)}` : ''}
            </span>
            <h2 className="m-0 text-xl font-semibold">{protocolo.nome}</h2>
          </div>
          <div className="flex flex-wrap gap-2">
            {podeEditar && protocolo.modelo_global && <Button variant="outline" onClick={copiar} disabled={copiando}>{copiando ? 'Copiando…' : 'Copiar para a clínica'}</Button>}
            {podeEditar && !protocolo.modelo_global && !editando && <Button variant="outline" onClick={() => setEditando(true)}>Editar</Button>}
            <Button asChild><Link href="/fisio/pacientes">Aplicar a um paciente</Link></Button>
          </div>
        </div>
        <p className="m-0 rounded-md bg-muted px-3 py-2 text-sm text-muted-foreground">Modelo de referência. A decisão clínica é do fisioterapeuta.</p>
        {msg && <p role="status" className="m-0 text-sm">{msg}</p>}
        {editando && <Edicao protocolo={protocolo} onFim={(m) => { setEditando(false); setMsg(m); if (m) recarregar(); }} />}
      </section>

      <div className="flex flex-wrap items-stretch gap-4">
        <section className="flex min-w-0 flex-[2_1_320px] flex-col gap-3 rounded-lg border border-border bg-card p-4" aria-labelledby="pr-itens">
          <Eyebrow id="pr-itens">Exercícios · <span className="font-mono tabular-nums">{protocolo.itens.length}</span></Eyebrow>
          {protocolo.itens.length === 0 ? (
            <p className="m-0 text-sm text-muted-foreground">Nenhum exercício deste protocolo está disponível na sua clínica.</p>
          ) : (
            <ul className="m-0 list-none p-0">
              {protocolo.itens.map((i, n) => (
                <li key={n} className="flex items-baseline justify-between gap-3 border-b border-border/60 py-2 text-sm last:border-0">
                  <span className="min-w-0">{i.exercicio}{i.notes && <span className="block text-xs text-muted-foreground">{i.notes}</span>}</span>
                  <span className="shrink-0 text-right font-mono text-xs tabular-nums text-muted-foreground">{dose(i)}</span>
                </li>
              ))}
            </ul>
          )}
        </section>
        {!editando && (
          <section className="flex min-w-0 flex-[1_1_240px] flex-col gap-3 rounded-lg border border-border bg-card p-4" aria-labelledby="pr-logica">
            <Eyebrow id="pr-logica">A lógica à mostra</Eyebrow>
            {protocolo.notes ? (
              <p className="m-0 whitespace-pre-line rounded-md bg-primary/10 px-3 py-2 text-sm text-primary">{protocolo.notes}</p>
            ) : (
              <p className="m-0 text-sm text-muted-foreground">Este protocolo ainda não tem observações escritas.</p>
            )}
            <p className="m-0 mt-auto text-xs text-muted-foreground">Para usar, abra o paciente, crie o programa e aplique o protocolo no editor. A passagem de fase é sempre sua.</p>
          </section>
        )}
      </div>
    </div>
  );
}

function Conteudo({ protocolos, podeEditar }: { protocolos: Protocolo[]; podeEditar: boolean }) {
  const [abertoId, setAbertoId] = useState<number | null>(protocolos[0]?.id ?? null);
  const [busca, setBusca] = useState('');
  const aberto = protocolos.find((p) => p.id === abertoId) ?? protocolos[0];
  // Filtro local por nome ou região (a lista já veio inteira; não pede nada ao servidor).
  const termo = busca.trim().toLocaleLowerCase('pt-BR');
  const visiveis = termo === '' ? protocolos
    : protocolos.filter((p) => `${p.nome} ${p.regiao ?? ''}`.toLocaleLowerCase('pt-BR').includes(termo));

  if (!aberto) {
    return (
      <EmptyState
        title="Nenhum protocolo ainda"
        description="Os modelos do oimpresso aguardam a revisão clínica. Na ficha do paciente, o editor de programa salva um programa como protocolo da clínica."
      />
    );
  }

  return (
    <div className="flex flex-wrap items-start gap-5">
      <section className="min-w-0 max-w-sm flex-[1_1_300px] overflow-hidden rounded-lg border border-border bg-card" data-contract="fisio-protocolos-lista">
        <div className="flex items-center justify-between gap-2 border-b border-border px-4 py-3">
          <Eyebrow><span className="font-mono tabular-nums">{protocolos.length}</span> protocolos</Eyebrow>
          <span className="text-xs text-muted-foreground">do produto e da clínica</span>
        </div>
        <div className="border-b border-border px-4 py-2" role="search">
          <Label htmlFor="pr-busca" className="sr-only">Buscar protocolo por nome ou região</Label>
          <div className="relative">
            <Search className="pointer-events-none absolute left-2.5 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
            <Input id="pr-busca" type="search" className="cw-input-icon-left" placeholder="Buscar por nome ou região" value={busca} onChange={(e) => setBusca(e.target.value)} />
          </div>
          {termo !== '' && <p className="mt-1 text-xs text-muted-foreground" aria-live="polite">{visiveis.length === 1 ? '1 protocolo' : `${visiveis.length} protocolos`} com “{busca.trim()}”</p>}
        </div>
        <nav aria-label="Protocolos">
          {visiveis.length === 0 && <p className="m-0 px-4 py-3 text-sm text-muted-foreground">Nenhum protocolo com esse nome ou região. <button type="button" className="underline" onClick={() => setBusca('')}>Limpar busca</button></p>}
          {visiveis.map((p) => (
            <button
              key={p.id}
              type="button"
              aria-current={p.id === aberto.id ? 'true' : undefined}
              onClick={() => setAbertoId(p.id)}
              className={`relative flex min-h-11 w-full flex-col gap-1 border-b border-border/60 px-4 py-2.5 text-left text-sm last:border-0 ${p.id === aberto.id ? 'bg-primary/10' : 'hover:bg-muted'}`}
            >
              {p.id === aberto.id && <span aria-hidden="true" className="absolute bottom-0 left-0 top-0 w-0.5 bg-primary" />}
              <span className="font-medium"><span className="font-mono tabular-nums text-muted-foreground">{protocolos.indexOf(p) + 1}</span> · {p.nome}</span>
              <span className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                {legivel(p.regiao ?? '')}
                <Badge variant={p.modelo_global ? 'warning' : 'info'}>{p.modelo_global ? 'modelo do produto' : 'da clínica'}</Badge>
              </span>
            </button>
          ))}
        </nav>
      </section>
      <Detalhe key={aberto.id} protocolo={aberto} numero={protocolos.indexOf(aberto) + 1} podeEditar={podeEditar} />
    </div>
  );
}

export default function ProtocolosIndex({ pode_editar, protocolos }: Props) {
  return (
    <div data-screen-label="Fisio · Protocolos">
      <FisioAreaHeader active="protocolos" title="Protocolos-modelo" subtitle="Modelos de referência com a lógica à mostra. A passagem de fase é sempre sua." />
      <div className="p-6">
        <Deferred data="protocolos" fallback={<Skeleton className="h-64 w-full rounded-lg" />}>
          <Conteudo protocolos={protocolos ?? []} podeEditar={pode_editar} />
        </Deferred>
      </div>
    </div>
  );
}

ProtocolosIndex.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
