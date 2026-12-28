import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { toast } from 'sonner';
import { Copy, Download, FileText, Plus, Send } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Textarea } from '@/Components/ui/textarea';
import { Inline, Stack } from '@/Components/layout';
import { CRM_BOTAO, CrmCartao, CrmGaveta, CrmMini, CrmPilula, type TomPilula } from '../../_components/CrmBlocos';
import { crmJson } from '../../_components/crmJson';
import { Campo, Escolha } from '../../_components/vendas';
import { brl, copiar, opcoesDe, useEnviar } from '../../_components/vendasUtil';
import { COMO_ACEITOU, type Contrato, type Proposta } from './tipos';

const SITUACAO: Record<string, [string, TomPilula]> = {
  rascunho: ['Rascunho', 'mute'], aprovacao: ['Espera aprovação', 'warn'], liberada: ['Aprovada para mandar', 'info'], enviada: ['Com o cliente', 'info'], aceita: ['Aceita', 'ok'],
  recusada: ['Recusada', 'neg'], vencida: ['Vencida', 'warn'], substituida: ['Versão antiga', 'mute'], cancelada: ['Cancelada', 'mute'], encerrada: ['Encerrada com o negócio', 'mute'],
};

export function PropostasDoNegocio({ negocioId, propostas, podeEditar, podeGerir, aberto, eu }: { negocioId: number; propostas: Proposta[]; podeEditar: boolean; podeGerir: boolean; aberto: boolean; eu: number }) {
  const [link, setLink] = useState<{ url: string; texto: string; outro: boolean } | null>(null);
  const [gerando, setGerando] = useState<number | null>(null);
  const [aprovar, setAprovar] = useState<Proposta | null>(null);
  const [cancelar, setCancelar] = useState<Proposta | null>(null);
  const [aceitar, setAceitar] = useState<Proposta | null>(null);
  const [trocar, setTrocar] = useState<Proposta | null>(null);
  const gerar = async (p: Proposta) => {
    setGerando(p.id);
    const r = await crmJson<{ url: string; texto: string }>(`/crm/ofertas/${p.id}/link`, 'POST');
    setGerando(null);
    if (r.ok && r.dados) {
      setLink({ ...r.dados, outro: p.situacao === 'enviada' });
      router.reload({ only: ['propostas', 'historia', 'ajuda', 'negocio'] }); // a proposta passa a “Com o cliente”
    } else toast.error(r.msg ?? 'Não foi possível gerar o link.');
  };
  return (
    <CrmCartao data-contract="negocio-propostas" titulo="Propostas"
      acao={podeEditar && aberto ? <Button asChild size="sm" className={CRM_BOTAO}><Link href={`/crm/negocios/${negocioId}/proposta`}><Plus aria-hidden /> Nova proposta</Link></Button> : undefined}>
      {propostas.length === 0 && <p className="m-0 py-2 text-sm text-muted-foreground">Nenhuma proposta ainda.</p>}
      <ul className="m-0 list-none divide-y divide-border p-0">
        {propostas.map((p) => {
          const [rotulo, tom] = SITUACAO[p.situacao] ?? [p.situacao, 'mute' as const];
          const vai = ['rascunho', 'liberada', 'enviada'].includes(p.situacao) && !(p.situacao === 'rascunho' && p.niveis_exigidos > 0);
          return (
            <li key={p.id} className="py-3 first:pt-0 last:pb-0">
              <Inline justify="between" gap={3} wrap>
                <span className="min-w-0 flex-1">
                  <Inline gap={2} wrap><span className="text-sm font-medium">{p.titulo}</span><CrmPilula tom={tom}>{rotulo}</CrmPilula></Inline>
                  <span className="mt-1 block text-xs text-muted-foreground">Nº {p.numero}, versão {p.versao}{p.autor ? ` · ${p.autor}` : ''} · válida até {p.valida_ate}{p.desconto_pct > 0 ? ` · maior desconto ${p.desconto_pct.toLocaleString('pt-BR')}%` : ''}</span>
                </span>
                <Inline gap={1} wrap>
                  <Button asChild variant="ghost" size="sm" className={CRM_BOTAO}><a href={`/crm/ofertas/${p.id}/pdf`} target="_blank" rel="noreferrer"><FileText aria-hidden /> PDF</a></Button>
                  {podeEditar && aberto && !['aceita', 'substituida'].includes(p.situacao) && <Button asChild variant="ghost" size="sm" className={CRM_BOTAO}><Link href={`/crm/negocios/${negocioId}/proposta/${p.id}`}>{['rascunho', 'aprovacao', 'liberada'].includes(p.situacao) ? 'Editar' : 'Nova versão'}</Link></Button>}
                  {podeGerir && p.situacao === 'aprovacao' && p.autor_id !== eu && <Button size="sm" className={CRM_BOTAO} onClick={() => setAprovar(p)}>Decidir desconto</Button>}
                  {podeEditar && vai && <Button variant="outline" size="sm" className={CRM_BOTAO} disabled={gerando !== null} onClick={() => (p.situacao === 'enviada' ? setTrocar(p) : gerar(p))}><Send aria-hidden /> {gerando === p.id ? 'Gerando…' : p.situacao === 'enviada' ? 'Gerar outro link' : 'Mandar ao cliente'}</Button>}
                  {podeEditar && aberto && vai && <Button variant="outline" size="sm" className={CRM_BOTAO} onClick={() => setAceitar(p)}>Registrar aceite</Button>}
                  {podeEditar && aberto && ['rascunho', 'aprovacao', 'liberada', 'enviada', 'vencida'].includes(p.situacao) && <Button variant="ghost" size="sm" className={CRM_BOTAO} onClick={() => setCancelar(p)}>Cancelar</Button>}
                </Inline>
              </Inline>
              <ul className="m-0 mt-2 list-none p-0 text-sm">
                {p.opcoes.map((o) => (
                  <Inline asChild key={o.opcao} justify="between" gap={3} wrap className="gap-y-0 py-0.5">
                    <li><span className="text-muted-foreground">{p.opcoes.length > 1 ? o.nome : 'Total'}{p.opcao_aceita === o.opcao ? ' (escolhida)' : ''}</span>
                      <span className="tabular-nums">{[o.mensal > 0 ? `${brl(o.mensal)} por mês` : null, o.unico > 0 ? `${brl(o.unico)} uma vez` : null].filter(Boolean).join(' + ') || brl(0)}</span></li>
                  </Inline>
                ))}
              </ul>
              {p.situacao === 'aprovacao' && (p.autor_id === eu || !podeGerir) && (
                <p className="m-0 mt-1 text-xs text-muted-foreground">Outra pessoa que gerencia vendas precisa aprovar este desconto. Se é você quem decide, aumente o limite em Ajustes de venda e salve a proposta de novo.</p>
              )}
              {(p.decidida_em || p.motivo || p.situacao === 'enviada' || p.aberturas > 0) && (
                <p className="m-0 mt-1 text-xs text-muted-foreground">
                  {p.decidida_em ? `${p.situacao === 'aceita' ? 'Aceita' : 'Respondida'} por ${p.decidida_por ?? 'cliente'} em ${p.decidida_em}.` : p.aberturas > 0 ? `O cliente abriu ${p.aberturas} ${p.aberturas > 1 ? 'vezes' : 'vez'}, a última em ${p.ultima_abertura_em}.` : p.situacao === 'enviada' ? 'O cliente ainda não abriu.' : ''}
                  {p.motivo ? ` Motivo: ${p.motivo}` : ''}
                </p>
              )}
            </li>
          );
        })}
      </ul>
      {link && (
        <CrmGaveta titulo="Proposta pronta para mandar" subtitulo="Copie e mande pelo WhatsApp ou e-mail. O sistema não manda sozinho." onFechar={() => setLink(null)}
          rodape={<><Button variant="outline" onClick={() => copiar(link.url, 'Link copiado.')}><Copy aria-hidden /> Só o link</Button><Button onClick={() => copiar(link.texto, 'Texto copiado.')}><Copy aria-hidden /> Copiar o texto</Button></>}>
          <Stack gap={3} className="px-[18px] pb-4">
            <Textarea aria-label="Texto para o cliente" readOnly rows={6} value={link.texto} />
            {link.outro && <p className="m-0 text-xs text-muted-foreground">O link anterior desta proposta deixou de valer.</p>}
            <a className="text-sm text-primary underline-offset-4 hover:underline" href={link.url} target="_blank" rel="noreferrer">Ver como o cliente vê</a>
          </Stack>
        </CrmGaveta>
      )}
      {aprovar && <DecidirDesconto p={aprovar} onFechar={() => setAprovar(null)} />}
      {cancelar && <CancelarProposta p={cancelar} onFechar={() => setCancelar(null)} />}
      {aceitar && <RegistrarAceite p={aceitar} onFechar={() => setAceitar(null)} />}
      {trocar && (
        <CrmGaveta titulo="Gerar outro link?" subtitulo={`${trocar.titulo}: o link que já foi mandado deixa de abrir.`} onFechar={() => setTrocar(null)}
          rodape={<><Button variant="outline" onClick={() => setTrocar(null)}>Voltar</Button><Button disabled={gerando !== null} onClick={() => { const p = trocar; setTrocar(null); void gerar(p); }}>Gerar outro link</Button></>}>
          <p className="m-0 px-[18px] pb-4 text-sm text-muted-foreground">Faça isto só se o cliente perdeu o link. Depois, mande o novo para ele.</p>
        </CrmGaveta>
      )}
    </CrmCartao>
  );
}

