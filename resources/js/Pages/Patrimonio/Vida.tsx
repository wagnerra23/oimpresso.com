// @memcofre
//   tela: /asset/vida
//   module: AssetManagement (US-ASSET-010 e US-ASSET-012)
//   tipo: LIST + bem aberto na mesma tela
//   rules: baixa tira quantidade e pode ser desfeita · nada lança no financeiro · Tier 0, filial e valor no servidor
//   adrs: 0093, 0104, 0394
//
// Três usos na mesma tela: a lista (o que venceu primeiro), o bem aberto (o que se faz com ele e o que já aconteceu)
// e a conferência pela etiqueta, com o leitor de código.

import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import { Icon } from '@/Components/Icon';
import { Grid, Inline, Stack } from '@/Components/layout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader } from '@/Components/ui/card';
import { FieldError } from '@/Components/ui/field-state';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { parseDecimalPtBR } from '@/Lib/numberPtBR';
import { pedir } from '@/Lib/pedir';
import { router } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { useRef, useState, type ReactNode } from 'react';
import PatrimonioSubNav from './_shared/PatrimonioSubNav';

interface BemDaLista {
  id: number;
  nome: string;
  codigo: string;
  quantidade: number;
  local: string | null;
  com: string;
  custo_manutencao: number | null;
  manutencao: 'vencida' | 'perto' | null;
  conferido_em: string | null;
  achado_em: string | null;
}

interface Plano {
  id: number;
  nome: string;
  cada: number;
  medida: 'dias' | 'horas' | 'km';
  proxima_em: string | null;
  proximo_uso: number | null;
  uso_atual: number | null;
  vencida: boolean;
  perto: boolean;
}

interface Evento {
  id: number;
  tipo: 'baixa' | 'transferencia' | 'manutencao' | 'conferencia';
  data: string;
  por: string;
  quantidade: number | null;
  valor: number | null;
  resultado: number | null;
  motivo: string | null;
  de: string | null;
  para: string | null;
  detalhe: string | null;
  desfeito: boolean;
}

export interface BemAberto {
  id: number;
  nome: string;
  codigo: string;
  quantidade: number;
  livre: number;
  local_id: number | null;
  residual: number | null;
  custo_manutencao: number | null;
  planos: Plano[];
  eventos: Evento[];
}

export interface VidaPageProps {
  bens: BemDaLista[];
  bem: BemAberto | null;
  desde: string;
  filiais: { id: number; nome: string }[];
  motivos: Record<string, string>;
  pode_mudar: boolean;
  ver_valor: boolean;
  etiquetas: { codigo: string; nome: string; barras: string }[] | null;
}

const n = (v: number | null) => (v === null ? '' : v.toLocaleString('pt-BR', { maximumFractionDigits: 4 }));
const reais = (v: number) => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
const data = (iso: string) => iso.slice(0, 10).split('-').reverse().join('/');

function Escolha({ id, rotulo, valor, onMudar, opcoes }: { id: string; rotulo: string; valor: string; onMudar: (v: string) => void; opcoes: { id: string; nome: string }[] }) {
  return (
    <div>
      <Label htmlFor={id}>{rotulo}</Label>
      <Select value={valor} onValueChange={onMudar}>
        <SelectTrigger id={id} className="mt-1 w-full"><SelectValue placeholder="Escolha" /></SelectTrigger>
        <SelectContent>{opcoes.map((o) => <SelectItem key={o.id} value={o.id}>{o.nome}</SelectItem>)}</SelectContent>
      </Select>
    </div>
  );
}

function Texto({ id, rotulo, valor, onMudar, dica }: { id: string; rotulo: string; valor: string; onMudar: (v: string) => void; dica?: string }) {
  return (
    <div>
      <Label htmlFor={id}>{rotulo}</Label>
      <Input id={id} className="mt-1" value={valor} placeholder={dica} onChange={(e) => onMudar(e.target.value)} />
    </div>
  );
}

