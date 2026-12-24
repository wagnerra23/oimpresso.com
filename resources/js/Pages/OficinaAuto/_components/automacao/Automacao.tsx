// Aba Automação da Gestão: o sistema acha e prepara, a pessoa envia e decide.
import { Link } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { toast } from 'sonner';
import { Grid, Inline, Stack } from '@/Components/layout';
<<<<<<< HEAD
=======
import useLimiteDaIa from '@/Hooks/useLimiteDaIa';
>>>>>>> 4c95f0d6a167cfcd52f257cd127c6f4c2cc664f7
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import type { Contexto } from '../gestao/partes';
import Lista, { Carregando, Parte, Tabela } from '../gestao/Lista';
import { useLeitura } from '../gestao/useLeitura';
<<<<<<< HEAD
=======
import { avisoDoLimite } from './avisoDoLimite';
>>>>>>> 4c95f0d6a167cfcd52f257cd127c6f4c2cc664f7
import { pedir } from '../recursos/api';
import { dia, diaHora } from '../recursos/tipos';
import { copiarTexto, linkDoWhatsapp } from './copiar';

const Os = ({ os }: { os: number }) => <Link href={`/oficina-auto/ordens-servico/${os}`} className="font-medium underline-offset-2 hover:underline">#{os}</Link>;

function Dia({ c }: { c: Contexto }) {
  const { dados, erro, reler } = useLeitura<{ partes: Array<{ tipo: string; titulo: string; n: number; ordens: number[] }> }>(`automacao/dia?v=${c.vez}`);
  return (
    <Parte titulo="O dia de hoje">
      {dados === null || erro ? <Carregando erro={erro} reler={reler} /> : dados.partes.length === 0 ? <p className="rounded-lg border border-dashed border-border px-4 py-5 text-sm text-muted-foreground">Ninguém esperando por você agora.</p> : (
        <Grid asChild gap={3} className="grid-cols-1 sm:grid-cols-2 lg:grid-cols-3">
          <ul>
            {dados.partes.map((p) => (
              <li key={p.tipo} className="rounded-lg border border-border bg-card px-4 py-3">
                <p className="text-2xl font-semibold tabular-nums tracking-tight text-foreground">{p.n}</p>
                <p className="text-sm text-foreground">{p.titulo}</p>
                {p.tipo === 'agenda' ? <Link href="/oficina-auto/agenda" className="mt-1 block text-sm text-muted-foreground underline underline-offset-2">Abrir a agenda</Link> : (
                  <Inline wrap gap={2} className="mt-1 text-sm text-muted-foreground">{p.ordens.slice(0, 6).map((o) => <Os key={o} os={o} />)}{p.n > 6 ? <span>e mais {p.n - 6}</span> : null}</Inline>
                )}
              </li>
            ))}
          </ul>
        </Grid>
      )}
    </Parte>
  );
}

interface Mensagem { chave: string; titulo: string; os: number | null; cliente: string; placa: string | null; celular: string | null; texto: string }