function RegistrarAceite({ p, onFechar }: { p: Proposta; onFechar: () => void }) {
  const { ocupado, erros, enviar } = useEnviar();
  const [f, setF] = useState({ opcao: String(p.opcoes[0]?.opcao ?? 1), nome: '', como: '' });
  const o = p.opcoes.find((x) => String(x.opcao) === f.opcao);
  const falta = f.nome.trim().length < 3 ? 'Escreva quem aceitou.' : f.como === '' ? 'Diga por onde foi.' : null;
  return (
    <CrmGaveta titulo="Registrar aceite" subtitulo="Para o cliente que aceitou fora do link. Fica escrito quem registrou." onFechar={onFechar}
      rodape={<><Button variant="outline" onClick={onFechar}>Cancelar</Button><Button disabled={ocupado || falta !== null} aria-describedby={falta ? 'ra-falta' : undefined} onClick={() => enviar('post', `/crm/ofertas/${p.id}/aceite`, { opcao: Number(f.opcao), nome: f.nome.trim(), como: f.como }, onFechar)}>{ocupado ? 'Salvando…' : 'Registrar'}</Button></>}>
      <Stack gap={4} className="px-[18px] pb-4">
        {p.opcoes.length > 1 && <Campo id="ra-opcao" rotulo="Opção escolhida"><Escolha id="ra-opcao" valor={f.opcao} opcoes={p.opcoes.map((x) => ({ value: String(x.opcao), label: x.nome }))} aoMudar={(v) => setF({ ...f, opcao: v })} /></Campo>}
        {o && <p className="m-0 rounded-md bg-muted p-3 text-sm tabular-nums">{p.titulo}: {[o.mensal > 0 ? `${brl(o.mensal)} por mês` : null, o.unico > 0 ? `${brl(o.unico)} uma vez` : null].filter(Boolean).join(' + ') || brl(0)}</p>}
        <Campo id="ra-nome" rotulo="Quem aceitou" erro={erros.nome}><Input id="ra-nome" maxLength={60} value={f.nome} onChange={(e) => setF({ ...f, nome: e.target.value })} /></Campo>
        <Campo id="ra-como" rotulo="Por onde" erro={erros.como}><Escolha id="ra-como" valor={f.como} opcoes={opcoesDe(COMO_ACEITOU)} aoMudar={(v) => setF({ ...f, como: v })} /></Campo>
        {falta && <p id="ra-falta" className="m-0 text-xs text-muted-foreground">{falta}</p>}
      </Stack>
    </CrmGaveta>
  );
}

