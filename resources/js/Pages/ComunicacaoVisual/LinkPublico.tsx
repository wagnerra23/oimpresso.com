// Rota PÚBLICA sem login: campanha, loja, terceirizado, serviços do mês, portfólio e a ficha da placa (US-COMVIS-072 e 075)
// Charter: LinkPublico.charter.md · Casos: LinkPublico.casos.md
// Tier 0: a empresa vem do token (só o sha256 no banco) ou do código da etiqueta, nunca da URL (ADR 0093)
import { useState } from 'react';
import { Head, useForm, usePage } from '@inertiajs/react';

import { Alert, AlertDescription } from '@/Components/ui/alert';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { QuadroAssinatura } from '@/Components/shared/QuadroAssinatura';
import { Inline, Stack } from '@/Components/layout';
import { BotaoDeFoto, ComoChegar } from './_components/campo';
import { ate3Casas, brl, ddmm, dataDoIso, hora } from './_lib/campo';
import { comPrefixo } from './_components/rotulos';

interface Foto { origem: string; id: number }
interface Peca { descricao: string; largura_m: number; altura_m: number; quantidade: number }
interface DaCampanha { nome: string; cliente: string | null; prazo: string | null; resumo: Record<string, number>; lojas: { id: number; codigo: string | null; nome: string; cidade: string | null; uf: string | null; etapa: string; problema: string | null; dia: string | null; instala_em: string | null; instalada_em: string | null; fotos: Foto[] }[] }
interface DaLoja { campanha: string; loja: string; etapa: string; itens: Peca[]; fotos: Foto[] }
interface DaMedicao { mes: string; total: string; situacao: string; itens: { dia: string; servico: string; feito: string; valor: string }[] }
interface DoPortfolio { titulo: string; situacao: string; fotos: Foto[] }
interface DoParceiro { cabecalho: { os_numero: string | null; cliente: string | null; telefone: string | null; endereco: string | null; inicio: string | null; fim: string | null; status: string }; observacoes: string | null; itens: Peca[]; comprovante: { foto_antes: boolean; foto_depois: boolean; assinatura: { assinado_por: string | null } | null } }
interface DoPonto { numero: number; descricao: string; local: string; instalado_em: string | null }
export type PropsLink = { token: string; empresa: string; respondido: boolean } & (
  { tipo: 'campanha'; dados: DaCampanha } | { tipo: 'loja'; dados: DaLoja } | { tipo: 'medicao'; dados: DaMedicao } | { tipo: 'portfolio'; dados: DoPortfolio } | { tipo: 'parceiro'; dados: DoParceiro } | { tipo: 'ponto'; dados: DoPonto });

// O cliente da rede vê em palavras dele; "sem medida" e "visita marcada" são a mesma coisa para ele.
const ETAPA: Record<string, [string, 'neutral' | 'info' | 'warning' | 'success' | 'destructive']> = {
  aberta: ['Em preparação', 'neutral'], a_liberar: ['Em preparação', 'neutral'], a_medir: ['Em preparação', 'neutral'], medida: ['Em preparação', 'neutral'], liberada: ['Na fila', 'info'], em_producao: ['Em produção', 'warning'], pronta: ['Pronta', 'info'], instalada: ['Instalada', 'success'], problema: ['Com problema', 'destructive'], cancelada: ['Cancelada', 'neutral'],
};

export default function LinkPublico(p: PropsLink) {
  const { errors } = usePage<{ errors: Record<string, string> }>().props;
  const erro = errors.resposta ?? Object.values(errors)[0];
  return (
    <Inline align="stretch" justify="center" gap={0} className="min-h-screen bg-muted/30 px-4 py-8">
      <Head title={p.empresa} />
      <main className="w-full max-w-lg space-y-4" data-contract={`link-${p.tipo}`}>
        <p className="text-center text-sm text-muted-foreground">{p.empresa}</p>
        {erro && <Alert variant="destructive" role="alert"><AlertDescription>{erro}</AlertDescription></Alert>}
        {p.tipo === 'campanha' && <DaRede d={p.dados} token={p.token} />}
        {p.tipo === 'loja' && <NaLoja d={p.dados} token={p.token} respondido={p.respondido} />}
        {p.tipo === 'medicao' && <DoMes d={p.dados} token={p.token} />}
        {p.tipo === 'portfolio' && <NoPortfolio d={p.dados} token={p.token} />}
        {p.tipo === 'parceiro' && <Servico d={p.dados} token={p.token} respondido={p.respondido} />}
        {p.tipo === 'ponto' && <Placa d={p.dados} codigo={p.token} respondido={p.respondido} />}
      </main>
    </Inline>
  );
}