function Mensagens({ c }: { c: Contexto }) {
  const { dados, erro, reler } = useLeitura<{ mensagens: Mensagem[] }>(`automacao/mensagens?v=${c.vez}`);
  const [ocupada, setOcupada] = useState<string | null>(null);
  const resolver = async (m: Mensagem, usada: boolean) => {
    setOcupada(m.chave);
    try { await pedir('automacao/mensagens', 'POST', { chave: m.chave, usada }); reler(); } catch (e) { toast.error(e instanceof Error ? e.message : 'Não foi possível marcar.'); } finally { setOcupada(null); }
  };
  return (
    <Parte titulo="Mensagens prontas" nota="O texto já está escrito. Quem envia é você.">
      {dados === null || erro ? <Carregando erro={erro} reler={reler} /> : dados.mensagens.length === 0 ? <p className="rounded-lg border border-dashed border-border px-4 py-5 text-sm text-muted-foreground">Nenhum cliente para avisar hoje.</p> : (
        <ul className="divide-y divide-border/60 rounded-lg border border-border bg-card">
          {dados.mensagens.map((m) => {
            const zap = linkDoWhatsapp(m.celular, m.texto);
            return (
              <Inline asChild key={m.chave} justify="between" align="start" gap={4} wrap className="px-4 py-3">
                <li>
                  <div className="min-w-64 flex-1">
                    <p className="text-sm font-medium text-foreground">{m.titulo}</p>
                    <p className="text-xs text-muted-foreground">{[m.cliente, m.placa].filter(Boolean).join(' · ')}{m.os ? <> · OS <Os os={m.os} /></> : null}</p>
                    <p className="mt-1.5 max-w-prose whitespace-pre-line text-sm text-foreground">{m.texto}</p>
                  </div>
                  <Inline gap={2} wrap>
                    {zap ? <Button asChild size="sm" variant="outline"><a href={zap} target="_blank" rel="noreferrer">Abrir no WhatsApp</a></Button> : <Button type="button" size="sm" variant="outline" onClick={() => void copiarTexto(m.texto)}>Copiar texto</Button>}
                    <Button type="button" size="sm" variant="ghost" disabled={ocupada !== null} onClick={() => void resolver(m, true)}>Já enviei</Button>
                    <Button type="button" size="sm" variant="ghost" disabled={ocupada !== null} onClick={() => void resolver(m, false)}>Dispensar</Button>
                  </Inline>
                </li>
              </Inline>
            );
          })}
        </ul>
      )}
    </Parte>
  );
}

interface Pedido { id: number; nome: string; celular: string; placa: string; dia: string; periodo: 'manha' | 'tarde'; motivo: string; vehicle_id: number | null }
interface Livre { inicio: string; box: string | null; mecanico_id: number | null; mecanico: string | null }

function Pedidos({ c }: { c: Contexto }) {
  const { dados, erro, reler } = useLeitura<{ pedidos: Pedido[]; link: string }>(`automacao/pedidos?v=${c.vez}`);
  const aceitar = async (p: Pedido) => {
    let livres: Livre[] = [];
    try { livres = (await pedir<{ horarios: Livre[] }>(`automacao/horarios?de=${p.dia}`)).horarios; } catch { /* sem sugestão, a pessoa escolhe a hora */ }
    c.abrir({
      titulo: `Marcar ${p.placa}`, descricao: `${p.nome} pediu ${dia(p.dia)}, de ${p.periodo === 'manha' ? 'manhã' : 'tarde'}: ${p.motivo}`, confirmar: 'Marcar', url: `automacao/pedidos/${p.id}/aceitar`,
      campos: [
        ...(livres.length > 0 ? [{ nome: 'livre', rotulo: 'Horários livres', tipo: 'lista' as const, obrigatorio: true, inicial: '0',
          opcoes: [...livres.map((l, i) => ({ valor: String(i), nome: [diaHora(l.inicio), l.mecanico, l.box].filter(Boolean).join(' · ') })), { valor: 'outro', nome: 'Outro horário' }] }] : []),
        { nome: 'inicio', rotulo: 'Dia e hora', tipo: 'datahora', obrigatorio: true, inicial: `${p.dia}T${p.periodo === 'manha' ? '08:00' : '13:00'}`, se: (v) => livres.length === 0 || v.livre === 'outro' },
      ],
      corpo: (v) => {
        const l = v.livre === undefined || v.livre === 'outro' ? undefined : livres[Number(v.livre)];
        return l ? { inicio: l.inicio, box_label: l.box, mecanico_id: l.mecanico_id } : { inicio: v.inicio };
      },
    });
  };
  return (
    <Parte titulo="Pedidos de horário" nota="Chegam pelo link que você divulga. Só entram na agenda quando alguém aceita."
      acao={dados ? <Button type="button" size="sm" variant="outline" onClick={() => void copiarTexto(dados.link, 'Link copiado. Vale por um ano.')}>Copiar link</Button> : undefined}>
      {dados === null || erro ? <Carregando erro={erro} reler={reler} /> : (
        <Tabela rotulo="Pedidos de horário" linhas={dados.pedidos} chave={(l) => l.id} vazio="Nenhum pedido esperando."
          colunas={[{ titulo: 'Placa', valor: (l) => <><span className="font-medium">{l.placa}</span>{l.vehicle_id ? null : <span className="block text-xs text-warning-fg">Sem cadastro</span>}</> }, { titulo: 'Cliente', valor: (l) => <>{l.nome}<span className="block text-xs text-muted-foreground">{l.celular}</span></> },
            { titulo: 'Motivo', valor: (l) => l.motivo }, { titulo: 'Quando', valor: (l) => `${dia(l.dia)}, ${l.periodo === 'manha' ? 'manhã' : 'tarde'}` }]}
          acoes={(l) => (
            <>
              {l.vehicle_id ? <Button size="sm" variant="ghost" onClick={() => void aceitar(l)}>Marcar</Button> : <Button asChild size="sm" variant="ghost"><Link href="/oficina-auto/veiculos">Cadastrar</Link></Button>}
              <Button size="sm" variant="ghost" onClick={() => c.abrir({ titulo: `Recusar o pedido de ${l.placa}?`, descricao: 'Ele sai da lista. Avise o cliente.', confirmar: 'Recusar', destrutivo: true, url: `automacao/pedidos/${l.id}/recusar` })}>Recusar</Button>
            </>
          )} />
      )}
    </Parte>
  );
}

