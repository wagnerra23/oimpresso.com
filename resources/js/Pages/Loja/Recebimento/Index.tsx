// Loja/Recebimento — Receber transferência (/loja/receber-transferencias). Chave `receber_conferindo` (UC-VLOJ-400 a 404).
// Conta peça por peça; o que faltou espera a gerente dizer o destino.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { PageHeader } from '@/Components/PageHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import EmptyState from '@/Components/shared/EmptyState';
import { Inline, Stack } from '@/Components/layout';
import { enviarJson } from '@/Lib/enviarJson';
import { dia, primeiroErro, qtd } from '../_shared/texto';

export interface Linha { linha: number; produto: string; grade: string; sku: string; enviada: number }
export interface Chegando { id: number; ref: string; data: string; origem: string; destino: string; linhas: Linha[] }
export interface Falta {
  id: number; ref: string; produto: string; grade: string; sku: string; origem: string; destino: string; enviada: number; recebida: number; falta: number;
  decisao: 'origem' | 'perda' | 'chegou' | null; motivo: string; quem: string | null; quando: string;
}
export interface RecebimentoProps { chegando: Chegando[]; faltas: Falta[]; motivos: Record<string, string>; podeDecidir: boolean }

const DECISAO = { origem: 'Voltou para a origem', perda: 'Perdida', chegou: 'Apareceu no destino' } as const;

/** Quanto falta pela contagem; nulo enquanto houver peça sem contar ou contada acima do que foi enviado. */
export function faltaNaContagem(linhas: Linha[], contadas: Record<number, string>): number | null {
  let falta = 0;
  for (const l of linhas) {
    const texto = (contadas[l.linha] ?? '').trim().replace(',', '.');
    const n = Number(texto);
    if (texto === '' || !Number.isFinite(n) || n < 0 || n > l.enviada) return null;
    falta += l.enviada - n;
  }
  return Math.round(falta * 10000) / 10000;
}

