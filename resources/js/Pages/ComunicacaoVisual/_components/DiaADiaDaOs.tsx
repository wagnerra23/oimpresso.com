/**
 * Dia a dia da OS (US-COMVIS-034..038): espera do cliente, alteração de arte, retalho que serve, peça que o cliente
 * deixou e garantia. Cada bloco só existe com a função ligada; quem decide é a API.
 */
import { useState, type FormEvent, type ReactNode } from 'react';
import { Car, CheckCheck, PackageMinus, PauseCircle, Scissors, ShieldCheck } from 'lucide-react';

import { Alert, AlertDescription } from '@/Components/ui/alert';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Grid, Inline, Stack } from '@/Components/layout';
import type { PedidoConfirmacao } from '@/Hooks/useConfirmarAcao';
import { paradaHa } from '../_lib/etapa';
import type { Agir, Enviar, Mudancas } from './MudancasDaOs';
import { MapaDePaineis, Veiculo } from './Veiculo';

const API = '/comunicacao-visual/api';
const brl = (n: number) => n.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
const num = (n: number) => n.toLocaleString('pt-BR', { maximumFractionDigits: 3 });
const dia = (iso: string | null) => (iso ? `${iso.slice(8, 10)}/${iso.slice(5, 7)}/${iso.slice(0, 4)}` : '');
interface Bloco { osId: number; m: Mudancas; podeMudar: boolean; ocupado: boolean; agir: Agir; enviar: Enviar }

export function Cartao({ contrato, icone, titulo, children }: { contrato: string; icone: ReactNode; titulo: string; children: ReactNode }) {
  return (
    <Card data-contract={contrato}>
      <CardHeader>
        <CardTitle className="text-sm font-medium"><Inline asChild gap={2}><span>{icone} {titulo}</span></Inline></CardTitle>
      </CardHeader>
      <CardContent><Stack gap={3}>{children}</Stack></CardContent>
    </Card>
  );
}

/**
 * Arte aprovada e sinal pago antes de produzir (US-COMVIS-082). Sem arquivo na OS, a pessoa escreve como a arte foi aprovada; com
 * aviso de proporção ou de qualidade, confirma lendo os avisos (UC-CVFIC-02).
 */
