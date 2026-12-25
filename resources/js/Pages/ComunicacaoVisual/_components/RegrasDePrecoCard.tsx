/**
 * Cadastro das regras de preço e dos modelos (US-COMVIS-032 e 033), na tela Materiais, com a função ligada.
 * Regra não se apaga: desativa, e o orçamento antigo continua com o valor que tinha.
 */
import { useState, type FormEvent } from 'react';
import { router } from '@inertiajs/react';
import { BadgePercent, Pencil, Plus, Trash2 } from 'lucide-react';

import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import { Grid, Inline, Stack } from '@/Components/layout';
import CustomerSearchAutocomplete from '@/Pages/Sells/_components/CustomerSearchAutocomplete';
import type { Modelo, Regra, RegrasDePreco } from './RegrasNaCalculadora';
import { parseDecimalPtBR } from '@/Lib/numberPtBR';

interface MaterialCurto { id: number; nome: string; ativo: boolean }
type Enviar = (metodo: 'POST' | 'PUT', url: string, corpo: unknown) => Promise<unknown>;

const MODO: Record<string, string> = { preco: 'R$ por m²', percentual: '%', unidade: 'R$ cada', m2: 'R$ por m²', fixo: 'R$', metro: 'R$ por metro', barra: 'R$ a barra inteira' };
/** Regra que não é dinheiro: singular, plural e o rótulo do campo. */
const EM_TEMPO: Record<string, [string, string, string]> = { garantia_parte: ['mês', 'meses', 'Garantia (meses)'], prazo_chamado: ['hora', 'horas', 'Atender em até (horas)'] };
/** O que quase toda gráfica cobra e o catálogo pronto não traz: a tela oferece a regra com o nome, e o preço quem diz é a pessoa. */
const COMUNS: [tipo: string, nome: string][] = [['pedido_minimo', 'Pedido mínimo'], ['letra', 'Letra caixa'], ['estrutura', 'Estrutura metálica'], ['led', 'Módulo de LED'], ['fonte', 'Fonte do luminoso'], ['instalacao_hora', 'Hora de instalação'], ['urgencia', 'Urgência']];
const PARTIDA: Record<string, string> = { faixa_m2: 'A partir de (m²)', faixa_unidade: 'A partir de (peças)', instalacao_altura: 'A partir de (m de altura)', alteracao_arte: 'Alterações já inclusas', multa_atraso: 'Teto (% do valor)', letra: 'A partir de (cm de altura)', estrutura: 'Comprimento da barra (m)', led: 'Módulos por m²', fonte: 'Watts da fonte' };
const FATOR: Record<string, string> = { estrutura: 'Uma travessa a cada (m)', led: 'Watts de cada módulo', letra: 'Custo de cada letra (R$, opcional)', veiculo: 'Custo (R$, opcional)' };
const DO_CLIENTE = ['contrato', 'multa_atraso'];
const FORMA: Record<string, string> = { area: 'Frente inteira (largura × altura)', perimetro: 'Volta toda (metros corridos)', fixa: 'Quantidade fixa' };
const COM_MATERIAL = ['faixa_m2', 'faixa_unidade', 'contrato', 'preparo'];
const n = (v: string) => { const x = parseDecimalPtBR(v); return v.trim() === '' || !Number.isFinite(x) ? null : x; };
const dia = (iso: string | null) => (iso ? `${iso.slice(8, 10)}/${iso.slice(5, 7)}/${iso.slice(0, 4)}` : '');
const valor = (r: Regra) => (EM_TEMPO[r.tipo] ? `${r.valor.toLocaleString('pt-BR')} ${EM_TEMPO[r.tipo]![r.valor === 1 ? 0 : 1]}` : r.modo === 'percentual' ? `${r.valor.toLocaleString('pt-BR')}%` : r.valor.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' }));

export function RegrasDePrecoCard({ dados, materiais, enviar }: { dados: RegrasDePreco; materiais: MaterialCurto[]; enviar: Enviar }) {
  const [regra, setRegra] = useState<Regra | 'nova' | null>(null);
  const [comum, setComum] = useState<{ tipo: string; nome: string } | null>(null);
  const faltam = COMUNS.filter(([tipo]) => dados.tipos[tipo] && !dados.regras.some((r) => r.tipo === tipo && r.ativo));
  const [modelo, setModelo] = useState<Modelo | 'novo' | null>(null);
  const nomeDo = (id: number | null) => materiais.find((m) => m.id === id)?.nome;
  const fechou = () => { setRegra(null); setModelo(null); router.reload({ only: ['regrasDePreco'] }); };

  return (
    <Card data-contract="regras-de-preco">
      <CardHeader>
        <CardTitle className="text-sm font-medium">
          <Inline wrap gap={2}>
            <BadgePercent className="h-4 w-4 text-primary" aria-hidden="true" /> Regras de preço
            <Inline gap={2} className="ml-auto">
              <Button type="button" size="sm" variant="outline" onClick={() => setModelo('novo')}><Plus className="mr-1 h-4 w-4" aria-hidden="true" /> Modelo de produto</Button>
              <Button type="button" size="sm" onClick={() => { setComum(null); setRegra('nova'); }}><Plus className="mr-1 h-4 w-4" aria-hidden="true" /> Regra</Button>
            </Inline>
          </Inline>
        </CardTitle>
      </CardHeader>
      <CardContent>
        {dados.regras.length === 0 && dados.modelos.length === 0 ? (
          <p className="text-sm text-muted-foreground">Nenhuma regra ainda. Comece pelo pedido mínimo ou pelo desconto por quantidade.</p>
        ) : (
          <ul className="divide-y divide-border">
            {dados.regras.map((r) => (
              <Inline asChild wrap gap={2} key={`r${r.id}`}>
                <li className="py-2 text-sm">
                  <span className={r.ativo ? 'font-medium text-foreground' : 'text-muted-foreground line-through'}>{r.nome}</span>
                  <Badge variant="outline">{dados.tipos[r.tipo]?.nome ?? r.tipo}</Badge>
                  <span className="text-muted-foreground">
                    {[nomeDo(r.material_id), r.cliente, PARTIDA[r.tipo] && r.a_partir_de > 0 && `${PARTIDA[r.tipo]}: ${r.a_partir_de.toLocaleString('pt-BR')}`, r.vale_ate && `até ${dia(r.vale_ate)}`].filter(Boolean).join(' · ')}
                  </span>
                  <span className="ml-auto tabular-nums">{valor(r)}</span>
                  <Button type="button" size="icon" variant="ghost" aria-label={`Editar ${r.nome}`} onClick={() => setRegra(r)}><Pencil className="h-4 w-4" /></Button>
                </li>
              </Inline>
            ))}
            {dados.modelos.map((m) => (
              <Inline asChild wrap gap={2} key={`m${m.id}`}>
                <li className="py-2 text-sm">
                  <span className={m.ativo ? 'font-medium text-foreground' : 'text-muted-foreground line-through'}>{m.nome}</span>
                  <Badge variant="outline">Modelo de produto</Badge>
                  <span className="text-muted-foreground">{m.pecas.map((p) => p.descricao).join(' · ')}</span>
                  <Button type="button" size="icon" variant="ghost" className="ml-auto" aria-label={`Editar ${m.nome}`} onClick={() => setModelo(m)}><Pencil className="h-4 w-4" /></Button>
                </li>
              </Inline>
            ))}
          </ul>
        )}
        {faltam.length > 0 && (
          <Stack gap={2} className="mt-4" data-contract="regras-comuns">
            <p className="text-sm text-muted-foreground">Ainda sem preço nesta gráfica. A calculadora só oferece cada uma depois que você informa o seu valor.</p>
            <Inline wrap gap={2}>
              {faltam.map(([tipo, nome]) => <Button key={tipo} type="button" variant="outline" onClick={() => { setComum({ tipo, nome }); setRegra('nova'); }}><Plus className="mr-1 h-4 w-4" aria-hidden="true" /> {nome}</Button>)}
            </Inline>
          </Stack>
        )}
      </CardContent>
      <Sheet open={regra !== null || modelo !== null} onOpenChange={(v) => { if (!v) { setRegra(null); setModelo(null); } }}>
        <SheetContent className="w-full sm:max-w-lg">
          {regra !== null && <FormRegra item={regra === 'nova' ? null : regra} comum={comum} tipos={dados.tipos} materiais={materiais} enviar={enviar} aoSalvar={fechou} />}
          {modelo !== null && <FormModelo item={modelo === 'novo' ? null : modelo} materiais={materiais} enviar={enviar} aoSalvar={fechou} />}
        </SheetContent>
      </Sheet>
    </Card>
  );
}

function useGravar(enviar: Enviar, aoSalvar: () => void) {
  const [salvando, setSalvando] = useState(false);
  const [erro, setErro] = useState<string | null>(null);
  const gravar = async (url: string, id: number | undefined, corpo: unknown) => {
    setSalvando(true);
    setErro(null);
    try {
      await enviar(id ? 'PUT' : 'POST', id ? `${url}/${id}` : url, corpo);
      aoSalvar();
    } catch (e) {
      setErro(e instanceof Error ? e.message : 'Falha ao gravar.');
      setSalvando(false);
    }
  };
  return { salvando, erro, gravar };
}

function Escolha({ id, rotulo, valor: v, aoMudar, opcoes }: { id: string; rotulo: string; valor: string; aoMudar: (v: string) => void; opcoes: [string, string][] }) {
  return (
    <Stack gap={1}>
      <Label htmlFor={id}>{rotulo}</Label>
      <Select value={v} onValueChange={aoMudar}>
        <SelectTrigger id={id}><SelectValue placeholder="Escolha" /></SelectTrigger>
        <SelectContent>{opcoes.map(([k, r]) => <SelectItem key={k} value={k}>{r}</SelectItem>)}</SelectContent>
      </Select>
    </Stack>
  );
}

function FormRegra({ item, comum, tipos, materiais, enviar, aoSalvar }: { item: Regra | null; comum: { tipo: string; nome: string } | null; tipos: RegrasDePreco['tipos']; materiais: MaterialCurto[]; enviar: Enviar; aoSalvar: () => void }) {
  const [f, setF] = useState({
    tipo: item?.tipo ?? comum?.tipo ?? 'pedido_minimo', nome: item?.nome ?? comum?.nome ?? '', modo: item?.modo ?? tipos[comum?.tipo ?? '']?.modos[0] ?? 'fixo', valor: item ? String(item.valor) : '', de: item?.a_partir_de ? String(item.a_partir_de) : '', fator: item?.fator ? String(item.fator) : '',
    material: item?.material_id ? String(item.material_id) : '', cliente: item?.contato_id ?? null, vale_de: item?.vale_de ?? '', vale_ate: item?.vale_ate ?? '', ativo: item?.ativo ?? true,
  });
  const { salvando, erro, gravar } = useGravar(enviar, aoSalvar);
  const modos = tipos[f.tipo]?.modos ?? [];
  function salvar(e: FormEvent) {
    e.preventDefault();
    void gravar('/comunicacao-visual/api/regras-de-preco', item?.id, {
      tipo: f.tipo, nome: f.nome, modo: f.modo, valor: n(f.valor), a_partir_de: n(f.de), ...(FATOR[f.tipo] ? { fator: n(f.fator) } : {}), material_id: COM_MATERIAL.includes(f.tipo) && f.material ? Number(f.material) : null,
      contato_id: DO_CLIENTE.includes(f.tipo) ? f.cliente : null, vale_de: f.vale_de || null, vale_ate: f.vale_ate || null, ativo: f.ativo,
    });
  }
  return (
    <Stack asChild gap={4} className="h-full">
      <form onSubmit={salvar}>
        <SheetHeader>
          <SheetTitle>{item ? `Editar ${item.nome}` : 'Nova regra de preço'}</SheetTitle>
          <SheetDescription>Vale para os próximos cálculos. O que já foi salvo não muda.</SheetDescription>
        </SheetHeader>
        <Stack gap={3} className="flex-1 overflow-y-auto px-4">
          <Escolha id="rg-tipo" rotulo="Tipo" valor={f.tipo} aoMudar={(tipo) => setF({ ...f, tipo, modo: tipos[tipo]?.modos[0] ?? 'fixo' })} opcoes={Object.entries(tipos).map(([k, t]) => [k, t.nome])} />
          <Stack gap={1}><Label htmlFor="rg-nome">Nome</Label><Input id="rg-nome" value={f.nome} maxLength={80} onChange={(e) => setF({ ...f, nome: e.target.value })} required /></Stack>
          {COM_MATERIAL.includes(f.tipo) && <Escolha id="rg-mat" rotulo={f.tipo === 'preparo' ? 'Só neste material (opcional)' : 'Material'} valor={f.material} aoMudar={(material) => setF({ ...f, material })} opcoes={materiais.filter((m) => m.ativo).map((m) => [String(m.id), m.nome])} />}
          {DO_CLIENTE.includes(f.tipo) && (
            <Stack gap={1}>
              <Label>Cliente</Label>
              <CustomerSearchAutocomplete defaultName={item?.cliente ?? ''} placeholder="Buscar cliente…" onSelect={(c) => setF({ ...f, cliente: c.id })} onClear={() => setF({ ...f, cliente: null })} />
            </Stack>
          )}
          <Grid cols={2} gap={3}>
            {PARTIDA[f.tipo] && <Stack gap={1}><Label htmlFor="rg-de">{PARTIDA[f.tipo]}</Label><Input id="rg-de" inputMode="decimal" value={f.de} onChange={(e) => setF({ ...f, de: e.target.value })} /></Stack>}
            {FATOR[f.tipo] && <Stack gap={1}><Label htmlFor="rg-fator">{FATOR[f.tipo]}</Label><Input id="rg-fator" inputMode="decimal" value={f.fator} onChange={(e) => setF({ ...f, fator: e.target.value })} /></Stack>}
            {modos.length > 1 && <Escolha id="rg-modo" rotulo="Como cobra" valor={f.modo} aoMudar={(modo) => setF({ ...f, modo })} opcoes={modos.map((m) => [m, m === 'percentual' && f.tipo === 'faixa_m2' ? '% de desconto' : (MODO[m] ?? m)])} />}
            <Stack gap={1}><Label htmlFor="rg-valor">{EM_TEMPO[f.tipo]?.[2] ?? `Valor (${MODO[f.modo]})`}</Label><Input id="rg-valor" inputMode={EM_TEMPO[f.tipo] ? 'numeric' : 'decimal'} value={f.valor} onChange={(e) => setF({ ...f, valor: e.target.value })} required /></Stack>
          </Grid>
          <Grid cols={2} gap={3}>
            <Stack gap={1}><Label htmlFor="rg-ini">Vale de (opcional)</Label><Input id="rg-ini" type="date" value={f.vale_de} onChange={(e) => setF({ ...f, vale_de: e.target.value })} /></Stack>
            <Stack gap={1}><Label htmlFor="rg-fim">Até (opcional)</Label><Input id="rg-fim" type="date" value={f.vale_ate} onChange={(e) => setF({ ...f, vale_ate: e.target.value })} /></Stack>
          </Grid>
          {item && <Escolha id="rg-ativo" rotulo="Situação" valor={f.ativo ? 'sim' : 'nao'} aoMudar={(v) => setF({ ...f, ativo: v === 'sim' })} opcoes={[['sim', 'Ativa'], ['nao', 'Desativada']]} />}
          {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
        </Stack>
        <SheetFooter><Button type="submit" disabled={salvando}>{salvando ? 'Gravando…' : 'Gravar regra'}</Button></SheetFooter>
      </form>
    </Stack>
  );
}

function FormModelo({ item, materiais, enviar, aoSalvar }: { item: Modelo | null; materiais: MaterialCurto[]; enviar: Enviar; aoSalvar: () => void }) {
  const vazia = { descricao: '', material: '', forma: 'area', medida: '1', quantidade: '1' };
  const [nome, setNome] = useState(item?.nome ?? '');
  const [ativo, setAtivo] = useState(item?.ativo ?? true);
  const [pecas, setPecas] = useState(item ? item.pecas.map((p) => ({ descricao: p.descricao, material: String(p.material_id), forma: p.forma, medida: String(p.medida_m), quantidade: String(p.quantidade) })) : [vazia]);
  const { salvando, erro, gravar } = useGravar(enviar, aoSalvar);
  const mudar = (i: number, x: Partial<typeof vazia>) => setPecas(pecas.map((p, k) => (k === i ? { ...p, ...x } : p)));
  function salvar(e: FormEvent) {
    e.preventDefault();
    void gravar('/comunicacao-visual/api/modelos', item?.id, { nome, ativo, pecas: pecas.map((p) => ({ descricao: p.descricao, material_id: Number(p.material), forma: p.forma, medida_m: n(p.medida) ?? 1, quantidade: n(p.quantidade) ?? 1 })) });
  }
  return (
    <Stack asChild gap={4} className="h-full">
      <form onSubmit={salvar}>
        <SheetHeader>
          <SheetTitle>{item ? `Editar ${item.nome}` : 'Novo modelo de produto'}</SheetTitle>
          <SheetDescription>Na calculadora, a medida do trabalho vira todas estas peças.</SheetDescription>
        </SheetHeader>
        <Stack gap={3} className="flex-1 overflow-y-auto px-4">
          <Stack gap={1}><Label htmlFor="mo-nome">Nome</Label><Input id="mo-nome" value={nome} maxLength={80} placeholder="Ex.: fachada iluminada" onChange={(e) => setNome(e.target.value)} required /></Stack>
          {pecas.map((p, i) => (
            <Stack key={i} gap={2} className="rounded-lg border p-3">
              <Inline gap={2}>
                <Input aria-label={`Peça ${i + 1}`} value={p.descricao} maxLength={200} placeholder="Ex.: lona da frente" onChange={(e) => mudar(i, { descricao: e.target.value })} required />
                {pecas.length > 1 && <Button type="button" size="icon" variant="ghost" aria-label={`Tirar a peça ${i + 1}`} onClick={() => setPecas(pecas.filter((_, k) => k !== i))}><Trash2 className="h-4 w-4" /></Button>}
              </Inline>
              <Escolha id={`mo-m${i}`} rotulo="Material" valor={p.material} aoMudar={(material) => mudar(i, { material })} opcoes={materiais.filter((m) => m.ativo).map((m) => [String(m.id), m.nome])} />
              <Escolha id={`mo-f${i}`} rotulo="Quanto usa" valor={p.forma} aoMudar={(forma) => mudar(i, { forma })} opcoes={Object.entries(FORMA)} />
              <Grid cols={2} gap={3}>
                {p.forma !== 'area' && <Stack gap={1}><Label htmlFor={`mo-t${i}`}>{p.forma === 'perimetro' ? 'Largura da tira (m)' : 'Quanto (m² ou unidade)'}</Label><Input id={`mo-t${i}`} inputMode="decimal" value={p.medida} onChange={(e) => mudar(i, { medida: e.target.value })} /></Stack>}
                <Stack gap={1}><Label htmlFor={`mo-q${i}`}>Vezes</Label><Input id={`mo-q${i}`} inputMode="numeric" value={p.quantidade} onChange={(e) => mudar(i, { quantidade: e.target.value })} /></Stack>
              </Grid>
            </Stack>
          ))}
          <div><Button type="button" size="sm" variant="outline" onClick={() => setPecas([...pecas, vazia])}><Plus className="mr-1 h-4 w-4" aria-hidden="true" /> Peça</Button></div>
          {item && <Escolha id="mo-ativo" rotulo="Situação" valor={ativo ? 'sim' : 'nao'} aoMudar={(v) => setAtivo(v === 'sim')} opcoes={[['sim', 'Ativo'], ['nao', 'Desativado']]} />}
          {erro && <p role="alert" className="text-sm text-destructive">{erro}</p>}
        </Stack>
        <SheetFooter><Button type="submit" disabled={salvando || pecas.some((p) => p.material === '')}>{salvando ? 'Gravando…' : 'Gravar modelo'}</Button></SheetFooter>
      </form>
    </Stack>
  );
}
