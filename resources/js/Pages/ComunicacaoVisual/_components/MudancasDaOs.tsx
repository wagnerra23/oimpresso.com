/**
 * Quando o combinado muda (US-COMVIS-024..030): os blocos da ficha da OS para terceiro, entrega em partes,
 * pendências antes de instalar, mudar ou cancelar o pedido, e o histórico.
 *
 * Cada bloco só existe com a função ligada na empresa (`mudancas.ligado`). A tela não decide nada: quem confere
 * permissão, saldo e regra é a API; a recusa dela aparece no alerta "Não gravado" da ficha.
 */
import { useRef, useState, type FormEvent, type ReactNode } from 'react';
import { router } from '@inertiajs/react';
import { AlertTriangle, History, PackageCheck, Printer, Truck, Wrench } from 'lucide-react';

import { Alert, AlertDescription } from '@/Components/ui/alert';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Checkbox } from '@/Components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Textarea } from '@/Components/ui/textarea';
import { Grid, Inline, Stack } from '@/Components/layout';
import { chamar } from '../_lib/campo';
import { novaChaveDeEnvio } from '@/Lib/chave-de-envio';
import { parseDecimalPtBR } from '@/Lib/numberPtBR';

const API = '/comunicacao-visual/api';

export interface Mudancas {
  ligado: Record<string, boolean>;
  historico: { id: number; tipo: string; rotulo: string; motivo: string; responsavel: string | null; valor_cobrar: number | null; detalhe?: string | null; quando: string; quem: string | null }[];
  versao_aberta: { id: number; numero: string; versao: number } | null;
  terceiros: {
    id: number; tipo: string; descricao: string; fornecedor: string | null; custo: number | null; prometido_para: string | null;
    situacao: string; motivo: string | null; atrasado: boolean; refaz_id: number | null;
  }[];
  fornecedores: { id: number; nome: string }[];
  saldo: { id: number; descricao: string; quantidade: number; entregue: number; falta: number }[];
  entregas: { id: number; tipo: string; recebido_por: string | null; volumes: number; observacoes: string | null; quando: string; transportadora?: string | null; rastreio?: string | null; pecas?: { descricao: string; quantidade: number }[] }[];
  prateleira: string | null;
  /** Dia a dia (US-COMVIS-034..038). Opcionais: servidor antigo não manda. */
  parada?: { desde: string; dias: number; motivo: string; passou_do_limite: boolean } | null;
  motivos_de_parada?: Record<string, string>;
  segura_impressao?: string | null;
  venda_nao_nasceu?: boolean;
  /** US-COMVIS-082: o que falta para produzir. Valor do sinal nulo para quem não vê preço. */
  liberacao?: { arte: { em: string; por: string } | null; /** A aprovação caiu com a OS já em produção: a máquina espera a nova. */ de_novo?: boolean; /** Serviço de chamado: não tem arte. */ sem_arte?: boolean; sinal: { pct: number; exigido: string | null; pago: string | null } | null; falta: string[] } | null;
  /** US-COMVIS-083: material que saiu do estoque por esta OS, o que ainda sai na entrega e por que a peça gasta mais que a área. */
  consumo?: { saiu: { material: string; m2: number; sem_compra: number; custo: number | null }[]; vai_sair?: { material: string; m2: number }[]; pecas?: { id: number; m2: number; motivo: string }[]; sem_estoque: string[] } | null;
  /** US-COMVIS-085: o que a OS ainda usa, o que está garantido para ela e o que falta. Nulo com a função desligada. */
  reserva?: { material: string; product_id: number; precisa: number; guardado: number; falta: number; de_outra: boolean; reservou: boolean }[] | null;
  /** US-COMVIS-086: o metro da bobina a confirmar e o já confirmado, previsto contra real. Custo nulo para quem não vê custo. */
  bobina?: {
    confirmar: { material_id: number; material: string; largura_m: number; previsto_m: number; previsto_so_esta_m: number; os: { id: number; numero: string }[] }[];
    usos: {
      id: number; material: string; previsto_m: number; real_m: number; diferenca_m: number; diferenca_pct: number | null; m2: number; custo: number | null; impressao_m: number; perdidos_m: number; motivo: string | null;
      juntas: number; lote: string | null; sobra_m: number | null; sobra_esperada_m: number | null; quando: string; pode_desfazer: boolean;
    }[];
    motivos: string[]; guarda_sobra: boolean;
  } | null;
  arte?: { feitas: number; limite: number | null; valor: number | null } | null;
  retalhos?: { id: number; material: string; largura_m: number; altura_m: number; onde: string | null; serve_para: string }[];
  retalhos_usados?: { id: number; material: string; largura_m: number; altura_m: number }[];
  materiais_da_os?: { id: number; nome: string }[];
  pecas_do_cliente?: {
    id: number; descricao: string; placa: string | null; estado: string; conferido_com: string; dano: string | null;
    devolvida_em: string | null; devolvida_a: string | null; recebida_em: string | null;
    km?: number | null; vistoria_por?: string | null; vistoria_em?: string | null; devolver_em?: string | null; atrasado?: boolean;
    vaga?: string | null; vaga_de?: string | null; vaga_ate?: string | null; cuidados?: string | null; fotos?: { id: number; url: string; legenda: string | null }[];
  }[];
  /** US-COMVIS-068: o que conferir ao devolver o veículo e os cuidados sugeridos. */
  conferir_devolucao?: Record<string, string>;
  cuidados?: string | null;
  garantia?: { descricao: string; vale_ate: string; vencida: boolean }[];
  artes_revisadas?: Record<string, { legivel: boolean; erros: { trecho: string; sugestao: string; motivo: string }[] }> | null;
  arquivos_conferidos?: Record<string, { situacao: string; avisos: string[]; graves?: string[] }>;
  /** O que o orçamento deixou por conta do cliente, uma linha por item. */
  por_conta_cliente?: string[];
  /** Falso = a venda da OS está desligada, e cobrar por entrega só daria recusa. */
  cobra_entrega?: boolean;
  /** Gráfica média e grande (US-COMVIS-039..049). */
  urgente?: boolean | null;
  motivos_de_refugo?: string[];
  combinado?: {
    entregar_a: string | null; entregar_endereco: string | null; pedido_cliente: string | null; parcelas?: number[];
    padroes: { id: number; nome: string; referencia: string; vale_ate: string | null; situacao: string }[];
    multa: { dias: number; valor: number; teto: boolean } | null;
  } | null;
  laudos?: { feitos: { id: number; aprovado: boolean; responsavel: string; quando: string }[]; sugeridas: string[] } | null;
  dados_variaveis?: { id: number; descricao: string; total: number; falhou: { linha: number; valor: string }[] }[] | null;
  unidades?: { atual: number | null; opcoes: { id: number; nome: string }[] } | null;
  faturado?: { entrega_id: number; venda_id: number; valor: number }[] | null;
  pendencias: { id: number; tipo: string; descricao: string; validade: string | null; resolvida: boolean; numero?: string | null; responsavel?: string | null; horario?: string | null; hora_de?: string | null; hora_ate?: string | null; resolvida_por?: string | null; resolvida_em?: string | null; arquivo?: boolean }[];
}
export type Agir = (fn: () => Promise<unknown>) => void;
export type Enviar = (url: string, corpo: Record<string, unknown>, metodo?: string) => Promise<unknown>;