const Caixa = ({ titulo, children }: { titulo?: string; children: React.ReactNode }) => <section className="rounded-lg border bg-card p-5 shadow-sm">{titulo && <h2 className="mb-2 text-sm font-semibold">{titulo}</h2>}{children}</section>;
const Titulo = ({ children }: { children: React.ReactNode }) => <h1 className="text-center text-xl font-bold">{children}</h1>;
const Fotos = ({ fotos, token, nome }: { fotos: Foto[]; token: string; nome: string }) => fotos.length === 0 ? null : <Inline wrap gap={2} className="mt-2">{fotos.map((f) => <a key={`${f.origem}${f.id}`} href={`/cv/${token}/foto/${f.origem}/${f.id}`} target="_blank" rel="noreferrer"><img src={`/cv/${token}/foto/${f.origem}/${f.id}`} alt={`Foto de ${nome}`} className="h-24 w-24 rounded object-cover" loading="lazy" /></a>)}</Inline>;
const Pecas = ({ itens }: { itens: Peca[] }) => <ul className="text-sm">{itens.map((i, n) => <li key={n}>{i.quantidade} × {i.descricao}, {ate3Casas(i.largura_m)} × {ate3Casas(i.altura_m)} m</li>)}</ul>;

/** Todo envio desta página: o Inertia volta com o aviso da recusa. */
function useResposta(url: string) {
  const f = useForm({});
  return { ocupado: f.processing, mandar: (d: Record<string, string | number | boolean | File>, para = url) => { f.transform(() => d); f.post(para, { preserveScroll: true, forceFormData: Object.values(d).some((v) => v instanceof File) }); } };
}

function DaRede({ d, token }: { d: DaCampanha; token: string }) {
  const vivas = d.lojas.filter((l) => l.etapa !== 'cancelada');
  const prontas = d.resumo.instalada ?? 0;
  return (
    <>
      <Titulo>{d.nome}</Titulo>
      <Caixa>
        <p className="text-lg font-semibold">{prontas} de {vivas.length} lojas instaladas</p>
        <div className="mt-2 h-2 rounded bg-muted" role="progressbar" aria-label="Lojas instaladas" aria-valuemin={0} aria-valuemax={vivas.length} aria-valuenow={prontas}><div className="h-2 rounded bg-primary" style={{ width: `${vivas.length ? (prontas / vivas.length) * 100 : 0}%` }} /></div>
        {d.prazo && <p className="mt-2 text-sm text-muted-foreground">Tudo instalado até {dataDoIso(d.prazo)}</p>}
      </Caixa>
      <Caixa titulo="Loja por loja">
        <ul className="divide-y divide-border">{vivas.map((l) => (
          <li key={l.id} className="py-3"><Inline wrap gap={2}><span className="font-medium">{[l.codigo, l.nome].filter(Boolean).join(' · ')}</span><span className="text-sm text-muted-foreground">{[l.cidade, l.uf].filter(Boolean).join('/')}</span><Badge className="ml-auto" variant={ETAPA[l.etapa]?.[1] ?? 'neutral'}>{ETAPA[l.etapa]?.[0] ?? l.etapa}</Badge></Inline>
            <p className="text-sm text-muted-foreground">{l.instalada_em ? `Instalada em ${dataDoIso(l.instalada_em)}` : l.instala_em ? `Instalação ${ddmm(l.instala_em)} às ${hora(l.instala_em)}` : l.dia ? `Prevista para ${dataDoIso(l.dia)}` : ''}</p>
            {l.problema && l.etapa === 'problema' && <p className="text-sm">{l.problema}</p>}<Fotos fotos={l.fotos} token={token} nome={l.nome} /></li>
        ))}</ul>
      </Caixa>
    </>
  );
}

function NaLoja({ d, token, respondido }: { d: DaLoja; token: string; respondido: boolean }) {
  const r = useResposta(`/cv/${token}`);
  const [nome, setNome] = useState('');
  return (
    <>
      <Titulo>{d.campanha}: {d.loja}</Titulo>
      <Caixa titulo="O que vai na sua loja"><Pecas itens={d.itens} /><Fotos fotos={d.fotos} token={token} nome={d.loja} /></Caixa>
      {respondido || d.etapa === 'instalada' ? <Alert role="status"><AlertDescription>Recebemos as fotos. Obrigado!</AlertDescription></Alert> : (
        <Caixa titulo="Colocou tudo no lugar?">
          <Stack gap={3}>
            <p className="text-sm">Tire uma foto de cada peça já colocada e confirme com o seu nome.</p>
            <BotaoDeFoto rotulo="Mandar foto" ocupado={r.ocupado} onEscolher={(f) => r.mandar({ arquivo: f }, `/cv/${token}/foto`)} />
            <Stack gap={1}><Label htmlFor="lj-nome">Seu nome</Label><Input id="lj-nome" maxLength={120} autoComplete="name" value={nome} onChange={(e) => setNome(e.target.value)} /></Stack>
            <Button type="button" className="h-11" disabled={r.ocupado || nome.trim() === '' || d.fotos.length === 0} onClick={() => r.mandar({ nome })}>Confirmar a instalação</Button>
          </Stack>
        </Caixa>
      )}
    </>
  );
}

