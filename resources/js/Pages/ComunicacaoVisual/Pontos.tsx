/**
 * Pages/ComunicacaoVisual/Pontos — placas instaladas em cada prédio ou loja do cliente (US-COMVIS-075).
 *
 * A lista mostra o que vence e o que quebra sempre. Aberto um local, a planta com os pontos numerados, a conferência de
 * acessibilidade e segurança, o histórico e as etiquetas com QR.
 *
 * @see Pontos.charter.md · Pontos.casos.md · Modules/ComunicacaoVisual/Http/Controllers/PontoController.php
 */
import { useState, type MouseEvent, type ReactNode } from 'react';
import { Head, Link } from '@inertiajs/react';
import { MapPinned } from 'lucide-react';

import AppShellV2 from '@/Layouts/AppShellV2';
import { PageHeader } from '@/Components/PageHeader';
import ModuleTabs from '@/Components/shared/ModuleTabs';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Checkbox } from '@/Components/ui/checkbox';
import { Label } from '@/Components/ui/label';
import { Grid, Inline, Stack } from '@/Components/layout';
import { BotaoDeFoto, Recusa } from './_components/campo';
import { API, chamar, dataDoIso, medidaDigitada, tipoPelaDescricao, useAcao } from './_lib/campo';
import { LerEdital } from './_components/LeiturasComIa';
import { EscolherUm, Painelzinho, Texto, type Opcao } from './_components/Formulario';
import { comPrefixo } from './_components/rotulos';

export interface Ponto {
  id: number; numero: number; tipo: string; descricao: string; texto: string | null; material: string | null; instalado_em: string | null; vida_util_meses: number | null; x: number | null; y: number | null;
  conferencia: { braile?: boolean; fotoluminescente?: boolean; altura_cm?: number | null; aprovado_por?: string }; falhas: string[]; situacao: string; os_id: number | null; os: string | null; trocar_em: string | null; trocar: boolean; quebras: number;
  fotos: { id: number; url: string; legenda: string | null }[]; historico: { quando: string; o_que: string; solucao: string | null; chamado_id?: number; situacao?: string }[];
}
export interface LocalAberto { local: { id: number; nome: string; endereco: string | null; cidade: string | null; uf: string | null }; planta: { url: string } | null; pontos: Ponto[] }
interface Props { locais: { id: number; nome: string; codigo: string | null; cidade: string | null; cliente: string | null; pontos: number; trocar: number; quebram_sempre: number }[]; aberto: LocalAberto | null; tipos: Record<string, string>; podeMudar: boolean; clientes: Opcao[]; comManutencao: boolean; ia?: boolean }

export default function Pontos({ locais, aberto, tipos, podeMudar, clientes, comManutencao, ia = false }: Props) {
  return (
    <>
      <Head title="Comunicação Visual: pontos instalados" />
      <div data-contract="cabecalho">
        <PageHeader leading={<MapPinned className="h-5 w-5 text-primary" aria-hidden="true" />} title={aberto ? aberto.local.nome : 'Pontos instalados'} subtitle={aberto ? [aberto.local.endereco, aberto.local.cidade].filter(Boolean).join(', ') || 'Cada placa com número, lugar e histórico.' : 'Cada placa com número, lugar e histórico.'} below={<ModuleTabs modulo="Comunicação Visual" active="pontos" />} />
      </div>
      <div className="p-6">{aberto ? <UmLocal a={aberto} tipos={tipos} pode={podeMudar} comManutencao={comManutencao} ia={ia} /> : <Locais locais={locais} pode={podeMudar} clientes={clientes} />}</div>
    </>
  );
}