const RESPONSAVEL: Record<string, string> = { cliente: 'Cliente', grafica: 'Gráfica', clima: 'Clima' };
const brl = (n: number) => n.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
const dia = (iso: string | null) => (iso ? `${iso.slice(8, 10)}/${iso.slice(5, 7)}/${iso.slice(0, 4)}` : '');
/** "150.50" e "150,50" são o mesmo valor; apagar todo ponto mandava 15050. Vazio segue vazio: a API decide. */
const numero = (v: string) => (v.trim() === '' ? '' : String(parseDecimalPtBR(v)));

interface Bloco { osId: number; m: Mudancas; podeMudar: boolean; ocupado: boolean; agir: Agir; enviar: Enviar }

function Titulo({ icone, children }: { icone: ReactNode; children: ReactNode }) {
  return (
    <CardTitle className="text-sm font-medium">
      <Inline asChild gap={2}>
        <span>
          {icone} {children}
        </span>
      </Inline>
    </CardTitle>
  );
}

/** Motivo e causa: o par que toda mudança pede. */
export function MotivoECausa({
  id, motivo, setMotivo, causa, setCausa, opcoes = ['cliente', 'grafica', 'clima'], rotuloMotivo = 'Motivo',
}: {
  id: string; motivo: string; setMotivo: (v: string) => void; causa: string; setCausa: (v: string) => void; opcoes?: string[]; rotuloMotivo?: string;
}) {
  return (
    <>
      <Stack gap={1}>
        <Label htmlFor={`${id}-causa`}>De quem foi a causa</Label>
        <Select value={causa} onValueChange={setCausa}>
          <SelectTrigger id={`${id}-causa`} className="w-full">
            <SelectValue placeholder="Escolha" />
          </SelectTrigger>
          <SelectContent>
            {opcoes.map((o) => (
              <SelectItem key={o} value={o}>{RESPONSAVEL[o]}</SelectItem>
            ))}
          </SelectContent>
        </Select>
      </Stack>
      <Stack gap={1}>
        <Label htmlFor={`${id}-motivo`}>{rotuloMotivo}</Label>
        <Textarea id={`${id}-motivo`} rows={2} maxLength={500} value={motivo} onChange={(e) => setMotivo(e.target.value)} required />
      </Stack>
    </>
  );
}

const SITUACAO: Record<string, [string, 'info' | 'success' | 'danger' | 'neutral']> = {
  enviado: ['No terceiro', 'info'], recebido: ['Voltou', 'success'], com_defeito: ['Voltou com defeito', 'danger'], cancelado: ['Cancelado', 'neutral'],
};