function Repetidos({ c }: { c: Contexto }) {
  const { dados, erro, reler } = useLeitura<{ carros: Array<{ vehicle_id: number; placa: string | null; descricao: string; vezes: number; ordens: number[] }>; modelos: Array<{ modelo: string; descricao: string; carros: number }> }>(`automacao/repetidos?v=${c.vez}`);
  return (
    <Parte titulo="Defeitos que voltam" nota="Mesmo serviço no mesmo carro, ou em 3 carros do mesmo modelo, em 12 meses.">
      {dados === null || erro ? <Carregando erro={erro} reler={reler} /> : (
        <Stack gap={4}>
          <Tabela rotulo="Por carro" linhas={dados.carros} chave={(l) => `${l.vehicle_id}${l.descricao}`} vazio="Nenhum serviço repetido no mesmo carro."
            colunas={[{ titulo: 'Carro', valor: (l) => l.placa }, { titulo: 'Serviço', valor: (l) => l.descricao }, { titulo: 'OS', valor: (l) => <Inline wrap gap={2}>{l.ordens.map((o) => <Os key={o} os={o} />)}</Inline> }, { titulo: 'Vezes', numero: true, valor: (l) => l.vezes }]} />
          {dados.modelos.length > 0 ? <Tabela rotulo="Por modelo" linhas={dados.modelos} chave={(l) => `${l.modelo}${l.descricao}`} vazio="" colunas={[{ titulo: 'Modelo', valor: (l) => l.modelo }, { titulo: 'Serviço', valor: (l) => l.descricao }, { titulo: 'Carros', numero: true, valor: (l) => l.carros }]} /> : null}
        </Stack>
      )}
    </Parte>
  );
}

const SITUACAO: Record<string, string> = { abertas: 'OS abertas', atrasadas: 'OS atrasadas', esperando_cliente: 'OS esperando o cliente', esperando_peca: 'OS esperando peça', prontas: 'Carros prontos', entregues: 'Carros entregues' };
interface Achado { situacao: string; dias: number | null; termo: string | null; ordens: Array<{ os: number; placa: string | null; servico: string | null; desde: string | null }> }

