// Associacoes/Paciente — FICHA ÚNICA do associado (PR U1 · U1-06 · sobre US-ASSOC-020 e ADR 0470 D6).
// Uma pessoa, uma página: Dados · Saúde · Direitos · Jurídico · Documentos · Autorizações. Associados,
// Pacientes e Linha de cuidado abrem esta ficha (/associacoes/associados/{id}).
//
// Cada aba respeita a regra do módulo dono, calculada no servidor (FichaDoAssociado): Saúde e
// Documentos só com o LinhaCuidado liberado para o usuário E a autorização `dossie_saude` do próprio
// associado — sem ela o servidor nem manda CID, dor, laudo ou documento. Direitos e Jurídico só com a
// permissão do Direitos e do Jurídico. Aba fechada diz por quê e qual é o próximo passo.
// Celular primeiro: as 6 abas cabem em 3 × 2 em 390 px, cada uma com 44 px de altura.
import { useState, type ReactNode } from 'react';
import { Link, router } from '@inertiajs/react';
import { ExternalLink, Lock } from 'lucide-react';
import AppShellV2 from '@/Layouts/AppShellV2';
import { dadosDaTela } from '@/Lib/dados-da-tela';
import { PageHeader } from '@/Components/PageHeader';
import { DossieTrilha, type EtapaDossie } from '@/Components/shared/Dossie';
import { Stack } from '@/Components/layout';
import SubNav from '@/Components/shared/SubNav';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import DeferredComErro from '@/Components/shared/DeferredComErro';
import { cn } from '@/Lib/utils';
import { dataBR } from './_components/tipos';
import { ConferenciaDoLaudoCard, PedidosDeDireitoCard, type LaudoConferencia, type PedidosDeDireito } from './_components/PedidosEConferencia';
import { MensalidadeBadge } from './_components/mensalidade';
import { primeiroErro, useConfirmar } from './_components/ConfirmarAcao';
import { ErroDaAcao } from './_components/ErroDaAcao';
import { ReceberMensalidade } from './_components/ReceberMensalidade';
import type { ProximaMensalidade } from './_components/receber-mensalidade';
import { ROTULO_TITULO, moedaBR, type Mensalidade } from './_components/mensalidade-formato';

interface Etapa { n: number; titulo: string; dica: string }
interface Carteirinha { etapa: number; etapas: (Etapa & { data: string | null })[]; recado: string | null }
interface Lei { nivel: string; numero: string; titulo: string; resumo: string | null; como_usar: string | null; situacao: string; oficial: string | null }
interface Termo { finalidade: string; titulo: string; texto: string; obrigatorio: boolean }
type Motivo = 'sem_modulo' | 'sem_permissao' | 'sem_paciente' | 'sem_autorizacao' | null;
interface Pedido { id: number; tipo: string; situacao: string; situacao_rotulo: string; pericia_em: string | null; prazo_recurso_ate: string | null; href: string }
interface Caso { id: number; tipo: string; situacao: string; href: string }
interface DocumentoPaciente { id: number; tipo: string; data: string | null; observacao: string | null; quem: string; pendente: boolean; url: string }
interface ItemAgora { chave: string; titulo: string; detalhe: string; href: string; acao: string; tom: string }
export interface Abas {
  paciente_id: number | null;
  saude: { liberado: boolean; motivo: Motivo; plano: { id: number; titulo: string; situacao: string; equipe: unknown[]; metas: unknown[]; coordenador: string | null } | null; agora: ItemAgora[]; href: string | null };
  documentos: { liberado: boolean; motivo: Motivo; itens: DocumentoPaciente[]; href: string | null };
  direitos: { liberado: boolean; motivo: Motivo; pedidos: Pedido[]; novo_href?: string };
  juridico: { liberado: boolean; motivo: Motivo; advogado?: boolean; autorizacoes: number; casos: Caso[]; href?: string };
}
interface Props {
  associada: {
    id: number; nome: string; celular: string; cidade: string; uf: string | null; situacao: string; entrou_em: string | null;
    associacao: { id: number; nome: string; sigla: string | null };
  };
  carteirinha: Carteirinha | null;
  etapas: Etapa[];
  documentos: { chave: string; titulo: string; entregue: boolean; validade?: string }[];
  /** US-ASSOC-037: mensagem + link wa.me para pedir os documentos que faltam (só com WhatsApp autorizado; o sistema não envia). */
  pedido_documentos?: { mensagem: string; link: string } | null;
  direitos: Lei[];
  autorizacoes: Record<string, boolean>;
  termos: Termo[];
  saude: { desde: string | null; cid: string | null; dor: { data: string; nota: number }[]; laudo: string | null } | null;
  pode_editar?: boolean;
  mensalidade?: Mensalidade & { historico: { numero: string; vencimento: string; valor: number; situacao: string }[]; proxima?: ProximaMensalidade | null; financeiro_url: string };
  portal?: { ate: string | null };
  aceite_pendente?: boolean;
  abas?: Abas;
  /** US-ASSOC-012/013 (deferidos): pedidos de direito pelo motor de processos e a situação do laudo. */
  pedidos_de_direito?: PedidosDeDireito;
  laudo_conferencia?: LaudoConferencia;
}

