// A lista da leitora de RFID, colada ou por arquivo (UC-VLOJ-566 a 568). Cada etiqueta conta uma vez; a desconhecida se liga aqui.
import { useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { Inline, Stack } from '@/Components/layout';
import { enviar } from '@/Pages/SellReturn/Ocorrencias/_components/ocorrencia';

interface Grupo { variation_id: number; nome: string; quantidade: number }
interface Leitura { contadas: number; repetidas: number; pecas: Grupo[]; fora_do_setor: Grupo[]; desconhecidas: string[] }
const quantas = (n: number, uma: string, varias: string) => `${n.toLocaleString('pt-BR')} ${n === 1 ? uma : varias}`;

export default function LeituraRfid({ url, onContou }: { url: string; onContou: () => void }) {
  const [texto, setTexto] = useState('');
  const [lida, setLida] = useState<Leitura | null>(null);
  const [codigo, setCodigo] = useState('');
  const [aviso, setAviso] = useState<{ texto: string; erro: boolean; trocar?: boolean } | null>(null);
  const [ocupado, setOcupado] = useState(false);

  async function contar(t: string) {
    setOcupado(true);
    const r = await enviar<{ leitura: Leitura }>(`${url}/rfid`, 'POST', { texto: t });
    setOcupado(false);
    if (!r.ok || !r.dados) { setAviso({ texto: r.mensagem, erro: true }); return; }
    const l = r.dados.leitura;
    setLida(l); setTexto('');
    setAviso({ texto: `${quantas(l.contadas, 'peça contada', 'peças contadas')}${l.repetidas ? `, ${quantas(l.repetidas, 'etiqueta já tinha sido lida', 'etiquetas já tinham sido lidas')}` : ''}.`, erro: false });
    if (l.contadas > 0) onContou();
  }
  // Liga as desconhecidas à peça e já conta.
  async function ligar(trocar: boolean) {
    const etiquetas = lida?.desconhecidas.length ? lida.desconhecidas.join('\n') : texto;
    setOcupado(true);
    const r = await enviar<{ ligadas: number; nome: string }>(`${url}/rfid/ligar`, 'POST', { texto: etiquetas, codigo: codigo.trim(), trocar });
    setOcupado(false);
    if (!r.ok || !r.dados) { setAviso({ texto: r.mensagem, erro: true, trocar: !trocar && /outra peça/.test(r.mensagem) }); return; }
    setCodigo('');
    await contar(etiquetas);
  }
  const paraLigar = (lida?.desconhecidas.length ?? 0) > 0 || texto.trim() !== '';

  return (
    <Card data-contract="rfid">
      <CardHeader>
        <CardTitle className="text-sm">Leitora de RFID</CardTitle>
        <CardDescription>Cole a lista da leitora ou escolha o arquivo dela (CSV ou texto). A mesma etiqueta nunca conta duas vezes. Não passe o leitor de código de barras nas mesmas peças.</CardDescription>
      </CardHeader>
      <CardContent>
        <Stack gap={3} align="stretch">
          <Stack gap={1} align="stretch"><Label htmlFor="rfid-texto">Etiquetas lidas</Label><Textarea id="rfid-texto" rows={3} className="font-mono" value={texto} onChange={(e) => setTexto(e.target.value)} placeholder="3034257BF7194E4000001A85" /></Stack>
          <Inline gap={2} wrap>
            <Button type="button" disabled={ocupado || !texto.trim()} onClick={() => void contar(texto)}>Contar etiquetas</Button>
            <Input type="file" accept=".csv,.txt" aria-label="Arquivo da leitora" className="w-auto" onChange={(e) => { const a = e.target.files?.[0]; if (a) void a.text().then(setTexto); }} />
          </Inline>
          {aviso && <p role={aviso.erro ? 'alert' : 'status'} className={`text-sm ${aviso.erro ? 'text-destructive' : 'text-foreground'}`}>{aviso.texto}</p>}
          {aviso?.trocar && <Button type="button" size="sm" variant="outline" className="self-start" onClick={() => void ligar(true)}>Passar para esta peça mesmo assim</Button>}
          {lida && lida.fora_do_setor.length > 0 && <p className="text-sm text-muted-foreground">Fora do setor, não contadas: {lida.fora_do_setor.map((g) => `${g.nome} (${g.quantidade})`).join(', ')}.</p>}
          {lida && lida.desconhecidas.length > 0 && (
            <Stack gap={1} align="stretch">
              <p className="text-sm font-medium">{quantas(lida.desconhecidas.length, 'etiqueta desconhecida', 'etiquetas desconhecidas')}</p>
              <p className="max-h-24 overflow-y-auto font-mono text-xs text-muted-foreground">{lida.desconhecidas.slice(0, 50).join(' ')}{lida.desconhecidas.length > 50 ? ' …' : ''}</p>
            </Stack>
          )}
          {paraLigar && (
            <Inline gap={2} align="end" wrap>
              <Stack gap={1}><Label htmlFor="rfid-codigo">São todas da mesma peça? Código dela</Label><Input id="rfid-codigo" value={codigo} onChange={(e) => setCodigo(e.target.value)} placeholder="Código da etiqueta comum" /></Stack>
              <Button type="button" variant="outline" disabled={ocupado || !codigo.trim()} onClick={() => void ligar(false)}>Ligar e contar</Button>
            </Inline>
          )}
        </Stack>
      </CardContent>
    </Card>
  );
}
