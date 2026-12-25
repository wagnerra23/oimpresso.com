/**
 * Pages/ComunicacaoVisual/Manutencao — chamados, contratos e serviços do mês (US-COMVIS-069 e 070).
 *
 * Em cima, o que está aberto pelo prazo. O que pode ser feito em cada chamado é a API que decide: na garantia a equipe volta
 * sem cobrar; fora dela vira orçamento.
 *
 * @see Manutencao.charter.md · Manutencao.casos.md · Modules/ComunicacaoVisual/Http/Controllers/ManutencaoController.php
 */
import { useState, type ReactNode } from 'react';
import { Deferred, Head, Link, router } from '@inertiajs/react';
import { Wrench } from 'lucide-react';

import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import ModuleTabs from '@/Components/shared/ModuleTabs';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Skeleton } from '@/Components/ui/skeleton';
import { Checkbox } from '@/Components/ui/checkbox';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Recusa } from './_components/campo';
import { API, brl, chamar, ddmm, dataDoIso, hora, medidaDigitada, useAcao } from './_lib/campo';
import { EscolherEquipe, EscolherJanela, EscolherUm, LinkPronto, Painelzinho, Texto, type Opcao } from './_components/Formulario';
import { comPrefixo } from './_components/rotulos';

export interface Chamado {
  id: number; cliente: string | null; os_id: number | null; os: string | null; ponto: string | null; contrato: string | null; origem: string; descricao: string; servico: string | null; parte: string | null; em_garantia: boolean;
  quem: string | null; telefone: string | null; situacao: string; prazo_em: string | null; estourou: boolean; volta_em: string | null; volta: string | null; instalacao_id: number | null; orcamento_id: number | null;
  solucao: string | null; aberto_em: string | null; resolvido_em: string | null;
  /** Ida de quem não tem OS: uma visita de manutenção, com o que foi feito. */
  visita_id?: number | null; relatorio?: string | null;
  /** A OS que nasceu do orçamento deste chamado. */
  os_do_servico?: { id: number; numero: string; entregue: boolean; cancelada: boolean } | null;
}
interface Preco { servico: string; valor: string; vale_de: string | null; vale_ate: string | null; mensal?: boolean }
interface Medicao { id: number; mes: string; total: string; situacao: string; conferido_por: string | null; observacao: string | null; itens: { dia: string; servico: string; feito: string; valor: string }[]; orcamento_id: number | null }
export interface Contrato {
  id: number; contato_id: number; cliente: string | null; nome: string; inicio: string; fim: string | null; a_cada_meses: number | null; proxima_visita: string | null; prazo_horas: number | null; precos: Preco[]; por_mes?: string; ativo: boolean;
  chamados: number; estourados: number; medicoes: Medicao[];
}
interface Props { abertos: Chamado[]; fechados?: Chamado[]; contratos: Contrato[]; partes: string[]; equipe: Opcao[]; clientes: Opcao[]; ordens: OsEntregue[]; /** Serviços do contrato de cada cliente, sem valor. */ servicos?: Record<string, string[]>; podeMudar: boolean; veValor: boolean }
interface OsEntregue extends Opcao { contato_id?: number | null }

export default function Manutencao({ abertos, fechados, contratos, partes, equipe, clientes, ordens, servicos = {}, podeMudar, veValor }: Props) {
  return (
    <>
      <Head title="Comunicação Visual: manutenção" />
      <div data-contract="cabecalho">
        <PageHeader leading={<Wrench className="h-5 w-5 text-primary" aria-hidden="true" />} title="Manutenção" subtitle="Chamados pelo prazo, garantia e contratos." below={<ModuleTabs modulo="Comunicação Visual" active="manutencao" />} />
      </div>
      <Grid cols={1} gap={6} className={podeMudar ? 'items-start p-6 xl:grid-cols-[minmax(0,1fr)_390px]' : 'items-start p-6'}>
        <Stack gap={4}>
          <Card data-contract="abertos">
            <CardHeader><CardTitle>Abertos ({abertos.length})</CardTitle></CardHeader>
            <CardContent>
              {abertos.length === 0 ? <p className="text-sm text-muted-foreground">Nenhum chamado aberto.</p> : <ul className="divide-y divide-border">{abertos.map((c) => <LinhaChamado key={c.id} c={c} equipe={equipe} pode={podeMudar} veValor={veValor} />)}</ul>}
            </CardContent>
          </Card>
          {veValor && <Contratos contratos={contratos} clientes={clientes} />}
          <Card data-contract="fechados">
            <CardHeader><CardTitle>Últimos fechados</CardTitle></CardHeader>
            <CardContent>
              <Deferred data="fechados" fallback={<Skeleton className="h-20" />}>
                <ul className="divide-y divide-border text-sm">{(fechados ?? []).map((c) => <li key={c.id} className="py-2"><span className="font-medium">{c.descricao}</span> <span className="text-muted-foreground">{[c.cliente, dataDoIso(c.resolvido_em), c.solucao].filter(Boolean).join(' · ')}</span></li>)}</ul>
              </Deferred>
            </CardContent>
          </Card>
        </Stack>
        {podeMudar && <AbrirChamado partes={partes} clientes={clientes} ordens={ordens} servicos={servicos} />}
      </Grid>
    </>
  );
}

