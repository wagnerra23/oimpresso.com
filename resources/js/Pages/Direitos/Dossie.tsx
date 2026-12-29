// @memcofre
//   tela: /meus-direitos/planos/{id}
//   module: Direitos
//   stories: US-DIREITOS-003, US-DIREITOS-004, US-DIREITOS-006, US-DIREITOS-007, US-DIREITOS-009 (UC-DRD-01..06, UC-DRD-09)
//   permissao: direitos.access + pacotes direitos_module e linhacuidado_module · plano no alcance do LinhaCuidado
//
// Dossiê de direitos de um paciente (PT-03 · ADR 0461). Laudo conjunto lido do ServicoSocial (só situação e
// link: o conteúdo e o sigilo ficam lá), pedidos como cartões com situação e linha do tempo, documentos
// gerados e os atalhos para o gerador e o simulador. Mudar a situação grava o evento e, se o paciente pediu,
// avisa pelo WhatsApp (Modules/Whatsapp, pelo contrato do núcleo). Layout só por primitivos (ADR 0253).
import AppShellV2 from '@/Layouts/AppShellV2';
import { Link, useForm } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { ArrowLeft, Calculator, Download, FileText, MessageCircle, Plus } from 'lucide-react';
import { PageHeader } from '@/Components/PageHeader';
import EmptyState from '@/Components/shared/EmptyState';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import {
  MOTIVO_AVISO,
  VARIANTE_SITUACAO,
  dataBR,
  dataHoraBR,
  quandoBR,
  type DocumentoDossie,
  type LaudoDossie,
  type PedidoDossie,
  type PlanoDossie,
} from './_components/tipos';
import { hojeLocal } from '@/Lib/datetime-br';

interface Props {
  plano: PlanoDossie;
  laudos: LaudoDossie[];
  pedidos: PedidoDossie[];
  documentos: DocumentoDossie[];
  modelos: { chave: string; titulo: string }[];
  tipos: { tipo: string; rotulo: string; orgao: string }[];
  aviso: string;
  /** US-DIREITOS-009: o PDF só sai com a autorização do paciente no app (consentimento do NucleoPaciente). */
  exportacao: { autorizado: boolean };
}

const CARTAO = 'rounded-lg border border-border bg-card p-4';
const ROTULO = 'text-xs font-semibold uppercase tracking-[0.04em] text-muted-foreground';
const OPCOES = { preserveScroll: true, preserveState: true };

function Erro({ msg }: { msg?: string }) {
  return msg ? <p className="text-xs text-destructive">{msg}</p> : null;
}

function Campo({ id, rotulo, erro, children }: { id: string; rotulo: string; erro?: string; children: ReactNode }) {
  return (
    <Stack gap={1}>
      <Label htmlFor={id}>{rotulo}</Label>
      {children}
      <Erro msg={erro} />
    </Stack>
  );
}

function Gaveta({ titulo, descricao, onClose, children }: { titulo: string; descricao: string; onClose: () => void; children: ReactNode }) {
  return (
    <Sheet open onOpenChange={(o) => !o && onClose()}>
      <SheetContent className="overflow-y-auto sm:max-w-lg">
        <SheetHeader>
          <SheetTitle>{titulo}</SheetTitle>
          <SheetDescription>{descricao}</SheetDescription>
        </SheetHeader>
        {children}
      </SheetContent>
    </Sheet>
  );
}

function NovoPedido({ plano, tipos, onClose }: { plano: PlanoDossie; tipos: Props['tipos']; onClose: () => void }) {
  const form = useForm({ tipo: '', orgao: '', avisar_whatsapp: false, observacao: '' });
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.post(`/meus-direitos/planos/${plano.id}/pedidos`, { ...OPCOES, onSuccess: onClose });
  };

  return (
    <Gaveta titulo="Novo pedido" descricao="O pedido nasce em &quot;Preparando&quot;. Cada mudança fica na linha do tempo do dossiê." onClose={onClose}>
      <Stack gap={4} className="px-4" asChild>
        <form onSubmit={enviar}>
          <Campo id="dr-tipo" rotulo="Pedido" erro={form.errors.tipo}>
            <Select value={form.data.tipo} onValueChange={(v) => form.setData('tipo', v)}>
              <SelectTrigger id="dr-tipo"><SelectValue placeholder="Escolha o pedido" /></SelectTrigger>
              <SelectContent>
                {tipos.map((t) => <SelectItem key={t.tipo} value={t.tipo}>{t.rotulo}</SelectItem>)}
              </SelectContent>
            </Select>
          </Campo>
          <Campo id="dr-orgao" rotulo="Órgão (opcional)" erro={form.errors.orgao}>
            <Input id="dr-orgao" placeholder={tipos.find((t) => t.tipo === form.data.tipo)?.orgao || 'Ex.: INSS'} value={form.data.orgao} onChange={(e) => form.setData('orgao', e.target.value)} />
          </Campo>
          <Inline gap={2} align="center">
            <Checkbox id="dr-avisar" checked={form.data.avisar_whatsapp} onCheckedChange={(v) => form.setData('avisar_whatsapp', v === true)} />
            <Label htmlFor="dr-avisar">O paciente quer receber os avisos pelo WhatsApp (perícia e decisão)</Label>
          </Inline>
          <Inline justify="end">
            <Button type="submit" disabled={form.processing || form.data.tipo === ''}>Abrir pedido</Button>
          </Inline>
        </form>
      </Stack>
    </Gaveta>
  );
}