function DoMes({ d, token }: { d: DaMedicao; token: string }) {
  const r = useResposta(`/cv/${token}`);
  const [nome, setNome] = useState('');
  const [obs, setObs] = useState('');
  return (
    <>
      <Titulo>Serviços de {d.mes.slice(5)}/{d.mes.slice(0, 4)}</Titulo>
      <Caixa>
        <ul className="divide-y divide-border text-sm">{d.itens.map((i, n) => <li key={n} className="py-2"><Inline justify="between" gap={2}><span>{ddmm(i.dia)}: {i.servico}</span><span className="tabular-nums">{brl(Number(i.valor))}</span></Inline><p className="text-muted-foreground">{i.feito}</p></li>)}</ul>
        <Inline justify="between" className="mt-3 border-t border-border pt-3 text-lg font-bold"><span>Total</span><span className="tabular-nums">{brl(Number(d.total))}</span></Inline>
      </Caixa>
      {d.situacao !== 'aberta' ? <Alert role="status"><AlertDescription>{d.situacao === 'contestada' ? 'Você avisou que algo está diferente. A empresa vai corrigir e mandar outra lista.' : 'Você conferiu esta lista. Obrigado!'}</AlertDescription></Alert> : (
        <Caixa titulo="Está certo?">
          <Stack gap={3}>
            <Stack gap={1}><Label htmlFor="md-nome">Seu nome</Label><Input id="md-nome" maxLength={120} autoComplete="name" value={nome} onChange={(e) => setNome(e.target.value)} /></Stack>
            <Button type="button" className="h-11" disabled={r.ocupado || nome.trim() === ''} onClick={() => r.mandar({ nome, aceita: true })}>Está certo, pode faturar</Button>
            <Stack gap={1}><Label htmlFor="md-obs">Ou conte o que está diferente</Label><Textarea id="md-obs" rows={2} maxLength={500} value={obs} onChange={(e) => setObs(e.target.value)} /></Stack>
            <Button type="button" variant="outline" className="h-11" disabled={r.ocupado || nome.trim() === '' || obs.trim() === ''} onClick={() => r.mandar({ nome, aceita: false, observacao: obs })}>Tem algo diferente</Button>
          </Stack>
        </Caixa>
      )}
    </>
  );
}

function NoPortfolio({ d, token }: { d: DoPortfolio; token: string }) {
  const r = useResposta(`/cv/${token}`);
  const [nome, setNome] = useState('');
  return (
    <>
      <Titulo>Podemos mostrar este trabalho?</Titulo>
      <Caixa titulo={d.titulo}><Fotos fotos={d.fotos} token={token} nome={d.titulo} /><p className="mt-3 text-sm">As fotos entrariam no portfólio da empresa. Você pode mudar de ideia depois: é só pedir para tirar.</p></Caixa>
      {d.situacao !== 'pedido' ? <Alert role="status"><AlertDescription>{d.situacao === 'autorizado' ? 'Você autorizou. Obrigado!' : 'Tudo bem, as fotos não serão usadas.'}</AlertDescription></Alert> : (
        <Stack gap={3}>
          <Stack gap={1}><Label htmlFor="pf-nome">Seu nome</Label><Input id="pf-nome" maxLength={120} autoComplete="name" value={nome} onChange={(e) => setNome(e.target.value)} /></Stack>
          <Button type="button" className="h-11" disabled={r.ocupado || nome.trim() === ''} onClick={() => r.mandar({ nome, aceita: true })}>Autorizo</Button>
          <Button type="button" variant="outline" className="h-11" disabled={r.ocupado || nome.trim() === ''} onClick={() => r.mandar({ nome, aceita: false })}>Prefiro que não</Button>
        </Stack>
      )}
    </>
  );
}

