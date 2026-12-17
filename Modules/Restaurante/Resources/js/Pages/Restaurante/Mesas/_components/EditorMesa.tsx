// Cadastro e edição de mesa em gaveta (PT-02, 760px). Os campos são os da Blade `restaurant.table.create/edit`:
// nome e descrição; o local só na criação (a Blade também não deixa trocar o local depois). Grava pelos MESMOS
// endpoints JSON da Blade (POST /modules/tables · PUT /modules/tables/{id}), então vai por fetch, e a lista é
// recarregada depois. Erro de validação (422) volta por campo.
import { router } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import type { Mesa } from '../Index';

export interface Local { id: number; nome: string }
type Erros = Partial<Record<'name' | 'description' | 'location_id' | 'geral', string>>;

const csrf = () => (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';

/** Chama um endpoint JSON da Blade e devolve os erros por campo (vazio = gravou). */
export async function chamarMesa(url: string, method: 'POST' | 'PUT' | 'DELETE', corpo?: object): Promise<Erros> {
  const r = await fetch(url, {
    method, credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
    body: corpo ? JSON.stringify(corpo) : undefined,
  }).catch(() => null);
  const json = (await r?.json().catch(() => null)) as { success?: boolean; msg?: string; errors?: Record<string, string[]> } | null;
  if (r?.status === 422 && json?.errors) {
    return Object.fromEntries(Object.entries(json.errors).map(([k, v]) => [k, v[0]])) as Erros;
  }
  if (!r?.ok || !json?.success) return { geral: json?.msg ?? 'Não foi possível salvar a mesa.' };
  return {};
}

function Campo({ id, rotulo, obrigatorio, erro, children }: { id: string; rotulo: string; obrigatorio?: boolean; erro?: string; children: ReactNode }) {
  return (
    <div className="grid gap-1.5">
      <Label htmlFor={id}>{rotulo}{obrigatorio && <span className="cw-req"> *</span>}</Label>
      {children}
      {erro && <p id={`${id}-erro`} role="alert" className="text-xs text-destructive">{erro}</p>}
    </div>
  );
}

export default function EditorMesa({ mesa, locais, onClose }: { mesa: Mesa | null; locais: Local[]; onClose: () => void }) {
  const [nome, setNome] = useState(mesa?.nome ?? '');
  const [descricao, setDescricao] = useState(mesa?.descricao ?? '');
  const [local, setLocal] = useState(locais.length === 1 ? String(locais[0].id) : '');
  const [erros, setErros] = useState<Erros>({});
  const [salvando, setSalvando] = useState(false);
  const invalido = (c: keyof Erros) => (erros[c] ? { 'aria-invalid': true, 'aria-describedby': `mesa-${c}-erro` } : {});

  async function salvar(e: FormEvent) {
    e.preventDefault();
    setSalvando(true);
    const dados = { name: nome, description: descricao || null };
    const resultado = mesa
      ? await chamarMesa(`/modules/tables/${mesa.id}`, 'PUT', dados)
      : await chamarMesa('/modules/tables', 'POST', { ...dados, location_id: local });
    setSalvando(false);
    setErros(resultado);
    if (Object.keys(resultado).length === 0) router.reload({ only: ['mesas'], onSuccess: onClose });
  }

  return (
    <Sheet open onOpenChange={(o) => { if (!o) onClose(); }}>
      <SheetContent side="right" className="w-full overflow-y-auto sm:max-w-[760px]" data-contract="mesa-editor">
        <form onSubmit={salvar} className="flex h-full flex-col">
          <SheetHeader>
            <SheetTitle>{mesa ? `Editar ${mesa.nome}` : 'Nova mesa'}</SheetTitle>
            <SheetDescription>
              {mesa ? `Local do negócio: ${mesa.local}. O local não muda depois de criada.` : 'Nome e local são obrigatórios.'}
            </SheetDescription>
          </SheetHeader>
          <div className="grid gap-4 px-4">
            {!mesa && (
              <Campo id="mesa-location_id" rotulo="Local do negócio" obrigatorio erro={erros.location_id}>
                <Select value={local} onValueChange={setLocal}>
                  <SelectTrigger id="mesa-location_id" {...invalido('location_id')}><SelectValue placeholder="Escolha o local" /></SelectTrigger>
                  <SelectContent>
                    {locais.map((l) => <SelectItem key={l.id} value={String(l.id)}>{l.nome}</SelectItem>)}
                  </SelectContent>
                </Select>
              </Campo>
            )}
            <Campo id="mesa-name" rotulo="Nome da mesa" obrigatorio erro={erros.name}>
              <Input id="mesa-name" value={nome} onChange={(e) => setNome(e.target.value)} placeholder="Mesa 01" autoFocus {...invalido('name')} />
            </Campo>
            <Campo id="mesa-description" rotulo="Descrição curta" erro={erros.description}>
              <Input id="mesa-description" value={descricao} onChange={(e) => setDescricao(e.target.value)} placeholder="Varanda, 4 lugares" {...invalido('description')} />
            </Campo>
            {erros.geral && <p role="alert" className="text-sm text-destructive">{erros.geral}</p>}
          </div>
          <SheetFooter className="mt-auto">
            <Button type="button" variant="outline" onClick={onClose}>Cancelar</Button>
            <Button type="submit" disabled={salvando}>{salvando ? 'Salvando…' : 'Salvar'}</Button>
          </SheetFooter>
        </form>
      </SheetContent>
    </Sheet>
  );
}