function Perguntar() {
<<<<<<< HEAD
=======
  const parada = avisoDoLimite(useLimiteDaIa());
>>>>>>> 4c95f0d6a167cfcd52f257cd127c6f4c2cc664f7
  const [pergunta, setPergunta] = useState('');
  const [r, setR] = useState<Achado | null>(null);
  const [erro, setErro] = useState<string | null>(null);
  const [ocupado, setOcupado] = useState(false);
  const enviar = async (e: FormEvent) => {
    e.preventDefault();
    if (pergunta.trim() === '' || ocupado) return;
    setOcupado(true); setErro(null); setR(null);
    try { setR(await pedir<Achado>('assistente/perguntar', 'POST', { pergunta })); } catch (x) { setErro(x instanceof Error ? x.message : 'A IA não respondeu.'); } finally { setOcupado(false); }
  };
  return (
    <Parte titulo="Pergunte sobre as OS">
<<<<<<< HEAD
      <Inline asChild gap={2}>
=======
      {parada !== null && r === null ? <p className="text-sm text-muted-foreground">{parada}</p> : <Inline asChild gap={2}>
>>>>>>> 4c95f0d6a167cfcd52f257cd127c6f4c2cc664f7
        <form onSubmit={(e) => void enviar(e)}>
          <Input aria-label="Sua pergunta" maxLength={300} value={pergunta} onChange={(e) => setPergunta(e.target.value)} placeholder="Quais carros estão prontos há mais de 3 dias?" />
          <Button type="submit" disabled={ocupado || pergunta.trim() === ''}>{ocupado ? 'Procurando' : 'Perguntar'}</Button>
        </form>
<<<<<<< HEAD
      </Inline>
=======
      </Inline>}
>>>>>>> 4c95f0d6a167cfcd52f257cd127c6f4c2cc664f7
      <div aria-live="polite" className="mt-3 empty:hidden">
        {erro ? <p role="alert" className="text-sm text-destructive-fg">{erro}</p> : null}
        {r ? (
          <Stack gap={2}>
            <p className="text-sm text-muted-foreground">Procurei: {[SITUACAO[r.situacao] ?? r.situacao, r.dias ? `há ${r.dias} dias ou mais` : null, r.termo ? `com "${r.termo}"` : null].filter(Boolean).join(', ')}.</p>
            <Tabela rotulo="Resposta" linhas={r.ordens} chave={(l) => l.os} vazio="Nenhuma OS assim." colunas={[{ titulo: 'OS', valor: (l) => <Os os={l.os} /> }, { titulo: 'Placa', valor: (l) => l.placa }, { titulo: 'Serviço', valor: (l) => l.servico }, { titulo: 'Desde', numero: true, valor: (l) => (l.desde ? dia(l.desde) : '') }]} />
          </Stack>
        ) : null}
      </div>
    </Parte>
  );
}

export default function Automacao({ c }: { c: Contexto }) {
  return (
    <>
      {c.on('ia') ? <Perguntar /> : null}
      {c.on('automacao') ? (
        <>
          <Dia c={c} />
          <Mensagens c={c} />
          <Pedidos c={c} />
          <Lista<{ os: number; placa: string | null; tipo: string; motivo: string }> titulo="Fora do normal" nota="OS abertas com tempo, custo ou margem que pede uma olhada." url={`automacao/fora-do-normal?v=${c.vez}`} chaveDados="avisos" chave={(l) => `${l.os}${l.tipo}${l.motivo}`} vazio="Tudo dentro do normal."
            colunas={[{ titulo: 'OS', valor: (l) => <Os os={l.os} /> }, { titulo: 'Placa', valor: (l) => l.placa }, { titulo: 'O que chamou atenção', valor: (l) => l.motivo }]} />
          <Lista<{ plano: number; placa: string | null; descricao: string; data: string; km: number | null; estimada: boolean; vencido: boolean }> titulo="Manutenção chegando" nota="Próximos 60 dias. Por km, a data é estimada pelo uso do carro." url={`automacao/previsoes?v=${c.vez}`} chaveDados="previsoes" chave={(l) => l.plano} vazio="Nenhuma manutenção nos próximos 60 dias."
            colunas={[{ titulo: 'Carro', valor: (l) => l.placa }, { titulo: 'O que fazer', valor: (l) => l.descricao }, { titulo: 'Km', numero: true, valor: (l) => l.km?.toLocaleString('pt-BR') ?? '' }, { titulo: 'Quando', numero: true, valor: (l) => <span className={l.vencido ? 'font-medium text-warning-fg' : undefined}>{l.vencido ? 'Vencida' : `${l.estimada ? 'Perto de ' : ''}${dia(l.data)}`}</span> }]} />
          <Repetidos c={c} />
        </>
      ) : null}
    </>
  );
}
