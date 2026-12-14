// @memcofre
//   tela: /associacoes/m/{token}/descontos · /pesquisas · /aulas
//   module: Associacoes
//   stories: US-ASSOC-044 (exames com desconto) · US-ASSOC-045 (pesquisa) · US-ASSOC-046 (aulas em grupo) · US-ASSOC-048 (voucher) · US-ASSOC-049 (uso do voucher) · US-ASSOC-051 (agrupado por parceiro)
//   permissao: pública (sem login) — mesmo link + PIN da área do associado
//
// O que a associação oferece no app. Celular primeiro: letra de 16 px, alvos de 44 px, sem jargão.
//  - Exames com desconto: parceiro, preço com desconto e coleta em grupo, sem nunca falar em plano (cartilha ANS); caminho
//    pelo SUS quando o SUS faz o exame. Consultas por especialidade também (tabela do parceiro).
//  - Voucher (US-ASSOC-048): o associado pede; desconto sai liberado na hora, gratuidade espera a associação.
//    O liberado abre numa página própria para imprimir ou salvar em PDF.
//  - Pesquisa: responder é opcional; a pessoa vê o que respondeu e pode retirar.
//  - Aulas em grupo: só existe no Premium; avaliação antes da 1ª aula; turma de até 6; mensalidade em
//    aberto não tira a vaga; nunca oferta de compra. Os outros inscritos não aparecem.
import { Head } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { ArrowLeft, CalendarDays, Check, ClipboardList, Info, MapPin, Printer, Ticket, Users } from 'lucide-react';
import { Inline, Stack } from '@/Components/layout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { porParceiro } from '../_components/porParceiro';
import { buscarDescontos } from '../_components/buscaDescontos';

interface Desconto { id: number; parceiro: string; tipo: 'exame' | 'consulta'; exame: string; preco_particular: number | null; preco_desconto: number | null; exige_aprovacao: boolean; como_usar: string; pelo_sus: string | null; coleta: { quando: string; local: string } | null }
interface Voucher { id: number; parceiro: string; servico: string; tipo: string; situacao: 'liberado' | 'vencido' | 'pendente' | 'recusado' | 'usado'; valido_ate: string | null; motivo_recusa: string | null; codigo_uso: string | null; usado_em: string | null; pedido_em: string | null }
interface Pesquisa { id: number; pergunta: string; opcoes: string[]; aberta_ate: string | null; minha: number | null }
interface AulaDoAssociado { id: number; titulo: string; quando: string; profissional: string | null; vagas_livres: number; inscrito: boolean }
interface Aulas { avaliada: boolean; incluida: string; aulas: AulaDoAssociado[] }
interface Props {
  token: string;
  tela: 'descontos' | 'pesquisas' | 'aulas';
  associacao: string | null;
  aviso?: string;
  descontos?: Desconto[];
  vouchers?: Voucher[];
  pesquisas?: Pesquisa[];
  aulas?: Aulas;
}

const TITULO = { descontos: 'Descontos com parceiros', pesquisas: 'Pesquisa da associação', aulas: 'Aulas em grupo' } as const;
const csrf = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
const brl = (v: number) => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
const quando = (s: string) => {
  const [d = '', h] = s.split(' ');
  return `${d.split('-').reverse().join('/')}${h ? ` às ${h}` : ''}`;
};

async function chamar<T>(metodo: 'POST' | 'DELETE', url: string, corpo?: Record<string, unknown>) {
  const res = await fetch(url, {
    method: metodo,
    credentials: 'same-origin',
    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest', ...(corpo ? { 'Content-Type': 'application/json' } : {}) },
    body: corpo ? JSON.stringify(corpo) : undefined,
  });
  const json = (await res.json().catch(() => ({}))) as T & { message?: string; recado?: string | null; proxima?: string | null };
  return { ok: res.ok, json };
}

function Cartao({ children }: { children: ReactNode }) {
  return <li className="rounded-lg border border-border bg-card p-4">{children}</li>;
}

const SITUACAO: Record<Voucher['situacao'], string> = {
  liberado: 'Liberado',
  pendente: 'Esperando a associação aprovar',
  recusado: 'Não aprovado',
  vencido: 'Vencido',
  usado: 'Usado',
};
const data = (s: string | null) => (s ? s.split('-').reverse().join('/') : '');