function MudarSituacao({ pedido, onClose }: { pedido: PedidoDossie; onClose: () => void }) {
  const hoje = hojeLocal();
  const form = useForm({
    situacao: pedido.seguintes[0]?.situacao ?? '',
    protocolo: '',
    protocolado_em: hoje,
    pericia_em: '',
    pericia_local: '',
    resultado: '',
    decidido_em: hoje,
  });
  const s = form.data.situacao;
  const enviar = (e: FormEvent) => {
    e.preventDefault();
    form.transform((d) => ({ ...d, pericia_em: d.pericia_em.replace('T', ' ') }));
    form.post(`/meus-direitos/pedidos/${pedido.id}/situacao`, { ...OPCOES, onSuccess: onClose });
  };

  return (
    <Gaveta
      titulo={`${pedido.tipo_rotulo}: mudar a situação`}
      descricao={pedido.avisar_whatsapp ? 'Perícia marcada e decisão avisam o paciente pelo WhatsApp.' : 'O paciente não pediu avisos pelo WhatsApp.'}
      onClose={onClose}
    >
      <Stack gap={4} className="px-4" asChild>
        <form onSubmit={enviar}>
          <Campo id="dr-sit" rotulo="Nova situação" erro={form.errors.situacao}>
            <Select value={s} onValueChange={(v) => form.setData('situacao', v)}>
              <SelectTrigger id="dr-sit"><SelectValue /></SelectTrigger>
              <SelectContent>
                {pedido.seguintes.map((x) => <SelectItem key={x.situacao} value={x.situacao}>{x.rotulo}</SelectItem>)}
              </SelectContent>
            </Select>
          </Campo>
          {(s === 'protocolado' || s === 'recurso') && (
            <Campo id="dr-prot" rotulo={s === 'recurso' ? 'Protocolo do recurso (opcional)' : 'Número do protocolo'} erro={form.errors.protocolo}>
              <Input id="dr-prot" value={form.data.protocolo} onChange={(e) => form.setData('protocolo', e.target.value)} />
            </Campo>
          )}
          {s === 'protocolado' && (
            <Campo id="dr-prot-em" rotulo="Data do protocolo" erro={form.errors.protocolado_em}>
              <Input id="dr-prot-em" type="date" max={hoje} value={form.data.protocolado_em} onChange={(e) => form.setData('protocolado_em', e.target.value)} />
            </Campo>
          )}
          {s === 'pericia_marcada' && (
            <>
              <Campo id="dr-per" rotulo="Data e hora da perícia" erro={form.errors.pericia_em}>
                <Input id="dr-per" type="datetime-local" value={form.data.pericia_em} onChange={(e) => form.setData('pericia_em', e.target.value)} />
              </Campo>
              <Campo id="dr-per-local" rotulo="Local" erro={form.errors.pericia_local}>
                <Input id="dr-per-local" placeholder="Ex.: Agência do INSS de Tubarão" value={form.data.pericia_local} onChange={(e) => form.setData('pericia_local', e.target.value)} />
              </Campo>
            </>
          )}
          {s === 'decidido' && (
            <>
              <Campo id="dr-res" rotulo="Resultado" erro={form.errors.resultado}>
                <Select value={form.data.resultado} onValueChange={(v) => form.setData('resultado', v)}>
                  <SelectTrigger id="dr-res"><SelectValue placeholder="Deferido ou indeferido" /></SelectTrigger>
                  <SelectContent>
                    <SelectItem value="deferido">Deferido</SelectItem>
                    <SelectItem value="indeferido">Indeferido</SelectItem>
                  </SelectContent>
                </Select>
              </Campo>
              <Campo id="dr-dec-em" rotulo="Data da decisão" erro={form.errors.decidido_em}>
                <Input id="dr-dec-em" type="date" max={hoje} value={form.data.decidido_em} onChange={(e) => form.setData('decidido_em', e.target.value)} />
              </Campo>
              {form.data.resultado === 'indeferido' && (
                <p className="text-xs text-muted-foreground">O prazo de recurso aparece como referência; a data que vale é a da carta de decisão. Oriente o paciente a procurar advogado ou a Defensoria.</p>
              )}
            </>
          )}
          <Inline justify="end">
            <Button type="submit" disabled={form.processing || s === ''}>Salvar</Button>
          </Inline>
        </form>
      </Stack>
    </Gaveta>
  );
}