function Locais({ locais, pode, clientes }: { locais: Props['locais']; pode: boolean; clientes: Opcao[] }) {
  const vazio = { cliente: '', nome: '', endereco: '', cidade: '', uf: '' };
  const [f, setF] = useState(vazio);
  const { ocupado, erro, agir } = useAcao(['locais']);
  const muda = (k: keyof typeof vazio) => (v: string) => setF((a) => ({ ...a, [k]: v }));
  return (
    <Grid cols={1} gap={6} className={pode ? 'items-start xl:grid-cols-[minmax(0,1fr)_390px]' : 'items-start'}>
      <Card data-contract="locais"><CardHeader><CardTitle>Locais</CardTitle></CardHeader><CardContent>
        {locais.length === 0 ? <p className="text-sm text-muted-foreground">Nenhum local ainda. Cadastre o prédio ou a loja e numere as placas.</p> : (
          <ul className="divide-y divide-border">{locais.map((l) => <li key={l.id}><Link href={`/comunicacao-visual/pontos?local=${l.id}`} className="block rounded-md px-2 py-3 hover:bg-muted"><Inline wrap gap={2}><span className="font-medium">{l.nome}</span><span className="text-sm text-muted-foreground">{[l.cliente, l.cidade].filter(Boolean).join(' · ')}</span><Inline gap={2} className="ml-auto"><span className="text-sm">{l.pontos === 1 ? '1 ponto' : `${l.pontos} pontos`}</span>{l.trocar > 0 && <Badge variant="warning">{l.trocar} para trocar</Badge>}{l.quebram_sempre > 0 && <Badge variant="destructive">{l.quebram_sempre} quebra sempre</Badge>}</Inline></Inline></Link></li>)}</ul>
        )}
      </CardContent></Card>
      {pode && <Card data-contract="novo-local"><CardHeader><CardTitle>Novo local</CardTitle></CardHeader><CardContent>
        <Painelzinho nome="Novo local" enviar="Salvar" ocupado={ocupado} pronto={f.cliente !== '' && f.nome.trim() !== ''} onEnviar={() => void agir(() => chamar('POST', `${API}/locais`, { contato_id: Number(f.cliente), nome: f.nome, endereco: f.endereco || null, cidade: f.cidade || null, uf: f.uf || null })).then((ok) => { if (ok) setF(vazio); })}>
          <EscolherUm id="lc-cli" rotulo="Cliente" valor={f.cliente} onMudar={muda('cliente')} opcoes={clientes} /><Texto id="lc-nome" rotulo="Nome do local" valor={f.nome} onMudar={muda('nome')} maxLength={120} placeholder="Prédio administrativo" />
          <Texto id="lc-end" rotulo="Endereço" valor={f.endereco} onMudar={muda('endereco')} maxLength={255} /><Inline gap={3}><Texto id="lc-cid" rotulo="Cidade" valor={f.cidade} onMudar={muda('cidade')} maxLength={80} /><Texto id="lc-uf" rotulo="UF" valor={f.uf} onMudar={(v) => muda('uf')(v.toUpperCase())} maxLength={2} className="w-16" /></Inline>
          <Recusa erro={erro} />
        </Painelzinho>
      </CardContent></Card>}
    </Grid>
  );
}