function MeusVouchers({ token, lista }: { token: string; lista: Voucher[] }) {
  if (lista.length === 0) return null;
  return (
    <Stack gap={3} data-contract="meus-vouchers" role="region" aria-labelledby="da-meus-vouchers">
      <h2 id="da-meus-vouchers" className="text-xl font-semibold">Meus vouchers</h2>
      <ul className="contents">
        {lista.map((v) => (
          <Cartao key={v.id}>
            <Stack gap={2}>
              <span className="text-lg font-semibold">{v.servico}</span>
              <span>{v.parceiro}</span>
              <span className={v.situacao === 'liberado' ? 'font-medium' : 'text-muted-foreground'}>
                {SITUACAO[v.situacao]}{v.situacao === 'liberado' && v.valido_ate ? `, vale até ${data(v.valido_ate)}` : ''}{v.situacao === 'usado' && v.usado_em ? ` em ${data(v.usado_em)}` : ''}
              </span>
              {v.situacao === 'liberado' && v.codigo_uso && (
                <span data-contract="codigo-uso">Código de uso: <strong className="font-mono text-lg tracking-widest">{v.codigo_uso}</strong>. Informe ao parceiro no atendimento.</span>
              )}
              {v.situacao === 'recusado' && v.motivo_recusa && <span className="text-muted-foreground">Motivo: {v.motivo_recusa}</span>}
              {v.situacao === 'liberado' && (
                <a href={`/associacoes/m/${token}/vouchers/${v.id}`} className="inline-flex min-h-11 items-center gap-2 self-start rounded-md border border-border px-4 font-medium">
                  <Printer className="size-5" aria-hidden />Abrir para imprimir
                </a>
              )}
            </Stack>
          </Cartao>
        ))}
      </ul>
    </Stack>
  );
}

function Descontos({ token, aviso, lista, inicial }: { token: string; aviso: string; lista: Desconto[]; inicial: Voucher[] }) {
  const [vouchers, setVouchers] = useState(inicial);
  const [pedindo, setPedindo] = useState<number | null>(null);
  const [erro, setErro] = useState<string | null>(null);
  const [feito, setFeito] = useState<string | null>(null);
  const [busca, setBusca] = useState('');
  const achados = buscarDescontos(lista, busca);
  const pedir = async (d: Desconto) => {
    setPedindo(d.id);
    setErro(null);
    setFeito(null);
    const { ok, json } = await chamar<{ vouchers: Voucher[] }>('POST', `/associacoes/m/${token}/descontos/${d.id}/voucher`);
    setPedindo(null);
    if (ok) {
      setVouchers(json.vouchers);
      setFeito(d.exige_aprovacao
        ? `Pedido de ${d.exame} enviado à associação. Ele aparece em "Meus vouchers" e fica liberado quando ela aprovar.`
        : `Voucher de ${d.exame} pedido. Ele aparece em "Meus vouchers", logo acima.`);
    } else setErro(json.message ?? 'Não deu para pedir o voucher agora. Tente de novo.');
  };
  return (
    <Stack gap={4}>
      <Inline gap={2} align="start" className="rounded-lg bg-muted p-3"><Info className="mt-1 size-5 shrink-0" aria-hidden /><p>{aviso}</p></Inline>
      {erro && <p role="alert" className="rounded-lg border border-destructive p-3 text-destructive">{erro}</p>}
      <p role="status" aria-live="polite" className={feito ? 'rounded-lg border border-border bg-card p-3' : 'sr-only'}>{feito ?? ''}</p>
      <MeusVouchers token={token} lista={vouchers} />
      {lista.length === 0 && <p>Nenhum desconto cadastrado pela associação ainda. Quando ela cadastrar um parceiro, ele aparece aqui.</p>}
      {lista.length > 0 && (
        <Stack gap={1}>
          <label htmlFor="busca-descontos" className="text-lg font-semibold">Procurar exame ou consulta</label>
          <Input id="busca-descontos" type="search" value={busca} onChange={(e) => setBusca(e.target.value)} placeholder="Ex.: reumatologia, ressonância"
            className="min-h-12 text-lg" data-contract="busca-descontos" />
          {busca.trim() !== '' && <span className="text-muted-foreground" aria-live="polite">{achados.length === 0 ? `Nada encontrado para "${busca.trim()}".` : `${achados.length} ${achados.length === 1 ? 'resultado' : 'resultados'}`}</span>}
        </Stack>
      )}
      {porParceiro(achados).map((g) => (
        <Stack key={g.parceiro} gap={3} data-contract="grupo-parceiro">
          <h2 className="text-xl font-semibold">{g.parceiro}</h2>
          <ul className="contents">
            {g.itens.map((d) => (
              <Cartao key={d.id}>
                <Stack gap={2}>
                  <span className="text-lg font-semibold">{d.tipo === 'consulta' ? `Consulta · ${d.exame}` : d.exame}</span>
                  <span>
                    {d.preco_desconto !== null && d.preco_particular !== null && d.preco_particular > d.preco_desconto && (
                      <s className="mr-1 text-muted-foreground">{brl(d.preco_particular)}</s>
                    )}
                    {d.preco_desconto !== null ? brl(d.preco_desconto) : ''}
                  </span>
                  <span className="text-muted-foreground">{d.como_usar}</span>
                  {d.coleta && (
                    <Inline gap={2} align="start"><CalendarDays className="mt-1 size-5 shrink-0" aria-hidden /><span>Coleta em grupo: {quando(d.coleta.quando)}, {d.coleta.local}</span></Inline>
                  )}
                  {d.pelo_sus && (
                    <Inline gap={2} align="start"><MapPin className="mt-1 size-5 shrink-0" aria-hidden /><span>Pelo SUS: {d.pelo_sus}</span></Inline>
                  )}
                  <Button variant="outline" className="min-h-11 self-start text-base" disabled={pedindo === d.id} onClick={() => pedir(d)}
                    aria-label={`${d.exige_aprovacao ? 'Pedir à associação' : 'Pedir voucher'}: ${d.exame}`}>
                    <Ticket className="size-5" aria-hidden />{pedindo === d.id ? 'Pedindo…' : d.exige_aprovacao ? 'Pedir à associação' : 'Pedir voucher'}
                  </Button>
                </Stack>
              </Cartao>
            ))}
          </ul>
        </Stack>
      ))}
    </Stack>
  );
}