export function Terceiros({ osId, m, podeMudar, podeFechar = podeMudar, ocupado, agir, enviar }: Bloco & { podeFechar?: boolean }) {
  const [aberto, setAberto] = useState(false);
  const [f, setF] = useState({ tipo: 'servico', descricao: '', fornecedor: '', custo: '', prazo: '', refaz: 0 });
  const [defeito, setDefeito] = useState<{ id: number; situacao: string } | null>(null);
  const [motivo, setMotivo] = useState('');
  const refeitos = new Set(m.terceiros.filter((t) => t.situacao !== 'cancelado').map((t) => t.refaz_id));

  function registrar(e: FormEvent) {
    e.preventDefault();
    agir(async () => {
      await enviar(`${API}/os/${osId}/terceiros`, {
        tipo: f.tipo, descricao: f.descricao, fornecedor_id: f.fornecedor ? Number(f.fornecedor) : null, custo: f.custo ? numero(f.custo) : 0,
        prometido_para: f.prazo || null, refaz_id: f.refaz || null,
      });
      setAberto(false);
      setF({ tipo: 'servico', descricao: '', fornecedor: '', custo: '', prazo: '', refaz: 0 });
    });
  }

  return (
    <Card data-contract="terceiros">
      <CardHeader>
        <Titulo icone={<Wrench className="h-4 w-4 text-primary" aria-hidden="true" />}>Terceiros e aluguel</Titulo>
      </CardHeader>
      <CardContent>
        <Stack gap={3}>
          {m.terceiros.length === 0 && !aberto && <p className="text-sm text-muted-foreground">Nada fora da gráfica nesta OS.</p>}
          {m.terceiros.length > 0 && (
            <ul className="divide-y divide-border">
              {m.terceiros.map((t) => {
                const [rotulo, tom] = t.tipo === 'equipamento' && t.situacao === 'enviado' ? ['Reservado', 'info' as const] : (SITUACAO[t.situacao] ?? [t.situacao, 'neutral' as const]);
                return (
                  <li key={t.id} className="py-3 text-sm">
                    <Stack gap={2}>
                      <Inline wrap gap={2}>
                        <span className="font-medium text-foreground">{t.descricao}</span>
                        <Badge variant={tom}>{rotulo}</Badge>
                        {t.atrasado && <Badge variant="danger">Atrasado</Badge>}
                        {t.custo != null && <span className="ml-auto tabular-nums">{brl(t.custo)}</span>}
                      </Inline>
                      <span className="text-muted-foreground">
                        {[t.fornecedor, t.prometido_para && `${t.tipo === 'equipamento' ? 'para' : 'volta'} ${dia(t.prometido_para)}`, t.motivo].filter(Boolean).join(' · ') || 'Sem prazo combinado'}
                      </span>
                      {podeFechar && t.situacao === 'enviado' && defeito?.id !== t.id && (
                        <Inline wrap gap={2}>
                          <Button type="button" size="sm" variant="outline" disabled={ocupado} onClick={() => agir(async () => { await enviar(`${API}/terceiros/${t.id}/volta`, { situacao: 'recebido' }); })}>
                            {t.tipo === 'equipamento' ? 'Usado' : 'Voltou certo'}
                          </Button>
                          {t.tipo === 'servico' && (
                            <Button type="button" size="sm" variant="ghost" onClick={() => { setMotivo(''); setDefeito({ id: t.id, situacao: 'com_defeito' }); }}>Voltou com defeito</Button>
                          )}
                          <Button type="button" size="sm" variant="ghost" onClick={() => { setMotivo(''); setDefeito({ id: t.id, situacao: 'cancelado' }); }}>Cancelar</Button>
                        </Inline>
                      )}
                      {defeito?.id === t.id && (
                        <Inline wrap gap={2}>
                          <Input aria-label="Motivo" placeholder={defeito.situacao === 'com_defeito' ? 'Qual foi o defeito?' : 'Por que cancelou?'} value={motivo} maxLength={500} onChange={(e) => setMotivo(e.target.value)} className="max-w-sm" />
                          <Button type="button" size="sm" disabled={ocupado || motivo.trim() === ''} onClick={() => agir(async () => { await enviar(`${API}/terceiros/${t.id}/volta`, { situacao: defeito.situacao, motivo }); setDefeito(null); })}>Gravar</Button>
                          <Button type="button" size="sm" variant="ghost" onClick={() => setDefeito(null)}>Voltar</Button>
                        </Inline>
                      )}
                      {podeMudar && t.situacao === 'com_defeito' && !refeitos.has(t.id) && (
                        <div>
                          <Button type="button" size="sm" variant="outline" onClick={() => { setF({ tipo: 'servico', descricao: t.descricao, fornecedor: '', custo: '', prazo: '', refaz: t.id }); setAberto(true); }}>Mandar refazer</Button>
                        </div>
                      )}
                    </Stack>
                  </li>
                );
              })}
            </ul>
          )}
          {podeMudar && !aberto && (
            <div>
              <Button type="button" variant="outline" size="sm" onClick={() => setAberto(true)}>Mandar para terceiro</Button>
            </div>
          )}
          {aberto && (
            <Stack asChild gap={3}>
              <form onSubmit={registrar} className="rounded-lg border bg-muted/30 p-4">
                <Grid fit="sm" gap={3}>
                  <Stack gap={1}>
                    <Label htmlFor="t-tipo">O que é</Label>
                    <Select value={f.tipo} onValueChange={(tipo) => setF({ ...f, tipo })} disabled={f.refaz > 0}>
                      <SelectTrigger id="t-tipo" className="w-full"><SelectValue /></SelectTrigger>
                      <SelectContent>
                        <SelectItem value="servico">Serviço que volta para a gráfica</SelectItem>
                        <SelectItem value="equipamento">Equipamento alugado para o dia</SelectItem>
                      </SelectContent>
                    </Select>
                  </Stack>
                  <Stack gap={1}>
                    <Label htmlFor="t-desc">Descrição</Label>
                    <Input id="t-desc" value={f.descricao} maxLength={255} placeholder={f.tipo === 'servico' ? 'Ex.: corte a laser' : 'Ex.: munck'} onChange={(e) => setF({ ...f, descricao: e.target.value })} required />
                  </Stack>
                  {m.fornecedores.length > 0 && (
                    <Stack gap={1}>
                      <Label htmlFor="t-forn">Fornecedor (opcional)</Label>
                      <Select value={f.fornecedor} onValueChange={(fornecedor) => setF({ ...f, fornecedor })}>
                        <SelectTrigger id="t-forn" className="w-full"><SelectValue placeholder="Escolha" /></SelectTrigger>
                        <SelectContent>
                          {m.fornecedores.map((x) => (<SelectItem key={x.id} value={String(x.id)}>{x.nome}</SelectItem>))}
                        </SelectContent>
                      </Select>
                    </Stack>
                  )}
                  <Stack gap={1}>
                    <Label htmlFor="t-custo">Custo (R$)</Label>
                    <Input id="t-custo" inputMode="decimal" value={f.custo} placeholder="0,00" onChange={(e) => setF({ ...f, custo: e.target.value })} />
                  </Stack>
                  <Stack gap={1}>
                    <Label htmlFor="t-prazo">{f.tipo === 'servico' ? 'Volta em' : 'Dia do uso'}</Label>
                    <Input id="t-prazo" type="date" value={f.prazo} onChange={(e) => setF({ ...f, prazo: e.target.value })} />
                  </Stack>
                </Grid>
                <Inline wrap gap={2}>
                  <Button type="submit" size="sm" disabled={ocupado || f.descricao.trim() === ''}>Registrar</Button>
                  <Button type="button" size="sm" variant="ghost" onClick={() => setAberto(false)}>Voltar</Button>
                </Inline>
              </form>
            </Stack>
          )}
        </Stack>
      </CardContent>
    </Card>
  );
}