function CartaoPedido({ pedido, onMudar }: { pedido: PedidoDossie; onMudar: () => void }) {
  return (
    <article className={CARTAO} aria-label={pedido.tipo_rotulo}>
      <Inline gap={2} align="center" justify="between">
        <Stack gap={0}>
          <span className="font-medium">{pedido.tipo_rotulo}</span>
          <span className="text-xs text-muted-foreground">{pedido.orgao || '—'}{pedido.protocolo ? ` · protocolo ${pedido.protocolo}` : ''}</span>
        </Stack>
        <Badge variant={VARIANTE_SITUACAO[pedido.situacao] ?? 'neutral'}>
          {pedido.situacao_rotulo}{pedido.resultado ? ` · ${pedido.resultado}` : ''}
        </Badge>
      </Inline>
      <Grid cols={2} gap={1} className="mt-2 text-sm" asChild><dl>
        {pedido.protocolado_em && <><dt className="text-muted-foreground">Protocolado</dt><dd className="font-mono tabular-nums">{dataBR(pedido.protocolado_em)}</dd></>}
        {pedido.pericia_em && <><dt className="text-muted-foreground">Perícia</dt><dd className="font-mono tabular-nums">{dataHoraBR(pedido.pericia_em)}{pedido.pericia_local ? ` · ${pedido.pericia_local}` : ''}</dd></>}
        {pedido.decidido_em && <><dt className="text-muted-foreground">Decisão</dt><dd className="font-mono tabular-nums">{dataBR(pedido.decidido_em)}</dd></>}
        {pedido.prazo_recurso_ate && <><dt className="text-muted-foreground">Recorrer até (conferir a carta)</dt><dd className="font-mono tabular-nums">{dataBR(pedido.prazo_recurso_ate)}</dd></>}
      </dl></Grid>
      <ol className="mt-3 border-l border-border pl-3 text-xs text-muted-foreground" aria-label="Linha do tempo">
        {pedido.eventos.map((e) => (
          <li key={e.id} className="py-0.5">
            {e.em ? quandoBR(e.em) : '—'} ·{' '}
            {e.tipo === 'aviso' ? (
              <span><MessageCircle className="inline size-3" aria-hidden /> aviso pelo WhatsApp {e.enviado ? 'enviado para a fila' : `não saiu (${MOTIVO_AVISO[e.motivo ?? ''] ?? e.motivo ?? '—'})`}</span>
            ) : (
              <span>{e.situacao}</span>
            )}
          </li>
        ))}
      </ol>
      {pedido.seguintes.length > 0 && (
        <Inline justify="end" className="mt-2">
          <Button size="sm" variant="outline" onClick={onMudar}>Mudar situação</Button>
        </Inline>
      )}
    </article>
  );
}