export function LinhaChamado({ c, equipe, pode, veValor }: { c: Chamado; equipe: Opcao[]; pode: boolean; veValor: boolean }) {
  const { ocupado, erro, agir } = useAcao(['abertos', 'fechados', 'contratos']);
  const [aba, setAba] = useState<'volta' | 'orcar' | 'fechar' | null>(null);
  const [j, setJ] = useState({ dia: '', de: '09:00', ate: '10:00' });
  const [quem, setQuem] = useState<number[]>([]);
  const [texto, setTexto] = useState('');
  const url = `${API}/chamados/${c.id}`;
  const semOs = c.os_id === null;
  const marcada = (c.instalacao_id !== null || c.visita_id != null) && c.volta !== 'cancelada';
  const servico = c.os_do_servico ?? null;
  // Já há o que contar: a OS do serviço entregue, ou a ida feita. O chamado só espera ser fechado.
  const pronto = servico?.entregue ? `Feito na ${comPrefixo(servico.numero)}` : c.volta === 'feita' ? (c.relatorio ?? '') : null;
  const estoura = c.prazo_em !== null && j.dia !== '' && `${j.dia}T${j.ate}` > c.prazo_em.slice(0, 16);
  const fazer = async (f: () => Promise<unknown>) => { if (await agir(f)) setAba(null); };
  return (
    <li id={`chamado-${c.id}`} className="scroll-mt-4 py-3 target:bg-muted/50" data-chamado={c.id}>
      <Stack gap={2}>
        <Inline wrap gap={2}>
          <span className="font-medium">{c.descricao}</span>
          {c.em_garantia && <Badge variant="success">Na garantia</Badge>}
          {c.volta_em && marcada && <Badge variant={c.volta === 'feita' || c.volta === 'concluida' ? 'success' : 'info'}>{c.volta === 'feita' || c.volta === 'concluida' ? 'Feita' : 'Marcada'} {ddmm(c.volta_em)} {hora(c.volta_em)}</Badge>}
          {c.prazo_em && <Badge variant={c.estourou ? 'destructive' : 'neutral'} className="ml-auto">{c.estourou ? 'Estourou' : 'Até'} {ddmm(c.prazo_em)} {hora(c.prazo_em)}</Badge>}
        </Inline>
        <p className="text-sm text-muted-foreground">{[c.cliente, c.os && comPrefixo(c.os), c.ponto, c.contrato, c.parte ?? c.servico, c.quem && `pedido por ${c.quem}`, c.telefone].filter(Boolean).join(' · ')}</p>
        {servico && <p className="text-sm">{servico.entregue ? 'O serviço já foi entregue na ' : servico.cancelada ? 'O orçamento virou uma OS que foi cancelada: ' : 'O serviço está em andamento na '}<a className="text-primary underline-offset-2 hover:underline" href={`/comunicacao-visual/ordens/${servico.id}`}>{comPrefixo(servico.numero)}</a>.{servico.entregue ? ' Falta só fechar o chamado.' : ''}</p>}
        {c.volta === 'feita' && c.relatorio && <p className="text-sm">O que foi feito: {c.relatorio}</p>}
        <Recusa erro={erro} />
        {pode && aba === null && (
          <Inline wrap gap={2}>
            {pronto !== null && <Button type="button" size="sm" onClick={() => { setTexto(pronto); setAba('fechar'); }}>Fechar o chamado</Button>}
            {!marcada && !servico?.entregue && <Button type="button" size="sm" onClick={() => setAba('volta')}>{semOs ? 'Marcar a ida' : 'Marcar a volta'}</Button>}
            {marcada && <Button asChild size="sm" variant="outline"><a href={c.visita_id != null ? `/comunicacao-visual/visitas/${c.visita_id}` : `/comunicacao-visual/instalacoes/${c.instalacao_id}`}>{c.visita_id != null ? 'Abrir a ida' : 'Abrir a volta'}</a></Button>}
            {!c.em_garantia && c.orcamento_id === null && veValor && <Button type="button" size="sm" variant="outline" onClick={() => setAba('orcar')}>Fazer orçamento</Button>}
            {c.orcamento_id !== null && <Button asChild size="sm" variant="outline"><a href={`/comunicacao-visual?orcamento=${c.orcamento_id}`}>Abrir orçamento</a></Button>}
            {pronto === null && <Button type="button" size="sm" variant="ghost" onClick={() => setAba('fechar')}>Fechar</Button>}
          </Inline>
        )}
        {aba === 'volta' && (
          <Painelzinho nome={semOs ? 'Marcar a ida' : 'Marcar a volta'} enviar="Marcar" ocupado={ocupado} pronto={quem.length > 0 && j.dia !== ''} onVoltar={() => setAba(null)} onEnviar={() => void fazer(() => chamar('POST', `${url}/agendar`, { inicio: `${j.dia} ${j.de}`, fim: `${j.dia} ${j.ate}`, equipe: quem }))}>
            {c.em_garantia && <p className="text-sm">Está na garantia: nada é cobrado e o custo fica na {comPrefixo(c.os)}.</p>}
            {semOs && <p className="text-sm text-muted-foreground">Este cliente não tem OS entregue no sistema: a ida entra na agenda e no dia de quem for, com o pedido e o endereço dele.</p>}
            <EscolherJanela id={`v-${c.id}`} valor={j} onMudar={setJ} />
            {estoura && <p role="status" className="text-sm font-medium text-destructive">Passa do prazo combinado, que é até {ddmm(c.prazo_em!)} às {hora(c.prazo_em)}. Dá para marcar, mas combine com o cliente.</p>}
            {semOs ? <EscolherUm id={`q-${c.id}`} rotulo="Quem vai" valor={quem.length === 1 ? String(quem[0]) : ''} onMudar={(v) => setQuem([Number(v)])} opcoes={equipe} vazio="Escolha a pessoa" /> : <EscolherEquipe equipe={equipe} valor={quem} onMudar={setQuem} />}
          </Painelzinho>
        )}
        {aba === 'orcar' && (
          <Painelzinho nome="Orçamento do chamado" enviar="Criar orçamento" ocupado={ocupado} onVoltar={() => setAba(null)} onEnviar={() => void agir(async () => { const r = await chamar<{ orcamento_id: number }>('POST', `${url}/orcamento`, { valor: texto.trim() ? medidaDigitada(texto) : null }); router.visit(`/comunicacao-visual?orcamento=${r.orcamento_id}`); })}>
            <Texto id={`o-${c.id}`} rotulo="Valor do serviço (R$)" valor={texto} onMudar={setTexto} inputMode="decimal" />
            {c.contrato && <p className="text-xs text-muted-foreground">Serviço com preço no contrato usa a tabela dele.</p>}
          </Painelzinho>
        )}
        {aba === 'fechar' && (
          <Painelzinho nome="Fechar chamado" enviar="Está resolvido" ocupado={ocupado} pronto={texto.trim() !== ''} onVoltar={() => setAba(null)} onEnviar={() => void fazer(() => chamar('POST', `${url}/fechar`, { solucao: texto }))}>
            <Texto id={`f-${c.id}`} rotulo="O que foi feito" valor={texto} onMudar={setTexto} maxLength={500} />
            <div><Button type="button" size="sm" variant="ghost" disabled={ocupado || texto.trim() === ''} onClick={() => void fazer(() => chamar('POST', `${url}/fechar`, { solucao: texto, cancelar: true }))}>Cancelar o chamado</Button></div>
          </Painelzinho>
        )}
      </Stack>
    </li>
  );
}

