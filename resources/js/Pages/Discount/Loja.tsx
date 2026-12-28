// Discount/Loja — Leve e pague e cupons (/descontos/loja). Chaves `leve_pague` e `cupom` (UC-VLOJ-200 a 214).
// Lista + gaveta, como Discount/Index. Só cadastra: quem aplica é a venda, com a conta do servidor.
// Campanha e cupom usados não se apagam: desligam, porque as vendas apontam para eles.
import AppShellV2 from '@/Layouts/AppShellV2';
import { Head, router } from '@inertiajs/react';
import { useEffect, useState, type ReactNode } from 'react';
import { Pencil, Power, X } from 'lucide-react';
import { PageHeader } from '@/Components/PageHeader';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/Components/ui/sheet';
import EmptyState from '@/Components/shared/EmptyState';
import { Grid, Inline, Stack } from '@/Components/layout';
import NumericInputPtBR from '@/Components/ui/numeric-input-ptbr';
import { enviarJson } from '@/Lib/enviarJson';

interface Alvo { id: number; nome: string }
type TipoDeAlvo = 'categoria' | 'marca' | 'peca';
export interface Campanha {
  id: number; nome: string; leva: number; paga: number; loja_id: number | null; loja: string | null; inicio: string; fim: string;
  ativa: boolean; tipo: TipoDeAlvo; alvos: Alvo[]; vendas: number; desconto: number;
}
export interface Cupom {
  id: number; codigo: string; tipo: 'percentual' | 'valor'; valor: number; valor_minimo: number | null; valido_de: string | null;
  valido_ate: string | null; limite_usos: number | null; usos: number; acumula_promocao: boolean; ativo: boolean; desconto: number;
}
export interface DescontosDaLojaPageProps {
  campanhas: Campanha[] | null; cupons: Cupom[] | null;
  opcoes: { lojas: Record<string, string>; categorias: Record<string, string>; marcas: Record<string, string> };
  podeEditar: boolean;
}

type FormCampanha = Omit<Campanha, 'loja' | 'ativa' | 'vendas' | 'desconto'>;
type FormCupom = Omit<Cupom, 'usos' | 'ativo' | 'desconto'>;

const SEM_PERMISSAO = 'Seu papel só vê descontos. Para mexer, peça a permissão de adicionar e editar descontos.';
const TODAS = 'TODAS';
const brl = (v: number) => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

/** 'AAAA-MM-DD HH:MM' do servidor em 'dd/mm/aaaa'. */
function dia(v: string | null): string {
  const m = v ? /^(\d{4})-(\d{2})-(\d{2})/.exec(v) : null;
  return m ? `${m[3]}/${m[2]}/${m[1]}` : 'sem data';
}
const paraCampo = (v: string | null) => (v ?? '').replace(' ', 'T');

const NOVA_CAMPANHA: FormCampanha = { id: 0, nome: '', leva: 3, paga: 2, loja_id: null, inicio: '', fim: '', tipo: 'categoria', alvos: [] };
const NOVO_CUPOM: FormCupom = { id: 0, codigo: '', tipo: 'percentual', valor: 10, valor_minimo: null, valido_de: null, valido_ate: null, limite_usos: null, acumula_promocao: false };

function Campo({ id, rotulo, erro, children }: { id: string; rotulo: string; erro?: string; children: ReactNode }) {
  return (
    <Stack gap={1} align="stretch">
      <Label htmlFor={id}>{rotulo}</Label>
      {children}
      {erro && <p role="alert" className="text-xs text-destructive">{erro}</p>}
    </Stack>
  );
}