function CancelarProposta({ p, onFechar }: { p: Proposta; onFechar: () => void }) {
  const { ocupado, enviar } = useEnviar();
  const [motivo, setMotivo] = useState('');
  return (
    <CrmGaveta titulo="Cancelar a proposta?" subtitulo={`${p.titulo}: o link deixa de aceitar resposta e avisa que a proposta foi cancelada.`} onFechar={onFechar}
      rodape={<><Button variant="outline" onClick={onFechar}>Voltar</Button><Button variant="destructive" disabled={ocupado} onClick={() => enviar('post', `/crm/ofertas/${p.id}/cancelar`, { motivo: motivo.trim() || null }, onFechar)}>{ocupado ? 'Cancelando…' : 'Cancelar proposta'}</Button></>}>
      <div className="px-[18px] pb-4"><Campo id="cn-motivo" rotulo="Motivo (opcional)" ajuda="Fica na história do negócio. O cliente não vê."><Input id="cn-motivo" maxLength={500} value={motivo} onChange={(e) => setMotivo(e.target.value)} /></Campo></div>
    </CrmGaveta>
  );
}

function DecidirDesconto({ p, onFechar }: { p: Proposta; onFechar: () => void }) {
  const { ocupado, enviar } = useEnviar();
  const [comentario, setComentario] = useState('');
  const mandar = (aprova: boolean) => enviar('post', `/crm/ofertas/${p.id}/aprovar`, { aprova, comentario: comentario.trim() || null }, onFechar);
  return (
    <CrmGaveta titulo="Aprovar o desconto?" subtitulo={`${p.titulo}: ${p.desconto_pct.toLocaleString('pt-BR')}% de desconto, pedido por ${p.autor ?? 'vendedor'}`} onFechar={onFechar}
      rodape={<><Button variant="outline" disabled={ocupado} onClick={() => mandar(false)}>Devolver</Button><Button disabled={ocupado} onClick={() => mandar(true)}>Aprovar</Button></>}>
      <div className="px-[18px] pb-4"><Campo id="ap-coment" rotulo="Comentário (opcional)"><Input id="ap-coment" maxLength={500} value={comentario} onChange={(e) => setComentario(e.target.value)} /></Campo></div>
    </CrmGaveta>
  );
}