type Acao = 'baixar' | 'transferir' | 'manutencao' | 'planos';
const ACOES: { chave: Acao; rotulo: string }[] = [
  { chave: 'manutencao', rotulo: 'Lançar manutenção' },
  { chave: 'planos', rotulo: 'Planejar manutenção' },
  { chave: 'transferir', rotulo: 'Mudar de filial' },
  { chave: 'baixar', rotulo: 'Dar baixa' },
];

function Formulario({ acao, bem, filiais, motivos, verValor, onEnviar, onFechar }: {
  acao: Acao; bem: BemAberto; filiais: VidaPageProps['filiais']; motivos: Record<string, string>; verValor: boolean;
  onEnviar: (caminho: string, corpo: Record<string, unknown>) => void; onFechar: () => void;
}) {
  const [c, setC] = useState<Record<string, string>>({ quantidade: bem.livre === 1 ? '1' : '', medida: 'dias', plano: 'nenhum' });
  const campo = (k: string) => ({ valor: c[k] ?? '', onMudar: (v: string) => setC({ ...c, [k]: v }) });
  const num = (k: string) => ((c[k] ?? '').trim() === '' ? null : parseDecimalPtBR(c[k]));
  const plano = bem.planos.find((p) => String(p.id) === c.plano);

  const enviar = () => {
    if (acao === 'baixar') onEnviar('baixar', { quantidade: num('quantidade'), motivo: c.motivo ?? '', valor: num('valor'), detalhe: c.detalhe || null });
    if (acao === 'transferir') onEnviar('transferir', { local: Number(c.local ?? 0), detalhe: c.detalhe || null });
    if (acao === 'manutencao') onEnviar('manutencao', { valor: num('valor') ?? 0, detalhe: c.detalhe ?? '', plano: plano?.id ?? null, uso: num('uso') });
    if (acao === 'planos') onEnviar('planos', { nome: c.nome ?? '', cada: num('cada'), medida: c.medida, uso: num('uso') });
  };

  return (
    <form onSubmit={(e) => { e.preventDefault(); enviar(); }}>
      <Grid min="md" gap={3}>
        {acao === 'baixar' && (
          <>
            <Escolha id="v-motivo" rotulo="Motivo" opcoes={Object.entries(motivos).map(([id, nome]) => ({ id, nome }))} {...campo('motivo')} />
            <Texto id="v-qtd" rotulo="Quantidade" dica={`até ${n(bem.livre)}`} {...campo('quantidade')} />
            {c.motivo === 'venda' && verValor && <Texto id="v-valor" rotulo="Valor recebido" dica="0,00" {...campo('valor')} />}
            <Texto id="v-detalhe" rotulo="Observação" {...campo('detalhe')} />
          </>
        )}
        {acao === 'transferir' && (
          <>
            <Escolha id="v-local" rotulo="Para a filial" opcoes={filiais.filter((f) => f.id !== bem.local_id).map((f) => ({ id: String(f.id), nome: f.nome }))} {...campo('local')} />
            <Texto id="v-detalhe" rotulo="Observação" {...campo('detalhe')} />
          </>
        )}
        {acao === 'manutencao' && (
          <>
            <Texto id="v-detalhe" rotulo="O que foi feito" dica="Ex.: troca de correia" {...campo('detalhe')} />
            <Texto id="v-valor" rotulo="Quanto custou" dica="0,00" {...campo('valor')} />
            {bem.planos.length > 0 && (
              <Escolha id="v-plano" rotulo="Faz parte de um plano?" opcoes={[{ id: 'nenhum', nome: 'Não' }, ...bem.planos.map((p) => ({ id: String(p.id), nome: p.nome }))]} {...campo('plano')} />
            )}
            {plano && plano.medida !== 'dias' && <Texto id="v-uso" rotulo={`Leitura de hoje (${plano.medida})`} dica={n(plano.uso_atual)} {...campo('uso')} />}
          </>
        )}
        {acao === 'planos' && (
          <>
            <Texto id="v-nome" rotulo="O que fazer" dica="Ex.: trocar o óleo" {...campo('nome')} />
            <Texto id="v-cada" rotulo="A cada" dica="90" {...campo('cada')} />
            <Escolha id="v-medida" rotulo="Contando em" opcoes={[{ id: 'dias', nome: 'Dias' }, { id: 'horas', nome: 'Horas de uso' }, { id: 'km', nome: 'Quilômetros' }]} {...campo('medida')} />
            {c.medida !== 'dias' && <Texto id="v-uso" rotulo="Leitura de hoje" dica="0" {...campo('uso')} />}
          </>
        )}
      </Grid>
      <Inline className="mt-3">
        <Button type="submit" size="sm">{acao === 'baixar' ? 'Confirmar baixa' : 'Salvar'}</Button>
        <Button type="button" size="sm" variant="ghost" onClick={onFechar}>Desistir</Button>
      </Inline>
    </form>
  );
}