function Servico({ d, token, respondido }: { d: DoParceiro; token: string; respondido: boolean }) {
  const r = useResposta(`/cv/${token}`);
  const [quem, setQuem] = useState('');
  const [png, setPng] = useState<string | null>(null);
  const [aceite, setAceite] = useState(false);
  const c = d.cabecalho;
  const v = d.comprovante;
  const falta = [!v.foto_antes && 'foto_antes', !v.foto_depois && 'foto_depois', !v.assinatura && 'assinatura'].filter(Boolean) as string[];
  const nomes: Record<string, string> = { foto_antes: 'foto antes', foto_depois: 'foto depois', assinatura: 'assinatura do cliente' };
  return (
    <>
      <Titulo>{comPrefixo(c.os_numero)}</Titulo>
      <Caixa>
        <p className="font-medium">{c.cliente}</p>
        {c.inicio && c.fim && <p className="text-sm">{dataDoIso(c.inicio)}, das {hora(c.inicio)} às {hora(c.fim)}</p>}
        <ComoChegar endereco={c.endereco} telefone={c.telefone} />
        {d.observacoes && <p className="mt-2 text-sm">{d.observacoes}</p>}
      </Caixa>
      <Caixa titulo="Peças"><Pecas itens={d.itens} /></Caixa>
      {respondido || c.status === 'concluida' ? <Alert role="status"><AlertDescription>Serviço concluído. Obrigado!</AlertDescription></Alert> : (
        <Caixa titulo="Comprovante">
          <Stack gap={3}>
            {falta.length > 0 && <p className="text-sm text-muted-foreground">Falta: {falta.map((x) => nomes[x] ?? x).join(', ')}.</p>}
            <Inline wrap gap={2}>{(['foto_antes', 'foto_depois'] as const).filter((m) => falta.includes(m)).map((m) => <BotaoDeFoto key={m} rotulo={m === 'foto_antes' ? 'Foto antes' : 'Foto depois'} ocupado={r.ocupado} onEscolher={(f) => r.mandar({ arquivo: f, momento: m }, `/cv/${token}/foto`)} />)}</Inline>
            <Stack gap={1}><Label htmlFor="pa-quem">{falta.includes('assinatura') ? 'Nome do cliente que assina' : 'Seu nome'}</Label><Input id="pa-quem" maxLength={120} value={quem} onChange={(e) => setQuem(e.target.value)} /></Stack>
            {falta.includes('assinatura') ? (
              <>
                <QuadroAssinatura onChange={setPng} disabled={r.ocupado} rotulo="Assinatura do cliente" />
                <Inline asChild gap={2} align="start" className="text-sm"><Label className="font-normal"><Checkbox checked={aceite} onCheckedChange={(x) => setAceite(x === true)} />O cliente concorda que a assinatura fique guardada como comprovante.</Label></Inline>
                <Button type="button" className="h-11" disabled={r.ocupado || !png || !aceite || quem.trim() === ''} onClick={() => r.mandar({ nome: quem, png: png!, aceite: true })}>Guardar a assinatura</Button>
              </>
            ) : <Button type="button" className="h-11" disabled={r.ocupado || falta.length > 0 || quem.trim() === ''} onClick={() => r.mandar({ nome: quem })}>Concluir o serviço</Button>}
          </Stack>
        </Caixa>
      )}
    </>
  );
}

function Placa({ d, codigo, respondido }: { d: DoPonto; codigo: string; respondido: boolean }) {
  const r = useResposta(`/ponto-cv/${codigo}`);
  const [f, setF] = useState({ nome: '', telefone: '', descricao: '' });
  return (
    <>
      <Titulo>Placa {d.numero}: {d.descricao}</Titulo>
      <p className="text-center text-sm text-muted-foreground">{d.local}{d.instalado_em ? `, instalada em ${dataDoIso(d.instalado_em)}` : ''}</p>
      {respondido ? <Alert role="status"><AlertDescription>Pedido recebido. A empresa entra em contato.</AlertDescription></Alert> : (
        <Caixa titulo="Pedir manutenção">
          <Stack gap={3}>
            <Stack gap={1}><Label htmlFor="pl-desc">O que aconteceu</Label><Textarea id="pl-desc" rows={3} maxLength={500} value={f.descricao} onChange={(e) => setF({ ...f, descricao: e.target.value })} /></Stack>
            <Stack gap={1}><Label htmlFor="pl-nome">Seu nome</Label><Input id="pl-nome" maxLength={120} autoComplete="name" value={f.nome} onChange={(e) => setF({ ...f, nome: e.target.value })} /></Stack>
            <Stack gap={1}><Label htmlFor="pl-tel">Telefone</Label><Input id="pl-tel" maxLength={30} inputMode="tel" autoComplete="tel" value={f.telefone} onChange={(e) => setF({ ...f, telefone: e.target.value })} /></Stack>
            <Button type="button" className="h-11" disabled={r.ocupado || Object.values(f).some((v) => v.trim() === '')} onClick={() => r.mandar(f)}>Enviar o pedido</Button>
          </Stack>
        </Caixa>
      )}
    </>
  );
}