const ABAS = [
  { value: 'dados', label: 'Dados' },
  { value: 'saude', label: 'Saúde' },
  { value: 'direitos', label: 'Direitos' },
  { value: 'juridico', label: 'Jurídico' },
  { value: 'documentos', label: 'Documentos' },
  { value: 'autorizacoes', label: 'Autorizações' },
] as const;
type Aba = (typeof ABAS)[number]['value'];

const NIVEL: Record<string, string> = { federal: 'Federal', estadual: 'Estadual', municipal: 'Municipal' };
const SITUACAO_PLANO: Record<string, string> = { rascunho: 'Em montagem', ativo: 'Em andamento', pausado: 'Pausado', concluido: 'Concluído', cancelado: 'Cancelado' };

/** Por que a aba está fechada, em palavras simples, e o que fazer. */
function Fechada({ motivo, titulo, liberar }: { motivo: Motivo; titulo: string; liberar?: ReactNode }) {
  const texto: Record<Exclude<Motivo, null>, string> = {
    sem_modulo: `${titulo} ainda não faz parte do plano da associação.`,
    sem_permissao: `Seu usuário não tem acesso a ${titulo.toLowerCase()}. Peça a quem administra a associação.`,
    sem_paciente: 'Esta pessoa ainda não tem cadastro na saúde. Ele nasce quando um profissional da equipe abre o primeiro atendimento.',
    sem_autorizacao: 'Fechado até a pessoa autorizar "Mostrar minha saúde à associação". Ela autoriza pelo portal, no celular.',
  };
  return (
    <Card data-contract="aba-fechada">
      <CardHeader><CardTitle className="flex items-center gap-2 text-base"><Lock className="size-4 text-muted-foreground" aria-hidden="true" />{titulo}</CardTitle></CardHeader>
      <CardContent className="flex flex-col items-start gap-3">
        <p className="text-sm">{motivo ? texto[motivo] : ''}</p>
        {liberar}
      </CardContent>
    </Card>
  );
}

function Linha({ titulo, valor, muted }: { titulo: string; valor: ReactNode; muted?: boolean }) {
  return (
    <div className="flex items-baseline justify-between gap-4 py-2.5">
      <span className="text-sm text-muted-foreground">{titulo}</span>
      <span className={cn('text-right text-sm font-medium', muted && 'font-normal text-muted-foreground')}>{valor}</span>
    </div>
  );
}

function LinkLinha({ href, children, externo }: { href: string; children: ReactNode; externo?: boolean }) {
  const corpo = (
    <>
      <span className="min-w-0 flex-1">{children}</span>
      <ExternalLink className="size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
    </>
  );
  const cls = 'flex min-h-11 items-center justify-between gap-3 py-2 text-sm hover:bg-muted/40';
  return externo ? <a href={href} className={cls}>{corpo}</a> : <Link href={href} className={cls}>{corpo}</Link>;
}

function Caminho({ p }: { p: Props }) {
  const atual = p.carteirinha?.etapa ?? 0;
  const data = (n: number) => p.carteirinha?.etapas.find((e) => e.n === n)?.data ?? null;
  // Mesma trilha dos dossiês das profissões (Components/shared/Dossie · US-ASSOC-023).
  const etapas = p.etapas.map((e): EtapaDossie => {
    const feita = e.n < atual || atual === 6;
    const agora = e.n === atual && atual !== 6;
    const quando = data(e.n);
    return {
      titulo: e.titulo,
      estado: feita ? 'feito' : agora ? 'agora' : 'depois',
      sub: feita || agora ? (quando ? `${agora ? 'Desde' : 'Em'} ${dataBR(quando)}` : null) : e.dica,
    };
  });
  const meta = atual === 0 ? 'sem pedido ainda · abra pela lista de associados, em Carteirinha' : atual === 6 ? 'carteirinha emitida' : `etapa ${atual} de ${p.etapas.length}`;
  return (
    <Stack gap={3}>
      <DossieTrilha titulo="Laudo e carteirinha (PcD)" meta={meta} etapas={etapas} />
      {p.carteirinha?.recado && <p className="rounded-lg bg-muted px-3 py-2 text-sm"><span className="font-medium">Recado: </span>{p.carteirinha.recado}</p>}
    </Stack>
  );
}