export function ParaProduzir({ osId, m, etapa, podeMudar, ocupado, agir, enviar, semArquivo = false, avisos = [], pedir }: Bloco & { etapa: string; semArquivo?: boolean; avisos?: string[]; pedir?: (p: PedidoConfirmacao) => void }) {
  const [quem, setQuem] = useState('');
  const [fora, setFora] = useState('');
  const l = m.liberacao;
  if (!l || (etapa !== 'arte' && !l.arte && !l.de_novo) || (l.sem_arte && !l.sinal && !l.arte)) return null;
  const aprovar = (x: Record<string, unknown> = {}) => agir(async () => { await enviar(url, { quem, ...(semArquivo ? { fora } : {}), ...x }); setQuem(''); setFora(''); });
  const naArte = etapa === 'arte';
  const podeReabrir = naArte || etapa === 'producao';
  const url = `${API}/os/${osId}/arte-aprovada`;
  return (
    <Cartao contrato="para-produzir" icone={<CheckCheck className="h-4 w-4 text-primary" aria-hidden="true" />} titulo={naArte && l.falta.length === 0 ? 'Liberada para produzir' : l.de_novo ? 'A arte mudou: aprovar de novo' : naArte ? 'Para começar a produzir' : 'Arte aprovada pelo cliente'}>
      <ul className="divide-y divide-border text-sm">
        {!(l.sem_arte && !l.arte) && <li className="py-2">
          <Inline wrap gap={2}>
            <span className="font-medium">Arte</span>
            <Badge variant={l.arte ? 'success' : 'warning'}>{l.arte ? 'Aprovada' : 'Falta o cliente aprovar'}</Badge>
            {l.arte && <span className="text-muted-foreground">por {l.arte.por} em {dia(l.arte.em)}</span>}
            {l.arte && podeReabrir && podeMudar && <Button type="button" size="sm" variant="ghost" className="ml-auto" disabled={ocupado} onClick={() => agir(() => enviar(url, {}, 'DELETE'))}>Pedir nova aprovação</Button>}
          </Inline>
          {!l.arte && podeMudar && (
            <Inline asChild wrap gap={2} className="mt-2">
              <form onSubmit={(e) => {
                e.preventDefault();
                if (avisos.length === 0 || !pedir) { aprovar(); return; }
                pedir({ titulo: avisos.length === 1 ? 'A arte tem 1 aviso. Aprovar assim mesmo?' : `A arte tem ${avisos.length} avisos. Aprovar assim mesmo?`, descricao: `${avisos.join(' ')} Fica anotado que foi aprovada com aviso.`, rotuloConfirmar: 'Aprovar assim mesmo', onConfirmar: () => aprovar({ ciente: true }) });
              }}>
                <Input aria-label="Quem do cliente aprovou a arte" placeholder="Quem do cliente aprovou" className="min-w-48 flex-1 w-auto!" maxLength={120} value={quem} onChange={(e) => setQuem(e.target.value)} />
                {semArquivo && <Input aria-label="Como a arte foi aprovada fora do sistema" placeholder="Sem arquivo na OS: como foi aprovada?" className="min-w-48 flex-1 w-auto!" maxLength={200} value={fora} onChange={(e) => setFora(e.target.value)} />}
                <Button type="submit" size="sm" disabled={ocupado || quem.trim() === '' || (semArquivo && fora.trim() === '')}>Registrar aprovação</Button>
              </form>
            </Inline>
          )}
          {!l.arte && podeMudar && semArquivo && <p className="mt-1 text-xs text-muted-foreground">Anexe a arte em Arquivos. Se ela foi aprovada fora do sistema, escreva como: impressa na loja, no WhatsApp.</p>}
        </li>}
        {l.sinal && naArte && (
          <li className="py-2">
            <Inline wrap gap={2}>
              <span className="font-medium">Sinal de {num(l.sinal.pct)}%</span>
              <Badge variant={l.falta.includes('sinal') ? 'warning' : 'success'}>{l.falta.includes('sinal') ? 'Falta receber' : 'Pago'}</Badge>
              {l.sinal.exigido !== null && <span className="tabular-nums text-muted-foreground">{brl(Number(l.sinal.pago))} de {brl(Number(l.sinal.exigido))}</span>}
              {l.sinal.exigido !== null && l.falta.includes('sinal') && <a href="#sinal-e-saldo" className="text-primary underline-offset-2 hover:underline">Registrar o pagamento</a>}
            </Inline>
          </li>
        )}
      </ul>
      {naArte && l.falta.length > 0 && <p className="text-xs text-muted-foreground">A OS fica parada enquanto isso. Quando chegar o que falta, ela volta sozinha e o prazo anda os mesmos dias.</p>}
    </Cartao>
  );
}

/** O que saiu do estoque por esta OS e o que ainda sai na entrega (US-COMVIS-083). O número é o do servidor. */
export function MaterialDoEstoque({ m }: { m: Mudancas }) {
  const c = m.consumo;
  const vaiSair = c?.vai_sair ?? [];
  if (!c || (c.saiu.length === 0 && vaiSair.length === 0 && c.sem_estoque.length === 0)) return null;
  return (
    <Cartao contrato="material-do-estoque" icone={<PackageMinus className="h-4 w-4 text-primary" aria-hidden="true" />} titulo="Material do estoque">
      {c.saiu.length === 0 ? <p className="text-sm text-muted-foreground">Nada saiu ainda. {m.bobina?.confirmar.length ? 'O material de bobina sai quando o metro for confirmado, ou na entrega.' : 'Sai ao terminar a impressão ou na entrega.'}</p> : (
        <ul className="divide-y divide-border text-sm">
          {c.saiu.map((x) => (
            <li key={x.material} className="py-2">
              <Inline wrap gap={2}>
                <span className="font-medium">{x.material}</span>
                <span className="tabular-nums">{num(x.m2)} m²</span>
                {x.sem_compra > 0 && <Badge variant="warning">{num(x.sem_compra)} m² sem compra lançada</Badge>}
                {x.custo !== null && <span className="ml-auto tabular-nums text-muted-foreground">{brl(x.custo)}</span>}
              </Inline>
            </li>
          ))}
        </ul>
      )}
      {vaiSair.length > 0 && (
        <p className="text-sm tabular-nums">
          Vai sair na entrega: {vaiSair.map((x) => `${num(x.m2)} m² de ${x.material}`).join(' · ')}. <span className="text-muted-foreground">Impressão registrada antes sai pelo que for medido.</span>
        </p>
      )}
      {c.sem_estoque.length > 0 && <p className="text-xs text-muted-foreground">Fora do estoque: {c.sem_estoque.join(', ')}. Em Materiais, ligue a um produto que controla estoque.</p>}
    </Cartao>
  );
}