export function Entregas({ osId, m, podeMudar, ocupado, agir, enviar, podeFaturar = false, cancelada = false }: Bloco & { podeFaturar?: boolean; cancelada?: boolean }) {
  const [modo, setModo] = useState<'entrega' | 'avaria' | null>(null);
  const [qtd, setQtd] = useState<Record<number, string>>({});
  const [recebeu, setRecebeu] = useState('');
  const [volumes, setVolumes] = useState('1');
  const [obs, setObs] = useState('');
  const [frete, setFrete] = useState({ transportadora: '', rastreio: '' });
  const [lugar, setLugar] = useState(m.prateleira ?? '');
  const chave = useRef(''); // UC-CVMUD-19: uma por formulário aberto; gravar de novo o mesmo não repete a entrega
  const falta = m.saldo.reduce((s, p) => s + p.falta, 0);

  function abrir(novo: 'entrega' | 'avaria') {
    chave.current = novaChaveDeEnvio();
    setQtd(Object.fromEntries(m.saldo.map((p) => [p.id, novo === 'entrega' && p.falta > 0 ? String(p.falta) : ''])));
    setObs('');
    setRecebeu('');
    setVolumes('1');
    setFrete({ transportadora: '', rastreio: '' });
    setModo(novo);
  }
  function gravar(e: FormEvent) {
    e.preventDefault();
    agir(async () => {
      await enviar(`${API}/os/${osId}/entregas`, {
        tipo: modo, itens: m.saldo.map((p) => ({ id: p.id, quantidade: Number(qtd[p.id] || 0) })).filter((i) => i.quantidade > 0),
        recebido_por: recebeu || null, volumes: Number(volumes) || 1, observacoes: obs || null, transportadora: frete.transportadora || null, rastreio: frete.rastreio || null,
        chave: chave.current,
      });
      setModo(null);
    });
  }
  const linhas = m.saldo.filter((p) => (modo === 'avaria' ? p.entregue > 0 : p.falta > 0));

  return (
    <Card data-contract="entregas">
      <CardHeader>
        <Titulo icone={<Truck className="h-4 w-4 text-primary" aria-hidden="true" />}>Entrega</Titulo>
      </CardHeader>
      <CardContent>
        <Stack gap={4}>
          <ul className="divide-y divide-border">
            {m.saldo.map((p) => (
              <Inline asChild wrap gap={2} key={p.id}>
                <li className="py-2 text-sm">
                  <span className="text-foreground">{p.descricao}</span>
                  <span className="ml-auto tabular-nums text-muted-foreground">{p.entregue} de {p.quantidade} entregues</span>
                  {p.falta === 0 ? <Badge variant="success">Completa</Badge> : !cancelada && <Badge variant={p.entregue > 0 ? 'warning' : 'neutral'}>{p.falta === 1 ? 'Falta 1' : `Faltam ${p.falta}`}</Badge>}
                </li>
              </Inline>
            ))}
          </ul>
          {podeMudar && modo === null && (
            <Inline wrap gap={2}>
              {falta > 0 && <Button type="button" size="sm" variant="outline" onClick={() => abrir('entrega')}><PackageCheck className="mr-1 h-4 w-4" aria-hidden="true" /> Registrar entrega</Button>}
              {m.saldo.some((p) => p.entregue > 0) && <Button type="button" size="sm" variant="ghost" onClick={() => abrir('avaria')}>Avaria ou extravio</Button>}
              <Inline asChild gap={2} className="ml-auto">
                <form onSubmit={(e) => { e.preventDefault(); agir(async () => { await enviar(`${API}/os/${osId}/prateleira`, { prateleira: lugar }, 'PUT'); }); }}>
                  <Label htmlFor="e-lugar" className="text-xs text-muted-foreground">Prateleira</Label>
                  <Input id="e-lugar" value={lugar} maxLength={40} className="h-8 w-24!" onChange={(e) => setLugar(e.target.value)} />
                  {lugar !== (m.prateleira ?? '') && <Button type="submit" size="sm" variant="ghost" disabled={ocupado}>Salvar</Button>}
                </form>
              </Inline>
            </Inline>
          )}
          {modo && (
            <Stack asChild gap={3}>
              <form onSubmit={gravar} className="rounded-lg border bg-muted/30 p-4">
                <p className="text-sm font-medium">{modo === 'entrega' ? 'O que está saindo agora' : 'O que voltou ou se perdeu'}</p>
                {linhas.map((p) => (
                  <Inline key={p.id} gap={3}>
                    <Label htmlFor={`e-${p.id}`} variant="shadcn" className="min-w-0 flex-1 break-words leading-snug">{p.descricao}</Label>
                    <Input id={`e-${p.id}`} type="number" min={0} max={modo === 'entrega' ? p.falta : p.entregue} className="w-20! shrink-0 text-right tabular-nums" value={qtd[p.id] ?? ''} onChange={(e) => setQtd({ ...qtd, [p.id]: e.target.value })} />
                    <span className="w-12 shrink-0 text-xs text-muted-foreground">de {modo === 'entrega' ? p.falta : p.entregue}</span>
                  </Inline>
                ))}
                <Grid fit="sm" gap={3}>
                  {modo === 'entrega' && (
                    <>
                      <Stack gap={1}>
                        <Label htmlFor="e-quem">Quem recebeu</Label>
                        <Input id="e-quem" value={recebeu} maxLength={120} onChange={(e) => setRecebeu(e.target.value)} required />
                      </Stack>
                      <Stack gap={1}>
                        <Label htmlFor="e-vol">Volumes</Label>
                        <Input id="e-vol" type="number" min={1} max={999} value={volumes} onChange={(e) => setVolumes(e.target.value)} />
                      </Stack>
                      <Stack gap={1}>
                        <Label htmlFor="e-transp">Transportadora (opcional)</Label>
                        <Input id="e-transp" value={frete.transportadora} maxLength={100} onChange={(e) => setFrete({ ...frete, transportadora: e.target.value })} />
                      </Stack>
                      <Stack gap={1}>
                        <Label htmlFor="e-rastreio">Código de rastreio (opcional)</Label>
                        <Input id="e-rastreio" value={frete.rastreio} maxLength={60} onChange={(e) => setFrete({ ...frete, rastreio: e.target.value })} />
                      </Stack>
                    </>
                  )}
                  <Stack gap={1}>
                    <Label htmlFor="e-obs">{modo === 'entrega' ? 'Observação (opcional)' : 'O que aconteceu'}</Label>
                    <Input id="e-obs" value={obs} maxLength={500} onChange={(e) => setObs(e.target.value)} required={modo === 'avaria'} />
                  </Stack>
                </Grid>
                <Inline wrap gap={2}>
                  <Button type="submit" size="sm" disabled={ocupado}>Gravar</Button>
                  <Button type="button" size="sm" variant="ghost" onClick={() => setModo(null)}>Voltar</Button>
                </Inline>
              </form>
            </Stack>
          )}
          {m.entregas.length > 0 && (
            <ul className="divide-y divide-border border-t">
              {m.entregas.map((e) => (
                <Inline asChild wrap gap={2} key={e.id}>
                  <li className="py-2 text-sm text-muted-foreground">
                    <span className="tabular-nums">{dia(e.quando)} {e.quando.slice(11, 16)}</span>
                    <span>{(e.pecas ?? []).length > 0 && <span className="text-foreground">{(e.pecas ?? []).map((p) => `${p.quantidade} × ${p.descricao}`).join(', ')} · </span>}{e.tipo === 'entrega' ? `recebido por ${e.recebido_por}` : 'avaria ou extravio'}{e.transportadora ? ` · ${[e.transportadora, e.rastreio].filter(Boolean).join(' ')}` : ''}{e.observacoes ? ` · ${e.observacoes}` : ''}</span>
                    {e.tipo === 'entrega' && m.faturado && (() => {
                      const f = m.faturado.find((x) => x.entrega_id === e.id);
                      return f ? <a href={`/sells/${f.venda_id}`} className="text-primary underline-offset-2 hover:underline">Cobrada: {brl(f.valor)}</a>
                        : podeFaturar && podeMudar && m.cobra_entrega !== false && <Button type="button" size="sm" variant="outline" disabled={ocupado} onClick={() => agir(() => enviar(`${API}/entregas/${e.id}/faturar`, {}))}>Cobrar esta entrega</Button>;
                    })()}
                    {e.tipo === 'entrega' && (
                      <Button type="button" size="sm" variant="ghost" className="ml-auto" asChild>
                        <a href={`${API}/entregas/${e.id}/etiquetas`} target="_blank" rel="noreferrer">
                          <Printer className="mr-1 h-4 w-4" aria-hidden="true" /> {e.volumes === 1 ? '1 etiqueta' : `${e.volumes} etiquetas`}
                        </a>
                      </Button>
                    )}
                  </li>
                </Inline>
              ))}
            </ul>
          )}
        </Stack>
      </CardContent>
    </Card>
  );
}