export default function DescontosDaLoja({ campanhas, cupons, opcoes, podeEditar }: DescontosDaLojaPageProps) {
  const [campanha, setCampanha] = useState<FormCampanha | null>(null);
  const [cupom, setCupom] = useState<FormCupom | null>(null);
  const [erros, setErros] = useState<Record<string, string>>({});
  const [salvando, setSalvando] = useState(false);
  const [aviso, setAviso] = useState('');
  const [termo, setTermo] = useState('');
  const [achadas, setAchadas] = useState<Alvo[]>([]);
  const trava = podeEditar ? undefined : SEM_PERMISSAO;

  const buscaPeca = campanha?.tipo === 'peca' ? termo.trim() : '';
  useEffect(() => {
    if (buscaPeca.length < 2) { setAchadas([]); return; }
    let vivo = true;
    const espera = setTimeout(() => {
      fetch(`/descontos/loja/pecas?term=${encodeURIComponent(buscaPeca)}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
        .then((r) => (r.ok ? r.json() : []))
        .then((l: Alvo[]) => { if (vivo) setAchadas(l); })
        .catch(() => { if (vivo) setAchadas([]); });
    }, 250);
    return () => { vivo = false; clearTimeout(espera); };
  }, [buscaPeca]);

  async function gravar(url: string, corpo: Record<string, unknown>, feito: string) {
    setSalvando(true);
    const r = await enviarJson(url, corpo);
    setSalvando(false);
    if (!r.ok) { setErros(r.erros); return; }
    setErros({}); setCampanha(null); setCupom(null); setAviso(feito);
    router.reload({ only: ['campanhas', 'cupons'] });
  }
  const abrirCampanha = (c: FormCampanha) => { setErros({}); setTermo(''); setCampanha({ ...c, inicio: paraCampo(c.inicio), fim: paraCampo(c.fim) }); };
  const abrirCupom = (c: FormCupom) => { setErros({}); setCupom({ ...c, valido_de: paraCampo(c.valido_de), valido_ate: paraCampo(c.valido_ate) }); };

  const salvarCampanha = (c: FormCampanha) => gravar('/descontos/loja/campanhas', {
    id: c.id || null, nome: c.nome, leva: c.leva, paga: c.paga, location_id: c.loja_id, inicio: c.inicio, fim: c.fim, tipo: c.tipo, alvos: c.alvos.map((a) => a.id),
  }, 'Campanha salva. Ela vale no caixa a partir do começo do período.');
  const salvarCupom = (c: FormCupom) => gravar('/descontos/loja/cupons', {
    id: c.id || null, codigo: c.codigo, tipo: c.tipo, valor: c.valor, valor_minimo: c.valor_minimo || null, valido_de: c.valido_de || null,
    valido_ate: c.valido_ate || null, limite_usos: c.limite_usos || null, acumula_promocao: c.acumula_promocao,
  }, 'Cupom salvo.');

  const lista = campanha?.tipo === 'peca' ? achadas : Object.entries((campanha?.tipo === 'marca' ? opcoes.marcas : opcoes.categorias) ?? {}).map(([id, nome]) => ({ id: Number(id), nome }));
  const escolhiveis = lista.filter((a) => !campanha?.alvos.some((e) => e.id === a.id));
  const erroDosAlvos = erros.alvos ?? Object.entries(erros).find(([k]) => k.startsWith('alvos.'))?.[1];

  return (
    <>
      <Head title="Leve e pague e cupons" />
      <PageHeader title="Leve e pague e cupons" subtitle="Descontos da loja que valem na venda enquanto estão no período." />
      <Stack gap={4} align="stretch" className="px-4 py-6 md:px-6">
        {trava && <p className="text-sm text-muted-foreground">{trava}</p>}
        {aviso && <p role="status" className="text-sm text-success">{aviso}</p>}

        {campanhas && (
          <Card>
            <CardHeader>
              <Inline gap={3} justify="between" wrap>
                <CardTitle className="text-base">Leve e pague</CardTitle>
                <Button size="sm" disabled={!podeEditar} title={trava} onClick={() => abrirCampanha(NOVA_CAMPANHA)}>Nova campanha</Button>
              </Inline>
            </CardHeader>
            <CardContent>
              {campanhas.length === 0
                ? <EmptyState icon="tag" title="Nenhuma campanha" description="Exemplo: leve 3, pague 2 nas blusas. As peças mais baratas saem de graça no caixa." />
                : (
                  <ul className="divide-y divide-border">
                    {campanhas.map((c) => (
                      <li key={c.id} className="py-3">
                        <Inline gap={3} justify="between" wrap align="start">
                          <Stack gap={1} align="stretch">
                            <Inline gap={2} wrap>
                              <span className="font-medium">{c.nome}</span>
                              <Badge variant={c.ativa ? 'success' : 'neutral'}>{c.ativa ? 'Ligada' : 'Desligada'}</Badge>
                            </Inline>
                            <span className="text-sm">Leve {c.leva}, pague {c.paga} · {c.alvos.map((a) => a.nome).join(', ') || 'sem peças'}</span>
                            <span className="text-xs text-muted-foreground">
                              {dia(c.inicio)} a {dia(c.fim)} · {c.loja ?? 'todas as lojas'} · {c.vendas} {c.vendas === 1 ? 'venda' : 'vendas'}, {brl(c.desconto)} de desconto
                            </span>
                          </Stack>
                          <Acoes nome={c.nome} ligado={c.ativa} trava={trava} onEditar={() => abrirCampanha(c)}
                            onAlternar={() => gravar(`/descontos/loja/campanha/${c.id}/alternar`, { ligar: !c.ativa }, c.ativa ? 'Campanha desligada.' : 'Campanha ligada.')} />
                        </Inline>
                      </li>
                    ))}
                  </ul>
                )}
            </CardContent>
          </Card>
        )}

        {cupons && (
          <Card>
            <CardHeader>
              <Inline gap={3} justify="between" wrap>
                <CardTitle className="text-base">Cupons de desconto</CardTitle>
                <Button size="sm" disabled={!podeEditar} title={trava} onClick={() => abrirCupom(NOVO_CUPOM)}>Novo cupom</Button>
              </Inline>
            </CardHeader>
            <CardContent>
              {cupons.length === 0
                ? <EmptyState icon="ticket" title="Nenhum cupom" description="Crie um código, como BEMVINDA10, e digite na venda." />
                : (
                  <ul className="divide-y divide-border">
                    {cupons.map((c) => (
                      <li key={c.id} className="py-3">
                        <Inline gap={3} justify="between" wrap align="start">
                          <Stack gap={1} align="stretch">
                            <Inline gap={2} wrap>
                              <span className="font-mono font-medium">{c.codigo}</span>
                              <Badge variant={c.ativo ? 'success' : 'neutral'}>{c.ativo ? 'Ligado' : 'Desligado'}</Badge>
                            </Inline>
                            <span className="text-sm">
                              {c.tipo === 'percentual' ? `${c.valor.toLocaleString('pt-BR')}%` : brl(c.valor)} de desconto
                              {c.valor_minimo ? ` em compras a partir de ${brl(c.valor_minimo)}` : ''}
                              {c.acumula_promocao ? ', soma com promoção' : ', não soma com promoção'}
                            </span>
                            <span className="text-xs text-muted-foreground">
                              {c.valido_de || c.valido_ate ? `${dia(c.valido_de)} a ${dia(c.valido_ate)}` : 'Sem prazo'} · usado {c.usos}
                              {c.limite_usos ? ` de ${c.limite_usos}` : ''} {(c.limite_usos || c.usos) === 1 ? 'vez' : 'vezes'}, {brl(c.desconto)} de desconto
                            </span>
                          </Stack>
                          <Acoes nome={c.codigo} ligado={c.ativo} trava={trava} onEditar={() => abrirCupom(c)}
                            onAlternar={() => gravar(`/descontos/loja/cupom/${c.id}/alternar`, { ligar: !c.ativo }, c.ativo ? 'Cupom desligado.' : 'Cupom ligado.')} />
                        </Inline>
                      </li>
                    ))}
                  </ul>
                )}
            </CardContent>
          </Card>
        )}
      </Stack>

      <Sheet open={campanha !== null} onOpenChange={(a) => { if (!a) setCampanha(null); }}>
        <SheetContent side="right" className="w-full overflow-y-auto sm:max-w-lg">
          <SheetHeader>
            <SheetTitle>{campanha?.id ? 'Editar campanha' : 'Nova campanha'}</SheetTitle>
            <SheetDescription>A cada grupo completo, as peças mais baratas da venda saem de graça. Na troca, cada peça vale o que foi pago por ela, com o desconto repartido.</SheetDescription>
          </SheetHeader>
          {campanha && (
            <Stack gap={3} align="stretch" className="px-4">
              <Campo id="camp-nome" rotulo="Nome" erro={erros.nome}>
                <Input id="camp-nome" value={campanha.nome} maxLength={120} placeholder="Leve 3 pague 2 em blusas" onChange={(e) => setCampanha({ ...campanha, nome: e.target.value })} />
              </Campo>
              <Grid cols={2} gap={3}>
                <Campo id="camp-leva" rotulo="Leve" erro={erros.leva}>
                  <NumericInputPtBR id="camp-leva" value={campanha.leva} precision={0} onChange={(n) => setCampanha({ ...campanha, leva: n })} />
                </Campo>
                <Campo id="camp-paga" rotulo="Pague" erro={erros.paga}>
                  <NumericInputPtBR id="camp-paga" value={campanha.paga} precision={0} onChange={(n) => setCampanha({ ...campanha, paga: n })} />
                </Campo>
                <Campo id="camp-inicio" rotulo="Começa em" erro={erros.inicio}>
                  <Input id="camp-inicio" type="datetime-local" value={campanha.inicio} onChange={(e) => setCampanha({ ...campanha, inicio: e.target.value })} />
                </Campo>
                <Campo id="camp-fim" rotulo="Termina em" erro={erros.fim}>
                  <Input id="camp-fim" type="datetime-local" value={campanha.fim} onChange={(e) => setCampanha({ ...campanha, fim: e.target.value })} />
                </Campo>
              </Grid>
              <Campo id="camp-loja" rotulo="Loja" erro={erros.location_id}>
                <Select value={campanha.loja_id ? String(campanha.loja_id) : TODAS} onValueChange={(v) => setCampanha({ ...campanha, loja_id: v === TODAS ? null : Number(v) })}>
                  <SelectTrigger id="camp-loja"><SelectValue /></SelectTrigger>
                  <SelectContent>
                    <SelectItem value={TODAS}>Todas as lojas</SelectItem>
                    {Object.entries(opcoes.lojas).map(([id, nome]) => <SelectItem key={id} value={id}>{nome}</SelectItem>)}
                  </SelectContent>
                </Select>
              </Campo>
              <Campo id="camp-tipo" rotulo="Quais peças entram">
                <Select value={campanha.tipo} onValueChange={(v) => { setTermo(''); setCampanha({ ...campanha, tipo: v as TipoDeAlvo, alvos: [] }); }}>
                  <SelectTrigger id="camp-tipo"><SelectValue /></SelectTrigger>
                  <SelectContent>
                    <SelectItem value="categoria">Por categoria</SelectItem>
                    <SelectItem value="marca">Por marca</SelectItem>
                    <SelectItem value="peca">Peças escolhidas (todos os tamanhos)</SelectItem>
                  </SelectContent>
                </Select>
              </Campo>
              {campanha.tipo === 'peca' && (
                <Campo id="camp-busca" rotulo="Buscar peça">
                  <Input id="camp-busca" type="search" value={termo} placeholder="Nome ou código" onChange={(e) => setTermo(e.target.value)} />
                </Campo>
              )}
              {escolhiveis.length > 0 && (
                <ul className="max-h-40 overflow-y-auto rounded-md border border-border" aria-label="Opções">
                  {escolhiveis.map((a) => (
                    <li key={a.id}>
                      <Button type="button" variant="ghost" size="sm" className="w-full justify-start" onClick={() => { setTermo(''); setCampanha({ ...campanha, alvos: [...campanha.alvos, a] }); }}>{a.nome}</Button>
                    </li>
                  ))}
                </ul>
              )}
              <Inline gap={2} wrap>
                {campanha.alvos.map((a) => (
                  <Badge key={a.id} variant="info">
                    {a.nome}
                    <button type="button" className="ml-1" aria-label={`Tirar ${a.nome}`} onClick={() => setCampanha({ ...campanha, alvos: campanha.alvos.filter((x) => x.id !== a.id) })}><X className="h-3 w-3" /></button>
                  </Badge>
                ))}
              </Inline>
              {erroDosAlvos && <p role="alert" className="text-xs text-destructive">{erroDosAlvos}</p>}
              {erros.geral && <p role="alert" className="text-sm text-destructive">{erros.geral}</p>}
            </Stack>
          )}
          <SheetFooter>
            <Button variant="outline" onClick={() => setCampanha(null)}>Cancelar</Button>
            <Button disabled={salvando} onClick={() => campanha && void salvarCampanha(campanha)}>{salvando ? 'Salvando…' : 'Salvar campanha'}</Button>
          </SheetFooter>
        </SheetContent>
      </Sheet>

      <Sheet open={cupom !== null} onOpenChange={(a) => { if (!a) setCupom(null); }}>
        <SheetContent side="right" className="w-full overflow-y-auto sm:max-w-lg">
          <SheetHeader>
            <SheetTitle>{cupom?.id ? 'Editar cupom' : 'Novo cupom'}</SheetTitle>
            <SheetDescription>A pessoa do caixa digita o código na venda. O uso é gasto ao salvar e volta se a venda for cancelada.</SheetDescription>
          </SheetHeader>
          {cupom && (
            <Stack gap={3} align="stretch" className="px-4">
              <Campo id="cup-codigo" rotulo="Código" erro={erros.codigo}>
                <Input id="cup-codigo" className="uppercase" maxLength={40} value={cupom.codigo} placeholder="BEMVINDA10" onChange={(e) => setCupom({ ...cupom, codigo: e.target.value.toUpperCase() })} />
              </Campo>
              <Grid cols={2} gap={3}>
                <Campo id="cup-tipo" rotulo="Tipo">
                  <Select value={cupom.tipo} onValueChange={(v) => setCupom({ ...cupom, tipo: v as Cupom['tipo'] })}>
                    <SelectTrigger id="cup-tipo"><SelectValue /></SelectTrigger>
                    <SelectContent>
                      <SelectItem value="percentual">Porcentagem</SelectItem>
                      <SelectItem value="valor">Valor em reais</SelectItem>
                    </SelectContent>
                  </Select>
                </Campo>
                <Campo id="cup-valor" rotulo={cupom.tipo === 'percentual' ? 'Desconto (%)' : 'Desconto (R$)'} erro={erros.valor}>
                  <NumericInputPtBR id="cup-valor" value={cupom.valor} precision={2} onChange={(n) => setCupom({ ...cupom, valor: n })} />
                </Campo>
                <Campo id="cup-minimo" rotulo="Compra mínima (0 = sem mínimo)" erro={erros.valor_minimo}>
                  <NumericInputPtBR id="cup-minimo" value={cupom.valor_minimo ?? 0} precision={2} onChange={(n) => setCupom({ ...cupom, valor_minimo: n })} />
                </Campo>
                <Campo id="cup-limite" rotulo="Limite de usos (0 = sem limite)" erro={erros.limite_usos}>
                  <NumericInputPtBR id="cup-limite" value={cupom.limite_usos ?? 0} precision={0} onChange={(n) => setCupom({ ...cupom, limite_usos: n })} />
                </Campo>
                <Campo id="cup-de" rotulo="Vale de (opcional)" erro={erros.valido_de}>
                  <Input id="cup-de" type="datetime-local" value={cupom.valido_de ?? ''} onChange={(e) => setCupom({ ...cupom, valido_de: e.target.value })} />
                </Campo>
                <Campo id="cup-ate" rotulo="Vale até (opcional)" erro={erros.valido_ate}>
                  <Input id="cup-ate" type="datetime-local" value={cupom.valido_ate ?? ''} onChange={(e) => setCupom({ ...cupom, valido_ate: e.target.value })} />
                </Campo>
              </Grid>
              <Inline gap={2}>
                <Checkbox id="cup-acumula" checked={cupom.acumula_promocao} onCheckedChange={(v) => setCupom({ ...cupom, acumula_promocao: v === true })} />
                <Label htmlFor="cup-acumula">Soma com peça em promoção</Label>
              </Inline>
              <p className="text-xs text-muted-foreground">Desmarcado, a cliente fica com o maior dos dois: a promoção das peças ou o cupom.</p>
              {erros.geral && <p role="alert" className="text-sm text-destructive">{erros.geral}</p>}
            </Stack>
          )}
          <SheetFooter>
            <Button variant="outline" onClick={() => setCupom(null)}>Cancelar</Button>
            <Button disabled={salvando} onClick={() => cupom && void salvarCupom(cupom)}>{salvando ? 'Salvando…' : 'Salvar cupom'}</Button>
          </SheetFooter>
        </SheetContent>
      </Sheet>
    </>
  );
}

function Acoes({ nome, ligado, trava, onEditar, onAlternar }: { nome: string; ligado: boolean; trava?: string; onEditar: () => void; onAlternar: () => void }) {
  return (
    <Inline gap={2}>
      <Button variant="ghost" size="sm" disabled={trava !== undefined} title={trava} aria-label={`Editar ${nome}`} onClick={onEditar}><Pencil className="h-3.5 w-3.5" /></Button>
      <Button variant="ghost" size="sm" disabled={trava !== undefined} title={trava} aria-label={`${ligado ? 'Desligar' : 'Ligar'} ${nome}`} onClick={onAlternar}>
        <Power className="mr-1 h-3.5 w-3.5" />{ligado ? 'Desligar' : 'Ligar'}
      </Button>
    </Inline>
  );
}

DescontosDaLoja.layout = (page: ReactNode) => <AppShellV2>{page}</AppShellV2>;
