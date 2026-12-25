import { useEffect, useState, type FormEvent } from 'react';
import { router } from '@inertiajs/react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Skeleton } from '@/Components/ui/skeleton';
import { Inline, Stack } from '@/Components/layout';

interface Linha { empresa: string; business_id: number; vendido: number | null; a_receber: number | null; motivo: string | null }
interface Situacao {
  outras: { id: number; business_id: number; empresa: string; usuario: string }[];
  somado: { linhas: Linha[]; vendido: number; a_receber: number } | null;
}
type Resposta = Partial<Situacao> & { message?: string };

const dinheiro = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
const valor = (v: number | null) => (v === null ? '—' : dinheiro.format(v));

async function chamar(caminho: string, metodo: 'GET' | 'POST' | 'DELETE', corpo?: Record<string, string>): Promise<{ ok: boolean; dados: Resposta }> {
  const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
  try {
    const r = await fetch(`/minhas-empresas${caminho}`, {
      method: metodo,
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
      body: corpo ? JSON.stringify(corpo) : undefined,
    });
    return { ok: r.ok, dados: (await r.json().catch(() => ({}))) as Resposta };
  } catch {
    return { ok: false, dados: { message: 'Sem conexão. Tente de novo.' } };
  }
}

/** Logins da própria pessoa em outras empresas: ligar, trocar sem sair e ver o mês somado. */
export function MinhasEmpresas() {
  const [s, setS] = useState<Situacao | null>(null);
  const [usuario, setUsuario] = useState('');
  const [senha, setSenha] = useState('');
  const [erro, setErro] = useState<string | null>(null);
  const [ocupado, setOcupado] = useState(false);

  const receber = (r: { ok: boolean; dados: Resposta }) => {
    if (r.ok && r.dados.outras) { setS({ outras: r.dados.outras, somado: r.dados.somado ?? null }); setErro(null); return true; }
    setErro(r.dados.message ?? 'Não foi possível agora. Tente de novo.');
    return false;
  };
  useEffect(() => { void chamar('', 'GET').then(receber); }, []);

  const ligar = async (e: FormEvent) => {
    e.preventDefault();
    setOcupado(true);
    if (receber(await chamar('', 'POST', { usuario, senha }))) setUsuario('');
    setSenha('');
    setOcupado(false);
  };
  const desligar = async (id: number) => {
    setOcupado(true);
    receber(await chamar(`/${id}`, 'DELETE'));
    setOcupado(false);
  };

  if (!s && !erro) return <Skeleton className="h-24 w-full" />;

  return (
    <Stack gap={4} data-contract="minhas-empresas">
      {s?.outras.length ? (
        <ul className="divide-y rounded-md border">
          {s.outras.map((e) => (
            <li key={e.id} className="flex flex-wrap items-center justify-between gap-2 p-3">
              <div className="min-w-0"><p className="truncate text-sm font-medium">{e.empresa}</p><p className="text-xs text-muted-foreground">{e.usuario}</p></div>
              <Inline gap={2}>
                <Button type="button" size="sm" onClick={() => router.post(`/minhas-empresas/${e.business_id}/entrar`)}>Entrar</Button>
                <Button type="button" size="sm" variant="outline" disabled={ocupado} aria-label={`Desligar ${e.empresa}`} onClick={() => void desligar(e.id)}>Desligar</Button>
              </Inline>
            </li>
          ))}
        </ul>
      ) : null}

      {s?.somado ? (
        <div className="overflow-x-auto">
          <table className="w-full text-sm">
            <caption className="pb-2 text-left text-xs text-muted-foreground">Este mês, somado</caption>
            <thead className="text-left text-xs text-muted-foreground"><tr><th className="py-1 font-medium">Empresa</th><th className="py-1 text-right font-medium">Vendido</th><th className="py-1 text-right font-medium">A receber</th></tr></thead>
            <tbody>
              {s.somado.linhas.map((l) => (
                <tr key={l.business_id} className="border-t">
                  <td className="py-2">{l.empresa}{l.motivo ? <span className="block text-xs text-muted-foreground">{l.motivo}</span> : null}</td>
                  <td className="py-2 text-right tabular-nums">{valor(l.vendido)}</td>
                  <td className="py-2 text-right tabular-nums">{valor(l.a_receber)}</td>
                </tr>
              ))}
            </tbody>
            <tfoot><tr className="border-t font-medium"><td className="py-2">Total</td><td className="py-2 text-right tabular-nums">{valor(s.somado.vendido)}</td><td className="py-2 text-right tabular-nums">{valor(s.somado.a_receber)}</td></tr></tfoot>
          </table>
        </div>
      ) : null}

      <form onSubmit={(e) => void ligar(e)}>
        <Stack gap={3}>
          <p className="text-sm">Tem login em outra empresa? Ligue aqui e troque sem sair. A outra empresa também precisa ter liberado.</p>
          <div className="grid gap-3 sm:grid-cols-2">
            <div className="space-y-1"><Label htmlFor="outra-usuario">Usuário da outra empresa</Label><Input id="outra-usuario" autoComplete="off" value={usuario} onChange={(e) => setUsuario(e.target.value)} /></div>
            <div className="space-y-1"><Label htmlFor="outra-senha">Senha dele</Label><Input id="outra-senha" type="password" autoComplete="off" value={senha} onChange={(e) => setSenha(e.target.value)} /></div>
          </div>
          {erro ? <p role="alert" className="text-sm text-destructive">{erro}</p> : null}
          <div><Button type="submit" size="sm" variant="outline" disabled={ocupado || !usuario || !senha}>Ligar login</Button></div>
        </Stack>
      </form>
    </Stack>
  );
}