const TIPO_PENDENCIA: Record<string, string> = { local: 'Local do cliente', documento: 'Documento', seguranca: 'Segurança', carga: 'Carga' };

const DOC_VAZIO = { validade: '', numero: '', responsavel: '', hora_de: '', hora_ate: '' };
type DadosDoDocumento = typeof DOC_VAZIO;

function CamposDoDocumento({ id, doc, mudar }: { id: string; doc: DadosDoDocumento; mudar: (d: DadosDoDocumento) => void }) {
  const campo = (k: keyof DadosDoDocumento, rotulo: string, x: { type?: string; maxLength?: number; placeholder?: string }) => (
    <Stack gap={1}><Label htmlFor={`${id}-${k}`}>{rotulo}</Label><Input id={`${id}-${k}`} value={doc[k]} onChange={(e) => mudar({ ...doc, [k]: e.target.value })} {...x} /></Stack>
  );
  return (
    <Grid fit="sm" gap={3}>
      {campo('validade', 'Vale até', { type: 'date' })}{campo('numero', 'Número', { maxLength: 60 })}{campo('responsavel', 'Responsável técnico', { maxLength: 120 })}
      {campo('hora_de', 'Só permite trabalhar das', { type: 'time' })}{campo('hora_ate', 'até as', { type: 'time' })}
    </Grid>
  );
}