function oQueHouve(e: Evento): string {
  switch (e.tipo) {
    case 'baixa': return [`Baixa de ${n(e.quantidade)}`, e.motivo?.toLowerCase(), e.valor !== null && `recebido ${reais(e.valor)}`, e.resultado !== null && (e.resultado < 0 ? `prejuízo de ${reais(-e.resultado)}` : `ganho de ${reais(e.resultado)}`)].filter(Boolean).join(', ');
    case 'transferencia': return `Foi de ${e.de ?? 'sem filial'} para ${e.para}`;
    case 'manutencao': return `Manutenção${e.valor === null ? '' : ` de ${reais(e.valor)}`}`;
    case 'conferencia': return e.de === e.para ? `Conferido em ${e.para}` : `Achado em ${e.para}; o cadastro diz ${e.de ?? 'sem filial'}`;
  }
}

function Bem({ inicial, filiais, motivos, podeMudar, verValor }: { inicial: BemAberto; filiais: VidaPageProps['filiais']; motivos: Record<string, string>; podeMudar: boolean; verValor: boolean }) {
  const [bem, setBem] = useState(inicial);
  const [acao, setAcao] = useState<Acao | null>(null);
  const [erro, setErro] = useState<string | null>(null);
  const [leitura, setLeitura] = useState<Record<number, string>>({});

  const indo = useRef(false); // o segundo clique chega antes de a tela redesenhar

  const enviar = async (caminho: string, corpo: Record<string, unknown> = {}) => {
    if (indo.current) return;
    indo.current = true;
    setErro(null);
    try {
      const r = await pedir<{ bem?: BemAberto; mensagem?: string }>(`/asset/vida/${bem.id}/${caminho}`, corpo);
      // Envio repetido (outra aba, por exemplo) responde sem o bem: mostra o aviso e fica como está.
      if (r.bem) { setBem(r.bem); setAcao(null); } else setErro(r.mensagem ?? 'Abra o bem de novo para ver como ficou.');
    } catch (e) {
      setErro((e as Error).message);
    } finally {
      indo.current = false;
    }
  };

  return (
    <Stack>
      <Card className="gap-3">
        <CardHeader>
          <h2 className="font-semibold">{bem.nome} <span className="font-normal text-muted-foreground">{bem.codigo}</span></h2>
          <p className="text-sm text-muted-foreground">
            {[
              bem.quantidade === 0 ? 'baixado' : `${n(bem.quantidade)} ${bem.quantidade === 1 ? 'unidade' : 'unidades'}`,
              filiais.find((f) => f.id === bem.local_id)?.nome,
              bem.residual !== null && `vale hoje ${reais(bem.residual)} (gerencial)`,
              bem.custo_manutencao !== null && bem.custo_manutencao > 0 && `${reais(bem.custo_manutencao)} em manutenção`,
            ].filter(Boolean).join(' · ')}
          </p>
        </CardHeader>
        <CardContent>
          <Stack>
            {podeMudar && acao === null && (
              <Inline wrap>
                {ACOES.filter((a) => (a.chave !== 'baixar' || bem.livre > 0) && (a.chave !== 'transferir' || filiais.length > 1)).map((a) => (
                  <Button key={a.chave} type="button" size="sm" variant="outline" onClick={() => { setErro(null); setAcao(a.chave); }}>{a.rotulo}</Button>
                ))}
              </Inline>
            )}
            {acao && <Formulario key={acao} acao={acao} bem={bem} filiais={filiais} motivos={motivos} verValor={verValor} onEnviar={(p, c) => void enviar(p, c)} onFechar={() => setAcao(null)} />}
            <FieldError>{erro}</FieldError>
          </Stack>
        </CardContent>
      </Card>

      {bem.planos.length > 0 && (
        <Card className="py-0">
          <CardContent className="p-0">
            <h3 className="border-b border-border px-4 py-3 text-sm font-semibold">Manutenção planejada</h3>
            <ul className="divide-y divide-border text-sm" aria-label="Manutenção planejada">
              {bem.planos.map((p) => (
                <Inline asChild key={p.id} wrap justify="between">
                  <li className="px-4 py-3">
                    <span>
                      <span className="font-medium">{p.nome}</span>
                      <span className="block text-xs text-muted-foreground">
                        A cada {n(p.cada)} {p.medida}, próxima {p.medida === 'dias' ? `em ${data(p.proxima_em!)}` : `com ${n(p.proximo_uso)} ${p.medida} (hoje ${n(p.uso_atual)})`}
                      </span>
                    </span>
                    <Inline wrap>
                      {(p.vencida || p.perto) && <Badge variant={p.vencida ? 'danger' : 'warning'} dot>{p.vencida ? 'Vencida' : 'Está perto'}</Badge>}
                      {podeMudar && p.medida !== 'dias' && (
                        <>
                          <div className="w-28"><Input inputMode="decimal" aria-label={`Leitura de ${p.nome}`} placeholder={p.medida} value={leitura[p.id] ?? ''} onChange={(e) => setLeitura({ ...leitura, [p.id]: e.target.value })} /></div>
                          <Button type="button" size="sm" variant="outline" onClick={() => void enviar(`planos/${p.id}/uso`, { uso: parseDecimalPtBR(leitura[p.id]) })}>Atualizar</Button>
                        </>
                      )}
                      {podeMudar && <Button type="button" size="sm" variant="ghost" aria-label={`Parar o plano ${p.nome}`} onClick={() => void enviar(`planos/${p.id}/encerrar`)}>Parar</Button>}
                    </Inline>
                  </li>
                </Inline>
              ))}
            </ul>
          </CardContent>
        </Card>
      )}

      <Card className="py-0">
        <CardContent className="p-0">
          <h3 className="border-b border-border px-4 py-3 text-sm font-semibold">O que já aconteceu</h3>
          {bem.eventos.length === 0 ? <p className="py-8 text-center text-sm text-muted-foreground">Nada aconteceu com este bem ainda.</p> : (
            <ul className="divide-y divide-border text-sm" aria-label="Histórico do bem">
              {bem.eventos.map((e) => (
                <Inline asChild key={e.id} justify="between" wrap>
                  <li className="px-4 py-3">
                    <span>
                      <span className={e.desfeito ? 'line-through' : ''}>{oQueHouve(e)}</span>
                      <span className="block text-xs text-muted-foreground">{[data(e.data), e.por, e.detalhe].filter(Boolean).join(' · ')}</span>
                    </span>
                    {e.tipo === 'baixa' && podeMudar && !e.desfeito && <Button type="button" size="sm" variant="ghost" onClick={() => void enviar(`eventos/${e.id}/desfazer`)}>Desfazer</Button>}
                    {e.desfeito && <span className="text-xs text-muted-foreground">Desfeita</span>}
                  </li>
                </Inline>
              ))}
            </ul>
          )}
        </CardContent>
      </Card>
    </Stack>
  );
}

