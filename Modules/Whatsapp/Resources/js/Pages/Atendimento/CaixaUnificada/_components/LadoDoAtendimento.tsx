// O atendimento em curso, ao lado da conversa (US-WA-335): prazo, chamado, contrato, acessos e histórico.
// Função que a empresa não ligou não aparece.
import { useCallback, useEffect, useState, type ReactNode } from 'react';
import { router } from '@inertiajs/react';
import { Clock, ExternalLink, Trash2 } from 'lucide-react';
import { toast } from 'sonner';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Textarea } from '@/Components/ui/textarea';
import { Inline, Stack } from '@/Components/layout';
import { Escolher } from './Escolher';
import { duracao, horaCurta, pedir } from './pedir';
import type { AssigneeItem, CaixaUnifThread } from './helpers';

interface Lado {
  ligados: string[];
  atendimento: { aberto_em: string; responder_ate: string | null; estourou: boolean; esperando_cliente: boolean; nivel: number; assunto: string | null } | null;
  anteriores: { aberto_em: string; resolvido_em: string; assunto: string | null; solucao: string | null }[];
  chamado: { id: number; numero: string; situacao: string; resposta: string | null } | null;
  contrato: { tem: boolean; nome: string | null; fim: string | null; usados: number; a_parte: number; saldo: number | null; prazo_minutos: number | null } | null;
  orcamento?: { origem: string; nota: string; feitos: { id: number; numero: string; situacao: string }[] } | null;
  dados: { id: number; tipo: 'telefone' | 'acesso_remoto'; rotulo: string | null; valor: string }[];
  outras_conversas: { id: number; nome: string; canal: string | null }[];
  sistema: { empresa_id: number; versao: string | null; ultimo_acesso: string | null; certificado_ate: string | null; certificado_vencendo: boolean } | null;
  agendadas: { id: number; texto: string; enviar_em: string; situacao: 'agendada' | 'aprovar'; autor: string | null }[];
  posso_aprovar: boolean;
  lembretes: { id: number; body: string; due_at: string }[];
  historico: { quando: string; quem: string; o_que: string }[];
}

function Secao({ titulo, children }: { titulo: string; children: ReactNode }) {
  return (
    <Stack gap={1} className="pb-2.5 border-b border-border/50">
      <small className="text-[9.5px] uppercase tracking-[0.06em] text-muted-foreground font-semibold">{titulo}</small>
      {children}
    </Stack>
  );
}

const LINK = 'text-[11px] font-medium text-primary hover:underline disabled:opacity-45';