/** Parar, voltar e contar alteração de arte, logo abaixo do resumo da OS. */
export function EsperaDoCliente({ osId, m, podeMudar, ocupado, agir, enviar }: Bloco) {
  const [motivo, setMotivo] = useState('');
  const [mudou, setMudou] = useState('');
  const motivos = Object.entries(m.motivos_de_parada ?? {});
  const espera = podeMudar && motivos.length > 0;
  if (!m.parada && !espera && !m.arte) return null;
  return (
    <Cartao contrato="espera" icone={<PauseCircle className="h-4 w-4 text-primary" aria-hidden="true" />} titulo="Depende do cliente">
      {m.parada && (
        <Alert>
          <AlertDescription>
            <Inline wrap gap={3}>
              <span className="flex-1">
                {m.parada.motivo}. Parada {paradaHa(m.parada.dias)}{m.parada.dias > 0 && `, desde ${dia(m.parada.desde)}`}.
                {m.parada.passou_do_limite && ' Passou de 30 dias: vale rever o preço antes de seguir.'}
              </span>
              {podeMudar && espera && !m.liberacao?.falta.length && <Button type="button" size="sm" disabled={ocupado} onClick={() => agir(() => enviar(`${API}/os/${osId}/retomar`, {}))}>Voltar a produzir</Button>}
            </Inline>
          </AlertDescription>
        </Alert>
      )}
      {!m.parada && espera && (
        <Inline asChild wrap gap={2}>
          <form onSubmit={(e) => { e.preventDefault(); agir(async () => { await enviar(`${API}/os/${osId}/parar`, { motivo }); setMotivo(''); }); }}>
            <Select value={motivo} onValueChange={setMotivo}>
              <SelectTrigger aria-label="Por que está parada" className="w-64"><SelectValue placeholder="Está esperando o quê?" /></SelectTrigger>
              <SelectContent>{motivos.map(([k, v]) => <SelectItem key={k} value={k}>{v}</SelectItem>)}</SelectContent>
            </Select>
            <Button type="submit" size="sm" variant="outline" disabled={ocupado || motivo === ''}>Parar a OS</Button>
            <span className="text-xs text-muted-foreground">Quando voltar, o prazo anda os mesmos dias.</span>
          </form>
        </Inline>
      )}
      {m.arte && (
        <Stack gap={2}>
          <p className="text-sm">
            {m.arte.feitas === 1 ? '1 alteração de arte' : `${m.arte.feitas} alterações de arte`}
            {m.arte.limite != null && <span className="text-muted-foreground"> · {m.arte.limite} inclusas{m.arte.valor != null && `, depois ${brl(m.arte.valor)} cada`}</span>}
          </p>
          {podeMudar && (
            <Inline asChild wrap gap={2}>
              <form onSubmit={(e) => { e.preventDefault(); agir(async () => { await enviar(`${API}/os/${osId}/alteracao-de-arte`, { o_que: mudou }); setMudou(''); }); }}>
                <Input aria-label="O que o cliente pediu para mudar" placeholder="O que o cliente pediu para mudar" className="min-w-48 flex-1 w-auto!" maxLength={500} value={mudou} onChange={(e) => setMudou(e.target.value)} />
                <Button type="submit" size="sm" variant="outline" disabled={ocupado || mudou.trim() === ''}>Registrar alteração</Button>
              </form>
            </Inline>
          )}
        </Stack>
      )}
    </Cartao>
  );
}