function Pesquisas({ token, inicial }: { token: string; inicial: Pesquisa[] }) {
  const [lista, setLista] = useState(inicial);
  const [erro, setErro] = useState<string | null>(null);
  const responder = async (p: Pesquisa, opcao: number) => {
    setErro(null);
    const r = await chamar<{ pesquisas: Pesquisa[] }>('POST', `/associacoes/m/${token}/pesquisas/${p.id}`, { opcao });
    if (r.ok) setLista(r.json.pesquisas); else setErro(r.json.message ?? 'Não deu para guardar agora. Tente de novo.');
  };
  const retirar = async (p: Pesquisa) => {
    setErro(null);
    const r = await chamar<{ pesquisas: Pesquisa[] }>('DELETE', `/associacoes/m/${token}/pesquisas/${p.id}`);
    if (r.ok) setLista(r.json.pesquisas); else setErro(r.json.message ?? 'Não deu para retirar a resposta agora. Tente de novo.');
  };
  if (lista.length === 0) return <p>Nenhuma pesquisa aberta agora. Quando a associação abrir uma, ela aparece aqui.</p>;
  return (
    <Stack gap={4}>
      <p className="text-muted-foreground">Responder é opcional. A associação vê só os totais, sem o seu nome. Você pode retirar a sua resposta quando quiser.</p>
      {erro && <p role="alert" className="rounded-lg border border-destructive p-3 text-destructive">{erro}</p>}
      <ul className="contents">
        {lista.map((p) => (
          <Cartao key={p.id}>
            <Stack gap={3}>
              <span className="text-lg font-semibold">{p.pergunta}</span>
              <Stack gap={2} role="group" aria-label={p.pergunta}>
                {p.opcoes.map((o, i) => (
                  <Button key={o} type="button" variant={p.minha === i ? 'default' : 'outline'} className="min-h-11 justify-start text-base" aria-pressed={p.minha === i} onClick={() => responder(p, i)}>
                    {p.minha === i && <Check className="size-5" aria-hidden />}{o}
                  </Button>
                ))}
              </Stack>
              {p.minha !== null && (
                <Button type="button" variant="ghost" className="min-h-11 self-start text-base" onClick={() => retirar(p)}>Retirar minha resposta</Button>
              )}
            </Stack>
          </Cartao>
        ))}
      </ul>
    </Stack>
  );
}

