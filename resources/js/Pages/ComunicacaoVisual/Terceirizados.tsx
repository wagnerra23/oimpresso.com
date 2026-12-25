/**
 * Pages/ComunicacaoVisual/Terceirizados — instalador de outra cidade, pago por serviço (US-COMVIS-076).
 *
 * @see Terceirizados.charter.md · Terceirizados.casos.md · Modules/ComunicacaoVisual/Http/Controllers/TerceirizadoController.php
 */
import { useState, type ReactNode } from 'react';
import { Head } from '@inertiajs/react';
import { Handshake } from 'lucide-react';

import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import ModuleTabs from '@/Components/shared/ModuleTabs';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Inline, Stack } from '@/Components/layout';
import { Recusa } from './_components/campo';
import { API, brl, chamar, ddmm, dataDoIso, hora, medidaDigitada, useAcao } from './_lib/campo';
import { EscolherJanela, EscolherUm, LinkPronto, Painelzinho, Texto, type Opcao } from './_components/Formulario';
import { comPrefixo } from './_components/rotulos';

export interface Terceirizado {
  id: number; contato_id: number | null; nome: string; cidade: string | null; telefone: string | null; valor_servico: string; ativo: boolean; documentos: { nome: string; validade: string; vencido: boolean }[]; a_pagar: string;
  servicos: { id: number; os: string | null; dia: string; status: string; valor: string; no_financeiro?: boolean }[];
}
interface Props { terceirizados: Terceirizado[]; os: { id: number; numero: string; prazo: string | null }[]; podeLancar?: boolean; unidades?: Opcao[] }

export default function Terceirizados({ terceirizados, os, podeLancar = false, unidades = [] }: Props) {
  const [novo, setNovo] = useState(false);
  return (
    <>
      <Head title="Comunicação Visual: terceirizados" />
      <div data-contract="cabecalho">
        <PageHeader leading={<Handshake className="h-5 w-5 text-primary" aria-hidden="true" />} title="Instaladores terceirizados" subtitle="Documento em dia, um link por serviço e o que falta pagar." below={<ModuleTabs modulo="Comunicação Visual" active="terceirizados" />} />
      </div>
      <Stack gap={4} className="p-6">
        <div>{!novo && <Button type="button" size="sm" onClick={() => setNovo(true)}>Novo terceirizado</Button>}</div>
        {novo && <Card><CardContent className="pt-6"><FormTerceirizado t={null} fechar={() => setNovo(false)} /></CardContent></Card>}
        {terceirizados.length === 0 && !novo && <p className="text-sm text-muted-foreground">Nenhum ainda. Cadastre o instalador com os documentos e a validade: vencido, ele não é escalado.</p>}
        {terceirizados.map((t) => <UmTerceirizado key={t.id} t={t} os={os} podeLancar={podeLancar} unidades={unidades} />)}
      </Stack>
    </>
  );
}

export function UmTerceirizado({ t, os, podeLancar = false, unidades = [] }: { t: Terceirizado; os: Props['os']; podeLancar?: boolean; unidades?: Opcao[] }) {
  const { ocupado, erro, agir } = useAcao(['terceirizados', 'os']);
  const [aba, setAba] = useState<'editar' | 'escalar' | null>(null);
  const [link, setLink] = useState<string | null>(null);
  const [unidade, setUnidade] = useState(unidades.length === 1 ? String(unidades[0]!.id) : '');
  const [f, setF] = useState({ os: '', valor: '' });
  const [j, setJ] = useState({ dia: '', de: '09:00', ate: '12:00' });
  return (
    <Card data-terceirizado={t.id}>
      <CardHeader><Inline wrap gap={2}><CardTitle>{t.nome}</CardTitle><span className="text-sm text-muted-foreground">{[t.cidade, t.telefone].filter(Boolean).join(' · ')}</span>{!t.ativo && <Badge variant="neutral">Desativado</Badge>}{Number(t.a_pagar) > 0 && <Badge variant="warning" className="ml-auto">A pagar {brl(Number(t.a_pagar))}</Badge>}</Inline></CardHeader>
      <CardContent><Stack gap={3}>
        <Inline wrap gap={2}>{t.documentos.length === 0 ? <Badge variant="destructive">Sem documento</Badge> : t.documentos.map((d) => <Badge key={d.nome} variant={d.vencido ? 'destructive' : 'success'}>{d.nome} até {dataDoIso(d.validade)}</Badge>)}</Inline>
        {t.servicos.length > 0 && <ul className="divide-y divide-border text-sm">{t.servicos.map((s) => (
          <li key={s.id} className="py-2"><Inline wrap gap={2}><span>{comPrefixo(s.os)}, {ddmm(s.dia)} {hora(s.dia)}</span><span className="tabular-nums">{brl(Number(s.valor))}</span><Badge variant={s.status === 'concluida' ? 'success' : 'info'}>{s.status === 'concluida' ? 'Feito' : 'Marcado'}</Badge>
            {s.no_financeiro ? <Badge variant="neutral">No Financeiro, a pagar</Badge> : s.status === 'concluida' ? <><Button type="button" size="sm" variant="outline" disabled={ocupado} onClick={() => void agir(() => chamar('POST', `${API}/terceirizados/servicos/${s.id}/pago`))}>Já paguei</Button>{podeLancar && Number(s.valor) > 0 && <Button type="button" size="sm" variant="outline" disabled={ocupado || unidade === ''} onClick={() => void agir(() => chamar('POST', `${API}/terceirizados/servicos/${s.id}/financeiro`, { location_id: Number(unidade) }))}>Lançar no Financeiro</Button>}</> : <Button type="button" size="sm" variant="ghost" disabled={ocupado} onClick={() => void agir(async () => setLink((await chamar<{ link: string }>('POST', `${API}/terceirizados/servicos/${s.id}/link`)).link))}>Novo link</Button>}</Inline></li>
        ))}</ul>}
        {podeLancar && unidades.length > 1 && t.servicos.some((s) => s.status === 'concluida' && !s.no_financeiro) && <EscolherUm id={`un-${t.id}`} rotulo="Unidade que paga" valor={unidade} onMudar={setUnidade} opcoes={unidades} />}
        <Recusa erro={erro} />
        {link && <LinkPronto link={link} para={t.nome} />}
        {aba === null && <Inline gap={2}>{t.ativo && <Button type="button" size="sm" onClick={() => setAba('escalar')}>Escalar</Button>}<Button type="button" size="sm" variant="outline" onClick={() => setAba('editar')}>Editar</Button></Inline>}
        {aba === 'editar' && <FormTerceirizado t={t} fechar={() => setAba(null)} />}
        {aba === 'escalar' && (
          <Painelzinho nome={`Escalar ${t.nome}`} enviar="Escalar e gerar o link" ocupado={ocupado} pronto={f.os !== '' && j.dia !== ''} onVoltar={() => setAba(null)} onEnviar={() => void agir(async () => { const r = await chamar<{ link: string }>('POST', `${API}/terceirizados/${t.id}/escalar`, { os_id: Number(f.os), inicio: `${j.dia} ${j.de}`, fim: `${j.dia} ${j.ate}`, valor: f.valor.trim() ? medidaDigitada(f.valor) : null }); setLink(r.link); setAba(null); })}>
            <EscolherUm id={`es-os-${t.id}`} rotulo="OS" valor={f.os} onMudar={(v) => setF({ ...f, os: v })} opcoes={os.map((o) => ({ id: o.id, nome: o.prazo ? `${o.numero}, prazo ${ddmm(o.prazo)}` : o.numero }))} />
            <EscolherJanela id={`es-${t.id}`} valor={j} onMudar={setJ} />
            <Texto id={`es-v-${t.id}`} rotulo={`Valor combinado (R$). Vazio: ${brl(Number(t.valor_servico))}`} valor={f.valor} onMudar={(v) => setF({ ...f, valor: v })} inputMode="decimal" />
            <p className="text-xs text-muted-foreground">Pelo link ele vê o endereço e as peças, sem preço, e manda as fotos e a assinatura.</p>
          </Painelzinho>
        )}
      </Stack></CardContent>
    </Card>
  );
}