export default function LadoDoAtendimento({ thread, equipe, onAbrir, podeApagar }: { thread: CaixaUnifThread; equipe: AssigneeItem[]; onAbrir?: (id: number) => void; podeApagar?: boolean }) {
  const [lado, setLado] = useState<Lado | null>(null);
  const [form, setForm] = useState<'chamado' | 'nivel' | 'tempo' | 'dado' | null>(null);
  const [texto, setTexto] = useState('');
  const [numero, setNumero] = useState('');
  const [quem, setQuem] = useState('');
  const [ocupado, setOcupado] = useState(false);
  const id = thread.id;

  const carregar = useCallback(() => {
    pedir<Lado>(route('atendimento.conversa.lado', id)).then(setLado).catch(() => setLado(null));
  }, [id]);
  useEffect(() => { setLado(null); setForm(null); carregar(); }, [carregar]);

  async function fazer(rota: string, params: unknown, corpo: unknown, feito: string, metodo: 'POST' | 'DELETE' = 'POST') {
    setOcupado(true);
    try {
      await pedir(route(rota, params as never), metodo, corpo);
      toast.success(feito);
      setForm(null); setTexto(''); setNumero(''); setQuem('');
      carregar();
      router.reload({ only: ['thread', 'messages', 'conversations', 'stats'] });
    } catch (e) {
      toast.error((e as Error).message);
    } finally {
      setOcupado(false);
    }
  }

  if (!lado) return null;
  const { atendimento: a, contrato: k, sistema: s } = lado;
  const liga = (f: string) => lado.ligados.includes(f);
  const abrir = (f: typeof form) => { setForm(form === f ? null : f); setTexto(''); setNumero(''); setQuem(''); };

  return (
    <div className="flex flex-col gap-2.5" data-testid="caixa-unif-lado">
      {lado.agendadas.map(m => (
        <div key={m.id} className="rounded-md border border-warning/40 bg-warning-soft px-2.5 py-2 text-[12px]" data-testid={`caixa-unif-agendada-${m.id}`}>
          <b className="block text-[11px] font-semibold text-warning-fg">{m.situacao === 'aprovar' ? `${m.autor ?? 'Alguém'} espera aprovação` : `Sai em ${horaCurta(m.enviar_em)}`}</b>
          <p className="whitespace-pre-wrap">{m.texto}</p>
          <Inline gap={3} className="mt-1">
            {m.situacao === 'aprovar' && lado.posso_aprovar && <button type="button" className={LINK} disabled={ocupado} onClick={() => fazer('atendimento.conversa.aprovar', [id, m.id], {}, 'Aprovada e enviada.')}>Aprovar e enviar</button>}
            <button type="button" className={LINK} disabled={ocupado} onClick={() => fazer('atendimento.conversa.cancelar_agendada', [id, m.id], undefined, 'Cancelada.', 'DELETE')}>Cancelar</button>
          </Inline>
        </div>
      ))}

      <Secao titulo="Atendimento">
        {a ? (
          <>
            <span className="text-[12.5px] font-medium">Aberto em {horaCurta(a.aberto_em)}{a.nivel > 1 ? ` · nível ${a.nivel}` : ''}{a.assunto ? ` · ${a.assunto}` : ''}</span>
            {a.responder_ate && <span className={`inline-flex items-center gap-1 text-[12px] ${a.estourou ? 'text-destructive' : 'text-foreground'}`}><Clock size={12} aria-hidden /> {a.estourou ? 'Era para responder até' : 'Responder até'} {horaCurta(a.responder_ate)}</span>}
            {a.esperando_cliente && <span className="text-[12px] text-muted-foreground">Esperando o cliente: o prazo está parado.</span>}
            <Inline gap={3} wrap>
              <button type="button" className={LINK} disabled={ocupado} data-testid="caixa-unif-esperar" onClick={() => fazer('atendimento.conversa.esperar', id, { espera: !a.esperando_cliente }, a.esperando_cliente ? 'O prazo voltou a contar.' : 'Esperando o cliente.')}>{a.esperando_cliente ? 'Voltar a contar' : 'Esperar o cliente'}</button>
              <button type="button" className={LINK} onClick={() => abrir('nivel')}>Passar de nível</button>
              {liga('contratos') && <button type="button" className={LINK} onClick={() => abrir('tempo')}>Anotar tempo</button>}
            </Inline>
          </>
        ) : <span className="text-[12px] text-muted-foreground">Nenhum atendimento aberto.</span>}
        {form === 'nivel' && a && (
          <Stack gap={2} className="mt-1">
            <Textarea rows={2} value={texto} onChange={e => setTexto(e.target.value)} placeholder="O que já foi feito e o que falta" aria-label="Motivo" />
            <Escolher valor={quem} onMudar={setQuem} vazio="Deixar na fila" rotulo="Para quem" opcoes={equipe.map(p => ({ id: p.id, nome: p.name }))} />
            <Inline gap={2}>{[1, 2, 3].filter(n => n !== a.nivel).map(n => <Button key={n} size="sm" variant="outline" disabled={ocupado || texto.trim().length < 5} onClick={() => fazer('atendimento.conversa.nivel', id, { nivel: n, motivo: texto, responsavel_id: quem ? Number(quem) : null }, `Passou para o nível ${n}.`)}>Nível {n}</Button>)}</Inline>
          </Stack>
        )}
        {form === 'tempo' && (
          <Stack gap={2} className="mt-1">
            <Inline gap={2}><Input type="number" min={1} value={numero} onChange={e => setNumero(e.target.value)} placeholder="Minutos" aria-label="Minutos" /><Input value={texto} onChange={e => setTexto(e.target.value)} placeholder="O que foi feito" aria-label="O que foi feito" /></Inline>
            <Inline gap={2}>
              <Button size="sm" disabled={ocupado || !numero} onClick={() => fazer('atendimento.conversa.apontar', id, { minutos: Number(numero), descricao: texto || null }, 'Tempo anotado.')}>No contrato</Button>
              <Button size="sm" variant="outline" disabled={ocupado || !numero} onClick={() => fazer('atendimento.conversa.apontar', id, { minutos: Number(numero), a_parte: true, descricao: texto || null }, 'Tempo anotado para cobrar à parte.')}>Cobrar à parte</Button>
            </Inline>
          </Stack>
        )}
      </Secao>

      <Secao titulo="Chamado">
        {lado.chamado ? <span className="text-[12.5px]"><b className="font-medium">{lado.chamado.numero}</b> · {lado.chamado.situacao}{lado.chamado.resposta ? `: ${lado.chamado.resposta}` : ''}</span> : null}
        <button type="button" className={`${LINK} self-start`} onClick={() => abrir('chamado')} data-testid="caixa-unif-abrir-chamado">Abrir chamado</button>
        {form === 'chamado' && (
          <Stack gap={2}>
            <Textarea rows={3} value={texto} onChange={e => setTexto(e.target.value)} placeholder="O que o cliente fez, o que aconteceu e o que era para acontecer" aria-label="Descrição do chamado" />
            <Escolher valor={numero} onMudar={setNumero} vazio="Gravidade" rotulo="Gravidade" opcoes={[{ id: 4, nome: 'Impede de trabalhar' }, { id: 3, nome: 'Atrapalha muito' }, { id: 2, nome: 'Atrapalha' }, { id: 1, nome: 'Incomoda' }]} />
            <Button size="sm" disabled={ocupado || texto.trim().length < 5} onClick={() => fazer('atendimento.conversa.chamado', id, { texto, gravidade: numero ? Number(numero) : null }, 'Chamado aberto.')}>Abrir</Button>
          </Stack>
        )}
      </Secao>

      {k && (
        <Secao titulo="Contrato de suporte">
          {k.tem ? (
            <span className="text-[12.5px]"><b className="font-medium">{k.nome}</b>{k.saldo !== null ? (k.saldo >= 0 ? ` · restam ${duracao(k.saldo * 60)} no mês` : ` · passou ${duracao(-k.saldo * 60)} do mês`) : ''}{k.a_parte > 0 ? ` · ${duracao(k.a_parte * 60)} à parte` : ''}</span>
          ) : <span className="text-[12.5px] text-warning-fg">Sem contrato de suporte.</span>}
          {(k.a_parte > 0 || !k.tem) && thread.cliente && <a className={LINK} href={`/sells/create?sub_status=quotation&contact_id=${thread.cliente.contact_id}${lado.orcamento ? `&origem=${encodeURIComponent(lado.orcamento.origem)}&nota=${encodeURIComponent(lado.orcamento.nota)}` : ''}`}>Fazer orçamento do serviço à parte</a>}
          {lado.orcamento?.feitos.map(o => <span key={o.id} className="text-[12px]">Orçamento <a className="text-primary hover:underline" href={`/sells/${o.id}`}>{o.numero}</a>: {o.situacao}</span>)}
        </Secao>
      )}

      {thread.cliente && (
        <Secao titulo="Telefones e acesso remoto">
          {lado.dados.map(d => (
            <Inline key={d.id} gap={2} align="center" justify="between" className="text-[12.5px]">
              {d.tipo === 'acesso_remoto'
                ? <a className="inline-flex items-center gap-1 font-mono text-primary hover:underline" href={`anydesk:${d.valor.replace(/\s/g, '')}`} data-testid={`caixa-unif-acesso-${d.id}`}><ExternalLink size={11} aria-hidden /> {d.valor}</a>
                : <span className="font-mono">{d.valor}</span>}
              <span className="flex-1 truncate text-muted-foreground">{d.rotulo}</span>
              <button type="button" aria-label={`Remover ${d.valor}`} className="text-muted-foreground hover:text-destructive" onClick={() => fazer('atendimento.conversa.apagar_dado', [id, d.id], undefined, 'Removido.', 'DELETE')}><Trash2 size={12} aria-hidden /></button>
            </Inline>
          ))}
          {lado.outras_conversas.map(o => <button key={o.id} type="button" className={`${LINK} self-start`} onClick={() => onAbrir?.(o.id)}>{o.nome}{o.canal ? ` · ${o.canal}` : ''}</button>)}
          <button type="button" className={`${LINK} self-start`} onClick={() => abrir('dado')}>Adicionar</button>
          {form === 'dado' && (
            <Stack gap={2}>
              <Input value={numero} onChange={e => setNumero(e.target.value)} placeholder="Telefone com DDD ou número do AnyDesk" aria-label="Número" />
              <Input value={texto} onChange={e => setTexto(e.target.value)} placeholder="De quem é ou qual máquina" aria-label="Rótulo" />
              <Inline gap={2}>
                <Button size="sm" variant="outline" disabled={ocupado || !numero} onClick={() => fazer('atendimento.conversa.guardar_dado', id, { tipo: 'telefone', valor: numero, rotulo: texto || null }, 'Telefone guardado.')}>É telefone</Button>
                <Button size="sm" variant="outline" disabled={ocupado || !numero} onClick={() => fazer('atendimento.conversa.guardar_dado', id, { tipo: 'acesso_remoto', valor: numero, rotulo: texto || null }, 'Acesso guardado.')}>É acesso remoto</Button>
              </Inline>
            </Stack>
          )}
        </Secao>
      )}

      {s && (
        <Secao titulo="Sistema do cliente">
          <span className="text-[12.5px]">{s.versao ? `Versão ${s.versao}` : 'Versão não informada'}{s.ultimo_acesso ? ` · usou em ${horaCurta(s.ultimo_acesso)}` : ''}</span>
          {s.certificado_ate && <span className={`text-[12px] ${s.certificado_vencendo ? 'text-destructive' : 'text-muted-foreground'}`}>Certificado até {s.certificado_ate.split('-').reverse().join('/')}</span>}
        </Secao>
      )}

      {lado.lembretes.length > 0 && (
        <Secao titulo="Seus lembretes">
          {lado.lembretes.map(l => <Inline key={l.id} gap={2} justify="between" className="text-[12px]"><span>{horaCurta(l.due_at)} · {l.body}</span><button type="button" className={LINK} onClick={() => fazer('atendimento.painel.concluir_lembrete', l.id, {}, 'Feito.')}>Feito</button></Inline>)}
        </Secao>
      )}

      {lado.anteriores.length > 0 && (
        <Secao titulo="Atendimentos anteriores">
          {lado.anteriores.map((x, i) => <span key={i} className="text-[12px]">{horaCurta(x.resolvido_em)} · {x.assunto ?? 'Sem assunto'}{x.solucao ? <span className="block text-muted-foreground">{x.solucao}</span> : null}</span>)}
        </Secao>
      )}

      {lado.historico.length > 0 && (
        <details className="pb-2.5 border-b border-border/50 text-[12px]">
          <summary className="cursor-pointer text-[9.5px] uppercase tracking-[0.06em] text-muted-foreground font-semibold">O que mudou</summary>
          <ul className="mt-1 flex flex-col gap-0.5">{lado.historico.map((h, i) => <li key={i}><span className="text-muted-foreground">{horaCurta(h.quando)} · {h.quem}:</span> {h.o_que}</li>)}</ul>
        </details>
      )}

      {liga('ia') && !thread.preview_only && (
        <Inline gap={3} wrap>
          <button type="button" className={LINK} disabled={ocupado} onClick={() => fazer('atendimento.conversa.classificar', id, {}, 'Assunto conferido pela IA.')}>Classificar com IA</button>
          {thread.status === 'resolved' && <button type="button" className={LINK} disabled={ocupado} onClick={() => fazer('atendimento.conversa.rascunhar_artigo', id, {}, 'Rascunho de artigo criado na base de conhecimento.')}>Transformar em artigo</button>}
        </Inline>
      )}

      {podeApagar && (
        <details className="text-[12px]">
          <summary className="cursor-pointer text-[11px] text-muted-foreground">Apagar os dados desta pessoa</summary>
          <p className="my-1 text-muted-foreground">Some o nome, o telefone, as mensagens e os arquivos desta conversa. Não dá para desfazer.</p>
          <Inline gap={2}>
            <Input value={quem} onChange={e => setQuem(e.target.value)} placeholder="Escreva APAGAR" aria-label="Escreva APAGAR para confirmar" />
            <Button size="sm" variant="destructive" disabled={ocupado || quem !== 'APAGAR'} onClick={() => fazer('atendimento.conversa.apagar_pessoa', id, { confirmo: quem }, 'Dados apagados.')}>Apagar</Button>
          </Inline>
        </details>
      )}
    </div>
  );
}