function Conferir({ filiais, faltam }: { filiais: VidaPageProps['filiais']; faltam: number }) {
  const [local, setLocal] = useState(filiais.length === 1 ? String(filiais[0]!.id) : '');
  const [codigo, setCodigo] = useState('');
  const [resposta, setResposta] = useState<{ texto: string; erro: boolean } | null>(null);
  const ler = async () => {
    if (!codigo.trim()) return;
    try {
      const r = await pedir<{ nome: string; no_lugar: boolean }>('/asset/vida/conferir', { codigo: codigo.trim(), local: Number(local) || null });
      setResposta({ texto: r.no_lugar ? `${r.nome}: no lugar certo` : `${r.nome}: está aqui, mas o cadastro diz outra filial`, erro: !r.no_lugar });
      setCodigo('');
      router.reload({ only: ['bens'] });
    } catch (e) {
      setResposta({ texto: (e as Error).message, erro: true });
    }
  };
  return (
    <Card className="py-0">
      <CardContent className="p-4">
        <form onSubmit={(e) => { e.preventDefault(); void ler(); }}>
          <Inline wrap align="end" gap={3}>
            <div className="w-56"><Escolha id="v-aqui" rotulo="Estou na filial" valor={local} onMudar={setLocal} opcoes={filiais.map((f) => ({ id: String(f.id), nome: f.nome }))} /></div>
            <Texto id="v-codigo" rotulo="Código da etiqueta" valor={codigo} onMudar={setCodigo} />
            <Button type="submit" variant="outline">Conferir</Button>
            <span className="pb-1.5 text-sm text-muted-foreground">{faltam === 0 ? 'Todos conferidos' : faltam === 1 ? 'Falta 1 bem' : `Faltam ${n(faltam)} bens`}</span>
          </Inline>
        </form>
        {resposta && <p role="status" className={`mt-2 text-sm ${resposta.erro ? 'text-destructive' : ''}`}>{resposta.texto}</p>}
      </CardContent>
    </Card>
  );
}