export default function Dossie({ plano, laudos, pedidos, documentos, modelos, tipos, aviso, exportacao }: Props) {
  const [novo, setNovo] = useState(false);
  const [mudar, setMudar] = useState<PedidoDossie | null>(null);

  return (
    <div data-screen-label="Dossiê de direitos">
      <div data-contract="cabecalho">
        <PageHeader
          title={plano.paciente}
          subtitle={`Dossiê de direitos · ${plano.titulo} · ${plano.linha}`}
          actions={
            <Inline gap={2}>
              <Button asChild variant="ghost"><Link href="/meus-direitos"><ArrowLeft className="size-4" aria-hidden /> Dossiês</Link></Button>
              <Button asChild variant="outline"><Link href="/meus-direitos/simulador"><Calculator className="size-4" aria-hidden /> Simulador LC 142</Link></Button>
              {exportacao.autorizado ? (
                <Button asChild variant="outline"><a href={`/meus-direitos/planos/${plano.id}/exportar`}><Download className="size-4" aria-hidden /> Exportar PDF</a></Button>
              ) : (
                <Button variant="outline" disabled title="Falta a autorização do paciente no app">
                  <Download className="size-4" aria-hidden /> Exportar PDF
                </Button>
              )}
            </Inline>
          }
        />
      </div>
      <Stack gap={4} className="p-4">
        <p role="note" className="rounded-md border border-border bg-muted p-3 text-sm text-muted-foreground">{aviso}</p>
        {!exportacao.autorizado && (
          <p data-contract="exportacao" className="text-sm text-muted-foreground">
            O dossiê só sai do sistema com a autorização do paciente: no app, em Autorizações, ele liga “Levar o meu dossiê de direitos para fora do sistema”.
          </p>
        )}
        <Grid min="lg" gap={4}>
          <Stack gap={4}>
            <section data-contract="pedidos" aria-labelledby="pedidos-titulo">
              <Inline gap={2} align="center" justify="between">
                <h2 id="pedidos-titulo" className={ROTULO}>Pedidos</h2>
                <Button size="sm" onClick={() => setNovo(true)}><Plus className="size-4" aria-hidden /> Novo pedido</Button>
              </Inline>
              <Stack gap={3} className="mt-2">
                {pedidos.length === 0 ? (
                  <EmptyState title="Nenhum pedido ainda" description="Abra o primeiro pedido (carteira FCEE, BPC, aposentadoria...) para acompanhar protocolo, perícia e decisão." />
                ) : (
                  pedidos.map((p) => <CartaoPedido key={p.id} pedido={p} onMudar={() => setMudar(p)} />)
                )}
              </Stack>
            </section>
          </Stack>
          <Stack gap={4}>
            <section data-contract="laudo" aria-labelledby="laudo-titulo" className={CARTAO}>
              <h2 id="laudo-titulo" className={ROTULO}>Laudo biopsicossocial conjunto</h2>
              {laudos.length === 0 ? (
                <p className="mt-2 text-sm text-muted-foreground">Ainda não há laudo conjunto neste plano. Ele é feito no Serviço social, com uma seção por profissão.</p>
              ) : (
                <ul className="mt-2 text-sm">
                  {laudos.map((l) => (
                    <Inline key={l.id} gap={2} align="center" justify="between" className="py-1" asChild><li>
                      <span>Laudo #{l.id} · {l.situacao_rotulo}{l.concluido_em ? ` em ${dataBR(l.concluido_em)}` : ''}</span>
                      <a href={l.href} className="text-primary underline">Abrir</a>
                    </li></Inline>
                  ))}
                </ul>
              )}
            </section>
            <section data-contract="documentos" aria-labelledby="docs-titulo" className={CARTAO}>
              <h2 id="docs-titulo" className={ROTULO}>Gerar documento</h2>
              <ul className="mt-2 text-sm">
                {modelos.map((m) => (
                  <li key={m.chave} className="py-1">
                    <Link href={`/meus-direitos/planos/${plano.id}/documentos/${m.chave}`} className="inline-flex items-center gap-1 text-primary underline">
                      <FileText className="size-3" aria-hidden /> {m.titulo}
                    </Link>
                  </li>
                ))}
              </ul>
              <h3 className={`${ROTULO} mt-4`}>Gerados</h3>
              {documentos.length === 0 ? (
                <p className="mt-1 text-sm text-muted-foreground">Nenhum documento gerado.</p>
              ) : (
                <ul className="mt-1 text-sm">
                  {documentos.map((d) => (
                    <li key={d.id} className="py-1">
                      <Link href={`/meus-direitos/documentos/${d.id}`} className="text-primary underline">{d.titulo}</Link>
                      <span className="block text-xs text-muted-foreground">{d.em ? quandoBR(d.em) : '—'} · {d.autor}</span>
                    </li>
                  ))}
                </ul>
              )}
            </section>
          </Stack>
        </Grid>
      </Stack>
      {novo && <NovoPedido plano={plano} tipos={tipos} onClose={() => setNovo(false)} />}
      {mudar && <MudarSituacao pedido={mudar} onClose={() => setMudar(null)} />}
    </div>
  );
}

Dossie.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