const FORA = '__fora';

export function AbrirChamado({ partes, clientes, ordens, servicos = {} }: { partes: string[]; clientes: Opcao[]; ordens: OsEntregue[]; servicos?: Record<string, string[]> }) {
  const vazio = { cliente: '', os: '', descricao: '', parte: '', servico: '', quem: '', telefone: '' };
  const [f, setF] = useState(vazio);
  const { ocupado, erro, agir } = useAcao(['abertos', 'contratos']);
  const muda = (k: keyof typeof vazio) => (v: string) => setF((a) => ({ ...a, [k]: v, ...(k === 'os' || k === 'cliente' ? { servico: '' } : {}) }));
  // O cliente da OS vale quando ela foi escolhida: é dele o contrato.
  const dono = f.cliente || String(ordens.find((o) => String(o.id) === f.os)?.contato_id ?? '');
  const doContrato = servicos[dono] ?? [];
  return (
    <Card data-contract="abrir">
      <CardHeader><CardTitle>Abrir chamado</CardTitle></CardHeader>
      <CardContent>
        <Painelzinho nome="Abrir chamado" enviar="Abrir" ocupado={ocupado} pronto={f.descricao.trim() !== '' && (f.cliente !== '' || f.os !== '')} onEnviar={() => void agir(() => chamar('POST', `${API}/chamados`, { os_id: f.os ? Number(f.os) : null, contato_id: f.cliente ? Number(f.cliente) : null, descricao: f.descricao, parte: f.parte || null, servico: f.servico || null, quem: f.quem || null, telefone: f.telefone || null })).then((ok) => { if (ok) setF(vazio); })}>
          <EscolherUm id="ch-os" rotulo="OS entregue" valor={f.os} onMudar={muda('os')} opcoes={ordens} vazio="Escolha a OS" />
          <EscolherUm id="ch-cliente" rotulo="Ou só o cliente" valor={f.cliente} onMudar={muda('cliente')} opcoes={clientes} vazio="Escolha o cliente" />
          <Texto id="ch-desc" rotulo="O que aconteceu" valor={f.descricao} onMudar={muda('descricao')} maxLength={500} placeholder="Metade do letreiro apagada" />
          {partes.length > 0 && <EscolherUm id="ch-parte" rotulo="Parte com defeito" valor={f.parte} onMudar={muda('parte')} opcoes={Object.fromEntries(partes.map((p) => [p, p]))} vazio="Para conferir a garantia" />}
          {partes.length === 0 && <p className="text-xs text-muted-foreground" data-contract="sem-garantia">Sem prazo de garantia cadastrado, nenhum chamado sai como garantia. Cadastre em <Link className="text-primary underline-offset-2 hover:underline" href="/comunicacao-visual/materiais">Materiais, Regras de preço</Link>, uma linha para cada parte.</p>}
          {doContrato.length > 0 && <EscolherUm id="ch-serv" rotulo="Serviço do contrato" valor={f.servico} onMudar={(v) => muda('servico')(v === FORA ? '' : v)} opcoes={{ ...Object.fromEntries(doContrato.map((x) => [x, x])), [FORA]: 'Não está no contrato' }} vazio="Escolha, para usar o preço dele" />}
          <Grid cols={2} gap={3}><Texto id="ch-quem" rotulo="Quem pediu" valor={f.quem} onMudar={muda('quem')} maxLength={120} /><Texto id="ch-tel" rotulo="Telefone" valor={f.telefone} onMudar={muda('telefone')} maxLength={30} inputMode="tel" /></Grid>
          <Recusa erro={erro} />
        </Painelzinho>
      </CardContent>
    </Card>
  );
}