export function UmLocal({ a, tipos, pode, comManutencao, ia }: { a: LocalAberto; tipos: Record<string, string>; pode: boolean; comManutencao: boolean; ia: boolean }) {
  const { ocupado, erro, agir } = useAcao(['aberto', 'locais']);
  const [sel, setSel] = useState<number | null>(null);
  const [novo, setNovo] = useState(false);
  const [quem, setQuem] = useState('');
  const ponto = a.pontos.find((p) => p.id === sel) ?? null;
  const previstos = a.pontos.filter((p) => p.situacao === 'previsto').length;
  const posicionar = (e: MouseEvent<HTMLDivElement>) => {
    if (!pode || !ponto) return;
    const r = e.currentTarget.getBoundingClientRect();
    void agir(() => chamar('PUT', `${API}/pontos/${ponto.id}`, { planta_x: Number(((e.clientX - r.left) / r.width).toFixed(4)), planta_y: Number(((e.clientY - r.top) / r.height).toFixed(4)) }));
  };
  const planta = (f: File) => { const d = new FormData(); d.append('dono', 'local'); d.append('dono_id', String(a.local.id)); d.append('momento', 'planta'); d.append('arquivo', f); void agir(() => chamar('POST', `${API}/fotos`, d)); };
  return (
    <Stack gap={4}>
      <Inline wrap gap={2}>
        <Button asChild size="sm" variant="ghost"><Link href="/comunicacao-visual/pontos">Todos os locais</Link></Button>
        {a.pontos.length > 0 && <Button asChild size="sm" variant="outline"><a href={`/comunicacao-visual/pontos/${a.local.id}/etiquetas`} target="_blank" rel="noreferrer">Etiquetas com QR</a></Button>}
        {pode && <Button type="button" size="sm" onClick={() => setNovo(true)}>Novo ponto</Button>}
        {pode && <BotaoDeFoto rotulo={a.planta ? 'Trocar a planta' : 'Pôr a planta'} ocupado={ocupado} onEscolher={planta} />}
      </Inline>
      <Recusa erro={erro} />
      {novo && <Card><CardContent className="pt-6"><FormPonto localId={a.local.id} p={null} tipos={tipos} fechar={() => setNovo(false)} /></CardContent></Card>}
      {pode && ia && <LerEdital onGuardar={(placas) => agir(async () => { for (const p of placas) for (let i = 0; i < p.quantidade; i++) await chamar('POST', `${API}/locais/${a.local.id}/pontos`, { tipo: tipoPelaDescricao(p.descricao), descricao: [p.codigo, p.descricao].filter(Boolean).join(' '), texto: p.texto, material: p.material }); })} />}
      {pode && previstos > 0 && (
        <Card data-contract="aprovar"><CardContent className="pt-6"><Painelzinho nome="Aprovar a lista" enviar={`Aprovar ${previstos} placas`} ocupado={ocupado} pronto={quem.trim() !== ''} onEnviar={() => void agir(() => chamar('POST', `${API}/locais/${a.local.id}/aprovar`, { quem }))}><Texto id="ap-quem" rotulo="Quem aprovou texto, tipo e lugar" valor={quem} onMudar={setQuem} maxLength={120} /></Painelzinho></CardContent></Card>
      )}
      <Grid cols={1} gap={6} className="items-start lg:grid-cols-2">
        {a.planta && (
          <Card data-contract="planta"><CardContent className="pt-6">
            {pode && <p className="mb-2 text-sm text-muted-foreground">{ponto ? `Toque na planta para pôr o ponto ${ponto.numero}.` : 'Escolha um ponto para pôr no lugar.'}</p>}
            <div className="relative" onClick={posicionar} role="presentation">
              <img src={a.planta.url} alt={`Planta de ${a.local.nome}`} className="w-full rounded border border-border" />
              {a.pontos.filter((p) => p.x !== null && p.y !== null).map((p) => <button key={p.id} type="button" aria-label={`Ponto ${p.numero}: ${p.descricao}`} onClick={(e) => { e.stopPropagation(); setSel(p.id); }} style={{ left: `${p.x! * 100}%`, top: `${p.y! * 100}%` }} className={`absolute -translate-x-1/2 -translate-y-1/2 rounded-full px-2 py-1 text-xs font-bold shadow ${p.id === sel ? 'bg-primary text-primary-foreground' : 'border border-border bg-card'}`}>{p.numero}</button>)}
            </div>
          </CardContent></Card>
        )}
        <Card data-contract="pontos"><CardHeader><CardTitle>Placas ({a.pontos.length})</CardTitle></CardHeader><CardContent>
          {a.pontos.length === 0 && <p className="text-sm text-muted-foreground">Nenhuma placa neste local.{pode ? ' Toque em Novo ponto para numerar a primeira: cada uma ganha etiqueta com QR e histórico.' : ''}</p>}
          <ul className="divide-y divide-border">
            {a.pontos.map((p) => (
              <li key={p.id} className="py-2" data-ponto={p.id}>
                <button type="button" aria-expanded={sel === p.id} className="w-full text-left" onClick={() => setSel(sel === p.id ? null : p.id)}>
                  <Inline wrap gap={2}><span className="font-mono text-sm font-bold">{p.numero}</span><span className="text-sm font-medium">{p.descricao}</span>
                    <Inline gap={2} className="ml-auto">{p.falhas.length > 0 && p.situacao !== 'retirado' && <Badge variant="warning">Conferir</Badge>}{p.trocar && <Badge variant="warning">Trocar até {dataDoIso(p.trocar_em)}</Badge>}{p.quebras >= 3 && <Badge variant="destructive">{p.quebras} chamados em 12 meses</Badge>}<Badge variant={p.situacao === 'instalado' ? 'success' : 'neutral'}>{{ previsto: 'Prevista', aprovado: 'Aprovada', instalado: 'Instalada', retirado: 'Retirada' }[p.situacao] ?? p.situacao}</Badge></Inline></Inline>
                </button>
                {sel === p.id && <DetalheDoPonto p={p} tipos={tipos} localId={a.local.id} pode={pode} comManutencao={comManutencao} />}
              </li>
            ))}
          </ul>
        </CardContent></Card>
      </Grid>
    </Stack>
  );
}