export default function Recebimento({ chegando, faltas, motivos, podeDecidir }: RecebimentoProps) {
  const [aberta, setAberta] = useState<Chegando | null>(null);
  const [contadas, setContadas] = useState<Record<number, string>>({});
  const [decidindo, setDecidindo] = useState<Falta | null>(null);
  const [decisao, setDecisao] = useState<'origem' | 'perda' | 'chegou'>('origem');
  const [motivo, setMotivo] = useState('');
  const [observacao, setObservacao] = useState('');
  const [erro, setErro] = useState('');
  const [aviso, setAviso] = useState('');
  const [ocupado, setOcupado] = useState(false);
  const falta = aberta ? faltaNaContagem(aberta.linhas, contadas) : null;

  async function enviar<T>(url: string, corpo: Record<string, unknown>, pronto: (dados: T) => string) {
    setOcupado(true); setErro('');
    const r = await enviarJson<T>(url, corpo);
    setOcupado(false);
    if (!r.ok) { setErro(primeiroErro(r.erros)); return; }
    setAviso(pronto(r.dados)); setAberta(null); setDecidindo(null);
    router.reload({ only: ['chegando', 'faltas'] });
  }

  return (
    <>
      <Head title="Receber transferência" />
      <PageHeader title="Receber transferência" subtitle="Conte as peças que chegaram. O que faltar fica anotado até a gerente dizer o que houve." />
      <Stack gap={4} align="stretch" className="px-4 py-6 md:px-6">
        {aviso && <p role="status" className="text-sm">{aviso}</p>}
        <Card>
          <CardHeader><CardTitle className="text-base">A caminho da sua loja</CardTitle></CardHeader>
          <CardContent>
            {chegando.length === 0
              ? <EmptyState icon="truck" title="Nada a caminho" description="Aparece aqui a transferência que a outra loja marcou como em trânsito." />
              : (
                <ul className="divide-y divide-border">
                  {chegando.map((t) => (
                    <li key={t.id} className="py-3">
                      <Inline gap={3} justify="between" wrap>
                        <Stack gap={0} align="start">
                          <span className="font-medium">{t.ref}</span>
                          <span className="text-xs text-muted-foreground">{t.origem} para {t.destino}, {dia(t.data)}, {qtd(t.linhas.reduce((s, l) => s + l.enviada, 0))} peças</span>
                        </Stack>
                        <Button size="sm" aria-label={`Contar ${t.ref}`} onClick={() => { setErro(''); setAviso(''); setContadas({}); setAberta(t); }}>Contar e receber</Button>
                      </Inline>
                    </li>
                  ))}
                </ul>
              )}
          </CardContent>
        </Card>

        {faltas.length > 0 && (
          <Card>
            <CardHeader><CardTitle className="text-base">Peças que faltaram</CardTitle></CardHeader>
            <CardContent>
              <ul className="divide-y divide-border">
                {faltas.map((f) => (
                  <li key={f.id} className="py-3">
                    <Inline gap={3} justify="between" wrap>
                      <Stack gap={0} align="start">
                        <span className="font-medium">{qtd(f.falta)} {f.produto} {f.grade}</span>
                        <span className="text-xs text-muted-foreground">
                          {f.ref}, {f.origem} para {f.destino}: saíram {qtd(f.enviada)}, chegaram {qtd(f.recebida)}
                          {f.decisao && `. ${DECISAO[f.decisao]}${f.motivo ? ` (${f.motivo})` : ''}, ${f.quem ?? ''} em ${dia(f.quando)}`}
                        </span>
                      </Stack>
                      {f.decisao
                        ? <Badge variant={f.decisao === 'perda' ? 'warning' : 'neutral'}>{DECISAO[f.decisao]}</Badge>
                        : podeDecidir
                          ? <Button size="sm" variant="outline" aria-label={`Resolver a falta de ${f.produto} ${f.grade}`} onClick={() => { setErro(''); setDecisao('origem'); setMotivo(''); setObservacao(''); setDecidindo(f); }}>Dar destino</Button>
                          : <Badge variant="warning">Esperando a gerente</Badge>}
                    </Inline>
                  </li>
                ))}
              </ul>
            </CardContent>
          </Card>
        )}
      </Stack>

      <Sheet open={aberta !== null} onOpenChange={(a) => { if (!a) setAberta(null); }}>
        <SheetContent side="right" className="w-full overflow-y-auto sm:max-w-lg">
          <SheetHeader>
            <SheetTitle>Contar {aberta?.ref}</SheetTitle>
            <SheetDescription>Escreva quantas chegaram de cada peça. Se não veio nenhuma, escreva 0.</SheetDescription>
          </SheetHeader>
          {aberta && (
            <Stack gap={3} align="stretch" className="px-4">
              <Button variant="outline" size="sm" onClick={() => setContadas(Object.fromEntries(aberta.linhas.map((l) => [l.linha, String(l.enviada)])))}>Contei e chegou tudo</Button>
              {aberta.linhas.map((l) => (
                <Inline key={l.linha} gap={3} justify="between">
                  <Label htmlFor={`linha-${l.linha}`} className="min-w-0 flex-1">
                    {l.produto} {l.grade}
                    <span className="block text-xs text-muted-foreground">{l.sku}, saíram {qtd(l.enviada)}</span>
                  </Label>
                  <Input id={`linha-${l.linha}`} inputMode="decimal" className="w-24 text-right" value={contadas[l.linha] ?? ''} onChange={(e) => setContadas({ ...contadas, [l.linha]: e.target.value })} />
                </Inline>
              ))}
              <p role="status" className="text-sm">{falta === null ? 'Falta contar.' : falta === 0 ? 'Chegou tudo.' : `Faltam ${qtd(falta)}: ficam anotadas para a gerente.`}</p>
              {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
            </Stack>
          )}
          <SheetFooter>
            <Button variant="outline" onClick={() => setAberta(null)}>Voltar</Button>
            <Button
              disabled={ocupado || falta === null}
              onClick={() => aberta && void enviar<{ recebidas: number; faltas: number }>(`/loja/receber-transferencias/${aberta.id}`,
                { linhas: aberta.linhas.map((l) => ({ linha: l.linha, chegou: (contadas[l.linha] ?? '').replace(',', '.') })) },
                (d) => `${aberta.ref}: ${qtd(d.recebidas)} peças entraram no estoque${d.faltas > 0 ? ` e ${qtd(d.faltas)} ficaram como falta` : ''}.`)}
            >
              {ocupado ? 'Gravando…' : 'Receber'}
            </Button>
          </SheetFooter>
        </SheetContent>
      </Sheet>

      <Sheet open={decidindo !== null} onOpenChange={(a) => { if (!a) setDecidindo(null); }}>
        <SheetContent side="right" className="w-full overflow-y-auto sm:max-w-md">
          <SheetHeader>
            <SheetTitle>O que houve com a falta?</SheetTitle>
            <SheetDescription>{decidindo ? `${qtd(decidindo.falta)} ${decidindo.produto} ${decidindo.grade}, ${decidindo.ref}` : ''}</SheetDescription>
          </SheetHeader>
          {decidindo && (
            <Stack gap={3} align="stretch" className="px-4">
              <Stack gap={1} align="stretch">
                <Label htmlFor="falta-decisao">Destino</Label>
                <Select value={decisao} onValueChange={(v) => setDecisao(v as typeof decisao)}>
                  <SelectTrigger id="falta-decisao"><SelectValue /></SelectTrigger>
                  <SelectContent>
                    <SelectItem value="origem">Não saiu: volta ao estoque de {decidindo.origem}</SelectItem>
                    <SelectItem value="chegou">Apareceu: entra no estoque de {decidindo.destino}</SelectItem>
                    <SelectItem value="perda">Perdeu no caminho: sai do estoque</SelectItem>
                  </SelectContent>
                </Select>
              </Stack>
              {decisao === 'perda' && (
                <Stack gap={1} align="stretch">
                  <Label htmlFor="falta-motivo">Motivo da perda</Label>
                  <Select value={motivo} onValueChange={setMotivo}>
                    <SelectTrigger id="falta-motivo"><SelectValue placeholder="Escolha" /></SelectTrigger>
                    <SelectContent>{Object.entries(motivos).map(([k, nome]) => <SelectItem key={k} value={k}>{nome}</SelectItem>)}</SelectContent>
                  </Select>
                </Stack>
              )}
              <Stack gap={1} align="stretch">
                <Label htmlFor="falta-obs">Observação (opcional)</Label>
                <Input id="falta-obs" maxLength={160} value={observacao} onChange={(e) => setObservacao(e.target.value)} />
              </Stack>
              {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
            </Stack>
          )}
          <SheetFooter>
            <Button variant="outline" onClick={() => setDecidindo(null)}>Voltar</Button>
            <Button
              disabled={ocupado || (decisao === 'perda' && !motivo)}
              onClick={() => decidindo && void enviar(`/loja/receber-transferencias/faltas/${decidindo.id}`, { decisao, motivo: decisao === 'perda' ? motivo : null, observacao: observacao.trim() || null }, () => 'Falta resolvida.')}
            >
              Gravar
            </Button>
          </SheetFooter>
        </SheetContent>
      </Sheet>
    </>
  );
}

Recebimento.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