function FormTerceirizado({ t, fechar }: { t: Terceirizado | null; fechar: () => void }) {
  const { ocupado, erro, agir } = useAcao(['terceirizados']);
  const [f, setF] = useState({ nome: t?.nome ?? '', cidade: t?.cidade ?? '', telefone: t?.telefone ?? '', valor: t ? t.valor_servico.replace('.', ',') : '', ativo: t?.ativo ?? true });
  const [docs, setDocs] = useState(t?.documentos.map((d) => ({ nome: d.nome, validade: d.validade })) ?? [{ nome: 'NR-35', validade: '' }]);
  const muda = (k: 'nome' | 'cidade' | 'telefone' | 'valor') => (v: string) => setF((a) => ({ ...a, [k]: v }));
  return (
    <Painelzinho nome="Terceirizado" enviar="Salvar" ocupado={ocupado} pronto={f.nome.trim() !== ''} onVoltar={fechar} onEnviar={() => void agir(() => chamar(t ? 'PUT' : 'POST', `${API}/terceirizados${t ? `/${t.id}` : ''}`, { contato_id: t?.contato_id ?? null, nome: f.nome, cidade: f.cidade || null, telefone: f.telefone || null, valor_servico: f.valor.trim() ? medidaDigitada(f.valor) : 0, ativo: f.ativo, documentos: docs.filter((d) => d.nome.trim() && d.validade) })).then((ok) => { if (ok) fechar(); })}>
      <Inline wrap gap={3}><Texto id="tz-nome" rotulo="Nome" valor={f.nome} onMudar={muda('nome')} maxLength={120} /><Texto id="tz-cid" rotulo="Cidade" valor={f.cidade} onMudar={muda('cidade')} maxLength={80} /><Texto id="tz-tel" rotulo="Telefone" valor={f.telefone} onMudar={muda('telefone')} maxLength={30} inputMode="tel" /><Texto id="tz-val" rotulo="Valor por serviço (R$)" valor={f.valor} onMudar={muda('valor')} inputMode="decimal" /></Inline>
      {docs.map((d, i) => <Inline key={i} wrap align="end" gap={3}><Texto id={`tz-d${i}`} rotulo="Documento" valor={d.nome} onMudar={(v) => setDocs((l) => l.map((x, n) => (n === i ? { ...x, nome: v } : x)))} maxLength={60} /><Texto id={`tz-v${i}`} rotulo="Vale até" tipo="date" valor={d.validade} onMudar={(v) => setDocs((l) => l.map((x, n) => (n === i ? { ...x, validade: v } : x)))} /></Inline>)}
      <Inline gap={2}><Button type="button" size="sm" variant="ghost" onClick={() => setDocs((l) => [...l, { nome: '', validade: '' }])}>Mais um documento</Button>{t && <Button type="button" size="sm" variant="ghost" onClick={() => setF({ ...f, ativo: !f.ativo })}>{f.ativo ? 'Desativar ao salvar' : 'Ativar ao salvar'}</Button>}</Inline>
      <Recusa erro={erro} />
    </Painelzinho>
  );
}

Terceirizados.layout = (page: ReactNode) => (
  <AppShellV2 title="Comunicação Visual" breadcrumbItems={[{ label: 'Comunicação Visual', href: '/comunicacao-visual' }, { label: 'Terceirizados' }]}>{page}</AppShellV2>
);