const CHAMADO: Record<string, [string, 'info' | 'warning' | 'success' | 'neutral']> = { aberto: ['Aberto', 'warning'], agendado: ['Ida marcada', 'info'], resolvido: ['Resolvido', 'success'], cancelado: ['Cancelado', 'neutral'] };

function DetalheDoPonto({ p, tipos, localId, pode, comManutencao }: { p: Ponto; tipos: Record<string, string>; localId: number; pode: boolean; comManutencao: boolean }) {
  const { ocupado, erro, agir } = useAcao(['aberto', 'locais']);
  const [editar, setEditar] = useState(false);
  const [chamado, setChamado] = useState<string | null>(null); // o que houve; nulo = formulário fechado
  const [abriu, setAbriu] = useState(false);
  const aberto = p.historico.find((h) => h.situacao === 'aberto' || h.situacao === 'agendado');
  const foto = (f: File) => { const d = new FormData(); d.append('dono', 'ponto'); d.append('dono_id', String(p.id)); d.append('arquivo', f); void agir(() => chamar('POST', `${API}/fotos`, d)); };
  if (editar) return <FormPonto localId={localId} p={p} tipos={tipos} fechar={() => setEditar(false)} />;
  return (
    <Stack gap={2} className="mt-2 rounded-lg border bg-muted/30 p-4 text-sm">
      <p>{[tipos[p.tipo], p.texto && `“${p.texto}”`, p.material, p.instalado_em && `instalada em ${dataDoIso(p.instalado_em)}`, p.os && comPrefixo(p.os)].filter(Boolean).join(' · ')}</p>
      {p.falhas.length > 0 && <ul className="text-destructive">{p.falhas.map((x) => <li key={x}>{x}</li>)}</ul>}
      {p.conferencia.aprovado_por && <p className="text-muted-foreground">Aprovada por {p.conferencia.aprovado_por}</p>}
      {p.fotos.length > 0 && <Inline wrap gap={2}>{p.fotos.map((x) => <a key={x.id} href={x.url} target="_blank" rel="noreferrer"><img src={x.url} alt={x.legenda ?? `Foto do ponto ${p.numero}`} className="h-16 w-16 rounded object-cover" loading="lazy" /></a>)}</Inline>}
      {p.historico.length > 0 && <ul aria-label={`Histórico do ponto ${p.numero}`}>{p.historico.map((h, i) => <li key={h.chamado_id ?? i} className="py-1"><Inline wrap gap={2}><span>{dataDoIso(h.quando)}, chamado: {h.o_que}{h.solucao ? `. ${h.solucao}` : ''}</span>{h.situacao && <Badge variant={CHAMADO[h.situacao]?.[1] ?? 'neutral'}>{CHAMADO[h.situacao]?.[0] ?? h.situacao}</Badge>}{comManutencao && h.chamado_id && (h.situacao === 'aberto' || h.situacao === 'agendado') && <a className="text-primary underline-offset-2 hover:underline" href={`/comunicacao-visual/manutencao#chamado-${h.chamado_id}`}>Ver o chamado</a>}</Inline></li>)}</ul>}
      <Recusa erro={erro} />
      {abriu && <p role="status">Chamado aberto. Ele já está em Manutenção, com o prazo.</p>}
      {chamado !== null && (
        <Painelzinho nome="Abrir chamado" enviar="Abrir o chamado" ocupado={ocupado} pronto={chamado.trim() !== ''} onVoltar={() => setChamado(null)} onEnviar={() => void agir(() => chamar('POST', `${API}/chamados`, { ponto_id: p.id, descricao: `Placa ${p.numero}, ${p.descricao}: ${chamado.trim()}`.slice(0, 500) })).then((ok) => { if (ok) { setChamado(null); setAbriu(true); } })}>
          {aberto && <p>Esta placa já tem um chamado em andamento. Abra outro só se for um problema diferente.</p>}
          <Texto id={`pc-${p.id}`} rotulo="O que houve com a placa" valor={chamado} onMudar={setChamado} maxLength={300} placeholder="Descolou do lado direito" />
        </Painelzinho>
      )}
      {pode && chamado === null && <Inline wrap gap={2}><Button type="button" size="sm" variant="outline" onClick={() => setEditar(true)}>Editar</Button><BotaoDeFoto rotulo="Foto" ocupado={ocupado} onEscolher={foto} />{comManutencao && <Button type="button" size="sm" variant="outline" disabled={ocupado} onClick={() => { setAbriu(false); setChamado(''); }}>Abrir chamado</Button>}</Inline>}
    </Stack>
  );
}

