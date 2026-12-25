import { useState, type FormEvent } from 'react';
import { router } from '@inertiajs/react';
import QRCode from 'react-qr-code';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Grid, Inline, Stack } from '@/Components/layout';

export interface EstadoDoFator { ligado: boolean; exigido: boolean; codigos_restantes: number; codigos_novos: string[] | null }
interface Resposta { success?: boolean; msg?: string; segredo?: string; endereco?: string; codigos?: string[] }

async function pedir(acao: string, corpo: Record<string, string>): Promise<Resposta> {
  const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
  try {
    const r = await fetch(`/perfil/segundo-fator/${acao}`, {
      method: 'POST',
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
      body: JSON.stringify(corpo),
    });
    return (await r.json()) as Resposta;
  } catch {
    return { success: false, msg: 'Sem conexão. Tente de novo.' };
  }
}

/** Ligar, desligar e códigos de reserva do segundo fator da própria pessoa. */
export function SegundoFator({ estado }: { estado: EstadoDoFator }) {
  const [senha, setSenha] = useState('');
  const [codigo, setCodigo] = useState('');
  const [novo, setNovo] = useState<{ segredo: string; endereco: string } | null>(null);
  const [codigos, setCodigos] = useState<string[] | null>(estado.codigos_novos);
  const [erro, setErro] = useState<string | null>(null);
  const [ocupado, setOcupado] = useState(false);

  const fazer = async (acao: string, corpo: Record<string, string>) => {
    setOcupado(true);
    setErro(null);
    const r = await pedir(acao, corpo);
    setOcupado(false);
    if (!r.success) { setErro(r.msg ?? 'Não foi possível agora. Tente de novo.'); return; }
    setSenha('');
    if (r.segredo && r.endereco) setNovo({ segredo: r.segredo, endereco: r.endereco });
    if (r.codigos) { setCodigos(r.codigos); setNovo(null); setCodigo(''); }
    if (acao !== 'preparar') router.reload({ only: ['segundo_fator'] });
  };

  if (codigos) {
    return (
      <Stack gap={3} data-contract="codigos-de-reserva">
        <p className="text-sm">Guarde estes códigos fora do celular. Cada um entra uma vez, e eles não aparecem de novo.</p>
        <Grid asChild cols={2} className="gap-x-6 gap-y-1 rounded-md bg-muted/50 p-3 font-mono text-sm"><ul>{codigos.map((c) => <li key={c}>{c}</li>)}</ul></Grid>
        <Inline gap={2}>
          <Button type="button" size="sm" variant="outline" onClick={() => void navigator.clipboard?.writeText(codigos.join('\n'))}>Copiar</Button>
          <Button type="button" size="sm" onClick={() => setCodigos(null)}>Já guardei</Button>
        </Inline>
      </Stack>
    );
  }

  if (novo) {
    return (
      <form onSubmit={(e: FormEvent) => { e.preventDefault(); void fazer('ligar', { codigo }); }}>
        <Stack gap={3}>
          <p className="text-sm">Leia o código no aplicativo autenticador e digite os 6 números que aparecerem.</p>
          <div className="w-fit rounded-md bg-white p-3"><QRCode value={novo.endereco} size={168} title="Código para o aplicativo autenticador" /></div>
          <p className="text-xs text-muted-foreground">Ou digite a chave: <span className="break-all font-mono text-foreground">{novo.segredo}</span></p>
          <div className="max-w-40 space-y-1"><Label htmlFor="fator-codigo">Código</Label>
            <Input id="fator-codigo" inputMode="numeric" autoComplete="one-time-code" autoFocus maxLength={7} value={codigo} onChange={(e) => setCodigo(e.target.value)} /></div>
          {erro ? <p role="alert" className="text-sm text-destructive">{erro}</p> : null}
          <Inline gap={2}><Button type="submit" size="sm" disabled={ocupado}>Ligar</Button><Button type="button" size="sm" variant="outline" onClick={() => setNovo(null)}>Cancelar</Button></Inline>
        </Stack>
      </form>
    );
  }

  return (
    <form onSubmit={(e: FormEvent) => { e.preventDefault(); void fazer(estado.ligado ? 'codigos' : 'preparar', { senha }); }} data-contract="segundo-fator">
      <Stack gap={3}>
        <p className="text-sm">{estado.ligado ? `Ligado. Restam ${estado.codigos_restantes} códigos de reserva.` : 'Desligado. Com ele, a senha sozinha não abre a sua conta.'}</p>
        <div className="max-w-xs space-y-1"><Label htmlFor="fator-senha">Sua senha</Label>
          <Input id="fator-senha" type="password" autoComplete="current-password" value={senha} onChange={(e) => setSenha(e.target.value)} /></div>
        {erro ? <p role="alert" className="text-sm text-destructive">{erro}</p> : null}
        <Inline gap={2}>
          <Button type="submit" size="sm" disabled={ocupado || !senha}>{estado.ligado ? 'Gerar novos códigos' : 'Ligar segundo fator'}</Button>
          {estado.ligado && !estado.exigido ? <Button type="button" size="sm" variant="outline" disabled={ocupado || !senha} onClick={() => void fazer('desligar', { senha })}>Desligar</Button> : null}
        </Inline>
      </Stack>
    </form>
  );
}
