// Nova categoria / Editar categoria — POST /financeiro/categorias · PUT /financeiro/categorias/{id}
// (UC-CAT-01/02). Lote de QA 2026-12-10: só rótulo, erro, foco e estado — o payload e a validação do
// servidor (UpsertCategoriaRequest) são os mesmos de antes.

import { useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';
import { Sheet, SheetContent, SheetTitle, SheetDescription } from '@/Components/ui/sheet';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Switch } from '@/Components/ui/switch';
import { FieldError, RequiredMark } from '@/Components/ui/field-state';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { toast } from 'sonner';
import { Inline, Stack } from '@/Components/layout';
import { COR_PADRAO, COR_PRESETS } from '../_lib/cores';

interface Categoria {
  id: number;
  nome: string;
  cor: string | null;
  plano_conta_id: number | null;
  tipo: 'receita' | 'despesa' | 'ambos';
  ativo: boolean;
}

interface PlanoConta {
  id: number;
  codigo: string;
  nome: string;
  natureza: string;
}

interface Props {
  categoria: Categoria | null;
  planosConta: PlanoConta[];
  /** id do botão que abriu o painel — recebe o foco ao fechar (null = o Radix devolve ao gatilho). */
  retornoFoco?: string | null;
  onClose: () => void;
}

const ORDEM_CAMPOS: [string, string][] = [
  ['nome', 'cat-nome'], ['cor', 'cat-cor-hex'], ['tipo', 'cat-tipo'], ['plano_conta_id', 'cat-plano'], ['ativo', 'cat-ativo'],
];

const a11yErro = (id: string, erro?: string) =>
  erro ? { 'aria-invalid': true as const, 'aria-describedby': `${id}-erro` } : {};