export function Pendencias({ osId, m, podeMudar, ocupado, agir, enviar }: Bloco) {
  const [tipo, setTipo] = useState('local');
  const [texto, setTexto] = useState('');
  const [doc, setDoc] = useState(DOC_VAZIO);
  const [mexer, setMexer] = useState<{ id: number; o_que: 'editar' | 'apagar'; doc: DadosDoDocumento } | null>(null);
  const hoje = new Date().toLocaleDateString('sv-SE');
  const doCampo = (d: DadosDoDocumento) => ({ ...d, validade: d.validade || null });
  return (
    <Card data-contract="pendencias">
      <CardHeader>
        <Titulo icone={<AlertTriangle className="h-4 w-4 text-primary" aria-hidden="true" />}>Antes de instalar</Titulo>
      </CardHeader>
      <CardContent>
        <Stack gap={3}>
          <p className="text-sm text-muted-foreground">Local e documento em aberto não deixam agendar. Segurança e carga não deixam a equipe registrar a chegada nem concluir: quem está na obra confere pela tela da instalação.</p>
          {m.pendencias.length > 0 && (
            <ul className="divide-y divide-border">
              {m.pendencias.map((p) => {
                const vencido = p.tipo === 'documento' && p.validade !== null && p.validade < hoje;
                const aberto = mexer?.id === p.id ? mexer : null;
                return (
                  <li key={p.id} className="py-2 text-sm" data-pendencia={p.id}>
                    <Inline wrap gap={2}>
                      <Checkbox id={`p-${p.id}`} checked={p.resolvida} disabled={!podeMudar || ocupado} onCheckedChange={(v) => agir(async () => { await enviar(`${API}/pendencias/${p.id}`, { resolvida: v === true }, 'PUT'); })} />
                      <Label htmlFor={`p-${p.id}`} className={p.resolvida ? 'text-muted-foreground line-through' : 'text-foreground'}>{p.descricao}</Label>
                      <Badge variant="outline">{TIPO_PENDENCIA[p.tipo]}</Badge>
                      {p.validade && (vencido ? <Badge variant="destructive">Venceu em {dia(p.validade)}</Badge> : <span className="text-xs text-muted-foreground">vale até {dia(p.validade)}</span>)}
                      {podeMudar && !aberto && (
                        <Inline gap={1} className="ml-auto">
                          {p.tipo === 'documento' && <Button type="button" size="sm" variant={vencido ? 'outline' : 'ghost'} onClick={() => setMexer({ id: p.id, o_que: 'editar', doc: { validade: p.validade ?? '', numero: p.numero ?? '', responsavel: p.responsavel ?? '', hora_de: p.hora_de ?? '', hora_ate: p.hora_ate ?? '' } })}>{vencido ? 'Renovar' : 'Editar'}</Button>}
                          <Button type="button" size="sm" variant="ghost" aria-label={`Tirar ${p.descricao}`} onClick={() => setMexer({ id: p.id, o_que: 'apagar', doc: DOC_VAZIO })}>Tirar</Button>
                        </Inline>
                      )}
                    </Inline>
                    <Inline wrap gap={2} className="pl-6 text-xs text-muted-foreground">
                      {[p.numero && `nº ${p.numero}`, p.responsavel, p.horario && `das ${p.horario}`, p.resolvida && p.resolvida_por && `conferido por ${p.resolvida_por}${p.resolvida_em ? ` em ${dia(p.resolvida_em)}` : ''}`].filter(Boolean).map((t) => <span key={String(t)}>{t}</span>)}
                      {p.arquivo && <a className="underline" href={`${API}/pendencias/${p.id}/arquivo`} target="_blank" rel="noreferrer">Abrir o arquivo</a>}
                      {podeMudar && p.tipo === 'documento' && (
                        <Label className="inline-flex min-h-9 cursor-pointer items-center text-xs underline">{p.arquivo ? 'Trocar o arquivo' : 'Anexar o arquivo'}
                          <Input type="file" accept="application/pdf,image/*" className="sr-only" disabled={ocupado} onChange={(e) => { const f = e.target.files?.[0]; if (!f) return; const corpo = new FormData(); corpo.append('arquivo', f); agir(async () => { await chamar('POST', `${API}/pendencias/${p.id}/arquivo`, corpo); }); }} />
                        </Label>
                      )}
                    </Inline>
                    {aberto && (
                      <Stack asChild gap={3} className="mt-2 rounded-lg border bg-muted/30 p-4">
                        <form aria-label={aberto.o_que === 'editar' ? `Editar ${p.descricao}` : `Tirar ${p.descricao}`} onSubmit={(e) => { e.preventDefault(); agir(async () => {
                          if (aberto.o_que === 'editar') await enviar(`${API}/pendencias/${p.id}`, { resolvida: p.resolvida, ...doCampo(aberto.doc) }, 'PUT');
                          else await enviar(`${API}/pendencias/${p.id}`, {}, 'DELETE');
                          setMexer(null);
                        }); }}>
                          {aberto.o_que === 'editar' ? <CamposDoDocumento id={`pe-${p.id}`} doc={aberto.doc} mudar={(d) => setMexer({ ...aberto, doc: d })} />
                            : <p>A linha sai daqui e deixa de travar a instalação. O que ela dizia, seu nome e a hora ficam em "O que mudou".</p>}
                          <Inline gap={2}><Button type="submit" size="sm" disabled={ocupado}>{aberto.o_que === 'editar' ? 'Salvar o documento' : 'Tirar da lista'}</Button><Button type="button" size="sm" variant="ghost" onClick={() => setMexer(null)}>Voltar</Button></Inline>
                        </form>
                      </Stack>
                    )}
                  </li>
                );
              })}
            </ul>
          )}
          {podeMudar && (
            <Stack asChild gap={3}>
              <form aria-label="Incluir pendência" onSubmit={(e) => { e.preventDefault(); agir(async () => { await enviar(`${API}/os/${osId}/pendencias`, { tipo, descricao: texto, ...(tipo === 'documento' ? doCampo(doc) : { validade: null }) }); setTexto(''); setDoc(DOC_VAZIO); }); }}>
                <Inline wrap gap={2}>
                  <Select value={tipo} onValueChange={setTipo}>
                    <SelectTrigger aria-label="Tipo de pendência" className="w-44"><SelectValue /></SelectTrigger>
                    <SelectContent>
                      {Object.entries(TIPO_PENDENCIA).map(([k, v]) => (<SelectItem key={k} value={k}>{v}</SelectItem>))}
                    </SelectContent>
                  </Select>
                  <Input aria-label="O que falta" placeholder={tipo === 'documento' ? 'Licença da prefeitura' : 'O que falta'} value={texto} maxLength={255} className="min-w-48 flex-1 w-auto!" onChange={(e) => setTexto(e.target.value)} />
                </Inline>
                {tipo === 'documento' && <CamposDoDocumento id="pn" doc={doc} mudar={setDoc} />}
                <div><Button type="submit" size="sm" variant="outline" disabled={ocupado || texto.trim() === ''}>Adicionar</Button></div>
              </form>
            </Stack>
          )}
        </Stack>
      </CardContent>
    </Card>
  );
}

export function Historico({ m }: { m: Mudancas }) {
  if (m.historico.length === 0) return null;
  return (
    <Card data-contract="historico">
      <CardHeader>
        <Titulo icone={<History className="h-4 w-4 text-primary" aria-hidden="true" />}>O que mudou</Titulo>
      </CardHeader>
      <CardContent>
        <ul className="divide-y divide-border">
          {m.historico.map((h) => (
            <li key={h.id} className="py-2 text-sm">
              <Inline wrap gap={2}>
                <span className="font-medium text-foreground">{h.rotulo}</span>
                {h.valor_cobrar != null && <Badge variant="warning">A cobrar {brl(h.valor_cobrar)}</Badge>}
                <span className="ml-auto tabular-nums text-muted-foreground">{dia(h.quando)} {h.quando.slice(11, 16)}</span>
              </Inline>
              <p className="text-muted-foreground">{[h.motivo, h.detalhe, h.responsavel && `causa: ${RESPONSAVEL[h.responsavel]?.toLowerCase() ?? h.responsavel}`, h.quem].filter(Boolean).map((t, i, l) => (i < l.length - 1 ? String(t).replace(/\.$/, '') : t)).join(' · ')}</p>
            </li>
          ))}
        </ul>
      </CardContent>
    </Card>
  );
}

interface Previa { valor_os: string; recebido?: string; m2_vendido: string; m2_impresso: string; gasto: string; gasto_completo: boolean; feito: string; sugestao: string; instalacoes: number; rua?: { idas: number; mao_de_obra: string; material: string; danos: string; sem_custo_da_hora: boolean }; avisar?: string[] }