const MEDICAO: Record<string, [string, 'info' | 'success' | 'destructive' | 'neutral']> = { aberta: ['Esperando o cliente', 'info'], conferida: ['Conferida', 'success'], contestada: ['Contestada', 'destructive'], faturada: ['Faturada', 'neutral'] };

export function Contratos({ contratos, clientes }: { contratos: Contrato[]; clientes: Opcao[] }) {
  const { ocupado, erro, agir } = useAcao(['contratos']);
  const [editar, setEditar] = useState<Contrato | 'novo' | null>(null);
  const [link, setLink] = useState<string | null>(null);
  const mes = new Date().toLocaleDateString('sv-SE').slice(0, 7);
  return (
    <Card data-contract="contratos">
      <CardHeader><Inline justify="between"><CardTitle>Contratos</CardTitle>{editar === null && <Button type="button" size="sm" variant="outline" onClick={() => setEditar('novo')}>Novo contrato</Button>}</Inline></CardHeader>
      <CardContent>
        <Stack gap={3}>
          <Recusa erro={erro} />
          {link && <LinkPronto link={link} para="o cliente conferir" />}
          {editar !== null && <FormContrato c={editar === 'novo' ? null : editar} clientes={clientes} fechar={() => setEditar(null)} />}
          {contratos.length === 0 && editar === null && <p className="text-sm text-muted-foreground">Nenhum contrato. Com ele, a visita do período nasce sozinha e o preço de cada serviço já vem pronto.</p>}
          <ul className="divide-y divide-border">
            {contratos.map((c) => (
              <li key={c.id} className="space-y-2 py-3">
                <Inline wrap gap={2}>
                  <span className="font-medium">{c.nome}</span><span className="text-sm text-muted-foreground">{c.cliente}</span>
                  {!c.ativo && <Badge variant="neutral">Parado</Badge>}{c.estourados > 0 && <Badge variant="destructive">{c.estourados} de {c.chamados} fora do prazo</Badge>}
                  <Inline gap={2} className="ml-auto"><Button type="button" size="sm" variant="ghost" onClick={() => setEditar(c)}>Editar</Button><Button type="button" size="sm" variant="outline" disabled={ocupado} onClick={() => void agir(() => chamar('POST', `${API}/contratos/${c.id}/medicoes`, { mes }))}>Fechar o mês</Button></Inline>
                </Inline>
                <p className="text-sm text-muted-foreground">{[c.proxima_visita && `próxima visita ${dataDoIso(c.proxima_visita)}`, c.prazo_horas && `atende em ${c.prazo_horas} h`, Number(c.por_mes ?? 0) > 0 && `${brl(Number(c.por_mes))} por mês`, ((n) => n > 0 && (n === 1 ? '1 serviço com preço' : `${n} serviços com preço`))(c.precos.filter((x) => !x.mensal).length)].filter(Boolean).join(' · ')}</p>
                {c.medicoes.map((m) => (
                  <Inline key={m.id} wrap gap={2} className="text-sm" data-medicao={m.id}>
                    <span>{m.mes.slice(5)}/{m.mes.slice(0, 4)}: {m.itens.length} serviços, {brl(Number(m.total))}</span>
                    <Badge variant={MEDICAO[m.situacao]?.[1] ?? 'neutral'}>{MEDICAO[m.situacao]?.[0] ?? m.situacao}</Badge>
                    {m.observacao && <span className="text-muted-foreground">{m.observacao}</span>}
                    {m.situacao === 'aberta' && <Button type="button" size="sm" variant="outline" disabled={ocupado} onClick={() => void agir(async () => setLink((await chamar<{ link: string }>('POST', `${API}/medicoes/${m.id}/link`)).link))}>Link para conferir</Button>}
                    {m.situacao === 'conferida' && <Button type="button" size="sm" disabled={ocupado} onClick={() => void agir(() => chamar('POST', `${API}/medicoes/${m.id}/faturar`))}>Criar orçamento do mês</Button>}
                    {m.orcamento_id && <a className="text-primary hover:underline" href={`/comunicacao-visual?orcamento=${m.orcamento_id}`}>Abrir orçamento</a>}
                  </Inline>
                ))}
              </li>
            ))}
          </ul>
        </Stack>
      </CardContent>
    </Card>
  );
}