export function CategoriaSheet({ categoria, planosConta, retornoFoco, onClose }: Props) {
  const isEdit = categoria !== null;

  const form = useForm({
    nome: categoria?.nome ?? '',
    cor: categoria?.cor ?? COR_PADRAO,
    plano_conta_id: categoria?.plano_conta_id?.toString() ?? '',
    tipo: categoria?.tipo ?? 'ambos',
    ativo: categoria?.ativo ?? true,
  });

  const submit = (e: FormEvent) => {
    e.preventDefault();

    const opts = {
      preserveScroll: true,
      onSuccess: () => {
        toast.success(isEdit ? `Categoria "${form.data.nome}" atualizada.` : `Categoria "${form.data.nome}" criada.`);
        onClose();
      },
      onError: (e: Record<string, string>) => {
        const n = Object.keys(e).length;
        toast.error(n === 1 ? 'A categoria não foi salva: confira o campo marcado.' : `A categoria não foi salva: confira os ${n} campos marcados.`);
        const alvo = ORDEM_CAMPOS.find(([campo]) => e[campo]);
        if (alvo) document.getElementById(alvo[1])?.focus();
      },
    };

    if (isEdit) {
      form.put(`/financeiro/categorias/${categoria.id}`, opts);
    } else {
      form.post('/financeiro/categorias', opts);
    }
  };

  // Volta o foco ao botão que abriu o painel. Se o id for de um contêiner (zona do "Nova categoria"),
  // foca o primeiro botão dentro; se já não existir (vazio que sumiu), vai ao "Nova categoria".
  const onCloseAutoFocus = (e: Event) => {
    const achar = (id?: string | null) => {
      const el = id ? document.getElementById(id) : null;
      if (!el) return null;
      return el.matches('button, a, input, [tabindex]') ? el : el.querySelector<HTMLElement>('button, a');
    };
    const alvo = achar(retornoFoco) ?? achar('categorias-nova');
    if (alvo) { e.preventDefault(); alvo.focus(); }
  };

  return (
    <Sheet open onOpenChange={(o) => !o && onClose()}>
      <SheetContent className="w-full sm:max-w-md gap-0 p-0" onCloseAutoFocus={onCloseAutoFocus}>
        <Stack asChild gap={0} className="h-full min-h-0">
        <form onSubmit={submit} noValidate aria-busy={form.processing || undefined}>
          <header className="px-5 py-4 pr-12 border-b">
            <SheetTitle>{isEdit ? `Editar categoria ${categoria.nome}` : 'Nova categoria'}</SheetTitle>
            <SheetDescription>Etiqueta para organizar lançamentos. O vínculo ao plano de contas é opcional.</SheetDescription>
          </header>

          <div className="flex-1 min-h-0 overflow-y-auto px-5 py-4 space-y-5">
            <div>
              <Label htmlFor="cat-nome" className="mb-1.5">Nome<RequiredMark /></Label>
              <Input
                id="cat-nome"
                value={form.data.nome}
                onChange={(e) => form.setData('nome', e.target.value)}
                maxLength={100}
                required
                aria-required="true"
                autoComplete="off"
                placeholder="Ex.: Marketing, Frete"
                autoFocus
                {...a11yErro('cat-nome', form.errors.nome)}
              />
              <FieldError id="cat-nome-erro">{form.errors.nome}</FieldError>
            </div>

            <fieldset aria-describedby={form.errors.cor ? 'cat-cor-erro' : undefined}>
              <legend className="text-sm font-medium mb-1.5">Cor</legend>
              <Inline gap={3}>
                <input
                  id="cat-cor"
                  type="color"
                  aria-label="Escolher a cor no seletor"
                  value={form.data.cor ?? COR_PADRAO}
                  onChange={(e) => form.setData('cor', e.target.value.toUpperCase())}
                  className="h-9 w-14 rounded-md border cursor-pointer bg-background"
                />
                <Input
                  id="cat-cor-hex"
                  aria-label={`Código da cor (hexadecimal, ex.: ${COR_PADRAO})`}
                  value={form.data.cor ?? ''}
                  onChange={(e) => form.setData('cor', e.target.value.toUpperCase())}
                  placeholder={COR_PADRAO}
                  maxLength={7}
                  autoComplete="off"
                  className="font-mono"
                  {...a11yErro('cat-cor', form.errors.cor)}
                />
              </Inline>
              <Inline wrap gap={2} className="mt-2" role="group" aria-label="Cores sugeridas">
                {COR_PRESETS.map(([c, nome]) => {
                  const escolhida = (form.data.cor ?? '').toUpperCase() === c;
                  return (
                    <button
                      key={c}
                      type="button"
                      onClick={() => form.setData('cor', c)}
                      aria-label={`Usar ${nome} (${c})`}
                      aria-pressed={escolhida}
                      title={`${nome} ${c}`}
                      className={`size-6 rounded border transition-transform hover:scale-110 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-1 ${escolhida ? 'ring-2 ring-ring ring-offset-1' : ''}`}
                      style={{ backgroundColor: c }}
                    />
                  );
                })}
              </Inline>
              <FieldError id="cat-cor-erro">{form.errors.cor}</FieldError>
            </fieldset>

            <div>
              <Label htmlFor="cat-tipo" className="mb-1.5">Tipo<RequiredMark /></Label>
              <Select
                value={form.data.tipo}
                onValueChange={(v) => form.setData('tipo', v as 'receita' | 'despesa' | 'ambos')}
              >
                <SelectTrigger id="cat-tipo" aria-required="true" {...a11yErro('cat-tipo', form.errors.tipo)}>
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="receita">Receita</SelectItem>
                  <SelectItem value="despesa">Despesa</SelectItem>
                  <SelectItem value="ambos">Ambos (receita e despesa)</SelectItem>
                </SelectContent>
              </Select>
              <FieldError id="cat-tipo-erro">{form.errors.tipo}</FieldError>
            </div>

            <div>
              <Label htmlFor="cat-plano" className="mb-1.5">Plano de contas (opcional)</Label>
              <Select
                value={form.data.plano_conta_id || 'none'}
                onValueChange={(v) => form.setData('plano_conta_id', v === 'none' ? '' : v)}
              >
                <SelectTrigger id="cat-plano" {...a11yErro('cat-plano', form.errors.plano_conta_id)}>
                  <SelectValue placeholder="Sem vínculo" />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="none">Sem vínculo</SelectItem>
                  {planosConta.map((p) => (
                    <SelectItem key={p.id} value={p.id.toString()}>
                      {p.codigo} — {p.nome}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
              <FieldError id="cat-plano-erro">{form.errors.plano_conta_id}</FieldError>
            </div>

            <Inline align="start" gap={3} className="border-t pt-4">
              <Switch
                id="cat-ativo"
                checked={form.data.ativo}
                onCheckedChange={(c) => form.setData('ativo', c)}
                aria-describedby="cat-ativo-ajuda"
                className="mt-0.5"
              />
              <div>
                <Label htmlFor="cat-ativo" className="cursor-pointer">Categoria ativa</Label>
                <p id="cat-ativo-ajuda" className="text-xs text-muted-foreground mt-0.5 m-0">
                  Inativa, some da escolha nos lançamentos novos e continua nos antigos.
                </p>
                <FieldError id="cat-ativo-erro">{form.errors.ativo}</FieldError>
              </div>
            </Inline>
          </div>

          <Inline justify="end" gap={2} className="px-5 py-3 border-t bg-background">
            <Button type="button" variant="outline" onClick={onClose} disabled={form.processing}>
              Cancelar
            </Button>
            <Button type="submit" disabled={form.processing}>
              {form.processing ? 'Salvando…' : 'Salvar categoria'}
            </Button>
          </Inline>
        </form>
        </Stack>
      </SheetContent>
    </Sheet>
  );
}