/** "Mudar o pedido" e "Cancelar a OS", na linha de ações do resumo. */
export function MudarOuCancelar({ osId, m, podeMudar, podeMudarPedido, ocupado, agir, enviar }: Bloco & { podeMudarPedido: boolean }) {
  const [previa, setPrevia] = useState<Previa | null>(null);
  const [motivo, setMotivo] = useState('');
  const [causa, setCausa] = useState('cliente');
  const [cobrar, setCobrar] = useState('');
  const sobra = Number(previa?.recebido ?? 0) - (Number(numero(cobrar)) || 0);
  const [mudando, setMudando] = useState(false);
  const rua = previa?.rua;
  const linhaDaRua = (rotulo: string, v?: string) => (Number(v ?? 0) > 0 ? [[rotulo, brl(Number(v))]] : []);
  const podeCancelar = podeMudar && podeMudarPedido && m.ligado.cancelar_os;
  if (!podeCancelar && !(podeMudarPedido && m.ligado.mudar_aceito)) return null;

  return (
    <>
      <Inline wrap gap={2} data-contract="mudar-ou-cancelar">
        {podeMudarPedido && m.ligado.mudar_aceito && (
          <Button type="button" size="sm" variant="outline" disabled={ocupado}
            onClick={() => (m.versao_aberta ? router.visit(`/comunicacao-visual?orcamento=${m.versao_aberta.id}`) : setMudando(true))}>
            {m.versao_aberta ? `Continuar a versão ${m.versao_aberta.versao}` : 'Mudar o pedido'}
          </Button>
        )}
        {podeCancelar && (
          <Button type="button" size="sm" variant="ghost" disabled={ocupado}
            onClick={() => agir(async () => {
              const p = (await enviar(`${API}/os/${osId}/cancelamento`, {}, 'GET')) as Previa;
              setPrevia(p);
              setCobrar(p.sugestao.replace('.', ','));
            })}>
            Cancelar a OS
          </Button>
        )}
      </Inline>
      <Dialog open={mudando} onOpenChange={setMudando}>
        <DialogContent data-contract="mudar-pedido">
          <DialogHeader>
            <DialogTitle>Mudar o pedido</DialogTitle>
            <DialogDescription>
              Abre uma versão nova do orçamento, igual à de hoje, para você ajustar. A OS só muda quando essa versão for aprovada. Peça nova ou maior leva a OS de volta para a produção.
            </DialogDescription>
          </DialogHeader>
          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => setMudando(false)}>Voltar</Button>
            <Button type="button" disabled={ocupado}
              onClick={() => agir(async () => {
                const { id } = (await enviar(`${API}/os/${osId}/mudar-pedido`, {})) as { id: number };
                setMudando(false);
                router.visit(`/comunicacao-visual?orcamento=${id}`);
              })}>
              Abrir a versão nova
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
      <Dialog open={previa !== null} onOpenChange={(v) => !v && setPrevia(null)}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>Cancelar a OS</DialogTitle>
            <DialogDescription>
              {previa && Number(previa.m2_impresso) > 0 ? 'Parte já foi feita. Confira o que cobrar do cliente.' : rua && rua.idas > 0 ? `Nada foi impresso, mas a equipe já foi à obra${rua.idas > 1 ? ` ${rua.idas} vezes` : ''}. Confira o que cobrar do cliente.` : 'Nada foi impresso ainda.'}
              {previa && previa.instalacoes > 0 ? ' A instalação marcada também será cancelada.' : ''}
            </DialogDescription>
          </DialogHeader>
          {previa && (
            <Stack gap={4}>
              <dl className="space-y-1 rounded-lg border bg-muted/30 p-4 text-sm">
                {[
                  ['Valor da OS', brl(Number(previa.valor_os))],
                  ...(Number(previa.recebido) > 0 ? [['O cliente já pagou', brl(Number(previa.recebido))]] : []),
                  ['Impresso', `${Number(previa.m2_impresso).toLocaleString('pt-BR')} de ${Number(previa.m2_vendido).toLocaleString('pt-BR')} m²`],
                  ['Parte feita, pelo preço vendido', brl(Number(previa.feito))],
                  ...linhaDaRua('Horas da equipe na obra', rua?.mao_de_obra),
                  ...linhaDaRua('Material gasto na obra', rua?.material),
                  ...linhaDaRua('Danos por conta da gráfica', rua?.danos),
                  [previa.gasto_completo ? 'Gasto até agora' : 'Gasto até agora, sem o material', brl(Number(previa.gasto))],
                ].map(([r, v]) => (
                  <Inline key={r} justify="between" gap={4}>
                    <dt className="text-muted-foreground">{r}</dt>
                    <dd className="tabular-nums">{v}</dd>
                  </Inline>
                ))}
              </dl>
              {rua?.sem_custo_da_hora && <p className="text-xs text-muted-foreground">As horas da equipe estão fora da conta: falta o custo da hora em Materiais, Regras de preço.</p>}
              {Number(rua?.danos ?? 0) > 0 && <p className="text-xs text-muted-foreground">O dano feito pela gráfica entra no gasto, mas não no valor sugerido para cobrar.</p>}
              {(previa.avisar ?? []).length > 0 && (
                <Alert data-contract="avisar-terceirizado"><AlertDescription>Avise quem não vai mais: {previa.avisar!.join('; ')}. O sistema não manda mensagem.</AlertDescription></Alert>
              )}
              <MotivoECausa id="cancelar" motivo={motivo} setMotivo={setMotivo} causa={causa} setCausa={setCausa} opcoes={['cliente', 'grafica']} rotuloMotivo="Por que foi cancelada" />
              <Stack gap={1}>
                <Label htmlFor="cancelar-valor">Cobrar do cliente (R$)</Label>
                <Input id="cancelar-valor" inputMode="decimal" className="tabular-nums" value={cobrar} onChange={(e) => setCobrar(e.target.value)} />
                {sobra > 0
                  ? <p className="text-sm font-medium" role="status">Sobram {brl(sobra)} do cliente para devolver.</p>
                  : <p className="text-xs text-muted-foreground">Fica anotado na OS. A cobrança é feita por você no Financeiro.</p>}
              </Stack>
            </Stack>
          )}
          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => setPrevia(null)}>Voltar</Button>
            <Button type="button" variant="destructive" disabled={ocupado || motivo.trim() === '' || cobrar.trim() === ''}
              onClick={() => agir(async () => { await enviar(`${API}/os/${osId}/cancelar`, { motivo, responsavel: causa, valor_cobrar: numero(cobrar) }); setPrevia(null); })}>
              Cancelar a OS
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </>
  );
}