/** UC-CVFEC-06: a venda da OS entregue não foi criada. Tentar de novo mostra o motivo no aviso da ficha. */
export function VendaNaoNasceu({ osId, m, podeMudar, ocupado, agir, enviar }: Bloco) {
  if (!m.venda_nao_nasceu) return null;
  return (
    <Inline wrap gap={2} data-contract="venda-nao-nasceu">
      <p className="text-sm text-warning-fg">A OS foi entregue, mas a venda dela não foi criada.</p>
      {podeMudar && <Button type="button" size="sm" variant="outline" disabled={ocupado} onClick={() => agir(() => enviar(`${API}/os/${osId}/venda`, {}))}>Criar a venda</Button>}
    </Inline>
  );
}

export function Retalhos({ osId, m, podeMudar, podeFechar = podeMudar, ocupado, agir, enviar }: Bloco & { podeFechar?: boolean }) {
  const [f, setF] = useState<{ material: string; l: string; a: string; onde: string } | null>(null);
  const n = (v: string) => Number(v.replace(',', '.')) || 0;
  const materiais = m.materiais_da_os ?? [];
  function guardar(e: FormEvent) {
    e.preventDefault();
    if (!f) return;
    agir(async () => {
      await enviar(`${API}/retalhos`, { material_id: Number(f.material), largura_m: n(f.l), altura_m: n(f.a), onde: f.onde || null, os_id: osId });
      setF(null);
    });
  }
  return (
    <Cartao contrato="retalhos" icone={<Scissors className="h-4 w-4 text-primary" aria-hidden="true" />} titulo="Retalhos">
      {(m.retalhos ?? []).length === 0 && (m.retalhos_usados ?? []).length === 0 ? (
        <p className="text-sm text-muted-foreground">Nenhum retalho guardado serve nas peças desta OS.</p>
      ) : (
        <ul className="divide-y divide-border">
          {(m.retalhos ?? []).map((r) => (
            <Inline asChild wrap gap={2} key={r.id}>
              <li className="py-2 text-sm">
                <span className="font-medium tabular-nums">{num(r.largura_m)} × {num(r.altura_m)} m</span>
                <span className="text-muted-foreground">{[r.material, r.onde, `serve para ${r.serve_para}`].filter(Boolean).join(' · ')}</span>
                {podeMudar && <Button type="button" size="sm" variant="outline" className="ml-auto" disabled={ocupado} onClick={() => agir(() => enviar(`${API}/retalhos/${r.id}/baixar`, { os_id: osId }))}>Usar nesta OS</Button>}
              </li>
            </Inline>
          ))}
        </ul>
      )}
      {(m.retalhos_usados ?? []).length > 0 && (
        <ul className="divide-y divide-border border-t" aria-label="Retalhos usados nesta OS">
          {(m.retalhos_usados ?? []).map((r) => (
            <Inline asChild wrap gap={2} key={r.id}>
              <li className="py-2 text-sm">
                <span className="font-medium tabular-nums">{num(r.largura_m)} × {num(r.altura_m)} m</span>
                <span className="text-muted-foreground">{r.material}</span>
                <Badge variant="info">Usado nesta OS</Badge>
                {podeFechar && <Button type="button" size="sm" variant="ghost" className="ml-auto" disabled={ocupado} onClick={() => agir(() => enviar(`${API}/retalhos/${r.id}/desfazer`, {}))}>Não usei</Button>}
              </li>
            </Inline>
          ))}
        </ul>
      )}
      {podeMudar && !f && materiais.length > 0 && <div><Button type="button" size="sm" variant="ghost" onClick={() => setF({ material: String(materiais[0]!.id), l: '', a: '', onde: '' })}>Guardar a sobra</Button></div>}
      {f && (
        <Stack asChild gap={3}>
          <form onSubmit={guardar} className="rounded-lg border bg-muted/30 p-4">
            <Grid cols={4} gap={3}>
              <Stack gap={1}>
                <Label htmlFor="rt-m">Material</Label>
                <Select value={f.material} onValueChange={(material) => setF({ ...f, material })}>
                  <SelectTrigger id="rt-m"><SelectValue /></SelectTrigger>
                  <SelectContent>{materiais.map((x) => <SelectItem key={x.id} value={String(x.id)}>{x.nome}</SelectItem>)}</SelectContent>
                </Select>
              </Stack>
              <Stack gap={1}><Label htmlFor="rt-l">Largura (m)</Label><Input id="rt-l" inputMode="decimal" value={f.l} onChange={(e) => setF({ ...f, l: e.target.value })} /></Stack>
              <Stack gap={1}><Label htmlFor="rt-a">Altura (m)</Label><Input id="rt-a" inputMode="decimal" value={f.a} onChange={(e) => setF({ ...f, a: e.target.value })} /></Stack>
              <Stack gap={1}><Label htmlFor="rt-o">Onde fica</Label><Input id="rt-o" value={f.onde} maxLength={40} onChange={(e) => setF({ ...f, onde: e.target.value })} /></Stack>
            </Grid>
            <Inline gap={2}>
              <Button type="submit" size="sm" disabled={ocupado || n(f.l) <= 0 || n(f.a) <= 0}>Guardar</Button>
              <Button type="button" size="sm" variant="ghost" onClick={() => setF(null)}>Voltar</Button>
            </Inline>
          </form>
        </Stack>
      )}
    </Cartao>
  );
}