export function ContratoDoNegocio({ negocioId, c, podeEditar, podeGerir, comMensalidade }: { negocioId: number; c: Contrato; podeEditar: boolean; podeGerir: boolean; comMensalidade: boolean }) {
  const { ocupado, erros, enviar } = useEnviar();
  const [criando, setCriando] = useState(false);
  const [dia, setDia] = useState('');
  const [guardando, setGuardando] = useState(false);
  const [arquivo, setArquivo] = useState<File | null>(null);
  return (
    <CrmCartao data-contract="negocio-contrato" titulo={c.aditivo ? 'Contrato (acréscimo)' : 'Contrato'}
      acao={<Button asChild variant="outline" size="sm" className={CRM_BOTAO}><a href={`/crm/negocios/${negocioId}/contrato/pdf`} target="_blank" rel="noreferrer"><FileText aria-hidden /> PDF para assinar</a></Button>}>
      <CrmMini linhas={[
        ['Por mês', brl(c.valor_mensal)], ['Uma vez', brl(c.valor_unico)],
        ...(c.aditivos.length || c.aditivo ? [['Por mês, com os acréscimos', brl(c.mensal_com_aditivos)]] : []),
        ...(c.aceito_por ? [['Aceito por', `${c.aceito_por}, ${c.aceito_em}`]] : []),
        ...(c.assinado ? [['Assinado por', c.assinado.por.map((a) => a.nome).join(', ')]] : []),
        ...(c.cobra_hoje !== null ? [['Mensalidade cobrada hoje', brl(c.cobra_hoje)]] : []),
        ...(c.mensalidade_cancelada_em ? [['Mensalidade cancelada em', c.mensalidade_cancelada_em]] : []),
      ]} />
      {c.prometido && <p className="m-0 mt-3 whitespace-pre-line rounded-md bg-muted p-3 text-sm"><strong className="font-medium">Prometido ao cliente:</strong> {c.prometido}</p>}
      <Inline justify="between" gap={3} wrap className="mt-3" data-contract="contrato-assinado">
        <span className="text-sm text-muted-foreground">{c.assinado ? `Guardado em ${c.assinado.em}. Certificado: ${[...new Set(c.assinado.por.map((a) => a.emissor))].join(', ')}.` : 'Ainda sem assinatura digital.'}</span>
        <Inline gap={2}>
          {c.assinado && <Button asChild variant="outline" size="sm" className={CRM_BOTAO}><a href={`/crm/negocios/${negocioId}/contrato/assinado`}><Download aria-hidden /> Baixar assinado</a></Button>}
          {podeEditar && <Button variant="outline" size="sm" className={CRM_BOTAO} onClick={() => setGuardando(true)}>{c.assinado ? 'Trocar' : 'Guardar assinado'}</Button>}
        </Inline>
      </Inline>
      {guardando && (
        <CrmGaveta titulo="Guardar contrato assinado" subtitulo="O sistema confere se é este contrato e se nada mudou depois da assinatura." onFechar={() => setGuardando(false)}
          rodape={<><Button variant="outline" onClick={() => setGuardando(false)}>Cancelar</Button><Button disabled={ocupado || !arquivo} onClick={() => enviar('post', `/crm/negocios/${negocioId}/contrato/assinado`, { arquivo }, () => { setGuardando(false); setArquivo(null); })}>{ocupado ? 'Conferindo…' : 'Conferir e guardar'}</Button></>}>
          <Stack gap={4} className="px-[18px] pb-4">
            <ol className="m-0 list-decimal pl-5 text-sm"><li>Baixe o PDF para assinar.</li><li>Cada parte assina no gov.br ou com o certificado digital.</li><li>Envie aqui o arquivo com todas as assinaturas.</li></ol>
            <Campo id="c-arq" rotulo="PDF assinado" erro={erros.arquivo ?? erros.geral}><Input id="c-arq" type="file" accept="application/pdf" onChange={(e) => setArquivo(e.target.files?.[0] ?? null)} /></Campo>
            <p className="m-0 text-xs text-muted-foreground">Para conferir quem emitiu o certificado, use o <a className="underline underline-offset-4" href="https://validar.iti.gov.br" target="_blank" rel="noreferrer">validador do governo</a>.</p>
          </Stack>
        </CrmGaveta>
      )}
      {comMensalidade && podeGerir && c.mensal_com_aditivos > 0 && (
        c.assinatura_id === null || c.mensalidade_cancelada_em ? (
          <Inline justify="between" gap={3} wrap className="mt-3">
            <span className="text-sm text-muted-foreground">{c.mensalidade_cancelada_em ? 'A mensalidade foi cancelada. Nada é cobrado.' : 'Este contrato ainda não vira cobrança.'}</span>
            <Button size="sm" onClick={() => setCriando(true)}>Criar mensalidade</Button>
          </Inline>
        ) : c.mensalidade_diferente && (
          <Inline justify="between" gap={3} wrap className="mt-3 rounded-md border border-warning/40 bg-warning/10 p-3">
            <span className="text-sm">O contrato soma {brl(c.mensal_com_aditivos)} e a cobrança está em {brl(c.cobra_hoje ?? 0)}.</span>
            <Button size="sm" disabled={ocupado} onClick={() => enviar('patch', `/crm/negocios/${negocioId}/mensalidade`, { valor_visto: c.mensal_com_aditivos })}>Cobrar {brl(c.mensal_com_aditivos)}</Button>
          </Inline>
        )
      )}
      {criando && (
        <CrmGaveta titulo="Criar mensalidade" subtitulo={`${brl(c.mensal_com_aditivos)} por mês, a partir da data que você escolher.`} onFechar={() => setCriando(false)}
          rodape={<><Button variant="outline" onClick={() => setCriando(false)}>Cancelar</Button><Button disabled={ocupado || !dia} onClick={() => enviar('post', `/crm/negocios/${negocioId}/mensalidade`, { primeira_cobranca: dia }, () => setCriando(false))}>{ocupado ? 'Criando…' : 'Criar'}</Button></>}>
          <div className="px-[18px] pb-4"><Campo id="m-dia" rotulo="Dia da primeira cobrança" erro={erros.primeira_cobranca} ajuda="Nada é cobrado antes deste dia. Se combinou carência, ponha a data depois dela."><Input id="m-dia" type="date" value={dia} onChange={(e) => setDia(e.target.value)} /></Campo></div>
        </CrmGaveta>
      )}
    </CrmCartao>
  );
}
