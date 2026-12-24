// Manda uma peça da venda para a costureira: o que fazer, prazo, quem faz e quanto custa (ou cortesia).
import { useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Textarea } from '@/Components/ui/textarea';
import { Grid, Inline, Stack } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';

export interface VendaDoAjuste { id: number; numero: string; cliente: string; pecas: { linha: number; nome: string; livres: number }[] }
export interface Servico { id: number; nome: string; preco: number }
const CORTESIA = 'CORTESIA';
const DE_FORA = 'DE_FORA';

export default function MandarPeca({ venda, servicos, costureiras, hoje, onFeito, onSair }: {
  venda: VendaDoAjuste; servicos: Servico[]; costureiras: { id: number; nome: string }[]; hoje: string; onFeito: () => void; onSair: () => void;
}) {
  const livres = venda.pecas.filter((p) => p.livres >= 1);
  const [linha, setLinha] = useState(String(livres[0]?.linha ?? ''));
  const [oQue, setOQue] = useState('');
  const [prazo, setPrazo] = useState('');
  const [quem, setQuem] = useState(DE_FORA);
  const [nome, setNome] = useState('');
  const [servico, setServico] = useState(CORTESIA);
  const [valor, setValor] = useState(0);
  const [erro, setErro] = useState('');
  const [ocupado, setOcupado] = useState(false);
  const escolherServico = (v: string) => { setServico(v); setValor(servicos.find((s) => String(s.id) === v)?.preco ?? 0); };

  async function mandar() {
    setOcupado(true);
    const r = await enviarJson('/loja/ajustes', {
      linha: Number(linha), o_que: oQue, prazo, costureira_id: quem === DE_FORA ? null : Number(quem), costureira: quem === DE_FORA ? nome : null,
      servico_id: servico === CORTESIA ? null : Number(servico), valor: servico === CORTESIA ? 0 : valor,
    });
    setOcupado(false);
    if (!r.ok) { setErro(Object.values(r.erros)[0] ?? ''); return; }
    onFeito();
  }
  const escolha = (id: string, rotulo: string, v: string, set: (x: string) => void, itens: [string, string][]) => (
    <Stack gap={1} align="stretch"><Label htmlFor={id}>{rotulo}</Label>
      <Select value={v} onValueChange={set}><SelectTrigger id={id}><SelectValue /></SelectTrigger><SelectContent>{itens.map(([k, n]) => <SelectItem key={k} value={k}>{n}</SelectItem>)}</SelectContent></Select>
    </Stack>
  );

  return (
    <Card>
      <CardHeader><CardTitle className="text-base">Venda {venda.numero} · {venda.cliente}</CardTitle></CardHeader>
      <CardContent>
        {livres.length === 0 ? <p className="text-sm">Todas as peças desta venda já estão em ajuste ou foram devolvidas.</p> : (
          <Stack gap={3} align="stretch">
            <Grid fit="sm" gap={3}>
              {escolha('aj-peca', 'Peça', linha, setLinha, livres.map((p) => [String(p.linha), p.nome]))}
              <Stack gap={1} align="stretch"><Label htmlFor="aj-prazo">Pronto até</Label><Input id="aj-prazo" type="date" min={hoje} value={prazo} onChange={(e) => setPrazo(e.target.value)} /></Stack>
            </Grid>
            <Stack gap={1} align="stretch"><Label htmlFor="aj-oque">O que fazer</Label><Textarea id="aj-oque" rows={2} placeholder="Ex.: bainha, deixar com 98 cm" value={oQue} onChange={(e) => setOQue(e.target.value)} /></Stack>
            <Grid fit="sm" gap={3}>
              {escolha('aj-quem', 'Costureira', quem, setQuem, [[DE_FORA, 'De fora da loja'], ...costureiras.map((c): [string, string] => [String(c.id), c.nome])])}
              {quem === DE_FORA && <Stack gap={1} align="stretch"><Label htmlFor="aj-nome">Nome da costureira</Label><Input id="aj-nome" value={nome} onChange={(e) => setNome(e.target.value)} /></Stack>}
              {escolha('aj-serv', 'Cobrança', servico, escolherServico, [[CORTESIA, 'Cortesia da loja'], ...servicos.map((s): [string, string] => [String(s.id), s.nome])])}
              {servico !== CORTESIA && <Stack gap={1} align="stretch"><Label htmlFor="aj-valor">Valor</Label><NumericInputPtBR id="aj-valor" value={valor} onChange={setValor} /></Stack>}
            </Grid>
            {servicos.length === 0 && <p className="text-xs text-muted-foreground">Para cobrar, cadastre o ajuste como produto sem controle de estoque (ex.: Bainha).</p>}
            {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
          </Stack>
        )}
        <Inline gap={2} wrap className="mt-3">
          {livres.length > 0 && <Button type="button" disabled={ocupado || !prazo || oQue.trim().length < 3 || (servico !== CORTESIA && valor <= 0)} onClick={() => void mandar()}>Mandar para a costureira</Button>}
          <Button type="button" variant="ghost" onClick={onSair}>Fechar</Button>
        </Inline>
      </CardContent>
    </Card>
  );
}
