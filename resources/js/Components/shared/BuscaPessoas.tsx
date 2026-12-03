// Busca global de pessoas (PR U2 · U2-02 · princípio 3 "busca em qualquer tela"): nome, CPF ou
// telefone. Aparece só no espaço de uma empresa (associação ou clínica) — o AppShellV2 decide — e
// devolve só o que o servidor deixou este usuário ver (`/busca/pessoas`, fonte do módulo dono). Cada
// resultado leva aonde a pessoa pode ir: a ficha única, a ficha da clínica ou, para a Recepção, a
// agenda já com o paciente. Nada clínico na resposta, só o final do celular ou do CPF. Número: os 4
// últimos do celular, o celular completo com DDD ou o CPF completo; número de outro tamanho nem vai ao
// servidor (não compara e não gasta o limite por minuto — o servidor responde 429 quando passa).
import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { Loader2, Search, UserRound } from 'lucide-react';
import { Command, CommandEmpty, CommandGroup, CommandInput, CommandItem, CommandList } from '@/Components/ui/command';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Inline, Stack } from '@/Components/layout';

interface Resultado { id: number; nome: string; detalhe: string; href: string }

/** Só número (sem letra): compara se forem os 4 últimos do celular, o celular completo (10 a 13) ou o CPF/CNPJ (11 ou 14). */
function numeroIncompleto(q: string): boolean {
  if (/\p{L}/u.test(q)) return false;
  const n = q.replace(/\D/g, '').length;
  return !(n === 4 || (n >= 10 && n <= 14));
}

export function BotaoBuscaPessoas({ onAbrir }: { onAbrir: () => void }) {
  return (
    <button
      type="button"
      onClick={onAbrir}
      data-contract="busca-pessoas-botao"
      className="min-h-11 w-full rounded-lg border border-border bg-card px-3 text-left text-base text-muted-foreground hover:border-primary"
    >
      <Inline gap={2}>
        <Search className="size-4 shrink-0" aria-hidden="true" />
        <span>Buscar pessoa por nome, CPF ou telefone</span>
      </Inline>
    </button>
  );
}

export default function BuscaPessoas({ open, onOpenChange }: { open: boolean; onOpenChange: (v: boolean) => void }) {
  const [texto, setTexto] = useState('');
  const [resultados, setResultados] = useState<Resultado[]>([]);
  const [carregando, setCarregando] = useState(false);
  const [aviso, setAviso] = useState<string | null>(null);
  const pedido = useRef<AbortController | null>(null);

  useEffect(() => {
    if (!open) { setTexto(''); setResultados([]); setAviso(null); }
  }, [open]);

  useEffect(() => {
    const q = texto.trim();
    if (q.length < 2 || numeroIncompleto(q)) { setResultados([]); setAviso(null); setCarregando(false); return; }
    setCarregando(true);
    const t = window.setTimeout(() => {
      pedido.current?.abort();
      const ctrl = new AbortController();
      pedido.current = ctrl;
      fetch(`/busca/pessoas?q=${encodeURIComponent(q)}`, { credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, signal: ctrl.signal })
        .then(async (r) => {
          if (r.ok) return r.json();
          if (r.status !== 429) return { resultados: [] };
          const j = (await r.json().catch(() => ({}))) as { message?: string };
          return { resultados: [], aviso: j.message || 'Espere um minuto para buscar por número de novo.' };
        })
        .then((j: { resultados?: Resultado[]; aviso?: string }) => { setResultados(j.resultados ?? []); setAviso(j.aviso ?? null); setCarregando(false); })
        .catch((e: unknown) => { if ((e as { name?: string }).name !== 'AbortError') { setResultados([]); setCarregando(false); } });
    }, 250);
    return () => window.clearTimeout(t);
  }, [texto]);

  const abrir = (r: Resultado) => { onOpenChange(false); router.visit(r.href); };
  const curto = texto.trim().length < 2 || numeroIncompleto(texto.trim());

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="overflow-hidden p-0" data-contract="busca-pessoas">
        <DialogHeader className="sr-only">
          <DialogTitle>Buscar pessoa</DialogTitle>
          <DialogDescription>Nome, CPF ou telefone. Só aparece quem você pode ver.</DialogDescription>
        </DialogHeader>
        <Command shouldFilter={false} label="Nome, CPF ou telefone">
          <CommandInput
            value={texto}
            onValueChange={setTexto}
            placeholder="Nome, CPF ou telefone"
            aria-label="Nome, CPF ou telefone"
            className="h-12 text-base"
          />
          <CommandList className="max-h-[60dvh]">
            {carregando && (
              <Inline gap={2} justify="center" className="py-4 text-base text-muted-foreground"><Loader2 className="size-4 animate-spin" aria-hidden="true" /> Buscando…</Inline>
            )}
            {!carregando && curto && (
              <p className="px-4 py-6 text-center text-base text-muted-foreground">Digite pelo menos 2 letras do nome, os 4 últimos números do celular, o celular completo com DDD ou o CPF completo.</p>
            )}
            {!carregando && !curto && aviso && (
              <p role="status" className="px-4 py-6 text-center text-base">{aviso}</p>
            )}
            {!carregando && !curto && !aviso && (
              <CommandEmpty className="px-4 py-6 text-center text-base">Ninguém encontrado. Confira a grafia ou tente os últimos números do celular.</CommandEmpty>
            )}
            {resultados.length > 0 && (
              <CommandGroup heading="Pessoas">
                {resultados.map((r) => (
                  <CommandItem key={`${r.href}`} value={r.href} onSelect={() => abrir(r)} className="min-h-12 text-base">
                    <Inline gap={2}>
                      <UserRound className="size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                      <Stack gap={0}>
                        <span className="font-medium">{r.nome}</span>
                        <span className="text-muted-foreground">{r.detalhe}</span>
                      </Stack>
                    </Inline>
                  </CommandItem>
                ))}
              </CommandGroup>
            )}
          </CommandList>
        </Command>
      </DialogContent>
    </Dialog>
  );
}