function FormPonto({ localId, p, tipos, fechar }: { localId: number; p: Ponto | null; tipos: Record<string, string>; fechar: () => void }) {
  const { ocupado, erro, agir } = useAcao(['aberto', 'locais']);
  const [f, setF] = useState({ tipo: p?.tipo ?? 'direcional', descricao: p?.descricao ?? '', texto: p?.texto ?? '', material: p?.material ?? '', em: p?.instalado_em ?? '', vida: p?.vida_util_meses ? String(p.vida_util_meses) : '', altura: p?.conferencia.altura_cm ? String(p.conferencia.altura_cm) : '', braile: p?.conferencia.braile ?? false, luz: p?.conferencia.fotoluminescente ?? false });
  const muda = (k: 'tipo' | 'descricao' | 'texto' | 'material' | 'em' | 'vida' | 'altura') => (v: string) => setF((a) => ({ ...a, [k]: v }));
  return (
    <Painelzinho nome="Placa" enviar="Salvar a placa" ocupado={ocupado} pronto={f.descricao.trim() !== ''} onVoltar={fechar} onEnviar={() => void agir(() => chamar(p ? 'PUT' : 'POST', p ? `${API}/pontos/${p.id}` : `${API}/locais/${localId}/pontos`, {
      tipo: f.tipo, descricao: f.descricao, texto: f.texto || null, material: f.material || null, instalado_em: f.em || null, vida_util_meses: f.vida ? Number(f.vida) : null, conferencia: { braile: f.braile, fotoluminescente: f.luz, altura_cm: f.altura ? medidaDigitada(f.altura) : null },
    })).then((ok) => { if (ok) fechar(); })}>
      <Grid cols={2} gap={3}>
        <EscolherUm id="po-tipo" rotulo="Tipo" valor={f.tipo} onMudar={muda('tipo')} opcoes={tipos} /><Texto id="po-desc" rotulo="O que é e onde fica" valor={f.descricao} onMudar={muda('descricao')} maxLength={255} placeholder="Porta da sala 204" />
        <Texto id="po-texto" rotulo="Texto da placa" valor={f.texto} onMudar={muda('texto')} maxLength={500} /><Texto id="po-mat" rotulo="Material" valor={f.material} onMudar={muda('material')} maxLength={120} />
        <Texto id="po-em" rotulo="Instalada em" tipo="date" valor={f.em} onMudar={muda('em')} /><Texto id="po-vida" rotulo="Dura quantos meses" valor={f.vida} onMudar={muda('vida')} inputMode="numeric" />
        <Texto id="po-alt" rotulo="Altura do chão (cm)" valor={f.altura} onMudar={muda('altura')} inputMode="decimal" />
      </Grid>
      <Inline wrap gap={4} className="text-sm"><Label className="font-normal"><Checkbox className="mr-2" checked={f.braile} onCheckedChange={(x) => setF({ ...f, braile: x === true })} />Tem braile e relevo</Label><Label className="font-normal"><Checkbox className="mr-2" checked={f.luz} onCheckedChange={(x) => setF({ ...f, luz: x === true })} />Fotoluminescente</Label></Inline>
      <Recusa erro={erro} />
    </Painelzinho>
  );
}

Pontos.layout = (page: ReactNode) => (
  <AppShellV2 title="Comunicação Visual" breadcrumbItems={[{ label: 'Comunicação Visual', href: '/comunicacao-visual' }, { label: 'Pontos instalados', href: '/comunicacao-visual/pontos' }]}>{page}</AppShellV2>
);