export function PecasDoCliente({ osId, m, podeMudar, podeFechar = podeMudar, ocupado, agir, enviar, pecas: daOs = [] }: Bloco & { podeFechar?: boolean; pecas?: { id: number; descricao: string; largura_m: number | null; altura_m: number | null; de_bobina?: boolean }[] }) {
  const vazio = { descricao: '', placa: '', estado: '', conferido_com: '' };
  const [f, setF] = useState<typeof vazio | null>(null);
  const [acao, setAcao] = useState<{ id: number; qual: 'dano' | 'devolver'; texto: string } | null>(null);
  const pecas = m.pecas_do_cliente ?? [];
  return (
    <Cartao contrato="pecas-do-cliente" icone={<Car className="h-4 w-4 text-primary" aria-hidden="true" />} titulo="O que o cliente deixou">
      {pecas.length === 0 && !f && <p className="text-sm text-muted-foreground">Nada do cliente na gráfica.</p>}
      {pecas.length > 0 && (
        <ul className="divide-y divide-border">
          {pecas.map((p) => (
            <li key={p.id} className="py-3 text-sm">
              <Stack gap={2}>
                <Inline wrap gap={2}>
                  <span className="font-medium text-foreground">{p.descricao}{p.placa && ` · ${p.placa}`}</span>
                  <Badge variant={p.devolvida_em ? 'success' : 'info'}>{p.devolvida_em ? `Devolvida a ${p.devolvida_a} em ${dia(p.devolvida_em)}` : 'Na gráfica'}</Badge>
                  {p.dano && <Badge variant="danger">Dano</Badge>}
                </Inline>
                <span className="text-muted-foreground">Chegou em {dia(p.recebida_em)}: {p.estado}. Conferido com {p.conferido_com}.{p.dano && ` Dano aqui: ${p.dano}.`}</span>
                {p.placa && m.ligado.envelopamento && <Veiculo v={p} conferir={m.conferir_devolucao ?? {}} cuidados={m.cuidados ?? ''} pode={podeMudar} ocupado={ocupado} agir={agir} />}
                {podeFechar && !p.devolvida_em && acao?.id !== p.id && (
                  <Inline gap={2}>
                    {!(p.placa && m.ligado.envelopamento) && <Button type="button" size="sm" variant="outline" onClick={() => setAcao({ id: p.id, qual: 'devolver', texto: '' })}>Devolver</Button>}
                    <Button type="button" size="sm" variant="ghost" onClick={() => setAcao({ id: p.id, qual: 'dano', texto: '' })}>Registrar dano</Button>
                  </Inline>
                )}
                {acao?.id === p.id && (
                  <Inline asChild wrap gap={2}>
                    <form onSubmit={(e) => { e.preventDefault(); agir(async () => { await enviar(`${API}/pecas-do-cliente/${p.id}/${acao.qual}`, acao.qual === 'dano' ? { dano: acao.texto } : { devolvida_a: acao.texto }); setAcao(null); }); }}>
                      <Input aria-label={acao.qual === 'dano' ? 'O que aconteceu' : 'Quem levou'} placeholder={acao.qual === 'dano' ? 'O que aconteceu' : 'Quem levou'} className="min-w-48 flex-1 w-auto!" value={acao.texto} onChange={(e) => setAcao({ ...acao, texto: e.target.value })} />
                      <Button type="submit" size="sm" disabled={ocupado || acao.texto.trim() === ''}>Gravar</Button>
                      <Button type="button" size="sm" variant="ghost" onClick={() => setAcao(null)}>Voltar</Button>
                    </form>
                  </Inline>
                )}
              </Stack>
            </li>
          ))}
        </ul>
      )}
      {podeMudar && m.ligado.envelopamento && pecas.some((p) => p.placa) && <MapaDePaineis pecas={daOs.filter((p) => p.de_bobina !== false)} />}
      {podeMudar && !f && <div><Button type="button" size="sm" variant="outline" onClick={() => setF(vazio)}>Receber peça ou veículo</Button></div>}
      {f && (
        <Stack asChild gap={3}>
          <form className="rounded-lg border bg-muted/30 p-4" onSubmit={(e) => { e.preventDefault(); agir(async () => { await enviar(`${API}/os/${osId}/pecas-do-cliente`, { ...f, placa: f.placa || null }); setF(null); }); }}>
            <Grid cols={2} gap={3}>
              <Stack gap={1}><Label htmlFor="pc-d">O que é</Label><Input id="pc-d" value={f.descricao} maxLength={150} placeholder="Ex.: Fiorino branca" onChange={(e) => setF({ ...f, descricao: e.target.value })} required /></Stack>
              <Stack gap={1}><Label htmlFor="pc-p">Placa (se for veículo)</Label><Input id="pc-p" value={f.placa} maxLength={10} onChange={(e) => setF({ ...f, placa: e.target.value })} /></Stack>
              <Stack gap={1}><Label htmlFor="pc-e">Como chegou</Label><Input id="pc-e" value={f.estado} maxLength={500} placeholder="Riscos, amassados, ferrugem, ou sem marcas" onChange={(e) => setF({ ...f, estado: e.target.value })} required /></Stack>
              <Stack gap={1}><Label htmlFor="pc-c">Conferido com</Label><Input id="pc-c" value={f.conferido_com} maxLength={120} placeholder="Quem trouxe" onChange={(e) => setF({ ...f, conferido_com: e.target.value })} required /></Stack>
            </Grid>
            <Inline gap={2}>
              <Button type="submit" size="sm" disabled={ocupado}>Receber</Button>
              <Button type="button" size="sm" variant="ghost" onClick={() => setF(null)}>Voltar</Button>
            </Inline>
          </form>
        </Stack>
      )}
    </Cartao>
  );
}

export function Garantia({ m }: { m: Mudancas }) {
  const itens = m.garantia ?? [];
  if (itens.length === 0) return null;
  return (
    <Cartao contrato="garantia" icone={<ShieldCheck className="h-4 w-4 text-primary" aria-hidden="true" />} titulo="Garantia">
      <ul className="divide-y divide-border">
        {itens.map((g, i) => (
          <Inline asChild gap={2} key={i}>
            <li className="py-2 text-sm">
              <span>{g.descricao}</span>
              <Badge variant={g.vencida ? 'neutral' : 'success'} className="ml-auto">{g.vencida ? `Venceu em ${dia(g.vale_ate)}` : `Vale até ${dia(g.vale_ate)}`}</Badge>
            </li>
          </Inline>
        ))}
      </ul>
    </Cartao>
  );
}

/** Resultado da conferência de um arquivo de arte, embaixo do nome dele. */
export function ConferenciaDaArte({ c }: { c: { situacao: string; avisos: string[] } }) {
  if (c.avisos.length === 0) return c.situacao === 'ok' ? <Badge variant="success" className="ml-2">Pronta para imprimir</Badge> : null;
  return <p className="text-xs text-warning-fg">{c.avisos.join(' ')}</p>;
}
