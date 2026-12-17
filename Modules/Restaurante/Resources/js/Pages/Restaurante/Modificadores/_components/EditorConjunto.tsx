// Cadastro e edição de conjunto de modificadores em gaveta (PT-02, 760px). Campos da Blade
// `restaurant.modifier_sets.create/edit`: nome do conjunto e linhas de modificador (nome + preço).
//
// PREÇO (regra mestre de valor): a gaveta NÃO converte o preço. Ela manda o TEXTO digitado, como o input da Blade, e o
// ProductUtil o lê com Util::num_uf — o mesmo caminho, a mesma conta. Na edição, o preço do banco ("2.5000") é mostrado
// em pt-BR SEM arredondar ("2,5"), para que salvar sem mexer devolva o mesmo valor (UC-MODIF-06).
//
// Grava pelos MESMOS endpoints da Blade (POST /modules/modifiers · PUT /modules/modifiers/{id}); a edição carrega o
// conjunto em JSON de GET /modules/modifiers/{id}/edit. Remover uma linha que já tem venda ou compra é recusado pelo
// ProductUtil, e a gaveta mostra a mensagem.
import { router } from '@inertiajs/react';
import { useEffect, useState, type FormEvent } from 'react';
import { Plus, Trash2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { precoParaTela } from './precoModificador';

interface Linha { chave: string; id: number | null; nome: string; preco: string }
type Erros = Record<string, string>;

const csrf = () => (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';
const cabecalhos = () => ({ 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' });

let seq = 0;
const novaLinha = (): Linha => ({ chave: `n${++seq}`, id: null, nome: '', preco: '' });

/** Chama um endpoint JSON da Blade e devolve os erros por campo (vazio = gravou). */
export async function chamarConjunto(url: string, method: 'POST' | 'PUT' | 'DELETE', corpo?: object): Promise<Erros> {
  const r = await fetch(url, { method, credentials: 'same-origin', headers: cabecalhos(), body: corpo ? JSON.stringify(corpo) : undefined }).catch(() => null);
  const json = (await r?.json().catch(() => null)) as { success?: number | boolean; msg?: string; errors?: Record<string, string[]> } | null;
  if (r?.status === 422 && json?.errors) return Object.fromEntries(Object.entries(json.errors).map(([k, v]) => [k, v[0]]));
  if (!r?.ok || !json?.success) return { geral: json?.msg ?? 'Não foi possível salvar o conjunto.' };
  return {};
}

export default function EditorConjunto({ conjuntoId, onClose }: { conjuntoId: number | null; onClose: () => void }) {
  const [nome, setNome] = useState('');
  const [linhas, setLinhas] = useState<Linha[]>(conjuntoId ? [] : [novaLinha()]);
  const [carregando, setCarregando] = useState(conjuntoId !== null);
  const [erros, setErros] = useState<Erros>({});
  const [salvando, setSalvando] = useState(false);

  useEffect(() => {
    if (conjuntoId === null) return;
    fetch(`/modules/modifiers/${conjuntoId}/edit`, { credentials: 'same-origin', headers: cabecalhos() })
      .then((r) => (r.ok ? r.json() : Promise.reject()))
      .then((c: { nome: string; modificadores: { id: number; nome: string; preco: string }[] }) => {
        setNome(c.nome);
        setLinhas(c.modificadores.map((m) => ({ chave: `e${m.id}`, id: m.id, nome: m.nome, preco: precoParaTela(m.preco) })));
      })
      .catch(() => setErros({ geral: 'Não foi possível abrir o conjunto.' }))
      .finally(() => setCarregando(false));
  }, [conjuntoId]);

  const mudar = (chave: string, campo: 'nome' | 'preco', valor: string) =>
    setLinhas((ls) => ls.map((l) => (l.chave === chave ? { ...l, [campo]: valor } : l)));

  /** Erro do campo da linha, pela chave que o Laravel devolve (modifier_name.0 · modifier_price_edit.12). */
  const erroDa = (l: Linha, campo: 'nome' | 'preco') => {
    const base = campo === 'nome' ? 'modifier_name' : 'modifier_price';
    if (l.id !== null) return erros[`${base}_edit.${l.id}`];
    return erros[`${base}.${linhas.filter((x) => x.id === null).indexOf(l)}`];
  };

  async function salvar(e: FormEvent) {
    e.preventDefault();
    setSalvando(true);
    const novas = linhas.filter((l) => l.id === null);
    const existentes = linhas.filter((l) => l.id !== null);
    // O preço vai como o texto digitado (ver o cabeçalho): o servidor faz a mesma leitura que faz para a Blade.
    const corpo = conjuntoId === null
      ? { name: nome, modifier_name: novas.map((l) => l.nome), modifier_price: novas.map((l) => l.preco) }
      : {
          name: nome,
          modifier_name_edit: Object.fromEntries(existentes.map((l) => [l.id, l.nome])),
          modifier_price_edit: Object.fromEntries(existentes.map((l) => [l.id, l.preco])),
          modifier_name: novas.map((l) => l.nome),
          modifier_price: novas.map((l) => l.preco),
        };
    const r = conjuntoId === null
      ? await chamarConjunto('/modules/modifiers', 'POST', corpo)
      : await chamarConjunto(`/modules/modifiers/${conjuntoId}`, 'PUT', corpo);
    setSalvando(false);
    setErros(r);
    if (Object.keys(r).length === 0) router.reload({ only: ['conjuntos'], onSuccess: onClose });
  }

  return (
    <Sheet open onOpenChange={(o) => { if (!o) onClose(); }}>
      <SheetContent side="right" className="w-full overflow-y-auto sm:max-w-[760px]" data-contract="modificador-editor">
        <form onSubmit={salvar} className="flex h-full flex-col">
          <SheetHeader>
            <SheetTitle>{conjuntoId ? `Editar ${nome || 'conjunto'}` : 'Novo conjunto de modificadores'}</SheetTitle>
            <SheetDescription>Cada modificador vira uma opção do item no PDV, com o preço somado à venda.</SheetDescription>
          </SheetHeader>
          {carregando ? <p className="px-4 text-sm text-muted-foreground">Carregando o conjunto…</p> : (
            <div className="grid gap-4 px-4">
              <div className="grid gap-1.5">
                <Label htmlFor="conjunto-nome">Nome do conjunto<span className="cw-req"> *</span></Label>
                <Input id="conjunto-nome" value={nome} onChange={(e) => setNome(e.target.value)} placeholder="Acabamentos" autoFocus
                  aria-invalid={erros.name ? true : undefined} aria-describedby={erros.name ? 'conjunto-nome-erro' : undefined} />
                {erros.name && <p id="conjunto-nome-erro" role="alert" className="text-xs text-destructive">{erros.name}</p>}
              </div>

              <fieldset className="grid gap-2" data-contract="modificador-linhas">
                <legend className="mb-1 text-sm font-medium">Modificadores<span className="cw-req"> *</span></legend>
                {linhas.map((l, i) => (
                  <div key={l.chave} className="grid grid-cols-[1fr_9rem_auto] items-start gap-2">
                    <div>
                      <Input aria-label={`Nome do modificador ${i + 1}`} value={l.nome} placeholder="Ilhós" onChange={(e) => mudar(l.chave, 'nome', e.target.value)}
                        aria-invalid={erroDa(l, 'nome') ? true : undefined} />
                      {erroDa(l, 'nome') && <p role="alert" className="text-xs text-destructive">{erroDa(l, 'nome')}</p>}
                    </div>
                    <div>
                      <Input aria-label={`Preço do modificador ${i + 1}`} inputMode="decimal" value={l.preco} placeholder="0,00"
                        onChange={(e) => mudar(l.chave, 'preco', e.target.value)} aria-invalid={erroDa(l, 'preco') ? true : undefined} />
                      {erroDa(l, 'preco') && <p role="alert" className="text-xs text-destructive">{erroDa(l, 'preco')}</p>}
                    </div>
                    <Button type="button" variant="ghost" size="icon" aria-label={`Remover o modificador ${i + 1}`} disabled={linhas.length === 1}
                      onClick={() => setLinhas((ls) => ls.filter((x) => x.chave !== l.chave))}><Trash2 className="size-4" /></Button>
                  </div>
                ))}
                {erros.modifier_name && <p role="alert" className="text-xs text-destructive">{erros.modifier_name}</p>}
                <div><Button type="button" variant="outline" size="sm" onClick={() => setLinhas((ls) => [...ls, novaLinha()])}><Plus className="size-4" /> Adicionar modificador</Button></div>
              </fieldset>
              {erros.geral && <p role="alert" className="text-sm text-destructive">{erros.geral}</p>}
            </div>
          )}
          <SheetFooter className="mt-auto">
            <Button type="button" variant="outline" onClick={onClose}>Cancelar</Button>
            <Button type="submit" disabled={salvando || carregando}>{salvando ? 'Salvando…' : 'Salvar'}</Button>
          </SheetFooter>
        </form>
      </SheetContent>
    </Sheet>
  );
}
