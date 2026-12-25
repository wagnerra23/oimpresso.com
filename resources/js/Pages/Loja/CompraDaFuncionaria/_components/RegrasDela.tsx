// Desconto e limite de cada funcionária (só quem altera usuário).
import { useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Label } from '@/Components/ui/label';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Grid, Inline, Stack } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';
import EscolherCliente, { type ClienteEscolhido } from '../../_shared/EscolherCliente';
import type { Funcionaria } from '../Index';

export default function RegrasDela({ usuarios, funcionarias, onSalvo }: { usuarios: { id: number; nome: string }[]; funcionarias: Funcionaria[]; onSalvo: () => void }) {
  const [quem, setQuem] = useState('');
  const [desconto, setDesconto] = useState(0);
  const [limite, setLimite] = useState(0);
  const [cliente, setCliente] = useState<ClienteEscolhido | null>(null);
  const [aviso, setAviso] = useState('');
  const ja = funcionarias.find((f) => String(f.user_id) === quem);
  const escolher = (id: string) => { const f = funcionarias.find((x) => String(x.user_id) === id); setQuem(id); setDesconto(f?.desconto_pct ?? 0); setLimite(f?.limite ?? 0); setCliente(null); setAviso(''); };
  async function salvar() {
    const r = await enviarJson('/loja/compra-da-funcionaria/regras', { user_id: Number(quem), desconto_pct: desconto, limite, contact_id: cliente?.id ?? null });
    setAviso(r.ok ? 'Salvo.' : Object.values(r.erros)[0] ?? '');
    if (r.ok) onSalvo();
  }
  return (
    <Card>
      <CardHeader><CardTitle className="text-base">Desconto e limite</CardTitle></CardHeader>
      <CardContent>
        <Stack gap={3} align="stretch">
          <Grid fit="sm" gap={3}>
            <Stack gap={1} align="stretch"><Label htmlFor="rf-quem">Funcionária</Label>
              <Select value={quem} onValueChange={escolher}><SelectTrigger id="rf-quem"><SelectValue placeholder="Escolha" /></SelectTrigger><SelectContent>{usuarios.map((u) => <SelectItem key={u.id} value={String(u.id)}>{u.nome}</SelectItem>)}</SelectContent></Select></Stack>
            <Stack gap={1} align="stretch"><Label htmlFor="rf-desc">Desconto (%)</Label><NumericInputPtBR id="rf-desc" value={desconto} onChange={setDesconto} /></Stack>
            <Stack gap={1} align="stretch"><Label htmlFor="rf-lim">Limite para a folha</Label><NumericInputPtBR id="rf-lim" value={limite} onChange={setLimite} /></Stack>
          </Grid>
          {quem && !ja && <EscolherCliente url="/loja/compra-da-funcionaria/clientes" valor={cliente} onChange={setCliente} rotulo="Já tem cadastro de cliente? (em branco, criamos um)" />}
          <Inline gap={2} wrap><Button type="button" variant="outline" disabled={!quem || desconto > 100} onClick={() => void salvar()}>Salvar regra</Button>{aviso && <p role="status" className="text-sm">{aviso}</p>}</Inline>
        </Stack>
      </CardContent>
    </Card>
  );
}