function PatrimonioVida({ bens, bem, desde, filiais, motivos, pode_mudar, ver_valor, etiquetas }: VidaPageProps) {
  const [busca, setBusca] = useState('');
  const [soFaltam, setSoFaltam] = useState(false);
  const ativos = bens.filter((b) => b.quantidade > 0);
  const peso = (b: BemDaLista) => (b.manutencao === 'vencida' ? 0 : b.manutencao === 'perto' ? 1 : b.achado_em ? 2 : 3);
  const t = busca.trim().toLowerCase();
  const lista = bens.filter((b) => (!t || `${b.nome} ${b.codigo} ${b.com}`.toLowerCase().includes(t)) && (!soFaltam || (b.quantidade > 0 && !b.conferido_em))).sort((a, b) => peso(a) - peso(b));

  if (etiquetas) {
    return (
      <div className="p-6 print:p-0">
        <Inline className="mb-4 print:hidden">
          <Button type="button" size="sm" onClick={() => window.print()}><Printer className="mr-1 h-4 w-4" /> Imprimir {etiquetas.length} etiquetas</Button>
          <Button type="button" size="sm" variant="ghost" onClick={() => router.visit('/asset/vida')}>Voltar</Button>
        </Inline>
        <Grid cols={3} gap={3}>
          {etiquetas.map((e) => (
            <div key={e.codigo} className="break-inside-avoid rounded border border-border bg-white p-3 text-center text-black">
              <p className="truncate text-xs">{e.nome}</p>
              <img src={e.barras} alt="" className="mx-auto my-1 h-10 max-w-full" />
              <p className="text-xs tabular-nums">{e.codigo}</p>
            </div>
          ))}
        </Grid>
      </div>
    );
  }

  return (
    <div>
      <PageHeader
        leading={<Icon name="package" size={18} className="mr-2 inline-block align-[-2px] text-primary" />}
        title="Vida do bem"
        subtitle="Manutenção, mudança de filial, baixa e conferência pela etiqueta."
        actions={bem ? (
          <Button type="button" variant="outline" size="sm" onClick={() => router.visit('/asset/vida')}><ArrowLeft className="mr-1 h-4 w-4" /> Todos os bens</Button>
        ) : (
          <Button type="button" variant="outline" size="sm" disabled={ativos.length === 0} onClick={() => router.visit('/asset/vida?etiquetas=1')}><Printer className="mr-1 h-4 w-4" /> Etiquetas</Button>
        )}
      />
      <PatrimonioSubNav active="vida" hidePrimary />
      <Stack className="px-6 pb-8 pt-4">
        {bem ? <Bem key={bem.id} inicial={bem} filiais={filiais} motivos={motivos} podeMudar={pode_mudar} verValor={ver_valor} /> : (
          <>
            {ativos.length > 0 && <Conferir filiais={filiais} faltam={ativos.filter((b) => !b.conferido_em).length} />}
            <Inline wrap>
              <div className="w-72"><Input value={busca} onChange={(e) => setBusca(e.target.value)} aria-label="Bem, código ou pessoa" placeholder="Bem, código ou pessoa" /></div>
              <Button type="button" size="sm" variant={soFaltam ? 'default' : 'outline'} aria-pressed={soFaltam} onClick={() => setSoFaltam(!soFaltam)}>Só os não conferidos</Button>
              <Label htmlFor="v-desde" className="text-sm text-muted-foreground">Conferidos desde</Label>
              <div className="w-40"><Input id="v-desde" type="date" value={desde} onChange={(e) => { if (/^[12]\d{3}-\d\d-\d\d$/.test(e.target.value)) router.visit(`/asset/vida?desde=${e.target.value}`, { preserveState: true }); }} /></div>
            </Inline>
            <Card className="py-0">
              <CardContent className="p-0">
                {lista.length === 0 ? <p className="py-10 text-center text-sm text-muted-foreground">Nenhum bem aqui.</p> : (
                  <ul className="divide-y divide-border">
                    {lista.map((b) => (
                      <li key={b.id}>
                        <button type="button" className="w-full px-4 py-3 text-left text-sm hover:bg-muted" onClick={() => router.visit(`/asset/vida?bem=${b.id}`)}>
                          <Inline gap={4} wrap>
                            <span className="min-w-40 flex-1"><span className="font-medium">{b.nome}</span> <span className="text-muted-foreground">{b.codigo}</span></span>
                            <span className="text-muted-foreground">{[b.local, b.com && `com ${b.com}`].filter(Boolean).join(' · ')}</span>
                            {b.quantidade === 0 && <Badge variant="neutral">Baixado</Badge>}
                            {b.manutencao && <Badge variant={b.manutencao === 'vencida' ? 'danger' : 'warning'} dot>{b.manutencao === 'vencida' ? 'Manutenção vencida' : 'Manutenção perto'}</Badge>}
                            {b.achado_em ? <Badge variant="warning" dot>Achado em {b.achado_em}</Badge> : b.conferido_em && <Badge variant="success" dot>Conferido em {data(b.conferido_em)}</Badge>}
                          </Inline>
                        </button>
                      </li>
                    ))}
                  </ul>
                )}
              </CardContent>
            </Card>
          </>
        )}
      </Stack>
    </div>
  );
}

PatrimonioVida.layout = (page: ReactNode) => (
  <AppShellV2 title="Vida do bem" breadcrumbItems={[{ label: 'Patrimônio', href: '/asset/dashboard' }, { label: 'Vida do bem' }]}>
    {page}
  </AppShellV2>
);

export default PatrimonioVida;