function FormContrato({ c, clientes, fechar }: { c: Contrato | null; clientes: Opcao[]; fechar: () => void }) {
  const { ocupado, erro, agir } = useAcao(['contratos', 'abertos', 'servicos']); // a visita do período nasce junto
  const [f, setF] = useState({ cliente: c ? String(c.contato_id) : '', nome: c?.nome ?? '', inicio: c?.inicio ?? '', fim: c?.fim ?? '', meses: c?.a_cada_meses ? String(c.a_cada_meses) : '', horas: c?.prazo_horas ? String(c.prazo_horas) : '', ativo: c?.ativo ?? true });
  const [precos, setPrecos] = useState(c?.precos.map((p) => ({ servico: p.servico, valor: p.valor.replace('.', ','), de: p.vale_de ?? '', ate: p.vale_ate ?? '', mensal: p.mensal ?? false })) ?? [{ servico: '', valor: '', de: '', ate: '', mensal: false }]);
  const muda = (k: 'cliente' | 'nome' | 'inicio' | 'fim' | 'meses' | 'horas') => (v: string) => setF((a) => ({ ...a, [k]: v }));
  const preco = (i: number, x: Partial<(typeof precos)[number]>) => setPrecos((l) => l.map((p, n) => (n === i ? { ...p, ...x } : p)));
  return (
    <Painelzinho nome="Contrato" enviar="Salvar contrato" ocupado={ocupado} pronto={f.cliente !== '' && f.nome.trim() !== '' && f.inicio !== ''} onVoltar={fechar} onEnviar={() => void agir(() => chamar(c ? 'PUT' : 'POST', `${API}/contratos${c ? `/${c.id}` : ''}`, {
      contato_id: Number(f.cliente), nome: f.nome, inicio: f.inicio, fim: f.fim || null, a_cada_meses: f.meses ? Number(f.meses) : null, prazo_horas: f.horas ? Number(f.horas) : null, ativo: f.ativo,
      precos: precos.filter((p) => p.servico.trim()).map((p) => ({ servico: p.servico, valor: medidaDigitada(p.valor), vale_de: p.de || null, vale_ate: p.ate || null, ...(p.mensal ? { mensal: true } : {}) })),
    })).then((ok) => { if (ok) fechar(); })}>
      <Grid cols={2} gap={3}>
        <EscolherUm id="ct-cliente" rotulo="Cliente" valor={f.cliente} onMudar={muda('cliente')} opcoes={clientes} /><Texto id="ct-nome" rotulo="Nome do contrato" valor={f.nome} onMudar={muda('nome')} maxLength={120} />
        <Texto id="ct-ini" rotulo="Começa" tipo="date" valor={f.inicio} onMudar={muda('inicio')} /><Texto id="ct-fim" rotulo="Termina" tipo="date" valor={f.fim} onMudar={muda('fim')} />
        <Texto id="ct-meses" rotulo="Visita a cada (meses)" valor={f.meses} onMudar={muda('meses')} inputMode="numeric" /><Texto id="ct-horas" rotulo="Atender em (horas)" valor={f.horas} onMudar={muda('horas')} inputMode="numeric" />
      </Grid>
      {precos.map((p, i) => (
        <Grid key={i} cols={2} gap={2} className="sm:grid-cols-4">
          <Texto id={`pr-s${i}`} rotulo="Serviço" valor={p.servico} onMudar={(v) => preco(i, { servico: v })} maxLength={120} /><Texto id={`pr-v${i}`} rotulo="Valor (R$)" valor={p.valor} onMudar={(v) => preco(i, { valor: v })} inputMode="decimal" />
          <Texto id={`pr-d${i}`} rotulo="Vale de" tipo="date" valor={p.de} onMudar={(v) => preco(i, { de: v })} /><Texto id={`pr-a${i}`} rotulo="Até" tipo="date" valor={p.ate} onMudar={(v) => preco(i, { ate: v })} />
          <Inline asChild gap={2} className="min-h-9 text-sm"><label htmlFor={`c-mensal-${i}`}><Checkbox id={`c-mensal-${i}`} checked={p.mensal} onCheckedChange={(v) => preco(i, { mensal: v === true })} />Cobrar todo mês</label></Inline>
        </Grid>
      ))}
      <div><Button type="button" size="sm" variant="ghost" onClick={() => setPrecos((l) => [...l, { servico: '', valor: '', de: '', ate: '', mensal: false }])}>Mais um serviço</Button></div>
      <p className="text-xs text-muted-foreground">Valor zero quer dizer incluso no contrato. Para reajustar, ponha a data em que o preço de hoje termina e acrescente outra linha com o preço novo.</p>
      <Recusa erro={erro} />
    </Painelzinho>
  );
}

Manutencao.layout = (page: ReactNode) => (
  <AppShellV2 title="Comunicação Visual" breadcrumbItems={[{ label: 'Comunicação Visual', href: '/comunicacao-visual' }, { label: 'Manutenção' }]}>{page}</AppShellV2>
);