/** Remarcar, cancelar e "não deu para instalar", numa instalação ainda aberta. */
export function MudarInstalacao({ inst, veValor, ocupado, agir, enviar }: {
  inst: { id: number; inicio: string | null; fim: string | null; status: string }; veValor: boolean; ocupado: boolean; agir: Agir; enviar: Enviar;
}) {
  const [acao, setAcao] = useState<'remarcar' | 'nao-deu' | 'cancelar' | null>(null);
  const [motivo, setMotivo] = useState('');
  const [causa, setCausa] = useState('');
  const [data, setData] = useState(inst.inicio?.slice(0, 10) ?? '');
  const [de, setDe] = useState(inst.inicio?.slice(11, 16) ?? '');
  const [ate, setAte] = useState(inst.fim?.slice(11, 16) ?? '');
  const [parte, setParte] = useState(false);
  const [avisar, setAvisar] = useState(false);
  const [valor, setValor] = useState('');
  const [endereco, setEndereco] = useState('');
  const [minutos, setMinutos] = useState('');
  const abrir = (a: typeof acao) => { setMotivo(''); setCausa(''); setValor(''); setParte(false); setEndereco(''); setMinutos(''); setAvisar(false); setAcao(a); };
  const TITULO = { remarcar: 'Remarcar a instalação', 'nao-deu': 'Não deu para instalar', cancelar: 'Cancelar a instalação' };

  function gravar() {
    const corpo: Record<string, unknown> = { motivo, responsavel: causa };
    if (acao === 'remarcar') Object.assign(corpo, { inicio: `${data} ${de}`, fim: `${data} ${ate}`, ...(endereco.trim() ? { endereco: endereco.trim() } : {}), avisar_cliente: avisar });
    if (acao === 'nao-deu') Object.assign(corpo, { instalou_parte: parte, valor_cobrar: causa === 'cliente' && valor ? numero(valor) : 0, ...(Number(minutos) > 0 ? { minutos: Math.round(Number(minutos)) } : {}) });
    agir(async () => { await enviar(`${API}/instalacoes/${inst.id}/${acao}`, corpo); setAcao(null); });
  }

  return (
    <>
      <Inline wrap gap={1} data-contract="mudar-instalacao">
        {inst.status !== 'em_execucao' && <Button type="button" size="sm" variant="outline" onClick={() => abrir('remarcar')}>Remarcar</Button>}
        {inst.status !== 'aguardando_reagendamento' && <Button type="button" size="sm" variant="ghost" onClick={() => abrir('nao-deu')}>Não deu</Button>}
        {inst.status !== 'em_execucao' && <Button type="button" size="sm" variant="ghost" onClick={() => abrir('cancelar')}>Cancelar</Button>}
      </Inline>
      <Dialog open={acao !== null} onOpenChange={(v) => !v && setAcao(null)}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{acao && TITULO[acao]}</DialogTitle>
            <DialogDescription>
              {acao === 'remarcar' ? 'A equipe e o veículo passam para o novo horário.' : acao === 'nao-deu' ? 'A equipe fica livre e a OS espera uma nova data.' : 'A equipe e o veículo ficam livres nesse horário.'}
            </DialogDescription>
          </DialogHeader>
          <Stack gap={4}>
            {acao === 'remarcar' && (
              <Grid cols={3} gap={3}>
                <Stack gap={1}><Label htmlFor={`d-${inst.id}`}>Dia</Label><Input id={`d-${inst.id}`} type="date" value={data} onChange={(e) => setData(e.target.value)} /></Stack>
                <Stack gap={1}><Label htmlFor={`i-${inst.id}`}>Começa</Label><Input id={`i-${inst.id}`} type="time" value={de} onChange={(e) => setDe(e.target.value)} /></Stack>
                <Stack gap={1}><Label htmlFor={`f-${inst.id}`}>Termina</Label><Input id={`f-${inst.id}`} type="time" value={ate} onChange={(e) => setAte(e.target.value)} /></Stack>
              </Grid>
            )}
            {acao === 'remarcar' && <Stack gap={1}><Label htmlFor={`e-${inst.id}`}>Outro endereço (opcional)</Label><Input id={`e-${inst.id}`} value={endereco} maxLength={255} placeholder="Em branco, continua o de antes" onChange={(e) => setEndereco(e.target.value)} /></Stack>}
            {acao === 'remarcar' && (
              <Inline gap={2}>
                <Checkbox id={`avisar-${inst.id}`} checked={avisar} onCheckedChange={(v) => setAvisar(v === true)} />
                <Label htmlFor={`avisar-${inst.id}`}>Mandar a nova data no WhatsApp do cliente</Label>
              </Inline>
            )}
            {acao === 'nao-deu' && inst.status !== 'em_execucao' && (
              <Stack gap={1}><Label htmlFor={`m-${inst.id}`}>Minutos perdidos, com o caminho (opcional)</Label><Input id={`m-${inst.id}`} type="number" min={0} max={960} inputMode="numeric" value={minutos} onChange={(e) => setMinutos(e.target.value)} /><p className="text-xs text-muted-foreground">Entra no custo da OS. Com a chegada registrada, o tempo é contado sozinho.</p></Stack>
            )}
            {acao === 'nao-deu' && (
              <Inline gap={2}>
                <Checkbox id={`parte-${inst.id}`} checked={parte} onCheckedChange={(v) => setParte(v === true)} />
                <Label htmlFor={`parte-${inst.id}`}>Uma parte foi instalada</Label>
              </Inline>
            )}
            <MotivoECausa id={`inst-${inst.id}`} motivo={motivo} setMotivo={setMotivo} causa={causa} setCausa={setCausa} rotuloMotivo={acao === 'nao-deu' && parte ? 'O que faltou instalar' : 'Motivo'} />
            {acao === 'nao-deu' && causa === 'cliente' && veValor && (
              <Stack gap={1}>
                <Label htmlFor={`v-${inst.id}`}>Cobrar a visita (R$, opcional)</Label>
                <Input id={`v-${inst.id}`} inputMode="decimal" className="tabular-nums" value={valor} placeholder="0,00" onChange={(e) => setValor(e.target.value)} />
                <p className="text-xs text-muted-foreground">Entra na venda desta OS como serviço.</p>
              </Stack>
            )}
          </Stack>
          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => setAcao(null)}>Voltar</Button>
            <Button type="button" variant={acao === 'cancelar' ? 'destructive' : 'default'} disabled={ocupado || motivo.trim() === '' || causa === '' || (acao === 'remarcar' && (!data || !de || !ate))} onClick={gravar}>
              {acao === 'remarcar' ? 'Remarcar' : acao === 'cancelar' ? 'Cancelar a instalação' : 'Gravar'}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </>
  );
}