function AulasEmGrupo({ token, inicial }: { token: string; inicial: Aulas }) {
  const [estado, setEstado] = useState(inicial);
  const [recado, setRecado] = useState<string | null>(null);
  const entrar = async (a: AulaDoAssociado) => {
    setRecado(null);
    const r = await chamar<{ aulas: Aulas }>('POST', `/associacoes/m/${token}/aulas/${a.id}/inscricao`);
    if (r.json.aulas) setEstado(r.json.aulas);
    if (!r.ok) setRecado([r.json.recado, r.json.proxima ? `Próxima aula: ${quando(r.json.proxima)}.` : null].filter(Boolean).join(' ') || 'Não deu para entrar agora.');
  };
  const sair = async (a: AulaDoAssociado) => {
    setRecado(null);
    const r = await chamar<{ aulas: Aulas }>('DELETE', `/associacoes/m/${token}/aulas/${a.id}/inscricao`);
    if (r.ok) setEstado(r.json.aulas); else setRecado('Não deu para sair da aula agora. Tente de novo.');
  };
  return (
    <Stack gap={4}>
      <p className="text-muted-foreground">{estado.incluida} Até 6 pessoas por aula, com fisioterapeuta. A sua câmera é vista só pela fisioterapeuta.</p>
      {!estado.avaliada && (
        <Inline gap={2} align="start" className="rounded-lg bg-muted p-3"><ClipboardList className="mt-1 size-5 shrink-0" aria-hidden /><p id="da-falta-avaliacao">Antes da primeira aula, a fisioterapeuta faz uma avaliação com você. Fale com a associação para marcar.</p></Inline>
      )}
      {recado && <p role="alert" className="rounded-lg border border-destructive p-3 text-destructive">{recado}</p>}
      {estado.aulas.length === 0 ? <p>Nenhuma aula marcada agora. Quando a associação marcar, ela aparece aqui.</p> : (
        <ul className="contents">
          {estado.aulas.map((a) => (
            <Cartao key={a.id}>
              <Stack gap={2}>
                <span className="text-lg font-semibold">{a.titulo}</span>
                <span>{quando(a.quando)}{a.profissional ? ` · ${a.profissional}` : ''}</span>
                <Inline gap={2}><Users className="size-5" aria-hidden /><span>{a.vagas_livres === 0 ? 'Turma cheia' : a.vagas_livres === 1 ? '1 vaga' : `${a.vagas_livres} vagas`}</span></Inline>
                {a.inscrito ? (
                  <Inline gap={2} wrap>
                    <span className="font-medium">Você está inscrito</span>
                    <Button type="button" variant="ghost" className="min-h-11 text-base" aria-label={`Sair da aula ${a.titulo}`} onClick={() => sair(a)}>Sair da aula</Button>
                  </Inline>
                ) : (
                  <Button type="button" className="min-h-11 self-start text-base" disabled={!estado.avaliada} aria-describedby={!estado.avaliada ? 'da-falta-avaliacao' : undefined} aria-label={`Quero participar da aula ${a.titulo}`} onClick={() => entrar(a)}>Quero participar</Button>
                )}
              </Stack>
            </Cartao>
          ))}
        </ul>
      )}
    </Stack>
  );
}

export default function DaAssociacao({ token, tela, associacao, aviso, descontos, vouchers, pesquisas, aulas }: Props) {
  return (
    <div className="min-h-dvh bg-muted/40 text-base text-foreground" data-screen-label={`Associações · ${TITULO[tela]}`}>
      <Head title={TITULO[tela]} />
      <main className="mx-auto w-full max-w-md px-4 pb-10 pt-4">
        <Stack gap={5}>
          <Stack gap={1}>
            <a href={`/associacoes/m/${token}`} aria-label="Voltar para a minha área" className="inline-flex min-h-11 items-center gap-2 self-start text-base underline-offset-4 hover:underline">
              <ArrowLeft className="size-5" aria-hidden />Voltar
            </a>
            <h1 className="text-2xl font-semibold">{TITULO[tela]}</h1>
            {associacao && <span className="text-muted-foreground">{associacao}</span>}
          </Stack>
          {tela === 'descontos' && <Descontos token={token} aviso={aviso ?? ''} lista={descontos ?? []} inicial={vouchers ?? []} />}
          {tela === 'pesquisas' && <Pesquisas token={token} inicial={pesquisas ?? []} />}
          {tela === 'aulas' && aulas && <AulasEmGrupo token={token} inicial={aulas} />}
        </Stack>
      </main>
    </div>
  );
}
