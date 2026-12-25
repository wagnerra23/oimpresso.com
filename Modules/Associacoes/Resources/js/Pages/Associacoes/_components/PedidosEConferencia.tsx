// Ficha do associado · motor de processos e conferência do laudo (US-ASSOC-012 · 013 · ADR 0463 D4/D6).
// Pedido de direito (IPVA/ICMS, CNH, INSS, passe livre, cota) segue o modelo de processo: etapas,
// checklist de documentos e o documento de apoio do site. A conferência do laudo grava só quais dos 7 itens
// do Manual nº 1 o laudo cumpre — o laudo mora no app de saúde da pessoa e só abre com autorização dela.
// A ficha mostra só a situação ("laudo conferido: 6 de 7"); o que falta vira o motivo que a associada vê.
import { useState, type FormEvent } from 'react';
import { CheckCircle2, CircleDashed, ExternalLink, HeartPulse } from 'lucide-react';
import { Inline, Stack, Text } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { SafeSelectItem } from '@/Components/ui/SafeSelectItem';
import { Select, SelectContent, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { dataBR } from './tipos';
import { ErroDaAcao } from './ErroDaAcao';
import { useAcao } from './useAcao';

export interface PedidoProcesso {
  id: number; titulo: string; modelo: string; modelo_url: string | null; situacao: string; etapa: number;
  etapas: { n: number; nome: string; prazo_dias: number | null }[]; atraso: number | null;
  checklist: { tipo: string; nome: string; estado: 'tem' | 'falta' | 'no_nucleo' }[];
  linha_do_tempo: { tipo: string; etapa: number | null; texto: string | null; quem: string | null; em: string }[];
}
export interface PedidosDeDireito { modelos: { id: number; nome: string; modelo_url: string | null }[]; pedidos: PedidoProcesso[] }
export interface LaudoConferencia {
  itens: Record<string, string>;
  situacao: { conferidos: number; total: number; situacao: string; motivo: string | null; itens: Record<string, boolean>; em: string } | null;
}

const ESTADO_ITEM = { tem: 'Enviado', falta: 'Falta', no_nucleo: 'No app de saúde da pessoa' } as const;

export function PedidosDeDireitoCard({ associadaId, dados, podeEditar }: { associadaId: number; dados: PedidosDeDireito; podeEditar: boolean }) {
  const [modelo, setModelo] = useState('');
  const { erro, fecharErro, ocupado, enviar } = useAcao();
  const abrir = () => {
    if (!modelo) return;
    enviar('/associacoes/processos', { modelo_id: Number(modelo), associada_id: associadaId });
  };
  return (
    <Card data-contract="pedidos-processo">
      <CardHeader><CardTitle className="text-base">Acompanhamento pela associação <span className="text-sm font-normal text-muted-foreground">· {dados.pedidos.length}</span></CardTitle></CardHeader>
      <CardContent>
        <Stack gap={3}>
          <ErroDaAcao mensagem={erro} onFechar={fecharErro} />
          {dados.pedidos.length === 0 && <Text size="sm" tone="muted">Nenhum pedido acompanhado. Escolha o direito para ver as etapas e o que levar.</Text>}
          {dados.pedidos.map((x) => (
            <Stack key={x.id} gap={2} className="rounded-lg border border-border p-3">
              <Inline justify="between" gap={2} wrap>
                <Text weight="medium">{x.titulo}</Text>
                {x.situacao === 'concluido' ? <Badge variant="success">Concluído</Badge>
                  : <Badge variant={x.atraso ? 'warning' : 'info'}>{x.etapas[x.etapa]?.nome}{x.atraso ? ` · ${x.atraso} dias de atraso` : ''}</Badge>}
              </Inline>
              <Stack gap={1}>
                {x.checklist.map((c) => (
                  <Inline key={c.tipo} gap={2}>
                    {c.estado === 'tem' ? <CheckCircle2 className="size-4 text-success" aria-hidden="true" />
                      : c.estado === 'no_nucleo' ? <HeartPulse className="size-4 text-muted-foreground" aria-hidden="true" />
                        : <CircleDashed className="size-4 text-warning" aria-hidden="true" />}
                    <Text size="sm">{c.nome} · <span className="text-muted-foreground">{ESTADO_ITEM[c.estado]}</span></Text>
                  </Inline>
                ))}
              </Stack>
              <Inline gap={2} wrap>
                {x.modelo_url && <Button variant="outline" asChild className="min-h-11"><a href={x.modelo_url} target="_blank" rel="noreferrer"><ExternalLink className="size-4" aria-hidden="true" /> Modelo do site</a></Button>}
                {podeEditar && x.situacao === 'aberto' && <Button variant="outline" className="min-h-11" disabled={ocupado} aria-label={`Concluir etapa de ${x.titulo}`} onClick={() => enviar(`/associacoes/processos/${x.id}/avancar`)}>Concluir etapa</Button>}
              </Inline>
            </Stack>
          ))}
          {podeEditar && dados.modelos.length > 0 && (
            <Inline gap={2} wrap>
              <Select value={modelo} onValueChange={setModelo}>
                <SelectTrigger className="min-h-11 w-64" aria-label="Direito a pedir"><SelectValue placeholder="Escolha o direito" /></SelectTrigger>
                <SelectContent>{dados.modelos.map((m) => <SafeSelectItem key={m.id} value={String(m.id)}>{m.nome}</SafeSelectItem>)}</SelectContent>
              </Select>
              <Button className="min-h-11" disabled={!modelo || ocupado} onClick={abrir}>Acompanhar pedido</Button>
            </Inline>
          )}
          {podeEditar && dados.modelos.length === 0 && (
            <Button variant="outline" className="min-h-11 self-start" disabled={ocupado} onClick={() => enviar('/associacoes/processos/modelos/prontos', { categoria: 'direito' })}>Usar os modelos prontos de direitos</Button>
          )}
        </Stack>
      </CardContent>
    </Card>
  );
}

export function ConferenciaDoLaudoCard({ associadaId, dados, podeEditar }: { associadaId: number; dados: LaudoConferencia; podeEditar: boolean }) {
  const [itens, setItens] = useState<Record<string, boolean>>(() => dados.situacao?.itens ?? {});
  const [conferindo, setConferindo] = useState(false);
  const { erro, fecharErro, ocupado, enviar: gravar } = useAcao();
  const s = dados.situacao;
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    gravar(`/associacoes/associados/${associadaId}/laudo/conferencia`, { itens }, () => setConferindo(false));
  };
  return (
    <Card data-contract="laudo-conferencia">
      <CardHeader><CardTitle className="text-base">Conferência do laudo</CardTitle></CardHeader>
      <CardContent>
        <Stack gap={3}>
          {s === null ? <Text size="sm" tone="muted">Ainda não conferido.</Text> : (
            <Stack gap={1}>
              <Inline gap={2}>
                <Badge variant={s.situacao === 'aceito' ? 'success' : 'warning'}>Laudo conferido: {s.conferidos} de {s.total}</Badge>
                <Text size="xs" tone="muted">em {dataBR(s.em)}</Text>
              </Inline>
              {s.motivo && <Text size="sm" tone="muted">{s.motivo}</Text>}
            </Stack>
          )}
          <Text size="xs" tone="muted">O laudo fica no app de saúde da pessoa e só abre com a autorização dela. Aqui se marca só o que ele cumpre; o que faltar a pessoa vê na área dela.</Text>
          {podeEditar && !conferindo && <Button variant="outline" className="min-h-11 self-start" onClick={() => setConferindo(true)}>Conferir os 7 itens</Button>}
          {podeEditar && conferindo && (
            <form onSubmit={enviar}>
              <Stack gap={2}>
                {Object.entries(dados.itens).map(([chave, rotulo]) => (
                  <Inline key={chave} gap={3} asChild>
                    <label className="min-h-11 text-sm">
                      <Checkbox className="size-5" checked={!!itens[chave]} onCheckedChange={(v) => setItens({ ...itens, [chave]: v === true })} />
                      {rotulo}
                    </label>
                  </Inline>
                ))}
                <ErroDaAcao mensagem={erro} onFechar={fecharErro} />
                <Inline gap={2}>
                  <Button type="submit" className="min-h-11" disabled={ocupado}>Gravar conferência</Button>
                  <Button type="button" variant="ghost" className="min-h-11" onClick={() => setConferindo(false)}>Cancelar</Button>
                </Inline>
              </Stack>
            </form>
          )}
        </Stack>
      </CardContent>
    </Card>
  );
}