/**
 * Mensalidade da associada (US-ASSOC-037 · canvas AssocAssociada): só FORMA — os títulos vêm do
 * Financeiro como já vinham (historico), nada é somado nem recalculado aqui. A baixa é do Financeiro.
 */
function CartaoMensalidade({ p }: { p: Props }) {
  const a = p.associada;
  const m = p.mensalidade!;
  const [pedirConfirmacao, dialogoConfirmacao] = useConfirmar();
  const [erro, setErro] = useState<string | null>(null);
  const enviar = (url: string, dados: Parameters<typeof router.post>[1]) => {
    setErro(null);
    router.post(url, dados, { preserveScroll: true, onError: (e) => setErro(primeiroErro(e)) });
  };
  const [recebendo, setRecebendo] = useState(false);
  const lote = (acao: 'segunda_via' | 'suspender') => enviar('/associacoes/mensalidades/lote', { acao, associadas: [a.id] });
  return (
    <Card data-contract="mensalidade" id="mensalidade">
      {dialogoConfirmacao}
      {recebendo && <ReceberMensalidade quem={[{ id: a.id, nome: a.nome || 'esta pessoa', proxima: m.proxima }]} fechar={() => setRecebendo(false)} />}
      <CardHeader className="flex flex-row items-center justify-between gap-3">
        <CardTitle className="text-base">Mensalidade</CardTitle>
        <MensalidadeBadge m={m} />
      </CardHeader>
      <CardContent className="flex flex-col gap-3">
        {m.historico.length > 0 ? (
          <div className="overflow-x-auto">
            <table className="w-full text-sm">
              <caption className="sr-only">Títulos da mensalidade</caption>
              <thead className="border-b border-border text-left text-xs text-muted-foreground">
                <tr><th scope="col" className="py-2 pr-3">Vencimento</th><th scope="col" className="py-2 pr-3 text-right">Valor</th><th scope="col" className="py-2">Situação</th></tr>
              </thead>
              <tbody>
                {m.historico.slice(0, 6).map((h) => (
                  <tr key={h.numero} className={cn('border-b border-border', h.situacao === 'atrasada' && 'bg-destructive/5')}>
                    <td className="py-2 pr-3 font-mono tabular-nums">{dataBR(h.vencimento)}</td>
                    <td className="py-2 pr-3 text-right font-mono tabular-nums">{moedaBR(h.valor)}</td>
                    <td className="py-2"><Badge variant={ROTULO_TITULO[h.situacao]?.tom ?? 'neutral'}>{ROTULO_TITULO[h.situacao]?.texto ?? h.situacao}</Badge></td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        ) : (
          <p className="text-sm text-muted-foreground">Nenhum título de mensalidade ainda.</p>
        )}
        {m.situacao !== 'sem_mensalidade' && <p className="text-sm text-muted-foreground">No portal a pessoa vê os títulos. A baixa é feita no Financeiro quando o pagamento entra.</p>}
        <ErroDaAcao mensagem={erro} onFechar={() => setErro(null)} />
        <div className="flex flex-wrap gap-2">
          {p.pode_editar && m.situacao === 'sem_mensalidade' && a.situacao === 'ativa' && (
            <Button className="min-h-11" onClick={() => enviar(`/associacoes/associadas/${a.id}/mensalidade`, {})}>Gerar mensalidade</Button>
          )}
          {p.pode_editar && m.situacao === 'atrasada' && (
            <Button variant="outline" className="min-h-11" onClick={() => lote('segunda_via')}>Pedir 2ª via</Button>
          )}
          <Button variant="outline" asChild className="min-h-11"><a href={m.financeiro_url}>Ver no Financeiro</a></Button>
          {p.pode_editar && m.situacao !== 'sem_mensalidade' && (
            <Button variant="outline" className="min-h-11" onClick={() => setRecebendo(true)}>Marcar como pago</Button>
          )}
          {p.pode_editar && m.situacao !== 'sem_mensalidade' && (
            <Button variant="destructive" className="min-h-11" onClick={() => pedirConfirmacao({
              titulo: `Suspender a mensalidade de ${a.nome || 'esta pessoa'}?`,
              descricao: 'A Cobrança Recorrente para de gerar as próximas mensalidades. Os títulos já gerados continuam no Financeiro.',
              rotulo: 'Suspender mensalidade',
              destrutiva: true,
              aoConfirmar: () => lote('suspender'),
            })}>Suspender mensalidade</Button>
          )}
        </div>
      </CardContent>
    </Card>
  );
}

/** Aba Dados: cadastro, mensalidade e portal. */
function Dados({ p }: { p: Props }) {
  const a = p.associada;
  const m = p.mensalidade;
  return (
    <div className="grid items-start gap-4 lg:grid-cols-2">
      <Card>
        <CardHeader><CardTitle className="text-base">Cadastro</CardTitle></CardHeader>
        <CardContent className="divide-y divide-border">
          <Linha titulo="Nome" valor={a.nome || '—'} />
          <Linha titulo="Celular" valor={a.celular || '—'} />
          <Linha titulo="Cidade" valor={[a.cidade, a.uf].filter(Boolean).join('/') || '—'} />
          <Linha titulo="Associação" valor={a.associacao.nome} />
          <Linha titulo="Associado desde" valor={a.entrou_em ? dataBR(a.entrou_em) : '—'} />
          <Linha titulo="Situação" valor={a.situacao === 'ativa' ? 'Ativo' : 'Desligado'} />
        </CardContent>
      </Card>
      <div className="flex flex-col gap-4">
        <Card>
          <CardHeader><CardTitle className="text-base">Portal no celular</CardTitle></CardHeader>
          <CardContent className="flex flex-col items-start gap-3 text-sm">
            {p.portal?.ate
              ? <p>O link do portal vale até <strong>{dataBR(p.portal.ate)}</strong>. Lá a pessoa vê a carteirinha, a mensalidade e as autorizações.</p>
              : <p className="text-muted-foreground">Sem link ativo. Gere o link e o PIN e mande pelo WhatsApp.</p>}
            {!p.portal?.ate && p.pode_editar && a.situacao === 'ativa' && (
              <Button asChild className="min-h-11"><Link href="/associacoes/associadas?situacao=ativa">Gerar o link do portal</Link></Button>
            )}
          </CardContent>
        </Card>
        {m && <CartaoMensalidade p={p} />}
      </div>
    </div>
  );
}

/** Aba Saúde: caminho da carteirinha + o que a equipe registrou (com a autorização da pessoa). */
function Saude({ p }: { p: Props }) {
  const s = p.abas?.saude;
  const pedir = <Button variant="outline" asChild className="min-h-11"><Link href="/associacoes/associadas?situacao=ativa">Mandar o link do portal</Link></Button>;
  return (
    <div className="flex flex-col gap-4">
      <Caminho p={p} />
      {p.saude && (
        <Card>
          <CardHeader>
            <CardTitle className="text-base">Resumo de saúde</CardTitle>
            <p className="text-sm text-muted-foreground">{p.saude.desde ? `Autorizado pela pessoa em ${dataBR(p.saude.desde)}.` : 'Autorizado pela pessoa.'}</p>
          </CardHeader>
          <CardContent className="divide-y divide-border">
            <Linha titulo="CID" valor={p.saude.cid ?? '—'} muted={!p.saude.cid} />
            <Linha titulo="Dor de 0 a 10" valor={p.saude.dor.length ? `${p.saude.dor[p.saude.dor.length - 1]?.nota ?? '—'} no último registro` : 'Sem registro ainda'} muted={!p.saude.dor.length} />
            <Linha titulo="Laudo" valor={p.saude.laudo ?? 'Sem laudo ainda'} muted={!p.saude.laudo} />
          </CardContent>
        </Card>
      )}
      {s && !s.liberado ? (
        <Fechada motivo={s.motivo} titulo="Plano de cuidado" liberar={s.motivo === 'sem_autorizacao' ? pedir : undefined} />
      ) : s ? (
        <Card data-contract="plano-cuidado">
          <CardHeader><CardTitle className="text-base">Plano de cuidado</CardTitle></CardHeader>
          <CardContent className="flex flex-col gap-3">
            {s.plano ? (
              <div className="divide-y divide-border">
                <Linha titulo="Plano" valor={s.plano.titulo} />
                <Linha titulo="Situação" valor={SITUACAO_PLANO[s.plano.situacao] ?? s.plano.situacao} />
                <Linha titulo="Equipe" valor={s.plano.equipe.length === 0 ? 'Ninguém ainda' : `${s.plano.equipe.length} ${s.plano.equipe.length === 1 ? 'profissional' : 'profissionais'}`} muted={s.plano.equipe.length === 0} />
                {s.plano.coordenador && <Linha titulo="Coordena" valor={s.plano.coordenador} />}
              </div>
            ) : <p className="text-sm text-muted-foreground">Ainda sem plano de cuidado. A equipe de saúde abre o plano no dossiê.</p>}
            {s.agora.length > 0 && (
              <ul className="divide-y divide-border" aria-label="O que fazer agora">
                {s.agora.map((i) => <li key={i.chave}><LinkLinha href={i.href}><span className="font-medium">{i.titulo}</span><span className="block text-muted-foreground">{i.detalhe}</span></LinkLinha></li>)}
              </ul>
            )}
            {s.href && <Button variant="outline" asChild className="min-h-11 self-start"><Link href={s.href}>Abrir o dossiê de saúde</Link></Button>}
          </CardContent>
        </Card>
      ) : null}
    </div>
  );
}

/** Aba Direitos: pedidos da pessoa (Direitos) e as leis que valem na cidade dela. */
function Direitos({ p }: { p: Props }) {
  const d = p.abas?.direitos;
  const lugar = [p.associada.cidade, p.associada.uf].filter(Boolean).join('/');
  return (
    <div className="grid items-start gap-4 lg:grid-cols-2">
      {d && !d.liberado ? <Fechada motivo={d.motivo} titulo="Pedidos de direitos" /> : d ? (
        <Card data-contract="pedidos-direitos">
          <CardHeader><CardTitle className="text-base">Pedidos de direitos <span className="text-sm font-normal text-muted-foreground">· {d.pedidos.length}</span></CardTitle></CardHeader>
          <CardContent className="flex flex-col gap-3">
            {d.pedidos.length === 0 ? (
              <p className="text-sm text-muted-foreground">{d.motivo === 'sem_paciente' ? 'Os pedidos aparecem quando a pessoa tem cadastro na saúde.' : 'Nenhum pedido ainda: carteirinha, BPC, passe livre e outros.'}</p>
            ) : (
              <ul className="divide-y divide-border">
                {d.pedidos.map((x) => (
                  <li key={x.id}>
                    <LinkLinha href={x.href}>
                      <span className="font-medium">{x.tipo}</span>
                      <span className="block text-muted-foreground">
                        {x.situacao_rotulo}
                        {x.pericia_em ? ` · perícia ${dataBR(x.pericia_em.slice(0, 10))}` : ''}
                        {x.prazo_recurso_ate ? ` · recorrer até ${dataBR(x.prazo_recurso_ate)}` : ''}
                      </span>
                    </LinkLinha>
                  </li>
                ))}
              </ul>
            )}
            {d.novo_href && <Button asChild className="min-h-11 self-start"><Link href={d.novo_href}>{d.pedidos.length === 0 ? 'Abrir o primeiro pedido' : 'Ver todos os pedidos'}</Link></Button>}
          </CardContent>
        </Card>
      ) : null}
      <Card>
        <CardHeader>
          <CardTitle className="text-base">Leis que valem {lugar ? `em ${lugar}` : 'para a pessoa'}</CardTitle>
        </CardHeader>
        <CardContent>
          {p.direitos.length === 0 ? <p className="text-sm text-muted-foreground">Nenhuma lei cadastrada para esta cidade ainda. A equipe VivaFibro mantém a biblioteca.</p> : (
            <ul className="divide-y divide-border">
              {p.direitos.slice(0, 12).map((l, i) => (
                <li key={`${l.numero}-${i}`} className="flex flex-col gap-1 py-3">
                  <div className="flex flex-wrap items-center gap-2">
                    <span className="text-sm font-semibold">{l.numero}</span>
                    <Badge variant="neutral">{NIVEL[l.nivel] ?? 'Lei'}</Badge>
                  </div>
                  {l.titulo !== l.numero && <p className="text-sm font-medium">{l.titulo}</p>}
                  {l.como_usar && <p className="text-sm text-muted-foreground"><span className="font-medium text-foreground">Como usar: </span>{l.como_usar}</p>}
                </li>
              ))}
            </ul>
          )}
        </CardContent>
      </Card>
      <DeferredComErro data="pedidos_de_direito" titulo="Não foi possível carregar os pedidos acompanhados." fallback={<span />}>
        {p.pedidos_de_direito ? <PedidosDeDireitoCard associadaId={p.associada.id} dados={p.pedidos_de_direito} podeEditar={!!p.pode_editar} /> : <span />}
      </DeferredComErro>
    </div>
  );
}

/** Aba Jurídico: autorizações ao advogado; os casos só o advogado abre. */
function Juridico({ p }: { p: Props }) {
  const j = p.abas?.juridico;
  if (!j || !j.liberado) return <Fechada motivo={j?.motivo ?? 'sem_modulo'} titulo="Jurídico" />;
  return (
    <Card data-contract="juridico">
      <CardHeader><CardTitle className="text-base">Jurídico</CardTitle></CardHeader>
      <CardContent className="flex flex-col gap-3">
        {j.motivo === 'sem_paciente' ? (
          <p className="text-sm text-muted-foreground">O jurídico usa o cadastro de saúde da pessoa. Ele nasce no primeiro atendimento.</p>
        ) : (
          <>
            <Linha titulo="Autorizações ao advogado" valor={j.autorizacoes === 0 ? 'Nenhuma' : String(j.autorizacoes)} muted={j.autorizacoes === 0} />
            {j.advogado ? (
              j.casos.length === 0 ? <p className="text-sm text-muted-foreground">Nenhum caso aberto para esta pessoa.</p> : (
                <ul className="divide-y divide-border">
                  {j.casos.map((c) => <li key={c.id}><LinkLinha href={c.href}><span className="font-medium">{c.tipo}</span><span className="block text-muted-foreground">{c.situacao}</span></LinkLinha></li>)}
                </ul>
              )
            ) : <p className="text-sm text-muted-foreground">Os casos ficam com o advogado. Aqui a associação registra a autorização da pessoa.</p>}
          </>
        )}
        {j.href && <Button variant="outline" asChild className="min-h-11 self-start"><Link href={j.href}>{j.advogado ? 'Abrir o jurídico' : 'Registrar autorização'}</Link></Button>}
      </CardContent>
    </Card>
  );
}

/**
 * Aba Documentos (US-ASSOC-037 · canvas AssocAssociadaDocs): os documentos da carteirinha — os mesmos
 * que a pessoa vê no portal — em tabela com situação e validade, quantos faltam e "Pedir documentos que
 * faltam" (mensagem pronta para o WhatsApp autorizado; o sistema não envia). Ao lado, laudos, receitas e
 * exames da Saúde, só com a autorização da pessoa.
 */
function Documentos({ p }: { p: Props }) {
  const enviados = p.documentos.filter((x) => x.entregue).length;
  const faltam = p.documentos.length - enviados;
  const d = p.abas?.documentos;
  const [copiado, setCopiado] = useState(false);
  const pedido = p.pedido_documentos ?? null;
  const copiar = () => {
    if (!pedido) return;
    void navigator.clipboard?.writeText(pedido.mensagem).then(() => setCopiado(true));
  };
  return (
    <div className="grid items-start gap-4 lg:grid-cols-2">
      <Card data-contract="documentos-carteirinha">
        <CardHeader>
          <CardTitle className="text-base">Para a carteirinha</CardTitle>
          <p className="text-sm text-muted-foreground">{enviados} de {p.documentos.length} documentos enviados{faltam > 0 ? ` · ${faltam === 1 ? 'falta 1' : `faltam ${faltam}`} para a carteirinha` : ''}.</p>
        </CardHeader>
        <CardContent className="flex flex-col gap-3">
          <div className="overflow-x-auto">
            <table className="w-full text-sm">
              <caption className="sr-only">Documentos da carteirinha</caption>
              <thead className="border-b border-border text-left text-xs text-muted-foreground">
                <tr><th scope="col" className="py-2 pr-3">Documento</th><th scope="col" className="py-2 pr-3">Situação</th><th scope="col" className="py-2">Validade</th></tr>
              </thead>
              <tbody>
                {p.documentos.map((x) => (
                  <tr key={x.chave} className={cn('border-b border-border', !x.entregue && 'bg-destructive/5')}>
                    <td className="py-2.5 pr-3">{x.titulo}</td>
                    <td className="py-2.5 pr-3"><Badge variant={x.entregue ? 'success' : 'danger'}>{x.entregue ? 'Enviado' : 'Faltando'}</Badge></td>
                    <td className="py-2.5 text-muted-foreground">{x.validade ?? '—'}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          <p className="text-xs text-muted-foreground">A pessoa pode enviar pelo portal, mas o conteúdo só aparece para a associação depois que ela autorizar os dados clínicos na aba Autorizações.</p>
          {faltam > 0 && pedido && (
            <div className="flex flex-col gap-2 rounded-lg border border-border p-3" data-contract="pedir-documentos">
              <p className="text-sm font-medium">Pedir documentos que faltam</p>
              <p className="text-sm text-muted-foreground">{pedido.mensagem}</p>
              <div className="flex flex-wrap gap-2">
                <Button variant="outline" className="min-h-11" onClick={copiar}>{copiado ? 'Copiado' : 'Copiar mensagem'}</Button>
                <Button variant="outline" asChild className="min-h-11"><a href={pedido.link} target="_blank" rel="noreferrer">Abrir no WhatsApp</a></Button>
              </div>
              <p className="text-xs text-muted-foreground">O sistema não envia sozinho: a mensagem só fica pronta porque a pessoa autorizou o WhatsApp.</p>
            </div>
          )}
          {faltam > 0 && !pedido && <p className="text-xs text-muted-foreground">Sem WhatsApp autorizado: peça os documentos pelo portal ou pessoalmente.</p>}
        </CardContent>
      </Card>
      {d && !d.liberado ? (
        <Fechada motivo={d.motivo} titulo="Laudos, receitas e exames" liberar={d.motivo === 'sem_autorizacao' ? <Button variant="outline" asChild className="min-h-11"><Link href="/associacoes/associadas?situacao=ativa">Mandar o link do portal</Link></Button> : undefined} />
      ) : d ? (
        <Card data-contract="documentos-paciente">
          <CardHeader><CardTitle className="text-base">Laudos, receitas e exames <span className="text-sm font-normal text-muted-foreground">· {d.itens.length}</span></CardTitle></CardHeader>
          <CardContent className="flex flex-col gap-3">
            {d.itens.length === 0 ? <p className="text-sm text-muted-foreground">Nenhum documento ainda. A pessoa pode mandar foto pelo portal, ou a equipe anexa no atendimento.</p> : (
              <ul className="divide-y divide-border">
                {d.itens.map((x) => (
                  <li key={x.id}>
                    <LinkLinha href={x.url} externo>
                      <span className="font-medium">{x.tipo}</span>{x.pendente && <Badge variant="warning" className="ml-2">Para aceitar</Badge>}
                      <span className="block text-muted-foreground">{[x.data ? dataBR(x.data.slice(0, 10)) : null, x.quem].filter(Boolean).join(' · ')}</span>
                    </LinkLinha>
                  </li>
                ))}
              </ul>
            )}
            {d.href && <Button variant="outline" asChild className="min-h-11 self-start"><a href={d.href}>Anexar documento</a></Button>}
          </CardContent>
        </Card>
      ) : null}
      <DeferredComErro data="laudo_conferencia" titulo="Não foi possível carregar a conferência do laudo." fallback={<span />}>
        {p.laudo_conferencia ? <ConferenciaDoLaudoCard associadaId={p.associada.id} dados={p.laudo_conferencia} podeEditar={!!p.pode_editar} /> : <span />}
      </DeferredComErro>
    </div>
  );
}

/** Aba Autorizações: o que a pessoa autorizou; retirar a pedido dela. "Fazer parte" se encerra em Desligar. */
function Autorizacoes({ p }: { p: Props }) {
  const [enviando, setEnviando] = useState<string | null>(null);
  const [erro, setErro] = useState<string | null>(null);
  const retirar = (finalidade: string) => {
    setEnviando(finalidade);
    setErro(null);
    router.post(`/associacoes/associadas/${p.associada.id}/consentimentos/${finalidade}/revogar`, {}, { preserveScroll: true, onError: (e) => setErro(primeiroErro(e)), onFinish: () => setEnviando(null) });
  };
  return (
    <Card data-contract="autorizacoes">
      <CardHeader>
        <CardTitle className="text-base">Autorizações</CardTitle>
        <p className="text-sm text-muted-foreground">Dadas pela própria pessoa, pelo portal ou no cadastro. Ela muda de ideia quando quiser.</p>
      </CardHeader>
      <CardContent className="flex flex-col gap-3">
        <ErroDaAcao mensagem={erro} onFechar={() => setErro(null)} />
        {p.aceite_pendente && (
          <p className="rounded-lg border border-warning/40 bg-warning/10 px-3 py-2 text-sm" role="status">
            Aceite pendente: a pessoa ainda não confirmou que quer fazer parte da associação. Mande o link do portal para ela confirmar.
          </p>
        )}
        <ul className="divide-y divide-border">
          {p.termos.map((t) => {
            const sim = p.autorizacoes[t.finalidade] === true;
            return (
              <li key={t.finalidade} className="flex flex-col gap-2 py-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                  <p className="text-sm font-medium">{t.titulo}</p>
                  <p className="text-xs text-muted-foreground">{t.texto}</p>
                </div>
                <div className="flex items-center gap-2">
                  <Badge variant={sim ? 'success' : 'neutral'}>{sim ? 'Autorizado' : 'Não autorizado'}</Badge>
                  {sim && !t.obrigatorio && p.pode_editar && (
                    <Button variant="outline" className="min-h-11" disabled={enviando !== null} onClick={() => retirar(t.finalidade)}>Retirar</Button>
                  )}
                </div>
              </li>
            );
          })}
        </ul>
      </CardContent>
    </Card>
  );
}

export default function Paciente(props: Props) {
  const { associada: a } = props;
  const inicial = typeof window !== 'undefined' ? new URLSearchParams(window.location.search).get('aba') : null;
  // `?aba=mensalidade` (link da tela de Mensalidades) abre Dados, onde mora o cartão da mensalidade.
  const [aba, setAba] = useState<Aba>(ABAS.some((x) => x.value === inicial) ? (inicial as Aba) : 'dados');
  const sub = [
    [a.cidade, a.uf].filter(Boolean).join('/'),
    a.celular || null,
    a.entrou_em ? `associado desde ${dataBR(a.entrou_em)}` : null,
  ].filter(Boolean).join(' · ');
  const trocar = (v: Aba) => {
    setAba(v);
    if (typeof window !== 'undefined') window.history.replaceState(window.history.state, '', `${window.location.pathname}?aba=${v}`);
  };

  return (
    <>
      {/* Contraste (U1-09 · WCAG 1.4.3): as abas inativas do SubNav e os selos `neutral` põem o texto
          `muted-foreground` sobre o fundo `muted`. No tema claro isso dá 4,35:1 (#75736b sobre #f6f5f2),
          abaixo de 4,5:1. A ficha escurece só o token de texto apagado no tema claro (oklch 0,55 → 0,50:
          5,5:1 sobre `muted`, 6:1 sobre branco), sem mudar o tom; no escuro herda o token do tema (7,2:1). */}
      <div data-screen-label="Associação · Ficha do associado" className="[--color-muted-foreground:oklch(0.50_0.012_90)] dark:[--color-muted-foreground:inherit]">
        <div data-contract="cabecalho">
          <PageHeader
            title={a.nome || 'Associado'}
            subtitle={sub}
            actions={
              <div className="flex flex-wrap items-center gap-2">
                <Badge variant={a.situacao === 'ativa' ? 'success' : 'neutral'}>{a.situacao === 'ativa' ? 'Ativo' : 'Desligado'}</Badge>
                {props.aceite_pendente && <Badge variant="warning">Aceite pendente</Badge>}
                {props.mensalidade && <MensalidadeBadge m={props.mensalidade} />}
              </div>
            }
          />
        </div>
        <div className="flex flex-col gap-4 p-4">
          {/* Switch in-page (sem trocar de tela): SubNav do DS. No celular, 3 × 2 e 44 px por aba. */}
          <div data-contract="abas-ficha">
            <SubNav
              variant="segmented"
              items={ABAS.map((x) => ({ value: x.value, label: x.label, testId: `aba-${x.value}` }))}
              value={aba}
              onChange={(v) => trocar(v as Aba)}
              ariaLabel="Partes da ficha"
              className="grid w-full grid-cols-3 sm:inline-flex sm:w-auto [&_[role=tab]]:min-h-11 [&_[role=tab]]:justify-center"
            />
          </div>
          <div role="tabpanel" aria-label={ABAS.find((x) => x.value === aba)?.label}>
            {aba === 'dados' && <Dados p={props} />}
            {aba === 'saude' && <Saude p={props} />}
            {aba === 'direitos' && <Direitos p={props} />}
            {aba === 'juridico' && <Juridico p={props} />}
            {aba === 'documentos' && <Documentos p={props} />}
            {aba === 'autorizacoes' && <Autorizacoes p={props} />}
          </div>
        </div>
      </div>
    </>
  );
}

// Layout persistente: o menu fica montado entre as telas (UC-SHELL-13).
Paciente.layout = (page: ReactNode) => {
  const { associada } = dadosDaTela<Props>(page);
  return (
    <AppShellV2 breadcrumbItems={[{ label: 'Associados', href: '/associacoes/associadas' }, { label: associada.nome || 'Associado' }]}>
      {page}
    </AppShellV2>
  );
};
