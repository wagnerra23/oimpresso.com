// A conta do mês de um franqueado, aberta parte por parte: de onde veio a venda, o que é royalties, fundo e mínimo.
import { useState } from 'react';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { Inline, Stack } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';
import Tabela from '../../_shared/Tabela';
import { brl, dia, primeiroErro } from '../../_shared/texto';
import { CONTA, mesDaFranquia, taxaDaFranquia, type ContaDoMes } from './franquia';

export default function ContaDoFranqueado({ conta: c, mes, rede, deFora, onMudou }: { conta: ContaDoMes; mes: string; rede: boolean; deFora: boolean; onMudou: () => void }) {
  const [erro, setErro] = useState('');
  const [aviso, setAviso] = useState('');
  const [ocupado, setOcupado] = useState(false);
  const [passo, setPasso] = useState<'desfazer' | 'fechar' | null>(null);
  const [motivo, setMotivo] = useState('');
  const [vendas, setVendas] = useState(c.relatorio?.vendas ?? 0);
  const [devolucoes, setDevolucoes] = useState(c.relatorio?.devolucoes ?? 0);

  async function mandar(url: string, corpo: Record<string, unknown> | FormData) {
    setOcupado(true);
    const r = await enviarJson<{ linhas?: number; fora?: number }>(`/loja/franquias/${url}`, corpo);
    setOcupado(false);
    setErro(r.ok ? '' : primeiroErro(r.erros));
    if (r.ok) { setPasso(null); setAviso(r.dados.linhas ? `${r.dados.linhas} linhas somadas.${r.dados.fora ? ` ${r.dados.fora} ficaram de fora: outro mês, ou linha sem data e valor.` : ''}` : ''); onMudou(); }
  }
  const importar = (a: File) => { const f = new FormData(); f.append('mes', mes); f.append('arquivo', a); void mandar(`${c.franqueado_id}/relatorio`, f); };

  return (
    <Card data-contract="conta-do-franqueado">
      <CardHeader><Inline gap={2} justify="between" wrap>
        <CardTitle className="text-base">{c.nome}</CardTitle>
        <Badge variant={c.fechado?.conta === 'quitado' ? 'success' : c.fechado ? 'info' : c.falta_relatorio ? 'warning' : 'neutral'}>{c.fechado ? (c.fechado.conta ? CONTA[c.fechado.conta] ?? c.fechado.conta : 'Fechado, sem cobrança') : c.falta_relatorio ? 'Falta o relatório' : 'Prévia'}</Badge>
      </Inline></CardHeader>
      <CardContent><Stack gap={3} align="stretch">
        {c.partes.length > 0 && <Tabela legenda={`Vendas de ${c.nome}`} chave={(p) => p.de} linhas={c.partes} colunas={[{ titulo: 'De onde', ver: (p) => p.de }, { titulo: 'Vendas', ver: (p) => brl(p.vendas), numero: true }, { titulo: 'Devoluções', ver: (p) => brl(p.devolucoes), numero: true }]} />}
        <ul className="text-sm">
          <li><Inline justify="between" gap={2}><span>Vendas menos devoluções</span><span className="tabular-nums">{brl(c.base)}</span></Inline></li>
          <li><Inline justify="between" gap={2}><span>{c.pelo_minimo ? `Royalties: mínimo do contrato (${taxaDaFranquia(c.royalties_pct)} daria menos)` : `Royalties, ${taxaDaFranquia(c.royalties_pct)}`}</span><span className="tabular-nums">{brl(c.royalties)}</span></Inline></li>
          <li><Inline justify="between" gap={2}><span>Fundo de propaganda, {taxaDaFranquia(c.fundo_pct)}</span><span className="tabular-nums">{brl(c.fundo)}</span></Inline></li>
          <li className="font-medium"><Inline justify="between" gap={2}><span>{c.fechado ? 'Cobrança' : 'A cobrar'}, vence em {dia(c.vencimento)}</span><span className="tabular-nums">{brl(c.total)}</span></Inline></li>
        </ul>
        {c.fechado && c.fechado.mudou !== 0 && <p role="alert" className="text-sm">Depois do fechamento, a venda deste mês mudou {brl(c.fechado.mudou)}. A cobrança continua a mesma{rede ? '; para refazer, desfaça o fechamento' : ''}.</p>}
        {rede && deFora && !c.fechado && (
          <Stack gap={2} align="stretch" className="rounded-md border border-border p-3">
            <span className="text-sm font-medium">Venda da loja de fora em {mesDaFranquia(mes)}</span>
            <Inline gap={2} wrap align="end">
              <Stack gap={1}><Label htmlFor={`fr-v${c.franqueado_id}`}>Vendas (R$)</Label><NumericInputPtBR id={`fr-v${c.franqueado_id}`} className="w-36!" precision={2} value={vendas} onChange={setVendas} /></Stack>
              <Stack gap={1}><Label htmlFor={`fr-d${c.franqueado_id}`}>Devoluções (R$)</Label><NumericInputPtBR id={`fr-d${c.franqueado_id}`} className="w-36!" precision={2} value={devolucoes} onChange={setDevolucoes} /></Stack>
              <Button variant="outline" disabled={ocupado} onClick={() => void mandar(`${c.franqueado_id}/relatorio`, { mes, vendas, devolucoes })}>Gravar</Button>
              <Stack gap={1}><Label htmlFor={`fr-a${c.franqueado_id}`}>Ou o arquivo, com Data e Vendas</Label><Input id={`fr-a${c.franqueado_id}`} type="file" accept=".csv,.txt,.xlsx,.xls" disabled={ocupado} onChange={(e) => { const a = e.target.files?.[0]; if (a) importar(a); e.target.value = ''; }} /></Stack>
            </Inline>
          </Stack>
        )}
        {aviso && <p role="status" className="text-sm">{aviso}</p>}
        {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
        {rede && c.pode_fechar && (passo === 'fechar' ? (
          <Inline gap={2} wrap><span className="text-sm">Congelar a conta e lançar {brl(c.total)} a receber de {c.nome}?</span><Button size="sm" disabled={ocupado} onClick={() => void mandar(`${c.franqueado_id}/fechar`, { mes })}>Sim, fechar</Button><Button size="sm" variant="ghost" onClick={() => setPasso(null)}>Ainda não</Button></Inline>
        ) : <Inline><Button size="sm" onClick={() => setPasso('fechar')}>Fechar {mesDaFranquia(mes)}</Button></Inline>)}
        {rede && c.fechado && !['quitado', 'parcial'].includes(c.fechado.conta ?? '') && (passo === 'desfazer' ? (
          <Stack gap={2} align="stretch"><Label htmlFor={`fr-m${c.franqueado_id}`}>Por que desfazer (a cobrança é cancelada)</Label><Input id={`fr-m${c.franqueado_id}`} maxLength={200} value={motivo} onChange={(e) => setMotivo(e.target.value)} /><Inline gap={2}><Button size="sm" variant="destructive" disabled={ocupado || motivo.trim().length < 3} onClick={() => void mandar(`fechamentos/${c.fechado!.id}/desfazer`, { motivo })}>Desfazer o fechamento</Button><Button size="sm" variant="ghost" onClick={() => setPasso(null)}>Voltar</Button></Inline></Stack>
        ) : <Inline><Button size="sm" variant="outline" onClick={() => setPasso('desfazer')}>Desfazer</Button></Inline>)}
      </Stack></CardContent>
    </Card>
  );
}
