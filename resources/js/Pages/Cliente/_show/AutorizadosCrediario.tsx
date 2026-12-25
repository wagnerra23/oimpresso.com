/**
 * AutorizadosCrediario — quem pode comprar na ficha desta cliente (chave `crediario`).
 * Com a chave desligada o servidor responde `ligado: false` e nada aparece.
 * Do documento entram só os 4 últimos dígitos: o servidor recusa mais que isso.
 */
import { useCallback, useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';

interface Autorizado {
  id: number;
  nome: string;
  parentesco: string | null;
  doc_final: string | null;
}

interface Resposta {
  ligado: boolean;
  autorizados: Autorizado[];
  pode_alterar: boolean;
}

const VAZIO = { nome: '', parentesco: '', doc_final: '' };

const csrf = () => document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';

export default function AutorizadosCrediario({ contactId }: { contactId: number }) {
  const [lista, setLista] = useState<Resposta | null>(null);
  const [form, setForm] = useState(VAZIO);
  const [erro, setErro] = useState<string | null>(null);
  const [enviando, setEnviando] = useState(false);

  const pedir = useCallback(async (caminho: string, metodo = 'GET', corpo?: unknown): Promise<boolean> => {
    const r = await fetch(`/cliente/${contactId}/autorizados${caminho}`, {
      method: metodo,
      headers: {
        'X-Requested-With': 'XMLHttpRequest',
        Accept: 'application/json',
        ...(metodo === 'GET' ? {} : { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf() }),
      },
      credentials: 'same-origin',
      body: corpo ? JSON.stringify(corpo) : undefined,
    });
    const j = (await r.json().catch(() => null)) as (Resposta & { errors?: Record<string, string[]> }) | null;
    if (r.ok && j) {
      setLista(j);
      return true;
    }
    if (metodo !== 'GET') setErro(Object.values(j?.errors ?? {})[0]?.[0] ?? 'Não foi possível salvar. Tente de novo.');
    return false;
  }, [contactId]);

  useEffect(() => {
    setLista(null);
    void pedir('').catch(() => undefined);
  }, [pedir]);

  if (!lista?.ligado) return null;

  const mudar = async (caminho: string, metodo: string, corpo?: unknown) => {
    setErro(null);
    setEnviando(true);
    try {
      return await pedir(caminho, metodo, corpo);
    } catch {
      setErro('Sem conexão. Tente de novo.');
      return false;
    } finally {
      setEnviando(false);
    }
  };

  const incluir = async (e: FormEvent) => {
    e.preventDefault();
    const ok = await mudar('', 'POST', { nome: form.nome, parentesco: form.parentesco || null, doc_final: form.doc_final || null });
    if (ok) setForm(VAZIO);
  };

  return (
    <Stack gap={3} className="border-b border-border p-4" data-testid="autorizados-crediario">
      <h3 className="text-sm font-semibold text-foreground">Quem pode comprar na ficha</h3>
      {lista.autorizados.length === 0 && <p className="text-xs text-muted-foreground">Só a própria cliente.</p>}
      <ul className="text-sm">
        {lista.autorizados.map((a) => (
          <li key={a.id}>
            <Inline justify="between" align="center" gap={3} className="border-b border-border py-1">
              <span>
                {a.nome}
                {a.parentesco ? ` (${a.parentesco})` : ''}
                {a.doc_final ? ` · documento final ${a.doc_final}` : ''}
              </span>
              {lista.pode_alterar && (
                <Button type="button" variant="ghost" size="sm" disabled={enviando} aria-label={`Tirar ${a.nome}`} onClick={() => void mudar(`/${a.id}`, 'DELETE')}>
                  Tirar
                </Button>
              )}
            </Inline>
          </li>
        ))}
      </ul>
      {lista.pode_alterar && (
        <form onSubmit={(e) => void incluir(e)}>
          <Stack gap={2}>
            <Grid fit="xs" gap={2}>
              <Stack gap={1}>
                <Label htmlFor="autorizado-nome">Nome</Label>
                <Input id="autorizado-nome" maxLength={120} required value={form.nome} onChange={(e) => setForm({ ...form, nome: e.target.value })} />
              </Stack>
              <Stack gap={1}>
                <Label htmlFor="autorizado-parentesco">Parentesco</Label>
                <Input id="autorizado-parentesco" maxLength={40} value={form.parentesco} onChange={(e) => setForm({ ...form, parentesco: e.target.value })} />
              </Stack>
              <Stack gap={1}>
                <Label htmlFor="autorizado-doc">4 últimos dígitos do documento</Label>
                <Input id="autorizado-doc" maxLength={4} autoComplete="off" value={form.doc_final} onChange={(e) => setForm({ ...form, doc_final: e.target.value })} />
              </Stack>
            </Grid>
            {erro && (
              <p role="alert" className="text-xs text-destructive">
                {erro}
              </p>
            )}
            <Inline>
              <Button type="submit" size="sm" disabled={enviando}>
                Incluir
              </Button>
            </Inline>
          </Stack>
        </form>
      )}
    </Stack>
  );
}
